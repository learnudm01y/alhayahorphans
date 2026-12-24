using System.Globalization;

namespace Alhayah.Desktop.Services.Reporting;

public sealed record ReportRow(
    Guid ClientUuid,
    string? CanonicalId,
    string EntityType,
    IReadOnlyDictionary<string, string> Cells,
    decimal? Amount,
    string? CurrencyCode,
    DateTimeOffset? EventAtUtc,
    string SyncState,
    bool IsProvisional,
    bool IsPending)
{
    public string Cell(string key) => Cells.TryGetValue(key, out string? value) ? value : string.Empty;
}

public sealed record ReportCurrencyTotal(string CurrencyCode, decimal TotalAmount, int RowCount);

public sealed record ReportResult(
    ReportDefinition Definition,
    string SourceId,
    DateTimeOffset GeneratedAtUtc,
    DateTimeOffset? LastSyncedAtUtc,
    IReadOnlyList<ReportRow> Rows,
    IReadOnlyList<ReportCurrencyTotal> CurrencyTotals,
    int PendingCount,
    int ProvisionalCount,
    int ConflictCount,
    int SkippedAmountCount)
{
    public int TotalCount => Rows.Count;

    public string FreshnessNotice => LastSyncedAtUtc is DateTimeOffset synced
        ? $"آخر مزامنة محلية: {synced.ToUniversalTime().ToString("yyyy-MM-dd HH:mm 'UTC'", CultureInfo.InvariantCulture)}"
        : "بيانات محلية دون مزامنة مؤكدة بعد (قد تكون provisional أو pending).";
}
