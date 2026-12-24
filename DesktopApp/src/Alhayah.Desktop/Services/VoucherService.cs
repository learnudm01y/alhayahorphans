using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Utilities;

namespace Alhayah.Desktop.Services;

public interface IVoucherService
{
    bool CanRead { get; }
    bool CanSave { get; }
    VoucherIssueDraft NewDraft(VoucherSequenceBlock? optionalBlock = null);
    Task<VoucherRecord> OpenAsync(Guid voucherId, CancellationToken token = default);
    Task<IReadOnlyList<VoucherRecord>> SearchAsync(string query, CancellationToken token = default);
    Task<IReadOnlyList<VoucherBeneficiaryLookup>> BeneficiaryLookupsAsync(CancellationToken token = default);
    VoucherSubmission PrepareIssue(VoucherIssueDraft draft);
    Task<VoucherOperationResult> IssueAsync(VoucherSubmission submission, CancellationToken token = default);
    Task<VoucherOperationResult> RecordDeliveryAsync(VoucherRecord voucher, string recipientName, string? notes = null, CancellationToken token = default);
    Task<VoucherOperationResult> RedeemAsync(VoucherRecord voucher, string? redemptionReference = null, CancellationToken token = default);
    Task<EntityStateResponse> ReadStateAsync(string entityType, Guid clientUuid, CancellationToken token = default);
    QrCodeMatrix GenerateQr(Guid voucherId);
}

public sealed class VoucherService(
    VoucherRepository repository,
    IQrCodeService qrCodeService,
    ILocalAuthService authentication,
    IAuditService audit,
    IAppLogger logger) : IVoucherService
{
    public bool CanRead => authentication.HasPermission(LocalPermissions.Read) && authentication.HasPermission(LocalPermissions.Query);
    public bool CanSave => authentication.HasPermission(LocalPermissions.Save) && CanRead;

    public VoucherIssueDraft NewDraft(VoucherSequenceBlock? optionalBlock = null)
    {
        Guard(CanRead);
        return repository.NewDraft(optionalBlock);
    }

    public Task<VoucherRecord> OpenAsync(Guid voucherId, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.OpenAsync(voucherId, token);
    }

    public async Task<IReadOnlyList<VoucherRecord>> SearchAsync(string query, CancellationToken token = default)
    {
        Guard(CanRead);
        IReadOnlyList<VoucherRecord> records = await repository.SearchAsync(query, token).ConfigureAwait(false);
        _ = logger.TryLog(AppLogEvent.VoucherRead);
        return records;
    }

    public Task<IReadOnlyList<VoucherBeneficiaryLookup>> BeneficiaryLookupsAsync(CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.BeneficiaryLookupsAsync(token);
    }

    public VoucherSubmission PrepareIssue(VoucherIssueDraft draft)
    {
        Guard(CanSave);
        return repository.PrepareIssue(draft);
    }

    public Task<EntityStateResponse> ReadStateAsync(string entityType, Guid clientUuid, CancellationToken token = default)
    {
        Guard(CanRead);
        return repository.ReadStateAsync(entityType, clientUuid, token);
    }

    public QrCodeMatrix GenerateQr(Guid voucherId) => qrCodeService.Encode(qrCodeService.BuildVoucherPayload(voucherId));

    public async Task<VoucherOperationResult> IssueAsync(VoucherSubmission submission, CancellationToken token = default)
    {
        RepositoryEntity committed;
        try
        {
            Guard(CanSave);
            committed = await repository.SaveAsync(submission, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.VoucherRejected);
            string code = SponsorshipService.Code(exception);
            return new VoucherOperationResult(false, null, null, null, SponsorshipService.Describe(exception), code,
                RetrySameOperation: code is "timeout" or "storage_unavailable" or "invalid_response" or "cancelled" or "internal_error");
        }

        _ = logger.TryLog(AppLogEvent.VoucherIssued);
        EntityStateResponse? state = await TryReadStateAsync(VoucherEntityTypes.Voucher, committed.ClientUuid, token).ConfigureAwait(false);
        await TryAuditAsync(submission, committed, state?.SyncState ?? "unknown", token).ConfigureAwait(false);

        if (!HasSameSession(submission.SessionId))
        {
            return new VoucherOperationResult(false, null, null, null,
                "تغيرت الجلسة بعد إصدار القسيمة؛ أعد فتح السجل من الجلسة المخوّلة.", "permission_denied");
        }

        VoucherRecord record = new(committed, state);
        string message = state?.SyncState switch
        {
            SyncStateCodes.Held => "تم حفظ القسيمة محليًا مع حزمة الطباعة، والإرسال محتجز حتى تُحل هوية المستفيد.",
            SyncStateCodes.Queued => "تم إصدار القسيمة وحفظ حزمة الطباعة محليًا في قائمة الإرسال؛ لم يؤكد الخادم بعد.",
            SyncStateCodes.Sent => "تم إصدار القسيمة محليًا وتأكيد إرسالها.",
            _ => "تم إصدار القسيمة وحفظ حزمة الطباعة محليًا دون اتصال."
        };
        return new VoucherOperationResult(true, record, committed, state, message,
            IsProvisional: state?.SyncState != SyncStateCodes.Sent);
    }

    public async Task<VoucherOperationResult> RecordDeliveryAsync(
        VoucherRecord voucher,
        string recipientName,
        string? notes = null,
        CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(voucher);
        VoucherSubmission submission;
        RepositoryEntity committed;
        try
        {
            Guard(CanSave);
            if (voucher.IsDelivered)
            {
                return new VoucherOperationResult(false, voucher, voucher.Delivery, null,
                    "تم تسجيل تسليم هذه القسيمة مسبقًا.", "already_delivered");
            }

            submission = repository.PrepareDelivery(voucher, recipientName, notes);
            committed = await repository.SaveAsync(submission, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.VoucherRejected);
            string code = SponsorshipService.Code(exception);
            return new VoucherOperationResult(false, voucher, null, null, SponsorshipService.Describe(exception), code,
                RetrySameOperation: code is "timeout" or "storage_unavailable" or "invalid_response" or "cancelled" or "internal_error");
        }

        _ = logger.TryLog(AppLogEvent.VoucherDelivered);
        EntityStateResponse? state = await TryReadStateAsync(VoucherEntityTypes.VoucherDelivery, committed.ClientUuid, token).ConfigureAwait(false);
        await TryAuditAsync(submission, committed, state?.SyncState ?? "unknown", token).ConfigureAwait(false);

        VoucherRecord updated = voucher with { Delivery = committed };
        string message = state?.SyncState == SyncStateCodes.Held
            ? "تم تسجيل التسليم محليًا، ومحتجز حتى تأكيد هوية القسيمة."
            : "تم تسجيل تسليم القسيمة محليًا.";
        return new VoucherOperationResult(true, updated, committed, state, message,
            IsProvisional: state?.SyncState != SyncStateCodes.Sent);
    }

    public async Task<VoucherOperationResult> RedeemAsync(
        VoucherRecord voucher,
        string? redemptionReference = null,
        CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(voucher);
        VoucherSubmission submission;
        RepositoryEntity committed;
        try
        {
            Guard(CanSave);
            VoucherRecord latest = await repository.OpenAsync(voucher.VoucherId, token).ConfigureAwait(false);
            if (latest.IsRedemptionConflict)
            {
                return new VoucherOperationResult(false, latest, latest.Redemption, latest.RedemptionState,
                    "القسيمة محتجزة في تعارض استرداد مالي حرج وتحتاج مراجعة المدير.",
                    "redemption_conflict", IsConflict: true);
            }

            if (latest.HasRedemption)
            {
                return new VoucherOperationResult(false, latest, latest.Redemption, latest.RedemptionState,
                    "تم استرداد هذه القسيمة مسبقًا ولا يُسمح باسترداد مكرر.",
                    "already_redeemed_locally", IsProvisional: latest.IsRedemptionProvisional);
            }

            submission = repository.PrepareRedemption(latest, redemptionReference);
            committed = await repository.SaveAsync(submission, token).ConfigureAwait(false);
            voucher = latest;
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.VoucherRejected);
            string code = SponsorshipService.Code(exception);
            return new VoucherOperationResult(false, voucher, null, null, SponsorshipService.Describe(exception), code,
                RetrySameOperation: code is "timeout" or "storage_unavailable" or "invalid_response" or "cancelled" or "internal_error");
        }

        _ = logger.TryLog(AppLogEvent.VoucherRedeemed);
        EntityStateResponse? state = await TryReadStateAsync(VoucherEntityTypes.VoucherRedemption, committed.ClientUuid, token).ConfigureAwait(false);
        await TryAuditAsync(submission, committed, state?.SyncState ?? "unknown", token).ConfigureAwait(false);

        VoucherRecord updated = voucher with { Redemption = committed, RedemptionState = state };
        if (state?.SyncState == SyncStateCodes.Conflict)
        {
            return new VoucherOperationResult(true, updated, committed, state,
                "تعارض مالي حرج في الاسترداد: تكرر الاسترداد على جهاز آخر وتم احتجازه لمراجعة المدير بدلاً من التأكيد المكرر.",
                "redemption_conflict", IsProvisional: false, IsConflict: true);
        }

        bool isProvisional = state?.SyncState != SyncStateCodes.Sent;
        string message = isProvisional
            ? "تم تسجيل الاسترداد محليًا بحالة مؤقتة (provisional) بانتظار المزامنة والتحقق النهائي."
            : "تم تأكيد استرداد القسيمة بعد المزامنة.";
        return new VoucherOperationResult(true, updated, committed, state, message, IsProvisional: isProvisional);
    }

    private async Task<EntityStateResponse?> TryReadStateAsync(string entityType, Guid clientUuid, CancellationToken token)
    {
        try
        {
            return await ReadStateAsync(entityType, clientUuid, token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.VoucherStateUnavailable);
            return null;
        }
    }

    private async Task TryAuditAsync(VoucherSubmission submission, RepositoryEntity committed, string syncState, CancellationToken token)
    {
        LocalSession? session = authentication.CurrentSession;
        if (session is null || session.SessionId != submission.SessionId || !authentication.HasPermission(LocalPermissions.WriteAudit))
        {
            return;
        }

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
                state = syncState
            }), token).ConfigureAwait(false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            _ = logger.TryLog(AppLogEvent.VoucherAuditUnavailable);
        }
    }

    private bool HasSameSession(Guid sessionId) =>
        authentication.CurrentSession is { } session && session.SessionId == sessionId && CanRead;

    private static void Guard(bool allowed)
    {
        if (!allowed)
        {
            throw new UnauthorizedAccessException();
        }
    }
}
