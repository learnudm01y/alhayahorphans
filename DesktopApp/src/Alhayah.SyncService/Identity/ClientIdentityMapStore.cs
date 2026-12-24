using System.Globalization;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Repositories;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Storage;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Storage;

namespace Alhayah.SyncService.Identity;

public sealed class ClientIdentityMapStore
{
    private readonly ISyncServiceStore _store;
    private readonly TimeProvider _timeProvider;

    public ClientIdentityMapStore(ISyncServiceStore store, TimeProvider timeProvider)
    {
        _store = store ?? throw new ArgumentNullException(nameof(store));
        _timeProvider = timeProvider ?? throw new ArgumentNullException(nameof(timeProvider));
    }

    public async Task<int> ResolvePendingReferencesAsync(CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        await using IDbContextTransaction transaction = await context.Database
            .BeginTransactionAsync(cancellationToken)
            .ConfigureAwait(false);
        ClientIdentityMap identities = await LoadIdentityMapAsync(context, cancellationToken).ConfigureAwait(false);
        int changed = await RewritePendingReferencesAsync(
            context,
            identities,
            excludedOperationIds: new HashSet<Guid>(),
            cancellationToken).ConfigureAwait(false);
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
        await transaction.CommitAsync(cancellationToken).ConfigureAwait(false);
        return changed;
    }

    public async Task ApplyPushResultsAsync(
        IReadOnlyList<LaravelPushOperationResult> results,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        await ApplyPushResultsAsync(context, results, cancellationToken).ConfigureAwait(false);
    }

    /// <summary>
    /// Applies an acknowledged push through the context the caller already holds. A caller that opened a
    /// transaction — the outbox acknowledgement — gets the identity map, the cache, the successor rebase and
    /// the pending-reference rewrite inside that same transaction, so an acknowledgement can never become
    /// durable in one table while it is still missing from another.
    /// </summary>
    public async Task ApplyPushResultsAsync(
        LocalStoreDbContext context,
        IReadOnlyList<LaravelPushOperationResult> results,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(context);
        if (context.Database.CurrentTransaction is not null)
        {
            await ApplyAcknowledgementAsync(context, results, cancellationToken).ConfigureAwait(false);
            return;
        }

        await using IDbContextTransaction transaction = await context.Database
            .BeginTransactionAsync(cancellationToken)
            .ConfigureAwait(false);
        await ApplyAcknowledgementAsync(context, results, cancellationToken).ConfigureAwait(false);
        await transaction.CommitAsync(cancellationToken).ConfigureAwait(false);
    }

    private async Task ApplyAcknowledgementAsync(
        LocalStoreDbContext context,
        IReadOnlyList<LaravelPushOperationResult> results,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(results);
        LaravelPushOperationResult[] reported = results
            .Where(result => string.Equals(result.Status, "applied", StringComparison.OrdinalIgnoreCase))
            .ToArray();
        if (reported.Length == 0)
        {
            return;
        }

        ClientIdentityMap identities = await LoadIdentityMapAsync(context, cancellationToken).ConfigureAwait(false);
        foreach (LaravelPushOperationResult result in reported)
        {
            ValidateAppliedResult(result);
        }

        Guid[] reportedOperationIds = [.. reported.Select(result => result.OperationId)];
        Dictionary<Guid, OutboxOperation> operations = await context.OutboxOperations
            .Where(operation => reportedOperationIds.Contains(operation.OperationId))
            .ToDictionaryAsync(operation => operation.OperationId, cancellationToken)
            .ConfigureAwait(false);
        foreach (LaravelPushOperationResult result in reported)
        {
            if (!operations.TryGetValue(result.OperationId, out OutboxOperation? operation))
            {
                throw new InvalidOperationException("An applied result does not match a known outbox operation.");
            }

            if (operation.ClientUuid != result.ClientUuid!.Value)
            {
                throw new InvalidOperationException("An applied result does not match the outbox client UUID.");
            }
        }

        Dictionary<Guid, long> changeIds = await SyncCommitSequence
            .LoadChangeIdsAsync(context, reportedOperationIds, cancellationToken)
            .ConfigureAwait(false);
        LaravelPushOperationResult[] applied = [.. reported
            .Where(result => operations[result.OperationId].Status == SyncCommitSequence.PendingStatus)
            .OrderBy(result => changeIds.TryGetValue(result.OperationId, out long changeId) ? changeId : long.MaxValue)];
        if (applied.Length == 0)
        {
            return;
        }

        Guid[] clientUuids = applied.Select(result => result.ClientUuid!.Value).ToArray();
        Dictionary<Guid, ClientIdentityMappingEntity> mappings = await context.ClientIdentityMap
            .ToDictionaryAsync(mapping => mapping.ClientUuid, cancellationToken)
            .ConfigureAwait(false);
        Dictionary<Guid, CachedEntity> cachedEntities = await context.CachedEntities
            .IgnoreQueryFilters()
            .Where(entity => clientUuids.Contains(entity.ClientUuid))
            .ToDictionaryAsync(entity => entity.ClientUuid, cancellationToken)
            .ConfigureAwait(false);

        DateTimeOffset resolvedAt = _timeProvider.GetUtcNow();
        foreach (LaravelPushOperationResult result in applied)
        {
            Guid clientUuid = result.ClientUuid!.Value;
            if (!cachedEntities.TryGetValue(clientUuid, out CachedEntity? cached))
            {
                throw new InvalidOperationException("An applied result does not match a cached entity.");
            }

            if (!mappings.TryGetValue(clientUuid, out ClientIdentityMappingEntity? mapping))
            {
                mapping = new ClientIdentityMappingEntity
                {
                    ClientUuid = clientUuid,
                    EntityType = cached.EntityType,
                    CanonicalId = result.CanonicalId,
                    ResolvedAtUtc = resolvedAt
                };
                context.ClientIdentityMap.Add(mapping);
                mappings[clientUuid] = mapping;
                identities = identities.AddPending(cached.EntityType, clientUuid);
            }
            else
            {
                mapping.CanonicalId = result.CanonicalId;
                mapping.ResolvedAtUtc ??= resolvedAt;
            }

            identities = identities.Resolve(clientUuid, result.CanonicalId!);

            cached.CanonicalId = result.CanonicalId;
            cached.RowVersion = result.RowVersion;
            cached.BaseVersion = result.BaseVersion?.ToString(CultureInfo.InvariantCulture);
            await SyncCommitSequence.TryRebaseSuccessorAsync(
                context,
                result.OperationId,
                result.CanonicalId,
                result.BaseVersion,
                cancellationToken).ConfigureAwait(false);
        }

        await RewritePendingReferencesAsync(
            context,
            identities,
            applied.Select(result => result.OperationId).ToHashSet(),
            cancellationToken).ConfigureAwait(false);
        await context.SaveChangesAsync(cancellationToken).ConfigureAwait(false);
    }

    private static async Task<ClientIdentityMap> LoadIdentityMapAsync(
        LocalStoreDbContext context,
        CancellationToken cancellationToken)
    {
        List<ClientIdentityMappingEntity> entities = await context.ClientIdentityMap
            .AsNoTracking()
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false);
        ClientIdentityMap identities = ClientIdentityMap.Empty;
        foreach (ClientIdentityMappingEntity entity in entities)
        {
            identities = identities.AddPending(entity.EntityType, entity.ClientUuid);
            if (entity.CanonicalId is not null)
            {
                identities = identities.Resolve(entity.ClientUuid, entity.CanonicalId);
            }
        }

        return identities;
    }

    private static async Task<int> RewritePendingReferencesAsync(
        LocalStoreDbContext context,
        ClientIdentityMap identities,
        IReadOnlySet<Guid> excludedOperationIds,
        CancellationToken cancellationToken)
    {
        List<OutboxOperation> operations = (await context.OutboxOperations
            .Where(operation => operation.Status == "Pending")
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false))
            .Where(operation =>
                operation.SourceId.StartsWith("laravel:", StringComparison.Ordinal) ||
                operation.SourceId.StartsWith("local:", StringComparison.Ordinal))
            .ToList();
        int changed = 0;
        foreach (OutboxOperation operation in operations)
        {
            if (excludedOperationIds.Contains(operation.OperationId))
            {
                continue;
            }

            if (operation.SourceId.StartsWith("local:", StringComparison.Ordinal) &&
                (operation.AttemptCount > 0 || operation.LastAttemptAtUtc is not null))
            {
                continue;
            }

            SyncEnvelope? original = ReadPendingEnvelope(operation);
            if (original is null)
            {
                // One unreadable body may not abort the identity pass of every other chain. The row is parked
                // as Held, which is durable and keeps its own chain blocked, because a Held member is never
                // dispatchable; no content of the row is logged or copied anywhere.
                operation.Status = SyncCommitSequence.HeldStatus;
                changed++;
                continue;
            }

            SyncEnvelope resolved = identities.ResolvePendingReferences(original);
            if (original.OperationType == SyncOperationType.Create)
            {
                resolved = resolved with
                {
                    Entity = resolved.Entity with { CanonicalId = original.Entity.CanonicalId }
                };
            }

            string envelopeJson = JsonSerializer.Serialize(resolved);
            if (string.Equals(operation.EnvelopeJson, envelopeJson, StringComparison.Ordinal))
            {
                continue;
            }

            operation.EnvelopeJson = envelopeJson;
            operation.LastAttemptAtUtc = null;
            changed++;
        }

        return changed;
    }

    /// <summary>
    /// Reads a pending row's committed body. An unparseable document is reported as unreadable instead of
    /// thrown, so one damaged row cannot roll back the acknowledgement of the operations beside it.
    /// </summary>
    private static SyncEnvelope? ReadPendingEnvelope(OutboxOperation operation)
    {
        SyncEnvelope? envelope;
        try
        {
            envelope = JsonSerializer.Deserialize<SyncEnvelope>(operation.EnvelopeJson);
        }
        catch (JsonException)
        {
            return null;
        }

        if (envelope is null ||
            envelope.OperationId != operation.OperationId ||
            !string.Equals(envelope.SourceId.Value, operation.SourceId, StringComparison.Ordinal))
        {
            return null;
        }

        return envelope;
    }

    private static void ValidateAppliedResult(LaravelPushOperationResult result)
    {
        if (result.ClientUuid is null || result.ClientUuid == Guid.Empty ||
            string.IsNullOrWhiteSpace(result.CanonicalId) ||
            string.IsNullOrWhiteSpace(result.RowVersion))
        {
            throw new InvalidOperationException("An applied result is missing canonical identity or row version metadata.");
        }
    }
}
