namespace Alhayah.Desktop.Services.Reporting;

public enum ReportKind
{
    Registrations,
    Sponsorships,
    AidOperations,
    Expenses,
    Vouchers
}

public sealed record ReportColumn(
    string Key,
    string HeaderArabic,
    ReportColumnKind Kind = ReportColumnKind.Text);

public enum ReportColumnKind
{
    Text,
    Number,
    CurrencyAmount,
    DateTime
}

public sealed record ReportFilter(
    DateTimeOffset? FromUtc = null,
    DateTimeOffset? ToUtc = null,
    string? SearchText = null,
    string? CurrencyCode = null,
    bool IncludePendingOnly = false);

public sealed record ReportDefinition(
    ReportKind Kind,
    string TitleArabic,
    string SourcePrefix,
    string EntityType,
    IReadOnlyList<ReportColumn> Columns)
{
    public static ReportDefinition For(ReportKind kind) => kind switch
    {
        ReportKind.Registrations => new(
            ReportKind.Registrations,
            "تقرير تسجيلات الأسر والمكفولين",
            "laravel:",
            "Family",
            [
                new("clientUuid", "المعرّف المحلي"),
                new("canonicalId", "المعرّف المعتمد"),
                new("fileIdNumber", "رقم الملف"),
                new("fullName", "الاسم الكامل"),
                new("phoneNumber", "الهاتف"),
                new("syncState", "حالة المزامنة"),
                new("updatedAtUtc", "آخر تحديث", ReportColumnKind.DateTime)
            ]),
        ReportKind.Sponsorships => new(
            ReportKind.Sponsorships,
            "تقرير الكفالات",
            "laravel:",
            "Sponsorship",
            [
                new("clientUuid", "المعرّف المحلي"),
                new("canonicalId", "المعرّف المعتمد"),
                new("sponsorshipType", "نوع الكفالة"),
                new("status", "الحالة"),
                new("amount", "المبلغ", ReportColumnKind.CurrencyAmount),
                new("currencyCode", "العملة"),
                new("syncState", "حالة المزامنة"),
                new("occurredAtUtc", "التاريخ", ReportColumnKind.DateTime)
            ]),
        ReportKind.AidOperations => new(
            ReportKind.AidOperations,
            "تقرير المساعدات",
            "local:",
            "AidOperation",
            [
                new("clientUuid", "المعرّف المحلي"),
                new("aidType", "نوع المساعدة"),
                new("amount", "المبلغ", ReportColumnKind.CurrencyAmount),
                new("currencyCode", "العملة"),
                new("syncState", "حالة المزامنة"),
                new("occurredAtUtc", "وقت الوقوع", ReportColumnKind.DateTime)
            ]),
        ReportKind.Expenses => new(
            ReportKind.Expenses,
            "تقرير المصروفات",
            "local:",
            "Expense",
            [
                new("clientUuid", "المعرّف المحلي"),
                new("category", "التصنيف"),
                new("amount", "المبلغ", ReportColumnKind.CurrencyAmount),
                new("currencyCode", "العملة"),
                new("syncState", "حالة المزامنة"),
                new("occurredAtUtc", "وقت التكبّد", ReportColumnKind.DateTime)
            ]),
        ReportKind.Vouchers => new(
            ReportKind.Vouchers,
            "تقرير القسائم",
            "local:",
            "Voucher",
            [
                new("clientUuid", "معرّف القسيمة"),
                new("serialNumber", "الرقم التسلسلي"),
                new("beneficiaryName", "المستفيد"),
                new("amount", "المبلغ", ReportColumnKind.CurrencyAmount),
                new("currencyCode", "العملة"),
                new("syncState", "حالة المزامنة"),
                new("occurredAtUtc", "وقت الإصدار", ReportColumnKind.DateTime)
            ]),
        _ => throw new ArgumentOutOfRangeException(nameof(kind))
    };
}
