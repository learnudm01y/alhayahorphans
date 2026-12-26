using System.Net;
using System.Net.Security;
using System.Security.Cryptography;
using System.Security.Cryptography.X509Certificates;
using System.Text;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Services;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Cursors;
using Alhayah.SyncService.Identity;
using Alhayah.SyncService.Security;
using Alhayah.SyncService.Services;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Logging;
using Xunit;

namespace Alhayah.SyncService.Tests;

public sealed class LaravelConnectorTests
{
    private const string SourceId = "laravel:synthetic-a";
    private const string Token = "synthetic-device-token-that-must-not-leak";
    private const string ServerConflictUuid = "6a5f4d3c-2b11-4e0f-9d77-8a6c3b51e420";

    [Fact]
    public async Task HealthCapabilitiesAndConnectionCheck_UseDesktopV1AndReportEveryStage()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(request =>
        {
            if (request.PathAndQuery == "/api/desktop/v1/health")
            {
                return JsonResponse("{\"status\":\"ok\",\"api_version\":\"1.0.0\",\"server_time\":\"2026-11-25T10:00:00Z\"}");
            }

            if (request.PathAndQuery == "/api/desktop/v1/capabilities")
            {
                return JsonResponse("{\"capabilities\":[\"sync:read\",\"sync:write\"],\"device\":{\"deviceId\":\"synthetic-device\"},\"api_version\":\"1.0.0\",\"server_time\":\"2026-11-25T10:00:01Z\"}");
            }

            return JsonResponse("{}", HttpStatusCode.NotFound);
        });

        LaravelHealthResponse health = await fixture.Connector.GetHealthAsync(CancellationToken.None);
        LaravelCapabilitiesResponse capabilities = await fixture.Connector.GetCapabilitiesAsync(CancellationToken.None);
        ConnectionCheckResult check = await fixture.Connector.CheckConnectionAsync(CancellationToken.None);

        Assert.Equal("ok", health.Status);
        Assert.Equal("1.0.0", health.ApiVersion);
        Assert.Equal(["sync:read", "sync:write"], capabilities.Capabilities);
        Assert.Equal(["DNS", "TCP", "TLS", "Auth", "Compatibility"], check.Stages.Select(stage => stage.Stage));
        Assert.All(check.Stages, stage => Assert.True(stage.Succeeded));
        Assert.All(fixture.Handler.Requests, request =>
        {
            Assert.StartsWith("/api/desktop/v1/", request.PathAndQuery, StringComparison.Ordinal);
            Assert.DoesNotContain("mobile", request.PathAndQuery, StringComparison.OrdinalIgnoreCase);
        });
    }

    [Theory]
    [InlineData(HttpStatusCode.Unauthorized, "unauthorized")]
    [InlineData(HttpStatusCode.Forbidden, "forbidden")]
    public async Task PushBatchAsync_WithAuthenticationFailure_DoesNotRetryAndLeavesOutboxPending(
        HttpStatusCode statusCode,
        string expectedError)
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse("{\"error\":\"synthetic-auth-failure\"}", statusCode));
        SyncEnvelope envelope = await fixture.Harness.SeedCreateAsync(SourceId, Guid.NewGuid(), Guid.NewGuid());

        LaravelSyncException exception = await Assert.ThrowsAsync<LaravelSyncException>(() =>
            fixture.Connector.PushBatchAsync([envelope], CancellationToken.None));

        Assert.Equal(expectedError, exception.ErrorCode);
        Assert.Equal(statusCode, exception.StatusCode);
        Assert.Single(fixture.Handler.Requests);
        Assert.Equal("Pending", await OutboxStatusAsync(fixture, envelope.OperationId));
    }

    [Fact]
    public async Task PushBatchAsync_WithRateLimitThenSuccess_ReplaysIdenticalIdempotentOperation()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        int calls = 0;
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(request =>
        {
            calls++;
            if (calls == 1)
            {
                HttpResponseMessage response = JsonResponse("{\"retry_after\":0}", (HttpStatusCode)429);
                response.Headers.RetryAfter = new System.Net.Http.Headers.RetryConditionHeaderValue(TimeSpan.Zero);
                return response;
            }

            return JsonResponse(PushResultJson(operationId, clientUuid));
        });
        SyncEnvelope envelope = await fixture.Harness.SeedCreateAsync(SourceId, operationId, clientUuid);

        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([envelope], CancellationToken.None);

        Assert.Equal("applied", Assert.Single(result.Results).Status);
        Assert.Equal(2, fixture.Handler.Requests.Count);
        Assert.Equal(fixture.Handler.Requests[0].BodyText, fixture.Handler.Requests[1].BodyText);
        using JsonDocument body = JsonDocument.Parse(fixture.Handler.Requests[0].BodyText!);
        JsonElement operation = body.RootElement.GetProperty("operations")[0];
        Assert.Equal(operationId, operation.GetProperty("operationId").GetGuid());
        Assert.Equal($"desktop:{operationId:N}", operation.GetProperty("idempotencyKey").GetString());
        Assert.Equal("fieldPatches", operation.EnumerateObject().Single(property => property.Name == "fieldPatches").Name);
    }

    [Fact]
    public async Task SponsorshipCreate_RetryUsesCommittedPayloadInsteadOfNewerCache()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        int calls = 0;
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => ++calls == 1
            ? JsonResponse("{\"retry_after\":0}", (HttpStatusCode)429)
            : JsonResponse(PushResultJson(operationId, clientUuid)));
        SyncEnvelope seed = SynchronizationTestHarness.CreateEnvelope(SourceId, operationId, clientUuid);
        SyncEnvelope envelope = seed with
        {
            Entity = seed.Entity with { EntityType = EntityTypes.Sponsorship },
            ExtensionData = new Dictionary<string, JsonElement>
            {
                ["desktopSponsorshipCreatePayload"] = JsonSerializer.SerializeToElement(new { notes = "committed-create" })
            }
        };
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            CachedEntity entity = await new UnitOfWork(context).CreateAsync(envelope, "{\"notes\":\"committed-create\"}",
                "synthetic", new LocalAuditContext(null, LocalPermissions.Save, 1));
            entity.PayloadJson = "{\"notes\":\"newer-local-edit\"}";
            await context.SaveChangesAsync();
        }
        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([envelope], CancellationToken.None);
        Assert.Equal("applied", Assert.Single(result.Results).Status);
        Assert.Equal(2, fixture.Handler.Requests.Count);
        Assert.Equal(fixture.Handler.Requests[0].BodyText, fixture.Handler.Requests[1].BodyText);
        using JsonDocument body = JsonDocument.Parse(fixture.Handler.Requests[0].BodyText!);
        JsonElement operation = body.RootElement.GetProperty("operations")[0];
        Assert.Equal("committed-create", operation.GetProperty("payload").GetProperty("notes").GetString());
        Assert.False(operation.TryGetProperty("desktopSponsorshipCreatePayload", out _));
        Assert.False(operation.TryGetProperty("desktopSaveRequestSha256", out _));
    }

    [Fact]
    public async Task SponsorshipCreate_MissingCommittedSnapshotDoesNotFallBackToMutableCache()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse("{}"));
        SyncEnvelope seed = SynchronizationTestHarness.CreateEnvelope(SourceId, Guid.NewGuid(), Guid.NewGuid());
        SyncEnvelope envelope = seed with { Entity = seed.Entity with { EntityType = EntityTypes.Sponsorship } };
        await SeedPendingOutboxRowAsync(fixture.Harness, envelope, "Create");
        await Assert.ThrowsAsync<InvalidOperationException>(() => fixture.Connector.PushBatchAsync([envelope], CancellationToken.None));
        Assert.Empty(fixture.Handler.Requests);
    }

    [Fact]
    public async Task SponsorshipUpdate_WithoutServerBaseVersionStaysPendingInsteadOfInventingAVersion()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse("{}"));
        SyncEnvelope seed = SynchronizationTestHarness.CreateEnvelope(SourceId, Guid.NewGuid(), Guid.NewGuid());
        SyncEnvelope envelope = seed with
        {
            OperationType = SyncOperationType.Update, BaseVersion = null,
            Entity = seed.Entity with { EntityType = EntityTypes.Sponsorship, CanonicalId = "42" }
        };
        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([envelope], CancellationToken.None);
        Assert.Equal(envelope.OperationId, Assert.Single(result.PendingOperationIds));
        Assert.Empty(result.Results);
        Assert.Empty(fixture.Handler.Requests);
    }

    [Fact]
    public async Task PushBatchAsync_WithUpdate_SendsBaseVersionAndFieldPatches()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse(
            $"{{\"results\":[{{\"operationId\":\"{operationId}\",\"status\":\"conflict\",\"clientUuid\":\"{clientUuid}\",\"canonicalId\":\"canonical-42\",\"conflict\":{{\"conflictUuid\":\"{ServerConflictUuid}\",\"type\":\"VersionMismatch\"}}}}],\"retentionWarnings\":[],\"server_time\":\"2026-11-25T10:00:00Z\"}}"));
        SyncEnvelope envelope = SynchronizationTestHarness.CreateEnvelope(SourceId, operationId, clientUuid) with
        {
            OperationType = SyncOperationType.Update,
            BaseVersion = 4,
            RowVersion = "row-4",
            Entity = new EntityDescriptor
            {
                EntityType = "synthetic.records",
                ClientUuid = clientUuid,
                CanonicalId = "canonical-42",
                References = []
            },
            Patches =
            [
                new FieldPatch
                {
                    FieldName = "displayName",
                    BaseValue = JsonSerializer.SerializeToElement("Before"),
                    LocalValue = JsonSerializer.SerializeToElement("After"),
                    Criticality = FieldCriticality.Mergeable
                }
            ]
        };

        await SeedPendingOutboxRowAsync(fixture.Harness, envelope, "Update");
        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([envelope], CancellationToken.None);

        Assert.Equal("conflict", Assert.Single(result.Results).Status);
        using JsonDocument body = JsonDocument.Parse(fixture.Handler.Requests.Single().BodyText!);
        JsonElement operation = body.RootElement.GetProperty("operations")[0];
        Assert.Equal(4UL, operation.GetProperty("baseVersion").GetUInt64());
        Assert.Equal("row-4", operation.GetProperty("rowVersion").GetString());
        JsonElement patch = operation.GetProperty("fieldPatches")[0];
        Assert.Equal("displayName", patch.GetProperty("fieldName").GetString());
        Assert.Equal("Before", patch.GetProperty("baseValue").GetString());
        Assert.Equal("After", patch.GetProperty("localValue").GetString());
        Assert.Equal("Mergeable", patch.GetProperty("criticality").GetString());
        Assert.False(operation.TryGetProperty("patches", out _));
    }

    [Fact]
    public async Task PushBatchAsync_AcknowledgedCreateRebasesPendingSuccessorWithTheAckedBaseVersionOnly()
    {
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        int calls = 0;
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => ++calls switch
        {
            1 => JsonResponse(PushResultJson(createId, clientUuid)),
            2 => JsonResponse(PushResultJson(patchId, clientUuid)),
            _ => JsonResponse("{}")
        });
        await fixture.Harness.SeedCreateAsync(SourceId, createId, clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        await fixture.Harness.SeedPatchAsync(patchId, clientUuid, rowVersion, DateTimeOffset.Parse("2026-11-25T02:00:00Z"));
        SyncEnvelope successorBeforeAck = await DurableEnvelopeAsync(fixture, patchId);
        LaravelPushBatchResult blocked = await fixture.Connector.PushBatchAsync([successorBeforeAck], CancellationToken.None);
        Assert.Equal(patchId, Assert.Single(blocked.PendingOperationIds));
        Assert.Empty(blocked.Results);
        Assert.Empty(fixture.Handler.Requests);

        LaravelPushBatchResult created = await fixture.Connector.PushBatchAsync(
            [await DurableEnvelopeAsync(fixture, createId)],
            CancellationToken.None);
        Assert.Equal("applied", Assert.Single(created.Results).Status);
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
            cached.BaseVersion = "99";
            cached.RowVersion = "newer-local-row";
            await context.SaveChangesAsync();
        }

        SyncEnvelope rebased = await DurableEnvelopeAsync(fixture, patchId);
        Assert.Equal(1UL, rebased.BaseVersion);
        Assert.Equal($"canonical-{clientUuid:N}", rebased.Entity.CanonicalId);
        LaravelPushBatchResult pushed = await fixture.Connector.PushBatchAsync([rebased], CancellationToken.None);
        Assert.Equal("applied", Assert.Single(pushed.Results).Status);
        using JsonDocument body = JsonDocument.Parse(fixture.Handler.Requests.Single(request =>
            request.PathAndQuery.EndsWith("sync/push", StringComparison.Ordinal) &&
            request.BodyText!.Contains(patchId.ToString(), StringComparison.Ordinal)).BodyText!);
        JsonElement operation = body.RootElement.GetProperty("operations")[0];
        Assert.Equal(1UL, operation.GetProperty("baseVersion").GetUInt64());
        Assert.Equal($"canonical-{clientUuid:N}", operation.GetProperty("canonicalId").GetString());
    }

    [Fact]
    public async Task PushBatchAsync_WhenChainPredecessorHasNoChangeLogRow_DoesNotSubmitTheSuccessor()
    {
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse("{\"results\":[]}"));
        await fixture.Harness.SeedCreateAsync(SourceId, createId, clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        await fixture.Harness.SeedPatchAsync(patchId, clientUuid, rowVersion, DateTimeOffset.Parse("2026-11-25T02:00:00Z"));
        SyncEnvelope successor = await DurableEnvelopeAsync(fixture, patchId);
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            LocalChangeLogEntry orphaned = await context.LocalChangeLog
                .SingleAsync(item => item.OperationId == createId, CancellationToken.None);
            context.LocalChangeLog.Remove(orphaned);
            await context.SaveChangesAsync(CancellationToken.None);
        }

        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([successor], CancellationToken.None);

        Assert.Equal(patchId, Assert.Single(result.PendingOperationIds));
        Assert.Empty(result.Results);
        Assert.Empty(fixture.Handler.Requests);
        Assert.Equal("Pending", await OutboxStatusAsync(fixture, patchId));
    }

    [Fact]
    public async Task PushBatchAsync_DuplicateAppliedAckDoesNotReReleaseASentCreateOrRegressItsSuccessor()
    {
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse(PushResultJson(createId, clientUuid)));
        await fixture.Harness.SeedCreateAsync(SourceId, createId, clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        await fixture.Harness.SeedPatchAsync(patchId, clientUuid, rowVersion, DateTimeOffset.Parse("2026-11-25T02:00:00Z"));
        SyncEnvelope createEnvelope = await DurableEnvelopeAsync(fixture, createId);
        await fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None);
        string successorJsonAfterFirstAck = (await ReadOutboxOperationAsync(fixture, patchId)).EnvelopeJson;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == createId)).Status = "Sent";
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
            cached.RowVersion = "newer-local-row";
            cached.BaseVersion = "99";
            await context.SaveChangesAsync();
        }

        LaravelPushBatchResult duplicate = await fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None);

        Assert.Equal("applied", Assert.Single(duplicate.Results).Status);
        Assert.Equal(successorJsonAfterFirstAck, (await ReadOutboxOperationAsync(fixture, patchId)).EnvelopeJson);
        await using LocalStoreDbContext verification = fixture.Harness.Store.CreateContext();
        CachedEntity verified = await verification.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
        Assert.Equal("newer-local-row", verified.RowVersion);
        Assert.Equal("99", verified.BaseVersion);
        Assert.Equal("Sent", (await ReadOutboxOperationAsync(fixture, createId)).Status);
    }

    [Fact]
    public async Task PushBatchAsync_WhenTheAcknowledgementCommitCrashes_LeavesNoPartialIdentityOrOutboxState()
    {
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        CommitCrashInterceptor crash = new();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(
            _ => JsonResponse(PushResultJson(createId, clientUuid)),
            crash);
        await fixture.Harness.SeedCreateAsync(SourceId, createId, clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        await fixture.Harness.SeedPatchAsync(patchId, clientUuid, rowVersion, DateTimeOffset.Parse("2026-11-25T02:00:00Z"));
        string expectedRowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            expectedRowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        SyncEnvelope createEnvelope = await DurableEnvelopeAsync(fixture, createId);
        string successorJsonBeforeAck = (await ReadOutboxOperationAsync(fixture, patchId)).EnvelopeJson;
        crash.ArmBeforeCommit();

        await Assert.ThrowsAsync<IOException>(() => fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None));

        await using (LocalStoreDbContext partial = fixture.Harness.Store.CreateContext())
        {
            OutboxOperation acknowledged = await partial.OutboxOperations.SingleAsync(item => item.OperationId == createId);
            Assert.Equal("Pending", acknowledged.Status);
            Assert.Equal(0, acknowledged.AttemptCount);
            Assert.Null(acknowledged.LastAttemptAtUtc);
            Assert.Null((await partial.ClientIdentityMap.SingleAsync(item => item.ClientUuid == clientUuid)).CanonicalId);
            CachedEntity cached = await partial.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
            Assert.Null(cached.CanonicalId);
            Assert.Equal(expectedRowVersion, cached.RowVersion);
            Assert.Equal(
                successorJsonBeforeAck,
                (await partial.OutboxOperations.SingleAsync(item => item.OperationId == patchId)).EnvelopeJson);
        }

        await fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None);

        Assert.Equal("Sent", await OutboxStatusAsync(fixture, createId));
        await using LocalStoreDbContext recovered = fixture.Harness.Store.CreateContext();
        Assert.Equal(
            $"canonical-{clientUuid:N}",
            (await recovered.ClientIdentityMap.SingleAsync(item => item.ClientUuid == clientUuid)).CanonicalId);
        Assert.NotEqual(successorJsonBeforeAck, (await recovered.OutboxOperations.SingleAsync(item => item.OperationId == patchId)).EnvelopeJson);
    }

    [Fact]
    public async Task PushBatchAsync_WhenTheSameAppliedAckIsReplayed_ChangesNeitherOutboxNorIdentityState()
    {
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse(PushResultJson(createId, clientUuid)));
        await fixture.Harness.SeedCreateAsync(SourceId, createId, clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        await fixture.Harness.SeedPatchAsync(patchId, clientUuid, rowVersion, DateTimeOffset.Parse("2026-11-25T02:00:00Z"));
        SyncEnvelope createEnvelope = await DurableEnvelopeAsync(fixture, createId);
        await fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None);
        OutboxOperation firstAck = await ReadOutboxOperationAsync(fixture, createId);
        OutboxOperation successorAfterFirstAck = await ReadOutboxOperationAsync(fixture, patchId);
        string identityAfterFirstAck = await DurableIdentityStateAsync(fixture, clientUuid);

        LaravelPushBatchResult replay = await fixture.Connector.PushBatchAsync([createEnvelope], CancellationToken.None);

        Assert.Equal("applied", Assert.Single(replay.Results).Status);
        Assert.Empty(replay.PendingOperationIds);
        OutboxOperation replayed = await ReadOutboxOperationAsync(fixture, createId);
        Assert.Equal("Sent", replayed.Status);
        Assert.Equal(firstAck.AttemptCount, replayed.AttemptCount);
        Assert.Equal(firstAck.LastAttemptAtUtc, replayed.LastAttemptAtUtc);
        OutboxOperation successorAfterReplay = await ReadOutboxOperationAsync(fixture, patchId);
        Assert.Equal(successorAfterFirstAck.EnvelopeJson, successorAfterReplay.EnvelopeJson);
        Assert.Equal(successorAfterFirstAck.LastAttemptAtUtc, successorAfterReplay.LastAttemptAtUtc);
        Assert.Equal(identityAfterFirstAck, await DurableIdentityStateAsync(fixture, clientUuid));
        Assert.Equal(2, fixture.Handler.Requests.Count(request =>
            request.PathAndQuery.EndsWith("sync/push", StringComparison.Ordinal)));
    }

    [Fact]
    public async Task PushBatchAsync_WhenLaravelReportsAConflict_KeepsTheCommittedRequestBodyByteIdentical()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse(ConflictResultJson(operationId, clientUuid)));
        await fixture.Harness.SeedCreateAsync(SourceId, operationId, clientUuid);
        SyncEnvelope envelope = await DurableEnvelopeAsync(fixture, operationId);
        OutboxOperation beforeConflict = await ReadOutboxOperationAsync(fixture, operationId);

        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([envelope], CancellationToken.None);

        Assert.Equal("conflict", Assert.Single(result.Results).Status);
        Assert.Equal(operationId, Assert.Single(result.PendingOperationIds));
        OutboxOperation afterConflict = await ReadOutboxOperationAsync(fixture, operationId);
        Assert.Equal(beforeConflict.EnvelopeJson, afterConflict.EnvelopeJson);
        Assert.Equal("Pending", afterConflict.Status);
        Assert.DoesNotContain(SyncRequestMetadata.ServerConflict, afterConflict.EnvelopeJson, StringComparison.Ordinal);
        Assert.DoesNotContain(ServerConflictUuid, afterConflict.EnvelopeJson, StringComparison.Ordinal);
        Assert.DoesNotContain(SyncRequestMetadata.ConflictSnapshot, afterConflict.EnvelopeJson, StringComparison.Ordinal);
        await using LocalStoreDbContext verification = fixture.Harness.Store.CreateContext();
        Assert.False(await verification.SyncConflicts.AnyAsync(item => item.ClientUuid == clientUuid, CancellationToken.None));
    }

    [Fact]
    public async Task PushBatchAsync_WhenLaravelOmitsTheConflictIdentifier_FailsAsAnInvalidResponseWithoutWriting()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse(
            $"{{\"results\":[{{\"operationId\":\"{operationId}\",\"status\":\"conflict\",\"clientUuid\":\"{clientUuid}\",\"canonicalId\":\"canonical-{clientUuid:N}\",\"conflict\":{{\"type\":\"VersionMismatch\"}}}}],\"retentionWarnings\":[],\"server_time\":\"2026-11-25T10:00:00Z\"}}"));
        await fixture.Harness.SeedCreateAsync(SourceId, operationId, clientUuid);
        SyncEnvelope envelope = await DurableEnvelopeAsync(fixture, operationId);
        OutboxOperation beforeFailure = await ReadOutboxOperationAsync(fixture, operationId);

        LaravelSyncException failure = await Assert.ThrowsAsync<LaravelSyncException>(() =>
            fixture.Connector.PushBatchAsync([envelope], CancellationToken.None));

        Assert.Equal("invalid_response", failure.ErrorCode);
        OutboxOperation afterFailure = await ReadOutboxOperationAsync(fixture, operationId);
        Assert.Equal(beforeFailure.EnvelopeJson, afterFailure.EnvelopeJson);
        Assert.Equal("Pending", afterFailure.Status);
    }

    private static async Task<string> DurableIdentityStateAsync(ConnectorFixture fixture, Guid clientUuid)
    {
        await using LocalStoreDbContext context = fixture.Harness.Store.CreateContext();
        ClientIdentityMappingEntity mapping = await context.ClientIdentityMap
            .AsNoTracking()
            .SingleAsync(item => item.ClientUuid == clientUuid);
        CachedEntity cached = await context.CachedEntities.AsNoTracking()
            .SingleAsync(item => item.ClientUuid == clientUuid);
        return string.Join('|', mapping.CanonicalId, cached.CanonicalId, cached.RowVersion, cached.BaseVersion);
    }

    [Fact]
    public async Task GeneralCreateRetry_UsesTheDurableCommittedBodyInsteadOfTheNewerCache()
    {
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        int calls = 0;
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => ++calls == 1
            ? JsonResponse("{\"retry_after\":0}", (HttpStatusCode)429)
            : JsonResponse(PushResultJson(operationId, clientUuid)));
        await fixture.Harness.SeedCreateAsync(SourceId, operationId, clientUuid);
        await using (LocalStoreDbContext context = fixture.Harness.Store.CreateContext())
        {
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
            cached.PayloadJson = "{\"displayName\":\"Newer local edit\"}";
            await context.SaveChangesAsync();
        }

        SyncEnvelope durable = await DurableEnvelopeAsync(fixture, operationId);
        LaravelPushBatchResult result = await fixture.Connector.PushBatchAsync([durable], CancellationToken.None);

        Assert.Equal("applied", Assert.Single(result.Results).Status);
        Assert.Equal(2, fixture.Handler.Requests.Count);
        Assert.Equal(fixture.Handler.Requests[0].BodyText, fixture.Handler.Requests[1].BodyText);
        using JsonDocument body = JsonDocument.Parse(fixture.Handler.Requests[0].BodyText!);
        JsonElement operation = body.RootElement.GetProperty("operations")[0];
        Assert.Equal("Synthetic record", operation.GetProperty("payload").GetProperty("displayName").GetString());
        Assert.False(operation.TryGetProperty("desktopCreatePayloadSnapshot", out _));
        Assert.False(operation.TryGetProperty("desktopSaveRequestSha256", out _));
    }

    private static async Task<SyncEnvelope> DurableEnvelopeAsync(ConnectorFixture fixture, Guid operationId) =>
        JsonSerializer.Deserialize<SyncEnvelope>((await ReadOutboxOperationAsync(fixture, operationId)).EnvelopeJson)!;

    private static async Task<OutboxOperation> ReadOutboxOperationAsync(ConnectorFixture fixture, Guid operationId)
    {
        await using LocalStoreDbContext context = fixture.Harness.Store.CreateContext();
        return await context.OutboxOperations.SingleAsync(item => item.OperationId == operationId);
    }

    [Fact]
    public async Task PushBatchAsync_WithTimeout_UsesBoundedRetryAndLeavesOperationPending()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => throw new TimeoutException("synthetic timeout"));
        SyncEnvelope envelope = await fixture.Harness.SeedCreateAsync(SourceId, Guid.NewGuid(), Guid.NewGuid());

        LaravelSyncException exception = await Assert.ThrowsAsync<LaravelSyncException>(() =>
            fixture.Connector.PushBatchAsync([envelope], CancellationToken.None));

        Assert.True(exception.IsTransient);
        Assert.Equal("timeout", exception.ErrorCode);
        Assert.Equal(3, fixture.Handler.Requests.Count);
        Assert.Equal("Pending", await OutboxStatusAsync(fixture, envelope.OperationId));
    }

    [Fact]
    public async Task PushBatchAsync_WithCancellation_DoesNotRetryOrAcknowledgeOperation()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse("{}"));
        SyncEnvelope envelope = await fixture.Harness.SeedCreateAsync(SourceId, Guid.NewGuid(), Guid.NewGuid());
        using CancellationTokenSource cancellation = new();
        cancellation.Cancel();

        await Assert.ThrowsAnyAsync<OperationCanceledException>(() =>
            fixture.Connector.PushBatchAsync([envelope], cancellation.Token));

        Assert.Empty(fixture.Handler.Requests);
        Assert.Equal("Pending", await OutboxStatusAsync(fixture, envelope.OperationId));
    }

    [Fact]
    public async Task PushBatchAsync_WithSensitiveFailureData_DoesNotLogTokenPayloadOrResponseSecrets()
    {
        const string syntheticPii = "synthetic-private-display-name";
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ =>
            JsonResponse($"{{\"message\":\"{Token} {syntheticPii}\"}}", HttpStatusCode.InternalServerError));
        SyncEnvelope envelope = await fixture.Harness.SeedCreateAsync(SourceId, Guid.NewGuid(), Guid.NewGuid());

        LaravelSyncException exception = await Assert.ThrowsAsync<LaravelSyncException>(() =>
            fixture.Connector.PushBatchAsync([envelope], CancellationToken.None));

        Assert.NotEmpty(fixture.Logger.Messages);
        Assert.All(fixture.Logger.Messages, message =>
        {
            Assert.DoesNotContain(Token, message, StringComparison.Ordinal);
            Assert.DoesNotContain(syntheticPii, message, StringComparison.Ordinal);
            Assert.DoesNotContain("Synthetic record", message, StringComparison.Ordinal);
        });
        Assert.DoesNotContain(Token, exception.Message, StringComparison.Ordinal);
        Assert.DoesNotContain(syntheticPii, exception.Message, StringComparison.Ordinal);
    }

    [Fact]
    public async Task PullAsync_WithCursorPagesAndTombstone_CommitsEveryPageAndPreservesDeletion()
    {
        Guid clientUuid = Guid.NewGuid();
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(request =>
        {
            if (request.PathAndQuery.Contains("cursor=cursor-10", StringComparison.Ordinal))
            {
                return JsonResponse(
                    $"{{\"sourceId\":\"{SourceId}\",\"changes\":[{{\"change_log_id\":11,\"table_name\":\"synthetic.records\",\"primary_key\":\"canonical-11\",\"operation\":\"create\",\"client_uuid\":\"{clientUuid}\",\"row_version\":\"11\",\"row_version_source\":\"row_version\",\"soft_delete\":false,\"changed_at\":\"2026-11-25T10:00:00Z\",\"data\":{{\"displayName\":\"Remote synthetic\"}},\"tombstone\":null}}],\"requires_full_reconciliation\":false,\"reason\":null,\"has_more\":true,\"next_cursor\":\"cursor-11\",\"server_time\":\"2026-11-25T10:00:00Z\"}}");
            }

            return JsonResponse(
                $"{{\"sourceId\":\"{SourceId}\",\"changes\":[{{\"change_log_id\":12,\"table_name\":\"synthetic.records\",\"primary_key\":\"canonical-11\",\"operation\":\"delete\",\"client_uuid\":\"{clientUuid}\",\"row_version\":\"12\",\"row_version_source\":\"row_version\",\"soft_delete\":true,\"changed_at\":\"2026-11-25T10:01:00Z\",\"data\":null,\"tombstone\":{{\"table_name\":\"synthetic.records\",\"primary_key\":\"canonical-11\",\"client_uuid\":\"{clientUuid}\",\"row_version\":\"12\",\"deleted_at\":\"2026-11-25T10:01:00Z\",\"deleted_by_device_id\":\"remote-device\"}}}}],\"requires_full_reconciliation\":false,\"reason\":null,\"has_more\":false,\"next_cursor\":\"cursor-12\",\"server_time\":\"2026-11-25T10:01:00Z\"}}");
        });
        await fixture.Cursors.CommitPageAsync(
            SourceId,
            "changes",
            CursorTests.Page(10, "snapshot-seeded", "cursor-10", Guid.NewGuid(), completesReconciliation: true),
            CancellationToken.None);

        LaravelPullResult result = await fixture.Connector.PullAsync(CancellationToken.None);

        Assert.Equal(2, result.PageCount);
        Assert.Equal(2, result.Changes.Count);
        Assert.Equal("remote-device", result.Changes[1].Tombstone!.DeletedByDeviceId);
        Assert.Equal("cursor-12", (await fixture.Cursors.GetAsync(SourceId)).Cursor);
        Assert.Equal(2, fixture.Handler.Requests.Count);
        Assert.Contains("cursor=cursor-11", fixture.Handler.Requests[1].PathAndQuery, StringComparison.Ordinal);
        await using LocalStoreDbContext context = fixture.Harness.Store.CreateContext();
        CachedEntity deleted = await context.CachedEntities.IgnoreQueryFilters().SingleAsync(entity => entity.ClientUuid == clientUuid);
        Assert.Equal("canonical-11", deleted.CanonicalId);
        Assert.Equal("12", deleted.RowVersion);
        Assert.Equal("remote-device", deleted.DeletedByDeviceId);
        Assert.NotNull(deleted.DeletedAtUtc);
    }

    [Fact]
    public async Task PullAsync_WithSnapshotMismatch_DiscardsOnlySnapshotAndStartsFreshReconciliation()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(request =>
        {
            if (request.PathAndQuery.Contains("snapshot_id=old-snapshot", StringComparison.Ordinal))
            {
                return JsonResponse(
                    $"{{\"sourceId\":\"{SourceId}\",\"snapshot_id\":null,\"records\":[],\"requires_full_reconciliation\":true,\"reason\":\"invalid_snapshot\",\"has_more\":false,\"next_page_cursor\":null,\"next_cursor\":null,\"change_range\":null,\"server_time\":\"2026-11-25T10:00:00Z\"}}");
            }

            return JsonResponse(
                $"{{\"sourceId\":\"{SourceId}\",\"snapshot_id\":\"new-snapshot\",\"records\":[],\"requires_full_reconciliation\":false,\"reason\":null,\"has_more\":false,\"next_page_cursor\":null,\"next_cursor\":\"cursor-60\",\"change_range\":{{\"after_change_log_id\":60,\"through_change_log_id\":60}},\"server_time\":\"2026-11-25T10:00:00Z\"}}");
        });
        await fixture.Cursors.CommitPageAsync(
            SourceId,
            "changes",
            CursorTests.Page(50, "old-snapshot", "old-page", Guid.NewGuid(), completesReconciliation: false),
            CancellationToken.None);

        LaravelPullResult result = await fixture.Connector.PullAsync(CancellationToken.None);

        Assert.Equal(2, fixture.Handler.Requests.Count);
        Assert.Contains("snapshot_id=old-snapshot", fixture.Handler.Requests[0].PathAndQuery, StringComparison.Ordinal);
        Assert.Contains("page_cursor=old-page", fixture.Handler.Requests[0].PathAndQuery, StringComparison.Ordinal);
        Assert.DoesNotContain("snapshot_id=", fixture.Handler.Requests[1].PathAndQuery, StringComparison.Ordinal);
        Assert.DoesNotContain("page_cursor=", fixture.Handler.Requests[1].PathAndQuery, StringComparison.Ordinal);
        CursorState state = await fixture.Cursors.GetAsync(SourceId);
        Assert.Equal("new-snapshot", state.SnapshotId);
        Assert.Equal("cursor-60", state.Cursor);
        Assert.Equal(ReconciliationPhase.Reconciled, state.Phase);
        Assert.Equal(1, result.PageCount);
    }

    [Fact]
    public async Task UploadAttachmentAsync_WithExistingChunk_UploadsOnlyMissingChunksWithChecksumsAndCompletes()
    {
        byte[] content = [1, 2, 3, 4, 5, 6, 7];
        Guid operationId = Guid.NewGuid();
        Guid attachmentUuid = Guid.NewGuid();
        string checksum = Convert.ToHexString(SHA256.HashData(content));
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(request =>
        {
            if (request.Method == HttpMethod.Post && request.PathAndQuery == "/api/desktop/v1/attachments")
            {
                return JsonResponse(AttachmentStatusJson(attachmentUuid, operationId, checksum, [0], [1, 2], false));
            }

            if (request.Method == HttpMethod.Put)
            {
                return JsonResponse(AttachmentStatusJson(attachmentUuid, operationId, checksum, [0, 1, 2], [], false));
            }

            if (request.Method == HttpMethod.Post && request.PathAndQuery.EndsWith("/complete", StringComparison.Ordinal))
            {
                return JsonResponse(AttachmentStatusJson(attachmentUuid, operationId, checksum, [0, 1, 2], [], true));
            }

            return JsonResponse("{}", HttpStatusCode.NotFound);
        });
        LaravelAttachmentManifest manifest = Manifest(operationId, attachmentUuid, content.LongLength, checksum);

        LaravelAttachmentStatus completed = await fixture.Connector.UploadAttachmentAsync(
            manifest,
            new MemoryStream(content, writable: false),
            CancellationToken.None);

        Assert.True(completed.Completed);
        List<RecordedRequest> chunks = fixture.Handler.Requests.Where(request => request.Method == HttpMethod.Put).ToList();
        Assert.Equal(2, chunks.Count);
        Assert.Equal("/1", chunks[0].PathAndQuery[^2..]);
        Assert.Equal("/2", chunks[1].PathAndQuery[^2..]);
        Assert.Equal([4, 5, 6], chunks[0].Body);
        Assert.Equal([7], chunks[1].Body);
        Assert.Equal(Convert.ToHexString(SHA256.HashData(new byte[] { 4, 5, 6 })), chunks[0].Header("X-Chunk-Sha256"));
        Assert.Equal(Convert.ToHexString(SHA256.HashData(new byte[] { 7 })), chunks[1].Header("X-Chunk-Sha256"));
        Assert.NotEqual(operationId.ToString(), chunks[0].Header("X-Operation-Id"));
        Assert.NotEqual(chunks[0].Header("X-Operation-Id"), chunks[1].Header("X-Operation-Id"));
        Assert.Single(fixture.Handler.Requests, request => request.PathAndQuery.EndsWith("/complete", StringComparison.Ordinal));
    }

    [Fact]
    public async Task UploadAttachmentAsync_WithWrongLocalChecksum_DoesNotSendAnyRequest()
    {
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => JsonResponse("{}"));
        byte[] content = [9, 8, 7];
        LaravelAttachmentManifest manifest = Manifest(Guid.NewGuid(), Guid.NewGuid(), content.LongLength, new string('0', 64));

        await Assert.ThrowsAsync<InvalidDataException>(() => fixture.Connector.UploadAttachmentAsync(
            manifest,
            new MemoryStream(content, writable: false),
            CancellationToken.None));

        Assert.Empty(fixture.Handler.Requests);
    }

    [Fact]
    public async Task DownloadAttachmentAsync_WithMatchingChecksum_WritesContentAfterVerification()
    {
        byte[] content = [3, 1, 4, 1, 5];
        Guid attachmentUuid = Guid.NewGuid();
        string checksum = Convert.ToHexString(SHA256.HashData(content));
        await using ConnectorFixture fixture = await ConnectorFixture.CreateAsync(_ => new HttpResponseMessage(HttpStatusCode.OK)
        {
            Content = new ByteArrayContent(content)
        });
        using MemoryStream destination = new();

        await fixture.Connector.DownloadAttachmentAsync(
            attachmentUuid,
            checksum,
            destination,
            CancellationToken.None);

        Assert.Equal(content, destination.ToArray());
        Assert.Equal($"/api/desktop/v1/attachments/{attachmentUuid}/content", fixture.Handler.Requests.Single().PathAndQuery);
    }

    [Fact]
    public void CertificatePinValidator_WithMismatchedPin_RejectsCertificate()
    {
        using CertificateFixture certificates = new();
        CertificatePinValidator validator = new(certificates.OtherPin);

        bool valid = validator.Validate(certificates.Certificate, SslPolicyErrors.None);

        Assert.False(valid);
    }

    [Fact]
    public void CertificatePinValidator_WithCurrentOrPreviousPin_AcceptsRotationWithoutTrustBypass()
    {
        using CertificateFixture certificates = new();
        CertificatePinValidator current = new(certificates.CertificatePin, certificates.OtherPin);
        CertificatePinValidator previous = new(certificates.OtherPin, certificates.CertificatePin);

        Assert.True(current.Validate(certificates.Certificate, SslPolicyErrors.None));
        Assert.True(previous.Validate(certificates.Certificate, SslPolicyErrors.None));
        Assert.False(current.Validate(certificates.Certificate, SslPolicyErrors.RemoteCertificateChainErrors));
    }

    private static async Task<string> OutboxStatusAsync(ConnectorFixture fixture, Guid operationId)
    {
        await using LocalStoreDbContext context = fixture.Harness.Store.CreateContext();
        return (await context.OutboxOperations.SingleAsync(operation => operation.OperationId == operationId)).Status;
    }

    private static LaravelAttachmentManifest Manifest(
        Guid operationId,
        Guid attachmentUuid,
        long fileSize,
        string checksum) => new()
    {
        OperationId = operationId,
        AttachmentUuid = attachmentUuid,
        EntityType = "synthetic.records",
        PrimaryKey = "canonical-42",
        OriginalFileName = "synthetic.bin",
        MimeType = "text/plain",
        FileSize = fileSize,
        Sha256 = checksum,
        ChunkSize = 3,
        TotalChunks = (int)Math.Ceiling(fileSize / 3d)
    };

    private static string PushResultJson(Guid operationId, Guid clientUuid) =>
        $"{{\"results\":[{{\"operationId\":\"{operationId}\",\"status\":\"applied\",\"clientUuid\":\"{clientUuid}\",\"canonicalId\":\"canonical-{clientUuid:N}\",\"rowVersion\":\"server-row-1\",\"baseVersion\":1,\"conflict\":null}}],\"retentionWarnings\":[],\"server_time\":\"2026-11-25T10:00:00Z\"}}";

    private static string ConflictResultJson(Guid operationId, Guid clientUuid) =>
        $"{{\"results\":[{{\"operationId\":\"{operationId}\",\"status\":\"conflict\",\"clientUuid\":\"{clientUuid}\",\"canonicalId\":\"canonical-{clientUuid:N}\",\"rowVersion\":null,\"baseVersion\":null,\"conflict\":{{\"conflictUuid\":\"{ServerConflictUuid}\",\"type\":\"VersionMismatch\"}}}}],\"retentionWarnings\":[],\"server_time\":\"2026-11-25T10:00:00Z\"}}";

    private static string AttachmentStatusJson(
        Guid attachmentUuid,
        Guid operationId,
        string checksum,
        int[] received,
        int[] missing,
        bool completed) =>
        $"{{\"attachmentUuid\":\"{attachmentUuid}\",\"operationId\":\"{operationId}\",\"entityType\":\"synthetic.records\",\"primaryKey\":\"canonical-42\",\"clientUuid\":null,\"attachmentReferenceKind\":null,\"canonicalAttachmentId\":\"{attachmentUuid}\",\"originalFileName\":\"synthetic.bin\",\"mimeType\":\"text/plain\",\"fileSize\":7,\"sha256\":\"{checksum}\",\"chunkSize\":3,\"totalChunks\":3,\"receivedChunks\":{JsonSerializer.Serialize(received)},\"missingChunks\":{JsonSerializer.Serialize(missing)},\"status\":\"{(completed ? "completed" : "uploading")}\",\"completed\":{completed.ToString().ToLowerInvariant()},\"completedAt\":null,\"downloadUrl\":null,\"createdAt\":\"2026-11-25T10:00:00Z\",\"updatedAt\":\"2026-11-25T10:00:00Z\"}}";

    private static HttpResponseMessage JsonResponse(string json, HttpStatusCode statusCode = HttpStatusCode.OK) => new(statusCode)
    {
        Content = new StringContent(json, Encoding.UTF8, "application/json")
    };

    private sealed class ConnectorFixture : IAsyncDisposable
    {
        private ConnectorFixture(
            SynchronizationTestHarness harness,
            RecordingHttpMessageHandler handler,
            RecordingLogger<LaravelSyncConnector> logger,
            LaravelSyncConnector connector,
            CursorStore cursors)
        {
            Harness = harness;
            Handler = handler;
            Logger = logger;
            Connector = connector;
            Cursors = cursors;
        }

        public SynchronizationTestHarness Harness { get; }

        public RecordingHttpMessageHandler Handler { get; }

        public RecordingLogger<LaravelSyncConnector> Logger { get; }

        public LaravelSyncConnector Connector { get; }

        public CursorStore Cursors { get; }

        public static async Task<ConnectorFixture> CreateAsync(
            Func<RecordedRequest, HttpResponseMessage> responder,
            CommitCrashInterceptor? commitInterceptor = null)
        {
            SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync(commitInterceptor);
            RecordingHttpMessageHandler handler = new(responder);
            FakeSecretStore secrets = new();
            secrets.SetUtf8(SecretTargets.LaravelDeviceToken(SourceId), Token);
            CursorStore cursors = new(harness.Store, new LaravelChangePageApplier(), TimeProvider.System);
            ClientIdentityMapStore identities = new(harness.Store, TimeProvider.System);
            RecordingLogger<LaravelSyncConnector> logger = new();
            LaravelSyncConnector connector = new(
                new FakeHttpClientFactory(handler),
                new LaravelConnectorOptions
                {
                    SourceId = SourceId,
                    DeviceId = "synthetic-device",
                    AppVersion = "1.0.0",
                    MaxAttempts = 3,
                    PullPageSize = 200
                },
                harness.Store,
                cursors,
                identities,
                secrets,
                new RetryPolicy(
                    new RetryOptions
                    {
                        InitialDelay = TimeSpan.FromMilliseconds(1),
                        MaximumDelay = TimeSpan.FromMilliseconds(1)
                    },
                    () => 0),
                TimeProvider.System,
                logger);
            return new ConnectorFixture(harness, handler, logger, connector, cursors);
        }

        public ValueTask DisposeAsync() => Harness.DisposeAsync();
    }

    private sealed class FakeHttpClientFactory(RecordingHttpMessageHandler handler) : ILaravelHttpClientFactory
    {
        public Task<HttpClient> CreateAsync(CancellationToken cancellationToken) => Task.FromResult(new HttpClient(handler, disposeHandler: false)
        {
            BaseAddress = new Uri("https://synthetic.invalid/api/desktop/v1/"),
            Timeout = TimeSpan.FromSeconds(5)
        });
    }

    private sealed class RecordingHttpMessageHandler(Func<RecordedRequest, HttpResponseMessage> responder) : HttpMessageHandler
    {
        public List<RecordedRequest> Requests { get; } = [];

        protected override async Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            byte[] body = request.Content is null
                ? []
                : await request.Content.ReadAsByteArrayAsync(cancellationToken);
            Dictionary<string, string> headers = request.Headers.ToDictionary(header => header.Key, header => string.Join(",", header.Value));
            if (request.Content is not null)
            {
                foreach (KeyValuePair<string, IEnumerable<string>> header in request.Content.Headers)
                {
                    headers[header.Key] = string.Join(",", header.Value);
                }
            }

            RecordedRequest recorded = new(
                request.Method,
                request.RequestUri?.PathAndQuery ?? string.Empty,
                headers,
                body);
            Requests.Add(recorded);
            return responder(recorded);
        }
    }

    private sealed record RecordedRequest(
        HttpMethod Method,
        string PathAndQuery,
        IReadOnlyDictionary<string, string> Headers,
        byte[] Body)
    {
        public string? BodyText => Body.Length == 0 ? null : Encoding.UTF8.GetString(Body);

        public string Header(string name) => Headers.TryGetValue(name, out string? value)
            ? value
            : throw new KeyNotFoundException($"The synthetic request header {name} was not recorded.");
    }

    private sealed class FakeSecretStore : ISecretStore
    {
        private readonly Dictionary<string, byte[]> _values = new(StringComparer.Ordinal);

        public void SetUtf8(string target, string value) => _values[target] = Encoding.UTF8.GetBytes(value);

        public void SetBytes(string target, byte[] value) => _values[target] = value.ToArray();

        public byte[]? Read(string target) => _values.TryGetValue(target, out byte[]? value) ? value.ToArray() : null;

        public void Remove(string target) => _values.Remove(target);
    }

    private sealed class RecordingLogger<T> : ILogger<T>
    {
        public List<string> Messages { get; } = [];

        public IDisposable? BeginScope<TState>(TState state) where TState : notnull => null;

        public bool IsEnabled(LogLevel logLevel) => true;

        public void Log<TState>(
            LogLevel logLevel,
            EventId eventId,
            TState state,
            Exception? exception,
            Func<TState, Exception?, string> formatter) => Messages.Add(formatter(state, exception));
    }

    private sealed class CertificateFixture : IDisposable
    {
        private readonly RSA _key;

        public CertificateFixture()
        {
            _key = RSA.Create(2048);
            CertificatePin = Convert.ToHexString(SHA256.HashData(_key.ExportSubjectPublicKeyInfo()));
            CertificateRequest request = new(
                "CN=synthetic-laravel-pin-test",
                _key,
                HashAlgorithmName.SHA256,
                RSASignaturePadding.Pkcs1);
            Certificate = request.CreateSelfSigned(
                DateTimeOffset.Parse("2026-11-24T00:00:00Z"),
                DateTimeOffset.Parse("2027-11-24T00:00:00Z"));
            using RSA otherKey = RSA.Create(2048);
            OtherPin = Convert.ToHexString(SHA256.HashData(otherKey.ExportSubjectPublicKeyInfo()));
        }

        public X509Certificate2 Certificate { get; }

        public string CertificatePin { get; }

        public string OtherPin { get; }

        public void Dispose()
        {
            Certificate.Dispose();
            _key.Dispose();
        }
    }

    private static async Task SeedPendingOutboxRowAsync(
        SynchronizationTestHarness harness,
        SyncEnvelope envelope,
        string operationType)
    {
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        bool hasCached = await context.CachedEntities.IgnoreQueryFilters()
            .AnyAsync(item => item.ClientUuid == envelope.Entity.ClientUuid);
        if (!hasCached)
        {
            context.CachedEntities.Add(new CachedEntity
            {
                ClientUuid = envelope.Entity.ClientUuid,
                SourceId = envelope.SourceId.Value,
                EntityType = envelope.Entity.EntityType,
                CanonicalId = envelope.Entity.CanonicalId,
                PayloadJson = "{}",
                SearchTextNormalized = string.Empty,
                RowVersion = envelope.RowVersion ?? "1",
                CreatedAtUtc = envelope.OccurredAtUtc,
                UpdatedAtUtc = envelope.OccurredAtUtc
            });
        }

        context.OutboxOperations.Add(new OutboxOperation
        {
            OperationId = envelope.OperationId,
            SourceId = envelope.SourceId.Value,
            DeviceId = envelope.DeviceId,
            EntityType = envelope.Entity.EntityType,
            ClientUuid = envelope.Entity.ClientUuid,
            OperationType = operationType,
            EnvelopeJson = JsonSerializer.Serialize(envelope),
            Status = "Pending",
            CreatedAtUtc = envelope.OccurredAtUtc
        });
        context.LocalChangeLog.Add(new LocalChangeLogEntry
        {
            OperationId = envelope.OperationId,
            SourceId = envelope.SourceId.Value,
            EntityType = envelope.Entity.EntityType,
            ClientUuid = envelope.Entity.ClientUuid,
            OperationType = operationType,
            RowVersion = envelope.RowVersion,
            PayloadJson = JsonSerializer.Serialize(envelope),
            DeviceId = envelope.DeviceId,
            OccurredAtUtc = envelope.OccurredAtUtc
        });
        await context.SaveChangesAsync();
    }

}
