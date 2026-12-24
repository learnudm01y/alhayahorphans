using System.IO;
using System.Globalization;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;

namespace Alhayah.Desktop.Models;

/// <summary>
/// Entity-type strings the Local Server exposes for the two create-only operations this screen writes. They are
/// deliberately local to the desktop: the connector matches them verbatim, and nothing here may invent a route.
/// </summary>
public static class AidExpenseEntityTypes
{
    public const string AidOperation = "AidOperation";
    public const string Expense = "Expense";
}

public enum AidExpenseKind { Aid, Expense }

public enum AidExpenseFieldKind { Text, Decimal, Timestamp, Guid, Lookup }

public sealed record AidExpenseField(
    string Name,
    string Label,
    AidExpenseFieldKind Kind,
    bool IsRequired = true,
    int? MaxLength = null,
    string? TargetEntityType = null)
{
    /// <summary>Every field on this screen carries money, identity or timing, so none of it is mergeable.</summary>
    public FieldCriticality Criticality => FieldCriticality.Critical;

    public static IReadOnlyList<AidExpenseField> For(AidExpenseKind kind) =>
        kind == AidExpenseKind.Aid ? Aid : Expense;

    public static IReadOnlyList<AidExpenseField> Aid { get; } =
    [
        new("aidType", "نوع المساعدة", AidExpenseFieldKind.Text, MaxLength: 100),
        new("entitlementId", "المستحق المحلي (مرجع)", AidExpenseFieldKind.Lookup, IsRequired: false,
            TargetEntityType: EntityTypes.AidEntitlement),
        new("amount", "المبلغ", AidExpenseFieldKind.Decimal),
        new("currencyCode", "رمز العملة", AidExpenseFieldKind.Text, MaxLength: 8),
        new("occurredAtUtc", "وقت الوقوع (ISO 8601)", AidExpenseFieldKind.Timestamp),
        new("notes", "ملاحظات", AidExpenseFieldKind.Text, IsRequired: false, MaxLength: 1000)
    ];

    public static IReadOnlyList<AidExpenseField> Expense { get; } =
    [
        new("category", "التصنيف", AidExpenseFieldKind.Text, MaxLength: 100),
        new("supplierId", "معرّف المورّد (اختياري)", AidExpenseFieldKind.Guid, IsRequired: false),
        new("amount", "المبلغ", AidExpenseFieldKind.Decimal),
        new("currencyCode", "رمز العملة", AidExpenseFieldKind.Text, MaxLength: 8),
        new("incurredAtUtc", "وقت التكبّد (ISO 8601)", AidExpenseFieldKind.Timestamp),
        new("description", "الوصف", AidExpenseFieldKind.Text, IsRequired: false, MaxLength: 1000)
    ];

    /// <summary>
    /// Produces the exact JSON the Local Server connector reads for this field. A required field that is empty is a
    /// rejection here rather than a payload the connector would fail on later, and an optional field that was left
    /// empty is omitted from the payload so nothing implies a value the operator did not type.
    /// </summary>
    public JsonNode? Parse(string value)
    {
        string text = value.Trim();
        if (text.Length == 0)
        {
            if (IsRequired)
            {
                throw new ArgumentException($"الحقل «{Label}» مطلوب.");
            }

            return null;
        }

        if (MaxLength is int max && text.Length > max)
        {
            throw new ArgumentException($"تجاوز الحقل «{Label}» الطول المسموح.");
        }

        switch (Kind)
        {
            case AidExpenseFieldKind.Decimal:
                if (!decimal.TryParse(text, NumberStyles.Number, CultureInfo.InvariantCulture, out decimal amount) || amount <= 0m)
                {
                    throw new ArgumentException("المبلغ رقم موجب بصيغة عشرية قياسية.");
                }

                return JsonValue.Create(amount);
            case AidExpenseFieldKind.Timestamp:
                if (!DateTimeOffset.TryParse(text, CultureInfo.InvariantCulture,
                        DateTimeStyles.RoundtripKind | DateTimeStyles.AssumeUniversal, out DateTimeOffset moment))
                {
                    throw new ArgumentException("أدخل الوقت بصيغة ISO 8601 مثل 2026-12-08T10:00:00Z.");
                }

                return JsonValue.Create(moment.ToUniversalTime().ToString("O", CultureInfo.InvariantCulture));
            case AidExpenseFieldKind.Guid:
                if (!Guid.TryParseExact(text, "D", out Guid identifier) || identifier == Guid.Empty)
                {
                    throw new ArgumentException("المعرّف ليس بصيغة GUID صحيحة.");
                }

                return JsonValue.Create(identifier.ToString("D"));
            default:
                return JsonValue.Create(text);
        }
    }
}

public sealed record AidExpenseLookup(Guid ClientUuid, string? CanonicalId, string Label, string EntityType, string SourceId);

public sealed record AidExpenseRecord(RepositoryEntity Entity, EntityStateResponse? State = null)
{
    public Guid ClientUuid => Entity.ClientUuid;
    public string PayloadJson => Entity.PayloadJson;
    public string DisplayName => Text("aidType").Length > 0 ? Text("aidType") : Text("category");
    public string Text(string name) => Display(JsonNode.Parse(Entity.PayloadJson)?[name]);

    internal static string Display(JsonNode? value) => value switch
    {
        null => string.Empty,
        JsonValue scalar when scalar.TryGetValue<string>(out string? text) => text ?? string.Empty,
        _ => value.ToJsonString()
    };
}

public sealed class AidExpenseEdit
{
    private readonly Dictionary<string, string> _values;
    private readonly Dictionary<string, AidExpenseLookup?> _lookups = [];

    internal AidExpenseEdit(LocalSession session, AidExpenseKind kind, AidExpenseRecord? original)
    {
        SessionId = session.SessionId;
        SourceId = session.SourceId;
        DeviceId = session.DeviceId;
        Kind = kind;
        Original = original;
        ClientUuid = original?.ClientUuid ?? Guid.NewGuid();
        _values = Fields.ToDictionary(field => field.Name, field => original?.Text(field.Name) ?? string.Empty);
    }

    public Guid ClientUuid { get; }
    public Guid SessionId { get; }
    public string SourceId { get; }
    public string DeviceId { get; }
    public AidExpenseKind Kind { get; }
    public AidExpenseRecord? Original { get; }
    public bool IsExisting => Original is not null;
    public string EntityType => Kind == AidExpenseKind.Aid ? AidExpenseEntityTypes.AidOperation : AidExpenseEntityTypes.Expense;
    public IReadOnlyList<AidExpenseField> Fields => AidExpenseField.For(Kind);

    public string GetValue(string field) => _values[field];

    public void SetValue(string field, string value)
    {
        AidExpenseField definition = Fields.Single(item => item.Name == field);
        if (definition.Kind == AidExpenseFieldKind.Lookup && value != GetValue(field))
        {
            throw new ArgumentException("اختر المرجع من البيانات المحلية؛ لا تكتب معرّفه يدويًا.");
        }

        _values[field] = value;
    }

    public void SetLookup(string field, AidExpenseLookup? value)
    {
        AidExpenseField definition = Fields.Single(item => item.Name == field);
        if (definition.Kind != AidExpenseFieldKind.Lookup)
        {
            throw new ArgumentException("الحقل ليس مرجعًا.");
        }

        _lookups[field] = value;
    }

    /// <summary>
    /// Builds the create payload and the reference list. The Local Server exposes create-only routes for aid and
    /// expenses, so an existing record is never turned into an update envelope from here.
    /// </summary>
    internal (JsonObject Payload, List<EntityReference> References) Build()
    {
        JsonObject payload = [];
        List<EntityReference> references = [];
        foreach (AidExpenseField field in Fields)
        {
            if (field.Kind == AidExpenseFieldKind.Lookup)
            {
                if (!_lookups.TryGetValue(field.Name, out AidExpenseLookup? lookup))
                {
                    payload[field.Name] = null;
                    continue;
                }

                if (lookup is not null)
                {
                    if (lookup.SourceId != SourceId || lookup.EntityType != field.TargetEntityType)
                    {
                        throw new UnauthorizedAccessException("المرجع لا ينتمي للمصدر الحالي.");
                    }

                    if (lookup.ClientUuid == Guid.Empty)
                    {
                        throw new ArgumentException("معرّف المرجع غير صالح.");
                    }
                }

                payload[field.Name] = lookup is null ? null : JsonValue.Create(lookup.ClientUuid.ToString("D"));
                references.RemoveAll(reference => reference.FieldName == field.Name);
                if (lookup is not null)
                {
                    references.Add(new EntityReference
                    {
                        FieldName = field.Name,
                        TargetEntityType = lookup.EntityType,
                        TargetClientUuid = lookup.ClientUuid,
                        TargetCanonicalId = lookup.CanonicalId,
                        Kind = EntityReferenceKind.Field
                    });
                }

                continue;
            }

            payload[field.Name] = field.Parse(GetValue(field.Name));
        }

        return (payload, references);
    }
}

public sealed record AidExpenseSubmission(Guid SessionId, SaveEntityRequest Request);

public sealed record AidExpenseSaveResult(
    bool Committed,
    RepositoryEntity? Record,
    EntityStateResponse? State,
    string Message,
    string? ErrorCode = null,
    bool RetrySameOperation = false);

public sealed record AidExpenseTotal(string CurrencyCode, decimal Amount);

/// <summary>
/// Totals of the amounts this device already stores, grouped by the currency written on each row. It is never a
/// balance, a debt or a converted figure, and any row whose amount or currency cannot be read is counted as
/// skipped instead of being folded into a number.
/// </summary>
public sealed record AidExpenseSummary
{
    private static readonly string[] AllowedReasonCodes =
    [
        "no_stored_amounts",
        "stored_amounts",
        "partial_stored_amounts",
        "amounts_unreadable"
    ];

    public AidExpenseSummary(IReadOnlyList<AidExpenseTotal> Totals, string ReasonCode, int SkippedCount)
    {
        if (!AllowedReasonCodes.Contains(ReasonCode, StringComparer.Ordinal))
        {
            throw new InvalidDataException("رمز حالة الإجماليات غير معروف.");
        }

        if (SkippedCount < 0)
        {
            throw new InvalidDataException("عدد السجلات غير المقروءة غير صالح.");
        }

        this.Totals = Totals
            .GroupBy(total => total.CurrencyCode, StringComparer.Ordinal)
            .Select(group => new AidExpenseTotal(group.Key, group.Sum(total => total.Amount)))
            .OrderBy(total => total.CurrencyCode, StringComparer.Ordinal)
            .ToArray();
        this.ReasonCode = ReasonCode;
        this.SkippedCount = SkippedCount;
    }

    public IReadOnlyList<AidExpenseTotal> Totals { get; init; }
    public string ReasonCode { get; init; }
    public int SkippedCount { get; init; }

    public static AidExpenseSummary ReadFailure { get; } = new([], "amounts_unreadable", 0);

    public string Message
    {
        get
        {
            if (ReasonCode == "amounts_unreadable")
            {
                return "تعذّرت قراءة السجلات المحلية؛ لا تُعرض إجماليات ولا يُؤكَّد عدم وجودها.";
            }

            string amounts = Totals.Count == 0
                ? "لا توجد مبالغ مخزنة قابلة للقراءة."
                : "مجموع المبالغ المخزنة (وليس رصيدًا أو دينًا): " + string.Join("؛ ", Totals.Select(total =>
                    $"{total.Amount.ToString("0.00", CultureInfo.InvariantCulture)} {total.CurrencyCode}"));
            return SkippedCount > 0
                ? amounts + $" — لم تُقرأ {SkippedCount.ToString(CultureInfo.InvariantCulture)} سجلّات؛ المعروض غير مكتمل."
                : amounts;
        }
    }
}
