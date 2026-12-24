using System.IO;
using System.IO.Compression;
using System.Text.Json;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Services.Printing;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class ReportAcceptanceTests
{
    [Fact]
    public async Task OfflineReportingReconciliationAndExportPipeline_WorksEndToEndViaIpc()
    {
        FakeSyncServiceHost host = new() { EnforcePermissions = true };
        LocalSession session = IpcTestData.NewSession([LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.ResolveConflicts]) with
        {
            SourceId = "local:primary"
        };

        Guid syncedAidId = Guid.NewGuid();
        Guid pendingVoucherId = Guid.NewGuid();
        Guid conflictExpenseId = Guid.NewGuid();
        DateTimeOffset lastSync = new(2026, 12, 20, 8, 30, 0, TimeSpan.Zero);

        RepositoryEntity[] entities =
        [
            new()
            {
                SourceId = "local:primary",
                EntityType = "AidOperation",
                ClientUuid = syncedAidId,
                CanonicalId = $"local:{syncedAidId:N}",
                PayloadJson = JsonSerializer.Serialize(new { aidType = "سلة غذائية", amount = 80m, currencyCode = "ILS", occurredAtUtc = "2026-12-19T10:00:00Z" }),
                RowVersion = "2",
                CreatedAtUtc = DateTimeOffset.UtcNow,
                UpdatedAtUtc = lastSync
            },
            new()
            {
                SourceId = "local:primary",
                EntityType = "Voucher",
                ClientUuid = pendingVoucherId,
                CanonicalId = null,
                PayloadJson = JsonSerializer.Serialize(new { serialNumber = "V-01", beneficiaryNameSnapshot = "أسرة محمود", amount = 150m, currencyCode = "ILS", issuedAtUtc = "2026-12-21T09:00:00Z" }),
                RowVersion = "1",
                CreatedAtUtc = DateTimeOffset.UtcNow,
                UpdatedAtUtc = DateTimeOffset.UtcNow
            },
            new()
            {
                SourceId = "local:primary",
                EntityType = "Expense",
                ClientUuid = conflictExpenseId,
                CanonicalId = null,
                PayloadJson = JsonSerializer.Serialize(new { category = "مواصلات", amount = 40m, currencyCode = "ILS", incurredAtUtc = "2026-12-21T11:00:00Z" }),
                RowVersion = "1",
                CreatedAtUtc = DateTimeOffset.UtcNow,
                UpdatedAtUtc = DateTimeOffset.UtcNow
            }
        ];

        host.Handler = (req, _) =>
        {
            if (req.Command == SyncServiceCommands.Login)
            {
                return Task.FromResult(host.Ok(req, session));
            }

            if (req.Command == RepositoryCommands.Query)
            {
                QueryEntitiesRequest q = req.Payload.Deserialize<QueryEntitiesRequest>()!;
                RepositoryEntity[] matched = entities.Where(e => e.SourceId == q.SourceId && e.EntityType == q.EntityType).ToArray();
                return Task.FromResult(host.Ok(req, new EntityListResponse { Items = matched, TotalCount = matched.Length }));
            }

            if (req.Command == RepositoryCommands.EntityState)
            {
                EntityStateRequest s = req.Payload.Deserialize<EntityStateRequest>()!;
                string state = s.ClientUuid == syncedAidId
                    ? SyncStateCodes.Sent
                    : s.ClientUuid == conflictExpenseId ? SyncStateCodes.Conflict : SyncStateCodes.Queued;
                return Task.FromResult(host.Ok(req, new EntityStateResponse
                {
                    ClientUuid = s.ClientUuid,
                    CanonicalId = s.ClientUuid == syncedAidId ? $"local:{syncedAidId:N}" : null,
                    RowVersion = "1",
                    IdentityState = IdentityStateCodes.Ready,
                    SyncState = state,
                    HasConflict = state == SyncStateCodes.Conflict,
                    LastSuccessfulSourcePullAtUtc = s.ClientUuid == syncedAidId ? lastSync : null,
                    References = [],
                    Attachments = new AttachmentSummary()
                }));
            }

            if (req.Command == SyncServiceCommands.ListConflicts)
            {
                return Task.FromResult(host.Ok(req, new ConflictListResponse { Items = [] }));
            }

            return Task.FromResult(host.Error(req, "unsupported"));
        };

        SyncServiceClient client = IpcTestData.CreateClient(host);
        LocalAuthService auth = new(client);
        await auth.LoginAsync(new LoginRequest { UserName = "synthetic-user", Password = "synthetic-test-only", DeviceId = session.DeviceId, SourceId = "local:primary" });

        ReportQueryService queryService = new(client, auth);
        ReconciliationReportService reconciliation = new(queryService, client, auth);
        ReconciliationReport recon = await reconciliation.BuildAsync();

        Assert.False(recon.IsClean);
        Assert.Equal(3, recon.TotalChecked);
        Assert.Equal(1, recon.SyncedCount);
        Assert.Equal(1, recon.PendingCount);
        Assert.Equal(1, recon.ConflictCount);
        Assert.Equal(lastSync, recon.LastSyncedAtUtc);

        ReportResult vouchersReport = await queryService.RunAsync(ReportKind.Vouchers);
        ZipReportExporter zipExporter = new(new CsvReportExporter(), new ExcelReportExporter(), new PdfReportExporter());
        using MemoryStream bundle = new();
        await zipExporter.ExportBundleAsync(vouchersReport, bundle);
        bundle.Position = 0;

        using ZipArchive archive = new(bundle, ZipArchiveMode.Read);
        Assert.NotNull(archive.GetEntry("reports/vouchers.csv"));
        Assert.NotNull(archive.GetEntry("reports/vouchers.xlsx"));
        Assert.NotNull(archive.GetEntry("reports/vouchers.pdf"));
        Assert.NotNull(archive.GetEntry("manifest.json"));

        PrintService printService = new(new QrCodeService());
        A4LayoutMetrics metrics = printService.ComputeA4LayoutMetrics(1.25);
        Assert.Equal(4, metrics.CardBoundsDip.Count);
    }
}
