using System.Collections.ObjectModel;
using System.Globalization;
using System.Windows.Media;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;

namespace Alhayah.Desktop.ViewModels;

public sealed class VoucherViewModel : ViewModelBase
{
    private readonly IVoucherService _service;
    private readonly IQrCodeService _qrCodeService;
    private VoucherIssueDraft? _draft;
    private VoucherSubmission? _pendingIssue;
    private VoucherRecord? _selectedVoucher;
    private VoucherBeneficiaryLookup? _selectedBeneficiary;
    private VoucherSequenceBlock? _optionalBlock;

    private string _searchQuery = string.Empty;
    private string _supplierIdText = string.Empty;
    private string _amountText = string.Empty;
    private string _currencyCode = "ILS";
    private string _beneficiaryName = string.Empty;
    private string _beneficiaryIdentityNumber = string.Empty;
    private string _beneficiaryPhone = string.Empty;
    private string _optionalDisplaySerial = string.Empty;
    private string _deliveryRecipient = string.Empty;
    private string _deliveryNotes = string.Empty;
    private string _redemptionReference = string.Empty;

    private string _activeVoucherId = string.Empty;
    private string _qrPayloadText = string.Empty;
    private ImageSource? _qrPreviewImage;
    private string _printBundleSummary = "حزمة بيانات الطباعة غير محمّلة.";
    private string _lifecycleSummary = "لا توجد قسيمة مفتوحة.";
    private string _syncSummary = string.Empty;
    private string _referenceSummary = string.Empty;
    private string _statusMessage = "جاهز لإصدار القسائم وإدارة التسليم والاسترداد دون اتصال.";

    public VoucherViewModel(IVoucherService service, IQrCodeService qrCodeService)
    {
        _service = service ?? throw new ArgumentNullException(nameof(service));
        _qrCodeService = qrCodeService ?? throw new ArgumentNullException(nameof(qrCodeService));

        SearchCommand = new AsyncRelayCommand(SearchAsync);
        NewVoucherCommand = new AsyncRelayCommand(StartNewAsync);
        OpenCommand = new AsyncRelayCommand(OpenSelectedAsync);
        IssueCommand = new AsyncRelayCommand(IssueAsync);
        DeliverCommand = new AsyncRelayCommand(DeliverAsync);
        RedeemCommand = new AsyncRelayCommand(RedeemAsync);
        RefreshStateCommand = new AsyncRelayCommand(RefreshStateAsync);
    }

    public ObservableCollection<VoucherRecord> Results { get; } = [];
    public ObservableCollection<VoucherBeneficiaryLookup> Beneficiaries { get; } = [];

    public AsyncRelayCommand SearchCommand { get; }
    public AsyncRelayCommand NewVoucherCommand { get; }
    public AsyncRelayCommand OpenCommand { get; }
    public AsyncRelayCommand IssueCommand { get; }
    public AsyncRelayCommand DeliverCommand { get; }
    public AsyncRelayCommand RedeemCommand { get; }
    public AsyncRelayCommand RefreshStateCommand { get; }

    public bool CanIssue => _service.CanSave;
    public bool CanDeliverOrRedeem => _service.CanSave && _selectedVoucher is not null;

    public VoucherSequenceBlock? OptionalSequenceBlock
    {
        get => _optionalBlock;
        set => SetProperty(ref _optionalBlock, value);
    }

    public VoucherRecord? SelectedVoucher
    {
        get => _selectedVoucher;
        set
        {
            if (SetProperty(ref _selectedVoucher, value))
            {
                OnPropertyChanged(nameof(CanDeliverOrRedeem));
            }
        }
    }

    public VoucherBeneficiaryLookup? SelectedBeneficiary
    {
        get => _selectedBeneficiary;
        set
        {
            if (SetProperty(ref _selectedBeneficiary, value) && value is not null)
            {
                BeneficiaryName = value.FullName;
                BeneficiaryIdentityNumber = value.IdentityNumber;
                BeneficiaryPhone = value.Phone ?? string.Empty;
            }
        }
    }

    public string SearchQuery { get => _searchQuery; set => SetProperty(ref _searchQuery, value); }
    public string SupplierIdText { get => _supplierIdText; set => SetProperty(ref _supplierIdText, value); }
    public string AmountText { get => _amountText; set => SetProperty(ref _amountText, value); }
    public string CurrencyCode { get => _currencyCode; set => SetProperty(ref _currencyCode, value); }
    public string BeneficiaryName { get => _beneficiaryName; set => SetProperty(ref _beneficiaryName, value); }
    public string BeneficiaryIdentityNumber { get => _beneficiaryIdentityNumber; set => SetProperty(ref _beneficiaryIdentityNumber, value); }
    public string BeneficiaryPhone { get => _beneficiaryPhone; set => SetProperty(ref _beneficiaryPhone, value); }
    public string OptionalDisplaySerial { get => _optionalDisplaySerial; set => SetProperty(ref _optionalDisplaySerial, value); }
    public string DeliveryRecipient { get => _deliveryRecipient; set => SetProperty(ref _deliveryRecipient, value); }
    public string DeliveryNotes { get => _deliveryNotes; set => SetProperty(ref _deliveryNotes, value); }
    public string RedemptionReference { get => _redemptionReference; set => SetProperty(ref _redemptionReference, value); }

    public string ActiveVoucherId { get => _activeVoucherId; private set => SetProperty(ref _activeVoucherId, value); }
    public string QrPayloadText { get => _qrPayloadText; private set => SetProperty(ref _qrPayloadText, value); }
    public ImageSource? QrPreviewImage { get => _qrPreviewImage; private set => SetProperty(ref _qrPreviewImage, value); }
    public string PrintBundleSummary { get => _printBundleSummary; private set => SetProperty(ref _printBundleSummary, value); }
    public string LifecycleSummary { get => _lifecycleSummary; private set => SetProperty(ref _lifecycleSummary, value); }
    public string SyncSummary { get => _syncSummary; private set => SetProperty(ref _syncSummary, value); }
    public string ReferenceSummary { get => _referenceSummary; private set => SetProperty(ref _referenceSummary, value); }
    public string StatusMessage { get => _statusMessage; private set => SetProperty(ref _statusMessage, value); }

    public async Task LoadAsync()
    {
        OnPropertyChanged(nameof(CanIssue));
        OnPropertyChanged(nameof(CanDeliverOrRedeem));
        if (!_service.CanRead)
        {
            ClearSensitiveState();
            StatusMessage = "يلزم تسجيل الدخول المحلي بصلاحية القراءة لعرض القسائم.";
            return;
        }

        await LoadBeneficiariesAsync();
        await SearchAsync();
    }

    public Task SearchAsync() => SearchCoreAsync(updateStatus: true);

    private async Task SearchCoreAsync(bool updateStatus)
    {
        if (!_service.CanRead)
        {
            ClearSensitiveState();
            if (updateStatus)
            {
                StatusMessage = "صلاحية القراءة غير متاحة.";
            }

            return;
        }

        try
        {
            IReadOnlyList<VoucherRecord> items = await _service.SearchAsync(SearchQuery);
            Results.Clear();
            foreach (VoucherRecord item in items)
            {
                Results.Add(item);
            }

            if (updateStatus)
            {
                StatusMessage = $"تم تحميل {Results.Count} قسيمة من الكاش المحلي.";
            }
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = SponsorshipService.Describe(exception);
        }
    }

    public async Task StartNewAsync()
    {
        if (!_service.CanSave)
        {
            StatusMessage = "صلاحية الحفظ غير متاحة لإصدار قسيمة جديدة.";
            return;
        }

        try
        {
            await LoadBeneficiariesAsync();
            _pendingIssue = null;
            _draft = _service.NewDraft(_optionalBlock);
            if (_optionalBlock is not null && !_optionalBlock.IsExhausted)
            {
                (_, _optionalBlock) = _optionalBlock.TryAllocate();
            }

            SelectedVoucher = null;
            OptionalDisplaySerial = _draft.OptionalDisplaySerial ?? string.Empty;
            ActiveVoucherId = _draft.VoucherId.ToString("D");
            QrPayloadText = _qrCodeService.BuildVoucherPayload(_draft.VoucherId);
            QrPreviewImage = TryRenderQr(QrPayloadText);
            PrintBundleSummary = "سيُحفظ مع القسيمة عند الإصدار (الطباعة الفعلية A4 مؤجلة).";
            LifecycleSummary = "مسودة إصدار قسيمة محلية جديدة.";
            SyncSummary = string.Empty;
            ReferenceSummary = string.Empty;
            StatusMessage = _optionalBlock?.IsExhausted == true
                ? "كتلة الأرقام المحلية مستنفدة؛ يستمر الإصدار بهوية VoucherId الثابتة دون حجب."
                : "مسودة قسيمة جديدة جاهزة للحفظ المحلي.";
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = SponsorshipService.Describe(exception);
        }
    }

    public async Task OpenSelectedAsync()
    {
        if (SelectedVoucher is null)
        {
            StatusMessage = "اختر قسيمة من القائمة أولاً.";
            return;
        }

        try
        {
            VoucherRecord opened = await _service.OpenAsync(SelectedVoucher.VoucherId);
            ApplyOpenedVoucher(opened);
            StatusMessage = "تم فتح القسيمة من الكاش المحلي.";
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = SponsorshipService.Describe(exception);
        }
    }

    public async Task IssueAsync()
    {
        if (!_service.CanSave)
        {
            StatusMessage = "صلاحية الحفظ غير متاحة.";
            return;
        }

        try
        {
            VoucherSubmission submission;
            if (_pendingIssue is not null)
            {
                submission = _pendingIssue;
            }
            else
            {
                _draft ??= _service.NewDraft(_optionalBlock);
                if (!Guid.TryParse(SupplierIdText.Trim(), out Guid supplierId) || supplierId == Guid.Empty)
                {
                    StatusMessage = "أدخل معرّف مورّد بصيغة GUID صحيحة.";
                    return;
                }

                _draft.SupplierId = supplierId;
                _draft.AmountText = AmountText;
                _draft.CurrencyCode = CurrencyCode;
                _draft.BeneficiaryName = BeneficiaryName;
                _draft.BeneficiaryIdentityNumber = BeneficiaryIdentityNumber;
                _draft.BeneficiaryPhone = BeneficiaryPhone;
                _draft.OptionalDisplaySerial = string.IsNullOrWhiteSpace(OptionalDisplaySerial) ? null : OptionalDisplaySerial;
                _draft.SetBeneficiary(SelectedBeneficiary);

                submission = _service.PrepareIssue(_draft);
                _pendingIssue = submission;
            }

            VoucherOperationResult result = await _service.IssueAsync(submission);
            StatusMessage = result.Message;
            if (!result.Committed)
            {
                if (!result.RetrySameOperation)
                {
                    _pendingIssue = null;
                }

                return;
            }

            _pendingIssue = null;
            _draft = null;
            if (result.Voucher is not null)
            {
                ApplyOpenedVoucher(result.Voucher);
            }

            await SearchCoreAsync(updateStatus: false);
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception) || exception is ArgumentException)
        {
            _pendingIssue = null;
            StatusMessage = exception is ArgumentException ? exception.Message : SponsorshipService.Describe(exception);
        }
    }

    public async Task DeliverAsync()
    {
        if (SelectedVoucher is null)
        {
            StatusMessage = "افتح قسيمة أولاً لتسجيل التسليم.";
            return;
        }

        VoucherOperationResult result = await _service.RecordDeliveryAsync(SelectedVoucher, DeliveryRecipient, DeliveryNotes);
        StatusMessage = result.Message;
        if (result.Committed && result.Voucher is not null)
        {
            ApplyOpenedVoucher(result.Voucher);
            await SearchCoreAsync(updateStatus: false);
        }
    }

    public async Task RedeemAsync()
    {
        if (SelectedVoucher is null)
        {
            StatusMessage = "افتح قسيمة أولاً لتسجيل الاسترداد.";
            return;
        }

        VoucherOperationResult result = await _service.RedeemAsync(SelectedVoucher, RedemptionReference);
        StatusMessage = result.Message;
        if (result.Voucher is not null)
        {
            ApplyOpenedVoucher(result.Voucher);
        }

        if (result.Committed)
        {
            await SearchCoreAsync(updateStatus: false);
        }
    }

    public async Task RefreshStateAsync()
    {
        if (SelectedVoucher is null)
        {
            StatusMessage = "لا توجد قسيمة مفتوحة لتحديث حالتها.";
            return;
        }

        try
        {
            VoucherRecord refreshed = await _service.OpenAsync(SelectedVoucher.VoucherId);
            ApplyOpenedVoucher(refreshed);
            StatusMessage = "تم تحديث حالة القسيمة والمرجع والاسترداد من الخدمة المحلية.";
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            StatusMessage = SponsorshipService.Describe(exception);
        }
    }

    private async Task LoadBeneficiariesAsync()
    {
        try
        {
            IReadOnlyList<VoucherBeneficiaryLookup> items = await _service.BeneficiaryLookupsAsync();
            Beneficiaries.Clear();
            foreach (VoucherBeneficiaryLookup item in items)
            {
                Beneficiaries.Add(item);
            }
        }
        catch (Exception exception) when (SponsorshipService.IsExpected(exception))
        {
            Beneficiaries.Clear();
        }
    }

    private void ApplyOpenedVoucher(VoucherRecord voucher)
    {
        SelectedVoucher = voucher;
        ActiveVoucherId = voucher.VoucherId.ToString("D");
        QrPayloadText = voucher.QrPayload;
        QrPreviewImage = TryRenderQr(voucher.QrPayload);
        BeneficiaryName = voucher.BeneficiaryName;
        BeneficiaryIdentityNumber = voucher.BeneficiaryIdentityNumber;
        BeneficiaryPhone = voucher.BeneficiaryPhone ?? string.Empty;
        AmountText = voucher.Amount.ToString("0.00", CultureInfo.InvariantCulture);
        CurrencyCode = voucher.CurrencyCode;
        OptionalDisplaySerial = voucher.DisplaySerial ?? string.Empty;

        VoucherPrintBundle bundle = voucher.ToPrintBundle();
        PrintBundleSummary = $"حزمة الطباعة محفوظة لـ {bundle.VoucherId:D} — المبلغ {bundle.Amount.ToString("0.00", CultureInfo.InvariantCulture)} {bundle.CurrencyCode} (الطباعة الفعلية A4 مؤجلة).";
        LifecycleSummary = DescribeLifecycle(voucher.LifecycleState);
        SyncSummary = voucher.State is null
            ? "حالة المزامنة غير مقروءة."
            : $"حالة القسيمة: {voucher.State.SyncState} | الهوية: {voucher.State.IdentityState}";
        ReferenceSummary = voucher.State is { References.Count: > 0 }
            ? string.Join("؛ ", voucher.State.References.Select(r => $"{r.FieldName}: {r.State} ({r.TargetCanonicalId ?? r.TargetClientUuid?.ToString("D")})"))
            : "لا توجد مراجع خارجية معلّقة.";
    }

    private ImageSource? TryRenderQr(string payload)
    {
        try
        {
            QrCodeMatrix matrix = _qrCodeService.Encode(payload);
            return _qrCodeService.RenderImage(matrix);
        }
        catch
        {
            return null;
        }
    }

    private static string DescribeLifecycle(string state) => state switch
    {
        VoucherLifecycleStates.IssuedOffline => "صادرة محليًا دون اتصال",
        VoucherLifecycleStates.IssuedSynced => "صادرة ومؤكدة بعد المزامنة",
        VoucherLifecycleStates.Delivered => "تم تسجيل التسليم",
        VoucherLifecycleStates.RedeemedProvisional => "تم الاسترداد مؤقتًا (provisional) بانتظار المزامنة",
        VoucherLifecycleStates.RedeemedConfirmed => "تم تأكيد الاسترداد نهائيًا",
        VoucherLifecycleStates.RedemptionConflict => "تعارض استرداد مالي حرج — محتجز لمراجعة المدير",
        _ => state
    };

    private void ClearSensitiveState()
    {
        Results.Clear();
        Beneficiaries.Clear();
        SelectedVoucher = null;
        _draft = null;
        _pendingIssue = null;
        ActiveVoucherId = string.Empty;
        QrPayloadText = string.Empty;
        QrPreviewImage = null;
        PrintBundleSummary = string.Empty;
        LifecycleSummary = string.Empty;
        SyncSummary = string.Empty;
        ReferenceSummary = string.Empty;
    }
}
