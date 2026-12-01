using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Microsoft.EntityFrameworkCore;
using Xunit;

namespace Alhayah.SyncService.Tests;

public sealed class AirplaneModeTests
{
    private const string LaravelSource = "laravel:synthetic";
    private const string LocalSource = "local:synthetic";
    private const string Marker = "synthetic-airplane-marker";

    private static readonly DateTimeOffset Start = DateTimeOffset.Parse("2026-11-27T06:30:00Z");

    [Fact]
    public async Task AirplaneMode_LoginSaveSearchReadQueryConflictsAndAudit_AllSucceedWithNoChannelAtAll()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        await harness.SeedUserAsync("synthetic-airplane-user", Marker, TestPermissions.All);

        LocalSession session = await harness.LoginAsync("synthetic-airplane-user", Marker);
        Guid clientUuid = Guid.NewGuid();
        SyncServiceResponse saved = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), clientUuid),
            session);
        SyncServiceResponse searched = await harness.Client.SendAsync(
            RepositoryCommands.Search,
            new SearchEntitiesRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                Query = "Synthetic Display",
                Limit = 20
            },
            session);
        SyncServiceResponse read = await harness.Client.SendAsync(
            RepositoryCommands.Read,
            new ReadEntityRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                ClientUuid = clientUuid
            },
            session);
        SyncServiceResponse queried = await harness.Client.SendAsync(
            RepositoryCommands.Query,
            new QueryEntitiesRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                Skip = 0,
                Take = 50
            },
            session);
        SyncServiceResponse conflicts = await harness.Client.SendAsync(
            SyncServiceCommands.ListConflicts,
            new EmptyRequest(),
            session);
        SyncServiceResponse audited = await harness.Client.SendAsync(
            SyncServiceCommands.WriteAudit,
            new AuditEventRequest
            {
                OperationId = Guid.NewGuid(),
                OfflineUserId = session.UserId,
                DeviceId = "synthetic-device",
                SourceId = LaravelSource,
                PermissionUsed = LocalPermissions.Search,
                ManifestVersion = session.ManifestVersion,
                OccurredAtUtc = Start,
                PayloadSha256 = new string('a', 64),
                Result = AuditResult.Committed
            },
            session);

        Assert.False(string.IsNullOrWhiteSpace(session.SessionProof));
        Assert.True(saved.Success, saved.Error?.Code);
        Assert.Single(ReadPayload<EntityListResponse>(searched).Items);
        Assert.Equal(clientUuid, ReadPayload<ReadEntityResponse>(read).Entity!.ClientUuid);
        Assert.Equal(1, ReadPayload<EntityListResponse>(queried).TotalCount);
        Assert.Empty(ReadPayload<ConflictListResponse>(conflicts).Items);
        Assert.True(ReadPayload<AcknowledgedResponse>(audited).Acknowledged);
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(1, await context.CachedEntities.CountAsync());
        Assert.Equal(1, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
        Assert.Contains(
            await context.AuditEntries.Select(item => item.PermissionUsed).ToArrayAsync(),
            permission => permission == LocalPermissions.Search);
    }

    [Fact]
    public async Task AirplaneMode_FailedConnectionCheckLeavesEveryBusinessCommandAvailable()
    {
        SyntheticSyncChannel offline = new(LaravelSource) { CheckErrorCode = "dns_failed" };
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(channels: [offline]);
        await harness.SeedUserAsync("synthetic-check-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-check-user", Marker);

        SyncServiceResponse check = await harness.Client.SendAsync(
            SyncServiceCommands.CheckConnection,
            new ConnectionCheckRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse saved = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);
        SyncServiceResponse checkedTwice = await harness.Client.SendAsync(
            SyncServiceCommands.CheckConnection,
            new ConnectionCheckRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse savedAgain = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);

        ConnectionCheckResult result = ReadPayload<ConnectionCheckResult>(check);
        Assert.All(result.Stages, stage => Assert.False(stage.Succeeded));
        Assert.Equal(["DNS", "TCP", "TLS", "Auth", "Compatibility"], result.Stages.Select(stage => stage.Stage));
        Assert.All(result.Stages, stage => Assert.Equal("dns_failed", stage.ErrorCode));
        Assert.True(saved.Success, saved.Error?.Code);
        Assert.True(savedAgain.Success, savedAgain.Error?.Code);
        Assert.True(checkedTwice.Success, checkedTwice.Error?.Code);
        Assert.Equal(2, offline.CheckCalls);
        Assert.Equal(0, offline.SynchronizeCalls);
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(2, await context.CachedEntities.CountAsync());
        Assert.Equal(2, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
    }

    [Fact]
    public async Task AirplaneMode_SynchronizationDisabled_KeepsRequestPendingAndNeverReachesTheChannel()
    {
        SyntheticSyncChannel channel = new(LaravelSource) { SynchronizeStatus = "Completed" };
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(channels: [channel]);
        await harness.SeedUserAsync("synthetic-toggle-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-toggle-user", Marker);
        SaveEntityRequest save = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());
        ReadPayload<SaveEntityResponse>(await harness.Client.SendAsync(RepositoryCommands.Save, save, session));

        SyncServiceResponse disabledSave = await harness.Client.SendAsync(
            SyncServiceCommands.SaveSettings,
            new SaveConnectionSettingsRequest { Settings = Settings(synchronizationEnabled: false) },
            session);
        SyncServiceResponse disabledSync = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse savedWhileDisabled = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);
        SyncServiceResponse conflictsWhileDisabled = await harness.Client.SendAsync(
            SyncServiceCommands.ListConflicts,
            new EmptyRequest(),
            session);
        string settingsFile = await File.ReadAllTextAsync(harness.SettingsFilePath);

        Assert.True(disabledSave.Success, disabledSave.Error?.Code);
        Assert.Contains("\"synchronizationEnabled\":false", settingsFile, StringComparison.Ordinal);
        Assert.Equal("Pending", ReadPayload<SynchronizeNowResult>(disabledSync).Status);
        Assert.Equal(0, channel.SynchronizeCalls);
        Assert.True(savedWhileDisabled.Success, savedWhileDisabled.Error?.Code);
        Assert.True(conflictsWhileDisabled.Success, conflictsWhileDisabled.Error?.Code);
        Assert.Contains(harness.LogMessages, message => message.Contains("27103:", StringComparison.Ordinal));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal(2, await context.CachedEntities.CountAsync());
            Assert.All(
                await context.OutboxOperations.ToArrayAsync(),
                operation =>
                {
                    Assert.Equal("Pending", operation.Status);
                    Assert.Equal(0, operation.AttemptCount);
                });
        }

        SyncServiceResponse enabledSave = await harness.Client.SendAsync(
            SyncServiceCommands.SaveSettings,
            new SaveConnectionSettingsRequest { Settings = Settings(synchronizationEnabled: true) },
            session);
        SyncServiceResponse enabledSync = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);

        Assert.True(enabledSave.Success, enabledSave.Error?.Code);
        Assert.Equal("Completed", ReadPayload<SynchronizeNowResult>(enabledSync).Status);
        Assert.Equal(1, channel.SynchronizeCalls);
    }

    [Fact]
    public async Task AirplaneMode_UntrustedSpkiCertificateStopsOnlySynchronizationAndKeepsLocalWork()
    {
        SyntheticSyncChannel pinned = new(LaravelSource)
        {
            FailedStage = "TLS",
            CheckErrorCode = "certificate_pin_mismatch",
            SynchronizeStatus = "Pending"
        };
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(channels: [pinned]);
        await harness.SeedUserAsync("synthetic-pin-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-pin-user", Marker);
        Guid clientUuid = Guid.NewGuid();
        Guid operationId = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            context.SyncCheckpoints.Add(new SyncCheckpoint
            {
                SourceId = LaravelSource,
                Channel = "changes",
                Cursor = "synthetic-cursor-pinned",
                LastCommittedChangeId = 17,
                UpdatedAtUtc = Start
            });
            await context.SaveChangesAsync();
        }

        SyncServiceResponse check = await harness.Client.SendAsync(
            SyncServiceCommands.CheckConnection,
            new ConnectionCheckRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse syncNow = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse saved = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(operationId, clientUuid),
            session);
        SyncServiceResponse patched = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewPatchRequest(Guid.NewGuid(), clientUuid, ReadPayload<SaveEntityResponse>(saved).Entity.RowVersion!),
            session);
        SyncServiceResponse read = await harness.Client.SendAsync(
            RepositoryCommands.Read,
            new ReadEntityRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                ClientUuid = clientUuid
            },
            session);

        ConnectionCheckResult stages = ReadPayload<ConnectionCheckResult>(check);
        Assert.Equal("certificate_pin_mismatch", stages.Stages.Single(stage => stage.Stage == "TLS").ErrorCode);
        Assert.All(stages.Stages.Where(stage => stage.Stage != "TLS"), stage => Assert.True(stage.Succeeded));
        Assert.Equal("Pending", ReadPayload<SynchronizeNowResult>(syncNow).Status);
        Assert.Equal(1, pinned.SynchronizeCalls);
        Assert.True(patched.Success, patched.Error?.Code);
        Assert.Contains("Synthetic Display", ReadPayload<ReadEntityResponse>(read).Entity!.PayloadJson, StringComparison.Ordinal);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(2, await verification.OutboxOperations.CountAsync());
        Assert.Equal(0, await verification.OutboxOperations.CountAsync(item => item.AttemptCount > 0));
        Assert.Equal("synthetic-cursor-pinned", (await verification.SyncCheckpoints.SingleAsync()).Cursor);
        Assert.Equal(17L, (await verification.SyncCheckpoints.SingleAsync()).LastCommittedChangeId);
        string connector = File.ReadAllText(
            Path.Combine(FindDesktopAppDirectory(), "src", "Alhayah.SyncService", "Connectors", "LaravelSyncConnector.cs"));
        string httpClientFactory = File.ReadAllText(
            Path.Combine(FindDesktopAppDirectory(), "src", "Alhayah.SyncService", "Services", "LaravelHttpClientFactory.cs"));
        Assert.Contains("certificate_pin_mismatch", connector, StringComparison.Ordinal);
        Assert.Contains("CertificatePinValidator", httpClientFactory, StringComparison.Ordinal);
    }

    [Fact]
    public async Task AirplaneMode_LocalServerOutage_LeavesLaravelSourceOperationsAndIsolatesSources()
    {
        SyntheticSyncChannel laravel = new(LaravelSource) { SynchronizeStatus = "Completed" };
        SyntheticSyncChannel localServer = new(LocalSource) { CheckErrorCode = "connection_refused" };
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(
            channels: [laravel, localServer]);
        await harness.SeedUserAsync("synthetic-two-source-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-two-source-user", Marker);

        SyncServiceResponse localCheck = await harness.Client.SendAsync(
            SyncServiceCommands.CheckConnection,
            new ConnectionCheckRequest { SourceId = LocalSource },
            session);
        SyncServiceResponse laravelSync = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse saved = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);
        SyncServiceResponse foreignSearch = await harness.Client.SendAsync(
            RepositoryCommands.Search,
            new SearchEntitiesRequest
            {
                SourceId = LocalSource,
                EntityType = "synthetic.entity",
                Query = "Synthetic Display",
                Limit = 20
            },
            session);
        SyncServiceResponse foreignSync = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LocalSource },
            session);

        Assert.All(ReadPayload<ConnectionCheckResult>(localCheck).Stages, stage => Assert.False(stage.Succeeded));
        Assert.Equal("Completed", ReadPayload<SynchronizeNowResult>(laravelSync).Status);
        Assert.Equal(1, laravel.SynchronizeCalls);
        Assert.Equal(0, localServer.SynchronizeCalls);
        Assert.True(saved.Success, saved.Error?.Code);
        Assert.Equal("unauthorized", foreignSearch.Error?.Code);
        Assert.Equal("unauthorized", foreignSync.Error?.Code);
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(1, await context.CachedEntities.CountAsync());
        Assert.Equal(1, await context.OutboxOperations.CountAsync(item => item.SourceId == LaravelSource));
    }

    [Fact]
    public async Task AirplaneMode_AfterServiceRestartWithNoChannel_CachedEntitiesAndBackupStayAvailable()
    {
        string root = Path.Combine(Path.GetTempPath(), $"Alhayah.Airplane.Restart.{Guid.NewGuid():N}");
        Guid[] clientUuids = [Guid.NewGuid(), Guid.NewGuid()];
        LocalSession session;
        try
        {
            await using (SyncServiceIpcHarness before = await SyncServiceIpcHarness.CreateAsync(root))
            {
                before.PreserveRootOnDispose = true;
                await before.SeedUserAsync("synthetic-reboot-user", Marker, TestPermissions.All);
                session = await before.LoginAsync("synthetic-reboot-user", Marker);
                foreach (Guid clientUuid in clientUuids)
                {
                    ReadPayload<SaveEntityResponse>(
                        await before.Client.SendAsync(RepositoryCommands.Save, NewCreateRequest(Guid.NewGuid(), clientUuid), session));
                }
            }

            await using SyncServiceIpcHarness after = await SyncServiceIpcHarness.CreateAsync(root);
            SyncServiceResponse searched = await after.Client.SendAsync(
                RepositoryCommands.Search,
                new SearchEntitiesRequest
                {
                    SourceId = LaravelSource,
                    EntityType = "synthetic.entity",
                    Query = "Synthetic Display",
                    Limit = 20
                },
                session);
            SyncServiceResponse backup = await after.Client.SendAsync(
                RepositoryCommands.Backup,
                new BackupRequest { DestinationDirectory = after.GetPath("airplane-backups") },
                session);
            SyncServiceResponse savedWhileOffline = await after.Client.SendAsync(
                RepositoryCommands.Save,
                NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
                session);

            Assert.Equal(2, ReadPayload<EntityListResponse>(searched).Items.Count);
            Assert.True(File.Exists(ReadPayload<BackupResponse>(backup).DatabasePath));
            Assert.True(savedWhileOffline.Success, savedWhileOffline.Error?.Code);
            await using LocalStoreDbContext context = after.Store.CreateContext();
            Assert.Equal(3, await context.CachedEntities.CountAsync());
            Assert.Equal(3, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
            Assert.Equal(3, await context.LocalChangeLog.CountAsync());
            Assert.Equal(1, await context.LocalUsers.CountAsync());
            Assert.Equal(1, await context.LocalSessions.CountAsync());
        }
        finally
        {
            if (Directory.Exists(root))
            {
                Directory.Delete(root, recursive: true);
            }
        }
    }

    [Fact]
    public void AirplaneMode_OfflineBusinessPathContainsNoNetworkPrimitive()
    {
        string desktopApp = FindDesktopAppDirectory();
        string[] forbidden = ["HttpClient", "HttpListener", "SocketsHttpHandler", "System.Net.Sockets", "TcpClient", "UdpClient"];
        string[] desktopSources = ReadSources(Path.Combine(desktopApp, "src", "Alhayah.Desktop"));
        string[] offlineServiceSources =
        [
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Ipc", "LocalStoreCommandHandlers.cs")),
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Ipc", "NamedPipeHost.cs")),
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Worker.cs")),
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Storage", "SyncServiceStore.cs")),
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.LocalData", "Services", "UnitOfWork.cs"))
        ];
        string[] offlineTestSources = Directory.GetFiles(
                Path.Combine(desktopApp, "tests", "Alhayah.SyncService.Tests"),
                "*.cs",
                SearchOption.TopDirectoryOnly)
            .Where(path => Path.GetFileNameWithoutExtension(path) != nameof(AirplaneModeTests))
            .Select(File.ReadAllText)
            .ToArray();
        string desktopProject = File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.Desktop", "Alhayah.Desktop.csproj"));

        Assert.NotEmpty(desktopSources);
        Assert.NotEmpty(offlineTestSources);
        Assert.All(desktopSources, source => Assert.All(forbidden, token => Assert.DoesNotContain(token, source, StringComparison.Ordinal)));
        Assert.All(offlineServiceSources, source => Assert.All(forbidden, token => Assert.DoesNotContain(token, source, StringComparison.Ordinal)));
        Assert.All(
            new[] { "HttpListener", "TcpListener", "SocketsHttpListener" },
            token => Assert.All(offlineTestSources, source => Assert.DoesNotContain(token, source, StringComparison.Ordinal)));
        Assert.Contains("NamedPipeClientStream", string.Join('\n', desktopSources), StringComparison.Ordinal);
        Assert.DoesNotContain("Alhayah.LocalData", desktopProject, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("Alhayah.SyncService", desktopProject, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("Microsoft.EntityFrameworkCore", desktopProject, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("SqliteConnection", string.Join('\n', desktopSources), StringComparison.Ordinal);
    }

    private static SaveEntityRequest NewCreateRequest(Guid operationId, Guid clientUuid) => new()
    {
        Envelope = new SyncEnvelope
        {
            OperationId = operationId,
            SourceId = new SyncSourceId(LaravelSource),
            DeviceId = "synthetic-device",
            Entity = new EntityDescriptor
            {
                EntityType = "synthetic.entity",
                ClientUuid = clientUuid,
                CanonicalId = null,
                References = []
            },
            OperationType = SyncOperationType.Create,
            OccurredAtUtc = Start,
            Patches = []
        },
        PayloadJson = "{\"displayName\":\"Synthetic Display\",\"syntheticValue\":11}",
        SearchText = "Synthetic Display 11"
    };

    private static SaveEntityRequest NewPatchRequest(Guid operationId, Guid clientUuid, string rowVersion) => new()
    {
        Envelope = new SyncEnvelope
        {
            OperationId = operationId,
            SourceId = new SyncSourceId(LaravelSource),
            DeviceId = "synthetic-device",
            Entity = new EntityDescriptor
            {
                EntityType = "synthetic.entity",
                ClientUuid = clientUuid,
                CanonicalId = null,
                References = []
            },
            OperationType = SyncOperationType.Update,
            RowVersion = rowVersion,
            OccurredAtUtc = Start,
            Patches =
            [
                new FieldPatch
                {
                    FieldName = "syntheticValue",
                    BaseValue = null,
                    LocalValue = JsonSerializer.SerializeToElement(12),
                    Criticality = FieldCriticality.Mergeable
                }
            ]
        },
        PayloadJson = null,
        SearchText = "Synthetic Display 12"
    };

    private static ConnectionSettingsData Settings(bool synchronizationEnabled) => new()
    {
        ConnectionName = "synthetic-airplane-connection",
        LaravelEndpoint = "https://laravel.synthetic.invalid/api",
        LocalServerEndpoint = "https://local.synthetic.invalid:8443",
        LaravelSpkiSha256Pin = new string('a', 64),
        LocalServerSpkiSha256Pin = new string('b', 64),
        RequestTimeoutSeconds = 20,
        SynchronizationEnabled = synchronizationEnabled
    };

    private static T ReadPayload<T>(SyncServiceResponse response)
    {
        Assert.True(response.Success, response.Error?.Code);
        Assert.NotNull(response.Payload);
        return response.Payload.Value.Deserialize<T>(SyncServiceIpcHarness.JsonOptions)
            ?? throw new InvalidDataException("The synthetic response payload is empty.");
    }

    private static string[] ReadSources(string directory) => Directory
        .GetFiles(directory, "*.cs", SearchOption.AllDirectories)
        .Where(path => !path.Contains($"{Path.DirectorySeparatorChar}obj{Path.DirectorySeparatorChar}", StringComparison.Ordinal))
        .Where(path => !path.Contains($"{Path.DirectorySeparatorChar}bin{Path.DirectorySeparatorChar}", StringComparison.Ordinal))
        .Select(File.ReadAllText)
        .ToArray();

    private static string FindDesktopAppDirectory()
    {
        DirectoryInfo? directory = new(AppContext.BaseDirectory);
        while (directory is not null)
        {
            if (File.Exists(Path.Combine(directory.FullName, "DesktopApp.sln")))
            {
                return directory.FullName;
            }

            directory = directory.Parent;
        }

        throw new DirectoryNotFoundException("The DesktopApp solution directory was not found.");
    }
}
