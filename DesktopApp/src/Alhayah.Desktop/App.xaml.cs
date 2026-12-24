using System.Windows;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Services.Interfaces;
using Alhayah.Desktop.Services.Printing;
using Alhayah.Desktop.Services.Reporting;
using Alhayah.Desktop.Utilities;
using Alhayah.Desktop.ViewModels;
using Alhayah.Desktop.Views;
using Microsoft.Extensions.DependencyInjection;

namespace Alhayah.Desktop;

public partial class App : Application
{
    private ServiceProvider? _serviceProvider;

    protected override void OnStartup(StartupEventArgs e)
    {
        base.OnStartup(e);

        ServiceCollection services = new();
        ConfigureServices(services);
        _serviceProvider = services.BuildServiceProvider();

        Alhayah.Desktop.Views.MainWindow mainWindow = _serviceProvider.GetRequiredService<MainWindow>();
        MainWindow = mainWindow;
        mainWindow.Show();
    }

    protected override void OnExit(ExitEventArgs e)
    {
        _serviceProvider?.Dispose();
        base.OnExit(e);
    }

    private static void ConfigureServices(IServiceCollection services)
    {
        services.AddSingleton<SyncServiceClient>();
        services.AddSingleton<ISyncServiceClient>(provider => provider.GetRequiredService<SyncServiceClient>());
        services.AddSingleton<IDesktopIpcClient>(provider => provider.GetRequiredService<SyncServiceClient>());
        services.AddSingleton<ILocalAuthService, LocalAuthService>();
        services.AddSingleton<IConnectionSettingsService, ConnectionSettingsService>();
        services.AddSingleton<IAppLogger>(_ => new AppLogger());
        services.AddSingleton<IBackupClient, BackupClient>();
        services.AddSingleton<IRestoreClient, RestoreClient>();
        services.AddSingleton<IConflictReviewClient, ConflictReviewClient>();
        services.AddSingleton<IAuditService, AuditService>();
        services.AddSingleton<RegistrationRepository>();
        services.AddSingleton<IRegistrationService, RegistrationService>();
        services.AddSingleton<ConflictReviewViewModel>();
        services.AddSingleton<RegistrationViewModel>();
        services.AddSingleton<SponsorshipRepository>();
        services.AddSingleton<ISponsorshipService, SponsorshipService>();
        services.AddSingleton<SponsorshipViewModel>();
        services.AddSingleton<AidExpenseRepository>();
        services.AddSingleton<IAidExpenseService, AidExpenseService>();
        services.AddSingleton<AidExpenseViewModel>();
        services.AddSingleton<IQrCodeService, QrCodeService>();
        services.AddSingleton<IPrintService, PrintService>();
        services.AddSingleton<IReportQueryService, ReportQueryService>();
        services.AddSingleton<ICsvReportExporter, CsvReportExporter>();
        services.AddSingleton<IExcelReportExporter, ExcelReportExporter>();
        services.AddSingleton<IPdfReportExporter, PdfReportExporter>();
        services.AddSingleton<IZipReportExporter, ZipReportExporter>();
        services.AddSingleton<IReconciliationReportService, ReconciliationReportService>();
        services.AddSingleton<VoucherRepository>();
        services.AddSingleton<IVoucherService, VoucherService>();
        services.AddSingleton<VoucherViewModel>();
        services.AddTransient<ConnectionSettingsViewModel>();
        services.AddTransient<MainViewModel>();
        services.AddTransient<MainWindow>();
    }
}
