using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Repositories;
using Alhayah.LocalData.Services;
using Alhayah.SyncService.Conflicts;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Identity;
using Alhayah.SyncService.Outbox;
using Alhayah.SyncService.Services;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Logging.Abstractions;
using Xunit;

namespace Alhayah.SyncService.Tests;

/// <summary>
/// Causal resume proofs for pending outbox writes and their acknowledgements.
/// Ordering is always the durable local_change_log sequence, never wall-clock timestamps.
/// </summary>
public sealed class CausalOutboxResumeTests
{
    private const string SourceId = "laravel:synthetic-a";
    private const string EntityType = "synthetic.records";
    private static readonly DateTimeOffset Start = DateTimeOffset.Parse("2026-11-25T02:00:00Z");
    private static readonly Guid FirstCommitGuid = Guid.Parse("ffffffff-0000-4000-8000-000000000001");
    private static readonly Guid SecondCommitGuid = Guid.Parse("00000001-0000-4000-8000-000000000002");

    [Fact]
    public async Task ProcessorPass_AttemptsPendingOperationsInDurableCommitOrder_WhenTimestampsAndOperationIdsDisagree()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid secondClientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, FirstCommitGuid, Guid.NewGuid());
        await harness.SeedCreateAsync(SourceId, SecondCommitGuid, secondClientUuid);
        FakeOutboxTransport transport = new();
        OutboxProcessor processor = CreateProcessor(harness, transport, new ManualTimeProvider(Start));

        OutboxPassResult result = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(2, result.SentCount);
        Assert.Equal([FirstCommitGuid, SecondCommitGuid], transport.SendOperationIds);
        Assert.True(string.CompareOrdinal(FirstCommitGuid.ToString(), SecondCommitGuid.ToString()) > 0);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        await AssertChangeIdsAsync(verification, [FirstCommitGuid, SecondCommitGuid]);
    }

    [Fact]
    public async Task SuccessorOperation_IsNotSelectedWhileItsPredecessorIsUnacked_AndUnrelatedChainStillProgresses()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid entityUuid = Guid.NewGuid();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        Guid unrelatedId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, createId, entityUuid, Start);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid)).RowVersion!;
        }

        await harness.SeedPatchAsync(patchId, entityUuid, rowVersion, Start);
        await harness.SeedCreateAsync(SourceId, unrelatedId, Guid.NewGuid(), Start);

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxCommitSequence sequence = await SyncCommitSequence.LoadPendingAsync(context, SourceId);
            Assert.Equal(
                [createId, unrelatedId],
                SyncCommitSequence.SelectSendable(sequence).Select(item => item.OperationId));
        }

        RecordingOutboxTransport transport = new();
        transport.FailOperationIds.Add(createId);
        OutboxProcessor processor = CreateProcessor(harness, transport, new ManualTimeProvider(Start));
        OutboxPassResult blocked = await processor.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal(0, blocked.SentCount);
        Assert.Equal([createId], transport.Attempts);

        transport.FailOperationIds.Remove(createId);
        ManualTimeProvider retryTime = new(Start);
        retryTime.Advance(TimeSpan.FromSeconds(4));
        OutboxProcessor restarted = CreateProcessor(harness, transport, retryTime);
        OutboxPassResult firstRound = await restarted.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal([createId, createId, unrelatedId], transport.Attempts);
        Assert.Equal(2, firstRound.SentCount);

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal("Sent", (await context.OutboxOperations.SingleAsync(item => item.OperationId == createId)).Status);
            Assert.Equal("Pending", (await context.OutboxOperations.SingleAsync(item => item.OperationId == patchId)).Status);
            OutboxCommitSequence released = await SyncCommitSequence.LoadPendingAsync(context, SourceId);
            Assert.Equal([patchId], SyncCommitSequence.SelectSendable(released).Select(item => item.OperationId));
        }

        retryTime.Advance(TimeSpan.FromSeconds(4));
        OutboxPassResult successorRound = await restarted.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal([createId, createId, unrelatedId, patchId], transport.Attempts);
        Assert.Equal(1, successorRound.SentCount);
    }

    [Fact]
    public async Task ApplyPushResultsAsync_WithDuplicateAckForASentOperation_LeavesCacheMapAndSuccessorUntouched()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        ClientIdentityMapStore store = new(harness.Store, new ManualTimeProvider(Start));
        Guid entityUuid = Guid.NewGuid();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, createId, entityUuid, Start);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid)).RowVersion!;
        }

        await harness.SeedPatchAsync(patchId, entityUuid, rowVersion, Start);
        await store.ApplyPushResultsAsync([Applied(createId, entityUuid, "canonical-stale", "server-row-1", 1)], CancellationToken.None);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == createId)).Status = "Sent";
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid);
            cached.RowVersion = "newer-local-row";
            cached.BaseVersion = "99";
            await context.SaveChangesAsync();
        }

        string successorJsonBefore = await ReadEnvelopeJsonAsync(harness, patchId);
        await store.ApplyPushResultsAsync([Applied(createId, entityUuid, "canonical-stale", "server-row-0", 0)], CancellationToken.None);

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        CachedEntity cachedEntity = await verification.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid);
        Assert.Equal("newer-local-row", cachedEntity.RowVersion);
        Assert.Equal("99", cachedEntity.BaseVersion);
        Assert.Equal("Sent", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == createId)).Status);
        Assert.Equal(successorJsonBefore, await ReadEnvelopeJsonAsync(harness, patchId));
    }

    [Fact]
    public async Task ApplyPushResultsAsync_EstablishesSuccessorBaseVersionFromTheAcknowledgedServerValueOnly()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        ClientIdentityMapStore store = new(harness.Store, new ManualTimeProvider(Start));
        Guid entityUuid = Guid.NewGuid();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, createId, entityUuid, Start);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid)).RowVersion!;
        }

        await harness.SeedPatchAsync(patchId, entityUuid, rowVersion, Start);
        await store.ApplyPushResultsAsync(
            [Applied(createId, entityUuid, "canonical-seq-7", "server-row-7", 7)],
            CancellationToken.None);

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid);
            cached.BaseVersion = "99";
            cached.RowVersion = "newer-local-row";
            await context.SaveChangesAsync();
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        SyncEnvelope successor = JsonSerializer.Deserialize<SyncEnvelope>(
            (await ReadOutboxAsync(verification, patchId)).EnvelopeJson)!;
        Assert.Equal(7UL, successor.BaseVersion);
        Assert.Equal("canonical-seq-7", successor.Entity.CanonicalId);
        LocalChangeLogEntry committedHistory = await verification.LocalChangeLog.SingleAsync(item => item.OperationId == patchId);
        Assert.Null(JsonSerializer.Deserialize<SyncEnvelope>(committedHistory.PayloadJson)!.BaseVersion);
    }

    [Fact]
    public async Task ConfirmAsync_ReplaysHeldPredecessorAndKeepsPostDecisionEditOrdered_ByDurableChangeId()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid entityUuid = Guid.NewGuid();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, createId, entityUuid, Start);
        string rowVersion;
        Guid resolutionOperationId;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid)).RowVersion!;
            Guid conflictId = (await Queue().HoldAsync(
                context,
                SourceId,
                Hold(entityUuid, "remote-status"),
                CancellationToken.None)).Id;
            resolutionOperationId = (await Queue().ResolveAsync(
                context,
                Decision(conflictId, rowVersion),
                Guid.NewGuid(),
                "synthetic-device",
                1,
                CancellationToken.None)).ResolutionOperationId!.Value;
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status = "Sent";
            await context.SaveChangesAsync();
        }

        // The post-decision edit carries an earlier timestamp than the decision envelope,
        // so only the durable change sequence can tell that it was committed after the decision.
        await harness.SeedPatchAsync(patchId, entityUuid, rowVersion, Start.AddYears(-1));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            await AssertChangeIdsAsync(context, [createId, resolutionOperationId, patchId]);
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Start, CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        OutboxOperation predecessor = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == createId);
        Assert.Equal(SyncCommitSequence.PendingStatus, predecessor.Status);
        Assert.Null(predecessor.LastAttemptAtUtc);
        Assert.Equal("Pending", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == patchId)).Status);
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync()).Status);
        OutboxCommitSequence afterDecision = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.Equal([createId], SyncCommitSequence.SelectSendable(afterDecision).Select(item => item.OperationId));
    }

    [Fact]
    public async Task PendingResolutionOperation_StaysSelectableAheadOfHeldWork_AndRejectionLeavesTheChainBlocked()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid entityUuid = Guid.NewGuid();
        Guid createId = Guid.NewGuid();
        Guid patchId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, createId, entityUuid, Start);
        string rowVersion;
        Guid conflictId;
        Guid resolutionOperationId;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid)).RowVersion!;
            conflictId = (await Queue().HoldAsync(context, SourceId, Hold(entityUuid, "remote-status"), CancellationToken.None)).Id;
            resolutionOperationId = (await Queue().ResolveAsync(
                context, Decision(conflictId, rowVersion), Guid.NewGuid(), "synthetic-device", 1, CancellationToken.None))
                .ResolutionOperationId!.Value;
        }

        await harness.SeedPatchAsync(patchId, entityUuid, rowVersion, Start);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxCommitSequence pendingResolution = await SyncCommitSequence.LoadPendingAsync(context, SourceId);
            Assert.Equal([resolutionOperationId], SyncCommitSequence.SelectSendable(pendingResolution).Select(item => item.OperationId));
            await new ConflictQueue(new ManualTimeProvider(Start)).RejectAsync(context, resolutionOperationId, CancellationToken.None);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        OutboxCommitSequence rejected = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.Empty(SyncCommitSequence.SelectSendable(rejected));
        Assert.Equal("PendingReview", (await verification.SyncConflicts.SingleAsync()).Status);
        Assert.Equal("Held", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == createId)).Status);
        Assert.Equal("Held", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == patchId)).Status);
    }

    [Fact]
    public async Task LostAcknowledgement_ReplaySendsTheIdenticalCommittedEnvelopeAndOperationId()
    {
        CommitCrashInterceptor crash = new();
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync(crash);
        Guid entityUuid = Guid.NewGuid();
        Guid operationId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, operationId, entityUuid, Start);
        RecordingOutboxTransport transport = new();
        ManualTimeProvider time = new(Start);
        OutboxProcessor processor = CreateProcessor(harness, transport, time);
        crash.ArmBeforeCommit();

        OutboxPassResult interrupted = await processor.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal(1, interrupted.PendingCount);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal("Pending", (await context.OutboxOperations.SingleAsync()).Status);
            CachedEntity cached = await context.CachedEntities.SingleAsync(item => item.ClientUuid == entityUuid);
            cached.PayloadJson = "{\"displayName\":\"Newer local edit\"}";
            await context.SaveChangesAsync();
        }

        time.Advance(TimeSpan.FromSeconds(4));
        OutboxPassResult replayed = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, replayed.SentCount);
        Assert.Equal([operationId, operationId], transport.Attempts);
        Assert.Equal(2, transport.DeliveredEnvelopeJson.Count);
        Assert.Equal(transport.DeliveredEnvelopeJson[0], transport.DeliveredEnvelopeJson[1], StringComparer.Ordinal);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        OutboxOperation operation = await verification.OutboxOperations.SingleAsync();
        Assert.Equal(operation.EnvelopeJson, transport.DeliveredEnvelopeJson[1]);
        Assert.Equal("Sent", operation.Status);
        using JsonDocument delivered = JsonDocument.Parse(transport.DeliveredEnvelopeJson[1]);
        Assert.Equal(
            "Synthetic record",
            delivered.RootElement.GetProperty("desktopCreatePayloadSnapshot").GetProperty("displayName").GetString());
    }

    [Fact]
    public async Task ReferenceResolutionAfterFailedAttempt_PreservesPatchesSnapshotsAndUnrelatedRetryMetadata()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        ClientIdentityMapStore store = new(harness.Store, new ManualTimeProvider(Start));
        Guid targetUuid = Guid.NewGuid();
        Guid targetOperationId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, targetOperationId, targetUuid, Start);
        Guid dependentUuid = Guid.NewGuid();
        Guid dependentCreateId = Guid.NewGuid();
        Guid dependentPatchId = Guid.NewGuid();
        await SeedDependentCreateAsync(harness, dependentCreateId, dependentUuid, targetUuid);
        string dependentRowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            dependentRowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == dependentUuid)).RowVersion!;
        }

        await harness.SeedPatchAsync(dependentPatchId, dependentUuid, dependentRowVersion, Start, "synthetic.aid");
        string dependentPatchJsonBefore = await ReadEnvelopeJsonAsync(harness, dependentPatchId);
        Guid unrelatedUuid = Guid.NewGuid();
        Guid unrelatedOperationId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, unrelatedOperationId, unrelatedUuid, Start);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation unrelatedRow = await context.OutboxOperations.SingleAsync(item => item.OperationId == unrelatedOperationId);
            unrelatedRow.AttemptCount = 2;
            unrelatedRow.LastAttemptAtUtc = Start;
            CachedEntity dependent = await context.CachedEntities.SingleAsync(item => item.ClientUuid == dependentUuid);
            dependent.PayloadJson = "{\"displayName\":\"Newer dependent edit\"}";
            await context.SaveChangesAsync();
        }

        await store.ApplyPushResultsAsync(
            [Applied(targetOperationId, targetUuid, "canonical-target-9", "server-row-9", 9)],
            CancellationToken.None);

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        SyncEnvelope dependentCreate = JsonSerializer.Deserialize<SyncEnvelope>(
            (await ReadOutboxAsync(verification, dependentCreateId)).EnvelopeJson)!;
        Assert.Equal("canonical-target-9", dependentCreate.Entity.References[0].TargetCanonicalId);
        Assert.True(SyncRequestMetadata.TryReadObjectSnapshot(
            dependentCreate.ExtensionData, SyncRequestMetadata.CreatePayloadSnapshot, out JsonElement dependentSnapshot));
        Assert.Equal("Synthetic dependent", dependentSnapshot.GetProperty("displayName").GetString());
        SyncEnvelope dependentPatch = JsonSerializer.Deserialize<SyncEnvelope>(
            (await ReadOutboxAsync(verification, dependentPatchId)).EnvelopeJson)!;
        FieldPatch patch = Assert.Single(dependentPatch.Patches);
        Assert.Equal("displayName", patch.FieldName);
        Assert.Equal("Synthetic patched", patch.LocalValue!.Value.GetString());
        Assert.Equal(FieldCriticality.Mergeable, patch.Criticality);
        Assert.Null(dependentPatch.BaseVersion);
        OutboxOperation unrelated = await verification.OutboxOperations.SingleAsync(item => item.OperationId == unrelatedOperationId);
        Assert.Equal(2, unrelated.AttemptCount);
        Assert.Equal(Start, unrelated.LastAttemptAtUtc);
        Assert.Equal(dependentPatchJsonBefore, (await ReadOutboxAsync(verification, dependentPatchId)).EnvelopeJson);
    }

    [Fact]
    public async Task ProcessorPass_WithDamagedCommittedBodies_HoldsOnlyThoseChains_AndKeepsHealthyChainsDraining()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid damagedUuid = Guid.NewGuid();
        Guid damagedCreateId = Guid.NewGuid();
        Guid damagedPatchId = Guid.NewGuid();
        Guid contradictoryUuid = Guid.NewGuid();
        Guid contradictoryCreateId = Guid.NewGuid();
        Guid healthyUuid = Guid.NewGuid();
        Guid healthyCreateId = Guid.NewGuid();
        Guid healthyPatchId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, damagedCreateId, damagedUuid, Start);
        await harness.SeedCreateAsync(SourceId, contradictoryCreateId, contradictoryUuid, Start);
        await harness.SeedCreateAsync(SourceId, healthyCreateId, healthyUuid, Start);
        string damagedRowVersion;
        string healthyRowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            damagedRowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == damagedUuid)).RowVersion!;
            healthyRowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == healthyUuid)).RowVersion!;
        }

        await harness.SeedPatchAsync(damagedPatchId, damagedUuid, damagedRowVersion, Start);
        await harness.SeedPatchAsync(healthyPatchId, healthyUuid, healthyRowVersion, Start);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            // An unparseable body and a body that contradicts its own row are both unreadable: dispatching either
            // would guess at the request. Each is parked on its own, so the round keeps draining the chains beside it.
            OutboxOperation unparseable = await context.OutboxOperations
                .SingleAsync(item => item.OperationId == damagedCreateId);
            unparseable.EnvelopeJson = "{\"notAnEnvelope\":true}";
            OutboxOperation contradictory = await context.OutboxOperations
                .SingleAsync(item => item.OperationId == contradictoryCreateId);
            SyncEnvelope other = JsonSerializer.Deserialize<SyncEnvelope>(contradictory.EnvelopeJson)!;
            contradictory.EnvelopeJson = JsonSerializer.Serialize(other with { OperationId = Guid.NewGuid() });
            await context.SaveChangesAsync();
        }

        Dictionary<Guid, string> committedHistory = await ReadChangeLogBodiesAsync(harness);
        RecordingOutboxTransport transport = new();
        ManualTimeProvider time = new(Start);
        OutboxProcessor processor = CreateProcessor(harness, transport, time);
        OutboxPassResult first = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, first.SentCount);
        Assert.Equal([healthyCreateId], transport.Attempts);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            foreach (Guid parkedId in new[] { damagedCreateId, contradictoryCreateId })
            {
                OutboxOperation parked = await context.OutboxOperations.SingleAsync(item => item.OperationId == parkedId);
                Assert.Equal(SyncCommitSequence.HeldStatus, parked.Status);
                Assert.Equal(1, parked.AttemptCount);
                Assert.Equal(Start, parked.LastAttemptAtUtc);
            }

            Assert.Equal(SyncCommitSequence.PendingStatus,
                (await context.OutboxOperations.SingleAsync(item => item.OperationId == damagedPatchId)).Status);
            Assert.Equal(
                committedHistory,
                (await context.LocalChangeLog.AsNoTracking().ToListAsync())
                    .ToDictionary(item => item.OperationId, item => item.PayloadJson));
        }

        OutboxPassResult second = await processor.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal(1, second.SentCount);
        Assert.Equal([healthyCreateId, healthyPatchId], transport.Attempts);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(SyncCommitSequence.HeldStatus,
            (await verification.OutboxOperations.SingleAsync(item => item.OperationId == damagedCreateId)).Status);
        Assert.Equal(SyncCommitSequence.PendingStatus,
            (await verification.OutboxOperations.SingleAsync(item => item.OperationId == damagedPatchId)).Status);
        Assert.Equal("Sent", (await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == healthyPatchId)).Status);
    }

    [Fact]
    public async Task ApplyPushResultsAsync_WithADamagedPendingSibling_ParksThatRowAndStillResolvesOtherReferences()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        ClientIdentityMapStore store = new(harness.Store, new ManualTimeProvider(Start));
        Guid targetUuid = Guid.NewGuid();
        Guid targetOperationId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, targetOperationId, targetUuid, Start);
        Guid dependentUuid = Guid.NewGuid();
        Guid dependentCreateId = Guid.NewGuid();
        await SeedDependentCreateAsync(harness, dependentCreateId, dependentUuid, targetUuid);
        Guid damagedUuid = Guid.NewGuid();
        Guid damagedOperationId = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, damagedOperationId, damagedUuid, Start);
        string damagedBody;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation damaged = await context.OutboxOperations
                .SingleAsync(item => item.OperationId == damagedOperationId);
            damaged.EnvelopeJson = "{\"notAnEnvelope\":true}";
            damaged.AttemptCount = 3;
            damaged.LastAttemptAtUtc = Start;
            await context.SaveChangesAsync();
            damagedBody = damaged.EnvelopeJson;
        }

        // The identity pass must not lose the resolution of readable chains because one row cannot be parsed, and it
        // must not launder the damaged row into dispatch by pretending it was repaired.
        await store.ApplyPushResultsAsync(
            [Applied(targetOperationId, targetUuid, "canonical-target-9", "server-row-9", 9)],
            CancellationToken.None);

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        SyncEnvelope dependent = JsonSerializer.Deserialize<SyncEnvelope>(
            (await ReadOutboxAsync(verification, dependentCreateId)).EnvelopeJson)!;
        Assert.Equal("canonical-target-9", dependent.Entity.References[0].TargetCanonicalId);
        OutboxOperation parked = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == damagedOperationId);
        Assert.Equal(SyncCommitSequence.HeldStatus, parked.Status);
        Assert.Equal(damagedBody, parked.EnvelopeJson, StringComparer.Ordinal);
        Assert.Equal(3, parked.AttemptCount);
        Assert.Equal(Start, parked.LastAttemptAtUtc);
        OutboxCommitSequence sendable = await SyncCommitSequence.LoadPendingAsync(verification, SourceId);
        Assert.DoesNotContain(damagedOperationId, SyncCommitSequence.SelectSendable(sendable)
            .Select(item => item.OperationId));
    }

    private static async Task<Dictionary<Guid, string>> ReadChangeLogBodiesAsync(SynchronizationTestHarness harness)
    {
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        return (await context.LocalChangeLog.AsNoTracking().ToListAsync())
            .ToDictionary(item => item.OperationId, item => item.PayloadJson);
    }

    private static async Task AssertChangeIdsAsync(LocalStoreDbContext context, Guid[] operationIdsInCommitOrder)
    {
        Dictionary<Guid, long> changeIds = await SyncCommitSequence.LoadChangeIdsAsync(context, operationIdsInCommitOrder);
        Assert.Equal(
            operationIdsInCommitOrder.Select((_, index) => (long)index + 1).ToArray(),
            operationIdsInCommitOrder.Select(id => changeIds[id]).ToArray());
    }

    private static async Task<OutboxOperation> ReadOutboxAsync(LocalStoreDbContext context, Guid operationId) =>
        await context.OutboxOperations.AsNoTracking().SingleAsync(item => item.OperationId == operationId);

    private static async Task<string> ReadEnvelopeJsonAsync(SynchronizationTestHarness harness, Guid operationId)
    {
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        return (await ReadOutboxAsync(context, operationId)).EnvelopeJson;
    }

    private static async Task SeedDependentCreateAsync(
        SynchronizationTestHarness harness,
        Guid operationId,
        Guid clientUuid,
        Guid targetUuid)
    {
        SyncEnvelope envelope = SynchronizationTestHarness.CreateEnvelope(SourceId, operationId, clientUuid) with
        {
            Entity = new EntityDescriptor
            {
                EntityType = "synthetic.aid",
                ClientUuid = clientUuid,
                CanonicalId = null,
                References =
                [
                    new EntityReference
                    {
                        FieldName = "beneficiary_id",
                        TargetEntityType = EntityType,
                        TargetClientUuid = targetUuid,
                        TargetCanonicalId = null,
                        Kind = EntityReferenceKind.Field
                    }
                ]
            }
        };
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        await new UnitOfWork(context).CreateAsync(
            envelope,
            "{\"displayName\":\"Synthetic dependent\"}",
            "Synthetic dependent",
            new LocalAuditContext(null, "synthetic.write", 1));
    }

    private static OutboxProcessor CreateProcessor(
        SynchronizationTestHarness harness,
        IOutboxTransport transport,
        TimeProvider time) => new(
            harness.Store,
            transport,
            new RetryPolicy(new RetryOptions
            {
                InitialDelay = TimeSpan.FromSeconds(1),
                MaximumDelay = TimeSpan.FromSeconds(8)
            }, () => 0.5),
            time,
            NullLogger<OutboxProcessor>.Instance);

    private static ConflictQueue Queue() => new(new ManualTimeProvider(Start));

    private static HoldConflictRequest Hold(Guid clientUuid, string remoteStatus) => new()
    {
        EntityType = EntityType,
        ClientUuid = clientUuid,
        ConflictClass = ConflictClass.CriticalField,
        RemotePayloadJson = JsonSerializer.Serialize(new { displayName = "Synthetic record", status = remoteStatus }),
        RemoteRowVersion = "remote-row-1",
        RemoteCanonicalId = "canonical-remote-1",
        Patches =
        [
            new FieldPatch
            {
                FieldName = "status",
                BaseValue = JsonSerializer.SerializeToElement("base-status"),
                LocalValue = JsonSerializer.SerializeToElement("Synthetic record"),
                RemoteValue = JsonSerializer.SerializeToElement(remoteStatus),
                Criticality = FieldCriticality.Critical
            }
        ]
    };

    private static ConflictResolutionRequest Decision(Guid conflictId, string rowVersion) => new()
    {
        ConflictId = conflictId,
        ExpectedRowVersion = rowVersion,
        ExpectedConflictVersion = 1,
        Decision = "local"
    };

    private static LaravelPushOperationResult Applied(
        Guid operationId,
        Guid clientUuid,
        string canonicalId,
        string rowVersion,
        ulong baseVersion) => new()
    {
        OperationId = operationId,
        Status = "applied",
        ClientUuid = clientUuid,
        CanonicalId = canonicalId,
        RowVersion = rowVersion,
        BaseVersion = baseVersion
    };

    private sealed class RecordingOutboxTransport : IConfirmableOutboxTransport
    {
        public string SourceId => CausalOutboxResumeTests.SourceId;

        public List<Guid> Attempts { get; } = [];

        public List<string> DeliveredEnvelopeJson { get; } = [];

        public HashSet<Guid> FailOperationIds { get; } = [];

        public Task SendAsync(OutboxDelivery delivery, CancellationToken cancellationToken) => throw new NotSupportedException();

        public Task<bool> TrySendAsync(OutboxDelivery delivery, CancellationToken cancellationToken)
        {
            Attempts.Add(delivery.OperationId);
            DeliveredEnvelopeJson.Add(JsonSerializer.Serialize(delivery.Envelope));
            if (FailOperationIds.Contains(delivery.OperationId))
            {
                return Task.FromResult(false);
            }

            return Task.FromResult(true);
        }
    }
}
