using Alhayah.SyncService.Merge;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Repositories;
using Alhayah.SyncService.Conflicts;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Cursors;
using Alhayah.SyncService.Outbox;
using Alhayah.SyncService.Services;
using Microsoft.EntityFrameworkCore;
using Xunit;

namespace Alhayah.SyncService.Tests;

public sealed class ConflictQueueTests
{
    private const string SourceId = "laravel:synthetic-a";
    private static readonly DateTimeOffset Now = DateTimeOffset.Parse("2026-11-26T10:00:00Z");

    [Fact]
    public async Task HoldAsync_WithCriticalConflict_PreservesCacheAndExposesValueComparisons()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string localJson = "{\"displayName\":\"Synthetic record\",\"status\":\"local-status\"}";
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            CachedEntity entity = await context.CachedEntities.SingleAsync();
            rowVersion = entity.RowVersion!;
            entity.PayloadJson = localJson;
            await context.SaveChangesAsync();
            ConflictQueue queue = Queue();
            await HoldAsync(context, Hold(clientUuid, "remote-status", "remote-row-version"), CancellationToken.None);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        ConflictReviewData conflict = Assert.Single(await Queue().ListAsync(verification, SourceId, CancellationToken.None));
        Assert.Equal("CriticalField", conflict.ConflictClass);
        Assert.Equal(1, conflict.ConflictVersion);
        Assert.Equal(rowVersion, conflict.RowVersion);
        Assert.Equal("local-status", Read(Assert.Single(conflict.Fields, field => field.FieldName == "status").LocalValue));
        Assert.Equal("remote-status", Read(Assert.Single(conflict.Fields, field => field.FieldName == "status").RemoteValue));
        Assert.Equal(localJson, (await verification.CachedEntities.SingleAsync()).PayloadJson);
    }

    [Fact]
    public async Task HoldAsync_WhenConflictAlreadyExists_HoldsNewLocalOperationsBeforeReplay()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None);
        }

        await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, rowVersion, Now);
        await using (LocalStoreDbContext heldVerification = harness.Store.CreateContext())
        {
            Assert.Equal(2, await heldVerification.OutboxOperations.CountAsync(item => item.Status == "Held"));
        }
        await using (LocalStoreDbContext holdContext = harness.Store.CreateContext())
        {
            await HoldAsync(holdContext, Hold(clientUuid, "remote-status"), CancellationToken.None);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Single(await verification.SyncConflicts.ToListAsync());
        Assert.Equal(2, await verification.OutboxOperations.CountAsync(item => item.Status == "Held"));
    }

    [Fact]
    public async Task ResolveAsync_WhileOffline_AtomicallyPersistsPendingDecisionOutboxLogAndAudit()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status", "remote-row-version"), CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionResponse response = await ResolveAsync(context, Decision(conflictId, rowVersion), User(), CancellationToken.None);
            Assert.Equal("PendingResolution", response.Status);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        SyncConflict conflict = await verification.SyncConflicts.SingleAsync();
        OutboxOperation outbox = await verification.OutboxOperations.SingleAsync(item => item.OperationType == "ConflictResolution");
        LocalChangeLogEntry change = await verification.LocalChangeLog.SingleAsync(item => item.OperationId == outbox.OperationId);
        AuditEntry audit = await verification.AuditEntries.SingleAsync(item => item.OperationId == outbox.OperationId);
        Assert.Equal("PendingResolution", conflict.Status);
        Assert.Null(conflict.ResolvedAtUtc);
        Assert.Equal("Pending", outbox.Status);
        Assert.Equal(outbox.OperationId, change.OperationId);
        Assert.Equal(LocalPermissions.ResolveConflicts, audit.PermissionUsed);
        Assert.DoesNotContain("local-status", audit.PayloadSha256, StringComparison.Ordinal);
    }

    [Fact]
    public async Task ResolveAsync_WithStaleRowOrConflictVersion_IsRejectedWithoutOutbox()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            await Assert.ThrowsAsync<DbUpdateConcurrencyException>(() => ResolveAsync(
                context, Decision(conflictId, "stale-row-version"), User(), CancellationToken.None));
            await Assert.ThrowsAsync<DbUpdateConcurrencyException>(() => ResolveAsync(
                context, Decision(conflictId, rowVersion, expectedConflictVersion: 2), User(), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(1, await verification.OutboxOperations.CountAsync());
        Assert.Equal("PendingReview", (await verification.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ResolveAsync_WithRepeatedOperationId_IsIdempotentAndConfirmationIsRequiredBeforeResolved()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionRequest request = Decision(conflictId, rowVersion) with { ResolutionOperationId = resolutionOperationId };
            await ResolveAsync(context, request, User(), CancellationToken.None);
            ConflictResolutionResponse repeated = await ResolveAsync(context, request, User(), CancellationToken.None);
            Assert.Equal("PendingResolution", repeated.Status);
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.False(await Queue().ConfirmAsync(context, resolutionOperationId, Now, CancellationToken.None));
        }
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal("PendingResolution", (await context.SyncConflicts.SingleAsync()).Status);
            OutboxOperation outbox = await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId);
            outbox.Status = "Sent";
            await context.SaveChangesAsync();
        }
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now, CancellationToken.None));
            Assert.False(await Queue().ConfirmAsync(context, resolutionOperationId, Now, CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync()).Status);
        Assert.Equal(2, await verification.OutboxOperations.CountAsync());
        Assert.Equal(2, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(2, await verification.AuditEntries.CountAsync());
        OutboxOperation supersededCreate = await verification.OutboxOperations.SingleAsync(
            item => item.OperationType != SyncCommitSequence.ConflictResolutionOperationType);
        Assert.Equal(SyncCommitSequence.PendingStatus, supersededCreate.Status);
        Assert.Null(supersededCreate.LastAttemptAtUtc);
    }

    [Fact]
    public async Task RejectAsync_WhenServerRejectsDecision_KeepsHeldLocalWorkAndReopensConflict()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionRequest request = Decision(conflictId, rowVersion) with
            {
                ResolutionOperationId = resolutionOperationId
            };
            await ResolveAsync(context, request, User(), CancellationToken.None);
            await Queue().RejectAsync(context, resolutionOperationId, CancellationToken.None);
            ConflictResolutionResponse repeated = await ResolveAsync(context, request, User(), CancellationToken.None);
            Assert.Equal("Rejected", repeated.Status);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        SyncConflict conflict = await verification.SyncConflicts.SingleAsync();
        Assert.Equal("PendingReview", conflict.Status);
        Assert.Null(conflict.ResolvedAtUtc);
        Assert.Equal("Held", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId)).Status);
        Assert.Equal("Rejected", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status);
        Assert.Equal("SYNTHETIC RECORD", (await verification.CachedEntities.SingleAsync()).SearchTextNormalized);
    }

    [Fact]
    public async Task ConfirmAsync_WithLocalEditAfterDecision_ReleasesOnlyTheNewerOperationForReplay()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
            // The covered row only closes as Rejected when the reviewer discarded the local content, which is the
            // "server" decision; a "local" decision would replay it instead.
            await ResolveAsync(context,
                Decision(conflictId, rowVersion) with { Decision = "server", ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
            rowVersion = (await context.CachedEntities.AsNoTracking().SingleAsync()).RowVersion!;
        }

        SyncEnvelope newer = await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, rowVersion, Now.AddMinutes(1));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal("Held", (await context.OutboxOperations.SingleAsync(item => item.OperationId == newer.OperationId)).Status);
            OutboxOperation resolution = await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId);
            resolution.Status = "Sent";
            await context.SaveChangesAsync();
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now.AddMinutes(2), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        OutboxOperation covered = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == original.OperationId);
        Assert.Equal(SyncCommitSequence.RejectedStatus, covered.Status);
        Assert.Null(covered.LastAttemptAtUtc);
        Assert.Equal("Pending", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == newer.OperationId)).Status);
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ConfirmAsync_WhenTheDecisionHasNoChangeLogRow_FailsClosedAndLeavesHeldWorkHeld()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
            await ResolveAsync(context,
                Decision(conflictId, rowVersion) with { ResolutionOperationId = resolutionOperationId }, User(), CancellationToken.None);
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            LocalChangeLogEntry decision = await context.LocalChangeLog
                .SingleAsync(item => item.OperationId == resolutionOperationId, CancellationToken.None);
            context.LocalChangeLog.Remove(decision);
            await context.SaveChangesAsync(CancellationToken.None);
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status = "Sent";
            await context.SaveChangesAsync(CancellationToken.None);
            InvalidOperationException failure = await Assert.ThrowsAsync<InvalidOperationException>(
                () => Queue().ConfirmAsync(context, resolutionOperationId, Now, CancellationToken.None));
            Assert.Contains("change", failure.Message, StringComparison.OrdinalIgnoreCase);
            Assert.Equal("Held", (await context.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId)).Status);
            Assert.Equal("PendingResolution", (await context.SyncConflicts.SingleAsync()).Status);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(SyncCommitSequence.HeldStatus,
            (await verification.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId)).Status);
        Assert.Equal("PendingResolution", (await verification.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ConfirmAsync_WithServerDecision_ClosesCoveredHeldWorkAsRejectedAndNeverAsSent()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
            await ResolveAsync(context, Decision(conflictId, rowVersion) with
            {
                ResolutionOperationId = resolutionOperationId,
                Decision = "server"
            }, User(), CancellationToken.None);
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status = "Sent";
            await context.SaveChangesAsync(CancellationToken.None);
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now, CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        OutboxOperation covered = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == original.OperationId);
        Assert.Equal(SyncCommitSequence.RejectedStatus, covered.Status);
        Assert.Null(covered.LastAttemptAtUtc);
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ConfirmAsync_WithHeldChainMemberOfAnotherOperationType_NeverMarksAnyRowSent()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
            await ResolveAsync(context,
                Decision(conflictId, rowVersion) with { Decision = "server", ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
            (await context.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status = SyncCommitSequence.SentStatus;
            await context.SaveChangesAsync(CancellationToken.None);
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now.AddMinutes(1), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(SyncCommitSequence.SentStatus,
            (await verification.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId)).Status);
        List<OutboxOperation> rows = await verification.OutboxOperations.ToListAsync();
        Assert.DoesNotContain(rows, operation => operation.OperationId == original.OperationId &&
            operation.Status == SyncCommitSequence.SentStatus);
        Assert.Equal(SyncCommitSequence.RejectedStatus,
            (await verification.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId)).Status);
        Assert.Null((await verification.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId))
            .LastAttemptAtUtc);
    }

    /// <summary>
    /// B2/B5: one confirmed "server" decision over a chain that mixes every held-row shape at once. Each row must
    /// land on the status the durable change sequence alone justifies: a covered ordinary row is closed, a row whose
    /// sequence cannot be read is returned to the pending set instead of being assumed covered, and a held conflict
    /// resolution is always released because it is the work that unblocks the chain. No row may become Sent, since
    /// the server never acknowledged any of them as an operation of its own.
    /// </summary>
    [Fact]
    public async Task ConfirmAsync_WithServerDecision_RejectsOnlyCoveredOrdinaryRowsInAMixedHeldChain()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope coveredCreate = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        Guid unsequencedOperationId = Guid.NewGuid();
        Guid heldResolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = coveredCreate.OperationId }, CancellationToken.None)).Id;
        }

        SyncEnvelope unsequenced = await harness.SeedPatchAsync(
            unsequencedOperationId, clientUuid, rowVersion, Now.AddMinutes(1));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
        }

        SyncEnvelope heldResolution = await harness.SeedPatchAsync(
            heldResolutionOperationId, clientUuid, rowVersion, Now.AddMinutes(2));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
            await ResolveAsync(context,
                Decision(conflictId, rowVersion) with { Decision = "server", ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);

            // The unsequenced shape is a row the durable log never received, which is what a rolled-back commit or a
            // restored store produces. Deleting the row here reproduces it without inventing a second code path.
            context.LocalChangeLog.Remove(await context.LocalChangeLog
                .SingleAsync(item => item.OperationId == unsequenced.OperationId, CancellationToken.None));

            // A held conflict resolution travels with the chain, so it is written as one on the row the release
            // path reads; the exemption must come from the operation type and never from a timestamp.
            (await context.OutboxOperations.SingleAsync(
                item => item.OperationId == heldResolution.OperationId, CancellationToken.None))
                .OperationType = SyncCommitSequence.ConflictResolutionOperationType;
            (await context.OutboxOperations.SingleAsync(
                item => item.OperationId == resolutionOperationId, CancellationToken.None)).Status = SyncCommitSequence.SentStatus;
            await context.SaveChangesAsync(CancellationToken.None);
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now.AddMinutes(3), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        List<OutboxOperation> chain = await verification.OutboxOperations.ToListAsync(CancellationToken.None);
        OutboxOperation covered = chain.Single(item => item.OperationId == coveredCreate.OperationId);
        OutboxOperation lostSequence = chain.Single(item => item.OperationId == unsequenced.OperationId);
        OutboxOperation releasedResolution = chain.Single(item => item.OperationId == heldResolution.OperationId);
        OutboxOperation decision = chain.Single(item => item.OperationId == resolutionOperationId);
        Assert.Equal(SyncCommitSequence.RejectedStatus, covered.Status);
        Assert.Equal(SyncCommitSequence.PendingStatus, lostSequence.Status);
        Assert.Equal(SyncCommitSequence.PendingStatus, releasedResolution.Status);
        Assert.Equal(SyncCommitSequence.SentStatus, decision.Status);
        Assert.DoesNotContain(chain, item => item.Status == SyncCommitSequence.SentStatus &&
            item.OperationId != resolutionOperationId);
        Assert.All(new[] { covered, lostSequence, releasedResolution }, item => Assert.Null(item.LastAttemptAtUtc));
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync(CancellationToken.None)).Status);
    }

    /// <summary>
    /// B5: the row the release path returned to the pending set without a readable change sequence must stay
    /// undispatchable. It is reported as unsequenced, and because causality for the whole chain is unknown the
    /// ordinary row ahead of it is withheld too rather than sent out of order.
    /// </summary>
    [Fact]
    public async Task LoadPendingAsync_WhenAHeldRowWasReleasedWithoutAChangeLog_KeepsTheChainUndispatched()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope coveredCreate = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        Guid unsequencedOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = coveredCreate.OperationId }, CancellationToken.None)).Id;
        }

        SyncEnvelope unsequenced = await harness.SeedPatchAsync(
            unsequencedOperationId, clientUuid, rowVersion, Now.AddMinutes(1));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync(item => item.ClientUuid == clientUuid)).RowVersion!;
            await ResolveAsync(context,
                Decision(conflictId, rowVersion) with { Decision = "server", ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
            context.LocalChangeLog.Remove(await context.LocalChangeLog
                .SingleAsync(item => item.OperationId == unsequenced.OperationId, CancellationToken.None));
            (await context.OutboxOperations.SingleAsync(
                item => item.OperationId == resolutionOperationId, CancellationToken.None)).Status = SyncCommitSequence.SentStatus;
            await context.SaveChangesAsync(CancellationToken.None);
            Assert.True(await Queue().ConfirmAsync(context, resolutionOperationId, Now.AddMinutes(2), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(SyncCommitSequence.PendingStatus,
            (await verification.OutboxOperations.SingleAsync(
                item => item.OperationId == unsequenced.OperationId, CancellationToken.None)).Status);
        OutboxCommitSequence sequence = await SyncCommitSequence.LoadPendingAsync(
            verification, SourceId, CancellationToken.None);
        Assert.Contains(sequence.UnsequencedOperations, item => item.OperationId == unsequenced.OperationId);
        Assert.DoesNotContain(SyncCommitSequence.SelectSendable(sequence), item => item.OperationId == unsequenced.OperationId);
        Assert.DoesNotContain(SyncCommitSequence.SelectSendable(sequence), item => item.OperationId == coveredCreate.OperationId);
    }

    [Fact]
    public async Task ResolveAsync_WithSelectedFields_RejectsIdentityAndFieldsOutsideConflict()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext rowContext = harness.Store.CreateContext())
        {
            rowVersion = (await rowContext.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(rowContext, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
        }

        await using LocalStoreDbContext context = harness.Store.CreateContext();
        ConflictResolutionRequest selected = Decision(conflictId, rowVersion) with
        {
            Decision = "selected-fields",
            SelectedFields = ["status", "canonicalId", "unrelated"]
        };
        SyncConflict conflict = await context.SyncConflicts.SingleAsync();
        ConflictSnapshot snapshot = ConflictQueue.ReadSnapshot(conflict);
        SyncEnvelope envelope = JsonSerializer.Deserialize<SyncEnvelope>(conflict.EnvelopeJson)!;
        FieldPatch identityPatch = new()
        {
            FieldName = "canonicalId",
            BaseValue = JsonSerializer.SerializeToElement("synthetic-base-id"),
            LocalValue = JsonSerializer.SerializeToElement("synthetic-local-id"),
            RemoteValue = JsonSerializer.SerializeToElement("synthetic-remote-id"),
            Criticality = FieldCriticality.Critical
        };
        conflict.EnvelopeJson = JsonSerializer.Serialize(envelope with
        {
            Patches = [.. snapshot.Patches, identityPatch],
            ExtensionData = new Dictionary<string, JsonElement>
            {
                ["desktopConflictSnapshot"] = JsonSerializer.SerializeToElement(snapshot with
                {
                    Patches = [.. snapshot.Patches, identityPatch]
                })
            }
        });
        await context.SaveChangesAsync();

        await Assert.ThrowsAsync<ArgumentException>(() => ResolveAsync(context, selected, User(), CancellationToken.None));
        Assert.Equal(1, await context.OutboxOperations.CountAsync());
        Assert.Equal("PendingReview", (await context.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ResolveAsync_WithServerDecision_AtomicallyUpdatesCacheSearchAndIdentityMap()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status", "remote-row-version") with
            {
                RemoteCanonicalId = "synthetic-server-canonical-id",
                RemotePayloadJson = "{\"displayName\":\"Synthetic remote decision\"}"
            }, CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionResponse response = await ResolveAsync(
                context, Decision(conflictId, rowVersion) with { Decision = "server" }, User(), CancellationToken.None);
            Assert.Equal("PendingResolution", response.Status);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        CachedEntity entity = await verification.CachedEntities.SingleAsync();
        ClientIdentityMappingEntity mapping = await verification.ClientIdentityMap.SingleAsync();
        Assert.Equal("synthetic-server-canonical-id", entity.CanonicalId);
        Assert.Equal("remote-row-version", entity.RowVersion);
        Assert.Equal("SYNTHETIC REMOTE DECISION", entity.SearchTextNormalized);
        Assert.Equal("synthetic-server-canonical-id", mapping.CanonicalId);
        Assert.NotNull(mapping.ResolvedAtUtc);
        Assert.Equal("PendingResolution", (await verification.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task ResolveAsync_WithSelectedFields_RecomputesLocalSearchTextWithoutChangingRowVersion()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            await ResolveAsync(context, Decision(conflictId, rowVersion) with
            {
                Decision = "selected-fields",
                SelectedFields = ["status"]
            }, User(), CancellationToken.None);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        CachedEntity entity = await verification.CachedEntities.SingleAsync();
        Assert.Equal(rowVersion, entity.RowVersion);
        Assert.Contains("LOCAL-STATUS", entity.SearchTextNormalized, StringComparison.Ordinal);
        Assert.Contains("\"status\":\"local-status\"", entity.PayloadJson, StringComparison.Ordinal);
    }

    [Fact]
    public async Task ResolveAsync_WithUserRejection_RejectsHeldOperationsAndRecordsAnIdempotentLocalDecision()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionRequest request = Decision(conflictId, rowVersion) with
            {
                Decision = "rejected",
                ResolutionOperationId = resolutionOperationId
            };
            ConflictResolutionResponse response = await ResolveAsync(context, request, User(), CancellationToken.None);
            ConflictResolutionResponse repeated = await ResolveAsync(context, request, User(), CancellationToken.None);
            Assert.Equal("Rejected", response.Status);
            Assert.Equal("Rejected", repeated.Status);
            Assert.Equal(resolutionOperationId, response.ResolutionOperationId);
            Assert.Equal(resolutionOperationId, repeated.ResolutionOperationId);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("Rejected", (await verification.SyncConflicts.SingleAsync()).Status);
        Assert.Equal("Rejected", (await verification.OutboxOperations.SingleAsync(item => item.OperationId == original.OperationId)).Status);
        OutboxOperation resolution = await verification.OutboxOperations.SingleAsync(item => item.OperationId == resolutionOperationId);
        Assert.Equal("Rejected", resolution.Status);
        Assert.Equal("ConflictResolution", resolution.OperationType);
        Assert.Single(await verification.LocalChangeLog.Where(item => item.OperationId == resolutionOperationId).ToListAsync());
        Assert.Single(await verification.AuditEntries.Where(item => item.OperationId == resolutionOperationId).ToListAsync());
        Assert.Equal(2, await verification.OutboxOperations.CountAsync());
        Assert.Equal(2, await verification.LocalChangeLog.CountAsync());
    }

    [Fact]
    public async Task ResolveAsync_WithOperationIdReusedForAnotherConflict_RejectsTheSecondDecision()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid firstClientUuid = Guid.NewGuid();
        Guid secondClientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), firstClientUuid);
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), secondClientUuid);
        Guid resolutionOperationId = Guid.NewGuid();
        Guid firstConflictId;
        Guid secondConflictId;
        string firstRowVersion;
        string secondRowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            CachedEntity[] entities = await context.CachedEntities.OrderBy(entity => entity.ClientUuid).ToArrayAsync();
            firstRowVersion = entities.Single(entity => entity.ClientUuid == firstClientUuid).RowVersion!;
            secondRowVersion = entities.Single(entity => entity.ClientUuid == secondClientUuid).RowVersion!;
            firstConflictId = (await HoldAsync(context, Hold(firstClientUuid, "remote-status"), CancellationToken.None)).Id;
            secondConflictId = (await HoldAsync(context, Hold(secondClientUuid, "remote-status"), CancellationToken.None)).Id;
            await ResolveAsync(context, Decision(firstConflictId, firstRowVersion) with
            {
                ResolutionOperationId = resolutionOperationId
            }, User(), CancellationToken.None);
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            await Assert.ThrowsAsync<InvalidOperationException>(() => ResolveAsync(
                context, Decision(secondConflictId, secondRowVersion) with { ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None));
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("PendingReview", (await verification.SyncConflicts.SingleAsync(item => item.Id == secondConflictId)).Status);
        Assert.Single(await verification.OutboxOperations.Where(item => item.OperationType == "ConflictResolution").ToListAsync());
    }

    [Fact]
    public async Task ApplyRemoteAsync_WhenServerConflictIsOnEarlierOperation_PreservesServerConflictIdentity()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope create = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
        }

        await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, rowVersion, Now);
        string serverConflictUuid = Guid.NewGuid().ToString();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation operation = await context.OutboxOperations.SingleAsync(item => item.OperationId == create.OperationId);
            SyncEnvelope envelope = JsonSerializer.Deserialize<SyncEnvelope>(operation.EnvelopeJson)!;
            Dictionary<string, JsonElement> extensions = envelope.ExtensionData is null
                ? []
                : new Dictionary<string, JsonElement>(envelope.ExtensionData);
            extensions[ServerConflictMetadata.ExtensionName] = JsonSerializer.SerializeToElement(new ServerConflictMetadata
            {
                ConflictUuid = serverConflictUuid
            });
            operation.EnvelopeJson = JsonSerializer.Serialize(envelope with { ExtensionData = extensions });
            await context.SaveChangesAsync();

            CachedEntity cached = await context.CachedEntities.SingleAsync();
            SafeMergeService merge = new(Queue());
            bool held = await merge.ApplyRemoteAsync(context, SourceId, new RemoteChange
            {
                ChangeId = 43,
                ClientUuid = clientUuid,
                EntityType = "synthetic.records",
                PayloadJson = "{\"displayName\":\"Synthetic remote\"}",
                SearchText = "Synthetic remote",
                RowVersion = "2",
                OccurredAtUtc = Now
            }, cached, CancellationToken.None);

            Assert.True(held);
            SyncConflict conflict = await context.SyncConflicts.SingleAsync();
            Assert.Equal(serverConflictUuid, ConflictQueue.ReadSnapshot(conflict).ServerConflictUuid);
        }
    }

    [Fact]
    public async Task ApplyRemoteAsync_WhenConflictAlreadyHeld_PreservesLocalPayloadForNewerRemoteVersion()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
        }
        await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, rowVersion, Now);

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            CachedEntity cached = await context.CachedEntities.SingleAsync();
            string localPayload = cached.PayloadJson;
            string localRowVersion = cached.RowVersion!;
            SafeMergeService merge = new(Queue());
            Assert.True(await merge.ApplyRemoteAsync(context, SourceId, new RemoteChange
            {
                ChangeId = 43,
                ClientUuid = clientUuid,
                EntityType = "synthetic.records",
                PayloadJson = "{\"displayName\":\"Synthetic remote one\"}",
                SearchText = "Synthetic remote one",
                RowVersion = "2",
                OccurredAtUtc = Now
            }, cached, CancellationToken.None));
            Assert.True(await merge.ApplyRemoteAsync(context, SourceId, new RemoteChange
            {
                ChangeId = 44,
                ClientUuid = clientUuid,
                EntityType = "synthetic.records",
                PayloadJson = "{\"displayName\":\"Synthetic remote two\"}",
                SearchText = "Synthetic remote two",
                RowVersion = "3",
                OccurredAtUtc = Now.AddMinutes(1)
            }, cached, CancellationToken.None));

            Assert.Equal(localPayload, cached.PayloadJson);
            Assert.Equal(localRowVersion, cached.RowVersion);
            Assert.Equal(2, await context.SyncConflicts.CountAsync());
            Assert.Equal(2, await context.OutboxOperations.CountAsync(item => item.Status == "Held"));
        }
    }

    [Fact]
    public async Task OutboxReplay_AfterReconnect_UsesSameResolutionOperationWithoutDuplication()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope original = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context,
                Hold(clientUuid, "remote-status") with { OperationId = original.OperationId }, CancellationToken.None)).Id;
            await ResolveAsync(
                context,
                Decision(conflictId, rowVersion) with { Decision = "server", ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
        }

        ConfirmingOutboxTransport transport = new(SourceId, resolutionOperationId);
        ManualTimeProvider time = new(Now);
        OutboxProcessor processor = new(harness.Store, transport, new RetryPolicy(), time, Microsoft.Extensions.Logging.Abstractions.NullLogger<OutboxProcessor>.Instance);
        await processor.ProcessPendingAsync(CancellationToken.None);
        transport.Connected = false;
        await processor.ProcessPendingAsync(CancellationToken.None);
        transport.Connected = true;
        await processor.ProcessPendingAsync(CancellationToken.None);
        await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal([resolutionOperationId], transport.OperationIds.Distinct().ToArray());
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(2, await verification.OutboxOperations.CountAsync());
        Assert.Equal(2, await verification.LocalChangeLog.CountAsync());
        Assert.Equal("Resolved", (await verification.SyncConflicts.SingleAsync()).Status);
        OutboxOperation coveredCreate = await verification.OutboxOperations
            .SingleAsync(item => item.OperationId == original.OperationId);
        Assert.Equal(SyncCommitSequence.RejectedStatus, coveredCreate.Status);
        Assert.Null(coveredCreate.LastAttemptAtUtc);
    }

    [Fact]
    public async Task RemotePageCommit_WithConcurrentEdit_AtomicallyHoldsChangeAndPublishesPiiFreeNotification()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string baseRowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            baseRowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
        }

        await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, baseRowVersion, Now);
        ManualTimeProvider time = new(Now);
        ConflictQueue queue = new(time);
        ConflictNotifier notifier = new(harness.Store,
            Microsoft.Extensions.Logging.Abstractions.NullLogger<ConflictNotifier>.Instance);
        List<ConflictNotification> notifications = [];
        notifier.Changed += (_, notification) => notifications.Add(notification);
        CursorStore cursors = new(harness.Store, new LaravelChangePageApplier(new SafeMergeService(queue)), time, notifier);
        RemoteChangePage page = new()
        {
            NextCursor = "synthetic-next-cursor",
            LastChangeLogId = 42,
            CompletesReconciliation = true,
            Changes =
            [
                new RemoteChange
                {
                    ChangeId = 42,
                    ClientUuid = clientUuid,
                    EntityType = "synthetic.records",
                    CanonicalId = "synthetic-canonical-id",
                    Operation = "update",
                    PayloadJson = "{\"displayName\":\"Synthetic remote\"}",
                    SearchText = "Synthetic remote",
                    RowVersion = "2",
                    OccurredAtUtc = Now
                }
            ]
        };

        CursorCommitResult result = await cursors.CommitPageAsync(SourceId, "changes", page, CancellationToken.None);
        CursorCommitResult repeated = await cursors.CommitPageAsync(SourceId, "changes", page, CancellationToken.None);

        Assert.Equal(CursorCommitResult.Applied, result);
        Assert.Equal(CursorCommitResult.AlreadyCommitted, repeated);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Contains("Synthetic patched", (await verification.CachedEntities.SingleAsync()).PayloadJson, StringComparison.Ordinal);
        Assert.Equal(2, await verification.OutboxOperations.CountAsync(item => item.Status == "Held"));
        SyncConflict conflict = await verification.SyncConflicts.SingleAsync();
        Assert.Equal("PendingReview", conflict.Status);
        Assert.Equal(42, (await verification.SyncCheckpoints.SingleAsync()).LastCommittedChangeId);
        ConflictNotification notification = Assert.Single(notifications);
        Assert.Equal(conflict.Id, notification.ConflictId);
        Assert.Equal("synthetic.records", notification.EntityType);
        Assert.Equal("PendingReview", notification.Status);
    }

    [Fact]
    public async Task ResolveAsync_WithADamagedConflictSnapshot_ReportsUnavailableWithoutWritesOrContentExposure()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        SyncEnvelope create = await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
            // The review body no longer carries a readable snapshot, so neither the version it guards nor the field
            // values it stores can be trusted. The branch that needs them has to degrade instead of throwing, because
            // one damaged review must not cost the reviewer the ability to answer the other ones.
            SyncConflict damaged = await context.SyncConflicts.SingleAsync(item => item.Id == conflictId);
            damaged.EnvelopeJson = JsonSerializer.Serialize(new { operationId = damaged.OperationId });
            await context.SaveChangesAsync();
        }

        Dictionary<Guid, string> bodiesBefore;
        await using (LocalStoreDbContext snapshot = harness.Store.CreateContext())
        {
            bodiesBefore = await ReadCommittedBodiesAsync(snapshot);
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            ConflictResolutionResponse response = await ResolveAsync(
                context, Decision(conflictId, rowVersion), User(), CancellationToken.None);
            Assert.Equal(conflictId, response.ConflictId);
            Assert.Equal("Unavailable", response.Status);
            Assert.Null(response.ResolutionOperationId);
            Assert.Equal(0, response.ConflictVersion);
            Assert.DoesNotContain("remote-status", JsonSerializer.Serialize(response), StringComparison.Ordinal);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("PendingReview", (await verification.SyncConflicts.SingleAsync()).Status);
        Assert.Empty(await verification.OutboxOperations
            .Where(item => item.OperationType == SyncCommitSequence.ConflictResolutionOperationType)
            .ToListAsync());
        Assert.Equal(1, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(bodiesBefore, await ReadCommittedBodiesAsync(verification));
        Assert.Equal(create.OperationId, (await verification.OutboxOperations.SingleAsync()).OperationId);
    }

    [Fact]
    public async Task ResolveAsync_WhenTheRepeatedDecisionBodyIsDamaged_ReportsUnavailableAndKeepsTheChainBlocked()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        Guid conflictId;
        string rowVersion;
        Guid resolutionOperationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
            conflictId = (await HoldAsync(context, Hold(clientUuid, "remote-status"), CancellationToken.None)).Id;
            await ResolveAsync(
                context, Decision(conflictId, rowVersion) with { ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
        }

        Dictionary<Guid, string> bodiesBefore;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation damaged = await context.OutboxOperations
                .SingleAsync(item => item.OperationId == resolutionOperationId);
            damaged.EnvelopeJson = JsonSerializer.Serialize(new { operationId = damaged.OperationId });
            await context.SaveChangesAsync();
            bodiesBefore = await ReadCommittedBodiesAsync(context);

            // The repeated decision cannot be matched against its own stored dispatch, so the reviewer receives a
            // degraded answer instead of an exception, and no committed body is silently rewritten to look readable.
            ConflictResolutionResponse repeated = await ResolveAsync(
                context,
                Decision(conflictId, rowVersion) with { ResolutionOperationId = resolutionOperationId },
                User(), CancellationToken.None);
            Assert.Equal("Unavailable", repeated.Status);
            Assert.Equal(resolutionOperationId, repeated.ResolutionOperationId);
            Assert.Equal(0, repeated.ConflictVersion);
            Assert.DoesNotContain("remote-status", JsonSerializer.Serialize(repeated), StringComparison.Ordinal);
        }

        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("PendingResolution", (await verification.SyncConflicts.SingleAsync()).Status);
        Assert.Equal("Held", (await verification.OutboxOperations
            .SingleAsync(item => item.OperationId != resolutionOperationId)).Status);
        Assert.Equal(bodiesBefore, await ReadCommittedBodiesAsync(verification));
    }

    [Fact]
    public async Task RemotePages_WhenTheSamePageAndANewerConflictArrive_KeepCommittedBodiesByteIdentical()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        await harness.SeedCreateAsync(SourceId, Guid.NewGuid(), clientUuid);
        string rowVersion;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            rowVersion = (await context.CachedEntities.SingleAsync()).RowVersion!;
        }

        await harness.SeedPatchAsync(Guid.NewGuid(), clientUuid, rowVersion, Now);
        ManualTimeProvider time = new(Now);
        ConflictQueue queue = new(time);
        ConflictNotifier notifier = new(harness.Store,
            Microsoft.Extensions.Logging.Abstractions.NullLogger<ConflictNotifier>.Instance);
        CursorStore cursors = new(harness.Store, new LaravelChangePageApplier(new SafeMergeService(queue)), time, notifier);
        Dictionary<Guid, string> bodiesBefore;
        Dictionary<Guid, string> historyBefore;
        string decidedRowVersion;
        await using (LocalStoreDbContext baseline = harness.Store.CreateContext())
        {
            decidedRowVersion = (await baseline.CachedEntities.SingleAsync()).RowVersion!;
            bodiesBefore = await ReadCommittedBodiesAsync(baseline);
            historyBefore = await ReadCommittedHistoryAsync(baseline);
        }

        RemoteChangePage firstPage = Page(42, clientUuid, "Synthetic remote one", "2", Now);
        Assert.Equal(CursorCommitResult.Applied,
            await cursors.CommitPageAsync(SourceId, "changes", firstPage, CancellationToken.None));
        Assert.Equal(CursorCommitResult.AlreadyCommitted,
            await cursors.CommitPageAsync(SourceId, "changes", firstPage, CancellationToken.None));

        Guid firstConflictId;
        await using (LocalStoreDbContext verification = harness.Store.CreateContext())
        {
            SyncConflict conflict = await verification.SyncConflicts.SingleAsync();
            firstConflictId = conflict.Id;
            Assert.Equal("PendingReview", conflict.Status);
            Assert.Equal(2, await verification.OutboxOperations.CountAsync(item => item.Status == "Held"));
            Assert.Equal(bodiesBefore, await ReadCommittedBodiesAsync(verification));
            Assert.Equal(historyBefore, await ReadCommittedHistoryAsync(verification));
        }

        // A decision is durably committed while the chain is still held, so the next conflict has to leave that
        // resolution row exactly as it was written: replaying it under the same idempotency key is only safe while
        // its committed body stays byte-identical.
        await using (LocalStoreDbContext decided = harness.Store.CreateContext())
        {
            await ResolveAsync(
                decided, Decision(firstConflictId, decidedRowVersion) with { ResolutionOperationId = Guid.NewGuid() },
                User(), CancellationToken.None);
        }

        Dictionary<Guid, string> decidedBodies;
        Dictionary<Guid, string> decidedHistory;
        await using (LocalStoreDbContext snapshot = harness.Store.CreateContext())
        {
            decidedBodies = await ReadCommittedBodiesAsync(snapshot);
            decidedHistory = await ReadCommittedHistoryAsync(snapshot);
        }

        Assert.Equal(CursorCommitResult.Applied,
            await cursors.CommitPageAsync(SourceId, "changes", Page(43, clientUuid, "Synthetic remote two", "3", Now),
                CancellationToken.None));
        Assert.Equal(CursorCommitResult.AlreadyCommitted,
            await cursors.CommitPageAsync(SourceId, "changes", Page(43, clientUuid, "Synthetic remote two", "3", Now),
                CancellationToken.None));

        await using LocalStoreDbContext final = harness.Store.CreateContext();
        Assert.Equal(2, await final.SyncConflicts.CountAsync());
        Assert.Equal(2, await final.OutboxOperations.CountAsync(item => item.Status == "Held"));
        Assert.Equal(decidedBodies, await ReadCommittedBodiesAsync(final));
        Assert.Equal(decidedHistory, await ReadCommittedHistoryAsync(final));
        Assert.Equal("Pending", (await final.OutboxOperations
            .SingleAsync(item => item.OperationType == SyncCommitSequence.ConflictResolutionOperationType)).Status);
        Assert.Empty(await final.OutboxOperations.Where(item => item.Status == SyncCommitSequence.SentStatus)
            .ToListAsync());
    }

    private static RemoteChangePage Page(
        long changeId,
        Guid clientUuid,
        string displayName,
        string rowVersion,
        DateTimeOffset occurredAtUtc) => new()
    {
        NextCursor = $"synthetic-cursor-{changeId}",
        LastChangeLogId = changeId,
        CompletesReconciliation = true,
        Changes =
        [
            new RemoteChange
            {
                ChangeId = changeId,
                ClientUuid = clientUuid,
                EntityType = "synthetic.records",
                CanonicalId = "synthetic-canonical-id",
                Operation = "update",
                PayloadJson = JsonSerializer.Serialize(new { displayName, status = displayName }),
                SearchText = displayName,
                RowVersion = rowVersion,
                OccurredAtUtc = occurredAtUtc
            }
        ]
    };

    /// <summary>
    /// Reads every committed outbox body. A conflict path may attach review data, but it must never rewrite the
    /// body a pending or held row carries, because that body is what the replay has to send again.
    /// </summary>
    private static async Task<Dictionary<Guid, string>> ReadCommittedBodiesAsync(LocalStoreDbContext context) =>
        (await context.OutboxOperations.AsNoTracking().ToListAsync())
            .ToDictionary(item => item.OperationId, item => item.EnvelopeJson);

    private static async Task<Dictionary<Guid, string>> ReadCommittedHistoryAsync(LocalStoreDbContext context) =>
        (await context.LocalChangeLog.AsNoTracking().ToListAsync())
            .ToDictionary(item => item.OperationId, item => item.PayloadJson);

    private static ConflictQueue Queue() => new(new ManualTimeProvider(Now));

    /// <summary>
    /// Binds the declared production signature (the source id is a service decision, never a client one) so every
    /// site in this file exercises the real API instead of a stale two-argument shape.
    /// </summary>
    private static Task<SyncConflict> HoldAsync(
        LocalStoreDbContext context,
        HoldConflictRequest request,
        CancellationToken cancellationToken) =>
        Queue().HoldAsync(context, SourceId, request, cancellationToken);

    /// <summary>Forwards the harness user tuple to the declared user id, device id and manifest version parameters.</summary>
    private static Task<ConflictResolutionResponse> ResolveAsync(
        LocalStoreDbContext context,
        ConflictResolutionRequest request,
        (Guid UserId, string DeviceId, long ManifestVersion) user,
        CancellationToken cancellationToken) =>
        Queue().ResolveAsync(context, request, user.UserId, user.DeviceId, user.ManifestVersion, cancellationToken);

    private static HoldConflictRequest Hold(Guid clientUuid, string remoteStatus, string? remoteRowVersion = null) => new()
    {
        EntityType = "synthetic.records",
        ClientUuid = clientUuid,
        ConflictClass = ConflictClass.CriticalField,
        RemotePayloadJson = JsonSerializer.Serialize(new { displayName = "Synthetic record", status = remoteStatus }),
        RemoteRowVersion = remoteRowVersion,
        Patches = [new FieldPatch
        {
            FieldName = "status",
            BaseValue = JsonSerializer.SerializeToElement("base-status"),
            LocalValue = JsonSerializer.SerializeToElement("local-status"),
            RemoteValue = JsonSerializer.SerializeToElement(remoteStatus),
            Criticality = FieldCriticality.Critical
        }]
    };

    private static ConflictResolutionRequest Decision(Guid conflictId, string rowVersion, int expectedConflictVersion = 1) => new()
    {
        ConflictId = conflictId,
        ExpectedRowVersion = rowVersion,
        ExpectedConflictVersion = expectedConflictVersion,
        Decision = "local"
    };

    private static (Guid UserId, string DeviceId, long ManifestVersion) User() => (Guid.NewGuid(), "synthetic-device", 1);

    private static string? Read(JsonElement? value) => value?.ValueKind == JsonValueKind.String ? value.Value.GetString() : null;

    private sealed class ConfirmingOutboxTransport(string sourceId, Guid confirmOperationId) : IOutboxTransport, IConfirmableOutboxTransport
    {
        public string SourceId { get; } = sourceId;
        public bool Connected { get; set; } = true;
        public List<Guid> OperationIds { get; } = [];

        public Task SendAsync(OutboxDelivery delivery, CancellationToken cancellationToken) => throw new NotSupportedException();

        public Task<bool> TrySendAsync(OutboxDelivery delivery, CancellationToken cancellationToken)
        {
            if (delivery.OperationId == confirmOperationId)
            {
                OperationIds.Add(delivery.OperationId);
            }

            return Task.FromResult(Connected && delivery.OperationId == confirmOperationId);
        }
    }
}
