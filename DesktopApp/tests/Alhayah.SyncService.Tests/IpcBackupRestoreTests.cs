using LocalSession = Alhayah.Contracts.Ipc.LocalSession;
using System.Data.Common;
using System.Text.Json;
using System.Data;
using System.Text;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Microsoft.Data.Sqlite;
using Microsoft.EntityFrameworkCore;
using Xunit;

namespace Alhayah.SyncService.Tests;

public sealed class IpcBackupRestoreTests
{
    private const string LaravelSource = "laravel:synthetic";
    private const string Marker = "synthetic-backup-payload-marker";

    private static readonly DateTimeOffset Start = DateTimeOffset.Parse("2026-11-27T11:15:00Z");

    [Fact]
    public async Task BackupAndRestoreThroughIpc_PreservesPendingOutboxConflictCheckpointAndIdentityMap()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        await harness.SeedUserAsync("synthetic-restore-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-restore-user", Marker);
        Guid clientUuid = Guid.NewGuid();
        SaveEntityRequest save = NewCreateRequest(Guid.NewGuid(), clientUuid);
        ReadPayload<SaveEntityResponse>(await harness.Client.SendAsync(RepositoryCommands.Save, save, session));
        Guid unrelatedClientUuid = Guid.NewGuid();
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            context.SyncCheckpoints.Add(new SyncCheckpoint
            {
                SourceId = LaravelSource,
                Channel = "changes",
                Cursor = "synthetic-cursor-in-backup",
                LastCommittedChangeId = 303,
                UpdatedAtUtc = Start
            });
            context.SyncConflicts.Add(new SyncConflict
            {
                Id = Guid.NewGuid(),
                OperationId = Guid.NewGuid(),
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                ClientUuid = clientUuid,
                ConflictClass = "ConcurrentField",
                EnvelopeJson = "{}",
                Status = "PendingResolution",
                CreatedAtUtc = Start
            });
            context.ClientIdentityMap.Add(new ClientIdentityMappingEntity
            {
                ClientUuid = unrelatedClientUuid,
                EntityType = "synthetic.entity",
                CanonicalId = "SYNTH-303",
                CreatedAtUtc = Start,
                ResolvedAtUtc = Start
            });
            await context.SaveChangesAsync();
        }

        BackupResponse backup = ReadPayload<BackupResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("selected-backups") },
            session));
        string restoredDatabase = harness.GetPath("restored-isolated", "device.db");
        string restoredAttachments = harness.GetPath("restored-isolated", "attachments");
        RestoreResponse restored = ReadPayload<RestoreResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            new RestoreRequest
            {
                BackupDirectory = backup.DirectoryPath,
                DestinationDatabasePath = restoredDatabase,
                DestinationAttachmentDirectory = restoredAttachments
            },
            session));

        Assert.Equal(restoredDatabase, restored.DestinationDatabasePath);
        Assert.Equal(restoredAttachments, restored.DestinationAttachmentDirectory);
        Assert.True(File.Exists(backup.DatabasePath));
        Assert.True(File.Exists(backup.ManifestPath));
        await using (LocalStoreDbContext copy = harness.Store.CreateContext(restoredDatabase))
        {
            CachedEntity entity = await copy.CachedEntities.SingleAsync();
            Assert.Equal(clientUuid, entity.ClientUuid);
            Assert.Equal(save.PayloadJson, entity.PayloadJson);
            OutboxOperation operation = await copy.OutboxOperations.SingleAsync();
            Assert.Equal(save.Envelope.OperationId, operation.OperationId);
            Assert.Equal("Pending", operation.Status);
            Assert.Equal(0, operation.AttemptCount);
            Assert.Equal(
                operation.EnvelopeJson,
                (await copy.LocalChangeLog.SingleAsync(item => item.OperationId == operation.OperationId)).PayloadJson);
            Assert.Equal("synthetic-cursor-in-backup", (await copy.SyncCheckpoints.SingleAsync()).Cursor);
            Assert.Equal(303L, (await copy.SyncCheckpoints.SingleAsync()).LastCommittedChangeId);
            Assert.Equal("PendingResolution", (await copy.SyncConflicts.SingleAsync()).Status);
            Assert.Equal(2, await copy.ClientIdentityMap.CountAsync());
            Assert.Equal(1, await copy.LocalUsers.CountAsync());
            Assert.Equal(1, await copy.LocalSessions.CountAsync());
            Assert.True(await copy.AuditEntries.CountAsync() >= 2);
        }

        SyncServiceResponse liveStillUsable = await harness.Client.SendAsync(
            RepositoryCommands.Search,
            new SearchEntitiesRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                Query = "Synthetic Display",
                Limit = 20
            },
            session);

        Assert.Single(ReadPayload<EntityListResponse>(liveStillUsable).Items);
        Assert.DoesNotContain(Marker, string.Join('\n', harness.LogMessages), StringComparison.Ordinal);
    }

    [Fact]
    public async Task RestoredBackupDatabase_PassesSqliteIntegrityChecksAndKeepsEverySyncTable()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        await harness.SeedUserAsync("synthetic-integrity-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-integrity-user", Marker);
        await harness.Client.SendAsync(RepositoryCommands.Save, NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()), session);
        BackupResponse backup = ReadPayload<BackupResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("integrity-backups") },
            session));
        string restoredDatabase = harness.GetPath("integrity-restore", "device.db");

        ReadPayload<RestoreResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            new RestoreRequest
            {
                BackupDirectory = backup.DirectoryPath,
                DestinationDatabasePath = restoredDatabase,
                DestinationAttachmentDirectory = harness.GetPath("integrity-restore", "attachments")
            },
            session));

        string tables;
        await using (SqliteConnection connection = new($"Data Source={restoredDatabase};Mode=ReadOnly;Pooling=False"))
        {
            await connection.OpenAsync();
            await using (SqliteCommand integrity = new("PRAGMA integrity_check;", connection))
            {
                Assert.Equal("ok", (await integrity.ExecuteScalarAsync())?.ToString());
            }

            await using (SqliteCommand quickCheck = new("PRAGMA quick_check;", connection))
            {
                Assert.Equal("ok", (await quickCheck.ExecuteScalarAsync())?.ToString());
            }

            await using SqliteCommand schema = new(
                "SELECT name FROM sqlite_master WHERE type = 'table';",
                connection);
            await using DbDataReader reader = await schema.ExecuteReaderAsync();
            StringBuilder names = new();
            while (await reader.ReadAsync())
            {
                names.Append(reader.GetString(0)).Append('\n');
            }

            tables = names.ToString();
        }

        Assert.Contains("cached_entities", tables, StringComparison.Ordinal);
        Assert.Contains("outbox_operations", tables, StringComparison.Ordinal);
        Assert.Contains("local_change_log", tables, StringComparison.Ordinal);
        Assert.Contains("sync_conflicts", tables, StringComparison.Ordinal);
        Assert.Contains("sync_checkpoints", tables, StringComparison.Ordinal);
        Assert.Contains("client_identity_map", tables, StringComparison.Ordinal);
        Assert.Contains("local_users", tables, StringComparison.Ordinal);
        Assert.Contains("local_sessions", tables, StringComparison.Ordinal);
        Assert.Contains("audit_entries", tables, StringComparison.Ordinal);
        await using LocalStoreDbContext live = harness.Store.CreateContext();
        await using LocalStoreDbContext copy = harness.Store.CreateContext(restoredDatabase);
        Assert.Equal(await live.CachedEntities.CountAsync(), await copy.CachedEntities.CountAsync());
        Assert.Equal(await live.OutboxOperations.CountAsync(), await copy.OutboxOperations.CountAsync());
        Assert.Equal(await live.LocalChangeLog.CountAsync(), await copy.LocalChangeLog.CountAsync());
    }

    [Fact]
    public async Task RestoreThroughIpc_OverExistingDestinationOrMissingBackup_IsRejectedAndLiveWorkSurvives()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        await harness.SeedUserAsync("synthetic-refusal-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-refusal-user", Marker);
        SaveEntityRequest save = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());
        ReadPayload<SaveEntityResponse>(await harness.Client.SendAsync(RepositoryCommands.Save, save, session));
        BackupResponse backup = ReadPayload<BackupResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("refusal-backups") },
            session));

        SyncServiceResponse overLiveDatabase = await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            new RestoreRequest
            {
                BackupDirectory = backup.DirectoryPath,
                DestinationDatabasePath = harness.Store.LiveDatabasePath,
                DestinationAttachmentDirectory = harness.GetPath("refusal-attachments")
            },
            session);
        SyncServiceResponse existingAttachments = await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            new RestoreRequest
            {
                BackupDirectory = backup.DirectoryPath,
                DestinationDatabasePath = harness.GetPath("safe-restore", "device.db"),
                DestinationAttachmentDirectory = harness.GetPath("refusal-backups")
            },
            session);
        SyncServiceResponse missingBackup = await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            new RestoreRequest
            {
                BackupDirectory = harness.GetPath("no-such-backup"),
                DestinationDatabasePath = harness.GetPath("missing-restore", "device.db"),
                DestinationAttachmentDirectory = harness.GetPath("missing-restore", "attachments")
            },
            session);
        SyncServiceResponse savedAfterRejections = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);

        Assert.Equal("storage_unavailable", overLiveDatabase.Error?.Code);
        Assert.Equal("storage_unavailable", existingAttachments.Error?.Code);
        Assert.False(missingBackup.Success);
        Assert.Equal("storage_unavailable", missingBackup.Error?.Code);
        Assert.True(savedAfterRejections.Success, savedAfterRejections.Error?.Code);
        Assert.True(File.Exists(harness.Store.LiveDatabasePath));
        Assert.False(File.Exists(harness.GetPath("missing-restore", "device.db")));
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(2, await context.CachedEntities.CountAsync());
        Assert.Equal(2, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
        Assert.Equal(save.PayloadJson, (await context.CachedEntities
            .SingleAsync(item => item.ClientUuid == save.Envelope.Entity.ClientUuid)).PayloadJson);
    }

    [Fact]
    public async Task BackupThroughIpc_RecordsAuditRowsAndIsRepeatableWithoutLosingOutboxWork()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        await harness.SeedUserAsync("synthetic-repeat-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-repeat-user", Marker);
        ReadPayload<SaveEntityResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session));

        BackupResponse first = ReadPayload<BackupResponse>(await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("repeat-backups") },
            session));
        SyncServiceResponse second = await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("repeat-backups") },
            session);
        SyncServiceResponse deniedWithoutBackupPermission = await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("denied-backups") },
            await LoginWithoutBackupPermissionAsync(harness));

        Assert.True(first.DirectoryPath.StartsWith(harness.GetPath("repeat-backups"), StringComparison.Ordinal));
        Assert.True(second.Success, second.Error?.Code);
        Assert.Equal("permission_denied", deniedWithoutBackupPermission.Error?.Code);
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(1, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
        Assert.Equal(2, await context.AuditEntries.CountAsync(item => item.PermissionUsed == LocalPermissions.Backup));
        Assert.Equal(0, await context.AuditEntries.CountAsync(item => item.PermissionUsed == LocalPermissions.Restore));
        Assert.True(Directory.GetFileSystemEntries(first.DirectoryPath).Length >= 2);
    }

    [Fact]
    public void SyncServiceStore_DelegatesBackupAndRestoreToIntegrityCheckedLocalStoreBackupService()
    {
        string desktopApp = FindDesktopAppDirectory();
        string syncStore = File.ReadAllText(
            Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Storage", "SyncServiceStore.cs"));
        string backupService = File.ReadAllText(
            Path.Combine(desktopApp, "src", "Alhayah.LocalData", "Services", "LocalStoreBackupService.cs"));
        string[] localDataTests = Directory.GetFiles(
                Path.Combine(desktopApp, "tests", "Alhayah.LocalData.Tests"),
                "*.cs",
                SearchOption.TopDirectoryOnly)
            .Select(File.ReadAllText)
            .ToArray();
        string localDataTestSource = string.Join(Environment.NewLine, localDataTests);

        Assert.Contains("new LocalStoreBackupService", syncStore, StringComparison.Ordinal);
        Assert.Contains("CreateBackupAsync", syncStore, StringComparison.Ordinal);
        Assert.Contains("RestoreBackupAsync", syncStore, StringComparison.Ordinal);
        Assert.Contains("PRAGMA integrity_check", backupService, StringComparison.Ordinal);
        Assert.Contains("Sha256", backupService, StringComparison.Ordinal);
        Assert.Contains("manifest.FormatVersion != FormatVersion", backupService, StringComparison.Ordinal);
        Assert.Contains("Backup manifest paths must be relative.", backupService, StringComparison.Ordinal);
        Assert.Contains("IsPathRooted", backupService, StringComparison.Ordinal);
        Assert.Contains("fullPath.StartsWith(prefix", backupService, StringComparison.Ordinal);
        Assert.Contains("File.Replace", backupService + File.ReadAllText(
            Path.Combine(desktopApp, "src", "Alhayah.SyncService", "Configuration", "SyncSettingsStore.cs")),
            StringComparison.Ordinal);
        Assert.Contains("RestoreBackupAsync_WithTamperedAttachmentHash_DoesNotProduceDestination", localDataTestSource, StringComparison.Ordinal);
        Assert.Contains("RestoreBackupAsync_OverLiveDatabaseOrAttachments_IsRejected", localDataTestSource, StringComparison.Ordinal);
        Assert.Contains("BackupAndRestore_WithOpenStoreAndEncryptedAttachment_RestoresRowsOutboxAndContent", localDataTestSource, StringComparison.Ordinal);
    }

    [Fact]
    public async Task RestoreThroughIpc_StillRequiresAuthenticationAndCannotBeInvokedAnonymously()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync();
        RestoreRequest request = new()
        {
            BackupDirectory = harness.GetPath("unused"),
            DestinationDatabasePath = harness.GetPath("unused-restore", "device.db"),
            DestinationAttachmentDirectory = harness.GetPath("unused-restore", "attachments")
        };

        SyncServiceResponse anonymousRestore = await harness.Client.SendAsync(
            RepositoryCommands.Restore,
            request,
            session: null);
        SyncServiceResponse anonymousBackup = await harness.Client.SendAsync(
            RepositoryCommands.Backup,
            new BackupRequest { DestinationDirectory = harness.GetPath("unused-backups") },
            session: null);

        Assert.Equal("unauthorized", anonymousRestore.Error?.Code);
        Assert.Equal("unauthorized", anonymousBackup.Error?.Code);
        Assert.False(Directory.Exists(harness.GetPath("unused-restore")));
        Assert.False(Directory.Exists(harness.GetPath("unused-backups")));
    }

    private static async Task<Alhayah.Contracts.Ipc.LocalSession> LoginWithoutBackupPermissionAsync(SyncServiceIpcHarness harness)
    {
        await harness.SeedUserAsync("synthetic-restore-reader", Marker, LocalPermissions.Read, LocalPermissions.Restore);
        return await harness.LoginAsync("synthetic-restore-reader", Marker);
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
        PayloadJson = "{\"displayName\":\"Synthetic Display\",\"privateNote\":\"" + Marker + "\"}",
        SearchText = "Synthetic Display"
    };

    private static T ReadPayload<T>(SyncServiceResponse response)
    {
        Assert.True(response.Success, response.Error?.Code);
        Assert.NotNull(response.Payload);
        return response.Payload.Value.Deserialize<T>(SyncServiceIpcHarness.JsonOptions)
            ?? throw new InvalidDataException("The synthetic backup response payload is empty.");
    }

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
