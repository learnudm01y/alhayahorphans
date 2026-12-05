using System.Text.Json.Serialization;
using Alhayah.Contracts.Domain;

namespace Alhayah.Contracts.Ipc;

public static class RepositoryCommands
{
    public const string Read = "repository.read";
    public const string Search = "repository.search";
    public const string Save = "repository.save";
    public const string Query = "repository.query";
    public const string Backup = "repository.backup";
    public const string Restore = "repository.restore";
    public const string StageAttachment = "repository.attachment.stage";
    public const string ListAttachments = "repository.attachment.list";
    public const string OpenAttachment = "repository.attachment.open";
    public const string ReleaseAttachment = "repository.attachment.release";
    public const string EntityState = "repository.entity.state";
}

public static class SyncStateCodes
{
    public const string NotFound = "not_found";
    public const string CommittedLocal = "committed_local";
    public const string Queued = "queued";
    public const string Held = "held";
    public const string Deferred = "deferred";
    public const string Sent = "sent";
    public const string Conflict = "conflict";
}

public static class IdentityStateCodes
{
    public const string Unknown = "unknown";
    public const string Ready = "ready";
    public const string PendingReference = "pending_reference";
    public const string BlockedDeleted = "blocked_deleted";
}

public sealed record ReadEntityRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("clientUuid")]
    public required Guid ClientUuid { get; init; }
}

public sealed record ReadEntityResponse
{
    [JsonPropertyName("entity")]
    public RepositoryEntity? Entity { get; init; }
}

public sealed record SearchEntitiesRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("query")]
    public required string Query { get; init; }

    [JsonPropertyName("limit")]
    public int Limit { get; init; } = 200;
}

public sealed record QueryEntitiesRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("skip")]
    public int Skip { get; init; }

    [JsonPropertyName("take")]
    public int Take { get; init; } = 200;

    [JsonPropertyName("includeDeleted")]
    public bool IncludeDeleted { get; init; }
}

public sealed record SaveEntityRequest
{
    [JsonPropertyName("envelope")]
    public required SyncEnvelope Envelope { get; init; }

    [JsonPropertyName("payloadJson")]
    public string? PayloadJson { get; init; }

    [JsonPropertyName("searchText")]
    public string? SearchText { get; init; }
}

public sealed record SaveEntityResponse
{
    [JsonPropertyName("entity")]
    public required RepositoryEntity Entity { get; init; }
}

public sealed record EntityListResponse
{
    [JsonPropertyName("items")]
    public required IReadOnlyList<RepositoryEntity> Items { get; init; }

    [JsonPropertyName("totalCount")]
    public required int TotalCount { get; init; }
}

public sealed record RepositoryEntity
{
    [JsonPropertyName("clientUuid")]
    public required Guid ClientUuid { get; init; }

    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("canonicalId")]
    public string? CanonicalId { get; init; }

    [JsonPropertyName("payloadJson")]
    public required string PayloadJson { get; init; }

    [JsonPropertyName("baseVersion")]
    public string? BaseVersion { get; init; }

    [JsonPropertyName("rowVersion")]
    public string? RowVersion { get; init; }

    [JsonPropertyName("createdAtUtc")]
    public required DateTimeOffset CreatedAtUtc { get; init; }

    [JsonPropertyName("updatedAtUtc")]
    public required DateTimeOffset UpdatedAtUtc { get; init; }

    [JsonPropertyName("deletedAtUtc")]
    public DateTimeOffset? DeletedAtUtc { get; init; }

    [JsonPropertyName("deletedByDeviceId")]
    public string? DeletedByDeviceId { get; init; }
}

public sealed record BackupRequest
{
    [JsonPropertyName("destinationDirectory")]
    public string? DestinationDirectory { get; init; }
}

public sealed record BackupResponse
{
    [JsonPropertyName("directoryPath")]
    public required string DirectoryPath { get; init; }

    [JsonPropertyName("databasePath")]
    public required string DatabasePath { get; init; }

    [JsonPropertyName("manifestPath")]
    public required string ManifestPath { get; init; }
}

public sealed record RestoreRequest
{
    [JsonPropertyName("backupDirectory")]
    public required string BackupDirectory { get; init; }

    [JsonPropertyName("destinationDatabasePath")]
    public required string DestinationDatabasePath { get; init; }

    [JsonPropertyName("destinationAttachmentDirectory")]
    public required string DestinationAttachmentDirectory { get; init; }
}

public sealed record RestoreResponse
{
    [JsonPropertyName("destinationDatabasePath")]
    public required string DestinationDatabasePath { get; init; }

    [JsonPropertyName("destinationAttachmentDirectory")]
    public required string DestinationAttachmentDirectory { get; init; }
}

public sealed record StageAttachmentRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("ownerClientUuid")]
    public required Guid OwnerClientUuid { get; init; }

    [JsonPropertyName("attachmentClientUuid")]
    public required Guid AttachmentClientUuid { get; init; }

    [JsonPropertyName("operationId")]
    public required Guid OperationId { get; init; }

    [JsonPropertyName("attachmentReferenceKind")]
    public required string AttachmentReferenceKind { get; init; }

    [JsonPropertyName("localSourcePath")]
    public required string LocalSourcePath { get; init; }

    [JsonPropertyName("fileSize")]
    public long FileSize { get; init; }

    [JsonPropertyName("originalFileName")]
    public required string OriginalFileName { get; init; }

    [JsonPropertyName("mimeType")]
    public required string MimeType { get; init; }
}

public sealed record StageAttachmentResponse
{
    [JsonPropertyName("entity")]
    public required RepositoryEntity Entity { get; init; }

    [JsonPropertyName("syncState")]
    public required string SyncState { get; init; }

    [JsonPropertyName("reusedExistingContent")]
    public bool ReusedExistingContent { get; init; }
}

public sealed record ListAttachmentsRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("ownerClientUuid")]
    public required Guid OwnerClientUuid { get; init; }
}

public sealed record OpenAttachmentRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("attachmentClientUuid")]
    public required Guid AttachmentClientUuid { get; init; }
}

public sealed record OpenAttachmentResponse
{
    [JsonPropertyName("stagedPath")]
    public required string StagedPath { get; init; }

    [JsonPropertyName("originalFileName")]
    public required string OriginalFileName { get; init; }

    [JsonPropertyName("mimeType")]
    public required string MimeType { get; init; }

    [JsonPropertyName("fileSize")]
    public required long FileSize { get; init; }
}

public sealed record ReleaseAttachmentRequest
{
    [JsonPropertyName("stagedPath")]
    public required string StagedPath { get; init; }
}

public sealed record EntityStateRequest
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("clientUuid")]
    public required Guid ClientUuid { get; init; }
}

public sealed record EntityStateResponse
{
    [JsonPropertyName("clientUuid")]
    public required Guid ClientUuid { get; init; }

    [JsonPropertyName("canonicalId")]
    public string? CanonicalId { get; init; }

    [JsonPropertyName("identityState")]
    public required string IdentityState { get; init; }

    [JsonPropertyName("syncState")]
    public required string SyncState { get; init; }

    [JsonPropertyName("hasConflict")]
    public bool HasConflict { get; init; }

    [JsonPropertyName("conflictClass")]
    public string? ConflictClass { get; init; }

    [JsonPropertyName("references")]
    public required IReadOnlyList<EntityStateReference> References { get; init; }

    [JsonPropertyName("attachments")]
    public required AttachmentSummary Attachments { get; init; }

    [JsonPropertyName("provenance")]
    public EntityStateProvenance? Provenance { get; init; }

    [JsonPropertyName("rowVersion")]
    public string? RowVersion { get; init; }

    [JsonPropertyName("lastSuccessfulSourcePullAtUtc")]
    public DateTimeOffset? LastSuccessfulSourcePullAtUtc { get; init; }
}

public sealed record EntityStateReference
{
    [JsonPropertyName("fieldName")]
    public required string FieldName { get; init; }

    [JsonPropertyName("targetEntityType")]
    public required string TargetEntityType { get; init; }

    [JsonPropertyName("targetClientUuid")]
    public Guid? TargetClientUuid { get; init; }

    [JsonPropertyName("targetCanonicalId")]
    public string? TargetCanonicalId { get; init; }

    [JsonPropertyName("kind")]
    public required string Kind { get; init; }

    [JsonPropertyName("state")]
    public required string State { get; init; }
}

public sealed record AttachmentSummary
{
    [JsonPropertyName("total")]
    public int Total { get; init; }

    [JsonPropertyName("sent")]
    public int Sent { get; init; }

    [JsonPropertyName("queued")]
    public int Queued { get; init; }

    [JsonPropertyName("held")]
    public int Held { get; init; }

    [JsonPropertyName("awaitingOwnerCanonicalId")]
    public int AwaitingOwnerCanonicalId { get; init; }
}

public sealed record EntityStateProvenance
{
    [JsonPropertyName("sourceId")]
    public required string SourceId { get; init; }

    [JsonPropertyName("deviceId")]
    public required string DeviceId { get; init; }

    [JsonPropertyName("createdAtUtc")]
    public required DateTimeOffset CreatedAtUtc { get; init; }

    [JsonPropertyName("updatedAtUtc")]
    public required DateTimeOffset UpdatedAtUtc { get; init; }

    [JsonPropertyName("deletedAtUtc")]
    public DateTimeOffset? DeletedAtUtc { get; init; }
}
