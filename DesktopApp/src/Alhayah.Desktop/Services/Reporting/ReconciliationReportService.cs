using System.Globalization;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;

namespace Alhayah.Desktop.Services.Reporting;

public sealed record ReconciliationItem(
    string EntityType,
    Guid ClientUuid,
    string? CanonicalId,
    string SyncState,
    string ReasonCode,
    string DescriptionArabic);

public sealed record ReconciliationReport(
    string SourceId,
    DateTimeOffset GeneratedAtUtc,
    DateTimeOffset? LastSyncedAtUtc,
    int TotalChecked,
    int SyncedCount,
    int PendingCount,
    int ProvisionalCount,
    int ConflictCount,
    IReadOnlyList<ReconciliationItem> Discrepancies)
{
    public bool IsClean => Discrepancies.Count == 0 && ConflictCount == 0;

    public string SummaryArabic => IsClean
        ? $"المطابقة مكتملة ({TotalChecked} سجل) ولا توجد فروقات أو تعارضات."
        : $"تم رصد {Discrepancies.Count} فرق مطابقة ({PendingCount} قيد المزامنة، {ProvisionalCount} مؤقت، {ConflictCount} تعارض حرج).";

    public string FreshnessNotice => LastSyncedAtUtc is DateTimeOffset synced
        ? $"آخر مزامنة معروفة: {synced.ToUniversalTime().ToString("yyyy-MM-dd HH:mm 'UTC'", CultureInfo.InvariantCulture)}"
        : "لا توجد مزامنة مؤكدة بعد — تقرير المطابقة يعكس الحالة المحلية فقط.";
}

public interface IReconciliationReportService
{
    Task<ReconciliationReport> BuildAsync(IReadOnlyList<ReportKind>? kinds = null, CancellationToken token = default);
}

/// <summary>
/// Builds offline-capable reconciliation reports strictly via IPC (IReportQueryService + ISyncServiceClient).
/// Highlights unsynced local rows, provisional identities, held references, and open critical conflicts.
/// </summary>
public sealed class ReconciliationReportService(
    IReportQueryService reports,
    ISyncServiceClient client,
    ILocalAuthService authentication,
    TimeProvider? timeProvider = null) : IReconciliationReportService
{
    private readonly IReportQueryService _reports = reports ?? throw new ArgumentNullException(nameof(reports));
    private readonly ISyncServiceClient _client = client ?? throw new ArgumentNullException(nameof(client));
    private readonly ILocalAuthService _authentication = authentication ?? throw new ArgumentNullException(nameof(authentication));
    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public async Task<ReconciliationReport> BuildAsync(IReadOnlyList<ReportKind>? kinds = null, CancellationToken token = default)
    {
        LocalSession session = _client.CurrentSession
            ?? throw new UnauthorizedAccessException("تتطلب تقارير المطابقة جلسة محلية صالحة.");

        IReadOnlyList<ReportKind> targetKinds = kinds is { Count: > 0 }
            ? kinds
            : DefaultKindsForSource(session.SourceId);

        List<ReconciliationItem> discrepancies = [];
        int totalChecked = 0;
        int syncedCount = 0;
        int pendingCount = 0;
        int provisionalCount = 0;
        int conflictCount = 0;
        DateTimeOffset? lastSynced = null;

        foreach (ReportKind kind in targetKinds)
        {
            token.ThrowIfCancellationRequested();
            ReportResult report = await _reports.RunAsync(kind, token: token).ConfigureAwait(false);
            totalChecked += report.TotalCount;

            if (report.LastSyncedAtUtc is DateTimeOffset pulled && (lastSynced is null || pulled > lastSynced))
            {
                lastSynced = pulled;
            }

            foreach (ReportRow row in report.Rows)
            {
                if (row.SyncState == SyncStateCodes.Conflict)
                {
                    conflictCount++;
                    discrepancies.Add(new ReconciliationItem(
                        row.EntityType,
                        row.ClientUuid,
                        row.CanonicalId,
                        row.SyncState,
                        "critical_conflict",
                        "تعارض حرج يتطلب مراجعة مدير النظام."));
                }
                else if (row.IsPending)
                {
                    pendingCount++;
                    discrepancies.Add(new ReconciliationItem(
                        row.EntityType,
                        row.ClientUuid,
                        row.CanonicalId,
                        row.SyncState,
                        row.SyncState == SyncStateCodes.Held ? "held_reference" : "pending_sync",
                        row.SyncState == SyncStateCodes.Held
                            ? "سجل محتجز بانتظار اكتمال مرجع خارجي."
                            : "سجل محلي بانتظار المزامنة مع السيرفر."));
                }
                else if (row.IsProvisional)
                {
                    provisionalCount++;
                    discrepancies.Add(new ReconciliationItem(
                        row.EntityType,
                        row.ClientUuid,
                        row.CanonicalId,
                        row.SyncState,
                        "provisional_identity",
                        "سجل دون معرّف معتمد (CanonicalId) بعد."));
                }
                else
                {
                    syncedCount++;
                }
            }
        }

        if (_authentication.HasPermission(LocalPermissions.ResolveConflicts))
        {
            ConflictListResponse openConflicts = await _client.GetConflictsAsync(token).ConfigureAwait(false);
            foreach (ConflictReviewData conflict in openConflicts.Items.Where(c => c.SourceId == session.SourceId && c.Status == "PendingReview"))
            {
                if (!discrepancies.Any(d => d.ClientUuid == conflict.ClientUuid && d.ReasonCode == "critical_conflict"))
                {
                    conflictCount++;
                    discrepancies.Add(new ReconciliationItem(
                        conflict.EntityType,
                        conflict.ClientUuid,
                        null,
                        SyncStateCodes.Conflict,
                        "open_conflict_queue",
                        $"تعارض مفتوح في قائمة المراجعة ({conflict.Fields.Count} حقل)."));
                }
            }
        }

        return new ReconciliationReport(
            session.SourceId,
            _clock.GetUtcNow(),
            lastSynced,
            totalChecked,
            syncedCount,
            pendingCount,
            provisionalCount,
            conflictCount,
            discrepancies);
    }

    private static ReportKind[] DefaultKindsForSource(string sourceId) =>
        sourceId.StartsWith("laravel:", StringComparison.Ordinal)
            ? [ReportKind.Registrations, ReportKind.Sponsorships]
            : [ReportKind.AidOperations, ReportKind.Expenses, ReportKind.Vouchers];
}
