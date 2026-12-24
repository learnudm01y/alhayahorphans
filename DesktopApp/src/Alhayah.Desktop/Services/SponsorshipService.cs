using System.IO;
using System.Globalization;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Utilities;

namespace Alhayah.Desktop.Services;

public interface ISponsorshipService
{
    bool CanRead { get; }
    bool CanSave { get; }
    bool IsCurrentEdit(SponsorshipEdit edit);
    SponsorshipEdit NewEdit();
    Task<SponsorshipEdit> OpenAsync(Guid clientUuid, CancellationToken token = default);
    Task<IReadOnlyList<SponsorshipRecord>> SearchAsync(string query, CancellationToken token = default);
    Task<IReadOnlyList<SponsorshipLookup>> LookupsAsync(string field, CancellationToken token = default);
    SponsorshipSubmission? Prepare(SponsorshipEdit edit);
    Task<SponsorshipSaveResult> SaveAsync(SponsorshipSubmission submission, CancellationToken token = default);
    Task<EntityStateResponse> ReadStateAsync(Guid clientUuid, CancellationToken token = default);
    Task<SponsorshipFinancialProjection> ReadFinancialsAsync(Guid clientUuid, CancellationToken token = default);
}

public sealed class SponsorshipService(
    SponsorshipRepository repository, ILocalAuthService authentication, IAuditService audit, IAppLogger logger) : ISponsorshipService
{
    public bool CanRead => authentication.HasPermission(LocalPermissions.Read) && authentication.HasPermission(LocalPermissions.Query);
    public bool CanSave => authentication.HasPermission(LocalPermissions.Save) && CanRead;
    public bool IsCurrentEdit(SponsorshipEdit edit) => CanRead && authentication.CurrentSession is { } session &&
        session.SessionId == edit.SessionId && session.SourceId == edit.SourceId && session.DeviceId == edit.DeviceId;

    public SponsorshipEdit NewEdit() { Guard(CanRead); return repository.NewEdit(); }
    public Task<SponsorshipEdit> OpenAsync(Guid clientUuid, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.OpenAsync(clientUuid, token);
    }

    public async Task<IReadOnlyList<SponsorshipRecord>> SearchAsync(string query, CancellationToken token = default)
    {
        Guard(CanRead);
        IReadOnlyList<SponsorshipRecord> records = await repository.SearchAsync(query, token).ConfigureAwait(false);
        _ = logger.TryLog(AppLogEvent.SponsorshipRead);
        return records;
    }

    public Task<IReadOnlyList<SponsorshipLookup>> LookupsAsync(string field, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.LookupsAsync(field, token);
    }

    public SponsorshipSubmission? Prepare(SponsorshipEdit edit)
    {
        Guard(CanSave);
        return repository.Prepare(edit);
    }

    public Task<EntityStateResponse> ReadStateAsync(Guid clientUuid, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.ReadStateAsync(clientUuid, token);
    }

    public async Task<SponsorshipFinancialProjection> ReadFinancialsAsync(Guid clientUuid, CancellationToken token = default)
    {
        Guard(CanRead);
        EntityStateResponse state = await repository.ReadStateAsync(clientUuid, token).ConfigureAwait(false);
        if (string.IsNullOrWhiteSpace(state.RowVersion))
        {
            throw new InvalidDataException("لم تُتح نسخة السجل المحلية؛ لا تُعرض المستحقات دونها.");
        }

        IReadOnlyList<RepositoryEntity>? entitlements = await repository.ReadEntitlementsAsync(clientUuid, token)
            .ConfigureAwait(false);
        if (entitlements is null)
        {
            return SponsorshipFinancialProjection.Unavailable;
        }

        Dictionary<(string Status, string CurrencyCode), decimal> grouped = [];
        int unreadableCount = 0;
        foreach (RepositoryEntity entitlement in entitlements)
        {
            if (!TryReadEntitlementAmount(
                    entitlement.PayloadJson,
                    out bool storesMoney,
                    out string status,
                    out string currencyCode,
                    out decimal amount))
            {
                unreadableCount++;
                continue;
            }

            if (!storesMoney)
            {
                continue;
            }

            grouped[(status, currencyCode)] = grouped.GetValueOrDefault((status, currencyCode)) + amount;
        }

        SponsorshipFinancialTotal[] totals =
        [
            .. grouped
                .OrderBy(item => item.Key.Status, StringComparer.Ordinal)
                .ThenBy(item => item.Key.CurrencyCode, StringComparer.Ordinal)
                .Select(item => new SponsorshipFinancialTotal(item.Key.Status, item.Key.CurrencyCode, item.Value))
        ];
        string reasonCode = unreadableCount > 0
            ? "partial_entitlement_amounts"
            : totals.Length > 0
                ? "stored_entitlement_amounts"
                : "no_stored_entitlement_amounts";
        return new SponsorshipFinancialProjection(true, totals, reasonCode, unreadableCount,
            ReadStateCaveats(state));
    }

    /// <summary>
    /// Turns the state read that gates the projection into stated limits on the numbers. The codes describe only
    /// what the record's own state says: a reference that is blocked or deleted, a reference whose identity is
    /// still unresolved, a conflict awaiting review, and any local work the server has not confirmed. A record
    /// already sent carries no caveat.
    /// </summary>
    private static IReadOnlyList<string> ReadStateCaveats(EntityStateResponse state)
    {
        List<string> caveats = [];
        if (state.IdentityState == IdentityStateCodes.BlockedDeleted)
        {
            caveats.Add("blocked_deleted_reference");
        }

        if (state.IdentityState == IdentityStateCodes.PendingReference)
        {
            caveats.Add("pending_reference");
        }

        if (state.SyncState == SyncStateCodes.Conflict)
        {
            caveats.Add("conflicted_local_work");
        }

        if (state.SyncState is SyncStateCodes.Held or SyncStateCodes.Deferred or SyncStateCodes.Queued
            or SyncStateCodes.CommittedLocal or SyncStateCodes.NotFound)
        {
            caveats.Add("unconfirmed_local_work");
        }

        return caveats;
    }

    /// <summary>
    /// Reads one entitlement row for the projection. An entitlement that stores a quantity instead of money is
    /// not an error and contributes nothing; a row whose money, status or currency cannot be classified is
    /// reported so the caller can state that its totals are incomplete. Status and currency are folded to one
    /// case so "ILS" and "ils" cannot produce two totals for the same money.
    /// </summary>
    private static bool TryReadEntitlementAmount(
        string payloadJson,
        out bool storesMoney,
        out string status,
        out string currencyCode,
        out decimal amount)
    {
        storesMoney = true;
        status = string.Empty;
        currencyCode = string.Empty;
        amount = 0m;
        try
        {
            JsonObject payload = JsonNode.Parse(payloadJson)!.AsObject();
            if (!payload.TryGetPropertyValue(EntitlementPayload.Amount, out JsonNode? amountNode) ||
                amountNode is null)
            {
                storesMoney = false;
                return true;
            }

            if (!TryReadDecimal(amountNode, out amount))
            {
                return false;
            }

            status = ReadRequiredText(payload[EntitlementPayload.Status]).ToLowerInvariant();
            currencyCode = ReadRequiredText(payload[EntitlementPayload.CurrencyCode]).ToUpperInvariant();
            return status.Length > 0 && currencyCode.Length > 0;
        }
        catch (Exception exception) when (exception is JsonException or InvalidOperationException)
        {
            return false;
        }
    }

    public async Task<SponsorshipSaveResult> SaveAsync(SponsorshipSubmission submission, CancellationToken token = default)
    {
        RepositoryEntity committed;
        try
        {
            Guard(CanSave);
            committed = await repository.SaveAsync(submission, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.SponsorshipRejected);
            string code = Code(exception);
            return new SponsorshipSaveResult(false, null, null, Describe(exception), code,
                code is "timeout" or "storage_unavailable" or "invalid_response" or "cancelled" or "internal_error");
        }

        _ = logger.TryLog(AppLogEvent.SponsorshipSaved);
        EntityStateResponse? state = null;
        try { state = await repository.ReadStateAsync(committed.ClientUuid, token).ConfigureAwait(false); }
        catch (Exception exception) when (IsExpected(exception)) { _ = logger.TryLog(AppLogEvent.SponsorshipStateUnavailable); }
        LocalSession? session = authentication.CurrentSession;
        if (session is not null && session.SessionId == submission.SessionId && authentication.HasPermission(LocalPermissions.WriteAudit))
        {
            try
            {
                await audit.RecordAsync(new AuditEventContext
                {
                    OperationId = submission.Request.Envelope.OperationId, OfflineUserId = session.UserId,
                    DeviceId = session.DeviceId, SourceId = session.SourceId, ManifestVersion = session.ManifestVersion,
                    PermissionUsed = LocalPermissions.WriteAudit, OccurredAtUtc = submission.Request.Envelope.OccurredAtUtc,
                    Result = AuditResult.Committed
                }, JsonSerializer.Serialize(new { entityType = EntityTypes.Sponsorship, clientUuid = committed.ClientUuid, state = state?.SyncState ?? "unknown" }), token)
                    .ConfigureAwait(false);
            }
            catch (Exception exception) when (IsExpected(exception)) { _ = logger.TryLog(AppLogEvent.SponsorshipAuditUnavailable); }
        }
        session = authentication.CurrentSession;
        if (session is null || session.SessionId != submission.SessionId || !CanRead)
            return new SponsorshipSaveResult(false, null, null, "تغيرت الجلسة بعد إرسال الطلب؛ أعد فتح السجل من الجلسة المخوّلة.", "permission_denied");
        string message = state?.SyncState switch
        {
            SyncStateCodes.Conflict => "تم الحفظ المحلي، ويوجد تعارض يحتاج مراجعة المدير؛ لم يُعتمد ماليًا.",
            SyncStateCodes.Held => "تم الحفظ المحلي، والإجراء محتجز للمراجعة.",
            SyncStateCodes.Deferred => "تم الحفظ المحلي، والإرسال مؤجل لإعادة المحاولة الخلفية.",
            SyncStateCodes.Queued => "تم الحفظ المحلي في قائمة الإرسال؛ لم يؤكد الخادم بعد.",
            SyncStateCodes.Sent => "تم الحفظ المحلي؛ حالة الخدمة تشير إلى تأكيد الإرسال.",
            _ => "تم الحفظ المحلي؛ حالة المزامنة غير معروفة الآن."
        };
        return new SponsorshipSaveResult(true, committed, state, message);
    }

    private static bool TryReadDecimal(JsonNode? node, out decimal amount)
    {
        if (node is JsonValue value)
        {
            if (value.TryGetValue<decimal>(out amount))
            {
                return true;
            }

            if (value.TryGetValue<string>(out string? text) &&
                decimal.TryParse(text, NumberStyles.Number, CultureInfo.InvariantCulture, out amount))
            {
                return true;
            }
        }

        amount = 0;
        return false;
    }

    private static string ReadRequiredText(JsonNode? node) =>
        node is JsonValue value && value.TryGetValue<string>(out string? text)
            ? text?.Trim() ?? string.Empty
            : string.Empty;

    internal static bool IsExpected(Exception exception) => exception is
        UnauthorizedAccessException or KeyNotFoundException or SyncServiceException or TimeoutException or InvalidDataException or IOException or
        ArgumentException or InvalidOperationException or JsonException or OperationCanceledException;

    internal static string Code(Exception exception) => exception switch
    {
        SyncServiceException service => service.ErrorCode,
        UnauthorizedAccessException => "permission_denied",
        TimeoutException => "timeout",
        InvalidDataException or JsonException => "invalid_response",
        IOException => "storage_unavailable",
        OperationCanceledException => "cancelled",
        KeyNotFoundException => "not_found",
        _ => "invalid_request"
    };

    internal static string Describe(Exception exception) => Code(exception) switch
    {
        "permission_denied" or "unauthorized" => "الجلسة الحالية لا تسمح بهذا الإجراء.",
        "version_mismatch" => "توجد نسخة أحدث؛ لم تُكتب تعديلاتك فوقها. أعد فتح السجل قبل التحرير.",
        "conflict_pending" => "السجل محتجز لمراجعة التعارض؛ لم يُعرض تأكيد حفظ.",
        "timeout" or "cancelled" => "لم يصل تأكيد الحفظ؛ أعد محاولة الطلب نفسه دون تغيير بياناته.",
        "operation_id_reused" => "معرّف العملية مستخدم بطلب مختلف؛ لم يتم الحفظ.",
        "not_found" => "السجل غير موجود محليًا.",
        "storage_unavailable" => "تعذّر الوصول لخدمة الجهاز؛ لم يصل تأكيد الحفظ.",
        "invalid_response" => "استجابة خدمة الجهاز غير مكتملة؛ لم يصل تأكيد صالح.",
        _ => "لم تؤكد خدمة الجهاز الإجراء؛ لم يتم عرض نجاح."
    };

    private static void Guard(bool allowed)
    {
        if (!allowed) throw new UnauthorizedAccessException();
    }
}
