using System.IO;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.Repositories;

/// <summary>
/// Reads and writes aid operations and expenses through the device service only. It never opens the local
/// database and never reaches the network: the service commits the row and queues it, and the background
/// synchronizer is what talks to the Local Server when a connection exists.
/// </summary>
public sealed class AidExpenseRepository(ISyncServiceClient client, TimeProvider? timeProvider = null)
{
    private readonly ISyncServiceClient _client = client ?? throw new ArgumentNullException(nameof(client));
    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public AidExpenseEdit NewEdit(AidExpenseKind kind) => new(Session(), kind, null);

    public async Task<AidExpenseEdit> OpenAsync(AidExpenseKind kind, Guid clientUuid, CancellationToken token = default)
    {
        LocalSession session = Session();
        string entityType = EntityTypeOf(kind);
        ReadEntityResponse response = await _client.ReadEntityAsync(new ReadEntityRequest
        {
            SourceId = session.SourceId, EntityType = entityType, ClientUuid = clientUuid
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        RepositoryEntity entity = response.Entity ?? throw new KeyNotFoundException();
        EnsureEntity(entity, session.SourceId, entityType);
        if (entity.ClientUuid != clientUuid)
        {
            throw new InvalidDataException("لم يتطابق معرّف الاستجابة.");
        }

        EntityStateResponse state = await ReadStateAsync(kind, clientUuid, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        if (string.IsNullOrWhiteSpace(entity.RowVersion) || state.RowVersion != entity.RowVersion)
        {
            throw new SyncServiceException(RepositoryCommands.Read, "version_mismatch");
        }

        return new AidExpenseEdit(session, kind, new AidExpenseRecord(entity, state));
    }

    public async Task<IReadOnlyList<AidExpenseRecord>> SearchAsync(
        AidExpenseKind kind,
        string query,
        CancellationToken token = default)
    {
        IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(EntityTypeOf(kind), token).ConfigureAwait(false);
        string term = query.Trim();
        return rows.Select(row => new AidExpenseRecord(row)).Where(record => term.Length == 0 ||
            AidExpenseField.For(kind).Where(field => field.Kind != AidExpenseFieldKind.Lookup)
                .Any(field => record.Text(field.Name).Contains(term, StringComparison.OrdinalIgnoreCase))).ToArray();
    }

    public async Task<IReadOnlyList<AidExpenseLookup>> LookupsAsync(string field, CancellationToken token = default)
    {
        AidExpenseField definition = AidExpenseField.Aid.Single(item => item.Name == field);
        IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(definition.TargetEntityType!, token).ConfigureAwait(false);
        return rows.Select(row =>
        {
            JsonObject payload = JsonNode.Parse(row.PayloadJson)!.AsObject();
            string label = AidExpenseRecord.Display(payload["beneficiaryFullNameSnapshot"]);
            if (string.IsNullOrWhiteSpace(label))
            {
                label = row.CanonicalId ?? row.ClientUuid.ToString("D");
            }

            return new AidExpenseLookup(row.ClientUuid, row.CanonicalId, label, row.EntityType, row.SourceId);
        }).ToArray();
    }

    /// <summary>
    /// Freezes one create request for the editor. An existing record returns null because the Local Server
    /// contract for these two entity types is create-only; inventing an update envelope would be rejected there.
    /// </summary>
    public AidExpenseSubmission? Prepare(AidExpenseEdit edit)
    {
        EnsureSession(edit.SessionId, edit.SourceId);
        if (edit.IsExisting)
        {
            return null;
        }

        (JsonObject payload, List<EntityReference> references) = edit.Build();
        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(edit.SourceId),
            DeviceId = edit.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = edit.EntityType,
                ClientUuid = edit.ClientUuid,
                CanonicalId = null,
                References = references
            },
            OperationType = SyncOperationType.Create,
            RowVersion = null,
            BaseVersion = null,
            OccurredAtUtc = _clock.GetUtcNow(),
            Patches = []
        };
        string search = string.Join(' ', edit.Fields.Where(field => field.Kind != AidExpenseFieldKind.Lookup)
            .Select(field => AidExpenseRecord.Display(payload[field.Name])).Append(edit.ClientUuid.ToString("N")));
        return new AidExpenseSubmission(edit.SessionId, new SaveEntityRequest
        {
            Envelope = envelope, PayloadJson = payload.ToJsonString(), SearchText = search
        });
    }

    public async Task<RepositoryEntity> SaveAsync(AidExpenseSubmission submission, CancellationToken token = default)
    {
        string sourceId = submission.Request.Envelope.SourceId.Value;
        EnsureSession(submission.SessionId, sourceId);
        SaveEntityResponse response = await _client.SaveEntityAsync(submission.Request, token).ConfigureAwait(false);
        EnsureSession(submission.SessionId, sourceId);
        EnsureEntity(response.Entity, sourceId, submission.Request.Envelope.Entity.EntityType);
        if (response.Entity.ClientUuid != submission.Request.Envelope.Entity.ClientUuid)
        {
            throw new InvalidDataException("لم يتطابق معرّف الاستجابة.");
        }

        return response.Entity;
    }

    public async Task<EntityStateResponse> ReadStateAsync(
        AidExpenseKind kind,
        Guid clientUuid,
        CancellationToken token = default)
    {
        LocalSession session = Session();
        EntityStateResponse state = await _client.GetEntityStateAsync(new EntityStateRequest
        {
            SourceId = session.SourceId, EntityType = EntityTypeOf(kind), ClientUuid = clientUuid
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        if (state.ClientUuid != clientUuid || (state.Provenance is not null && state.Provenance.SourceId != session.SourceId))
        {
            throw new InvalidDataException("حالة السجل لا تطابق المصدر.");
        }

        return state;
    }

    private static string EntityTypeOf(AidExpenseKind kind) =>
        kind == AidExpenseKind.Aid ? AidExpenseEntityTypes.AidOperation : AidExpenseEntityTypes.Expense;

    private async Task<IReadOnlyList<RepositoryEntity>> QueryAllAsync(string entityType, CancellationToken token)
    {
        LocalSession session = Session();
        List<RepositoryEntity> all = [];
        HashSet<Guid> seen = [];
        int? expectedTotal = null;
        do
        {
            EntityListResponse page = await _client.QueryEntitiesAsync(new QueryEntitiesRequest
            {
                SourceId = session.SourceId, EntityType = entityType, Skip = all.Count, Take = 200
            }, token).ConfigureAwait(false);
            EnsureSession(session.SessionId, session.SourceId);
            if (page.TotalCount < 0 || (expectedTotal is int expected && expected != page.TotalCount) ||
                (page.Items.Count == 0 && all.Count < page.TotalCount))
            {
                throw new InvalidDataException("تغيرت القائمة أثناء القراءة؛ أعد تحميلها.");
            }

            expectedTotal = page.TotalCount;
            foreach (RepositoryEntity entity in page.Items)
            {
                EnsureEntity(entity, session.SourceId, entityType);
                if (!seen.Add(entity.ClientUuid))
                {
                    throw new InvalidDataException("تغير ترتيب القائمة أثناء القراءة.");
                }

                all.Add(entity);
            }

            if (all.Count > page.TotalCount)
            {
                throw new InvalidDataException("عدد السجلات غير متسق.");
            }
        }
        while (all.Count < expectedTotal.GetValueOrDefault());
        return all;
    }

    private LocalSession Session()
    {
        LocalSession? session = _client.CurrentSession;
        if (session is null || session.ExpiresAtUtc <= _clock.GetUtcNow() ||
            !session.SourceId.StartsWith("local:", StringComparison.Ordinal))
        {
            throw new UnauthorizedAccessException("تحتاج المساعدات والمصروفات جلسة محلية لمصدر الخادم المحلي.");
        }

        return session;
    }

    private void EnsureSession(Guid sessionId, string sourceId)
    {
        LocalSession session = Session();
        if (session.SessionId != sessionId || session.SourceId != sourceId)
        {
            throw new UnauthorizedAccessException("تغيرت جلسة التحرير.");
        }
    }

    private static void EnsureEntity(RepositoryEntity entity, string sourceId, string entityType)
    {
        if (entity.SourceId != sourceId || entity.EntityType != entityType || entity.DeletedAtUtc is not null ||
            JsonNode.Parse(entity.PayloadJson) is not JsonObject)
        {
            throw new InvalidDataException("استجابة السجل المحلي غير صالحة.");
        }
    }
}
