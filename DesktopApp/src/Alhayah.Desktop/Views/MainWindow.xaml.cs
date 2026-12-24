using System.Windows;
using Alhayah.Desktop.ViewModels;

namespace Alhayah.Desktop.Views;

public partial class MainWindow : Window
{
    public MainWindow(MainViewModel viewModel)
    {
        ArgumentNullException.ThrowIfNull(viewModel);
        InitializeComponent();
        DataContext = viewModel;
        ConnectionSettingsHost.Content = new ConnectionSettingsView(viewModel.ConnectionSettings);
        RegistrationHost.Content = new RegistrationView { DataContext = viewModel.Registration };
        SponsorshipHost.Content = new SponsorshipView { DataContext = viewModel.Sponsorship };
        AidExpenseHost.Content = new AidExpenseView { DataContext = viewModel.AidExpense };
        VoucherHost.Content = new VoucherView { DataContext = viewModel.Voucher };
        ConflictReviewHost.Content = new ConflictReviewView { DataContext = viewModel.ConflictReview };
    }
}
