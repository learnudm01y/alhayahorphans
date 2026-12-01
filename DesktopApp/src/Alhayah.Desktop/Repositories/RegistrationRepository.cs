using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.Repositories;

/// <summary>
/// Talks to the device truth only through the sync-service IPC contract. It never opens the device
/// database, never issues HTTP, and never decides synchronization success on its own.
/// </summary>
public sealed class RegistrationRepository
{
    private const int MaximumSearchLimit = 200;

    private readonly ISyncServiceClient _client;
    private readonly TimeProvider _timeProvider;

    public RegistrationRepository(ISyncServiceClient client, TimeProvider? timeProvider = null)
    {
        _client = client ?? throw new ArgumentNullException(nameof(client));
        _timeProvider = timeProvider ?? TimeProvider.System;
    }

    public bool HasAuthenticatedSession => _client.CurrentSession is not null;

    public Task<FamilyRecord?> ReadFamilyAsync(Guid clientUuid, CancellationToken cancellationToken = default) =>
        ReadAsync(ToFamily, EntityTypes.Family, clientUuid, cancellationToken);

    public Task<OrphanRecord?> ReadOrphanAsync(Guid clientUuid, CancellationToken cancellationToken = default) =>
        ReadAsync(ToOrphan, EntityTypes.Orphan, clientUuid, cancellationToken);

    public Task<IReadOnlyList<FamilyRecord>> SearchFamiliesAsync(
        string query,
        int limit,
        CancellationToken cancellationToken = default) =>
        SearchAsync(ToFamily, EntityTypes.Family, query, limit, cancellationToken);

    public Task<IReadOnlyList<OrphanRecord>> SearchOrphansAsync(
        string query,
        int limit,
        CancellationToken cancellationToken = default) =>
        SearchAsync(ToOrphan, EntityTypes.Orphan, query, limit, cancellationToken);

    public Task<IReadOnlyList<FamilyRecord>> QueryFamiliesAsync(
        int skip,
        int take,
        bool includeDeleted,
        CancellationToken cancellationToken = default) =>
        QueryAsync(ToFamily, EntityTypes.Family, skip, take, includeDeleted, cancellationToken);

    public Task<IReadOnlyList<OrphanRecord>> QueryOrphansAsync(
        int skip,
        int take,
        bool includeDeleted,
        CancellationToken cancellationToken = default) =>
        QueryAsync(ToOrphan, EntityTypes.Orphan, skip, take, includeDeleted, cancellationToken);

    public async Task<IReadOnlyList<OrphanRecord>> ListFamilyOrphansAsync(
        Guid familyClientUuid,
        CancellationToken cancellationToken = default)
    {
        IReadOnlyList<OrphanRecord> all = await QueryOrphansAsync(0, MaximumSearchLimit, true, cancellationToken)
            .ConfigureAwait(false);
        return [.. all.Where(orphan => orphan.FamilyClientUuid == familyClientUuid)
            .OrderBy(orphan => orphan.CreatedAtUtc)];
    }

    public async Task<FamilyRecord> SaveFamilyAsync(
        FamilyRecord desired,
        CancellationToken cancellationToken = default)
    {
        FamilyRecord? current = await ReadFamilyAsync(desired.ClientUuid, cancellationToken).ConfigureAwait(false);
        EntityDescriptor descriptor = new()
        {
            EntityType = EntityTypes.Family,
            ClientUuid = desired.ClientUuid,
            CanonicalId = current?.CanonicalId ?? desired.CanonicalId,
            References = []
        };
        if (current is null)
        {
            return ToFamily(await SendAsync(
                ToFamilyPayload(desired),
                BuildFamilySearchText(desired),
                descriptor,
                SyncOperationType.Create,
                null,
                [],
                cancellationToken).ConfigureAwait(false));
        }

        IReadOnlyList<FieldPatch> patches = BuildFamilyPatches(current, desired);
        if (patches.Count == 0)
        {
            return current;
        }

        return ToFamily(await SendAsync(
            ToFamilyPayload(desired),
            BuildFamilySearchText(desired),
            descriptor,
            SyncOperationType.Update,
            // Send the version the user edited so a newer device/server version is rejected, not overwritten.
            desired.RowVersion ?? current.RowVersion,
            patches,
            cancellationToken).ConfigureAwait(false));
    }

    public async Task<OrphanRecord> SaveOrphanAsync(
        OrphanRecord desired,
        string? familyCanonicalId,
        CancellationToken cancellationToken = default)
    {
        OrphanRecord? current = await ReadOrphanAsync(desired.ClientUuid, cancellationToken).ConfigureAwait(false);
        EntityDescriptor descriptor = new()
        {
            EntityType = EntityTypes.Orphan,
            ClientUuid = desired.ClientUuid,
            CanonicalId = current?.CanonicalId ?? desired.CanonicalId,
            References =
            [
                new EntityReference
                {
                    FieldName = "registration_id",
                    TargetEntityType = EntityTypes.Family,
                    TargetClientUuid = desired.FamilyClientUuid,
                    TargetCanonicalId = familyCanonicalId,
                    Kind = EntityReferenceKind.Field
                }
            ]
        };
        if (current is null)
        {
            return ToOrphan(await SendAsync(
                ToOrphanPayload(desired),
                BuildOrphanSearchText(desired),
                descriptor,
                SyncOperationType.Create,
                null,
                [],
                cancellationToken).ConfigureAwait(false));
        }

        IReadOnlyList<FieldPatch> patches = BuildOrphanPatches(current, desired);
        if (patches.Count == 0)
        {
            return current;
        }

        return ToOrphan(await SendAsync(
            ToOrphanPayload(desired),
            BuildOrphanSearchText(desired),
            descriptor,
            SyncOperationType.Update,
            // Same rule as families: the edited version is the expectation, never the freshly read one.
            desired.RowVersion ?? current.RowVersion,
            patches,
            cancellationToken).ConfigureAwait(false));
    }

    public Task<FamilyRecord> DeleteFamilyAsync(
        Guid clientUuid,
        string? rowVersion,
        CancellationToken cancellationToken = default) =>
        DeleteAsync(ToFamily, EntityTypes.Family, clientUuid, rowVersion, cancellationToken);

    public Task<OrphanRecord> DeleteOrphanAsync(
        Guid clientUuid,
        string? rowVersion,
        CancellationToken cancellationToken = default) =>
        DeleteAsync(ToOrphan, EntityTypes.Orphan, clientUuid, rowVersion, cancellationToken);

    public async Task<AttachmentRecord> StageAttachmentAsync(
        AttachmentRecord attachment,
        string localSourcePath,
        CancellationToken cancellationToken = default)
    {
        ArgumentException.ThrowIfNullOrWhiteSpace(localSourcePath);
        StageAttachmentResponse response = await _client.StageAttachmentAsync(
            new StageAttachmentRequest
            {
                SourceId = SourceId(),
                EntityType = attachment.OwnerEntityType,
                OwnerClientUuid = attachment.OwnerClientUuid,
                AttachmentClientUuid = attachment.ClientUuid,
                OperationId = attachment.ClientUuid,
                AttachmentReferenceKind = attachment.ReferenceKind,
                LocalSourcePath = localSourcePath,
                FileSize = attachment.FileSize,
                OriginalFileName = attachment.FileName,
                MimeType = attachment.MimeType
            },
            cancellationToken).ConfigureAwait(false);
        return ToAttachment(response.Entity) with
        {
            SyncState = response.SyncState,
            ReusedExistingContent = response.ReusedExistingContent
        };
    }

    public async Task<IReadOnlyList<AttachmentRecord>> ListAttachmentsAsync(
        string ownerEntityType,
        Guid ownerClientUuid,
        CancellationToken cancellationToken = default)
    {
        EntityListResponse response = await _client.ListAttachmentsAsync(
            new ListAttachmentsRequest
            {
                SourceId = SourceId(),
                EntityType = ownerEntityType,
                OwnerClientUuid = ownerClientUuid
            },
            cancellationToken).ConfigureAwait(false);
        return [.. response.Items.Select(ToAttachment)];
    }

    public Task<OpenAttachmentResponse> OpenAttachmentAsync(
        Guid attachmentClientUuid,
        CancellationToken cancellationToken = default) =>
        _client.OpenAttachmentAsync(
            new OpenAttachmentRequest { SourceId = SourceId(), AttachmentClientUuid = attachmentClientUuid },
            cancellationToken);

    public Task ReleaseAttachmentAsync(string stagedPath, CancellationToken cancellationToken = default) =>
        _client.ReleaseAttachmentAsync(new ReleaseAttachmentRequest { StagedPath = stagedPath }, cancellationToken);

    public async Task<RecordState> GetStateAsync(
        string entityType,
        Guid clientUuid,
        CancellationToken cancellationToken = default)
    {
        EntityStateResponse state = await _client.GetEntityStateAsync(
            new EntityStateRequest { SourceId = SourceId(), EntityType = entityType, ClientUuid = clientUuid },
            cancellationToken).ConfigureAwait(false);
        return new RecordState
        {
            ClientUuid = state.ClientUuid,
            CanonicalId = state.CanonicalId,
            IdentityState = state.IdentityState,
            SyncState = state.SyncState,
            HasConflict = state.HasConflict,
            ConflictClass = state.ConflictClass,
            References = [.. state.References.Select(reference => new RecordReferenceState
            {
                FieldName = reference.FieldName,
                TargetEntityType = reference.TargetEntityType,
                TargetCanonicalId = reference.TargetCanonicalId,
                State = reference.State
            })],
            Attachments = new AttachmentStateSummary
            {
                Total = state.Attachments.Total,
                Sent = state.Attachments.Sent,
                Queued = state.Attachments.Queued,
                Held = state.Attachments.Held,
                AwaitingOwnerCanonicalId = state.Attachments.AwaitingOwnerCanonicalId
            },
            OriginDeviceId = state.Provenance?.DeviceId ?? string.Empty,
            SourceId = state.Provenance?.SourceId ?? string.Empty,
            CreatedAtUtc = state.Provenance?.CreatedAtUtc,
            UpdatedAtUtc = state.Provenance?.UpdatedAtUtc,
            DeletedAtUtc = state.Provenance?.DeletedAtUtc
        };
    }

    private async Task<RepositoryEntity> SendAsync(
        string payloadJson,
        string searchText,
        EntityDescriptor descriptor,
        SyncOperationType operationType,
        string? rowVersion,
        IReadOnlyList<FieldPatch> patches,
        CancellationToken cancellationToken)
    {
        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(SourceId()),
            DeviceId = DeviceId(),
            Entity = descriptor,
            OperationType = operationType,
            RowVersion = rowVersion,
            OccurredAtUtc = _timeProvider.GetUtcNow(),
            Patches = patches
        };
        SaveEntityResponse response = await _client.SaveEntityAsync(
            new SaveEntityRequest
            {
                Envelope = envelope,
                PayloadJson = operationType == SyncOperationType.Create ? payloadJson : null,
                SearchText = searchText
            },
            cancellationToken).ConfigureAwait(false);
        return response.Entity;
    }

    private async Task<TRecord> DeleteAsync<TRecord>(
        Func<RepositoryEntity, TRecord> project,
        string entityType,
        Guid clientUuid,
        string? rowVersion,
        CancellationToken cancellationToken)
    {
        DateTimeOffset now = _timeProvider.GetUtcNow();
        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(SourceId()),
            DeviceId = DeviceId(),
            Entity = new EntityDescriptor
            {
                EntityType = entityType,
                ClientUuid = clientUuid,
                References = []
            },
            OperationType = SyncOperationType.Delete,
            RowVersion = rowVersion,
            OccurredAtUtc = now,
            Tombstone = new Tombstone
            {
                DeletedAtUtc = now,
                DeletedByDeviceId = DeviceId(),
                Reason = "desktop_registration"
            },
            Patches = []
        };
        SaveEntityResponse response = await _client.SaveEntityAsync(
            new SaveEntityRequest { Envelope = envelope, SearchText = clientUuid.ToString("N") },
            cancellationToken).ConfigureAwait(false);
        return project(response.Entity);
    }

    private async Task<TRecord?> ReadAsync<TRecord>(
        Func<RepositoryEntity, TRecord> project,
        string entityType,
        Guid clientUuid,
        CancellationToken cancellationToken)
    {
        if (clientUuid == Guid.Empty)
        {
            throw new ArgumentException("A client UUID is required.", nameof(clientUuid));
        }

        ReadEntityResponse response = await _client.ReadEntityAsync(
            new ReadEntityRequest { SourceId = SourceId(), EntityType = entityType, ClientUuid = clientUuid },
            cancellationToken).ConfigureAwait(false);
        return response.Entity is null ? default : project(response.Entity);
    }

    private async Task<IReadOnlyList<TRecord>> SearchAsync<TRecord>(
        Func<RepositoryEntity, TRecord> project,
        string entityType,
        string query,
        int limit,
        CancellationToken cancellationToken)
    {
        EntityListResponse response = await _client.SearchEntitiesAsync(
            new SearchEntitiesRequest
            {
                SourceId = SourceId(),
                EntityType = entityType,
                Query = query ?? string.Empty,
                Limit = Math.Clamp(limit, 1, MaximumSearchLimit)
            },
            cancellationToken).ConfigureAwait(false);
        return [.. response.Items.Select(project)];
    }

    private async Task<IReadOnlyList<TRecord>> QueryAsync<TRecord>(
        Func<RepositoryEntity, TRecord> project,
        string entityType,
        int skip,
        int take,
        bool includeDeleted,
        CancellationToken cancellationToken)
    {
        EntityListResponse response = await _client.QueryEntitiesAsync(
            new QueryEntitiesRequest
            {
                SourceId = SourceId(),
                EntityType = entityType,
                Skip = Math.Max(0, skip),
                Take = Math.Clamp(take, 1, MaximumSearchLimit),
                IncludeDeleted = includeDeleted
            },
            cancellationToken).ConfigureAwait(false);
        return [.. response.Items.Select(project)];
    }

    private string SourceId() =>
        _client.CurrentSession?.SourceId
        ?? throw new UnauthorizedAccessException("A local session is required before any registration access.");

    private string DeviceId() =>
        _client.CurrentSession?.DeviceId
        ?? throw new UnauthorizedAccessException("A local session is required before any registration access.");

    private static string Text(JsonNode? root, string column) =>
        root?[column] is JsonValue value && value.TryGetValue<string>(out string? text) ? text : string.Empty;

    private static int? Number(JsonNode? root, string column)
    {
        JsonNode? node = root?[column];
        if (node is null)
        {
            return null;
        }

        if (node is JsonValue value)
        {
            if (value.TryGetValue<int>(out int integer))
            {
                return integer;
            }

            if (value.TryGetValue<string>(out string? text) && int.TryParse(text, out int parsed))
            {
                return parsed;
            }
        }

        return null;
    }

    private static JsonObject Payload(RepositoryEntity entity)
    {
        try
        {
            return JsonNode.Parse(entity.PayloadJson)?.AsObject() ?? [];
        }
        catch (JsonException)
        {
            return [];
        }
    }

    private static FamilyRecord ToFamily(RepositoryEntity entity)
    {
        JsonObject root = Payload(entity);
        return new FamilyRecord
        {
            ClientUuid = entity.ClientUuid,
            CanonicalId = entity.CanonicalId,
            RowVersion = entity.RowVersion,
            FileIdNumber = Text(root, "file_id_number"),
            DataIdNumber = Text(root, "data_id_number"),
            FirstName = Text(root, "data_first_name"),
            FatherName = Text(root, "data_father_name"),
            GrandFatherName = Text(root, "data_grand_father_name"),
            FamilyName = Text(root, "data_family_name"),
            PhoneNumber = Text(root, "data_phone_number"),
            AltPhoneNumber = Text(root, "data_alt_phone_number"),
            CurrentAddress = Text(root, "data_current_address"),
            BirthDate = Text(root, "data_birth_date"),
            Gender = Number(root, "data_gender"),
            NumberOfIndividuals = Number(root, "data_number_of_individuals"),
            RequestStatus = Number(root, "data_request_status"),
            IsDeleted = entity.DeletedAtUtc is not null,
            CreatedAtUtc = entity.CreatedAtUtc,
            UpdatedAtUtc = entity.UpdatedAtUtc
        };
    }

    private static OrphanRecord ToOrphan(RepositoryEntity entity)
    {
        JsonObject root = Payload(entity);
        return new OrphanRecord
        {
            ClientUuid = entity.ClientUuid,
            CanonicalId = entity.CanonicalId,
            RowVersion = entity.RowVersion,
            FamilyClientUuid = FamilyLinkOf(root),
            FamilyFileNumber = Text(root, "family_file_number"),
            FirstName = Text(root, "first_name"),
            SecondName = Text(root, "second_name"),
            ThirdName = Text(root, "third_name"),
            LastName = Text(root, "last_name"),
            BirthDate = Text(root, "person_birth_date"),
            Age = Number(root, "person_age"),
            Gender = Number(root, "person_gender"),
            BirthCertificateNumber = Text(root, "person_birth_certificate"),
            SponsorshipStatus = Number(root, "sponsorship_status"),
            HealthStatusId = Number(root, "person_health_status"),
            GuaranteeTypeId = Number(root, "person_type_of_guarantee"),
            IsDeleted = entity.DeletedAtUtc is not null,
            CreatedAtUtc = entity.CreatedAtUtc,
            UpdatedAtUtc = entity.UpdatedAtUtc
        };
    }

    /// <summary>
    /// The family link is read from the recorded envelope reference first so the value survives a server
    /// payload that only knows the canonical registration identifier.
    /// </summary>
    private static Guid FamilyLinkOf(JsonObject root)
    {
        if (root["family_client_uuid"] is JsonValue value &&
            value.TryGetValue<string>(out string? text) &&
            Guid.TryParse(text, out Guid parsed))
        {
            return parsed;
        }

        return Guid.Empty;
    }

    private static AttachmentRecord ToAttachment(RepositoryEntity entity)
    {
        JsonObject root = Payload(entity);
        Guid owner = Guid.TryParse(Text(root, "clientUuid"), out Guid parsed) ? parsed : Guid.Empty;
        return new AttachmentRecord
        {
            ClientUuid = entity.ClientUuid,
            OwnerClientUuid = owner,
            OwnerEntityType = Text(root, "entityType"),
            ReferenceKind = Text(root, "attachmentReferenceKind"),
            CanonicalAttachmentId = entity.CanonicalId ?? Text(root, "canonicalAttachmentId"),
            FileName = Text(root, "originalFileName"),
            MimeType = Text(root, "mimeType"),
            FileSize = root["fileSize"] is JsonValue size && size.TryGetValue<long>(out long length) ? length : 0,
            Sha256 = Text(root, "sha256"),
            StorageName = Text(root, "storageName"),
            ReusedExistingContent = root["reusedExistingContent"] is JsonValue reused &&
                reused.TryGetValue<bool>(out bool flag) && flag,
            StagedAtUtc = Text(root, "stagedAtUtc"),
            OriginDeviceId = Text(root, "deviceId"),
            SyncState = entity.CanonicalId is null ? SyncStateCodes.Queued : SyncStateCodes.Sent
        };
    }

    private static string ToFamilyPayload(FamilyRecord record)
    {
        JsonObject payload = new()
        {
            ["file_id_number"] = record.FileIdNumber,
            ["data_id_number"] = record.DataIdNumber,
            ["data_first_name"] = record.FirstName,
            ["data_father_name"] = record.FatherName,
            ["data_grand_father_name"] = record.GrandFatherName,
            ["data_family_name"] = record.FamilyName,
            ["data_phone_number"] = record.PhoneNumber,
            ["data_alt_phone_number"] = record.AltPhoneNumber,
            ["data_current_address"] = record.CurrentAddress,
            ["data_birth_date"] = record.BirthDate,
            ["data_number_of_individuals"] = record.NumberOfIndividuals,
            ["data_request_status"] = record.RequestStatus ?? 1,
            ["sync_origin_device_id"] = null
        };
        if (record.Gender is int gender)
        {
            payload["data_gender"] = gender;
        }

        return payload.ToJsonString();
    }

    private static string ToOrphanPayload(OrphanRecord record)
    {
        JsonObject payload = new()
        {
            ["first_name"] = record.FirstName,
            ["second_name"] = record.SecondName,
            ["third_name"] = record.ThirdName,
            ["last_name"] = record.LastName,
            ["person_birth_date"] = record.BirthDate,
            ["person_age"] = record.Age,
            ["person_birth_certificate"] = record.BirthCertificateNumber,
            ["sponsorship_status"] = record.SponsorshipStatus ?? 1,
            ["person_health_status"] = record.HealthStatusId,
            ["person_type_of_guarantee"] = record.GuaranteeTypeId,
            ["family_client_uuid"] = record.FamilyClientUuid.ToString("N"),
            ["family_file_number"] = record.FamilyFileNumber
        };
        if (record.Gender is int gender)
        {
            payload["person_gender"] = gender;
        }

        return payload.ToJsonString();
    }

    private static string BuildFamilySearchText(FamilyRecord record) =>
        string.Join(
            ' ',
            [record.FileIdNumber, record.DataIdNumber, record.DisplayName, record.PhoneNumber, record.CurrentAddress]);

    private static string BuildOrphanSearchText(OrphanRecord record) =>
        string.Join(
            ' ',
            [record.DisplayName, record.BirthCertificateNumber, record.FamilyFileNumber ?? string.Empty]);

    private static IReadOnlyList<FieldPatch> BuildFamilyPatches(FamilyRecord current, FamilyRecord desired)
    {
        List<FieldPatch> patches = [];
        AddText(patches, "file_id_number", FieldCriticality.Critical, current.FileIdNumber, desired.FileIdNumber);
        AddText(patches, "data_id_number", FieldCriticality.Critical, current.DataIdNumber, desired.DataIdNumber);
        AddText(patches, "data_first_name", FieldCriticality.Critical, current.FirstName, desired.FirstName);
        AddText(patches, "data_father_name", FieldCriticality.Mergeable, current.FatherName, desired.FatherName);
        AddText(patches, "data_grand_father_name", FieldCriticality.Mergeable, current.GrandFatherName, desired.GrandFatherName);
        AddText(patches, "data_family_name", FieldCriticality.Critical, current.FamilyName, desired.FamilyName);
        AddText(patches, "data_phone_number", FieldCriticality.Mergeable, current.PhoneNumber, desired.PhoneNumber);
        AddText(patches, "data_alt_phone_number", FieldCriticality.Mergeable, current.AltPhoneNumber, desired.AltPhoneNumber);
        AddText(patches, "data_current_address", FieldCriticality.Mergeable, current.CurrentAddress, desired.CurrentAddress);
        AddText(patches, "data_birth_date", FieldCriticality.Mergeable, current.BirthDate, desired.BirthDate);
        AddNumber(patches, "data_gender", current.Gender, desired.Gender);
        AddNumber(patches, "data_number_of_individuals", current.NumberOfIndividuals, desired.NumberOfIndividuals);
        AddNumber(patches, "data_request_status", current.RequestStatus, desired.RequestStatus);
        return patches;
    }

    private static IReadOnlyList<FieldPatch> BuildOrphanPatches(OrphanRecord current, OrphanRecord desired)
    {
        List<FieldPatch> patches = [];
        AddText(patches, "first_name", FieldCriticality.Critical, current.FirstName, desired.FirstName);
        AddText(patches, "second_name", FieldCriticality.Mergeable, current.SecondName, desired.SecondName);
        AddText(patches, "third_name", FieldCriticality.Mergeable, current.ThirdName, desired.ThirdName);
        AddText(patches, "last_name", FieldCriticality.Critical, current.LastName, desired.LastName);
        AddText(patches, "person_birth_date", FieldCriticality.Critical, current.BirthDate, desired.BirthDate);
        AddText(patches, "person_birth_certificate", FieldCriticality.Mergeable, current.BirthCertificateNumber, desired.BirthCertificateNumber);
        AddNumber(patches, "person_age", current.Age, desired.Age);
        AddNumber(patches, "person_gender", current.Gender, desired.Gender);
        AddNumber(patches, "sponsorship_status", current.SponsorshipStatus, desired.SponsorshipStatus);
        AddNumber(patches, "person_health_status", current.HealthStatusId, desired.HealthStatusId);
        AddNumber(patches, "person_type_of_guarantee", current.GuaranteeTypeId, desired.GuaranteeTypeId);
        return patches;
    }

    private static void AddText(
        List<FieldPatch> patches,
        string field,
        FieldCriticality criticality,
        string current,
        string desired)
    {
        if (string.Equals(current, desired, StringComparison.Ordinal))
        {
            return;
        }

        patches.Add(new FieldPatch
        {
            FieldName = field,
            BaseValue = JsonSerializer.SerializeToElement(current),
            LocalValue = JsonSerializer.SerializeToElement(desired),
            Criticality = criticality
        });
    }

    private static void AddNumber(List<FieldPatch> patches, string field, int? current, int? desired)
    {
        if (current == desired)
        {
            return;
        }

        patches.Add(new FieldPatch
        {
            FieldName = field,
            BaseValue = current is null ? null : JsonSerializer.SerializeToElement(current.Value),
            LocalValue = desired is null ? null : JsonSerializer.SerializeToElement(desired.Value),
            Criticality = FieldCriticality.Mergeable
        });
    }
}
