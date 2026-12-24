using System.IO;
using System.Globalization;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.Repositories;

public sealed class SponsorshipRepository(ISyncServiceClient client, TimeProvider? timeProvider = null)
{
    private readonly ISyncServiceClient _client = client ?? throw new ArgumentNullException(nameof(client));
    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public SponsorshipEdit NewEdit() => new(Session(), null);

    public async Task<SponsorshipEdit> OpenAsync(Guid clientUuid, CancellationToken token = default)
    {
        LocalSession session = Session();
        ReadEntityResponse response = await _client.ReadEntityAsync(new ReadEntityRequest
        {
            SourceId = session.SourceId, EntityType = EntityTypes.Sponsorship, ClientUuid = clientUuid
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        RepositoryEntity entity = response.Entity ?? throw new KeyNotFoundException();
        EnsureEntity(entity, session.SourceId, EntityTypes.Sponsorship);
        if (entity.ClientUuid != clientUuid) throw new InvalidDataException("لم يتطابق معرّف الاستجابة.");
        EntityStateResponse state = await ReadStateAsync(clientUuid, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        if (string.IsNullOrWhiteSpace(entity.RowVersion) || state.RowVersion != entity.RowVersion)
            throw new SyncServiceException(RepositoryCommands.Read, "version_mismatch");
        return new SponsorshipEdit(session, new SponsorshipRecord(entity, state));
    }

    public async Task<IReadOnlyList<SponsorshipRecord>> SearchAsync(string query, CancellationToken token = default)
    {
        IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(EntityTypes.Sponsorship, token).ConfigureAwait(false);
        string term = query.Trim();
        return rows.Select(row => new SponsorshipRecord(row)).Where(record => term.Length == 0 ||
            SponsorshipField.All.Where(f => f.Kind != SponsorshipFieldKind.Lookup)
                .Any(f => record.Text(f.Name).Contains(term, StringComparison.OrdinalIgnoreCase))).ToArray();
    }

    public async Task<IReadOnlyList<RepositoryEntity>?> ReadEntitlementsAsync(
        Guid sponsorshipClientUuid,
        CancellationToken token = default)
    {
        LocalSession session = Session();
        string[] sourceIds = session.SourceGrants
            .Where(grant => grant.SourceId.StartsWith("local:", StringComparison.Ordinal) &&
                grant.Permissions.Contains(LocalPermissions.Query, StringComparer.Ordinal))
            .Select(grant => grant.SourceId)
            .Distinct(StringComparer.Ordinal)
            .ToArray();
        if (sourceIds.Length == 0)
        {
            return null;
        }

        List<RepositoryEntity> matches = [];
        foreach (string sourceId in sourceIds)
        {
            IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(EntityTypes.AidEntitlement, token, sourceId)
                .ConfigureAwait(false);
            foreach (RepositoryEntity row in rows)
            {
                JsonObject payload = JsonNode.Parse(row.PayloadJson)!.AsObject();
                if (payload[EntitlementPayload.SponsorshipClientUuid]?.GetValue<Guid>() == sponsorshipClientUuid)
                {
                    matches.Add(row);
                }
            }
        }

        return matches;
    }

    public async Task<IReadOnlyList<SponsorshipLookup>> LookupsAsync(string field, CancellationToken token = default)
    {
        SponsorshipField definition = SponsorshipField.All.Single(f => f.Name == field && f.Kind == SponsorshipFieldKind.Lookup);
        IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(definition.TargetEntityType!, token).ConfigureAwait(false);
        return rows.Select(row =>
        {
            JsonObject payload = JsonNode.Parse(row.PayloadJson)!.AsObject();
            string label = SponsorshipRecord.Display(payload["name"]);
            if (string.IsNullOrWhiteSpace(label)) label = row.CanonicalId ?? row.ClientUuid.ToString("D");
            return new SponsorshipLookup(row.ClientUuid, row.CanonicalId, label, row.EntityType, row.SourceId);
        }).ToArray();
    }

    public SponsorshipSubmission? Prepare(SponsorshipEdit edit)
    {
        EnsureSession(edit.SessionId, edit.SourceId);
        (JsonObject payload, List<FieldPatch> patches, List<EntityReference> references) = edit.Build();
        if (edit.IsExisting && patches.Count == 0) return null;
        RepositoryEntity? original = edit.Original?.Entity;
        if (original is not null && string.IsNullOrWhiteSpace(original.RowVersion))
            throw new InvalidDataException("نسخة التحرير غير متاحة.");
        ulong? baseVersion = null;
        if (original?.BaseVersion is string version)
        {
            if (!ulong.TryParse(version, NumberStyles.None, CultureInfo.InvariantCulture, out ulong parsed))
                throw new InvalidDataException("نسخة المصدر غير صالحة.");
            baseVersion = parsed;
        }
        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(), SourceId = new SyncSourceId(edit.SourceId), DeviceId = edit.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = EntityTypes.Sponsorship, ClientUuid = edit.ClientUuid,
                CanonicalId = original?.CanonicalId, References = references
            },
            OperationType = edit.IsExisting ? SyncOperationType.Update : SyncOperationType.Create,
            RowVersion = original?.RowVersion, BaseVersion = baseVersion,
            OccurredAtUtc = _clock.GetUtcNow(), Patches = edit.IsExisting ? patches : []
        };
        string search = string.Join(' ', SponsorshipField.All.Where(f => f.Kind != SponsorshipFieldKind.Lookup)
            .Select(f => SponsorshipRecord.Display(payload[f.Name])).Append(edit.ClientUuid.ToString("N")));
        return new SponsorshipSubmission(edit.SessionId, new SaveEntityRequest
        {
            Envelope = envelope, PayloadJson = edit.IsExisting ? null : payload.ToJsonString(), SearchText = search
        });
    }

    public async Task<RepositoryEntity> SaveAsync(SponsorshipSubmission submission, CancellationToken token = default)
    {
        string sourceId = submission.Request.Envelope.SourceId.Value;
        EnsureSession(submission.SessionId, sourceId);
        SaveEntityResponse response = await _client.SaveEntityAsync(submission.Request, token).ConfigureAwait(false);
        EnsureSession(submission.SessionId, sourceId);
        EnsureEntity(response.Entity, sourceId, EntityTypes.Sponsorship);
        if (response.Entity.ClientUuid != submission.Request.Envelope.Entity.ClientUuid)
            throw new InvalidDataException("لم يتطابق معرّف الاستجابة.");
        return response.Entity;
    }

    public async Task<EntityStateResponse> ReadStateAsync(Guid clientUuid, CancellationToken token = default)
    {
        LocalSession session = Session();
        EntityStateResponse state = await _client.GetEntityStateAsync(new EntityStateRequest
        {
            SourceId = session.SourceId, EntityType = EntityTypes.Sponsorship, ClientUuid = clientUuid
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        if (state.ClientUuid != clientUuid || (state.Provenance is not null && state.Provenance.SourceId != session.SourceId))
            throw new InvalidDataException("حالة السجل لا تطابق المصدر.");
        return state;
    }

    private async Task<IReadOnlyList<RepositoryEntity>> QueryAllAsync(
        string entityType,
        CancellationToken token,
        string? sourceId = null)
    {
        LocalSession session = Session();
        string querySourceId = sourceId ?? session.SourceId;
        List<RepositoryEntity> all = [];
        HashSet<Guid> seen = [];
        int? expectedTotal = null;
        do
        {
            EntityListResponse page = await _client.QueryEntitiesAsync(new QueryEntitiesRequest
            {
                SourceId = querySourceId, EntityType = entityType, Skip = all.Count, Take = 200
            }, token).ConfigureAwait(false);
            EnsureSession(session.SessionId, session.SourceId);
            if (page.TotalCount < 0 || (expectedTotal is int expected && expected != page.TotalCount) ||
                (page.Items.Count == 0 && all.Count < page.TotalCount))
                throw new InvalidDataException("تغيرت القائمة أثناء القراءة؛ أعد تحميلها.");
            expectedTotal = page.TotalCount;
            foreach (RepositoryEntity entity in page.Items)
            {
                EnsureEntity(entity, querySourceId, entityType);
                if (!seen.Add(entity.ClientUuid)) throw new InvalidDataException("تغير ترتيب القائمة أثناء القراءة.");
                all.Add(entity);
            }
            if (all.Count > page.TotalCount) throw new InvalidDataException("عدد السجلات غير متسق.");
        } while (all.Count < expectedTotal.GetValueOrDefault());
        return all;
    }

    private LocalSession Session()
    {
        LocalSession? session = _client.CurrentSession;
        if (session is null || session.ExpiresAtUtc <= _clock.GetUtcNow() || !session.SourceId.StartsWith("laravel:", StringComparison.Ordinal))
            throw new UnauthorizedAccessException("تحتاج الكفالات جلسة محلية لمصدر Laravel.");
        return session;
    }

    private void EnsureSession(Guid sessionId, string sourceId)
    {
        LocalSession session = Session();
        if (session.SessionId != sessionId || session.SourceId != sourceId) throw new UnauthorizedAccessException("تغيرت جلسة التحرير.");
    }

    private static void EnsureEntity(RepositoryEntity entity, string sourceId, string entityType)
    {
        if (entity.SourceId != sourceId || entity.EntityType != entityType || entity.DeletedAtUtc is not null ||
            JsonNode.Parse(entity.PayloadJson) is not JsonObject)
            throw new InvalidDataException("استجابة السجل المحلي غير صالحة.");
    }
}
