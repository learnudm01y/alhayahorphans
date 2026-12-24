using System.Globalization;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.Models;

public static class VoucherEntityTypes
{
    public const string Voucher = "Voucher";
    public const string VoucherDelivery = "VoucherDelivery";
    public const string VoucherRedemption = "VoucherRedemption";
}

public static class VoucherLifecycleStates
{
    public const string IssuedOffline = "issued_offline";
    public const string IssuedSynced = "issued_synced";
    public const string Delivered = "delivered";
    public const string RedeemedProvisional = "redeemed_provisional";
    public const string RedeemedConfirmed = "redeemed_confirmed";
    public const string RedemptionConflict = "redemption_conflict";
}

public sealed record VoucherSequenceBlock(
    Guid SequenceId,
    string Prefix,
    long NextNumber,
    long EndNumber)
{
    public bool IsExhausted => NextNumber > EndNumber;

    public (string? DisplaySerial, VoucherSequenceBlock Updated) TryAllocate()
    {
        if (IsExhausted)
        {
            return (null, this);
        }

        string serial = string.IsNullOrWhiteSpace(Prefix)
            ? NextNumber.ToString("D6", CultureInfo.InvariantCulture)
            : $"{Prefix}-{NextNumber.ToString("D6", CultureInfo.InvariantCulture)}";
        return (serial, this with { NextNumber = NextNumber + 1 });
    }
}

public sealed record VoucherBeneficiaryLookup(
    Guid ClientUuid,
    string? CanonicalId,
    string FullName,
    string IdentityNumber,
    string? Phone,
    string EntityType,
    string SourceId);

public sealed record VoucherPrintBundle(
    Guid VoucherId,
    string QrPayload,
    string? DisplaySerial,
    string BeneficiaryName,
    string BeneficiaryIdentityNumber,
    string? BeneficiaryPhone,
    decimal Amount,
    string CurrencyCode,
    DateTimeOffset IssuedAtUtc,
    DateTimeOffset? ExpiresAtUtc,
    Guid? BeneficiaryClientUuid,
    string? BeneficiaryCanonicalId,
    string LifecycleState,
    bool IsProvisional);

public sealed record VoucherRecord(
    RepositoryEntity Entity,
    EntityStateResponse? State = null,
    RepositoryEntity? Delivery = null,
    RepositoryEntity? Redemption = null,
    EntityStateResponse? RedemptionState = null)
{
    public Guid VoucherId => Entity.ClientUuid;
    public string PayloadJson => Entity.PayloadJson;
    public string? CanonicalId => Entity.CanonicalId;

    public string Text(string name) => AidExpenseRecord.Display(JsonNode.Parse(Entity.PayloadJson)?[name]);

    public decimal Amount =>
        JsonNode.Parse(Entity.PayloadJson)?["amount"] is JsonValue value && value.TryGetValue<decimal>(out decimal amount)
            ? amount
            : 0m;

    public string CurrencyCode => Text("currencyCode");
    public string BeneficiaryName => Text("beneficiaryNameSnapshot");
    public string BeneficiaryIdentityNumber => Text("beneficiaryIdentityNumberSnapshot");
    public string? BeneficiaryPhone => string.IsNullOrWhiteSpace(Text("beneficiaryPhoneSnapshot")) ? null : Text("beneficiaryPhoneSnapshot");
    public string? DisplaySerial => string.IsNullOrWhiteSpace(Text("serialNumber")) ? null : Text("serialNumber");
    public string QrPayload => string.IsNullOrWhiteSpace(Text("qrPayload"))
        ? QrCodeService.VoucherPayloadPrefix + VoucherId.ToString("D")
        : Text("qrPayload");

    public bool IsDelivered => Delivery is not null;
    public bool HasRedemption => Redemption is not null;

    public bool IsRedemptionConflict => RedemptionState?.SyncState == SyncStateCodes.Conflict;

    public bool IsRedemptionProvisional =>
        Redemption is not null &&
        !IsRedemptionConflict &&
        RedemptionState?.SyncState != SyncStateCodes.Sent;

    public string LifecycleState
    {
        get
        {
            if (IsRedemptionConflict)
            {
                return VoucherLifecycleStates.RedemptionConflict;
            }

            if (Redemption is not null)
            {
                return RedemptionState?.SyncState == SyncStateCodes.Sent
                    ? VoucherLifecycleStates.RedeemedConfirmed
                    : VoucherLifecycleStates.RedeemedProvisional;
            }

            if (Delivery is not null)
            {
                return VoucherLifecycleStates.Delivered;
            }

            return State?.SyncState == SyncStateCodes.Sent
                ? VoucherLifecycleStates.IssuedSynced
                : VoucherLifecycleStates.IssuedOffline;
        }
    }

    public VoucherPrintBundle ToPrintBundle()
    {
        JsonObject? payload = JsonNode.Parse(Entity.PayloadJson) as JsonObject;
        Guid? beneficiaryUuid = Guid.TryParse(Text("beneficiaryClientUuid"), out Guid parsed) && parsed != Guid.Empty
            ? parsed
            : null;
        string? beneficiaryCanonical = string.IsNullOrWhiteSpace(Text("beneficiaryCanonicalId"))
            ? State?.References.FirstOrDefault(r => r.FieldName == "beneficiaryId")?.TargetCanonicalId
            : Text("beneficiaryCanonicalId");
        DateTimeOffset issuedAt = DateTimeOffset.TryParse(Text("issuedAtUtc"), CultureInfo.InvariantCulture,
            DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset issued)
            ? issued.ToUniversalTime()
            : Entity.UpdatedAtUtc;
        DateTimeOffset? expiresAt = DateTimeOffset.TryParse(Text("expiresAtUtc"), CultureInfo.InvariantCulture,
            DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset expires)
            ? expires.ToUniversalTime()
            : null;
        _ = payload;
        return new VoucherPrintBundle(
            VoucherId,
            QrPayload,
            DisplaySerial,
            BeneficiaryName,
            BeneficiaryIdentityNumber,
            BeneficiaryPhone,
            Amount,
            CurrencyCode,
            issuedAt,
            expiresAt,
            beneficiaryUuid,
            beneficiaryCanonical,
            LifecycleState,
            IsRedemptionProvisional || State?.SyncState != SyncStateCodes.Sent);
    }
}

public sealed class VoucherIssueDraft
{
    public VoucherIssueDraft(LocalSession session, Guid? voucherId = null)
    {
        SessionId = session.SessionId;
        SourceId = session.SourceId;
        DeviceId = session.DeviceId;
        VoucherId = voucherId is Guid id && id != Guid.Empty ? id : Guid.NewGuid();
    }

    public Guid VoucherId { get; }
    public Guid SessionId { get; }
    public string SourceId { get; }
    public string DeviceId { get; }

    public Guid SequenceId { get; set; } = Guid.NewGuid();
    public Guid SupplierId { get; set; }
    public string AmountText { get; set; } = string.Empty;
    public string CurrencyCode { get; set; } = "ILS";
    public string BeneficiaryName { get; set; } = string.Empty;
    public string BeneficiaryIdentityNumber { get; set; } = string.Empty;
    public string BeneficiaryPhone { get; set; } = string.Empty;
    public string IssuedAtUtcText { get; set; } = string.Empty;
    public string ExpiresAtUtcText { get; set; } = string.Empty;
    public string? OptionalDisplaySerial { get; set; }
    public Guid? DisbursementId { get; set; }
    public VoucherBeneficiaryLookup? Beneficiary { get; private set; }

    public void SetBeneficiary(VoucherBeneficiaryLookup? beneficiary)
    {
        Beneficiary = beneficiary;
        if (beneficiary is null)
        {
            return;
        }

        if (string.IsNullOrWhiteSpace(BeneficiaryName))
        {
            BeneficiaryName = beneficiary.FullName;
        }

        if (string.IsNullOrWhiteSpace(BeneficiaryIdentityNumber))
        {
            BeneficiaryIdentityNumber = beneficiary.IdentityNumber;
        }

        if (string.IsNullOrWhiteSpace(BeneficiaryPhone) && !string.IsNullOrWhiteSpace(beneficiary.Phone))
        {
            BeneficiaryPhone = beneficiary.Phone;
        }
    }

    internal (JsonObject Payload, List<EntityReference> References) Build(IQrCodeService qrCodeService, DateTimeOffset nowUtc)
    {
        if (SupplierId == Guid.Empty)
        {
            throw new ArgumentException("معرّف المورّد مطلوب لإصدار القسيمة.");
        }

        if (!decimal.TryParse(AmountText.Trim(), NumberStyles.Number, CultureInfo.InvariantCulture, out decimal amount) || amount <= 0m)
        {
            throw new ArgumentException("مبلغ القسيمة رقم موجب بصيغة عشرية قياسية.");
        }

        string currency = CurrencyCode.Trim().ToUpperInvariant();
        if (currency.Length is 0 or > 8)
        {
            throw new ArgumentException("رمز العملة مطلوب.");
        }

        string beneficiaryName = BeneficiaryName.Trim();
        if (beneficiaryName.Length == 0)
        {
            throw new ArgumentException("اسم المستفيد مطلوب.");
        }

        string beneficiaryIdentity = BeneficiaryIdentityNumber.Trim();
        if (beneficiaryIdentity.Length == 0)
        {
            throw new ArgumentException("رقم هوية المستفيد مطلوب.");
        }

        DateTimeOffset issuedAt = string.IsNullOrWhiteSpace(IssuedAtUtcText)
            ? nowUtc
            : DateTimeOffset.TryParse(IssuedAtUtcText.Trim(), CultureInfo.InvariantCulture,
                DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset parsedIssued)
                ? parsedIssued.ToUniversalTime()
                : throw new ArgumentException("وقت الإصدار يجب أن يكون بصيغة ISO 8601.");

        DateTimeOffset? expiresAt = null;
        if (!string.IsNullOrWhiteSpace(ExpiresAtUtcText))
        {
            if (!DateTimeOffset.TryParse(ExpiresAtUtcText.Trim(), CultureInfo.InvariantCulture,
                    DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset parsedExpires))
            {
                throw new ArgumentException("وقت الانتهاء يجب أن يكون بصيغة ISO 8601.");
            }

            expiresAt = parsedExpires.ToUniversalTime();
        }

        List<EntityReference> references = [];
        if (Beneficiary is not null)
        {
            if (Beneficiary.SourceId != SourceId)
            {
                throw new UnauthorizedAccessException("مرجع المستفيد لا ينتمي للمصدر الحالي.");
            }

            if (Beneficiary.ClientUuid == Guid.Empty)
            {
                throw new ArgumentException("معرّف مرجع المستفيد غير صالح.");
            }

            references.Add(new EntityReference
            {
                FieldName = "beneficiaryId",
                TargetEntityType = Beneficiary.EntityType,
                TargetClientUuid = Beneficiary.ClientUuid,
                TargetCanonicalId = Beneficiary.CanonicalId,
                Kind = EntityReferenceKind.Field
            });
        }

        string qrPayload = qrCodeService.BuildVoucherPayload(VoucherId);
        Guid sequenceId = SequenceId == Guid.Empty ? Guid.NewGuid() : SequenceId;
        string? phone = string.IsNullOrWhiteSpace(BeneficiaryPhone) ? null : BeneficiaryPhone.Trim();
        string? displaySerial = string.IsNullOrWhiteSpace(OptionalDisplaySerial) ? null : OptionalDisplaySerial.Trim();

        JsonObject payload = new()
        {
            ["voucherId"] = VoucherId.ToString("D"),
            ["qrPayload"] = qrPayload,
            ["sequenceId"] = sequenceId.ToString("D"),
            ["serialNumber"] = displaySerial,
            ["supplierId"] = SupplierId.ToString("D"),
            ["amount"] = amount,
            ["currencyCode"] = currency,
            ["beneficiaryNameSnapshot"] = beneficiaryName,
            ["beneficiaryIdentityNumberSnapshot"] = beneficiaryIdentity,
            ["beneficiaryPhoneSnapshot"] = phone,
            ["beneficiaryClientUuid"] = Beneficiary?.ClientUuid.ToString("D"),
            ["beneficiaryCanonicalId"] = Beneficiary?.CanonicalId,
            ["disbursementId"] = DisbursementId is Guid d && d != Guid.Empty ? d.ToString("D") : null,
            ["issuedAtUtc"] = issuedAt.ToString("O", CultureInfo.InvariantCulture),
            ["expiresAtUtc"] = expiresAt?.ToString("O", CultureInfo.InvariantCulture),
            ["printBundle"] = new JsonObject
            {
                ["voucherId"] = VoucherId.ToString("D"),
                ["qrPayload"] = qrPayload,
                ["serialNumber"] = displaySerial,
                ["beneficiaryName"] = beneficiaryName,
                ["beneficiaryIdentityNumber"] = beneficiaryIdentity,
                ["beneficiaryPhone"] = phone,
                ["amount"] = amount,
                ["currencyCode"] = currency,
                ["issuedAtUtc"] = issuedAt.ToString("O", CultureInfo.InvariantCulture),
                ["expiresAtUtc"] = expiresAt?.ToString("O", CultureInfo.InvariantCulture),
                ["beneficiaryClientUuid"] = Beneficiary?.ClientUuid.ToString("D"),
                ["beneficiaryCanonicalId"] = Beneficiary?.CanonicalId,
                ["printStatus"] = "bundle_saved_deferred_a4"
            }
        };

        return (payload, references);
    }
}

public sealed record VoucherSubmission(Guid SessionId, SaveEntityRequest Request);

public sealed record VoucherOperationResult(
    bool Committed,
    VoucherRecord? Voucher,
    RepositoryEntity? OperationRecord,
    EntityStateResponse? State,
    string Message,
    string? ErrorCode = null,
    bool IsProvisional = false,
    bool IsConflict = false,
    bool RetrySameOperation = false);
