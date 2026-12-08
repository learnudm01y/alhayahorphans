using System.Collections.ObjectModel;
using System.Globalization;
using System.Windows.Input;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.ViewModels;

public sealed class AidExpenseViewModel : ViewModelBase
{
    private readonly IAidExpenseService _service;
    private AidExpenseEdit? _edit;
    private AidExpenseSubmission? _pending;
    private AidExpenseRecord? _selectedRecord;
    private AidExpenseKind _kind = AidExpenseKind.Aid;
    private string _searchQuery = string.Empty;
    private string _statusMessage = "بيانات محلية فقط؛ لا يلزم اتصال شبكي.";
    private string _stateText = "حالة المزامنة غير معروفة";
    private string _provenanceText = "المصدر غير معروف";
    private string _lastSyncText = "آخر استقبال ناجح للمصدر: غير معروف";
    private string _referencesText = "لم تُقرأ حالة المراجع";
    private string _totalsText = "لم تُقرأ إجماليات المبالغ المخزنة.";
    private bool _isBusy;
    private bool _requiresReopen;

    public AidExpenseViewModel(IAidExpenseService service)
    {
        _service = service;
        SearchCommand = new AsyncRelayCommand(SearchAsync, () => !IsBusy && _service.CanRead);
        NewCommand = new AsyncRelayCommand(NewAsync, () => !IsBusy && _pending is null && _service.CanRead);
        OpenCommand = new AsyncRelayCommand(OpenAsync, () => !IsBusy && _pending is null && _service.CanRead && SelectedRecord is not null);
        SaveCommand = new AsyncRelayCommand(SaveAsync, () => !IsBusy && !_requiresReopen && _service.CanSave && Edit is { IsExisting: false });
        RefreshStateCommand = new AsyncRelayCommand(RefreshStateAsync, () => !IsBusy && _service.CanRead && Edit?.IsExisting == true);
        RefreshTotalsCommand = new AsyncRelayCommand(RefreshTotalsAsync, () => !IsBusy && _service.CanRead);
        SelectAidCommand = new AsyncRelayCommand(() => SelectKindAsync(AidExpenseKind.Aid), () => !IsBusy && _service.CanRead);
        SelectExpenseCommand = new AsyncRelayCommand(() => SelectKindAsync(AidExpenseKind.Expense), () => !IsBusy && _service.CanRead);
    }

    public ObservableCollection<AidExpenseRecord> Results { get; } = [];
    public ObservableCollection<AidExpenseFieldViewModel> Fields { get; } = [];
    public AidExpenseEdit? Edit { get => _edit; private set { SetProperty(ref _edit, value); OnPropertyChanged(nameof(RelationshipsText)); } }
    public AidExpenseRecord? SelectedRecord { get => _selectedRecord; set { SetProperty(ref _selectedRecord, value); CommandManager.InvalidateRequerySuggested(); } }
    public AidExpenseKind Kind { get => _kind; private set { if (SetProperty(ref _kind, value)) { OnPropertyChanged(nameof(IsAidKind)); OnPropertyChanged(nameof(IsExpenseKind)); } } }
    public bool IsAidKind => Kind == AidExpenseKind.Aid;
    public bool IsExpenseKind => Kind == AidExpenseKind.Expense;
    public string SearchQuery { get => _searchQuery; set => SetProperty(ref _searchQuery, value); }
    public string StatusMessage { get => _statusMessage; private set => SetProperty(ref _statusMessage, value); }
    public string StateText { get => _stateText; private set => SetProperty(ref _stateText, value); }
    public string ProvenanceText { get => _provenanceText; private set => SetProperty(ref _provenanceText, value); }
    public string LastSyncText { get => _lastSyncText; private set => SetProperty(ref _lastSyncText, value); }
    public string ReferencesText { get => _referencesText; private set => SetProperty(ref _referencesText, value); }
    public string TotalsText { get => _totalsText; private set => SetProperty(ref _totalsText, value); }
    public string RelationshipsText => Edit?.Original is { } original && original.Text("entitlementId").Length > 0
        ? "مرجع المستحق المسجّل (للقراءة فقط): " + original.Text("entitlementId")
        : "لا يوجد مرجع مستحق مسجّل على هذه العملية؛ تبقى العملية معلّقة حتى يُحل المرجع إن كان مطلوبًا.";
    public bool IsBusy
    {
        get => _isBusy;
        private set { SetProperty(ref _isBusy, value); NotifyEditing(); }
    }
    public bool IsEditorEnabled => !IsBusy && _pending is null && !_requiresReopen && Edit is { IsExisting: false } && _service.CanSave;
    public AsyncRelayCommand SearchCommand { get; }
    public AsyncRelayCommand NewCommand { get; }
    public AsyncRelayCommand OpenCommand { get; }
    public AsyncRelayCommand SaveCommand { get; }
    public AsyncRelayCommand RefreshStateCommand { get; }
    public AsyncRelayCommand RefreshTotalsCommand { get; }
    public AsyncRelayCommand SelectAidCommand { get; }
    public AsyncRelayCommand SelectExpenseCommand { get; }

    public async Task LoadAsync()
    {
        if (!_service.CanRead)
        {
            ClearSensitiveState();
            StatusMessage = "سجّل الدخول محليًا بصلاحيات القراءة والاستعلام.";
            return;
        }

        if (Edit is not null && !_service.IsCurrentEdit(Edit)) ClearSensitiveState();
        if (Edit is null) await NewAsync();
        await SearchAsync();
        await RefreshTotalsAsync();
    }

    private async Task SelectKindAsync(AidExpenseKind kind) => await ExecuteAsync(async () =>
    {
        if (kind == Kind) return;
        Kind = kind;
        _pending = null;
        _requiresReopen = false;
        SelectedRecord = null;
        Results.Clear();
        await NewCoreAsync();
        await SearchCoreAsync();
        await ApplyTotalsAsync();
    });

    private async Task NewAsync() => await ExecuteAsync(NewCoreAsync);

    private async Task NewCoreAsync()
    {
        _requiresReopen = false;
        await SetEditAsync(_service.NewEdit(Kind));
        SelectedRecord = null;
        DisplayState(null);
        StatusMessage = "عملية جديدة على الجهاز؛ الحفظ لا يعني اعتمادها في الخادم.";
    }

    private async Task SearchAsync() => await ExecuteAsync(SearchCoreAsync);

    private async Task SearchCoreAsync()
    {
        IReadOnlyList<AidExpenseRecord> records = await _service.SearchAsync(Kind, SearchQuery);
        Results.Clear();
        foreach (AidExpenseRecord record in records) Results.Add(record);
        StatusMessage = $"السجلات المحلية المطابقة: {records.Count}";
    }

    private async Task OpenAsync() => await ExecuteAsync(async () =>
    {
        if (SelectedRecord is null) return;
        AidExpenseEdit edit = await _service.OpenAsync(Kind, SelectedRecord.ClientUuid);
        await SetEditAsync(edit);
        _requiresReopen = false;
        DisplayState(edit.Original!.State);
        StatusMessage = "أُعيد فتح العملية من مخزن الجهاز؛ السجلات المحفوظة للقراءة فقط.";
    });

    private async Task SaveAsync() => await ExecuteAsync(async () =>
    {
        if (Edit is null) return;
        if (Edit.IsExisting)
        {
            StatusMessage = "الخادم المحلي يقبل الإنشاء فقط؛ لا يُرسل تعديل على عملية محفوظة.";
            return;
        }

        if (_pending is null)
        {
            foreach (AidExpenseFieldViewModel field in Fields)
            {
                Edit.SetValue(field.Name, field.Value);
                if (field.LookupChanged) Edit.SetLookup(field.Name, field.SelectedLookup);
            }

            _pending = _service.Prepare(Edit);
            if (_pending is null)
            {
                StatusMessage = "لا توجد تغييرات؛ لم تُنشأ عملية إرسال.";
                return;
            }
        }

        NotifyEditing();
        StatusMessage = "بانتظار تأكيد الحفظ المحلي…";
        AidExpenseSaveResult result = await _service.SaveAsync(_pending);
        StatusMessage = result.Message;
        if (!result.Committed)
        {
            if (!result.RetrySameOperation) _pending = null;
            if (result.ErrorCode is "unauthorized" or "permission_denied") ClearSensitiveState();
            return;
        }

        _pending = null;
        _requiresReopen = true;
        SelectedRecord = new AidExpenseRecord(result.Record!, result.State);
        DisplayState(result.State);
        await ApplyTotalsAsync();
        try
        {
            await SetEditAsync(await _service.OpenAsync(Kind, result.Record!.ClientUuid));
            _requiresReopen = false;
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = "تم الحفظ المحلي؛ أعد فتح السجل لتحميل نسخة آمنة.";
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized") ClearSensitiveState();
        }
    });

    private async Task RefreshStateAsync() => await ExecuteAsync(async () =>
    {
        if (Edit is null) return;
        DisplayState(await _service.ReadStateAsync(Kind, Edit.ClientUuid));
        StatusMessage = "تمت قراءة الحالة المحلية فقط؛ لم يُطلب اتصال بالخادم.";
    });

    private async Task RefreshTotalsAsync() => await ExecuteAsync(ApplyTotalsAsync);

    /// <summary>
    /// Reads the amounts this device already stores for the selected kind. A failed read may never discard the editor
    /// or present itself as a zero total: only a lost session clears state, and any other failure is stated as
    /// unreadable so the operator does not treat the list as having no amounts.
    /// </summary>
    private async Task ApplyTotalsAsync()
    {
        try
        {
            TotalsText = (await _service.ReadTotalsAsync(Kind)).Message;
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized")
            {
                ClearSensitiveState();
                throw;
            }

            TotalsText = AidExpenseSummary.ReadFailure.Message;
        }
    }

    private async Task SetEditAsync(AidExpenseEdit edit)
    {
        List<AidExpenseFieldViewModel> fields = [];
        foreach (AidExpenseField definition in edit.Fields)
        {
            AidExpenseFieldViewModel field = new(definition, edit.GetValue(definition.Name), edit.IsExisting);
            if (field.IsLookup)
            {
                try
                {
                    IReadOnlyList<AidExpenseLookup> options = await _service.LookupsAsync(definition.Name);
                    foreach (AidExpenseLookup option in options) field.Options.Add(option);
                    EntityStateReference? reference = edit.Original?.State?.References
                        .FirstOrDefault(item => item.FieldName == definition.Name);
                    field.InitializeSelection(options.FirstOrDefault(option =>
                        reference?.TargetClientUuid == option.ClientUuid ||
                        option.ClientUuid.ToString("D") == field.Value ||
                        (option.CanonicalId is not null && option.CanonicalId == field.Value)));
                }
                catch (Exception exception) when (SponsorshipService.IsExpected(exception) &&
                    SponsorshipService.Code(exception) is not ("permission_denied" or "unauthorized"))
                {
                    field.LookupMessage = "القائمة المحلية غير متاحة؛ القيمة الأصلية محفوظة دون تغيير.";
                }
            }

            fields.Add(field);
        }

        if (!_service.IsCurrentEdit(edit)) throw new UnauthorizedAccessException();
        Edit = edit;
        Fields.Clear();
        foreach (AidExpenseFieldViewModel field in fields) Fields.Add(field);
        NotifyEditing();
    }

    private void DisplayState(EntityStateResponse? state)
    {
        StateText = state is null ? "حالة المزامنة غير معروفة" : state.SyncState switch
        {
            SyncStateCodes.Queued => "في قائمة الإرسال (حفظ محلي فقط)",
            SyncStateCodes.Held => "محتجز حتى تُحل هوية المرجع",
            SyncStateCodes.Deferred => "مؤجل لإعادة المحاولة الخلفية",
            SyncStateCodes.Conflict => "تعارض: القرار للمدير، لا اعتماد تلقائي",
            SyncStateCodes.Sent => "الخدمة أكدت الإرسال",
            _ => "حالة المزامنة غير معروفة"
        };
        ProvenanceText = state?.Provenance is { } provenance
            ? $"المصدر: {provenance.SourceId} | الجهاز: {(provenance.DeviceId.Length == 0 ? "غير معروف" : provenance.DeviceId)} | السجل: {state.ClientUuid:D}"
            : "المصدر غير معروف";
        LastSyncText = "آخر استقبال ناجح للمصدر (ليس اعتماد هذا السجل): " +
            (state?.LastSuccessfulSourcePullAtUtc?.ToUniversalTime().ToString("u", CultureInfo.InvariantCulture) ?? "غير معروف");
        ReferencesText = state is null
            ? "حالة المراجع غير معروفة"
            : $"الهوية: {state.IdentityState} | " + string.Join("، ", state.References.Select(reference => $"{reference.FieldName}: {reference.State}"));
    }

    private async Task ExecuteAsync(Func<Task> action)
    {
        if (IsBusy) return;
        if (Edit is not null && !_service.IsCurrentEdit(Edit))
        {
            ClearSensitiveState();
            StatusMessage = "تغيرت الجلسة؛ أعد تحميل السجل من الجلسة المخوّلة.";
            return;
        }

        IsBusy = true;
        try
        {
            await action();
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = exception is ArgumentException
                ? "تحقق من الحقول والتواريخ والمراجع المحلية؛ لم يتم إرسال تعديل."
                : SponsorshipService.Describe(exception);
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized" || !_service.CanRead) ClearSensitiveState();
        }
        finally
        {
            IsBusy = false;
        }
    }

    private void ClearSensitiveState()
    {
        Edit = null;
        _pending = null;
        _requiresReopen = false;
        SelectedRecord = null;
        SearchQuery = string.Empty;
        Fields.Clear();
        Results.Clear();
        DisplayState(null);
        TotalsText = "لم تُقرأ إجماليات المبالغ المخزنة.";
        NotifyEditing();
    }

    private void NotifyEditing()
    {
        OnPropertyChanged(nameof(IsEditorEnabled));
        CommandManager.InvalidateRequerySuggested();
    }
}

public sealed class AidExpenseFieldViewModel : ViewModelBase
{
    private string _value;
    private AidExpenseLookup? _selectedLookup;
    private string _lookupMessage = "اختيار مرجع يغيّر هذا الحقل فقط؛ الأسماء لا تحدد أرقام الحالات.";

    public AidExpenseFieldViewModel(AidExpenseField definition, string value, bool isReadOnly)
    {
        Definition = definition;
        _value = value;
        IsReadOnly = isReadOnly;
        ClearLookupCommand = new RelayCommand(() => { LookupChanged = true; SelectedLookup = null; });
    }

    public AidExpenseField Definition { get; }
    public string Name => Definition.Name;
    public string Label => Definition.Label;
    public bool IsLookup => Definition.Kind == AidExpenseFieldKind.Lookup;
    public bool IsText => !IsLookup;
    public bool IsReadOnly { get; }
    public bool IsEditable => !IsReadOnly;
    public string Value { get => _value; set => SetProperty(ref _value, value); }
    public ObservableCollection<AidExpenseLookup> Options { get; } = [];
    public string LookupMessage { get => _lookupMessage; set => SetProperty(ref _lookupMessage, value); }
    public bool LookupChanged { get; private set; }
    public AidExpenseLookup? SelectedLookup
    {
        get => _selectedLookup;
        set { if (SetProperty(ref _selectedLookup, value)) LookupChanged = true; }
    }
    public RelayCommand ClearLookupCommand { get; }

    public void InitializeSelection(AidExpenseLookup? value)
    {
        _selectedLookup = value;
        LookupChanged = false;
        OnPropertyChanged(nameof(SelectedLookup));
    }
}
