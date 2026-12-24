using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.LocalData.Data;
using Microsoft.EntityFrameworkCore;

namespace Alhayah.LocalData.Repositories;

public sealed record DurableOutboxOperation(OutboxOperation Operation, long ChangeId);

public sealed record OutboxChainMember(
    long? ChangeId,
    Guid OperationId,
    string SourceId,
    string EntityType,
    Guid ClientUuid,
    string OperationType,
    string Status);

public sealed record OutboxCommitSequence(
    IReadOnlyList<DurableOutboxOperation> Sequenced,
    IReadOnlyList<OutboxOperation> UnsequencedOperations,
    IReadOnlyList<OutboxChainMember> ChainMembers);

/// <summary>
/// Reads the durable local commit sequence (local_change_log.change_id) as the only ordering and
/// causality source for pending outbox work. CreatedAtUtc and operation identifiers are never used
/// to decide which operation may be dispatched next.
/// </summary>
public static class SyncCommitSequence
{
    public const string PendingStatus = "Pending";
    public const string HeldStatus = "Held";
    public const string SentStatus = "Sent";
    public const string RejectedStatus = "Rejected";
    public const string ConflictResolutionOperationType = "ConflictResolution";
    private const int ParameterChunkSize = 500;

    public static async Task<OutboxCommitSequence> LoadPendingAsync(
        LocalStoreDbContext context,
        string? sourceId = null,
        CancellationToken cancellationToken = default)
    {
        ArgumentNullException.ThrowIfNull(context);
        List<OutboxOperation> pending = await LoadPendingOperationsAsync(context, sourceId, cancellationToken)
            .ConfigureAwait(false);
        if (pending.Count == 0)
        {
            return new OutboxCommitSequence([], [], []);
        }

        Guid[] pendingIds = [.. pending.Select(operation => operation.OperationId)];
        Dictionary<Guid, long> pendingChangeIds = await LoadChangeIdsAsync(context, pendingIds, cancellationToken)
            .ConfigureAwait(false);
        List<DurableOutboxOperation> sequenced = pending
            .Where(operation => pendingChangeIds.ContainsKey(operation.OperationId))
            .OrderBy(operation => pendingChangeIds[operation.OperationId])
            .Select(operation => new DurableOutboxOperation(operation, pendingChangeIds[operation.OperationId]))
            .ToList();
        List<OutboxOperation> unsequenced = [.. pending.Where(operation => !pendingChangeIds.ContainsKey(operation.OperationId))];

        Guid[] chainClientUuids = [.. pending.Select(operation => operation.ClientUuid).Distinct()];
        List<OutboxOperation> chainRows = await LoadChainOperationsAsync(context, sourceId, chainClientUuids, cancellationToken)
            .ConfigureAwait(false);
        Guid[] chainOperationIds = [.. chainRows.Select(operation => operation.OperationId)];
        Dictionary<Guid, long> chainChangeIds = await LoadChangeIdsAsync(context, chainOperationIds, cancellationToken)
            .ConfigureAwait(false);
        List<OutboxChainMember> members =
        [
            .. chainRows
                .Where(operation => sourceId is null || string.Equals(operation.SourceId, sourceId, StringComparison.Ordinal))
                .Select(operation => new OutboxChainMember(
                    chainChangeIds.TryGetValue(operation.OperationId, out long changeId) ? changeId : null,
                    operation.OperationId,
                    operation.SourceId,
                    operation.EntityType,
                    operation.ClientUuid,
                    operation.OperationType,
                    operation.Status))
        ];
        return new OutboxCommitSequence(sequenced, unsequenced, members);
    }

    public static IReadOnlyList<OutboxOperation> SelectSendable(
        OutboxCommitSequence sequence,
        IReadOnlyCollection<Guid>? acknowledgedDuringPass = null)
    {
        ArgumentNullException.ThrowIfNull(sequence);
        HashSet<Guid> released = acknowledgedDuringPass is null ? [] : [.. acknowledgedDuringPass];
        HashSet<(string SourceId, string EntityType, Guid ClientUuid)> incompleteChains =
        [
            .. sequence.UnsequencedOperations.Select(operation =>
                (operation.SourceId, operation.EntityType, operation.ClientUuid))
        ];
        Dictionary<Guid, OutboxOperation> selectable = sequence.Sequenced.ToDictionary(
            item => item.Operation.OperationId,
            item => item.Operation);
        List<(long ChangeId, OutboxOperation Operation)> sendable = [];
        foreach (IGrouping<(string SourceId, string EntityType, Guid ClientUuid), OutboxChainMember> chain in
            sequence.ChainMembers.GroupBy(member => (member.SourceId, member.EntityType, member.ClientUuid)))
        {
            if (incompleteChains.Contains(chain.Key) || chain.Any(member => member.ChangeId is null))
            {
                continue;
            }

            bool blocked = false;
            foreach (OutboxChainMember member in chain.OrderBy(member => member.ChangeId!.Value))
            {
                if (IsTerminal(member, released))
                {
                    continue;
                }

                bool resolution = string.Equals(
                    member.OperationType,
                    ConflictResolutionOperationType,
                    StringComparison.Ordinal);
                if (blocked && !resolution)
                {
                    continue;
                }

                if (member.Status == PendingStatus && selectable.TryGetValue(member.OperationId, out OutboxOperation? operation))
                {
                    sendable.Add((member.ChangeId!.Value, operation));
                }

                blocked = true;
            }
        }

        return [.. sendable.OrderBy(item => item.ChangeId).Select(item => item.Operation)];
    }

    public static async Task<Dictionary<Guid, long>> LoadChangeIdsAsync(
        LocalStoreDbContext context,
        IReadOnlyCollection<Guid> operationIds,
        CancellationToken cancellationToken = default)
    {
        ArgumentNullException.ThrowIfNull(context);
        Dictionary<Guid, long> changeIds = [];
        Guid[] ids = [.. operationIds.Distinct()];
        for (int index = 0; index < ids.Length; index += ParameterChunkSize)
        {
            Guid[] chunk = ids[index..Math.Min(index + ParameterChunkSize, ids.Length)];
            var rows = await context.LocalChangeLog
                .AsNoTracking()
                .Where(change => chunk.Contains(change.OperationId))
                .Select(change => new { change.OperationId, change.ChangeId })
                .ToListAsync(cancellationToken)
                .ConfigureAwait(false);
            foreach (var row in rows)
            {
                changeIds[row.OperationId] = row.ChangeId;
            }
        }

        return changeIds;
    }

    /// <summary>
    /// Re-establishes the base version of the immediate successor of an acknowledged operation from
    /// the acknowledged server values. The durable local change log entry is never rewritten, and the
    /// successor keeps its attempt counter and last attempt timestamp: a rebase changes only which server
    /// state the operation is written against, so the exponential backoff window of an operation that has
    /// already failed stays in force instead of restarting and hot-looping against Laravel.
    /// </summary>
    public static async Task<bool> TryRebaseSuccessorAsync(
        LocalStoreDbContext context,
        Guid acknowledgedOperationId,
        string? canonicalId,
        ulong? baseVersion,
        CancellationToken cancellationToken = default)
    {
        ArgumentNullException.ThrowIfNull(context);
        if (baseVersion is null && string.IsNullOrWhiteSpace(canonicalId))
        {
            return false;
        }

        Dictionary<Guid, long> predecessorChangeIds = await LoadChangeIdsAsync(
            context,
            [acknowledgedOperationId],
            cancellationToken).ConfigureAwait(false);
        if (!predecessorChangeIds.TryGetValue(acknowledgedOperationId, out long predecessorChangeId))
        {
            return false;
        }

        OutboxOperation? predecessor = await context.OutboxOperations
            .AsNoTracking()
            .SingleOrDefaultAsync(operation => operation.OperationId == acknowledgedOperationId, cancellationToken)
            .ConfigureAwait(false);
        if (predecessor is null)
        {
            return false;
        }

        var rows = await (
            from change in context.LocalChangeLog.AsNoTracking()
            join operation in context.OutboxOperations.AsNoTracking() on change.OperationId equals operation.OperationId
            where change.ChangeId > predecessorChangeId &&
                operation.SourceId == predecessor.SourceId &&
                operation.EntityType == predecessor.EntityType &&
                operation.ClientUuid == predecessor.ClientUuid &&
                operation.Status == PendingStatus &&
                operation.OperationType != ConflictResolutionOperationType
            orderby change.ChangeId
            select new { operation.OperationId, change.ChangeId })
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false);
        if (rows.Count == 0)
        {
            return false;
        }

        OutboxOperation? successor = await context.OutboxOperations
            .SingleOrDefaultAsync(operation => operation.OperationId == rows[0].OperationId, cancellationToken)
            .ConfigureAwait(false);
        if (successor is null)
        {
            return false;
        }

        SyncEnvelope? envelope;
        try
        {
            envelope = JsonSerializer.Deserialize<SyncEnvelope>(successor.EnvelopeJson);
        }
        catch (JsonException)
        {
            envelope = null;
        }

        if (envelope is null ||
            envelope.OperationId != successor.OperationId ||
            !string.Equals(envelope.SourceId.Value, successor.SourceId, StringComparison.Ordinal))
        {
            successor.Status = HeldStatus;
            await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
            return false;
        }
        SyncEnvelope rebased = envelope with
        {
            BaseVersion = baseVersion ?? envelope.BaseVersion,
            Entity = envelope.Entity with
            {
                CanonicalId = envelope.Entity.CanonicalId ?? canonicalId
            }
        };
        if (rebased.BaseVersion == envelope.BaseVersion &&
            string.Equals(rebased.Entity.CanonicalId, envelope.Entity.CanonicalId, StringComparison.Ordinal))
        {
            return false;
        }

        successor.EnvelopeJson = JsonSerializer.Serialize(rebased);
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
        return true;
    }

    private static bool IsTerminal(OutboxChainMember member, HashSet<Guid> released) =>
        member.Status is SentStatus or RejectedStatus || released.Contains(member.OperationId);

    private static async Task<List<OutboxOperation>> LoadPendingOperationsAsync(
        LocalStoreDbContext context,
        string? sourceId,
        CancellationToken cancellationToken)
    {
        IQueryable<OutboxOperation> query = context.OutboxOperations.AsNoTracking()
            .Where(operation => operation.Status == PendingStatus);
        if (sourceId is not null)
        {
            query = query.Where(operation => operation.SourceId == sourceId);
        }

        return await query.ToListAsync(cancellationToken).ConfigureAwait(false);
    }

    private static async Task<List<OutboxOperation>> LoadChainOperationsAsync(
        LocalStoreDbContext context,
        string? sourceId,
        Guid[] clientUuids,
        CancellationToken cancellationToken)
    {
        List<OutboxOperation> operations = [];
        for (int index = 0; index < clientUuids.Length; index += ParameterChunkSize)
        {
            Guid[] chunk = clientUuids[index..Math.Min(index + ParameterChunkSize, clientUuids.Length)];
            IQueryable<OutboxOperation> query = context.OutboxOperations.AsNoTracking()
                .Where(operation => chunk.Contains(operation.ClientUuid));
            if (sourceId is not null)
            {
                query = query.Where(operation => operation.SourceId == sourceId);
            }

            operations.AddRange(await query.ToListAsync(cancellationToken).ConfigureAwait(false));
        }

        return operations;
    }
}
