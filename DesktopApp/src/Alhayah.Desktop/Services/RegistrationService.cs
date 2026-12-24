using System.IO;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Utilities;

namespace Alhayah.Desktop.Services;

public interface IRegistrationService
{
    bool IsAuthenticated { get; }

    bool CanSearch { get; }

    bool CanSave { get; }

    Task<IReadOnlyList<FamilyRecord>> SearchFamiliesAsync(string query, int limit, CancellationToken cancellationToken = default);

    Task<IReadOnlyList<OrphanRecord>> SearchOrphansAsync(string query, int limit, CancellationToken cancellationToken = default);

    Task<IReadOnlyList<OrphanRecord>> ListFamilyOrphansAsync(Guid familyClientUuid, CancellationToken cancellationToken = default);

    Task<FamilyRecord?> OpenFamilyAsync(Guid clientUuid, CancellationToken cancellationToken = default);

    Task<OrphanRecord?> OpenOrphanAsync(Guid clientUuid, CancellationToken cancellationToken = default);

    Task<RegistrationResult<FamilyRecord>> SaveFamilyAsync(FamilyRecord draft, CancellationToken cancellationToken = default);

    Task<RegistrationResult<OrphanRecord>> SaveOrphanAsync(OrphanRecord draft, CancellationToken cancellationToken = default);

    Task<RegistrationResult<FamilyRecord>> DeleteFamilyAsync(FamilyRecord record, CancellationToken cancellationToken = default);

    Task<RegistrationResult<OrphanRecord>> DeleteOrphanAsync(OrphanRecord record, CancellationToken cancellationToken = default);

    Task<IReadOnlyList<AttachmentRecord>> ListAttachmentsAsync(
        string ownerEntityType,
        Guid ownerClientUuid,
        CancellationToken cancellationToken = default);

    Task<RegistrationResult<AttachmentRecord>> StageAttachmentAsync(
        AttachmentDraft draft,
        CancellationToken cancellationToken = default);

    Task<RegistrationResult<string>> OpenAttachmentAsync(
        AttachmentRecord attachment,
        Func<OpenedAttachmentPreview, string> previewHandler,
        CancellationToken cancellationToken = default);

    Task<RecordState?> ReadStateAsync(
        string entityType,
        Guid clientUuid,
        CancellationToken cancellationToken = default);
}

public sealed record OpenedAttachmentPreview(string LocalPath, string FileName, string MimeType, long FileSize);

public sealed class RegistrationService : IRegistrationService
{
    private const int AuditPayloadLimit = 4096;

    private readonly RegistrationRepository _repository;
    private readonly ILocalAuthService _authentication;
    private readonly IAuditService _audit;
    private readonly IAppLogger _logger;
    private readonly TimeProvider _timeProvider;

    public RegistrationService(
        RegistrationRepository repository,
        ILocalAuthService authentication,
        IAuditService audit,
        IAppLogger logger,
        TimeProvider? timeProvider = null)
    {
        _repository = repository ?? throw new ArgumentNullException(nameof(repository));
        _authentication = authentication ?? throw new ArgumentNullException(nameof(authentication));
        _audit = audit ?? throw new ArgumentNullException(nameof(audit));
        _logger = logger ?? throw new ArgumentNullException(nameof(logger));
        _timeProvider = timeProvider ?? TimeProvider.System;
    }

    public bool IsAuthenticated => _authentication.CurrentSession is not null;

    public bool CanSearch => _authentication.HasPermission(LocalPermissions.Search) &&
                             _authentication.HasPermission(LocalPermissions.Read);

    public bool CanSave => _authentication.HasPermission(LocalPermissions.Save);

    public async Task<IReadOnlyList<FamilyRecord>> SearchFamiliesAsync(
        string query,
        int limit,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            IReadOnlyList<FamilyRecord> results = await _repository.SearchFamiliesAsync(query, limit, cancellationToken)
                .ConfigureAwait(false);
            _ = _logger.TryLog(AppLogEvent.RegistrationSearchPerformed);
            return results;
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public async Task<IReadOnlyList<OrphanRecord>> SearchOrphansAsync(
        string query,
        int limit,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            IReadOnlyList<OrphanRecord> results = await _repository.SearchOrphansAsync(query, limit, cancellationToken)
                .ConfigureAwait(false);
            _ = _logger.TryLog(AppLogEvent.RegistrationSearchPerformed);
            return results;
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public async Task<IReadOnlyList<OrphanRecord>> ListFamilyOrphansAsync(
        Guid familyClientUuid,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            return await _repository.ListFamilyOrphansAsync(familyClientUuid, cancellationToken).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public async Task<FamilyRecord?> OpenFamilyAsync(Guid clientUuid, CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            return await _repository.ReadFamilyAsync(clientUuid, cancellationToken).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public async Task<OrphanRecord?> OpenOrphanAsync(Guid clientUuid, CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            return await _repository.ReadOrphanAsync(clientUuid, cancellationToken).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public Task<RegistrationResult<FamilyRecord>> SaveFamilyAsync(
        FamilyRecord draft,
        CancellationToken cancellationToken = default) =>
        SaveAsync(
            draft,
            EntityTypes.Family,
            _repository.SaveFamilyAsync,
            AppLogEvent.RegistrationRecordSaved,
            cancellationToken);

    public Task<RegistrationResult<OrphanRecord>> SaveOrphanAsync(
        OrphanRecord draft,
        CancellationToken cancellationToken = default) =>
        SaveAsync<OrphanRecord>(
            draft,
            EntityTypes.Orphan,
            SaveOrphanInternalAsync,
            AppLogEvent.RegistrationRecordSaved,
            cancellationToken);

    public Task<RegistrationResult<FamilyRecord>> DeleteFamilyAsync(
        FamilyRecord record,
        CancellationToken cancellationToken = default) =>
        SaveAsync(
            record,
            EntityTypes.Family,
            (record, token) => _repository.DeleteFamilyAsync(record.ClientUuid, record.RowVersion, token),
            AppLogEvent.RegistrationRecordDeleted,
            cancellationToken);

    public Task<RegistrationResult<OrphanRecord>> DeleteOrphanAsync(
        OrphanRecord record,
        CancellationToken cancellationToken = default) =>
        SaveAsync(
            record,
            EntityTypes.Orphan,
            (record, token) => _repository.DeleteOrphanAsync(record.ClientUuid, record.RowVersion, token),
            AppLogEvent.RegistrationRecordDeleted,
            cancellationToken);

    public async Task<IReadOnlyList<AttachmentRecord>> ListAttachmentsAsync(
        string ownerEntityType,
        Guid ownerClientUuid,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        try
        {
            return await _repository.ListAttachmentsAsync(ownerEntityType, ownerClientUuid, cancellationToken)
                .ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            throw new RegistrationUnavailableException(Describe(exception), exception);
        }
    }

    public async Task<RegistrationResult<AttachmentRecord>> StageAttachmentAsync(
        AttachmentDraft draft,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSave);
        ArgumentNullException.ThrowIfNull(draft);
        if (string.IsNullOrWhiteSpace(draft.LocalSourcePath))
        {
            return RegistrationResult<AttachmentRecord>.Rejected("لم يتم اختيار ملف للمرفق.", null);
        }

        AttachmentRecord requested = new()
        {
            ClientUuid = draft.AttachmentClientUuid == Guid.Empty ? Guid.NewGuid() : draft.AttachmentClientUuid,
            OwnerClientUuid = draft.OwnerClientUuid,
            OwnerEntityType = draft.OwnerEntityType,
            ReferenceKind = draft.ReferenceKind,
            FileName = Path.GetFileName(draft.LocalSourcePath),
            MimeType = draft.MimeType,
            FileSize = draft.FileSize
        };

        try
        {
            AttachmentRecord staged = await _repository
                .StageAttachmentAsync(requested, draft.LocalSourcePath, cancellationToken)
                .ConfigureAwait(false);
            RecordState? state = await TryReadStateAsync(EntityTypes.Attachment, staged.ClientUuid, cancellationToken)
                .ConfigureAwait(false);
            _ = _logger.TryLog(AppLogEvent.RegistrationAttachmentStaged);
            await WriteAuditAsync(EntityTypes.Attachment, staged.ClientUuid, "stage", staged.SyncState, cancellationToken)
                .ConfigureAwait(false);
            return state is null
                ? RegistrationResult<AttachmentRecord>.CommittedWithoutState(staged, AttachmentMessage(staged))
                : RegistrationResult<AttachmentRecord>.Committed(staged, state, AttachmentMessage(staged));
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            _ = _logger.TryLog(AppLogEvent.RegistrationRecordRejected);
            await WriteRejectionAsync(EntityTypes.Attachment, requested.ClientUuid, exception, cancellationToken)
                .ConfigureAwait(false);
            return RegistrationResult<AttachmentRecord>.Rejected(Describe(exception), ErrorCode(exception));
        }
    }

    public async Task<RegistrationResult<string>> OpenAttachmentAsync(
        AttachmentRecord attachment,
        Func<OpenedAttachmentPreview, string> previewHandler,
        CancellationToken cancellationToken = default)
    {
        Guard(CanSearch);
        ArgumentNullException.ThrowIfNull(attachment);
        ArgumentNullException.ThrowIfNull(previewHandler);
        try
        {
            OpenAttachmentResponse opened = await _repository
                .OpenAttachmentAsync(attachment.ClientUuid, cancellationToken)
                .ConfigureAwait(false);
            string previewDirectory;
            try
            {
                previewDirectory = previewHandler(new OpenedAttachmentPreview(
                    opened.StagedPath,
                    opened.OriginalFileName,
                    opened.MimeType,
                    opened.FileSize));
            }
            finally
            {
                await _repository.ReleaseAttachmentAsync(opened.StagedPath, CancellationToken.None)
                    .ConfigureAwait(false);
            }

            _ = _logger.TryLog(AppLogEvent.RegistrationStateRefreshed);
            return RegistrationResult<string>.CommittedWithoutState(
                previewDirectory,
                "تم فتح نسخة محلية مؤقتة من المرفق.");
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            _ = _logger.TryLog(AppLogEvent.RegistrationRecordRejected);
            return RegistrationResult<string>.Rejected(Describe(exception), ErrorCode(exception));
        }
    }

    public Task<RecordState?> ReadStateAsync(
        string entityType,
        Guid clientUuid,
        CancellationToken cancellationToken = default) =>
        TryReadStateAsync(entityType, clientUuid, cancellationToken);

    private async Task<OrphanRecord> SaveOrphanInternalAsync(OrphanRecord draft, CancellationToken cancellationToken)
    {
        FamilyRecord? family = draft.FamilyClientUuid == Guid.Empty
            ? null
            : await _repository.ReadFamilyAsync(draft.FamilyClientUuid, cancellationToken).ConfigureAwait(false);
        return await _repository.SaveOrphanAsync(draft, family?.CanonicalId, cancellationToken).ConfigureAwait(false);
    }

    private async Task<RegistrationResult<TRecord>> SaveAsync<TRecord>(
        TRecord draft,
        string entityType,
        Func<TRecord, CancellationToken, Task<TRecord>> persist,
        AppLogEvent successEvent,
        CancellationToken cancellationToken)
    {
        Guard(CanSave);
        ArgumentNullException.ThrowIfNull(draft);
        Guid clientUuid = ClientUuidOf(draft);
        try
        {
            TRecord saved = await persist(draft, cancellationToken).ConfigureAwait(false);
            Guid savedUuid = ClientUuidOf(saved);
            RecordState? state = await TryReadStateAsync(entityType, savedUuid, cancellationToken).ConfigureAwait(false);
            _ = _logger.TryLog(successEvent);
            await WriteAuditAsync(entityType, savedUuid, "save", state?.SyncState ?? SyncStateCodes.CommittedLocal, cancellationToken)
                .ConfigureAwait(false);
            if (state is null)
            {
                return RegistrationResult<TRecord>.CommittedWithoutState(
                    saved,
                    "تم الحفظ في قاعدة الجهاز، وحالة المزامنة غير متاحة الآن.");
            }

            return RegistrationResult<TRecord>.Committed(saved, state, SavedMessage(entityType, state));
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            _ = _logger.TryLog(AppLogEvent.RegistrationRecordRejected);
            await WriteRejectionAsync(entityType, clientUuid, exception, cancellationToken).ConfigureAwait(false);
            return RegistrationResult<TRecord>.Rejected(Describe(exception), ErrorCode(exception));
        }
    }

    private string SavedMessage(string entityType, RecordState state)
    {
        if (state.HasConflict || state.SyncState == SyncStateCodes.Conflict)
        {
            return "تم تسجيل التغيير في قاعدة الجهاز، والسجل تنتظر مراجعته بسبب تعارض.";
        }

        if (state.DeletedAtUtc is not null)
        {
            return "تم تسجيل الحذف المحلي، والسجل تُدار تعارضاته وفق قرار المدير.";
        }

        return state.SyncState switch
        {
            SyncStateCodes.Queued => "تم الحفظ في قاعدة الجهاز، والإجراء في قائمة الإرسال.",
            SyncStateCodes.Held => "تم الحفظ في قاعدة الجهاز، والإجراء معلّق حتى قرار المدير.",
            SyncStateCodes.Sent => "تم الحفظ في قاعدة الجهاز، وأكّد الخادم الإرسال.",
            SyncStateCodes.Deferred => "تم الحفظ في قاعدة الجهاز، وسيُعاد المحاولة تلقائيًا.",
            SyncStateCodes.NotFound => "لم تُرجع خدمة الجهاز حالة للسجل بعد الحفظ.",
            _ => entityType == EntityTypes.Attachment
                ? "تم حفظ المرفق في قاعدة الجهاز."
                : "تم الحفظ في قاعدة الجهاز."
        };
    }

    private static string AttachmentMessage(AttachmentRecord attachment) =>
        attachment.ReusedExistingContent
            ? "تم حفظ المرفق في المخزن المشفّر، وهو نسخة مطابقة لمرفق محفوظ مسبقًا."
            : "تم حفظ المرفق في المخزن المشفّر على الجهاز.";

    private async Task<RecordState?> TryReadStateAsync(
        string entityType,
        Guid clientUuid,
        CancellationToken cancellationToken)
    {
        try
        {
            return await _repository.GetStateAsync(entityType, clientUuid, cancellationToken).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            return null;
        }
    }

    private static void Guard(bool allowed)
    {
        if (!allowed)
        {
            throw new UnauthorizedAccessException("الحساب المحلي الحالي لا يملك صلاحية هذا الإجراء.");
        }
    }

    private static Guid ClientUuidOf<TRecord>(TRecord record) => record switch
    {
        FamilyRecord family => family.ClientUuid,
        OrphanRecord orphan => orphan.ClientUuid,
        AttachmentRecord attachment => attachment.ClientUuid,
        _ => throw new ArgumentException("The registration record must carry a client UUID.", nameof(record))
    };

    private Task WriteAuditAsync(
        string entityType,
        Guid clientUuid,
        string action,
        string syncState,
        CancellationToken cancellationToken) =>
        WriteAuditAsync(entityType, clientUuid, action, syncState, AuditResult.Committed, cancellationToken);

    private Task WriteRejectionAsync(
        string entityType,
        Guid clientUuid,
        Exception exception,
        CancellationToken cancellationToken) =>
        WriteAuditAsync(
            entityType,
            clientUuid,
            "save",
            ErrorCode(exception) ?? "failed",
            exception is UnauthorizedAccessException ? AuditResult.Rejected : AuditResult.Failed,
            cancellationToken);

    private async Task WriteAuditAsync(
        string entityType,
        Guid clientUuid,
        string action,
        string syncState,
        AuditResult result,
        CancellationToken cancellationToken)
    {
        LocalSession? session = _authentication.CurrentSession;
        if (session is null)
        {
            return;
        }

        string summary = string.Join(
            ',',
            entityType,
            clientUuid.ToString("N"),
            action,
            syncState,
            result.ToString());
        try
        {
            await _audit.RecordAsync(
                new AuditEventContext
                {
                    OperationId = clientUuid,
                    OfflineUserId = session.UserId,
                    DeviceId = session.DeviceId,
                    SourceId = session.SourceId,
                    PermissionUsed = LocalPermissions.WriteAudit,
                    ManifestVersion = session.ManifestVersion,
                    OccurredAtUtc = _timeProvider.GetUtcNow(),
                    Result = result
                },
                summary[..Math.Min(summary.Length, AuditPayloadLimit)],
                cancellationToken).ConfigureAwait(false);
        }
        catch (Exception exception) when (IsFlowException(exception))
        {
            // The device record is already committed; an unreadable audit trail must not fake a failure.
            _ = _logger.TryLog(AppLogEvent.RegistrationRecordRejected);
        }
    }

    private static bool IsFlowException(Exception exception) =>
        exception is UnauthorizedAccessException or KeyNotFoundException or SyncServiceException or
            TimeoutException or IOException or InvalidDataException or NotSupportedException or
            ArgumentException or InvalidOperationException or System.Text.Json.JsonException;

    private static string? ErrorCode(Exception exception) => exception switch
    {
        SyncServiceException serviceException => serviceException.ErrorCode,
        UnauthorizedAccessException => "permission_denied",
        KeyNotFoundException => "not_found",
        TimeoutException => "timeout",
        IOException => "storage_unavailable",
        _ => null
    };

    private static string Describe(Exception exception) => exception switch
    {
        UnauthorizedAccessException => "الحساب المحلي الحالي لا يملك صلاحية هذا الإجراء.",
        KeyNotFoundException => "لم يُعثر على السجل في قاعدة الجهاز.",
        TimeoutException => "انتهت مهلة الاستجابة من خدمة الجهاز، ولم يتم تأكيد الحفظ.",
        IOException => "تعذّر الوصول إلى مخزن الجهاز المشفّر.",
        InvalidDataException => "استجابة خدمة الجهاز غير صالحة، ولم يتم تأكيد الحفظ.",
        SyncServiceException serviceException => serviceException.ErrorCode switch
        {
            "version_mismatch" => "للأولوية نسخة أحدث من السجل؛ لم تُكتب التعديلات فوقها.",
            "operation_rejected" => "رفضت خدمة الجهاز هذا الإجراء على السجل الحالي.",
            "invalid_data" or "invalid_request" => "بيانات السجل غير مكتملة أو غير صالحة للحفظ.",
            "not_found" => "لم يُعثر على السجل في قاعدة الجهاز.",
            "unauthorized" or "permission_denied" => "الحساب المحلي الحالي لا يملك صلاحية هذا الإجراء.",
            "owner_not_found" => "لم يُعثر على سجل الأسرة الذي يُربط به المرفق.",
            "owner_deleted" => "سجل الأسرة المحذوف لا يقبل مرفقات جديدة.",
            "attachment_content_changed" => "معرّف المرفق محفوظ مسبقًا بملف مختلف؛ اختر معرّفًا جديدًا.",
            "attachment_size_unsupported" => "حجم الملف يتجاوز الحد المسموح للمرفقات على الجهاز.",
            "attachment_size_mismatch" => "حجم الملف لا يطابق الحجم المُعلَن؛ أعد اختيار الملف.",
            "source_missing" => "ملف المرفق لم يعد موجودًا على الجهاز.",
            "remote_source" => "المرفقات تُخزَّن من ملفات محلية فقط.",
            "storage_unavailable" => "تعذّر الوصول إلى مخزن الجهاز المشفّر.",
            "capacity_exceeded" => "بلغت نسخ المعاينة المحلية حدها؛ أعد المحاولة بعد قليل.",
            "timeout" => "انتهت مهلة الاستجابة من خدمة الجهاز، ولم يتم تأكيد الحفظ.",
            "conflict_pending" => "السجل تنتظر مراجعته بسبب تعارض.",
            _ => "لم تؤكد خدمة الجهاز الحفظ، ولم يُعرض أي نجاح."
        },
        _ => "لم تؤكد خدمة الجهاز الحفظ، ولم يُعرض أي نجاح."
    };
}

public sealed class RegistrationUnavailableException(string message, Exception innerException)
    : InvalidOperationException(message, innerException);
