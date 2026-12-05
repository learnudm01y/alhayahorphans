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
        ConflictReviewHost.Content = new ConflictReviewView { DataContext = viewModel.ConflictReview };
    }
}
