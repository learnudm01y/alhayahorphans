using System.IO;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class ReportQueryTests
{
    [Fact]
    public async Task AidReport_ComputesExactCountsTotalsAndDateFiltersOfflineViaIpc()
    {
        await using ReportHarness h = await ReportHarness.CreateAsync("local:primary");
        h.Seed("AidOperation", new { aidType = "سلة غذائية", amount = 100.50m, currencyCode = "ILS", occurredAtUtc = "2026-12-01T08:00:00Z" }, SyncStateCodes.Sent, "local:1", new DateTimeOffset(2026, 12, 5, 10, 0, 0, TimeSpan.Zero));
        h.Seed("AidOperation", new { aidType = "كسوة شتاء", amount = 250.25m, currencyCode = "ILS", occurredAtUtc = "2026-12-10T09:00:00Z" }, SyncStateCodes.Queued, null, null);
        h.Seed("AidOperation", new { aidType = "دواء", amount = 50.00m, currencyCode = "USD", occurredAtUtc = "2026-12-12T12:00:00Z" }, SyncStateCodes.Held, null, null);

        ReportResult all = await h.Reports.RunAsync(ReportKind.AidOperations);

        Assert.Equal(3, all.TotalCount);
        Assert.Equal(2, all.PendingCount);
        Assert.Equal(2, all.ProvisionalCount);
        Assert.NotNull(all.LastSyncedAtUtc);
        Assert.Equal(350.75m, all.CurrencyTotals.Single(t => t.CurrencyCode == "ILS").TotalAmount);
        Assert.Equal(50.00m, all.CurrencyTotals.Single(t => t.CurrencyCode == "USD").TotalAmount);

        ReportResult filtered = await h.Reports.RunAsync(ReportKind.AidOperations, new ReportFilter(
            FromUtc: new DateTimeOffset(2026, 12, 9, 0, 0, 0, TimeSpan.Zero),
            CurrencyCode: "ILS",
            IncludePendingOnly: true));

        Assert.Equal(1, filtered.TotalCount);
        Assert.Equal("كسوة شتاء", filtered.Rows[0].Cell("aidType"));
        Assert.Equal(250.25m, Assert.Single(filtered.CurrencyTotals).TotalAmount);
    }

    [Fact]
    public async Task ReportQueryService_RequiresMatchingSourceAndReadPermissionsAndUsesNoDirectSqliteOrHttp()
    {
        await using ReportHarness h = await ReportHarness.CreateAsync("local:primary");
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => h.Reports.RunAsync(ReportKind.Registrations));

        string source = await File.ReadAllTextAsync(Path.Combine(
            AppContext.BaseDirectory, "..", "..", "..", "..", "..", "src", "Alhayah.Desktop", "Services", "Reporting", "ReportQueryService.cs"));
        Assert.DoesNotContain("SqliteConnection", source, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("HttpClient", source, StringComparison.OrdinalIgnoreCase);
    }

    private sealed class ReportHarness : IAsyncDisposable
    {
        private readonly FakeSyncServiceHost _host = new() { EnforcePermissions = true };
        private readonly Dictionary<Guid, (RepositoryEntity Entity, string SyncState, DateTimeOffset? LastSynced)> _rows = [];
        private LocalSession _session = null!;

        public SyncServiceClient Client { get; private set; } = null!;
        public LocalAuthService Authentication { get; private set; } = null!;
        public ReportQueryService Reports { get; private set; } = null!;

        public static async Task<ReportHarness> CreateAsync(string sourceId)
        {
            ReportHarness h = new();
            h._session = IpcTestData.NewSession([LocalPermissions.Read, LocalPermissions.Query]) with { SourceId = sourceId };
            h._host.Handler = h.HandleAsync;
            h.Client = IpcTestData.CreateClient(h._host);
            h.Authentication = new LocalAuthService(h.Client);
            h.Reports = new ReportQueryService(h.Client, h.Authentication);
            await h.Authentication.LoginAsync(new LoginRequest
            {
                UserName = "synthetic-user",
                Password = "synthetic-test-only",
                DeviceId = h._session.DeviceId,
                SourceId = sourceId
            });
            return h;
        }

        public void Seed(string entityType, object payload, string syncState, string? canonicalId, DateTimeOffset? lastSynced)
        {
            Guid id = Guid.NewGuid();
            _rows[id] = (new RepositoryEntity
            {
                SourceId = _session.SourceId,
                EntityType = entityType,
                ClientUuid = id,
                CanonicalId = canonicalId,
                PayloadJson = JsonSerializer.Serialize(payload),
                RowVersion = "1",
                CreatedAtUtc = DateTimeOffset.UtcNow,
                UpdatedAtUtc = DateTimeOffset.UtcNow
            }, syncState, lastSynced);
        }

        private Task<SyncServiceResponse> HandleAsync(SyncServiceRequest request, CancellationToken cancellationToken) =>
            Task.FromResult(Respond(request));

        private SyncServiceResponse Respond(SyncServiceRequest request)
        {
            if (request.Command == SyncServiceCommands.Login)
            {
                return _host.Ok(request, _session);
            }

            if (request.Command == RepositoryCommands.Query)
            {
                QueryEntitiesRequest q = request.Payload.Deserialize<QueryEntitiesRequest>()!;
                RepositoryEntity[] items = _rows.Values
                    .Select(v => v.Entity)
                    .Where(e => e.SourceId == q.SourceId && e.EntityType == q.EntityType)
                    .ToArray();
                return _host.Ok(request, new EntityListResponse
                {
                    Items = items.Skip(q.Skip).Take(q.Take).ToArray(),
                    TotalCount = items.Length
                });
            }

            if (request.Command == RepositoryCommands.EntityState)
            {
                EntityStateRequest req = request.Payload.Deserialize<EntityStateRequest>()!;
                (RepositoryEntity entity, string syncState, DateTimeOffset? synced) = _rows[req.ClientUuid];
                return _host.Ok(request, new EntityStateResponse
                {
                    ClientUuid = req.ClientUuid,
                    CanonicalId = entity.CanonicalId,
                    RowVersion = entity.RowVersion,
                    IdentityState = syncState == SyncStateCodes.Held ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready,
                    SyncState = syncState,
                    LastSuccessfulSourcePullAtUtc = synced,
                    Provenance = new EntityStateProvenance
                    {
                        SourceId = entity.SourceId,
                        DeviceId = "synthetic-device",
                        CreatedAtUtc = entity.UpdatedAtUtc,
                        UpdatedAtUtc = entity.UpdatedAtUtc
                    },
                    References = [],
                    Attachments = new AttachmentSummary()
                });
            }

            return _host.Error(request, "unsupported");
        }

        public ValueTask DisposeAsync()
        {
            return ValueTask.CompletedTask;
        }
    }
}
