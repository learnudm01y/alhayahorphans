using System.IO;
using System.Globalization;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.Repositories;

public sealed class VoucherRepository(
    ISyncServiceClient client,
    IQrCodeService qrCodeService,
    TimeProvider? timeProvider = null)
{
    private readonly ISyncServiceClient _client = client ?? throw new ArgumentNullException(nameof(client));
    private readonly IQrCodeService _qrCodeService = qrCodeService ?? throw new ArgumentNullException(nameof(qrCodeService));
    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public VoucherIssueDraft NewDraft(VoucherSequenceBlock? optionalBlock = null)
    {
        VoucherIssueDraft draft = new(Session());
        if (optionalBlock is not null)
        {
            draft.SequenceId = optionalBlock.SequenceId == Guid.Empty ? Guid.NewGuid() : optionalBlock.SequenceId;
            (string? serial, _) = optionalBlock.TryAllocate();
            draft.OptionalDisplaySerial = serial;
        }

        draft.IssuedAtUtcText = _clock.GetUtcNow().ToString("O", CultureInfo.InvariantCulture);
        return draft;
    }

    public async Task<VoucherRecord> OpenAsync(Guid voucherId, CancellationToken token = default)
    {
        LocalSession session = Session();
        ReadEntityResponse response = await _client.ReadEntityAsync(new ReadEntityRequest
        {
            SourceId = session.SourceId,
            EntityType = VoucherEntityTypes.Voucher,
            ClientUuid = voucherId
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        RepositoryEntity entity = response.Entity ?? throw new KeyNotFoundException();
        EnsureEntity(entity, session.SourceId, VoucherEntityTypes.Voucher);
        if (entity.ClientUuid != voucherId)
        {
            throw new InvalidDataException("لم يتطابق معرّف القسيمة.");
        }

        EntityStateResponse state = await ReadStateAsync(VoucherEntityTypes.Voucher, voucherId, token).ConfigureAwait(false);
        IReadOnlyList<RepositoryEntity> deliveries = await QueryAllAsync(VoucherEntityTypes.VoucherDelivery, token).ConfigureAwait(false);
        IReadOnlyList<RepositoryEntity> redemptions = await QueryAllAsync(VoucherEntityTypes.VoucherRedemption, token).ConfigureAwait(false);

        RepositoryEntity? delivery = deliveries.FirstOrDefault(item => MatchesVoucher(item, voucherId));
        RepositoryEntity? redemption = redemptions.FirstOrDefault(item => MatchesVoucher(item, voucherId));
        EntityStateResponse? redemptionState = redemption is null
            ? null
            : await ReadStateAsync(VoucherEntityTypes.VoucherRedemption, redemption.ClientUuid, token).ConfigureAwait(false);

        return new VoucherRecord(entity, state, delivery, redemption, redemptionState);
    }

    public async Task<IReadOnlyList<VoucherRecord>> SearchAsync(string query, CancellationToken token = default)
    {
        IReadOnlyList<RepositoryEntity> vouchers = await QueryAllAsync(VoucherEntityTypes.Voucher, token).ConfigureAwait(false);
        IReadOnlyList<RepositoryEntity> deliveries = await QueryAllAsync(VoucherEntityTypes.VoucherDelivery, token).ConfigureAwait(false);
        IReadOnlyList<RepositoryEntity> redemptions = await QueryAllAsync(VoucherEntityTypes.VoucherRedemption, token).ConfigureAwait(false);

        Dictionary<Guid, RepositoryEntity> deliveryByVoucher = [];
        foreach (RepositoryEntity d in deliveries)
        {
            if (TryGetVoucherId(d, out Guid vid) && !deliveryByVoucher.ContainsKey(vid))
            {
                deliveryByVoucher[vid] = d;
            }
        }

        Dictionary<Guid, RepositoryEntity> redemptionByVoucher = [];
        foreach (RepositoryEntity r in redemptions)
        {
            if (TryGetVoucherId(r, out Guid vid) && !redemptionByVoucher.ContainsKey(vid))
            {
                redemptionByVoucher[vid] = r;
            }
        }

        string term = query.Trim();
        List<VoucherRecord> results = [];
        foreach (RepositoryEntity row in vouchers)
        {
            deliveryByVoucher.TryGetValue(row.ClientUuid, out RepositoryEntity? delivery);
            redemptionByVoucher.TryGetValue(row.ClientUuid, out RepositoryEntity? redemption);
            VoucherRecord record = new(row, null, delivery, redemption, null);
            if (term.Length == 0 ||
                record.BeneficiaryName.Contains(term, StringComparison.OrdinalIgnoreCase) ||
                record.BeneficiaryIdentityNumber.Contains(term, StringComparison.OrdinalIgnoreCase) ||
                (record.DisplaySerial?.Contains(term, StringComparison.OrdinalIgnoreCase) ?? false) ||
                record.VoucherId.ToString("D").Contains(term, StringComparison.OrdinalIgnoreCase) ||
                record.QrPayload.Contains(term, StringComparison.OrdinalIgnoreCase))
            {
                results.Add(record);
            }
        }

        return results;
    }

    public async Task<IReadOnlyList<VoucherBeneficiaryLookup>> BeneficiaryLookupsAsync(CancellationToken token = default)
    {
        IReadOnlyList<RepositoryEntity> rows = await QueryAllAsync(EntityTypes.AidEntitlement, token).ConfigureAwait(false);
        return rows.Select(row =>
        {
            JsonObject payload = JsonNode.Parse(row.PayloadJson)!.AsObject();
            string name = AidExpenseRecord.Display(payload["beneficiaryFullNameSnapshot"]);
            if (string.IsNullOrWhiteSpace(name))
            {
                name = row.CanonicalId ?? row.ClientUuid.ToString("D");
            }

            string identity = AidExpenseRecord.Display(payload["beneficiaryIdentityNumberSnapshot"]);
            string phone = AidExpenseRecord.Display(payload["beneficiaryPhoneSnapshot"]);
            return new VoucherBeneficiaryLookup(
                row.ClientUuid,
                row.CanonicalId,
                name,
                identity,
                string.IsNullOrWhiteSpace(phone) ? null : phone,
                row.EntityType,
                row.SourceId);
        }).ToArray();
    }

    public VoucherSubmission PrepareIssue(VoucherIssueDraft draft)
    {
        ArgumentNullException.ThrowIfNull(draft);
        EnsureSession(draft.SessionId, draft.SourceId);
        DateTimeOffset now = _clock.GetUtcNow();
        (JsonObject payload, List<EntityReference> references) = draft.Build(_qrCodeService, now);

        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(draft.SourceId),
            DeviceId = draft.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = VoucherEntityTypes.Voucher,
                ClientUuid = draft.VoucherId,
                CanonicalId = null,
                References = references
            },
            OperationType = SyncOperationType.Create,
            RowVersion = null,
            BaseVersion = null,
            OccurredAtUtc = now,
            Patches = []
        };

        string search = string.Join(' ',
            draft.BeneficiaryName.Trim(),
            draft.BeneficiaryIdentityNumber.Trim(),
            draft.OptionalDisplaySerial ?? string.Empty,
            draft.VoucherId.ToString("D"));

        return new VoucherSubmission(draft.SessionId, new SaveEntityRequest
        {
            Envelope = envelope,
            PayloadJson = payload.ToJsonString(),
            SearchText = search.Trim()
        });
    }

    public VoucherSubmission PrepareDelivery(VoucherRecord voucher, string recipientName, string? notes = null)
    {
        ArgumentNullException.ThrowIfNull(voucher);
        LocalSession session = Session();
        string recipient = recipientName.Trim();
        if (recipient.Length == 0)
        {
            throw new ArgumentException("اسم المستلم مطلوب لتسجيل التسليم.");
        }

        Guid deliveryId = Guid.NewGuid();
        DateTimeOffset now = _clock.GetUtcNow();
        JsonObject payload = new()
        {
            ["deliveryId"] = deliveryId.ToString("D"),
            ["voucherId"] = voucher.VoucherId.ToString("D"),
            ["qrPayload"] = voucher.QrPayload,
            ["recipientName"] = recipient,
            ["notes"] = string.IsNullOrWhiteSpace(notes) ? null : notes.Trim(),
            ["deliveredAtUtc"] = now.ToString("O", CultureInfo.InvariantCulture),
            ["deviceId"] = session.DeviceId
        };

        List<EntityReference> references =
        [
            new EntityReference
            {
                FieldName = "voucherId",
                TargetEntityType = VoucherEntityTypes.Voucher,
                TargetClientUuid = voucher.VoucherId,
                TargetCanonicalId = voucher.CanonicalId,
                Kind = EntityReferenceKind.Field
            }
        ];

        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(session.SourceId),
            DeviceId = session.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = VoucherEntityTypes.VoucherDelivery,
                ClientUuid = deliveryId,
                CanonicalId = null,
                References = references
            },
            OperationType = SyncOperationType.Create,
            RowVersion = null,
            BaseVersion = null,
            OccurredAtUtc = now,
            Patches = []
        };

        return new VoucherSubmission(session.SessionId, new SaveEntityRequest
        {
            Envelope = envelope,
            PayloadJson = payload.ToJsonString(),
            SearchText = $"{recipient} {voucher.VoucherId:D}"
        });
    }

    public VoucherSubmission PrepareRedemption(VoucherRecord voucher, string? redemptionReference = null)
    {
        ArgumentNullException.ThrowIfNull(voucher);
        LocalSession session = Session();
        if (voucher.Amount <= 0m || string.IsNullOrWhiteSpace(voucher.CurrencyCode))
        {
            throw new InvalidDataException("بيانات مبلغ القسيمة غير صالحة للاسترداد.");
        }

        Guid redemptionId = Guid.NewGuid();
        DateTimeOffset now = _clock.GetUtcNow();
        ulong expectedRowVersion = ulong.TryParse(voucher.Entity.RowVersion, NumberStyles.None, CultureInfo.InvariantCulture, out ulong parsedVersion)
            ? parsedVersion
            : 1UL;
        string expectedConcurrencyToken = Guid.TryParse(voucher.Entity.BaseVersion, out Guid token) && token != Guid.Empty
            ? token.ToString("D")
            : voucher.VoucherId.ToString("D");

        JsonObject payload = new()
        {
            ["redemptionId"] = redemptionId.ToString("D"),
            ["voucherId"] = voucher.VoucherId.ToString("D"),
            ["qrPayload"] = voucher.QrPayload,
            ["amount"] = voucher.Amount,
            ["currencyCode"] = voucher.CurrencyCode,
            ["redeemedAtUtc"] = now.ToString("O", CultureInfo.InvariantCulture),
            ["redemptionReference"] = string.IsNullOrWhiteSpace(redemptionReference) ? null : redemptionReference.Trim(),
            ["provisional"] = true,
            ["deviceId"] = session.DeviceId
        };

        List<EntityReference> references =
        [
            new EntityReference
            {
                FieldName = "voucherId",
                TargetEntityType = VoucherEntityTypes.Voucher,
                TargetClientUuid = voucher.VoucherId,
                TargetCanonicalId = voucher.CanonicalId,
                Kind = EntityReferenceKind.Field
            }
        ];

        SyncEnvelope envelope = new()
        {
            OperationId = Guid.NewGuid(),
            SourceId = new SyncSourceId(session.SourceId),
            DeviceId = session.DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = VoucherEntityTypes.VoucherRedemption,
                ClientUuid = redemptionId,
                CanonicalId = null,
                References = references
            },
            OperationType = SyncOperationType.Create,
            RowVersion = expectedConcurrencyToken,
            BaseVersion = expectedRowVersion,
            OccurredAtUtc = now,
            Patches = []
        };

        return new VoucherSubmission(session.SessionId, new SaveEntityRequest
        {
            Envelope = envelope,
            PayloadJson = payload.ToJsonString(),
            SearchText = $"{redemptionReference ?? string.Empty} {voucher.VoucherId:D}".Trim()
        });
    }

    public async Task<RepositoryEntity> SaveAsync(VoucherSubmission submission, CancellationToken token = default)
    {
        string sourceId = submission.Request.Envelope.SourceId.Value;
        string entityType = submission.Request.Envelope.Entity.EntityType;
        EnsureSession(submission.SessionId, sourceId);
        SaveEntityResponse response = await _client.SaveEntityAsync(submission.Request, token).ConfigureAwait(false);
        EnsureSession(submission.SessionId, sourceId);
        EnsureEntity(response.Entity, sourceId, entityType);
        if (response.Entity.ClientUuid != submission.Request.Envelope.Entity.ClientUuid)
        {
            throw new InvalidDataException("لم يتطابق معرّف استجابة القسيمة.");
        }

        return response.Entity;
    }

    public async Task<EntityStateResponse> ReadStateAsync(string entityType, Guid clientUuid, CancellationToken token = default)
    {
        LocalSession session = Session();
        EntityStateResponse state = await _client.GetEntityStateAsync(new EntityStateRequest
        {
            SourceId = session.SourceId,
            EntityType = entityType,
            ClientUuid = clientUuid
        }, token).ConfigureAwait(false);
        EnsureSession(session.SessionId, session.SourceId);
        if (state.ClientUuid != clientUuid || (state.Provenance is not null && state.Provenance.SourceId != session.SourceId))
        {
            throw new InvalidDataException("حالة القسيمة لا تطابق المصدر.");
        }

        return state;
    }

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
                SourceId = session.SourceId,
                EntityType = entityType,
                Skip = all.Count,
                Take = 200
            }, token).ConfigureAwait(false);
            EnsureSession(session.SessionId, session.SourceId);
            if (page.TotalCount < 0 || (expectedTotal is int expected && expected != page.TotalCount) ||
                (page.Items.Count == 0 && all.Count < page.TotalCount))
            {
                throw new InvalidDataException("تغيرت قائمة القسائم أثناء القراءة؛ أعد تحميلها.");
            }

            expectedTotal = page.TotalCount;
            foreach (RepositoryEntity entity in page.Items)
            {
                EnsureEntity(entity, session.SourceId, entityType);
                if (!seen.Add(entity.ClientUuid))
                {
                    throw new InvalidDataException("تغير ترتيب القسائم أثناء القراءة.");
                }

                all.Add(entity);
            }

            if (all.Count > page.TotalCount)
            {
                throw new InvalidDataException("عدد القسائم غير متسق.");
            }
        }
        while (all.Count < expectedTotal.GetValueOrDefault());
        return all;
    }

    private static bool MatchesVoucher(RepositoryEntity entity, Guid voucherId) =>
        TryGetVoucherId(entity, out Guid parsed) && parsed == voucherId;

    private static bool TryGetVoucherId(RepositoryEntity entity, out Guid voucherId)
    {
        voucherId = Guid.Empty;
        try
        {
            string raw = AidExpenseRecord.Display(JsonNode.Parse(entity.PayloadJson)?["voucherId"]);
            return Guid.TryParse(raw, out voucherId) && voucherId != Guid.Empty;
        }
        catch
        {
            return false;
        }
    }

    private LocalSession Session()
    {
        LocalSession? session = _client.CurrentSession;
        if (session is null || session.ExpiresAtUtc <= _clock.GetUtcNow() ||
            !session.SourceId.StartsWith("local:", StringComparison.Ordinal))
        {
            throw new UnauthorizedAccessException("تحتاج القسائم جلسة محلية لمصدر الخادم المحلي.");
        }

        return session;
    }

    private void EnsureSession(Guid sessionId, string sourceId)
    {
        LocalSession session = Session();
        if (session.SessionId != sessionId || session.SourceId != sourceId)
        {
            throw new UnauthorizedAccessException("تغيرت الجلسة المحلية.");
        }
    }

    private static void EnsureEntity(RepositoryEntity entity, string sourceId, string entityType)
    {
        if (entity.SourceId != sourceId || entity.EntityType != entityType || entity.DeletedAtUtc is not null ||
            JsonNode.Parse(entity.PayloadJson) is not JsonObject)
        {
            throw new InvalidDataException("استجابة القسيمة المحلية غير صالحة.");
        }
    }
}
