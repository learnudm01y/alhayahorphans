using System.IO;
using System.Globalization;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;

namespace Alhayah.Desktop.Models;

public enum SponsorshipFieldKind { Text, Date, Duration, Lookup }

public sealed record SponsorshipField(string Name, string Label, SponsorshipFieldKind Kind = SponsorshipFieldKind.Text,
    int? MaxLength = null, string? TargetEntityType = null)
{
    public FieldCriticality Criticality => Name is "notes" or "sponsoring_organization"
        ? FieldCriticality.Mergeable : FieldCriticality.Critical;

    public static IReadOnlyList<SponsorshipField> All { get; } =
    [
        new("sponsor_id", "الكافل المرجعي (العلاقة القديمة)", SponsorshipFieldKind.Lookup, TargetEntityType: "laravel.sponsors"),
        new("sponsoring_organization", "المؤسسة الكافلة", MaxLength: 255),
        new("internal_file_number", "رقم الملف الداخلي", MaxLength: 100),
        new("external_file_number", "رقم الملف الخارجي", MaxLength: 100),
        new("relation_id_number", "رقم الربط الداخلي"),
        new("identity_number", "هوية المكفول", MaxLength: 50),
        new("orphan_name", "اسم المكفول", MaxLength: 255),
        new("sponsored_birth_date", "تاريخ ميلاد المكفول (yyyy-MM-dd)", SponsorshipFieldKind.Date),
        new("guardian_name", "اسم المعيل", MaxLength: 255),
        new("guardian_identity_number", "هوية المعيل"),
        new("sponsorship_duration_months", "المدة بالأشهر (دون احتساب مالي)", SponsorshipFieldKind.Duration),
        new("sponsorship_start_date", "تاريخ البداية (yyyy-MM-dd)", SponsorshipFieldKind.Date),
        new("sponsorship_end_date", "تاريخ النهاية (yyyy-MM-dd)", SponsorshipFieldKind.Date),
        new("sponsorship_type_id", "نوع الكفالة", SponsorshipFieldKind.Lookup, TargetEntityType: "laravel.type_of_guarantee"),
        new("sponsorship_status_id", "حالة الكفالة", SponsorshipFieldKind.Lookup, TargetEntityType: "laravel.sponsorship_statuses"),
        new("person_type", "نوع الشخص"),
        new("notes", "ملاحظات")
    ];

    public JsonNode? Parse(string value)
    {
        if (string.IsNullOrWhiteSpace(value)) return null;
        if (MaxLength is int max && value.Length > max) throw new ArgumentException("تجاوز الحقل الطول المسموح.");
        if (Kind == SponsorshipFieldKind.Date)
        {
            if (!DateOnly.TryParseExact(value, "yyyy-MM-dd", CultureInfo.InvariantCulture, DateTimeStyles.None, out DateOnly date))
                throw new ArgumentException("أدخل التاريخ بصيغة yyyy-MM-dd دون وقت.");
            return JsonValue.Create(date.ToString("yyyy-MM-dd", CultureInfo.InvariantCulture));
        }
        if (Kind == SponsorshipFieldKind.Duration)
        {
            if (!int.TryParse(value, NumberStyles.None, CultureInfo.InvariantCulture, out int months) || months < 0)
                throw new ArgumentException("مدة الكفالة عدد صحيح غير سالب.");
            return JsonValue.Create(months);
        }
        if (Name == "person_type" && value is not ("breadwinner" or "family_member" or "deceased_father" or "deceased_mother"))
            throw new ArgumentException("نوع الشخص غير معروف.");
        return JsonValue.Create(value);
    }
}

public sealed record SponsorshipRecord(RepositoryEntity Entity, EntityStateResponse? State = null)
{
    public Guid ClientUuid => Entity.ClientUuid;
    public string PayloadJson => Entity.PayloadJson;
    public string DisplayName => Text("orphan_name");
    public string FileNumber => Text("internal_file_number");
    public string Text(string name) => Display(JsonNode.Parse(Entity.PayloadJson)?[name]);
    internal static string Display(JsonNode? value) => value switch
    {
        null => string.Empty,
        JsonValue scalar when scalar.TryGetValue<string>(out string? text) => text ?? string.Empty,
        _ => value.ToJsonString()
    };
}

public sealed record SponsorshipLookup(Guid ClientUuid, string? CanonicalId, string Label, string EntityType, string SourceId);

public sealed class SponsorshipEdit
{
    private readonly Dictionary<string, string> _values;
    private readonly Dictionary<string, SponsorshipLookup?> _lookups = [];
    internal SponsorshipEdit(LocalSession session, SponsorshipRecord? original)
    {
        SessionId = session.SessionId;
        SourceId = session.SourceId;
        DeviceId = session.DeviceId;
        Original = original;
        ClientUuid = original?.ClientUuid ?? Guid.NewGuid();
        _values = SponsorshipField.All.ToDictionary(f => f.Name, f => original?.Text(f.Name) ?? string.Empty);
    }

    public Guid ClientUuid { get; }
    public Guid SessionId { get; }
    public string SourceId { get; }
    public string DeviceId { get; }
    public SponsorshipRecord? Original { get; }
    public bool IsExisting => Original is not null;
    public string GetValue(string field) => _values[field];

    public void SetValue(string field, string value)
    {
        SponsorshipField definition = SponsorshipField.All.Single(f => f.Name == field);
        if (definition.Kind == SponsorshipFieldKind.Lookup && value != GetValue(field))
            throw new ArgumentException("اختر المرجع من البيانات المحلية؛ لا تستنتج رقمه من الاسم.");
        _values[field] = value;
    }

    public void SetLookup(string field, SponsorshipLookup? value)
    {
        SponsorshipField definition = SponsorshipField.All.Single(f => f.Name == field);
        if (definition.Kind != SponsorshipFieldKind.Lookup) throw new ArgumentException("الحقل ليس مرجعًا.");
        _lookups[field] = value;
    }

    internal (JsonObject Payload, List<FieldPatch> Patches, List<EntityReference> References) Build()
    {
        JsonObject original = Original is null ? [] : JsonNode.Parse(Original.PayloadJson)!.AsObject();
        JsonObject payload = (JsonObject)original.DeepClone();
        List<FieldPatch> patches = [];
        List<EntityReference> references = Original?.State?.References.Select(r => new EntityReference
        {
            FieldName = r.FieldName, TargetEntityType = r.TargetEntityType, TargetClientUuid = r.TargetClientUuid,
            TargetCanonicalId = r.TargetCanonicalId,
            Kind = Enum.Parse<EntityReferenceKind>(r.Kind), IsDeleted = r.State == IdentityStateCodes.BlockedDeleted
        }).ToList() ?? [];
        foreach (SponsorshipField field in SponsorshipField.All)
        {
            JsonNode? before = original[field.Name];
            JsonNode? after;
            bool referenceChanged = false;
            if (field.Kind == SponsorshipFieldKind.Lookup)
            {
                if (!_lookups.TryGetValue(field.Name, out SponsorshipLookup? lookup)) continue;
                if (lookup is not null && (lookup.SourceId != SourceId || lookup.EntityType != field.TargetEntityType))
                    throw new UnauthorizedAccessException("المرجع لا ينتمي للمصدر الحالي.");
                if (lookup is not null && lookup.ClientUuid == Guid.Empty) throw new ArgumentException("معرّف المرجع غير صالح.");
                after = null;
                if (lookup?.CanonicalId is string canonical)
                {
                    if (!long.TryParse(canonical, NumberStyles.None, CultureInfo.InvariantCulture, out long id) || id <= 0)
                        throw new ArgumentException("معرّف المرجع غير صالح.");
                    after = JsonValue.Create(id);
                }
                EntityReference? previous = references.FirstOrDefault(r => r.FieldName == field.Name);
                referenceChanged = lookup is not null && lookup.CanonicalId is null && previous?.TargetClientUuid != lookup.ClientUuid;
                references.RemoveAll(r => r.FieldName == field.Name);
                if (lookup is not null) references.Add(new EntityReference
                {
                    FieldName = field.Name, TargetEntityType = lookup.EntityType, TargetClientUuid = lookup.ClientUuid,
                    TargetCanonicalId = lookup.CanonicalId, Kind = EntityReferenceKind.Field
                });
                if (lookup is null && previous is not null) referenceChanged = true;
                if (!referenceChanged && SponsorshipRecord.Display(before) == SponsorshipRecord.Display(after)) continue;
            }
            else
            {
                if (Original is not null && GetValue(field.Name) == SponsorshipRecord.Display(before)) continue;
                after = field.Parse(GetValue(field.Name));
            }
            payload[field.Name] = after;
            if (!JsonNode.DeepEquals(before, after) || referenceChanged) patches.Add(new FieldPatch
            {
                FieldName = field.Name, BaseValue = Element(before), LocalValue = Element(after), Criticality = field.Criticality
            });
        }
        if (Original is null || patches.Any(p => p.FieldName is "sponsorship_start_date" or "sponsorship_end_date"))
        {
            string start = SponsorshipRecord.Display(payload["sponsorship_start_date"]);
            string end = SponsorshipRecord.Display(payload["sponsorship_end_date"]);
            if (start.Length > 0 && end.Length > 0)
            {
                if (!DateOnly.TryParseExact(start, "yyyy-MM-dd", CultureInfo.InvariantCulture, DateTimeStyles.None, out DateOnly startDate) ||
                    !DateOnly.TryParseExact(end, "yyyy-MM-dd", CultureInfo.InvariantCulture, DateTimeStyles.None, out DateOnly endDate) || endDate < startDate)
                    throw new ArgumentException("نهاية الكفالة لا تسبق بدايتها، ويجب أن يكون التاريخان صالحين.");
            }
        }
        return (payload, patches, references);
    }

    private static JsonElement? Element(JsonNode? node) => node is null ? null : JsonSerializer.SerializeToElement(node);
}

public sealed record SponsorshipSubmission(Guid SessionId, SaveEntityRequest Request);

public sealed record SponsorshipSaveResult(bool Committed, RepositoryEntity? Record, EntityStateResponse? State,
    string Message, string? ErrorCode = null, bool RetrySameOperation = false);

public sealed record SponsorshipFinancialTotal(string Status, string CurrencyCode, decimal Amount);

public sealed record SponsorshipFinancialProjection
{
    private static readonly string[] AllowedReasonCodes =
    [
        "local_source_grant_unavailable",
        "entitlement_amounts_unreadable",
        "no_stored_entitlement_amounts",
        "stored_entitlement_amounts",
        "partial_entitlement_amounts"
    ];

    /// <summary>
    /// One entry per caveat code, in the same order, so a caller that shows the codes elsewhere cannot invent
    /// wording that the record state does not support.
    /// </summary>
    private static readonly (string Code, string Text)[] AllowedStateCaveats =
    [
        ("blocked_deleted_reference", "مرجع هذا السجل محظور أو محذوف؛ قد لا تنتمي المبالغ المعروضة إلى كفالة نشطة."),
        ("pending_reference", "مرجع هذا السجل لم تُحل هويته بعد؛ الربط الذي تُجمع المبالغ على أساسه غير مؤكد."),
        ("conflicted_local_work", "للسجل تعارض لم يُحسم؛ الأرقام المعروضة نسخة محلية وقد تتغير بعد المراجعة."),
        ("unconfirmed_local_work", "لم يؤكد الخادم آخر إجراء على السجل؛ النسخة المخزنة قد تكون أقدم من نسخة الخادم.")
    ];

    public SponsorshipFinancialProjection(
        bool IsAvailable,
        IReadOnlyList<SponsorshipFinancialTotal>? Totals,
        string ReasonCode,
        int SkippedCount,
        IReadOnlyList<string> StateCaveats)
    {
        if (!AllowedReasonCodes.Contains(ReasonCode, StringComparer.Ordinal))
        {
            throw new InvalidDataException("رمز حالة العرض المالي غير معروف.");
        }

        if (SkippedCount < 0)
        {
            throw new InvalidDataException("عدد السجلات غير المقروءة غير صالح.");
        }

        string[] caveats = [.. StateCaveats.Distinct(StringComparer.Ordinal)];
        foreach (string caveat in caveats)
        {
            if (Array.FindIndex(AllowedStateCaveats, item => item.Code == caveat) < 0)
            {
                throw new InvalidDataException("رمز تحفّظ حالة السجل غير معروف.");
            }
        }

        this.IsAvailable = IsAvailable;
        this.Totals = Totals;
        this.ReasonCode = ReasonCode;
        this.SkippedCount = SkippedCount;
        this.StateCaveats = caveats;
    }

    public bool IsAvailable { get; init; }
    public IReadOnlyList<SponsorshipFinancialTotal>? Totals { get; init; }
    public string ReasonCode { get; init; }
    public int SkippedCount { get; init; }
    public IReadOnlyList<string> StateCaveats { get; init; }

    /// <summary>The signed grant does not allow the local entitlement query at all.</summary>
    public static SponsorshipFinancialProjection Unavailable { get; } =
        new(false, null, "local_source_grant_unavailable", 0, []);

    /// <summary>The entitlement query was allowed but failed; stored amounts can be neither shown nor denied.</summary>
    public static SponsorshipFinancialProjection ReadFailure { get; } =
        new(false, null, "entitlement_amounts_unreadable", 0, []);

    private string StoredTotalsText => "المبالغ الصريحة المخزنة للمستحقات، وليست رصيداً أو ديناً: " +
        string.Join("؛ ", (Totals ?? Array.Empty<SponsorshipFinancialTotal>()).Select(total =>
            $"{total.Status} — {total.Amount.ToString("0.00", CultureInfo.InvariantCulture)} {total.CurrencyCode}"));

    public string Message
    {
        get
        {
            string amounts = !IsAvailable
                ? ReasonCode == "entitlement_amounts_unreadable"
                    ? "تعذّر قراءة سجلات الكفالة؛ لا يمكن عرض مبالغ مخزنة أو تأكيد عدم وجودها."
                    : "المستحقات غير متاحة: لا يوجد منح موقّع للاستعلام من مصدر الخادم المحلي؛ القيمة ليست صفراً."
                : SkippedCount > 0
                    ? (Totals is { Count: > 0 } ? StoredTotalsText + " — " : string.Empty)
                      + $"لم تُقرأ {SkippedCount.ToString(CultureInfo.InvariantCulture)} سجلّاً تحمل مبالغ؛ ما هو معروض غير مكتمل ولا يصلح رقمًا معتمدًا."
                    : Totals is { Count: > 0 }
                        ? StoredTotalsText
                        : "لا توجد مبالغ صريحة مخزنة لهذه الكفالة؛ الكميات لا تُحوّل إلى قيمة نقدية.";
            return StateCaveatText is { Length: > 0 } caveat ? amounts + " تنبيه: " + caveat : amounts;
        }
    }

    /// <summary>
    /// The record's own state read is evidence about the totals, so a deleted reference or an unresolved local
    /// decision is stated beside them instead of being dropped. An unavailable projection has no caveats.
    /// </summary>
    private string StateCaveatText => !IsAvailable || StateCaveats.Count == 0
        ? string.Empty
        : string.Join(" ", StateCaveats.Select(code =>
            AllowedStateCaveats.First(item => string.Equals(item.Code, code, StringComparison.Ordinal)).Text));
}
