using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services.Interfaces;

namespace Alhayah.Desktop.ViewModels;

public enum AppSection
{
    Dashboard,
    ConnectionSettings,
    ConflictReview,
    Registration,
    Sponsorship,
    AidExpense,
    Voucher
}

public sealed class MainViewModel : ViewModelBase
{
    private readonly IDesktopIpcClient _ipcClient;
    private AppSection _selectedSection = AppSection.Dashboard;
    private string _connectionName = string.Empty;
    private string _statusMessage = "جاهز للعمل دون اتصال";

    public MainViewModel(
        IDesktopIpcClient ipcClient,
        ConnectionSettingsViewModel connectionSettings,
        ConflictReviewViewModel conflictReview,
        RegistrationViewModel registration,
        SponsorshipViewModel sponsorship,
        AidExpenseViewModel aidExpense,
        VoucherViewModel voucher)
    {
        _ipcClient = ipcClient ?? throw new ArgumentNullException(nameof(ipcClient));
        ConnectionSettings = connectionSettings ?? throw new ArgumentNullException(nameof(connectionSettings));
        ConflictReview = conflictReview ?? throw new ArgumentNullException(nameof(conflictReview));
        Registration = registration ?? throw new ArgumentNullException(nameof(registration));
        Sponsorship = sponsorship ?? throw new ArgumentNullException(nameof(sponsorship));
        AidExpense = aidExpense ?? throw new ArgumentNullException(nameof(aidExpense));
        Voucher = voucher ?? throw new ArgumentNullException(nameof(voucher));
        NavigateToSponsorshipCommand = new AsyncRelayCommand(NavigateToSponsorshipAsync);
        NavigateToAidExpenseCommand = new AsyncRelayCommand(NavigateToAidExpenseAsync);
        NavigateToVoucherCommand = new AsyncRelayCommand(NavigateToVoucherAsync);
        conflictReview.ConflictDetected += (_, _) =>
        {
            SelectedSection = AppSection.ConflictReview;
            StatusMessage = "يوجد تعارض محفوظ يحتاج إلى مراجعة المدير.";
        };
        NavigateToDashboardCommand = new RelayCommand(() => SelectedSection = AppSection.Dashboard);
        NavigateToSettingsCommand = new AsyncRelayCommand(NavigateToSettingsAsync);
        NavigateToConflictsCommand = new AsyncRelayCommand(NavigateToConflictsAsync);
        NavigateToRegistrationCommand = new AsyncRelayCommand(NavigateToRegistrationAsync);
        SaveSettingsCommand = new AsyncRelayCommand(SaveSettingsAsync);
    }

    public AppSection SelectedSection
    {
        get => _selectedSection;
        private set
        {
            if (!SetProperty(ref _selectedSection, value))
            {
                return;
            }

            OnPropertyChanged(nameof(IsDashboardSelected));
            OnPropertyChanged(nameof(IsSettingsSelected));
            OnPropertyChanged(nameof(IsConflictReviewSelected));
            OnPropertyChanged(nameof(IsRegistrationSelected));
            OnPropertyChanged(nameof(IsSponsorshipSelected));
            OnPropertyChanged(nameof(IsAidExpenseSelected));
            OnPropertyChanged(nameof(IsVoucherSelected));
        }
    }

    public bool IsDashboardSelected => SelectedSection == AppSection.Dashboard;

    public bool IsSettingsSelected => SelectedSection == AppSection.ConnectionSettings;

    public ConnectionSettingsViewModel ConnectionSettings { get; }

    public ConflictReviewViewModel ConflictReview { get; }

    public RegistrationViewModel Registration { get; }

    public SponsorshipViewModel Sponsorship { get; }

    public bool IsSponsorshipSelected => SelectedSection == AppSection.Sponsorship;

    public AsyncRelayCommand NavigateToSponsorshipCommand { get; }

    private async Task NavigateToSponsorshipAsync()
    {
        SelectedSection = AppSection.Sponsorship;
        await Sponsorship.LoadAsync();
    }

    public AidExpenseViewModel AidExpense { get; }

    public bool IsAidExpenseSelected => SelectedSection == AppSection.AidExpense;

    public AsyncRelayCommand NavigateToAidExpenseCommand { get; }

    private async Task NavigateToAidExpenseAsync()
    {
        SelectedSection = AppSection.AidExpense;
        await AidExpense.LoadAsync();
    }

    public VoucherViewModel Voucher { get; }

    public bool IsVoucherSelected => SelectedSection == AppSection.Voucher;

    public AsyncRelayCommand NavigateToVoucherCommand { get; }

    private async Task NavigateToVoucherAsync()
    {
        SelectedSection = AppSection.Voucher;
        await Voucher.LoadAsync();
    }

    public bool IsConflictReviewSelected => SelectedSection == AppSection.ConflictReview;

    public bool IsRegistrationSelected => SelectedSection == AppSection.Registration;

    public string ConnectionName
    {
        get => _connectionName;
        set => SetProperty(ref _connectionName, value);
    }

    public string StatusMessage
    {
        get => _statusMessage;
        private set => SetProperty(ref _statusMessage, value);
    }

    public RelayCommand NavigateToDashboardCommand { get; }

    public AsyncRelayCommand NavigateToSettingsCommand { get; }

    public AsyncRelayCommand NavigateToConflictsCommand { get; }

    public AsyncRelayCommand NavigateToRegistrationCommand { get; }

    public AsyncRelayCommand SaveSettingsCommand { get; }

    private async Task NavigateToRegistrationAsync()
    {
        SelectedSection = AppSection.Registration;
        await Registration.LoadAsync();
    }

    private async Task NavigateToSettingsAsync()
    {
        SelectedSection = AppSection.ConnectionSettings;
        await ConnectionSettings.LoadAsync();
    }

    private async Task NavigateToConflictsAsync()
    {
        SelectedSection = AppSection.ConflictReview;
        await ConflictReview.LoadAsync();
    }

    private async Task SaveSettingsAsync()
    {
        DesktopSettings settings = new() { ConnectionName = ConnectionName };
        await _ipcClient.SaveSettingsAsync(settings);
        StatusMessage = "تم حفظ الإعداد التجريبي دون اتصال";
    }
}
