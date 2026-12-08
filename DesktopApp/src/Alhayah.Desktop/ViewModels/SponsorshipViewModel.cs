using System.Collections.ObjectModel;
using System.Globalization;
using System.Windows.Input;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.ViewModels;

public sealed class SponsorshipViewModel : ViewModelBase
{
    private readonly ISponsorshipService _service;
    private SponsorshipEdit? _edit;
    private SponsorshipSubmission? _pending;
    private SponsorshipRecord? _selectedRecord;
    private string _searchQuery = string.Empty;
    private string _statusMessage = "بيانات محلية فقط؛ لا يلزم اتصال شبكي.";
    private string _stateText = "حالة المزامنة غير معروفة";
    private string _provenanceText = "المصدر غير معروف";
    private string _lastSyncText = "آخر استقبال ناجح للمصدر: غير معروف";
    private string _referencesText = "لم تُقرأ حالة المراجع";
    private string _financialText = "افتح كفالة لقراءة المبالغ المخزنة محلياً.";
    private bool _isBusy;
    private bool _requiresReopen;

    public SponsorshipViewModel(ISponsorshipService service)
    {
        _service = service;
        SearchCommand = new AsyncRelayCommand(SearchAsync, () => !IsBusy && _service.CanRead);
        OpenCommand = new AsyncRelayCommand(OpenAsync, () => !IsBusy && _pending is null && _service.CanRead && SelectedRecord is not null);
        NewCommand = new AsyncRelayCommand(NewAsync, () => !IsBusy && _pending is null && _service.CanRead);
        SaveCommand = new AsyncRelayCommand(SaveAsync, () => !IsBusy && !_requiresReopen && _service.CanSave && Edit is not null);
        RefreshStateCommand = new AsyncRelayCommand(RefreshStateAsync, () => !IsBusy && _service.CanRead && Edit?.IsExisting == true);
    }

    public ObservableCollection<SponsorshipRecord> Results { get; } = [];
    public ObservableCollection<SponsorshipFieldViewModel> Fields { get; } = [];
    public SponsorshipEdit? Edit { get => _edit; private set { SetProperty(ref _edit, value); OnPropertyChanged(nameof(RelationshipsText)); } }
    public SponsorshipRecord? SelectedRecord { get => _selectedRecord; set { SetProperty(ref _selectedRecord, value); CommandManager.InvalidateRequerySuggested(); } }
    public string SearchQuery { get => _searchQuery; set => SetProperty(ref _searchQuery, value); }
    public string StatusMessage { get => _statusMessage; private set => SetProperty(ref _statusMessage, value); }
    public string StateText { get => _stateText; private set => SetProperty(ref _stateText, value); }
    public string ProvenanceText { get => _provenanceText; private set => SetProperty(ref _provenanceText, value); }
    public string LastSyncText { get => _lastSyncText; private set => SetProperty(ref _lastSyncText, value); }
    public string ReferencesText { get => _referencesText; private set => SetProperty(ref _referencesText, value); }
    public string FinancialText { get => _financialText; private set => SetProperty(ref _financialText, value); }
    public string RelationshipsText => Edit?.Original is { } original && original.Text("sponsors").Length > 0
        ? "علاقات الكفلاء الواردة (للقراءة فقط): " + original.Text("sponsors")
        : "علاقات الكفلاء المتعددة ليست ضمن هذا المحرر؛ لا تُحذف ولا تُستبدل عند حفظ حقول الكفالة.";
    public bool IsBusy
    {
        get => _isBusy;
        private set { SetProperty(ref _isBusy, value); NotifyEditing(); }
    }
    public bool IsEditorEnabled => !IsBusy && _pending is null && !_requiresReopen && Edit is not null && _service.CanSave;
    public AsyncRelayCommand SearchCommand { get; }
    public AsyncRelayCommand OpenCommand { get; }
    public AsyncRelayCommand NewCommand { get; }
    public AsyncRelayCommand SaveCommand { get; }
    public AsyncRelayCommand RefreshStateCommand { get; }

    public async Task LoadAsync()
    {
        if (!_service.CanRead) { ClearSensitiveState(); StatusMessage = "سجّل الدخول محليًا بصلاحيات القراءة والاستعلام."; return; }
        if (Edit is not null && !_service.IsCurrentEdit(Edit)) ClearSensitiveState();
        if (Edit is null) await NewAsync();
        await SearchAsync();
    }

    private async Task NewAsync() => await ExecuteAsync(async () =>
    {
        _requiresReopen = false;
        await SetEditAsync(_service.NewEdit());
        SelectedRecord = null;
        DisplayState(null);
        FinancialText = "افتح كفالة لقراءة المبالغ المخزنة محلياً.";
        StatusMessage = "كفالة جديدة على الجهاز؛ الحفظ لا يعني اعتمادها في الخادم.";
    });

    private async Task SearchAsync() => await ExecuteAsync(async () =>
    {
        IReadOnlyList<SponsorshipRecord> records = await _service.SearchAsync(SearchQuery);
        Results.Clear();
        foreach (SponsorshipRecord record in records) Results.Add(record);
        StatusMessage = $"السجلات المحلية المطابقة: {records.Count}";
    });

    private async Task OpenAsync() => await ExecuteAsync(async () =>
    {
        if (SelectedRecord is null) return;
        SponsorshipEdit edit = await _service.OpenAsync(SelectedRecord.ClientUuid);
        await SetEditAsync(edit);
        _requiresReopen = false;
        DisplayState(edit.Original!.State);
        await ApplyFinancialsAsync(edit.ClientUuid);
        StatusMessage = "أُعيد فتح الكفالة من مخزن الجهاز.";
    });

    private async Task SaveAsync() => await ExecuteAsync(async () =>
    {
        if (Edit is null) return;
        if (_pending is null)
        {
            foreach (SponsorshipFieldViewModel field in Fields)
            {
                Edit.SetValue(field.Name, field.Value);
                if (field.LookupChanged) Edit.SetLookup(field.Name, field.SelectedLookup);
            }
            _pending = _service.Prepare(Edit);
            if (_pending is null) { StatusMessage = "لا توجد تغييرات؛ لم تُنشأ عملية إرسال."; return; }
        }
        NotifyEditing();
        StatusMessage = "بانتظار تأكيد الحفظ المحلي…";
        SponsorshipSaveResult result = await _service.SaveAsync(_pending);
        StatusMessage = result.Message;
        if (!result.Committed)
        {
            if (!result.RetrySameOperation) _pending = null;
            if (result.ErrorCode is "unauthorized" or "permission_denied") ClearSensitiveState();
            return;
        }
        _pending = null;
        _requiresReopen = true;
        SelectedRecord = new SponsorshipRecord(result.Record!, result.State);
        DisplayState(result.State);
        try
        {
            await SetEditAsync(await _service.OpenAsync(result.Record!.ClientUuid));
            _requiresReopen = false;
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = "تم الحفظ المحلي؛ أعد فتح السجل لتحميل نسخة تحرير آمنة.";
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized") ClearSensitiveState();
        }
    });

    private async Task RefreshStateAsync() => await ExecuteAsync(async () =>
    {
        if (Edit is null) return;
        DisplayState(await _service.ReadStateAsync(Edit.ClientUuid));
        await ApplyFinancialsAsync(Edit.ClientUuid);
        StatusMessage = "تمت قراءة الحالة المحلية فقط؛ لم يُطلب اتصال بالخادم.";
    });

    /// <summary>
    /// Reads the stored entitlement amounts for the record that is open in the editor. A failed read may never
    /// discard that editor or present itself as a zero balance: only a lost session clears state, and any other
    /// failure is stated as unreadable so the operator does not treat the record as having no amounts.
    /// </summary>
    private async Task ApplyFinancialsAsync(Guid clientUuid)
    {
        try
        {
            FinancialText = (await _service.ReadFinancialsAsync(clientUuid)).Message;
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized")
            {
                ClearSensitiveState();
                throw;
            }

            FinancialText = SponsorshipFinancialProjection.ReadFailure.Message;
        }
    }

    private async Task SetEditAsync(SponsorshipEdit edit)
    {
        List<SponsorshipFieldViewModel> fields = [];
        foreach (SponsorshipField definition in SponsorshipField.All)
        {
            SponsorshipFieldViewModel field = new(definition, edit.GetValue(definition.Name));
            if (field.IsLookup)
            {
                try
                {
                    IReadOnlyList<SponsorshipLookup> options = await _service.LookupsAsync(definition.Name);
                    foreach (SponsorshipLookup option in options) field.Options.Add(option);
                    EntityStateReference? reference = edit.Original?.State?.References.FirstOrDefault(r => r.FieldName == definition.Name);
                    field.InitializeSelection(options.FirstOrDefault(option =>
                        reference?.TargetClientUuid == option.ClientUuid ||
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
        foreach (SponsorshipFieldViewModel field in fields) Fields.Add(field);
        NotifyEditing();
    }

    private void DisplayState(EntityStateResponse? state)
    {
        StateText = state is null ? "حالة المزامنة غير معروفة" : state.SyncState switch
        {
            SyncStateCodes.Queued => "في قائمة الإرسال (حفظ محلي فقط)",
            SyncStateCodes.Held => "محتجز للمراجعة",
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
        ReferencesText = state is null ? "حالة المراجع غير معروفة" :
            $"الهوية: {state.IdentityState} | " + string.Join("، ", state.References.Select(r => $"{r.FieldName}: {r.State}"));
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
        try { await action(); }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = exception is ArgumentException ? "تحقق من الحقول والتواريخ والمراجع المحلية؛ لم يتم إرسال تعديل." : SponsorshipService.Describe(exception);
            if (SponsorshipService.Code(exception) is "permission_denied" or "unauthorized" || !_service.CanRead) ClearSensitiveState();
        }
        finally { IsBusy = false; }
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
        FinancialText = "افتح كفالة لقراءة المبالغ المخزنة محلياً.";
        NotifyEditing();
    }

    private void NotifyEditing()
    {
        OnPropertyChanged(nameof(IsEditorEnabled));
        CommandManager.InvalidateRequerySuggested();
    }
}

public sealed class SponsorshipFieldViewModel : ViewModelBase
{
    private string _value;
    private SponsorshipLookup? _selectedLookup;
    private string _lookupMessage = "اختيار مرجع يغيّر هذا الحقل فقط؛ الأسماء لا تحدد أرقام الحالات.";
    public SponsorshipFieldViewModel(SponsorshipField definition, string value)
    {
        Definition = definition;
        _value = value;
        ClearLookupCommand = new RelayCommand(() => { LookupChanged = true; SelectedLookup = null; });
    }
    public SponsorshipField Definition { get; }
    public string Name => Definition.Name;
    public string Label => Definition.Label;
    public bool IsLookup => Definition.Kind == SponsorshipFieldKind.Lookup;
    public bool IsText => !IsLookup;
    public string Value { get => _value; set => SetProperty(ref _value, value); }
    public ObservableCollection<SponsorshipLookup> Options { get; } = [];
    public string LookupMessage { get => _lookupMessage; set => SetProperty(ref _lookupMessage, value); }
    public bool LookupChanged { get; private set; }
    public SponsorshipLookup? SelectedLookup
    {
        get => _selectedLookup;
        set { if (SetProperty(ref _selectedLookup, value)) LookupChanged = true; }
    }
    public RelayCommand ClearLookupCommand { get; }
    public void InitializeSelection(SponsorshipLookup? value) { _selectedLookup = value; LookupChanged = false; }
}
