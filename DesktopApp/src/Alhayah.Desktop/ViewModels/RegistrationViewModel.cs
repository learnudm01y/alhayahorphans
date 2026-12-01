using System.Collections.ObjectModel;
using System.Globalization;
using System.IO;
using System.Windows.Input;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.ViewModels;

public enum RegistrationTarget
{
    Family,
    Orphan
}

/// <summary>
/// Drives registration through the sync-service IPC seam only. A success message is shown only after the
/// service reports the local commit, and every identity/sync label is read back from that service.
/// </summary>
public sealed class RegistrationViewModel : ViewModelBase
{
    private readonly IRegistrationService _registration;
    private readonly Func<string?> _filePicker;

    private RegistrationTarget _target = RegistrationTarget.Family;
    private string _searchQuery = string.Empty;
    private string _reopenIdentifier = string.Empty;
    private string _statusMessage = "ابدأ بالبحث أو أنشئ سجلًا جديدًا دون اتصال.";
    private bool _isBusy;
    private FamilyRecord? _selectedFamily;
    private OrphanRecord? _selectedOrphan;
    private string _identityText = "لم يُحدَّد سجل";
    private string _syncText = "لا توجد حالة محفوظة";
    private string _provenanceText = "لا توجد بيانات مصدر";
    private string _referenceText = "لا توجد مراجع معلّقة";
    private string _attachmentText = "لا مرفقات محفوظة";
    private AttachmentRecord? _selectedAttachment;
    private AttachmentDraft? _rejectedAttachment;

    public RegistrationViewModel(
        IRegistrationService registration,
        Func<string?>? filePicker = null)
    {
        _registration = registration ?? throw new ArgumentNullException(nameof(registration));
        _filePicker = filePicker ?? SelectFileThroughDialog;
        Family = new FamilyEditorViewModel();
        Orphan = new OrphanEditorViewModel();
        SearchCommand = new AsyncRelayCommand(SearchAsync, () => !IsBusy && CanSearch);
        ReopenCommand = new AsyncRelayCommand(ReopenAsync, () => !IsBusy && CanSearch);
        NewRecordCommand = new RelayCommand(StartNewRecord);
        SaveRecordCommand = new AsyncRelayCommand(SaveRecordAsync, () => !IsBusy && CanSave);
        DeleteRecordCommand = new AsyncRelayCommand(DeleteRecordAsync, () => !IsBusy && CanSave && HasSelection);
        RefreshStateCommand = new AsyncRelayCommand(RefreshStateAsync, () => !IsBusy && CanSearch && HasSelection);
        AddAttachmentCommand = new AsyncRelayCommand(AddAttachmentAsync, () => !IsBusy && CanSave && HasSelection);
        OpenAttachmentCommand = new AsyncRelayCommand(OpenAttachmentAsync, () => !IsBusy && CanSearch && SelectedAttachment is not null);
        RetryAttachmentsCommand = new AsyncRelayCommand(RetryAttachmentsAsync, () => !IsBusy && CanSearch && HasSelection);
    }

    public FamilyEditorViewModel Family { get; }

    public OrphanEditorViewModel Orphan { get; }

    public ObservableCollection<FamilyRecord> FamilyResults { get; } = [];

    public ObservableCollection<OrphanRecord> OrphanResults { get; } = [];

    public ObservableCollection<AttachmentRecord> Attachments { get; } = [];

    public IReadOnlyList<RegistrationOption> GenderOptions { get; } =
    [
        new RegistrationOption(1, "ذكر"),
        new RegistrationOption(2, "أنثى")
    ];

    public AsyncRelayCommand SearchCommand { get; }

    public AsyncRelayCommand ReopenCommand { get; }

    public RelayCommand NewRecordCommand { get; }

    public AsyncRelayCommand SaveRecordCommand { get; }

    public AsyncRelayCommand DeleteRecordCommand { get; }

    public AsyncRelayCommand RefreshStateCommand { get; }

    public AsyncRelayCommand AddAttachmentCommand { get; }

    public AsyncRelayCommand OpenAttachmentCommand { get; }

    public AsyncRelayCommand RetryAttachmentsCommand { get; }

    public bool IsBusy
    {
        get => _isBusy;
        private set
        {
            if (!SetProperty(ref _isBusy, value))
            {
                return;
            }

            OnPropertyChanged(nameof(IsNotBusy));
            CommandManager.InvalidateRequerySuggested();
        }
    }

    public bool IsNotBusy => !IsBusy;

    public bool CanSearch => _registration.CanSearch;

    public bool CanSave => _registration.CanSave;

    public bool HasSelection => SelectedFamily is not null || SelectedOrphan is not null;

    public bool IsFamilyTarget
    {
        get => Target == RegistrationTarget.Family;
        set
        {
            if (value)
            {
                Target = RegistrationTarget.Family;
            }
        }
    }

    public bool IsOrphanTarget
    {
        get => Target == RegistrationTarget.Orphan;
        set
        {
            if (value)
            {
                Target = RegistrationTarget.Orphan;
            }
        }
    }

    public RegistrationTarget Target
    {
        get => _target;
        set
        {
            if (!SetProperty(ref _target, value))
            {
                return;
            }

            OnPropertyChanged(nameof(IsFamilyTarget));
            OnPropertyChanged(nameof(IsOrphanTarget));
            OnPropertyChanged(nameof(Title));
        }
    }

    public string Title => Target == RegistrationTarget.Family ? "تسجيل الأسر والمعيلين" : "تسجيل أفراد الأسر";

    public string SearchQuery
    {
        get => _searchQuery;
        set => SetProperty(ref _searchQuery, value);
    }

    public string ReopenIdentifier
    {
        get => _reopenIdentifier;
        set => SetProperty(ref _reopenIdentifier, value);
    }

    public string StatusMessage
    {
        get => _statusMessage;
        private set
        {
            if (SetProperty(ref _statusMessage, value))
            {
                OnPropertyChanged(nameof(HasStatus));
            }
        }
    }

    public bool HasStatus => !string.IsNullOrWhiteSpace(StatusMessage);

    public string IdentityText
    {
        get => _identityText;
        private set => SetProperty(ref _identityText, value);
    }

    public string SyncText
    {
        get => _syncText;
        private set => SetProperty(ref _syncText, value);
    }

    public string ProvenanceText
    {
        get => _provenanceText;
        private set => SetProperty(ref _provenanceText, value);
    }

    public string ReferenceText
    {
        get => _referenceText;
        private set => SetProperty(ref _referenceText, value);
    }

    public string AttachmentText
    {
        get => _attachmentText;
        private set => SetProperty(ref _attachmentText, value);
    }

    public FamilyRecord? SelectedFamily
    {
        get => _selectedFamily;
        set
        {
            if (!SetProperty(ref _selectedFamily, value))
            {
                return;
            }

            if (value is not null)
            {
                Target = RegistrationTarget.Family;
                Family.LoadFrom(value);
                LoadAttachments(value.ClientUuid, EntityTypes.Family);
            }

            OnPropertyChanged(nameof(HasSelection));
            CommandManager.InvalidateRequerySuggested();
        }
    }

    public OrphanRecord? SelectedOrphan
    {
        get => _selectedOrphan;
        set
        {
            if (!SetProperty(ref _selectedOrphan, value))
            {
                return;
            }

            if (value is not null)
            {
                Target = RegistrationTarget.Orphan;
                Orphan.LoadFrom(value);
                LoadAttachments(value.ClientUuid, EntityTypes.Orphan);
            }

            OnPropertyChanged(nameof(HasSelection));
            CommandManager.InvalidateRequerySuggested();
        }
    }

    public AttachmentRecord? SelectedAttachment
    {
        get => _selectedAttachment;
        set
        {
            if (SetProperty(ref _selectedAttachment, value))
            {
                CommandManager.InvalidateRequerySuggested();
            }
        }
    }

    public Task LoadAsync() => SearchAsync();

    private async Task SearchAsync()
    {
        IsBusy = true;
        try
        {
            if (Target == RegistrationTarget.Family)
            {
                IReadOnlyList<FamilyRecord> families = await _registration.SearchFamiliesAsync(SearchQuery, 50);
                Replace(FamilyResults, families);
                StatusMessage = families.Count == 0
                    ? "لا توجد ملفات أسر محفوظة على هذا الجهاز مطابقة للبحث."
                    : $"عُثر على {families.Count} ملف أسرة محفوظ محليًا.";
            }
            else
            {
                IReadOnlyList<OrphanRecord> orphans = await _registration.SearchOrphansAsync(SearchQuery, 50);
                Replace(OrphanResults, orphans);
                StatusMessage = orphans.Count == 0
                    ? "لا توجد سجلات مكفولين محفوظة على هذا الجهاز مطابقة للبحث."
                    : $"عُثر على {orphans.Count} سجل مكفول محفوظ محليًا.";
            }
        }
        catch (RegistrationUnavailableException exception)
        {
            StatusMessage = exception.Message;
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية البحث في السجلات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task ReopenAsync()
    {
        if (!Guid.TryParse(ReopenIdentifier?.Trim(), out Guid clientUuid))
        {
            StatusMessage = "أدخل معرّف السجل المحلي (Client UUID) لإعادة فتحه.";
            return;
        }

        IsBusy = true;
        try
        {
            if (Target == RegistrationTarget.Family)
            {
                FamilyRecord? family = await _registration.OpenFamilyAsync(clientUuid);
                if (family is null)
                {
                    StatusMessage = "لم يُعثر على ملف أسرة بهذا المعرّف المحلي.";
                    return;
                }

                SelectedFamily = family;
                StatusMessage = family.IsDeleted
                    ? "أُعيد فتح الملف المحذوف محليًا؛ هو قابل للمراجعة فقط."
                    : "أُعيد فتح ملف الأسرة من قاعدة الجهاز دون أي اتصال.";
                return;
            }

            OrphanRecord? orphan = await _registration.OpenOrphanAsync(clientUuid);
            if (orphan is null)
            {
                StatusMessage = "لم يُعثر على سجل مكفول بهذا المعرّف المحلي.";
                return;
            }

            SelectedOrphan = orphan;
            StatusMessage = orphan.IsDeleted
                ? "أُعيد فتح السجل المحذوف محليًا؛ هو قابل للمراجعة فقط."
                : "أُعيد فتح سجل المكفول من قاعدة الجهاز دون أي اتصال.";
        }
        catch (RegistrationUnavailableException exception)
        {
            StatusMessage = exception.Message;
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية فتح السجلات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private void StartNewRecord()
    {
        if (!CanSave)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية إنشاء سجلات.";
            return;
        }

        Attachments.Clear();
        SelectedAttachment = null;
        if (Target == RegistrationTarget.Family)
        {
            SelectedFamily = null;
            Family.Reset();
            ClearStateTexts("سجل جديد لم يُحفظ بعد");
            StatusMessage = "املأ بيانات ملف الأسرة ثم احفظه في قاعدة الجهاز.";
            return;
        }

        SelectedOrphan = null;
        Orphan.Reset();
        if (SelectedFamily is not null)
        {
            Orphan.FamilyClientUuid = SelectedFamily.ClientUuid;
            Orphan.FamilyLabel = SelectedFamily.FileIdNumber;
        }

        ClearStateTexts("سجل جديد لم يُحفظ بعد");
        StatusMessage = "اختر أسرة محفوظة ثم احفظ بيانات المكفول.";
    }

    private async Task SaveRecordAsync()
    {
        IsBusy = true;
        try
        {
            if (Target == RegistrationTarget.Family)
            {
                string? error = Family.Validate();
                if (error is not null)
                {
                    StatusMessage = error;
                    return;
                }

                RegistrationResult<FamilyRecord> result = await _registration.SaveFamilyAsync(Family.ToRecord());
                if (result.Saved && result.Record is not null)
                {
                    Family.ApplyCommit(result.Record);
                    SelectedFamily = result.Record;
                    Replace(FamilyResults, [result.Record]);
                }

                ApplyState(result.Saved, result.State, result.Message);
                return;
            }

            string? orphanError = Orphan.Validate();
            if (orphanError is not null)
            {
                StatusMessage = orphanError;
                return;
            }

            RegistrationResult<OrphanRecord> orphanResult = await _registration.SaveOrphanAsync(Orphan.ToRecord());
            if (orphanResult.Saved && orphanResult.Record is not null)
            {
                Orphan.ApplyCommit(orphanResult.Record);
                SelectedOrphan = orphanResult.Record;
                Replace(OrphanResults, [orphanResult.Record]);
            }

            ApplyState(orphanResult.Saved, orphanResult.State, orphanResult.Message);
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية حفظ السجلات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task DeleteRecordAsync()
    {
        if (!HasSelection)
        {
            StatusMessage = "اختر سجلًا محفوظًا قبل الحذف.";
            return;
        }

        IsBusy = true;
        try
        {
            if (SelectedFamily is not null)
            {
                RegistrationResult<FamilyRecord> result = await _registration.DeleteFamilyAsync(SelectedFamily);
                if (result.Saved && result.Record is not null)
                {
                    Family.ApplyCommit(result.Record);
                }

                ApplyState(result.Saved, result.State, result.Message);
                return;
            }

            RegistrationResult<OrphanRecord> orphanResult = await _registration.DeleteOrphanAsync(SelectedOrphan!);
            if (orphanResult.Saved && orphanResult.Record is not null)
            {
                Orphan.ApplyCommit(orphanResult.Record);
            }

            ApplyState(orphanResult.Saved, orphanResult.State, orphanResult.Message);
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية حذف السجلات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task RefreshStateAsync()
    {
        (string entityType, Guid clientUuid)? selection = CurrentSelection();
        if (selection is null)
        {
            StatusMessage = "اختر سجلًا محفوظًا قبل تحديث حالته.";
            return;
        }

        IsBusy = true;
        try
        {
            RecordState? state = await _registration.ReadStateAsync(selection.Value.EntityType, selection.Value.ClientUuid);
            if (state is null)
            {
                SyncText = "تعذّر قراءة حالة السجل من خدمة الجهاز";
                StatusMessage = "لم تُرجع خدمة الجهاز حالة للسجل؛ لم يُستنتج أي نجاح.";
                return;
            }

            ApplyState(true, state, StateReadMessage(state));
            LoadAttachments(selection.Value.ClientUuid, selection.Value.EntityType);
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية قراءة حالة السجلات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task AddAttachmentAsync()
    {
        (string EntityType, Guid ClientUuid)? selection = CurrentSelection();
        if (selection is null)
        {
            StatusMessage = "احفظ السجل قبل إضافة المرفقات.";
            return;
        }

        string? path = _filePicker();
        if (string.IsNullOrWhiteSpace(path))
        {
            StatusMessage = "لم يُختر أي ملف؛ لم تُضف مرفقات.";
            return;
        }

        if (!File.Exists(path))
        {
            StatusMessage = "الملف المختار لم يعد موجودًا على الجهاز.";
            return;
        }

        IsBusy = true;
        try
        {
            AttachmentDraft draft = _rejectedAttachment is AttachmentDraft previous &&
                previous.OwnerClientUuid == selection.Value.ClientUuid &&
                string.Equals(previous.LocalSourcePath, path, StringComparison.OrdinalIgnoreCase)
                ? previous
                : new AttachmentDraft
                {
                    AttachmentClientUuid = Guid.NewGuid(),
                    OwnerClientUuid = selection.Value.ClientUuid,
                    OwnerEntityType = selection.Value.EntityType,
                    ReferenceKind = selection.Value.EntityType == EntityTypes.Family ? "data" : "person",
                    LocalSourcePath = path,
                    MimeType = GuessMimeType(path),
                    FileSize = new FileInfo(path).Length
                };
            RegistrationResult<AttachmentRecord> result = await _registration.StageAttachmentAsync(draft);
            if (result.Saved && result.Record is not null)
            {
                Guid stagedClientUuid = result.Record.ClientUuid;
                _rejectedAttachment = null;
                await LoadAttachmentsAsync(selection.Value.ClientUuid, selection.Value.EntityType);
                SelectedAttachment = Attachments.FirstOrDefault(item => item.ClientUuid == stagedClientUuid);
            }
            else
            {
                _rejectedAttachment = draft;
            }

            StatusMessage = result.Message;
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية حفظ المرفقات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task OpenAttachmentAsync()
    {
        AttachmentRecord? attachment = SelectedAttachment;
        if (attachment is null)
        {
            StatusMessage = "اختر مرفقًا محفوظًا لفتحه.";
            return;
        }

        IsBusy = true;
        try
        {
            RegistrationResult<string> result = await _registration.OpenAttachmentAsync(attachment, CopyToUserTempAndDescribe);
            StatusMessage = result.Saved
                ? $"تم فتح نسخة محلية مؤقتة من المرفق في: {result.Record}"
                : result.Message;
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية قراءة المرفقات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private async Task RetryAttachmentsAsync()
    {
        (string EntityType, Guid ClientUuid)? selection = CurrentSelection();
        if (selection is null)
        {
            StatusMessage = "اختر سجلًا محفوظًا قبل إعادة محاولة المرفقات.";
            return;
        }

        IsBusy = true;
        try
        {
            IReadOnlyList<AttachmentRecord> current = await _registration
                .ListAttachmentsAsync(selection.Value.EntityType, selection.Value.ClientUuid);
            Replace(Attachments, current);
            SelectedAttachment = current.FirstOrDefault();
            RecordState? state = await _registration.ReadStateAsync(selection.Value.EntityType, selection.Value.ClientUuid);
            if (current.Count == 0)
            {
                AttachmentText = "لا مرفقات محفوظة";
                StatusMessage = "لا مرفقات محفوظة لهذا السجل.";
                return;
            }

            int awaiting = current.Count(item => string.IsNullOrWhiteSpace(item.CanonicalAttachmentId));
            AttachmentText = DescribeAttachments(current.Count, awaiting, state);
            StatusMessage = awaiting == 0
                ? "أُعيدت قراءة المرفقات؛ جميعها مرتبطة بمعرّف الخادم."
                : $"أُعيدت قراءة المرفقات؛ {awaiting} ما زالت بانتظار معرّف الخادم وستُرسل تلقائيًا بعد وصوله.";
        }
        catch (RegistrationUnavailableException exception)
        {
            StatusMessage = exception.Message;
        }
        catch (UnauthorizedAccessException)
        {
            StatusMessage = "الحساب المحلي الحالي لا يملك صلاحية قراءة المرفقات.";
        }
        finally
        {
            IsBusy = false;
        }
    }

    private void LoadAttachments(Guid ownerClientUuid, string ownerEntityType)
    {
        _ = LoadAttachmentsAsync(ownerClientUuid, ownerEntityType);
    }

    private async Task LoadAttachmentsAsync(Guid ownerClientUuid, string ownerEntityType)
    {
        try
        {
            IReadOnlyList<AttachmentRecord> attachments = await _registration
                .ListAttachmentsAsync(ownerEntityType, ownerClientUuid);
            Replace(Attachments, attachments);
            SelectedAttachment = attachments.FirstOrDefault();
            int awaiting = attachments.Count(item => string.IsNullOrWhiteSpace(item.CanonicalAttachmentId));
            AttachmentText = attachments.Count == 0
                ? "لا مرفقات محفوظة"
                : DescribeAttachments(attachments.Count, awaiting, null);
        }
        catch (Exception exception) when (exception is RegistrationUnavailableException or UnauthorizedAccessException)
        {
            Attachments.Clear();
            AttachmentText = "تعذّر قراءة المرفقات من خدمة الجهاز";
        }
    }

    private void ApplyState(bool saved, RecordState? state, string message)
    {
        StatusMessage = message;
        if (state is null)
        {
            if (!saved)
            {
                ClearStateTexts("لم تُحفظ أي تغييرات");
            }

            return;
        }

        IdentityText = state.IdentityState switch
        {
            IdentityStateCodes.Ready => "المعرّف المحلي مرتبط بمعرّف الخادم",
            IdentityStateCodes.PendingReference => "المعرّف المحلي محفوظ، والمرجع بانتظار معرّف الخادم",
            IdentityStateCodes.BlockedDeleted => "المرجع مربوط بسجل محذوف؛ يتطلب قرار المدير",
            _ => "لا يوجد معرّف خادم لهذا السجل"
        };
        SyncText = state.SyncState switch
        {
            SyncStateCodes.Queued => "الإجراء في قائمة الإرسال إلى الخادم",
            SyncStateCodes.Held => "الإجراء معلّق حتى قرار المدير",
            SyncStateCodes.Deferred => "الإرسال مؤجّل وسيُعاد تلقائيًا",
            SyncStateCodes.Sent => "أكّد الخادم استلام الإجراء",
            SyncStateCodes.Conflict => "يوجد تعارض يحتاج مراجعة المدير",
            SyncStateCodes.CommittedLocal => "محفوظ في قاعدة الجهاز فقط",
            SyncStateCodes.NotFound => "لا يوجد إجراء محفوظ لهذا السجل",
            _ => "حالة غير معروفة"
        };
        ProvenanceText =
            $"المصدر: {ShortLabel(state.SourceId, "غير مسجَّل")} • الجهاز: {ShortLabel(state.OriginDeviceId, "غير مسجَّل")} • " +
            $"أنشئ: {FormatUtc(state.CreatedAtUtc)} • آخر تحديث: {FormatUtc(state.UpdatedAtUtc)}" +
            (state.DeletedAtUtc is null ? string.Empty : $" • حُذف: {FormatUtc(state.DeletedAtUtc)}");
        ReferenceText = state.References.Count == 0
            ? "لا توجد مراجع معلّقة"
            : string.Join(
                " • ",
                state.References.Select(reference => $"{reference.FieldName}: {ReferenceLabel(reference.State)}"));
    }

    private static string StateReadMessage(RecordState state) =>
        state.HasConflict || state.SyncState == SyncStateCodes.Conflict
            ? "يوجد تعارض في هذا السجل يحتاج مراجعة المدير."
            : "حالة السجل مقروءة من قاعدة الجهاز.";

    private void ClearStateTexts(string syncText)
    {
        IdentityText = "لم يُحدَّد سجل";
        SyncText = syncText;
        ProvenanceText = "لا توجد بيانات مصدر";
        ReferenceText = "لا توجد مراجع معلّقة";
    }

    private (string EntityType, Guid ClientUuid)? CurrentSelection() => Target switch
    {
        RegistrationTarget.Family when SelectedFamily is not null => (EntityTypes.Family, SelectedFamily.ClientUuid),
        RegistrationTarget.Orphan when SelectedOrphan is not null => (EntityTypes.Orphan, SelectedOrphan.ClientUuid),
        _ => null
    };

    private static string DescribeAttachments(int total, int awaiting, RecordState? state)
    {
        if (state is not null && state.Attachments.Total > 0)
        {
            return
                $"{state.Attachments.Total} مرفق • مُرسلة {state.Attachments.Sent} • في القائمة {state.Attachments.Queued} • " +
                $"معلّقة {state.Attachments.Held}" +
                (state.Attachments.AwaitingOwnerCanonicalId > 0
                    ? $" • بانتظار معرّف الخادم {state.Attachments.AwaitingOwnerCanonicalId}"
                    : string.Empty);
        }

        return awaiting == 0
            ? $"{total} مرفق • جميعها مرتبطة بمعرّف الخادم"
            : $"{total} مرفق • {awaiting} بانتظار معرّف الخادم";
    }

    private static void Replace<TItem>(ObservableCollection<TItem> target, IEnumerable<TItem> items)
    {
        TItem[] next = [.. items];
        target.Clear();
        foreach (TItem item in next)
        {
            target.Add(item);
        }
    }

    private static string ReferenceLabel(string state) => state switch
    {
        IdentityStateCodes.Ready => "مرتبط",
        IdentityStateCodes.PendingReference => "بانتظار معرّف الخادم",
        IdentityStateCodes.BlockedDeleted => "مرجع محذوف",
        _ => "غير معروف"
    };

    private static string ShortLabel(string value, string fallback)
    {
        if (string.IsNullOrWhiteSpace(value))
        {
            return fallback;
        }

        return value.Length <= 24 ? value : value[^24..];
    }

    private static string FormatUtc(DateTimeOffset? value) =>
        value is null ? "غير متوفر" : value.Value.ToLocalTime().ToString("yyyy-MM-dd HH:mm", CultureInfo.InvariantCulture);

    private static string GuessMimeType(string path) => Path.GetExtension(path).ToLowerInvariant() switch
    {
        ".jpg" or ".jpeg" => "image/jpeg",
        ".png" => "image/png",
        ".gif" => "image/gif",
        ".webp" => "image/webp",
        ".pdf" => "application/pdf",
        ".doc" or ".docx" => "application/msword",
        ".xls" or ".xlsx" => "application/vnd.ms-excel",
        ".txt" => "text/plain",
        _ => "application/octet-stream"
    };

    private static string CopyToUserTempAndDescribe(OpenedAttachmentPreview preview)
    {
        string directory = Path.Combine(Path.GetTempPath(), "Alhayah", "Preview");
        Directory.CreateDirectory(directory);
        string target = Path.Combine(directory, preview.FileName);
        File.Copy(preview.LocalPath, target, overwrite: true);
        return target;
    }

    private static string? SelectFileThroughDialog()
    {
        Microsoft.Win32.OpenFileDialog dialog = new()
        {
            Filter = "الملفات المدعومة (*.jpg;*.jpeg;*.png;*.gif;*.webp;*.pdf;*.doc;*.docx;*.xls;*.xlsx;*.txt)|" +
                     "*.jpg;*.jpeg;*.png;*.gif;*.webp;*.pdf;*.doc;*.docx;*.xls;*.xlsx;*.txt|جميع الملفات (*.*)|*.*",
            CheckFileExists = true,
            Multiselect = false
        };
        return dialog.ShowDialog() == true ? dialog.FileName : null;
    }
}
