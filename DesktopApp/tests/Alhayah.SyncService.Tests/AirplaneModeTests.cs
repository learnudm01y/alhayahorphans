using LocalSession = Alhayah.Contracts.Ipc.LocalSession;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Conflicts;
using Alhayah.SyncService.Identity;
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
        await harness.SeedUserWithGrantsAsync(
            "synthetic-two-source-user",
            Marker,
            [new LocalSourcePermissionGrant { SourceId = LocalSource, Permissions = [LocalPermissions.ManageSettings] }],
            TestPermissions.All);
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
    public async Task Sponsorship_RetryAfterRestart_UsesDurableReceiptAndRejectsChangedRequest()
    {
        string root = Path.Combine(Path.GetTempPath(), $"Alhayah.Sponsorship.Restart.{Guid.NewGuid():N}");
        SaveEntityRequest save = NewSponsorshipRequest();
        LocalSession session;
        try
        {
            await using (SyncServiceIpcHarness before = await SyncServiceIpcHarness.CreateAsync(root))
            {
                before.PreserveRootOnDispose = true;
                await before.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
                session = await before.LoginAsync("synthetic-sponsorship", Marker);
                ReadPayload<SaveEntityResponse>(await before.Client.SendAsync(RepositoryCommands.Save, save, session));
            }
            await using SyncServiceIpcHarness after = await SyncServiceIpcHarness.CreateAsync(root);
            RepositoryEntity replay = ReadPayload<SaveEntityResponse>(await after.Client.SendAsync(RepositoryCommands.Save, save, session)).Entity;
            Assert.Equal(save.Envelope.Entity.ClientUuid, replay.ClientUuid);
            SyncServiceResponse collision = await after.Client.SendAsync(RepositoryCommands.Save,
                save with { PayloadJson = "{\"notes\":\"changed request\"}" }, session);
            Assert.False(collision.Success);
            Assert.Equal("operation_id_reused", collision.Error?.Code);
            await using LocalStoreDbContext context = after.Store.CreateContext();
            Assert.Equal(1, await context.CachedEntities.CountAsync());
            Assert.Equal(1, await context.OutboxOperations.CountAsync());
            Assert.Equal(1, await context.LocalChangeLog.CountAsync());
            Assert.Equal(1, await context.ClientIdentityMap.CountAsync());
            SyncEnvelope committed = JsonSerializer.Deserialize<SyncEnvelope>((await context.OutboxOperations.SingleAsync()).EnvelopeJson)!;
            Assert.Equal("synthetic-before", committed.ExtensionData!["desktopSponsorshipCreatePayload"].GetProperty("identity_number").GetString());
            Assert.Equal(64, committed.ExtensionData["desktopSaveRequestSha256"].GetString()!.Length);
        }
        finally
        {
            if (Directory.Exists(root)) Directory.Delete(root, recursive: true);
        }
    }

    [Fact]
    public async Task Save_WithClientSuppliedInternalKeys_StoresOnlyServiceOwnedMetadata()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-ipc-boundary", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-ipc-boundary", Marker);
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        string spoofedReceipt = new('a', 64);
        SaveEntityRequest template = NewCreateRequest(operationId, clientUuid);
        SaveEntityRequest save = template with
        {
            Envelope = template.Envelope with
            {
                ExtensionData = new Dictionary<string, JsonElement>
                {
                    [SyncRequestMetadata.Receipt] = JsonSerializer.SerializeToElement(spoofedReceipt),
                    [SyncRequestMetadata.LocalRequestBody] = JsonSerializer.SerializeToElement("POST /synthetic/smuggled"),
                    [SyncRequestMetadata.LocalRequestPath] = JsonSerializer.SerializeToElement("/synthetic/smuggled"),
                    [SyncRequestMetadata.CreatePayloadSnapshot] = JsonSerializer.SerializeToElement(new { displayName = "spoofed-snapshot" }),
                    ["syntheticClientKey"] = JsonSerializer.SerializeToElement("kept")
                }
            }
        };

        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session));

        await using LocalStoreDbContext context = h.Store.CreateContext();
        OutboxOperation stored = await context.OutboxOperations.SingleAsync(item => item.OperationId == operationId);
        SyncEnvelope committed = JsonSerializer.Deserialize<SyncEnvelope>(stored.EnvelopeJson)!;
        Assert.NotEqual(spoofedReceipt, committed.ExtensionData![SyncRequestMetadata.Receipt].GetString());
        Assert.Equal(64, committed.ExtensionData[SyncRequestMetadata.Receipt].GetString()!.Length);
        Assert.False(committed.ExtensionData.ContainsKey(SyncRequestMetadata.LocalRequestBody));
        Assert.False(committed.ExtensionData.ContainsKey(SyncRequestMetadata.LocalRequestPath));
        Assert.Equal(
            "Synthetic Display",
            committed.ExtensionData[SyncRequestMetadata.CreatePayloadSnapshot].GetProperty("displayName").GetString());
        Assert.Equal("kept", committed.ExtensionData["syntheticClientKey"].GetString());
        Assert.DoesNotContain("spoofed-snapshot", stored.EnvelopeJson, StringComparison.Ordinal);
        Assert.DoesNotContain("smuggled", stored.EnvelopeJson, StringComparison.Ordinal);
        LocalChangeLogEntry change = await context.LocalChangeLog.SingleAsync(item => item.OperationId == operationId);
        Assert.Equal(stored.EnvelopeJson, change.PayloadJson);
    }

    [Fact]
    public async Task Save_WithReceiptOfAnotherCommittedOperation_DoesNotReplayThatOperation()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-ipc-replay", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-ipc-replay", Marker);
        Guid operationId = Guid.NewGuid();
        Guid firstUuid = Guid.NewGuid();
        Guid secondUuid = Guid.NewGuid();
        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(
            RepositoryCommands.Save, NewCreateRequest(operationId, firstUuid), session));
        string storedReceipt;
        await using (LocalStoreDbContext context = h.Store.CreateContext())
        {
            OutboxOperation committed = await context.OutboxOperations.SingleAsync(item => item.OperationId == operationId);
            storedReceipt = JsonSerializer.Deserialize<SyncEnvelope>(committed.EnvelopeJson)!
                .ExtensionData![SyncRequestMetadata.Receipt].GetString()!;
        }

        SaveEntityRequest collisionRequest = NewCreateRequest(operationId, secondUuid) with
        {
            PayloadJson = "{\"displayName\":\"Synthetic Second\",\"syntheticValue\":22}",
            SearchText = "Synthetic Second 22"
        };
        SyncServiceResponse collision = await h.Client.SendAsync(
            RepositoryCommands.Save,
            collisionRequest with
            {
                Envelope = collisionRequest.Envelope with
                {
                    ExtensionData = new Dictionary<string, JsonElement>
                    {
                        [SyncRequestMetadata.Receipt] = JsonSerializer.SerializeToElement(storedReceipt)
                    }
                }
            },
            session);

        Assert.False(collision.Success);
        await using LocalStoreDbContext verification = h.Store.CreateContext();
        Assert.Equal(1, await verification.OutboxOperations.CountAsync());
        Assert.Equal(1, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(1, await verification.CachedEntities.CountAsync());
        Assert.Equal(firstUuid, (await verification.CachedEntities.SingleAsync()).ClientUuid);
    }

    [Fact]
    public async Task Sponsorship_StalePatchDoesNotWrite_AndCriticalityIsEnforcedByService()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-sponsorship", Marker);
        SaveEntityRequest create = NewSponsorshipRequest();
        RepositoryEntity original = ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, create, session)).Entity;
        SaveEntityRequest update = new()
        {
            Envelope = create.Envelope with
            {
                OperationId = Guid.NewGuid(), OperationType = SyncOperationType.Update, RowVersion = original.RowVersion,
                OccurredAtUtc = Start.AddMinutes(1),
                Patches = [new FieldPatch
                {
                    FieldName = "identity_number", BaseValue = JsonSerializer.SerializeToElement("synthetic-before"),
                    LocalValue = JsonSerializer.SerializeToElement("synthetic-after"), Criticality = FieldCriticality.Mergeable
                }]
            },
            SearchText = "synthetic-after"
        };
        RepositoryEntity changed = ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, update, session)).Entity;
        SyncServiceResponse stale = await h.Client.SendAsync(RepositoryCommands.Save,
            update with { Envelope = update.Envelope with { OperationId = Guid.NewGuid() } }, session);
        Assert.Equal("version_mismatch", stale.Error?.Code);
        await using LocalStoreDbContext context = h.Store.CreateContext();
        Assert.Equal(2, await context.OutboxOperations.CountAsync());
        Assert.Equal(2, await context.LocalChangeLog.CountAsync());
        OutboxOperation stored = await context.OutboxOperations.SingleAsync(item => item.OperationId == update.Envelope.OperationId);
        FieldPatch patch = Assert.Single(JsonSerializer.Deserialize<SyncEnvelope>(stored.EnvelopeJson)!.Patches);
        Assert.Equal(FieldCriticality.Critical, patch.Criticality);
        Assert.Equal("synthetic-before", patch.BaseValue!.Value.GetString());
        using JsonDocument payload = JsonDocument.Parse(changed.PayloadJson);
        Assert.Equal("preserve", payload.RootElement.GetProperty("future_field").GetString());
        Assert.Equal(2, payload.RootElement.GetProperty("sponsors").GetArrayLength());
        Assert.DoesNotContain(h.LogMessages, message => message.Contains("synthetic-after", StringComparison.Ordinal));
    }

    [Fact]
    public async Task Sponsorship_CriticalConflictKeepsLocalDataAndRequiresReview()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-sponsorship", Marker);
        SaveEntityRequest save = NewSponsorshipRequest();
        RepositoryEntity local = ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session)).Entity;
        await using (LocalStoreDbContext context = h.Store.CreateContext())
        {
            ConflictQueue queue = new(TimeProvider.System);
            await queue.HoldAsync(context, LaravelSource, new HoldConflictRequest
            {
                EntityType = EntityTypes.Sponsorship, ClientUuid = local.ClientUuid, ConflictClass = ConflictClass.CriticalField,
                RemotePayloadJson = "{\"identity_number\":\"synthetic-remote\"}", RemoteRowVersion = "remote-row",
                Patches = [new FieldPatch
                {
                    FieldName = "identity_number", BaseValue = JsonSerializer.SerializeToElement("synthetic-base"),
                    LocalValue = JsonSerializer.SerializeToElement("synthetic-before"),
                    RemoteValue = JsonSerializer.SerializeToElement("synthetic-remote"), Criticality = FieldCriticality.Critical
                }]
            }, CancellationToken.None);
        }
        EntityStateResponse state = ReadPayload<EntityStateResponse>(await h.Client.SendAsync(RepositoryCommands.EntityState,
            new EntityStateRequest { SourceId = LaravelSource, EntityType = EntityTypes.Sponsorship, ClientUuid = local.ClientUuid }, session));
        Assert.True(state.HasConflict);
        Assert.Equal(SyncStateCodes.Conflict, state.SyncState);
        Assert.Equal("CriticalField", state.ConflictClass);
        await using LocalStoreDbContext stored = h.Store.CreateContext();
        Assert.Equal(local.PayloadJson, (await stored.CachedEntities.SingleAsync()).PayloadJson);
        Assert.Equal("Held", (await stored.OutboxOperations.SingleAsync()).Status);
        Assert.Equal("PendingReview", (await stored.SyncConflicts.SingleAsync()).Status);
    }

    [Fact]
    public async Task Sponsorship_PendingReferenceResolvesWithoutDuplicatingCacheOrRetry()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-sponsorship", Marker);
        SaveEntityRequest sponsor = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());
        sponsor = sponsor with { Envelope = sponsor.Envelope with { Entity = sponsor.Envelope.Entity with { EntityType = "laravel.sponsors" } } };
        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, sponsor, session));
        SaveEntityRequest save = NewSponsorshipRequest();
        save = save with { Envelope = save.Envelope with { Entity = save.Envelope.Entity with
        {
            References = [new EntityReference
            {
                FieldName = "sponsor_id", TargetEntityType = "laravel.sponsors",
                TargetClientUuid = sponsor.Envelope.Entity.ClientUuid, Kind = EntityReferenceKind.Field
            }]
        } } };
        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session));
        EntityStateRequest query = new() { ClientUuid = save.Envelope.Entity.ClientUuid, EntityType = EntityTypes.Sponsorship, SourceId = LaravelSource };
        EntityStateResponse pending = ReadPayload<EntityStateResponse>(await h.Client.SendAsync(RepositoryCommands.EntityState, query, session));
        Assert.Equal(IdentityStateCodes.PendingReference, Assert.Single(pending.References).State);
        ClientIdentityMapStore identities = new(h.Store, TimeProvider.System);
        await identities.ApplyPushResultsAsync([new LaravelPushOperationResult
        {
            OperationId = sponsor.Envelope.OperationId, ClientUuid = sponsor.Envelope.Entity.ClientUuid,
            CanonicalId = "73", RowVersion = "server-row-1", BaseVersion = 1, Status = "applied"
        }], CancellationToken.None);
        EntityStateResponse resolved = ReadPayload<EntityStateResponse>(await h.Client.SendAsync(RepositoryCommands.EntityState, query, session));
        Assert.Equal("73", Assert.Single(resolved.References).TargetCanonicalId);
        Assert.Equal(IdentityStateCodes.Ready, resolved.References[0].State);
        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session));
        await using LocalStoreDbContext context = h.Store.CreateContext();
        Assert.Equal(2, await context.CachedEntities.CountAsync());
        Assert.Equal(2, await context.ClientIdentityMap.CountAsync());
        Assert.Equal(2, await context.OutboxOperations.CountAsync());
        Assert.Equal(2, await context.LocalChangeLog.CountAsync());
        SyncEnvelope envelope = JsonSerializer.Deserialize<SyncEnvelope>((await context.OutboxOperations.SingleAsync(
            item => item.OperationId == save.Envelope.OperationId)).EnvelopeJson)!;
        Assert.Equal(save.Envelope.Entity.ClientUuid, envelope.Entity.ClientUuid);
        Assert.Equal("73", Assert.Single(envelope.Entity.References).TargetCanonicalId);
    }

    [Theory]
    [InlineData(null, null, false, false)]
    [InlineData("cursor-initial", null, false, false)]
    [InlineData("cursor-8", 8L, false, true)]
    [InlineData("cursor-8", 8L, true, false)]
    public async Task Sponsorship_LastSourcePullRequiresACommittedCheckpoint(string? cursor, long? changeId, bool reconciliation, bool known)
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-sponsorship", Marker);
        SaveEntityRequest save = NewSponsorshipRequest();
        RepositoryEntity row = ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session)).Entity;
        DateTimeOffset pulledAt = Start.AddDays(-2);
        await using (LocalStoreDbContext context = h.Store.CreateContext())
        {
            context.SyncCheckpoints.Add(new SyncCheckpoint
            {
                SourceId = LaravelSource, Channel = "changes", Cursor = cursor, LastCommittedChangeId = changeId,
                ReconciliationRequired = reconciliation, UpdatedAtUtc = pulledAt
            });
            await context.SaveChangesAsync();
        }
        EntityStateResponse state = ReadPayload<EntityStateResponse>(await h.Client.SendAsync(RepositoryCommands.EntityState,
            new EntityStateRequest { SourceId = LaravelSource, EntityType = EntityTypes.Sponsorship, ClientUuid = row.ClientUuid }, session));
        Assert.Equal(row.RowVersion, state.RowVersion);
        Assert.Equal(known ? pulledAt : (DateTimeOffset?)null, state.LastSuccessfulSourcePullAtUtc);
        Assert.NotEqual(row.UpdatedAtUtc, state.LastSuccessfulSourcePullAtUtc);
    }

    [Fact]
    public async Task Sponsorship_ForeignSourceAndLoggedOutRequestsCannotReadOrReplay()
    {
        await using SyncServiceIpcHarness h = await SyncServiceIpcHarness.CreateAsync();
        await h.SeedUserAsync("synthetic-sponsorship", Marker, TestPermissions.All);
        LocalSession session = await h.LoginAsync("synthetic-sponsorship", Marker);
        SaveEntityRequest save = NewSponsorshipRequest();
        ReadPayload<SaveEntityResponse>(await h.Client.SendAsync(RepositoryCommands.Save, save, session));
        SyncServiceResponse foreign = await h.Client.SendAsync(RepositoryCommands.Save,
            save with { Envelope = save.Envelope with { SourceId = new SyncSourceId("laravel:other") } }, session);
        Assert.Equal("unauthorized", foreign.Error?.Code);
        ReadPayload<AcknowledgedResponse>(await h.Client.SendAsync(SyncServiceCommands.Logout, new EmptyRequest(), session));
        Assert.False((await h.Client.SendAsync(RepositoryCommands.Save, save, session)).Success);
        Assert.False((await h.Client.SendAsync(RepositoryCommands.Read,
            new ReadEntityRequest { SourceId = LaravelSource, EntityType = EntityTypes.Sponsorship, ClientUuid = save.Envelope.Entity.ClientUuid }, session)).Success);
        Assert.False((await h.Client.SendAsync(RepositoryCommands.EntityState,
            new EntityStateRequest { SourceId = LaravelSource, EntityType = EntityTypes.Sponsorship, ClientUuid = save.Envelope.Entity.ClientUuid }, session: null)).Success);
    }

    private static SaveEntityRequest NewSponsorshipRequest()
    {
        SaveEntityRequest create = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());
        return create with
        {
            Envelope = create.Envelope with { Entity = create.Envelope.Entity with { EntityType = EntityTypes.Sponsorship } },
            PayloadJson = "{\"identity_number\":\"synthetic-before\",\"future_field\":\"preserve\",\"sponsors\":[7,9]}"
        };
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
