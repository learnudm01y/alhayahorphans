using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Services;
using Alhayah.SyncService;
using Alhayah.SyncService.Configuration;
using Alhayah.SyncService.Conflicts;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Cursors;
using Alhayah.SyncService.Identity;
using Alhayah.SyncService.Ipc;
using Alhayah.SyncService.Merge;
using Alhayah.SyncService.Outbox;
using Alhayah.SyncService.Realtime;
using Alhayah.SyncService.Security;
using Alhayah.SyncService.Services;
using Alhayah.SyncService.Storage;
using Alhayah.SyncService.Synchronization;

HostApplicationBuilder builder = Host.CreateApplicationBuilder(args);
string configurationPath = Path.Combine(
    Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),
    "Alhayah",
    "SyncService",
    "service-host.json");
builder.Configuration.AddJsonFile(configurationPath, optional: true, reloadOnChange: false);
builder.Services.AddWindowsService(options => options.ServiceName = SyncServiceProtocol.DefaultServiceName);
builder.Services.AddSingleton(TimeProvider.System);
builder.Services.AddSingleton<ISecretStore, SecretStore>();
builder.Services.AddSingleton(_ => SyncServiceStore.DefaultOptions());
builder.Services.AddSingleton<SyncServiceStore>();
builder.Services.AddSingleton<ISyncServiceStore>(services => services.GetRequiredService<SyncServiceStore>());
builder.Services.AddSingleton<ILocalStoreInitializer>(services => services.GetRequiredService<SyncServiceStore>());
builder.Services.AddSingleton(_ => EncryptedAttachmentStore.CreateForSyncService(SyncServiceStore.DefaultOptions()));
builder.Services.AddSingleton(_ => new AttachmentVault(
    Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),
        "Alhayah",
        "SyncService",
        "AttachmentStaging"),
    TimeProvider.System));
builder.Services.AddSingleton<AttachmentService>();
builder.Services.AddSingleton<EntityStateService>();
builder.Services.AddSingleton(_ => new SyncSettingsStore(SyncSettingsStore.GetDefaultPath()));
builder.Services.AddSingleton(_ =>
{
    string publicKey = builder.Configuration["SyncService:PermissionAuthorityPublicKey"]
        ?? throw new InvalidOperationException("A signed permission authority public key is required.");
    return new SignedPermissionManifestValidator(Convert.FromBase64String(publicKey));
});
builder.Services.AddSingleton<Argon2PasswordHasher>();
builder.Services.AddSingleton<LocalAuthenticationService>();
builder.Services.AddSingleton<IAdministratorBootstrapService, UnavailableAdministratorBootstrapService>();
builder.Services.AddSingleton<SyncChannelRegistry>();
builder.Services.AddSingleton<RetryPolicy>();
builder.Services.AddSingleton<ConflictQueue>();
builder.Services.AddSingleton<ConflictNotifier>();
builder.Services.AddSingleton<SafeMergeService>();
builder.Services.AddSingleton<IChangePageApplier, LaravelChangePageApplier>();
builder.Services.AddSingleton<CursorStore>();
builder.Services.AddSingleton<ClientIdentityMapStore>();
builder.Services.AddSingleton<ILaravelHttpClientFactory, LaravelHttpClientFactory>();
builder.Services.AddSingleton(_ => new LaravelConnectorOptions
{
    SourceId = builder.Configuration["SyncService:LaravelSourceId"] ?? "laravel:default",
    DeviceId = builder.Configuration["SyncService:DeviceId"]
        ?? throw new InvalidOperationException("A stable Laravel device identifier is required."),
    AppVersion = typeof(LaravelSyncConnector).Assembly.GetName().Version?.ToString(3) ?? "1.0.0",
    MaxAttempts = builder.Configuration.GetValue("SyncService:LaravelMaxAttempts", 3),
    PullPageSize = builder.Configuration.GetValue("SyncService:LaravelPullPageSize", 200)
});
builder.Services.AddSingleton<LaravelSyncConnector>();
builder.Services.AddSingleton<ISyncChannel>(services => services.GetRequiredService<LaravelSyncConnector>());
builder.Services.AddSingleton<IOutboxTransport>(services => services.GetRequiredService<LaravelSyncConnector>());
builder.Services.AddSingleton<OutboxProcessor>();
builder.Services.AddSingleton<ILocalClientCertificateProvider, WindowsLocalClientCertificateProvider>();
builder.Services.AddSingleton<ILocalHttpClientFactory, LocalHttpClientFactory>();
builder.Services.AddSingleton(_ => new LocalConnectorOptions
{
    SourceId = builder.Configuration["SyncService:LocalServerSourceId"] ?? "local:default",
    DeviceId = builder.Configuration["SyncService:DeviceId"]
        ?? throw new InvalidOperationException("A stable Local Server device identifier is required."),
    UserId = builder.Configuration["SyncService:LocalServerUserId"] ?? string.Empty,
    ClientCertificateThumbprint = builder.Configuration["SyncService:LocalServerClientCertificateThumbprint"] ?? string.Empty,
    MaxAttempts = builder.Configuration.GetValue("SyncService:LocalServerMaxAttempts", 3),
    PullPageSize = builder.Configuration.GetValue("SyncService:LocalServerPullPageSize", 100)
});
builder.Services.AddKeyedSingleton<IChangePageApplier>(
    "local",
    (services, _) => new LocalChangePageApplier(services.GetRequiredService<SafeMergeService>()));
builder.Services.AddKeyedSingleton<CursorStore>(
    "local",
    (services, _) => new CursorStore(
        services.GetRequiredService<ISyncServiceStore>(),
        services.GetRequiredKeyedService<IChangePageApplier>("local"),
        services.GetRequiredService<TimeProvider>(),
        services.GetRequiredService<ConflictNotifier>()));
builder.Services.AddSingleton<LocalServerSyncConnector>(services => new LocalServerSyncConnector(
    services.GetRequiredService<ILocalHttpClientFactory>(),
    services.GetRequiredService<LocalConnectorOptions>(),
    services.GetRequiredService<ISyncServiceStore>(),
    services.GetRequiredKeyedService<CursorStore>("local"),
    services.GetRequiredService<ISecretStore>(),
    services.GetRequiredService<RetryPolicy>(),
    services.GetRequiredService<TimeProvider>(),
    services.GetRequiredService<ILogger<LocalServerSyncConnector>>()));
builder.Services.AddSingleton<ISyncChannel>(services => services.GetRequiredService<LocalServerSyncConnector>());
builder.Services.AddSingleton<ILocalSyncHubClient>(services => new LocalSyncHubClient(
    services.GetRequiredService<ILocalHttpClientFactory>().CreateHandlerAsync,
    services.GetRequiredService<SyncSettingsStore>(),
    services.GetRequiredService<LocalConnectorOptions>(),
    services.GetRequiredService<ISecretStore>(),
    services.GetRequiredService<ILogger<LocalSyncHubClient>>()));
builder.Services.AddSingleton<LocalSyncRealtimeCoordinator>();
builder.Services.AddSingleton(_ => new SyncServiceHostOptions
{
    LaravelSourceId = builder.Configuration["SyncService:LaravelSourceId"] ?? "laravel:default",
    LocalServerSourceId = builder.Configuration["SyncService:LocalServerSourceId"] ?? "local:default"
});
builder.Services.AddSingleton(_ =>
{
    int timeoutSeconds = builder.Configuration.GetValue("SyncService:RequestTimeoutSeconds", 30);
    int maximumConnections = builder.Configuration.GetValue("SyncService:MaxConcurrentConnections", 32);
    return new NamedPipeHostOptions
    {
        PipeName = builder.Configuration["SyncService:PipeName"] ?? SyncServiceProtocol.DefaultPipeName,
        AllowedSids = builder.Configuration.GetSection("SyncService:AllowedSids").Get<string[]>()
            ?? new NamedPipeHostOptions().AllowedSids,
        DeniedSids = builder.Configuration.GetSection("SyncService:DeniedSids").Get<string[]>() ?? [],
        RequestTimeout = TimeSpan.FromSeconds(timeoutSeconds),
        MaxConcurrentConnections = maximumConnections
    };
});
builder.Services.AddSingleton<INamedPipeConnectionAccepter>(services =>
    new WindowsNamedPipeAccepter(services.GetRequiredService<NamedPipeHostOptions>()));
builder.Services.AddSingleton<LocalStoreCommandHandlers>();
builder.Services.AddSingleton<ILocalStoreCommandHandler>(services =>
    services.GetRequiredService<LocalStoreCommandHandlers>());
builder.Services.AddSingleton<NamedPipeHost>();
builder.Services.AddHostedService<Worker>();

using IHost host = builder.Build();
DeviceSecretInitializer.EnsureEncryptionKeys(
    host.Services.GetRequiredService<ISecretStore>(),
    host.Services.GetRequiredService<Alhayah.LocalData.Data.LocalStoreOptions>());
await host.RunAsync();
