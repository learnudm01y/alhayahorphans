using System.Security.Cryptography;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.LocalData.Services;
using Alhayah.SyncService.Ipc;
using Alhayah.SyncService.Security;
using Alhayah.SyncService.Storage;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Logging;

namespace Alhayah.SyncService.Services;

/// <summary>
/// Stages device-local attachment bytes into the encrypted vault and persists their descriptor as a
/// cached entity through the same unit of work the registration flow uses, so the service stays the
/// only writer of the device database.
/// </summary>
public sealed class AttachmentService
{
    public const long MaximumAttachmentBytes = 64L * 1024 * 1024;
    public const int ChunkBytes = 5 * 1024 * 1024;

    private static readonly string[] OwnerEntityTypes = [EntityTypes.Family, EntityTypes.Orphan];
    private static readonly string[] ReferenceKinds = ["data", "person"];

    private readonly ISyncServiceStore _store;
    private readonly EncryptedAttachmentStore _vault;
    private readonly AttachmentVault _staging;
    private readonly TimeProvider _timeProvider;
    private readonly ILogger<AttachmentService> _logger;

    public AttachmentService(
        ISyncServiceStore store,
        EncryptedAttachmentStore vault,
        AttachmentVault staging,
        TimeProvider timeProvider,
        ILogger<AttachmentService> logger)
    {
        _store = store ?? throw new ArgumentNullException(nameof(store));
        _vault = vault ?? throw new ArgumentNullException(nameof(vault));
        _staging = staging ?? throw new ArgumentNullException(nameof(staging));
        _timeProvider = timeProvider ?? throw new ArgumentNullException(nameof(timeProvider));
        _logger = logger ?? throw new ArgumentNullException(nameof(logger));
    }

    public async Task<StageAttachmentResponse> StageAsync(
        StageAttachmentRequest stage,
        AuthenticatedSession authenticated,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(stage);
        ArgumentNullException.ThrowIfNull(authenticated);
        string sourceId = EnsureSource(stage.SourceId, authenticated, LocalPermissions.Save);
        if (stage.AttachmentClientUuid == Guid.Empty || stage.OwnerClientUuid == Guid.Empty || stage.OperationId == Guid.Empty)
        {
            throw new SyncServiceException("invalid_request");
        }

        if (Array.IndexOf(OwnerEntityTypes, stage.EntityType) < 0 ||
            Array.IndexOf(ReferenceKinds, stage.AttachmentReferenceKind) < 0)
        {
            throw new SyncServiceException("invalid_request");
        }

        string fileName = SafeFileName(stage.OriginalFileName);
        string mimeType = stage.MimeType.Trim();
        if (mimeType.Length is < 4 or > 127 || !mimeType.Contains('/', StringComparison.Ordinal))
        {
            throw new SyncServiceException("invalid_request");
        }

        long fileSize = RequireLocalSourceFile(stage.LocalSourcePath, stage.FileSize);
        CachedEntity owner = await LoadOwnerAsync(sourceId, stage.EntityType, stage.OwnerClientUuid, cancellationToken)
            .ConfigureAwait(false);
        string sha256 = await ComputeSha256Async(stage.LocalSourcePath, cancellationToken).ConfigureAwait(false);

        CachedEntity? existing = await FindAttachmentAsync(sourceId, stage.AttachmentClientUuid, cancellationToken)
            .ConfigureAwait(false);
        if (existing is not null)
        {
            return await ReplayExistingAsync(existing, sha256, authenticated, sourceId, cancellationToken)
                .ConfigureAwait(false);
        }

        string storageName = $"{stage.AttachmentClientUuid:N}.bin";
        bool reused = false;
        if (_vault.Exists(storageName))
        {
            reused = true;
        }
        else
        {
            string? shared = await FindSharedStorageNameAsync(sourceId, stage.OwnerClientUuid, sha256, cancellationToken)
                .ConfigureAwait(false);
            if (shared is not null)
            {
                storageName = shared;
                reused = true;
            }
            else
            {
                await EncryptSourceAsync(stage.LocalSourcePath, storageName, cancellationToken).ConfigureAwait(false);
            }
        }

        DateTimeOffset now = _timeProvider.GetUtcNow();
        string payloadJson = BuildPayload(
            stage,
            owner,
            sourceId,
            authenticated.Session.DeviceId,
            fileName,
            mimeType,
            sha256,
            storageName,
            reused,
            fileSize,
            now);
        SyncEnvelope envelope = new()
        {
            OperationId = stage.OperationId,
            SourceId = new SyncSourceId(sourceId),
            DeviceId = authenticated.Session.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = EntityTypes.Attachment,
                ClientUuid = stage.AttachmentClientUuid,
                CanonicalId = null,
                References =
                [
                    new EntityReference
                    {
                        FieldName = OwnerReferenceField(stage.AttachmentReferenceKind),
                        TargetEntityType = stage.EntityType,
                        TargetClientUuid = stage.OwnerClientUuid,
                        TargetCanonicalId = owner.CanonicalId,
                        Kind = EntityReferenceKind.Attachment
                    }
                ]
            },
            OperationType = SyncOperationType.Create,
            OccurredAtUtc = now,
            Patches = []
        };

        CachedEntity descriptor;
        try
        {
            await using LocalStoreDbContext context = _store.CreateContext();
            descriptor = await new UnitOfWork(context).CreateAsync(
                envelope,
                payloadJson,
                $"{fileName} {mimeType}",
                new LocalAuditContext(
                    authenticated.User.Id,
                    RepositoryCommands.StageAttachment,
                    authenticated.Manifest.ManifestVersion),
                cancellationToken).ConfigureAwait(false);
        }
        catch (InvalidOperationException)
        {
            CachedEntity? raced = await FindAttachmentAsync(sourceId, stage.AttachmentClientUuid, cancellationToken)
                .ConfigureAwait(false);
            if (raced is null)
            {
                throw;
            }

            return new StageAttachmentResponse
            {
                Entity = Map(raced),
                SyncState = await ReadSyncStateAsync(sourceId, raced.ClientUuid, cancellationToken).ConfigureAwait(false),
                ReusedExistingContent = reused
            };
        }

        _logger.LogInformation(
            new EventId(30301, "attachment.staged"),
            "Attachment {AttachmentClientUuid} for owner type {OwnerEntityType} was staged with queued sync state.",
            descriptor.ClientUuid,
            stage.EntityType);
        return new StageAttachmentResponse
        {
            Entity = Map(descriptor),
            SyncState = SyncStateCodes.Queued,
            ReusedExistingContent = reused
        };
    }

    public async Task<IReadOnlyList<RepositoryEntity>> ListAsync(
        ListAttachmentsRequest list,
        AuthenticatedSession authenticated,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(list);
        string sourceId = EnsureSource(list.SourceId, authenticated, LocalPermissions.Read);
        if (list.OwnerClientUuid == Guid.Empty || Array.IndexOf(OwnerEntityTypes, list.EntityType) < 0)
        {
            throw new SyncServiceException("invalid_request");
        }

        return await ListOwnerAttachmentsAsync(sourceId, list.OwnerClientUuid, cancellationToken).ConfigureAwait(false);
    }

    public async Task<OpenAttachmentResponse> OpenAsync(
        OpenAttachmentRequest open,
        AuthenticatedSession authenticated,
        CancellationToken cancellationToken)
    {
        ArgumentNullException.ThrowIfNull(open);
        string sourceId = EnsureSource(open.SourceId, authenticated, LocalPermissions.Read);
        if (open.AttachmentClientUuid == Guid.Empty)
        {
            throw new SyncServiceException("invalid_request");
        }

        CachedEntity? descriptor = await FindAttachmentAsync(sourceId, open.AttachmentClientUuid, cancellationToken)
            .ConfigureAwait(false)
            ?? throw new KeyNotFoundException();
        JsonObject payload = Parse(descriptor.PayloadJson);
        string storageName = payload["storageName"]?.GetValue<string>()
            ?? throw new InvalidDataException("The attachment descriptor has no storage name.");
        long declaredSize = payload["fileSize"]?.GetValue<long>() ?? 0;
        if (declaredSize <= 0)
        {
            throw new InvalidDataException("The attachment descriptor has no usable size.");
        }

        StagedAttachmentRead staged = _staging.BeginRead(declaredSize);
        try
        {
            await using (Stream plaintext = await _vault.OpenReadAsync(storageName, cancellationToken).ConfigureAwait(false))
            {
                await using FileStream output = new(
                    staged.StagedPath,
                    FileMode.CreateNew,
                    FileAccess.Write,
                    FileShare.None,
                    81920,
                    useAsync: true);
                await plaintext.CopyToAsync(output, cancellationToken).ConfigureAwait(false);
            }

            _staging.FinalizeRead(staged);
        }
        catch
        {
            _staging.Release(staged.StagedPath);
            throw;
        }

        return new OpenAttachmentResponse
        {
            StagedPath = staged.StagedPath,
            OriginalFileName = SafeFileName(payload["originalFileName"]?.GetValue<string>() ?? descriptor.ClientUuid.ToString("N")),
            MimeType = payload["mimeType"]?.GetValue<string>() ?? "application/octet-stream",
            FileSize = new FileInfo(staged.StagedPath).Length
        };
    }

    public bool Release(string stagedPath) => _staging.Release(stagedPath);

    public void CleanupExpired() => _ = _staging.CleanupExpired();

    private async Task<StageAttachmentResponse> ReplayExistingAsync(
        CachedEntity existing,
        string sha256,
        AuthenticatedSession authenticated,
        string sourceId,
        CancellationToken cancellationToken)
    {
        JsonObject payload = Parse(existing.PayloadJson);
        if (!string.Equals(payload["sha256"]?.GetValue<string>(), sha256, StringComparison.OrdinalIgnoreCase))
        {
            throw new SyncServiceException("attachment_content_changed");
        }

        if (!string.Equals(payload["deviceId"]?.GetValue<string>(), authenticated.Session.DeviceId, StringComparison.Ordinal))
        {
            throw new SyncServiceException("unauthorized");
        }

        return new StageAttachmentResponse
        {
            Entity = Map(existing),
            SyncState = await ReadSyncStateAsync(sourceId, existing.ClientUuid, cancellationToken).ConfigureAwait(false),
            ReusedExistingContent = payload["reusedExistingContent"]?.GetValue<bool>() ?? false
        };
    }

    private async Task<CachedEntity> LoadOwnerAsync(
        string sourceId,
        string ownerEntityType,
        Guid ownerClientUuid,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        CachedEntity? owner = await context.CachedEntities
            .IgnoreQueryFilters()
            .FirstOrDefaultAsync(entity =>
                entity.SourceId == sourceId &&
                entity.EntityType == ownerEntityType &&
                entity.ClientUuid == ownerClientUuid,
                cancellationToken)
            .ConfigureAwait(false);
        if (owner is null)
        {
            throw new SyncServiceException("owner_not_found");
        }

        if (owner.DeletedAtUtc is not null)
        {
            throw new SyncServiceException("owner_deleted");
        }

        return owner;
    }

    private async Task<CachedEntity?> FindAttachmentAsync(
        string sourceId,
        Guid attachmentClientUuid,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        return await context.CachedEntities
            .IgnoreQueryFilters()
            .FirstOrDefaultAsync(entity =>
                entity.SourceId == sourceId &&
                entity.EntityType == EntityTypes.Attachment &&
                entity.ClientUuid == attachmentClientUuid,
                cancellationToken)
            .ConfigureAwait(false);
    }

    private async Task<IReadOnlyList<RepositoryEntity>> ListOwnerAttachmentsAsync(
        string sourceId,
        Guid ownerClientUuid,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        CachedEntity[] candidates = [.. (await context.CachedEntities
            .IgnoreQueryFilters()
            .Where(entity => entity.SourceId == sourceId && entity.EntityType == EntityTypes.Attachment)
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false))
            .OrderBy(entity => entity.CreatedAtUtc)];
        return [.. candidates
            .Where(entity => OwnerOf(entity.PayloadJson) == ownerClientUuid)
            .Select(Map)];
    }

    private async Task<string?> FindSharedStorageNameAsync(
        string sourceId,
        Guid ownerClientUuid,
        string sha256,
        CancellationToken cancellationToken)
    {
        foreach (RepositoryEntity entity in await ListOwnerAttachmentsAsync(
                     sourceId,
                     ownerClientUuid,
                     cancellationToken).ConfigureAwait(false))
        {
            JsonObject payload = Parse(entity.PayloadJson);
            string? storageName = payload["storageName"]?.GetValue<string>();
            if (storageName is not null &&
                string.Equals(payload["sha256"]?.GetValue<string>(), sha256, StringComparison.OrdinalIgnoreCase) &&
                _vault.Exists(storageName))
            {
                return storageName;
            }
        }

        return null;
    }

    private async Task<string> ReadSyncStateAsync(
        string sourceId,
        Guid clientUuid,
        CancellationToken cancellationToken)
    {
        await using LocalStoreDbContext context = _store.CreateContext();
        OutboxOperation? operation = (await context.OutboxOperations
            .Where(entry => entry.SourceId == sourceId &&
                entry.EntityType == EntityTypes.Attachment &&
                entry.ClientUuid == clientUuid)
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false))
            .OrderByDescending(entry => entry.CreatedAtUtc)
            .FirstOrDefault();
        return operation?.Status switch
        {
            "Held" => SyncStateCodes.Held,
            "Sent" => SyncStateCodes.Sent,
            "Deferred" => SyncStateCodes.Deferred,
            "Pending" => SyncStateCodes.Queued,
            _ => SyncStateCodes.CommittedLocal
        };
    }

    private async Task EncryptSourceAsync(string sourcePath, string storageName, CancellationToken cancellationToken)
    {
        await using FileStream source = new(
            sourcePath,
            FileMode.Open,
            FileAccess.Read,
            FileShare.Read,
            81920,
            useAsync: true);
        await _vault.SaveAsync(source, storageName, cancellationToken).ConfigureAwait(false);
    }

    private static async Task<string> ComputeSha256Async(string sourcePath, CancellationToken cancellationToken)
    {
        await using FileStream source = new(
            sourcePath,
            FileMode.Open,
            FileAccess.Read,
            FileShare.Read,
            81920,
            useAsync: true);
        return Convert.ToHexString(await SHA256.HashDataAsync(source, cancellationToken).ConfigureAwait(false));
    }

    private static string BuildPayload(
        StageAttachmentRequest stage,
        CachedEntity owner,
        string sourceId,
        string deviceId,
        string fileName,
        string mimeType,
        string sha256,
        string storageName,
        bool reused,
        long fileSize,
        DateTimeOffset now)
    {
        int totalChunks = (int)Math.Max(1, Math.Ceiling((double)fileSize / ChunkBytes));
        JsonObject payload = new()
        {
            ["attachmentUuid"] = stage.AttachmentClientUuid.ToString("N"),
            // The descriptor keeps the owner identity so the transport can replay the manifest verbatim.
            ["entityType"] = stage.EntityType,
            ["primaryKey"] = owner.CanonicalId,
            ["clientUuid"] = stage.OwnerClientUuid.ToString("N"),
            ["attachmentReferenceKind"] = stage.AttachmentReferenceKind,
            ["canonicalAttachmentId"] = null,
            ["originalFileName"] = fileName,
            ["mimeType"] = mimeType,
            ["fileSize"] = fileSize,
            ["sha256"] = sha256,
            ["chunkSize"] = ChunkBytes,
            ["totalChunks"] = totalChunks,
            ["storageName"] = storageName,
            ["reusedExistingContent"] = reused,
            ["ownerEntityType"] = stage.EntityType,
            ["ownerClientUuid"] = stage.OwnerClientUuid.ToString("N"),
            ["sourceId"] = sourceId,
            ["deviceId"] = deviceId,
            ["stagedAtUtc"] = now.ToString("O")
        };
        return payload.ToJsonString();
    }

    private static string OwnerReferenceField(string attachmentReferenceKind) =>
        attachmentReferenceKind switch
        {
            "data" => "file_id_number",
            _ => "person_identity_number"
        };

    private static Guid OwnerOf(string payloadJson)
    {
        try
        {
            JsonNode? node = JsonNode.Parse(payloadJson)?["clientUuid"];
            return node is null ? Guid.Empty : Guid.Parse(node.GetValue<string>());
        }
        catch (Exception exception) when (exception is JsonException or FormatException)
        {
            return Guid.Empty;
        }
    }

    private static JsonObject Parse(string payloadJson)
    {
        try
        {
            return JsonNode.Parse(payloadJson)?.AsObject() ?? throw new JsonException();
        }
        catch (JsonException)
        {
            throw new InvalidDataException("The stored attachment descriptor is not readable.");
        }
    }

    private static string SafeFileName(string value)
    {
        ArgumentException.ThrowIfNullOrWhiteSpace(value);
        string name = Path.GetFileName(value.Trim());
        foreach (char invalid in Path.GetInvalidFileNameChars())
        {
            name = name.Replace(invalid, '_');
        }

        name = name.Trim('.', ' ');
        if (name.Length == 0)
        {
            throw new SyncServiceException("invalid_request");
        }

        return name.Length > 120 ? name[^120..] : name;
    }

    private static long RequireLocalSourceFile(string path, long declaredSize)
    {
        ArgumentException.ThrowIfNullOrWhiteSpace(path);
        if (path.StartsWith(@"\\", StringComparison.Ordinal) || path.StartsWith("//", StringComparison.Ordinal))
        {
            throw new SyncServiceException("remote_source");
        }

        if (!Path.IsPathFullyQualified(path))
        {
            throw new SyncServiceException("invalid_request");
        }

        string full;
        try
        {
            full = LocalStorePathGuard.EnsureLocalPath(path);
        }
        catch (InvalidOperationException)
        {
            throw new SyncServiceException("remote_source");
        }

        if (!File.Exists(full))
        {
            throw new SyncServiceException("source_missing");
        }

        long actual = new FileInfo(full).Length;
        if (declaredSize > 0 && declaredSize != actual)
        {
            throw new SyncServiceException("attachment_size_mismatch");
        }

        if (actual <= 0 || actual > MaximumAttachmentBytes)
        {
            throw new SyncServiceException("attachment_size_unsupported");
        }

        return actual;
    }

    private static string EnsureSource(
        string sourceId,
        AuthenticatedSession authenticated,
        string permission)
    {
        string validated = new SyncSourceId(sourceId).Value;
        if (!authenticated.HasPermission(validated, permission))
        {
            throw new SyncServiceException("unauthorized");
        }

        return validated;
    }

    private static RepositoryEntity Map(CachedEntity entity) => new()
    {
        ClientUuid = entity.ClientUuid,
        SourceId = entity.SourceId,
        EntityType = entity.EntityType,
        CanonicalId = entity.CanonicalId,
        PayloadJson = entity.PayloadJson,
        BaseVersion = entity.BaseVersion,
        RowVersion = entity.RowVersion,
        CreatedAtUtc = entity.CreatedAtUtc,
        UpdatedAtUtc = entity.UpdatedAtUtc,
        DeletedAtUtc = entity.DeletedAtUtc,
        DeletedByDeviceId = entity.DeletedByDeviceId
    };
}
