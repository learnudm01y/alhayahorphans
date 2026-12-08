using System.Globalization;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Utilities;

namespace Alhayah.Desktop.Services;

public interface IAidExpenseService
{
    bool CanRead { get; }
    bool CanSave { get; }
    bool IsCurrentEdit(AidExpenseEdit edit);
    AidExpenseEdit NewEdit(AidExpenseKind kind);
    Task<AidExpenseEdit> OpenAsync(AidExpenseKind kind, Guid clientUuid, CancellationToken token = default);
    Task<IReadOnlyList<AidExpenseRecord>> SearchAsync(AidExpenseKind kind, string query, CancellationToken token = default);
    Task<IReadOnlyList<AidExpenseLookup>> LookupsAsync(string field, CancellationToken token = default);
    AidExpenseSubmission? Prepare(AidExpenseEdit edit);
    Task<AidExpenseSaveResult> SaveAsync(AidExpenseSubmission submission, CancellationToken token = default);
    Task<EntityStateResponse> ReadStateAsync(AidExpenseKind kind, Guid clientUuid, CancellationToken token = default);
    Task<AidExpenseSummary> ReadTotalsAsync(AidExpenseKind kind, CancellationToken token = default);
}

public sealed class AidExpenseService(
    AidExpenseRepository repository,
    ILocalAuthService authentication,
    IAuditService audit,
    IAppLogger logger) : IAidExpenseService
{
    public bool CanRead => authentication.HasPermission(LocalPermissions.Read) && authentication.HasPermission(LocalPermissions.Query);
    public bool CanSave => authentication.HasPermission(LocalPermissions.Save) && CanRead;

    public bool IsCurrentEdit(AidExpenseEdit edit) => CanRead && authentication.CurrentSession is { } session &&
        session.SessionId == edit.SessionId && session.SourceId == edit.SourceId && session.DeviceId == edit.DeviceId;

    public AidExpenseEdit NewEdit(AidExpenseKind kind)
    {
        Guard(CanRead);
        return repository.NewEdit(kind);
    }

    public Task<AidExpenseEdit> OpenAsync(AidExpenseKind kind, Guid clientUuid, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.OpenAsync(kind, clientUuid, token);
    }

    public async Task<IReadOnlyList<AidExpenseRecord>> SearchAsync(
        AidExpenseKind kind,
        string query,
        CancellationToken token = default)
    {
        Guard(CanRead);
        IReadOnlyList<AidExpenseRecord> records = await repository.SearchAsync(kind, query, token).ConfigureAwait(false);
        _ = logger.TryLog(AppLogEvent.AidExpenseRead);
        return records;
    }

    public Task<IReadOnlyList<AidExpenseLookup>> LookupsAsync(string field, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.LookupsAsync(field, token);
    }

    public AidExpenseSubmission? Prepare(AidExpenseEdit edit)
    {
        Guard(CanSave);
        return repository.Prepare(edit);
    }

    public Task<EntityStateResponse> ReadStateAsync(
        AidExpenseKind kind,
        Guid clientUuid,
        CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.ReadStateAsync(kind, clientUuid, token);
    }

    /// <summary>
    /// Sums only the amounts this device stores, per written currency. A row whose amount or currency cannot be
    /// read is counted as skipped, so an incomplete list is never presented as a complete total.
    /// </summary>
    public async Task<AidExpenseSummary> ReadTotalsAsync(AidExpenseKind kind, CancellationToken token = default)
    {
        Guard(CanRead);
        IReadOnlyList<AidExpenseRecord> records = await repository.SearchAsync(kind, string.Empty, token).ConfigureAwait(false);
        List<AidExpenseTotal> totals = [];
        int skipped = 0;
        foreach (AidExpenseRecord record in records)
        {
            if (!TryReadAmount(record.PayloadJson, out decimal amount, out string currencyCode))
            {
                skipped++;
                continue;
            }

            totals.Add(new AidExpenseTotal(currencyCode, amount));
        }

        string reasonCode = skipped > 0
            ? "partial_stored_amounts"
            : totals.Count > 0
                ? "stored_amounts"
                : "no_stored_amounts";
        return new AidExpenseSummary(totals, reasonCode, skipped);
    }

    private static bool TryReadAmount(string payloadJson, out decimal amount, out string currencyCode)
    {
        amount = 0m;
        currencyCode = string.Empty;
        try
        {
            JsonObject payload = JsonNode.Parse(payloadJson)!.AsObject();
            if (!payload.TryGetPropertyValue("amount", out JsonNode? amountNode) || amountNode is not JsonValue value ||
                !value.TryGetValue<decimal>(out amount))
            {
                return false;
            }

            currencyCode = payload["currencyCode"] is JsonValue currency && currency.TryGetValue<string>(out string? text)
                ? text?.Trim().ToUpperInvariant() ?? string.Empty
                : string.Empty;
            return currencyCode.Length > 0;
        }
        catch (Exception exception) when (exception is JsonException or InvalidOperationException)
        {
            return false;
        }
    }

    public async Task<AidExpenseSaveResult> SaveAsync(AidExpenseSubmission submission, CancellationToken token = default)
    {
        RepositoryEntity committed;
        try
        {
            Guard(CanSave);
            committed = await repository.SaveAsync(submission, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.AidExpenseRejected);
            string code = SponsorshipService.Code(exception);
            return new AidExpenseSaveResult(false, null, null, SponsorshipService.Describe(exception), code,
                code is "timeout" or "storage_unavailable" or "invalid_response" or "cancelled" or "internal_error");
        }

        _ = logger.TryLog(AppLogEvent.AidExpenseSaved);
        EntityStateResponse? state = null;
        try
        {
            state = await ReadStateAsync(KindOf(committed.EntityType), committed.ClientUuid, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.AidExpenseStateUnavailable);
        }

        LocalSession? session = authentication.CurrentSession;
        if (session is not null && session.SessionId == submission.SessionId &&
            authentication.HasPermission(LocalPermissions.WriteAudit))
        {
            try
            {
                await audit.RecordAsync(new AuditEventContext
                {
                    OperationId = submission.Request.Envelope.OperationId,
                    OfflineUserId = session.UserId,
                    DeviceId = session.DeviceId,
                    SourceId = session.SourceId,
                    ManifestVersion = session.ManifestVersion,
                    PermissionUsed = LocalPermissions.WriteAudit,
                    OccurredAtUtc = submission.Request.Envelope.OccurredAtUtc,
                    Result = AuditResult.Committed
                }, JsonSerializer.Serialize(new
                {
                    entityType = committed.EntityType,
                    clientUuid = committed.ClientUuid,
                    state = state?.SyncState ?? "unknown"
                }), token).ConfigureAwait(false);
            }
            catch (Exception exception) when (SponsorshipService.IsExpected(exception))
            {
                _ = logger.TryLog(AppLogEvent.AidExpenseAuditUnavailable);
            }
        }

        session = authentication.CurrentSession;
        if (session is null || session.SessionId != submission.SessionId || !CanRead)
        {
            return new AidExpenseSaveResult(false, null, null,
                "تغيرت الجلسة بعد إرسال الطلب؛ أعد فتح السجل من الجلسة المخوّلة.", "permission_denied");
        }

        string message = state?.SyncState switch
        {
            SyncStateCodes.Conflict => "تم الحفظ المحلي، ويوجد تعارض يحتاج مراجعة المدير؛ لم يُعتمد ماليًا.",
            SyncStateCodes.Held => "تم الحفظ المحلي، والإجراء محتجز حتى تُحل هوية المرجع.",
            SyncStateCodes.Deferred => "تم الحفظ المحلي، والإرسال مؤجل لإعادة المحاولة الخلفية.",
            SyncStateCodes.Queued => "تم الحفظ المحلي في قائمة الإرسال؛ لم يؤكد الخادم بعد.",
            SyncStateCodes.Sent => "تم الحفظ المحلي؛ حالة الخدمة تشير إلى تأكيد الإرسال.",
            _ => "تم الحفظ المحلي؛ حالة المزامنة غير معروفة الآن."
        };
        return new AidExpenseSaveResult(true, committed, state, message);
    }

    private static AidExpenseKind KindOf(string entityType) =>
        entityType == AidExpenseEntityTypes.AidOperation ? AidExpenseKind.Aid : AidExpenseKind.Expense;

    private static void Guard(bool allowed)
    {
        if (!allowed)
        {
            throw new UnauthorizedAccessException();
        }
    }
}
