using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Repositories;
using Alhayah.LocalData.Services;
using Microsoft.EntityFrameworkCore;
using Xunit;

namespace Alhayah.LocalData.Tests;

public sealed class CommitSequenceTests
{
    private const string SourceId = "laravel:synthetic-installation";

    private static readonly Guid FirstInCommitOrder = Guid.Parse("ffffffff-0000-4000-8000-000000000001");
    private static readonly Guid SecondInCommitOrder = Guid.Parse("00000001-0000-4000-8000-000000000002");

    [Fact]
    public async Task LoadPendingAsync_OrdersByDurableChangeId_WhenCreatedAtUtcIsIdenticalAndOperationIdsDisagree()
    {
        using LocalStoreTestHarness harness = new();
        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            UnitOfWork unitOfWork = new(context);
            await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(FirstInCommitOrder, Guid.NewGuid(), SyncOperationType.Create),
                "{\"display_name\":\"Synthetic first\"}",
                "Synthetic first",
                LocalStoreTestHarness.Audit);
            await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(SecondInCommitOrder, Guid.NewGuid(), SyncOperationType.Create),
                "{\"display_name\":\"Synthetic second\"}",
                "Synthetic second",
                LocalStoreTestHarness.Audit);
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxCommitSequence sequence = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.Equal([FirstInCommitOrder, SecondInCommitOrder], sequence.Sequenced.Select(item => item.Operation.OperationId));
        Assert.Equal([1L, 2L], sequence.Sequenced.Select(item => item.ChangeId));
        Assert.Empty(sequence.UnsequencedOperations);
        Assert.Equal(2, await verification.OutboxOperations.CountAsync(item => item.Status == "Pending"));
        Assert.True(string.CompareOrdinal(
            FirstInCommitOrder.ToString(),
            SecondInCommitOrder.ToString()) > 0);
    }

    [Fact]
    public async Task UnitOfWork_PersistsDurableReceiptAndCreateSnapshot_InBothOutboxAndChangeLog()
    {
        using LocalStoreTestHarness harness = new();
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            await new UnitOfWork(context).CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(operationId, clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic committed\"}",
                "Synthetic committed",
                LocalStoreTestHarness.Audit);
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxOperation outbox = await verification.OutboxOperations.SingleAsync();
        LocalChangeLogEntry change = await verification.LocalChangeLog.SingleAsync();
        Assert.Equal(outbox.EnvelopeJson, change.PayloadJson);
        using JsonDocument document = JsonDocument.Parse(change.PayloadJson);
        JsonElement metadata = document.RootElement;
        Assert.Equal(64, metadata.GetProperty("desktopSaveRequestSha256").GetString()!.Length);
        Assert.Equal(
            "Synthetic committed",
            metadata.GetProperty("desktopCreatePayloadSnapshot").GetProperty("display_name").GetString());
    }

    [Fact]
    public async Task UnitOfWork_WhenIdenticalRequestIsResubmitted_ReplaysCommittedOperationWithoutSecondWrite()
    {
        using LocalStoreTestHarness harness = new();
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope envelope = LocalStoreTestHarness.CreateEnvelope(operationId, clientUuid, SyncOperationType.Create);
        CachedEntity first;

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            first = await new UnitOfWork(context).CreateAsync(
                envelope, "{\"display_name\":\"Synthetic replay\"}", "Synthetic replay", LocalStoreTestHarness.Audit);
        }

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            CachedEntity replayed = await new UnitOfWork(context).CreateAsync(
                envelope, "{\"display_name\":\"Synthetic replay\"}", "Synthetic replay", LocalStoreTestHarness.Audit);
            Assert.Equal(first.ClientUuid, replayed.ClientUuid);
            Assert.Equal(first.RowVersion, replayed.RowVersion);
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        Assert.Equal(1, await verification.OutboxOperations.CountAsync());
        Assert.Equal(1, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(1, await verification.AuditEntries.CountAsync());
        Assert.Single(await verification.CachedEntities.ToArrayAsync());
    }

    [Fact]
    public async Task UnitOfWork_WhenOperationIdCarriesADifferentRequest_IsRejectedWithoutAnyWrite()
    {
        using LocalStoreTestHarness harness = new();
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        string originalRowVersion;

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            CachedEntity created = await new UnitOfWork(context).CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(operationId, clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic original\"}",
                "Synthetic original",
                LocalStoreTestHarness.Audit);
            originalRowVersion = created.RowVersion!;
        }

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            SyncEnvelope different = LocalStoreTestHarness.CreateEnvelope(
                operationId,
                clientUuid,
                SyncOperationType.Update,
                originalRowVersion,
                [LocalStoreTestHarness.CreateDisplayNamePatch("Synthetic original", "Synthetic different")]);
            await Assert.ThrowsAsync<DbUpdateException>(() => new UnitOfWork(context).PatchAsync(
                different, "Synthetic different", LocalStoreTestHarness.Audit));
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        Assert.Equal(1, await verification.OutboxOperations.CountAsync());
        Assert.Equal(1, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(1, await verification.AuditEntries.CountAsync());
        CachedEntity unchanged = await verification.CachedEntities.SingleAsync();
        Assert.Equal(originalRowVersion, unchanged.RowVersion);
        Assert.Contains("Synthetic original", unchanged.PayloadJson, StringComparison.Ordinal);
    }

    [Fact]
    public async Task CommittedSponsorshipCreate_WhenTheCallerStatesADifferentCreatePayload_StoresOnlyTheAuthoritativeBody()
    {
        using LocalStoreTestHarness harness = new();
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        const string committedPayload = "{\"notes\":\"synthetic-committed-body\"}";

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            await new UnitOfWork(context).CreateAsync(
                SponsorshipCreateEnvelope(operationId, clientUuid, JsonSerializer.SerializeToElement(
                    new { notes = "synthetic-client-chosen-body" })),
                committedPayload,
                "Synthetic sponsorship create",
                LocalStoreTestHarness.Audit);
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxOperation stored = await verification.OutboxOperations.SingleAsync();
        SyncEnvelope committed = JsonSerializer.Deserialize<SyncEnvelope>(stored.EnvelopeJson)!;
        Assert.False(committed.ExtensionData!.ContainsKey(SyncRequestMetadata.SponsorshipCreatePayload));
        Assert.DoesNotContain("synthetic-client-chosen-body", stored.EnvelopeJson, StringComparison.Ordinal);
        Assert.Equal(
            "synthetic-committed-body",
            committed.ExtensionData[SyncRequestMetadata.CreatePayloadSnapshot].GetProperty("notes").GetString());
    }

    [Fact]
    public async Task CommittedSponsorshipCreate_WhenTheCallerStatesTheSameCreatePayload_KeepsThatKeyForRetry()
    {
        using LocalStoreTestHarness harness = new();
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        const string committedPayload = "{\"notes\":\"synthetic-committed-body\"}";

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            await new UnitOfWork(context).CreateAsync(
                SponsorshipCreateEnvelope(operationId, clientUuid, JsonSerializer.SerializeToElement(
                    new { notes = "synthetic-committed-body" })),
                committedPayload,
                "Synthetic sponsorship create",
                LocalStoreTestHarness.Audit);
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        SyncEnvelope committed = JsonSerializer.Deserialize<SyncEnvelope>(
            (await verification.OutboxOperations.SingleAsync()).EnvelopeJson)!;
        Assert.Equal(
            "synthetic-committed-body",
            committed.ExtensionData![SyncRequestMetadata.SponsorshipCreatePayload].GetProperty("notes").GetString());
    }

    /// <summary>
    /// A sponsorship create whose envelope already carries a stated create payload, which is the shape an internal
    /// caller can produce. The entity type is what makes the committed body consult that key at all.
    /// </summary>
    private static SyncEnvelope SponsorshipCreateEnvelope(Guid operationId, Guid clientUuid, JsonElement statedCreatePayload) =>
        LocalStoreTestHarness.CreateEnvelope(operationId, clientUuid, SyncOperationType.Create) with
        {
            Entity = new EntityDescriptor
            {
                EntityType = EntityTypes.Sponsorship,
                ClientUuid = clientUuid,
                CanonicalId = null,
                References = []
            },
            ExtensionData = new Dictionary<string, JsonElement>
            {
                [SyncRequestMetadata.SponsorshipCreatePayload] = statedCreatePayload
            }
        };

    [Fact]
    public async Task SyncCommitSequence_WhenPendingRowHasNoChangeLog_LeavesItPendingAndBlocksItsChain()
    {
        using LocalStoreTestHarness harness = new();
        Guid clientUuid = Guid.NewGuid();
        Guid sequencedOperationId = Guid.NewGuid();
        Guid unsequencedOperationId = Guid.NewGuid();

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            CachedEntity created = await new UnitOfWork(context).CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(sequencedOperationId, clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic sequenced\"}",
                "Synthetic sequenced",
                LocalStoreTestHarness.Audit);
            context.OutboxOperations.Add(new OutboxOperation
            {
                OperationId = unsequencedOperationId,
                SourceId = SourceId,
                DeviceId = "synthetic-device",
                EntityType = created.EntityType,
                ClientUuid = created.ClientUuid,
                OperationType = "Create",
                EnvelopeJson = created.PayloadJson,
                Status = "Pending",
                CreatedAtUtc = created.CreatedAtUtc
            });
            await context.SaveChangesAsync();
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxCommitSequence sequence = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.Equal([unsequencedOperationId], sequence.UnsequencedOperations.Select(item => item.OperationId));
        Assert.Equal([sequencedOperationId], sequence.Sequenced.Select(item => item.Operation.OperationId));
        Assert.Empty(SyncCommitSequence.SelectSendable(sequence));
        Assert.Equal(2, await verification.OutboxOperations.CountAsync(item => item.Status == "Pending"));
    }

    [Fact]
    public async Task SyncCommitSequence_WhenPredecessorIsSent_ReleasesOnlyTheImmediateSuccessorOfThatChain()
    {
        using LocalStoreTestHarness harness = new();
        Guid clientUuid = Guid.NewGuid();
        Guid[] chain = [Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid()];
        Guid unrelatedOperationId = Guid.NewGuid();
        string rowVersion;

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            UnitOfWork unitOfWork = new(context);
            CachedEntity created = await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(chain[0], clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic chain head\"}",
                "Synthetic chain head",
                LocalStoreTestHarness.Audit);
            rowVersion = created.RowVersion!;
        }

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            UnitOfWork unitOfWork = new(context);
            for (int index = 1; index < chain.Length; index++)
            {
                CachedEntity current = await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid);
                CachedEntity patched = await unitOfWork.PatchAsync(
                    LocalStoreTestHarness.CreateEnvelope(
                        chain[index],
                        clientUuid,
                        SyncOperationType.Update,
                        current.RowVersion,
                        [LocalStoreTestHarness.CreateDisplayNamePatch("Synthetic chain head", $"Synthetic chain {index}")]),
                    $"Synthetic chain {index}",
                    LocalStoreTestHarness.Audit);
                rowVersion = patched.RowVersion!;
            }

            await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(unrelatedOperationId, Guid.NewGuid(), SyncOperationType.Create),
                "{\"display_name\":\"Synthetic unrelated\"}",
                "Synthetic unrelated",
                LocalStoreTestHarness.Audit);
        }

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            OutboxCommitSequence blocked = await SyncCommitSequence.LoadPendingAsync(context, SourceId);
            Assert.Equal(
                [chain[0], unrelatedOperationId],
                SyncCommitSequence.SelectSendable(blocked).Select(item => item.OperationId));

            (await context.OutboxOperations.SingleAsync(item => item.OperationId == chain[0])).Status = "Sent";
            await context.SaveChangesAsync();
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxCommitSequence released = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.Equal(
            [chain[1], unrelatedOperationId],
            SyncCommitSequence.SelectSendable(released).Select(item => item.OperationId));
        Assert.NotNull(rowVersion);
    }

    [Fact]
    public async Task TryRebaseSuccessorAsync_WithPriorFailedAttempt_KeepsRetryWindowAndAdvancesBaseVersion()
    {
        using LocalStoreTestHarness harness = new();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        DateTimeOffset attemptTime = DateTimeOffset.Parse("2026-11-25T09:30:00Z");
        string rowVersion;

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            UnitOfWork unitOfWork = new(context);
            CachedEntity created = await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(createId, clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic rebase head\"}",
                "Synthetic rebase head",
                LocalStoreTestHarness.Audit);
            rowVersion = created.RowVersion!;
            await unitOfWork.PatchAsync(
                LocalStoreTestHarness.CreateEnvelope(
                    patchId,
                    clientUuid,
                    SyncOperationType.Update,
                    rowVersion,
                    [LocalStoreTestHarness.CreateDisplayNamePatch("Synthetic rebase head", "Synthetic rebased patch")]),
                "Synthetic rebased patch",
                LocalStoreTestHarness.Audit);
            OutboxOperation successor = await context.OutboxOperations.SingleAsync(item => item.OperationId == patchId);
            successor.AttemptCount = 2;
            successor.LastAttemptAtUtc = attemptTime;
            await context.SaveChangesAsync();
        }

        string changeLogPayloadBeforeRebase;
        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            changeLogPayloadBeforeRebase = (await context.LocalChangeLog
                .AsNoTracking()
                .SingleAsync(item => item.OperationId == patchId)).PayloadJson;
            bool rewritten = await SyncCommitSequence.TryRebaseSuccessorAsync(
                context, createId, "canonical-seq-7", 7UL, CancellationToken.None);
            Assert.True(rewritten);
            await context.SaveChangesAsync();
        }

        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxOperation rebased = await verification.OutboxOperations.SingleAsync(item => item.OperationId == patchId);
        SyncEnvelope envelope = JsonSerializer.Deserialize<SyncEnvelope>(rebased.EnvelopeJson)!;
        Assert.Equal(7UL, envelope.BaseVersion);
        Assert.Equal("canonical-seq-7", envelope.Entity.CanonicalId);
        Assert.Equal(attemptTime, rebased.LastAttemptAtUtc);
        Assert.Equal(2, rebased.AttemptCount);
        Assert.Equal("Pending", rebased.Status);
        Assert.Equal(
            changeLogPayloadBeforeRebase,
            (await verification.LocalChangeLog.AsNoTracking().SingleAsync(item => item.OperationId == patchId)).PayloadJson);
    }

    [Fact]
    public async Task TryRebaseSuccessorAsync_WithTheSameAckValues_ReportsNoRewriteAndKeepsTheEnvelopeByteIdentical()
    {
        using LocalStoreTestHarness harness = new();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            await context.Database.MigrateAsync();
            UnitOfWork unitOfWork = new(context);
            CachedEntity created = await unitOfWork.CreateAsync(
                LocalStoreTestHarness.CreateEnvelope(createId, clientUuid, SyncOperationType.Create),
                "{\"display_name\":\"Synthetic idempotent rebase\"}",
                "Synthetic idempotent rebase",
                LocalStoreTestHarness.Audit);
            await unitOfWork.PatchAsync(
                LocalStoreTestHarness.CreateEnvelope(
                    patchId,
                    clientUuid,
                    SyncOperationType.Update,
                    created.RowVersion!,
                    [LocalStoreTestHarness.CreateDisplayNamePatch("Synthetic idempotent rebase", "Synthetic replayed patch")]),
                "Synthetic replayed patch",
                LocalStoreTestHarness.Audit);
        }

        await using (LocalStoreDbContext context = harness.CreateContext())
        {
            Assert.True(await SyncCommitSequence.TryRebaseSuccessorAsync(
                context, createId, "canonical-seq-7", 7UL, CancellationToken.None));
            await context.SaveChangesAsync();
        }

        string envelopeAfterFirstRebase = (await ReadOutboxOperationAsync(harness, patchId)).EnvelopeJson;
        await using LocalStoreDbContext verification = harness.CreateContext();
        OutboxOperation beforeReplay = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == patchId);
        Assert.Equal("Pending", beforeReplay.Status);
        Assert.Equal(0, beforeReplay.AttemptCount);
        Assert.Null(beforeReplay.LastAttemptAtUtc);

        bool rewrittenAgain = await SyncCommitSequence.TryRebaseSuccessorAsync(
            verification, createId, "canonical-seq-7", 7UL, CancellationToken.None);
        await verification.SaveChangesAsync();

        Assert.False(rewrittenAgain);
        OutboxOperation afterReplay = await ReadOutboxOperationAsync(harness, patchId);
        Assert.Equal(envelopeAfterFirstRebase, afterReplay.EnvelopeJson);
        Assert.Equal("Pending", afterReplay.Status);
        Assert.Equal(0, afterReplay.AttemptCount);
    }

    private static async Task<OutboxOperation> ReadOutboxOperationAsync(LocalStoreTestHarness harness, Guid operationId)
    {
        await using LocalStoreDbContext context = harness.CreateContext();
        return await context.OutboxOperations.AsNoTracking()
            .SingleAsync(item => item.OperationId == operationId);
    }

    [Fact]
    public async Task LocalStoreModel_KeepsExistingCommitOrderingColumns_WithoutNewSchemaForCausalResume()
    {
        using LocalStoreTestHarness harness = new();
        await using LocalStoreDbContext context = harness.CreateContext();

        string[] outboxColumns = context.Model.FindEntityType(typeof(OutboxOperation))!
            .GetProperties().Select(item => item.GetColumnName()!).ToArray();
        string[] changeLogColumns = context.Model.FindEntityType(typeof(LocalChangeLogEntry))!
            .GetProperties().Select(item => item.GetColumnName()!).ToArray();
        string[] expectedOutboxColumns =
        [
            "operation_id", "source_id", "device_id", "entity_type", "client_uuid", "operation_type",
            "envelope_json", "status", "attempt_count", "created_at", "last_attempt_at"
        ];
        Assert.Equal(
            expectedOutboxColumns.OrderBy(name => name, StringComparer.Ordinal),
            outboxColumns.OrderBy(name => name, StringComparer.Ordinal));
        string[] expectedChangeLogColumns =
        [
            "change_id", "operation_id", "source_id", "entity_type", "client_uuid", "operation_type",
            "row_version", "payload_json", "device_id", "occurred_at"
        ];
        Assert.Equal(
            expectedChangeLogColumns.OrderBy(name => name, StringComparer.Ordinal),
            changeLogColumns.OrderBy(name => name, StringComparer.Ordinal));
        Assert.Equal(
            "change_id",
            context.Model.FindEntityType(typeof(LocalChangeLogEntry))!.FindPrimaryKey()!.Properties[0].GetColumnName());

        string repositoryRoot = FindRepositoryRoot();
        string[] migrationFiles = Directory.GetFiles(
            Path.Combine(repositoryRoot, "DesktopApp", "src", "Alhayah.LocalData", "Migrations"), "*.cs");
        string[] laterMigrations = migrationFiles
            .Select(Path.GetFileName)
            .Where(name => name is not null && !name.StartsWith("20261125000200_", StringComparison.Ordinal) &&
                !name.Equals("LocalStoreDbContextModelSnapshot.cs", StringComparison.Ordinal))
            .Where(name => ReferencesCommitOrderedTables(Path.Combine(
                repositoryRoot, "DesktopApp", "src", "Alhayah.LocalData", "Migrations", name!)))
            .ToArray();
        Assert.Empty(laterMigrations);
    }

    private static bool ReferencesCommitOrderedTables(string path)
    {
        string text = File.ReadAllText(path);
        return text.Contains("outbox_operations", StringComparison.Ordinal) ||
            text.Contains("local_change_log", StringComparison.Ordinal);
    }

    private static string FindRepositoryRoot()
    {
        DirectoryInfo? directory = new(AppContext.BaseDirectory);
        while (directory is not null)
        {
            string candidate = Path.Combine(directory.FullName, "DesktopApp", "src", "Alhayah.LocalData");
            if (Directory.Exists(candidate))
            {
                return directory.FullName;
            }

            directory = directory.Parent;
        }

        throw new DirectoryNotFoundException("The Alhayah.LocalData project directory was not found.");
    }
}
