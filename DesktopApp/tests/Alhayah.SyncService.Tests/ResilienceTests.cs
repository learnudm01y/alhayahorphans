using LocalSession = Alhayah.Contracts.Ipc.LocalSession;
using System.Buffers.Binary;
using System.IO.Pipes;
using System.Net.Security;
using System.Security.Cryptography;
using System.Security.Cryptography.X509Certificates;
using System.Security.Principal;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.LocalData.Data;
using Alhayah.SyncService;
using Alhayah.SyncService.Connectors;
using Alhayah.SyncService.Ipc;
using Alhayah.SyncService.Outbox;
using Alhayah.SyncService.Services;
using Alhayah.SyncService.Storage;
using Alhayah.SyncService.Synchronization;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Logging.Abstractions;
using Xunit;

namespace Alhayah.SyncService.Tests;

public sealed class ResilienceTests
{
    private const string LaravelSource = "laravel:synthetic";
    private const string HarnessSource = "laravel:synthetic-a";
    private const string Marker = "synthetic-resilience-marker";

    private static readonly DateTimeOffset Start = DateTimeOffset.Parse("2026-11-26T09:00:00Z");

    [Fact]
    public async Task WorkerManagedHost_KeepsServingAndPersistingAfterEveryClientExits()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(
            channels: [new SyntheticSyncChannel(LaravelSource)]);
        await harness.SeedUserAsync("synthetic-worker-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-worker-user", Marker);
        string pipeName = $"Alhayah.Tests.Worker.{Guid.NewGuid():N}";
        NamedPipeHostOptions options = new()
        {
            PipeName = pipeName,
            AllowedSids = [WindowsIdentity.GetCurrent().User!.Value],
            RequestTimeout = TimeSpan.FromSeconds(10)
        };
        TestLogSink logs = new();
        await using NamedPipeHost uiIndependentHost = new(
            options,
            harness.Handlers,
            new WindowsNamedPipeAccepter(options),
            logs.CreateLogger<NamedPipeHost>());
        Worker worker = new(harness.Store, uiIndependentHost, logs.CreateLogger<Worker>());
        TestIpcClient serviceSideClient = new(pipeName);

        await worker.StartAsync(CancellationToken.None);

        Assert.True(uiIndependentHost.IsRunning);
        for (int uiProcess = 0; uiProcess < 3; uiProcess++)
        {
            SyncServiceResponse saved = await serviceSideClient.SendAsync(
                RepositoryCommands.Save,
                NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
                session);
            Assert.True(saved.Success, saved.Error?.Code);
            await ExitUiProcessAsync(pipeName);
            Assert.True(uiIndependentHost.IsRunning);
        }

        SyncServiceResponse searched = await serviceSideClient.SendAsync(
            RepositoryCommands.Search,
            new SearchEntitiesRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                Query = "Synthetic Display",
                Limit = 20
            },
            session);
        SyncServiceResponse synced = await serviceSideClient.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);
        Guid offlineAfterStop = Guid.NewGuid();
        await worker.StopAsync(CancellationToken.None);
        Assert.False(uiIndependentHost.IsRunning);
        Assert.Equal(3, ReadPayload<EntityListResponse>(searched).Items.Count);
        Assert.Equal("Pending", ReadPayload<SynchronizeNowResult>(synced).Status);
        Exception? refusedAfterStop = await Record.ExceptionAsync(() => serviceSideClient.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(offlineAfterStop, Guid.NewGuid()),
            session));
        Assert.NotNull(refusedAfterStop);
        Assert.True(
            refusedAfterStop is TimeoutException or IOException,
            $"The stopped host failed with {refusedAfterStop?.GetType().Name} instead of refusing the pipe connection.");
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(3, await context.CachedEntities.CountAsync());
        Assert.Equal(3, await context.OutboxOperations.CountAsync());
        Assert.All(
            await context.OutboxOperations.ToArrayAsync(),
            operation => Assert.Equal("Pending", operation.Status));
        Assert.Contains(logs.Messages, message => message.Contains("27201:", StringComparison.Ordinal));
        Assert.Contains(logs.Messages, message => message.Contains("27202:", StringComparison.Ordinal));
    }

    [Fact]
    public async Task ClientVanishesMidRequest_ServiceStaysRunningAndServesTheNextClient()
    {
        GateCommandHandler handler = new();
        string pipeName = $"Alhayah.Tests.Vanish.{Guid.NewGuid():N}";
        NamedPipeHostOptions options = new()
        {
            PipeName = pipeName,
            AllowedSids = [WindowsIdentity.GetCurrent().User!.Value],
            RequestTimeout = TimeSpan.FromSeconds(10)
        };
        TestLogSink logs = new();
        await using NamedPipeHost host = new(
            options,
            handler,
            new WindowsNamedPipeAccepter(options),
            logs.CreateLogger<NamedPipeHost>());
        await host.StartAsync(CancellationToken.None);

        await AbandonRequestAsync(pipeName);
        await handler.Entered.WaitAsync(TimeSpan.FromSeconds(5));
        Assert.True(handler.ReleaseGate.TrySetResult());

        Assert.True(host.IsRunning);
        SyncServiceResponse nextClient = await new TestIpcClient(pipeName).SendAsync(
            RepositoryCommands.Read,
            new ReadEntityRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                ClientUuid = Guid.NewGuid()
            },
            session: null);
        string messages = string.Join('\n', logs.Messages);

        Assert.True(nextClient.Success, nextClient.Error?.Code);
        Assert.DoesNotContain(Marker, messages, StringComparison.Ordinal);
        Assert.DoesNotContain("payload", messages, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("internal_error", nextClient.Error?.Code ?? string.Empty, StringComparison.Ordinal);
    }

    [Fact]
    public async Task ServiceRestart_ReusesLocalSessionAndResumesOutboxWithoutDuplicateCommit()
    {
        string root = Path.Combine(Path.GetTempPath(), $"Alhayah.Resilience.Restart.{Guid.NewGuid():N}");
        Guid operationId = Guid.NewGuid();
        Guid clientUuid = Guid.NewGuid();
        LocalSession session;
        try
        {
            await using (SyncServiceIpcHarness first = await SyncServiceIpcHarness.CreateAsync(root, [new SyntheticSyncChannel(LaravelSource)]))
            {
                first.PreserveRootOnDispose = true;
                await first.SeedUserAsync("synthetic-restart-user", Marker, TestPermissions.All);
                session = await first.LoginAsync("synthetic-restart-user", Marker);
                SyncServiceResponse saved = await first.Client.SendAsync(
                    RepositoryCommands.Save,
                    NewCreateRequest(operationId, clientUuid),
                    session);
                Assert.True(saved.Success, saved.Error?.Code);
                ManualTimeProvider time = new(Start);
                SequencedTransport transport = new(LaravelSource);
                transport.EnqueueFailure(new IOException("Synthetic outage before acknowledgement."));
                OutboxPassResult failed = await CreateProcessor(first.Store, transport, time)
                    .ProcessPendingAsync(CancellationToken.None);

                Assert.Equal(1, failed.PendingCount);
                Assert.Equal(Start.AddSeconds(1), failed.NextRetryAtUtc);
                Assert.Empty(transport.Confirmed);
            }

            await using SyncServiceIpcHarness restarted = await SyncServiceIpcHarness.CreateAsync(root, [new SyntheticSyncChannel(LaravelSource)]);
            SyncServiceResponse searchAfterRestart = await restarted.Client.SendAsync(
                RepositoryCommands.Search,
                new SearchEntitiesRequest
                {
                    SourceId = LaravelSource,
                    EntityType = "synthetic.entity",
                    Query = "Synthetic Display",
                    Limit = 20
                },
                session);
            SyncServiceResponse readAfterRestart = await restarted.Client.SendAsync(
                RepositoryCommands.Read,
                new ReadEntityRequest
                {
                    SourceId = LaravelSource,
                    EntityType = "synthetic.entity",
                    ClientUuid = clientUuid
                },
                session);

            Assert.Single(ReadPayload<EntityListResponse>(searchAfterRestart).Items);
            Assert.Equal(clientUuid, ReadPayload<ReadEntityResponse>(readAfterRestart).Entity!.ClientUuid);
            ManualTimeProvider resumedTime = new(Start.AddSeconds(2));
            SequencedTransport resumed = new(LaravelSource);
            OutboxPassResult resent = await CreateProcessor(restarted.Store, resumed, resumedTime)
                .ProcessPendingAsync(CancellationToken.None);

            Assert.Equal(1, resent.SentCount);
            Assert.Equal([operationId], resumed.Attempted);
            Assert.Equal([operationId], resumed.Confirmed);
            await using LocalStoreDbContext verification = restarted.Store.CreateContext();
            OutboxOperation operation = await verification.OutboxOperations.SingleAsync();
            Assert.Equal("Sent", operation.Status);
            // The outage attempt is counted, so the resumed delivery is the second attempt on the same row.
            Assert.Equal(2, operation.AttemptCount);
            Assert.Equal(1, await verification.LocalChangeLog.CountAsync(item => item.OperationId == operationId));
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
    public async Task MidBatchTransportFailure_StopsTheBatchAndNeverTouchesLaterOperations()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid[] clientUuids = [Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid()];
        Guid[] operationIds = [Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid()];
        for (int index = 0; index < operationIds.Length; index++)
        {
            await harness.SeedCreateAsync(HarnessSource, operationIds[index], clientUuids[index], Start.AddMinutes(index));
        }

        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(HarnessSource);
        transport.Enqueue((_, _) => Task.FromResult(true));
        transport.EnqueueFailure(new IOException("Synthetic mid-batch outage."));
        OutboxProcessor processor = CreateProcessor(harness.Store, transport, time);

        OutboxPassResult interrupted = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, interrupted.SentCount);
        Assert.Equal(1, interrupted.PendingCount);
        Assert.Equal(Start.AddSeconds(1), interrupted.NextRetryAtUtc);
        Assert.Equal([operationIds[0], operationIds[1]], transport.Attempted);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Dictionary<Guid, (string Status, int Attempts)> state = await context.OutboxOperations.ToDictionaryAsync(
                item => item.OperationId,
                item => (item.Status, item.AttemptCount));
            Assert.Equal(("Sent", 1), state[operationIds[0]]);
            Assert.Equal(("Pending", 1), state[operationIds[1]]);
            Assert.Equal(("Pending", 0), state[operationIds[2]]);
            Assert.Equal(("Pending", 0), state[operationIds[3]]);
            Assert.Equal(4, await context.CachedEntities.CountAsync());
        }

        time.Advance(TimeSpan.FromSeconds(1));
        OutboxPassResult replayed = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(3, replayed.SentCount);
        Assert.Equal(4, transport.Attempted.Count);
        Assert.Equal(4, transport.Confirmed.Count);
        Assert.Equal(4, transport.Confirmed.Distinct().Count());
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(4, await verification.OutboxOperations.CountAsync(item => item.Status == "Sent"));
        Assert.Equal(4, await verification.LocalChangeLog.CountAsync());
        Assert.Equal(4, await verification.AuditEntries.CountAsync());
    }

    [Fact]
    public async Task CrashAfterCommittingBatchAcknowledgement_CompletesBatchWithoutReplayingSentWork()
    {
        CommitCrashInterceptor crash = new();
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync(crash);
        Guid[] operationIds = [Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid()];
        for (int index = 0; index < operationIds.Length; index++)
        {
            await harness.SeedCreateAsync(HarnessSource, operationIds[index], Guid.NewGuid(), Start.AddMinutes(index));
        }

        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(HarnessSource);
        OutboxProcessor processor = CreateProcessor(harness.Store, transport, time);
        crash.ArmAfterCommit();

        OutboxPassResult crashed = await processor.ProcessPendingAsync(CancellationToken.None);
        OutboxPassResult secondPass = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(2, crashed.SentCount);
        Assert.Equal(0, secondPass.SentCount);
        Assert.Equal(operationIds, transport.Attempted);
        Assert.Equal(operationIds, transport.Confirmed);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(3, await verification.OutboxOperations.CountAsync(item => item.Status == "Sent"));
        Assert.Equal(0, await verification.OutboxOperations.CountAsync(item => item.Status != "Sent"));
        Assert.All(
            await verification.OutboxOperations.ToArrayAsync(),
            operation => Assert.Equal(1, operation.AttemptCount));
        Assert.Equal(3, await verification.CachedEntities.CountAsync());
        Assert.Equal(3, await verification.LocalChangeLog.CountAsync());
    }

    [Fact]
    public async Task UnconfirmedServerResponse_LeavesOperationPendingForIdempotentReplay()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid operationId = Guid.NewGuid();
        await harness.SeedCreateAsync(HarnessSource, operationId, Guid.NewGuid());
        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(HarnessSource);
        transport.EnqueueUnconfirmed();
        OutboxProcessor processor = CreateProcessor(harness.Store, transport, time);

        OutboxPassResult unconfirmed = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(0, unconfirmed.SentCount);
        Assert.Equal(1, unconfirmed.PendingCount);
        Assert.Equal(Start.AddSeconds(1), unconfirmed.NextRetryAtUtc);
        Assert.Empty(transport.Confirmed);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation operation = await context.OutboxOperations.SingleAsync();
            Assert.Equal("Pending", operation.Status);
            Assert.Equal(1, operation.AttemptCount);
        }

        time.Advance(TimeSpan.FromSeconds(1));
        OutboxPassResult replayed = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, replayed.SentCount);
        Assert.Equal([operationId, operationId], transport.Attempted);
        Assert.Single(transport.Confirmed);
    }

    [Fact]
    public async Task DuplicateSubmissionOfTheSameOperation_KeepsOnePendingOutboxAndChangeLogRow()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(
            channels: [new SyntheticSyncChannel(LaravelSource)]);
        await harness.SeedUserAsync("synthetic-duplicate-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-duplicate-user", Marker);
        SaveEntityRequest request = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());

        SyncServiceResponse first = await harness.Client.SendAsync(RepositoryCommands.Save, request, session);
        SyncServiceResponse replay = await harness.Client.SendAsync(RepositoryCommands.Save, request, session);
        SyncServiceResponse sameEntityNewOperation = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), request.Envelope.Entity.ClientUuid),
            session);

        Assert.True(first.Success, first.Error?.Code);
        Assert.True(replay.Success, replay.Error?.Code);
        Assert.False(sameEntityNewOperation.Success);
        Assert.Equal("operation_rejected", sameEntityNewOperation.Error?.Code);
        Guid operationId = request.Envelope.OperationId;
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.Equal(1, await context.CachedEntities.CountAsync());
            OutboxOperation operation = await context.OutboxOperations.SingleAsync();
            Assert.Equal(operationId, operation.OperationId);
            Assert.Equal("Pending", operation.Status);
            LocalChangeLogEntry change = await context.LocalChangeLog.SingleAsync(
                item => item.OperationId == operationId);
            Assert.Equal(operation.EnvelopeJson, change.PayloadJson);
            Assert.Equal(1, await context.ClientIdentityMap.CountAsync());
        }

        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(LaravelSource);
        OutboxPassResult result = await CreateProcessor(harness.Store, transport, time)
            .ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, result.SentCount);
        Assert.Equal([operationId], transport.Attempted);
        Assert.Single(transport.Confirmed);
    }

    [Fact]
    public async Task RepeatedTransientFailures_ProduceMonotonicBoundedBackoffAndStopAfterSuccess()
    {
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid operationId = Guid.NewGuid();
        await harness.SeedCreateAsync(HarnessSource, operationId, Guid.NewGuid());
        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(HarnessSource);
        OutboxProcessor processor = CreateProcessor(harness.Store, transport, time);
        int[] delaySeconds = [1, 2, 4, 8, 8];

        foreach (int delay in delaySeconds)
        {
            transport.EnqueueFailure(new TimeoutException("Synthetic timeout."));
            OutboxPassResult pass = await processor.ProcessPendingAsync(CancellationToken.None);
            Assert.Equal(0, pass.SentCount);
            Assert.Equal(1, pass.PendingCount);
            Assert.Equal(time.UtcNow.AddSeconds(delay), pass.NextRetryAtUtc);
            time.Advance(TimeSpan.FromSeconds(delay));
        }

        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            OutboxOperation operation = await context.OutboxOperations.SingleAsync();
            Assert.Equal(delaySeconds.Length, operation.AttemptCount);
            Assert.Equal("Pending", operation.Status);
        }

        OutboxPassResult success = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(1, success.SentCount);
        Assert.Equal(delaySeconds.Length + 1, transport.Attempted.Count);
        Assert.Equal([operationId], transport.Confirmed);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal("Sent", (await verification.OutboxOperations.SingleAsync()).Status);
    }

    [Fact]
    public void CertificatePinValidator_AcceptsPinnedAndRolledOverCertificatesAndRejectsUntrustedOnes()
    {
        using X509Certificate2 current = CreateSelfSignedCertificate("CN=synthetic-current");
        using X509Certificate2 rolledOver = CreateSelfSignedCertificate("CN=synthetic-rolled-over");
        using X509Certificate2 untrusted = CreateSelfSignedCertificate("CN=synthetic-untrusted");
        string currentPin = CertificatePinValidator.ComputeSpkiPin(current);
        string previousPin = CertificatePinValidator.ComputeSpkiPin(rolledOver);
        CertificatePinValidator rotating = new(currentPin, previousPin);

        Assert.True(rotating.Validate(current, SslPolicyErrors.None));
        Assert.True(rotating.Validate(rolledOver, SslPolicyErrors.None));
        Assert.False(rotating.Validate(untrusted, SslPolicyErrors.None));
        Assert.False(rotating.Validate(current, SslPolicyErrors.RemoteCertificateChainErrors));
        Assert.False(rotating.Validate(certificate: null, SslPolicyErrors.None));
        Assert.False(new CertificatePinValidator(currentPin).Validate(rolledOver, SslPolicyErrors.None));
        Assert.Equal(currentPin, CertificatePinValidator.ComputeSpkiPin(current));
        Assert.NotEqual(currentPin, CertificatePinValidator.ComputeSpkiPin(untrusted));
    }

    [Fact]
    public async Task CertificatePinMismatch_PreservesCachedWorkAndKeepsTheOutboxRowPending()
    {
        LaravelSyncException pinMismatch = new("certificate_pin_mismatch", "Synthetic pin mismatch.");
        Assert.IsAssignableFrom<IOException>(pinMismatch);
        await using SynchronizationTestHarness harness = await SynchronizationTestHarness.CreateAsync();
        Guid clientUuid = Guid.NewGuid();
        Guid operationId = Guid.NewGuid();
        SyncEnvelope envelope = await harness.SeedCreateAsync(HarnessSource, operationId, clientUuid);
        ManualTimeProvider time = new(Start);
        SequencedTransport transport = new(HarnessSource);
        transport.EnqueueFailure(pinMismatch);
        OutboxProcessor processor = CreateProcessor(harness.Store, transport, time);

        OutboxPassResult blocked = await processor.ProcessPendingAsync(CancellationToken.None);

        Assert.Equal(0, blocked.SentCount);
        Assert.Equal(1, blocked.PendingCount);
        Assert.Equal(envelope.OperationId, operationId);
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            Assert.NotNull(await context.CachedEntities.SingleOrDefaultAsync(item => item.ClientUuid == clientUuid));
            OutboxOperation operation = await context.OutboxOperations.SingleAsync();
            Assert.Equal("Pending", operation.Status);
            Assert.Equal(1, operation.AttemptCount);
        }

        time.Advance(TimeSpan.FromSeconds(1));
        OutboxPassResult afterTrustedCertificate = await processor.ProcessPendingAsync(CancellationToken.None);
        Assert.Equal(1, afterTrustedCertificate.SentCount);
        Assert.Equal([operationId], transport.Confirmed);
    }

    [Fact]
    public async Task ChangedEndpointAndPins_PreserveCachedDataOutboxCheckpointsAndIdentityMap()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(
            channels: [new SyntheticSyncChannel(LaravelSource)]);
        await harness.SeedUserAsync("synthetic-endpoint-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-endpoint-user", Marker);
        SaveEntityRequest save = NewCreateRequest(Guid.NewGuid(), Guid.NewGuid());
        ReadPayload<SaveEntityResponse>(await harness.Client.SendAsync(RepositoryCommands.Save, save, session));
        await using (LocalStoreDbContext context = harness.Store.CreateContext())
        {
            context.SyncCheckpoints.Add(new SyncCheckpoint
            {
                SourceId = LaravelSource,
                Channel = "changes",
                Cursor = "synthetic-cursor-before-change",
                LastCommittedChangeId = 42,
                UpdatedAtUtc = Start
            });
            context.ClientIdentityMap.Add(new ClientIdentityMappingEntity
            {
                ClientUuid = Guid.NewGuid(),
                EntityType = "synthetic.entity",
                CanonicalId = "SYNTH-42",
                CreatedAtUtc = Start,
                ResolvedAtUtc = Start
            });
            await context.SaveChangesAsync();
        }

        SyncServiceResponse saveSettings = await harness.Client.SendAsync(
            SyncServiceCommands.SaveSettings,
            new SaveConnectionSettingsRequest
            {
                Settings = new ConnectionSettingsData
                {
                    ConnectionName = "synthetic-rotated-connection",
                    LaravelEndpoint = "https://rotated.synthetic.invalid/api",
                    LocalServerEndpoint = "https://rotated-local.synthetic.invalid:9443",
                    LaravelSpkiSha256Pin = new string('E', 64),
                    PreviousLaravelSpkiSha256Pin = new string('F', 64),
                    LocalServerSpkiSha256Pin = new string('1', 64),
                    RequestTimeoutSeconds = 15,
                    SynchronizationEnabled = true
                }
            },
            session);
        SyncServiceResponse malformedPin = await harness.Client.SendAsync(
            SyncServiceCommands.SaveSettings,
            new SaveConnectionSettingsRequest
            {
                Settings = new ConnectionSettingsData
                {
                    ConnectionName = "synthetic-invalid-pin",
                    LaravelEndpoint = "https://second.synthetic.invalid/api",
                    LocalServerEndpoint = "https://second-local.synthetic.invalid:9443",
                    LaravelSpkiSha256Pin = "not-a-64-character-pin",
                    LocalServerSpkiSha256Pin = new string('2', 64),
                    RequestTimeoutSeconds = 15,
                    SynchronizationEnabled = true
                }
            },
            session);
        SyncServiceResponse syncNow = await harness.Client.SendAsync(
            SyncServiceCommands.SynchronizeNow,
            new SynchronizeNowRequest { SourceId = LaravelSource },
            session);
        SyncServiceResponse readAgain = await harness.Client.SendAsync(
            RepositoryCommands.Read,
            new ReadEntityRequest
            {
                SourceId = LaravelSource,
                EntityType = "synthetic.entity",
                ClientUuid = save.Envelope.Entity.ClientUuid
            },
            session);

        Assert.True(saveSettings.Success, saveSettings.Error?.Code);
        Assert.False(malformedPin.Success);
        Assert.Equal("invalid_request", malformedPin.Error?.Code);
        Assert.Equal("Pending", ReadPayload<SynchronizeNowResult>(syncNow).Status);
        Assert.NotNull(ReadPayload<ReadEntityResponse>(readAgain).Entity);
        string settingsFile = await File.ReadAllTextAsync(harness.SettingsFilePath);
        Assert.Contains("https://rotated.synthetic.invalid/api", settingsFile, StringComparison.Ordinal);
        Assert.DoesNotContain("https://second.synthetic.invalid/api", settingsFile, StringComparison.Ordinal);
        await using LocalStoreDbContext verification = harness.Store.CreateContext();
        Assert.Equal(1, await verification.CachedEntities.CountAsync());
        Assert.Equal(1, await verification.OutboxOperations.CountAsync());
        Assert.Equal(2, await verification.ClientIdentityMap.CountAsync());
        SyncCheckpoint checkpoint = await verification.SyncCheckpoints.SingleAsync();
        Assert.Equal("synthetic-cursor-before-change", checkpoint.Cursor);
        Assert.Equal(42L, checkpoint.LastCommittedChangeId);
    }

    [Fact]
    public async Task SyncChannelFaults_AreReportedButNeverBlockLocalSaveOrSearchThroughIpc()
    {
        await using SyncServiceIpcHarness harness = await SyncServiceIpcHarness.CreateAsync(
            channels:
            [
                new SyntheticSyncChannel(LaravelSource)
                {
                    CheckFault = new IOException("Synthetic unreachable host."),
                    SynchronizeFault = new IOException("Synthetic unreachable host.")
                }
            ]);
        await harness.SeedUserAsync("synthetic-faulty-user", Marker, TestPermissions.All);
        LocalSession session = await harness.LoginAsync("synthetic-faulty-user", Marker);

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
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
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
        SyncServiceResponse savedAfterFault = await harness.Client.SendAsync(
            RepositoryCommands.Save,
            NewCreateRequest(Guid.NewGuid(), Guid.NewGuid()),
            session);
        SyncServiceResponse conflicts = await harness.Client.SendAsync(
            SyncServiceCommands.ListConflicts,
            new EmptyRequest(),
            session);

        Assert.False(check.Success);
        Assert.Equal("storage_unavailable", check.Error?.Code);
        Assert.False(syncNow.Success);
        Assert.Equal("storage_unavailable", syncNow.Error?.Code);
        Assert.True(saved.Success, saved.Error?.Code);
        Assert.Single(ReadPayload<EntityListResponse>(searched).Items);
        Assert.True(savedAfterFault.Success, savedAfterFault.Error?.Code);
        Assert.True(conflicts.Success, conflicts.Error?.Code);
        await using LocalStoreDbContext context = harness.Store.CreateContext();
        Assert.Equal(2, await context.CachedEntities.CountAsync());
        Assert.Equal(2, await context.OutboxOperations.CountAsync(item => item.Status == "Pending"));
        Assert.Equal(0, await context.SyncConflicts.CountAsync());
    }

    [Fact]
    public void SyncServiceBootstrap_IsHostedAsAWindowsServiceWithoutAnyUiDependency()
    {
        string desktopApp = FindDesktopAppDirectory();
        string syncService = Path.Combine(desktopApp, "src", "Alhayah.SyncService");
        string program = File.ReadAllText(Path.Combine(syncService, "Program.cs"));
        string worker = File.ReadAllText(Path.Combine(syncService, "Worker.cs"));
        string project = File.ReadAllText(Path.Combine(syncService, "Alhayah.SyncService.csproj"));
        string[] sources = Directory.GetFiles(syncService, "*.cs", SearchOption.AllDirectories)
            .Where(path => !path.Contains($"{Path.DirectorySeparatorChar}obj{Path.DirectorySeparatorChar}", StringComparison.Ordinal))
            .Where(path => !path.Contains($"{Path.DirectorySeparatorChar}bin{Path.DirectorySeparatorChar}", StringComparison.Ordinal))
            .Where(path => !path.EndsWith("ResilienceTests.cs", StringComparison.Ordinal))
            .ToArray();
        string allSource = string.Join(Environment.NewLine, sources.Select(File.ReadAllText));

        Assert.NotEmpty(sources);
        Assert.Contains("AddWindowsService(options => options.ServiceName = SyncServiceProtocol.DefaultServiceName)", program, StringComparison.Ordinal);
        Assert.Contains("AddHostedService<Worker>()", program, StringComparison.Ordinal);
        Assert.Contains("SyncServiceProtocol.DefaultPipeName", program, StringComparison.Ordinal);
        Assert.DoesNotContain("Alhayah.Desktop", project, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("UseWPF", project, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("Application.Current", allSource, StringComparison.Ordinal);
        Assert.Contains("await _storeInitializer.InitializeAsync(cancellationToken)", worker, StringComparison.Ordinal);
        Assert.Contains("await _pipeHost.StartAsync(cancellationToken)", worker, StringComparison.Ordinal);
        Assert.Equal("AlhayahSyncService", SyncServiceProtocol.DefaultServiceName);
        Assert.Equal("Alhayah.SyncService", SyncServiceProtocol.DefaultPipeName);
        Assert.Contains(
            "SyncServiceProtocol.DefaultPipeName",
            File.ReadAllText(Path.Combine(desktopApp, "src", "Alhayah.Desktop", "Services", "SyncServiceClient.cs")),
            StringComparison.Ordinal);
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
        PayloadJson = "{\"displayName\":\"Synthetic Display\",\"syntheticValue\":7}",
        SearchText = "Synthetic Display 7"
    };

    private static OutboxProcessor CreateProcessor(
        ISyncServiceStore store,
        IOutboxTransport transport,
        TimeProvider time) => new(
            store,
            transport,
            new RetryPolicy(
                new RetryOptions
                {
                    InitialDelay = TimeSpan.FromSeconds(1),
                    MaximumDelay = TimeSpan.FromSeconds(8)
                },
                () => 0.5),
            time,
            NullLogger<OutboxProcessor>.Instance);

    private static T ReadPayload<T>(SyncServiceResponse response)
    {
        Assert.True(response.Success, response.Error?.Code);
        Assert.NotNull(response.Payload);
        return response.Payload.Value.Deserialize<T>(SyncServiceIpcHarness.JsonOptions)
            ?? throw new InvalidDataException("The synthetic response payload is empty.");
    }

    private static async Task ExitUiProcessAsync(string pipeName)
    {
        await using NamedPipeClientStream uiProcess = new(
            ".",
            pipeName,
            PipeDirection.InOut,
            PipeOptions.Asynchronous,
            TokenImpersonationLevel.Identification);
        await uiProcess.ConnectAsync(2_000, CancellationToken.None);
        await uiProcess.DisposeAsync();
    }

    private static async Task AbandonRequestAsync(string pipeName)
    {
        SyncServiceRequest request = new()
        {
            RequestId = Guid.NewGuid(),
            ProtocolVersion = SyncServiceProtocol.Version,
            Command = RepositoryCommands.Search,
            SessionId = null,
            SessionProof = null,
            Payload = JsonSerializer.SerializeToElement(new { searchText = Marker })
        };
        byte[] frame = JsonSerializer.SerializeToUtf8Bytes(request, SyncServiceJson.Options);
        byte[] prefix = new byte[4];
        BinaryPrimitives.WriteInt32LittleEndian(prefix, frame.Length);
        await using NamedPipeClientStream client = new(
            ".",
            pipeName,
            PipeDirection.InOut,
            PipeOptions.Asynchronous,
            TokenImpersonationLevel.Identification);
        await client.ConnectAsync(2_000, CancellationToken.None);
        await client.WriteAsync(prefix, CancellationToken.None);
        await client.WriteAsync(frame, CancellationToken.None);
        await client.FlushAsync(CancellationToken.None);
        await client.DisposeAsync();
    }

    private static X509Certificate2 CreateSelfSignedCertificate(string subject)
    {
        using RSA key = RSA.Create(2048);
        CertificateRequest request = new(
            subject,
            key,
            HashAlgorithmName.SHA256,
            RSASignaturePadding.Pkcs1);
        request.CertificateExtensions.Add(new X509KeyUsageExtension(
            X509KeyUsageFlags.DigitalSignature | X509KeyUsageFlags.KeyEncipherment,
            critical: false));
        return request.CreateSelfSigned(DateTimeOffset.UtcNow.AddDays(-1), DateTimeOffset.UtcNow.AddDays(1));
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

    private sealed class SequencedTransport(string sourceId) : IConfirmableOutboxTransport
    {
        private readonly Queue<Func<OutboxDelivery, CancellationToken, Task<bool>>> _steps = new();

        public string SourceId { get; } = sourceId;

        public List<Guid> Attempted { get; } = [];

        public List<Guid> Confirmed { get; } = [];

        public void Enqueue(Func<OutboxDelivery, CancellationToken, Task<bool>> step) => _steps.Enqueue(step);

        public void EnqueueFailure(Exception exception) => Enqueue((_, _) => Task.FromException<bool>(exception));

        public void EnqueueUnconfirmed() => Enqueue((_, _) => Task.FromResult(false));

        public async Task<bool> TrySendAsync(OutboxDelivery delivery, CancellationToken cancellationToken)
        {
            Attempted.Add(delivery.OperationId);
            bool confirmed = _steps.Count > 0
                ? await _steps.Dequeue()(delivery, cancellationToken).ConfigureAwait(false)
                : true;
            if (confirmed)
            {
                Confirmed.Add(delivery.OperationId);
            }

            return confirmed;
        }

        public async Task SendAsync(OutboxDelivery delivery, CancellationToken cancellationToken)
        {
            if (!await TrySendAsync(delivery, cancellationToken).ConfigureAwait(false))
            {
                throw new LaravelSyncException("operation_pending", "The synthetic operation remains pending.");
            }
        }
    }

    private sealed class GateCommandHandler : ILocalStoreCommandHandler
    {
        private readonly TaskCompletionSource _entered = new(TaskCreationOptions.RunContinuationsAsynchronously);

        public TaskCompletionSource ReleaseGate { get; } = new(TaskCreationOptions.RunContinuationsAsynchronously);

        public Task Entered => _entered.Task;

        public async Task<object> HandleAsync(SyncServiceRequest request, CancellationToken cancellationToken)
        {
            _entered.TrySetResult();
            await ReleaseGate.Task.WaitAsync(TimeSpan.FromSeconds(10), cancellationToken).ConfigureAwait(false);
            return new AcknowledgedResponse { Acknowledged = true };
        }
    }
}
