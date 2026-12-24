using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.SyncService.Ipc;
using Alhayah.SyncService.Security;
using Alhayah.SyncService.Storage;
using Microsoft.EntityFrameworkCore;

namespace Alhayah.SyncService.Services;

/// <summary>
/// Read-only projection of what the device actually knows about one record: canonical identity,
/// outbox state, conflict state, reference resolution, and attachment progress.
/// </summary>
public sealed class EntityStateService
{
    private static readonly string[] AttachmentOwnerTypes = [EntityTypes.Family, EntityTypes.Orphan];

    private readonly ISyncServiceStore _store;
    private readonly TimeProvider _timeProvider;

    public EntityStateService(ISyncServiceStore store, TimeProvider timeProvider)
    {
        _store = store ?? throw new ArgumentNullException(nameof(store));
        _timeProvider = timeProvider ?? throw new ArgumentNullException(nameof(timeProvider));
    }

    public async Task<EntityStateResponse> BuildAsync(
        EntityStateRequest query,
        AuthenticatedSession authenticated,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(query);
        ArgumentNullException.ThrowIfNull(authenticated);
        string sourceId = new SyncSourceId(query.SourceId).Value;
        if (!authenticated.HasPermission(sourceId, LocalPermissions.Read))
        {
            throw new SyncServiceException("unauthorized");
        }

        if (query.ClientUuid == Guid.Empty || string.IsNullOrWhiteSpace(query.EntityType))
        {
            throw new SyncServiceException("invalid_request");
        }

        await using LocalStoreDbContext context = _store.CreateContext();
        CachedEntity? entity = await context.CachedEntities
            .IgnoreQueryFilters()
            .FirstOrDefaultAsync(item =>
                item.SourceId == sourceId &&
                item.EntityType == query.EntityType &&
                item.ClientUuid == query.ClientUuid,
                cancellationToken)
            .ConfigureAwait(false);
        if (entity is null)
        {
            return new EntityStateResponse
            {
                ClientUuid = query.ClientUuid,
                IdentityState = IdentityStateCodes.Unknown,
                SyncState = SyncStateCodes.NotFound,
                References = [],
                Attachments = EmptySummary()
            };
        }

        ClientIdentityMappingEntity? mapping = await context.ClientIdentityMap
            .AsNoTracking()
            .FirstOrDefaultAsync(item => item.ClientUuid == entity.ClientUuid, cancellationToken)
            .ConfigureAwait(false);
        OutboxOperation? operation = (await context.OutboxOperations
            .AsNoTracking()
            .Where(item => item.SourceId == sourceId &&
                item.EntityType == entity.EntityType &&
                item.ClientUuid == entity.ClientUuid)
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false))
            .OrderByDescending(item => item.CreatedAtUtc)
            .FirstOrDefault();
        SyncConflict? conflict = (await context.SyncConflicts
            .AsNoTracking()
            .Where(item => item.SourceId == sourceId &&
                item.ClientUuid == entity.ClientUuid &&
                (item.Status == "PendingReview" || item.Status == "PendingResolution"))
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false))
            .OrderByDescending(item => item.CreatedAtUtc)
            .FirstOrDefault();

        EntityDescriptor descriptor = ReadDescriptor(operation, entity);
        ClientIdentityMap identityMap = await BuildIdentityMapAsync(context, descriptor, cancellationToken)
            .ConfigureAwait(false);
        SyncEnvelope probe = new()
        {
            OperationId = operation?.OperationId ?? Guid.Empty,
            SourceId = new SyncSourceId(sourceId),
            DeviceId = operation?.DeviceId ?? string.Empty,
            Entity = descriptor,
            OperationType = SyncOperationType.Create,
            OccurredAtUtc = _timeProvider.GetUtcNow(),
            Patches = []
        };
        EntityDescriptor resolved = identityMap.ResolvePendingReferences(probe).Entity;
        ClientIdentityResolution resolution = identityMap.Evaluate(resolved);
        IReadOnlyList<EntityStateReference> references = [.. resolved.References.Select(reference =>
            new EntityStateReference
            {
                FieldName = reference.FieldName,
                TargetEntityType = reference.TargetEntityType,
                TargetClientUuid = reference.TargetClientUuid,
                TargetCanonicalId = reference.TargetCanonicalId,
                Kind = reference.Kind.ToString(),
                State = ReferenceState(reference)
            })];
        AttachmentSummary attachments = AttachmentOwnerTypes.Contains(entity.EntityType)
            ? await BuildAttachmentSummaryAsync(context, sourceId, entity, cancellationToken).ConfigureAwait(false)
            : EmptySummary();

        SyncCheckpoint? checkpoint = await context.SyncCheckpoints.AsNoTracking()
            .SingleOrDefaultAsync(item => item.SourceId == sourceId && item.Channel == "changes", cancellationToken)
            .ConfigureAwait(false);

        return new EntityStateResponse
        {
            ClientUuid = entity.ClientUuid,
            RowVersion = entity.RowVersion,
            LastSuccessfulSourcePullAtUtc = sourceId.StartsWith("laravel:", StringComparison.Ordinal) &&
                checkpoint is { ReconciliationRequired: false, LastCommittedChangeId: not null, Cursor: not null }
                ? checkpoint.UpdatedAtUtc : null,
            CanonicalId = entity.CanonicalId ?? mapping?.CanonicalId,
            IdentityState = resolution switch
            {
                ClientIdentityResolution.Ready => IdentityStateCodes.Ready,
                ClientIdentityResolution.BlockedDeletedReference => IdentityStateCodes.BlockedDeleted,
                _ => IdentityStateCodes.PendingReference
            },
            SyncState = conflict is not null
                ? SyncStateCodes.Conflict
                : operation?.Status switch
                {
                    "Held" => SyncStateCodes.Held,
                    "Sent" => SyncStateCodes.Sent,
                    "Deferred" => SyncStateCodes.Deferred,
                    "Rejected" => SyncStateCodes.Held,
                    "Pending" => SyncStateCodes.Queued,
                    _ => SyncStateCodes.CommittedLocal
                },
            HasConflict = conflict is not null,
            ConflictClass = conflict?.ConflictClass,
            References = references,
            Attachments = attachments,
            Provenance = new EntityStateProvenance
            {
                SourceId = entity.SourceId,
                DeviceId = operation?.DeviceId ?? entity.DeletedByDeviceId ?? string.Empty,
                CreatedAtUtc = entity.CreatedAtUtc,
                UpdatedAtUtc = entity.UpdatedAtUtc,
                DeletedAtUtc = entity.DeletedAtUtc
            }
        };
    }

    private static string ReferenceState(EntityReference reference)
    {
        if (reference.IsDeleted)
        {
            return IdentityStateCodes.BlockedDeleted;
        }

        if (!string.IsNullOrWhiteSpace(reference.TargetCanonicalId))
        {
            return IdentityStateCodes.Ready;
        }

        return reference.TargetClientUuid is null ? IdentityStateCodes.Unknown : IdentityStateCodes.PendingReference;
    }

    private static async Task<ClientIdentityMap> BuildIdentityMapAsync(
        LocalStoreDbContext context,
        EntityDescriptor descriptor,
        CancellationToken cancellationToken)
    {
        List<Guid> tracked = [descriptor.ClientUuid];
        tracked.AddRange(descriptor.References
            .Where(reference => reference.TargetClientUuid is Guid id && id != Guid.Empty)
            .Select(reference => reference.TargetClientUuid!.Value));
        ClientIdentityMappingEntity[] rows = [.. await context.ClientIdentityMap
            .AsNoTracking()
            .Where(item => tracked.Contains(item.ClientUuid))
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false)];
        ClientIdentityMap map = ClientIdentityMap.Empty;
        foreach (ClientIdentityMappingEntity row in rows)
        {
            map = map.AddPending(row.EntityType, row.ClientUuid);
            if (!string.IsNullOrWhiteSpace(row.CanonicalId))
            {
                map = map.Resolve(row.ClientUuid, row.CanonicalId!);
            }
        }

        return map;
    }

    private static EntityDescriptor ReadDescriptor(OutboxOperation? operation, CachedEntity entity)
    {
        if (operation is not null)
        {
            try
            {
                JsonNode? node = JsonNode.Parse(operation.EnvelopeJson)?["entity"];
                EntityDescriptor? parsed = JsonSerializer.Deserialize<EntityDescriptor>(node, SyncServiceJson.Options);
                if (parsed is not null)
                {
                    return parsed with
                    {
                        CanonicalId = parsed.CanonicalId ?? entity.CanonicalId,
                        References = parsed.References is { Count: > 0 } list ? [.. list] : []
                    };
                }
            }
            catch (JsonException)
            {
            }
        }

        return new EntityDescriptor
        {
            EntityType = entity.EntityType,
            ClientUuid = entity.ClientUuid,
            CanonicalId = entity.CanonicalId,
            References = []
        };
    }

    private static AttachmentSummary EmptySummary() => new()
    {
        Total = 0,
        Sent = 0,
        Queued = 0,
        Held = 0,
        AwaitingOwnerCanonicalId = 0
    };

    private static async Task<AttachmentSummary> BuildAttachmentSummaryAsync(
        LocalStoreDbContext context,
        string sourceId,
        CachedEntity owner,
        CancellationToken cancellationToken)
    {
        CachedEntity[] attachments = [.. await context.CachedEntities
            .IgnoreQueryFilters()
            .Where(item => item.SourceId == sourceId && item.EntityType == EntityTypes.Attachment)
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false)];
        Guid ownerKey = owner.ClientUuid;
        List<CachedEntity> owned = [.. attachments.Where(item => BelongsTo(item.PayloadJson, ownerKey))];
        if (owned.Count == 0)
        {
            return EmptySummary();
        }

        Guid[] ids = [.. owned.Select(item => item.ClientUuid)];
        OutboxOperation[] operations = [.. await context.OutboxOperations
            .AsNoTracking()
            .Where(item => item.SourceId == sourceId &&
                item.EntityType == EntityTypes.Attachment &&
                ids.Contains(item.ClientUuid))
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false)];
        Dictionary<Guid, string> statusByClient = [];
        foreach (OutboxOperation operation in operations.OrderBy(item => item.CreatedAtUtc))
        {
            statusByClient[operation.ClientUuid] = operation.Status;
        }

        int sent = 0;
        int queued = 0;
        int held = 0;
        int awaiting = 0;
        foreach (CachedEntity attachment in owned)
        {
            string status = statusByClient.GetValueOrDefault(attachment.ClientUuid, string.Empty);
            switch (status)
            {
                case "Sent":
                    sent++;
                    break;
                case "Held":
                case "Rejected":
                    held++;
                    break;
                case "Pending":
                case "Deferred":
                    queued++;
                    break;
                default:
                    break;
            }

            if (string.IsNullOrWhiteSpace(owner.CanonicalId) &&
                string.IsNullOrWhiteSpace(CanonicalAttachmentId(attachment.PayloadJson)))
            {
                awaiting++;
            }
        }

        return new AttachmentSummary
        {
            Total = owned.Count,
            Sent = sent,
            Queued = queued,
            Held = held,
            AwaitingOwnerCanonicalId = awaiting
        };
    }

    private static bool BelongsTo(string payloadJson, Guid ownerClientUuid)
    {
        try
        {
            JsonNode? node = JsonNode.Parse(payloadJson)?["clientUuid"];
            return node is not null && Guid.Parse(node.GetValue<string>()) == ownerClientUuid;
        }
        catch (Exception exception) when (exception is JsonException or FormatException or InvalidOperationException)
        {
            return false;
        }
    }

    private static string? CanonicalAttachmentId(string payloadJson)
    {
        try
        {
            return JsonNode.Parse(payloadJson)?["canonicalAttachmentId"]?.GetValue<string>();
        }
        catch (Exception exception) when (exception is JsonException or InvalidOperationException)
        {
            return null;
        }
    }
}
