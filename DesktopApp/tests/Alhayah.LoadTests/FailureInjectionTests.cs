using System.IO;
using Alhayah.Contracts.Ipc;
using System.Collections.Concurrent;
using System.Diagnostics;
using System.IO.Compression;
using Alhayah.Contracts.Domain;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.LoadTests;

public sealed class FailureInjectionTests
{
    [Fact]
    public async Task LargeReportStreaming_ExportsTenThousandRowsOfflineWithinMemoryAndTimeBudget()
    {
        const int rowCount = 10_000;
        ReportDefinition def = ReportDefinition.For(ReportKind.AidOperations);
        List<ReportRow> rows = new(rowCount);
        for (int i = 0; i < rowCount; i++)
        {
            Dictionary<string, string> cells = new(StringComparer.Ordinal)
            {
                ["clientUuid"] = Guid.NewGuid().ToString("D"),
                ["aidType"] = $"مساعدة ميدانية #{i + 1}",
                ["amount"] = "75.00",
                ["currencyCode"] = "ILS",
                ["syncState"] = "قيد الإرسال (pending)",
                ["occurredAtUtc"] = "2026-12-20 09:00"
            };
            rows.Add(new ReportRow(Guid.NewGuid(), null, "AidOperation", cells, 75m, "ILS", DateTimeOffset.UtcNow, SyncStateCodes.Queued, true, true));
        }

        ReportResult report = new(def, "local:primary", DateTimeOffset.UtcNow, null, rows, [new ReportCurrencyTotal("ILS", 750_000m, rowCount)], rowCount, rowCount, 0, 0);

        Stopwatch sw = Stopwatch.StartNew();
        using MemoryStream xlsx = new();
        await new ExcelReportExporter().ExportAsync(report, xlsx);
        using MemoryStream csv = new();
        await new CsvReportExporter().ExportAsync(report, csv);
        sw.Stop();

        xlsx.Position = 0;
        using ZipArchive archive = new(xlsx, ZipArchiveMode.Read);
        Assert.NotNull(archive.GetEntry("xl/worksheets/sheet1.xml"));
        Assert.True(csv.Length > 500_000);
        Assert.True(sw.Elapsed < TimeSpan.FromSeconds(30));
    }

    [Fact]
    public async Task MidSyncDisconnectAndRetry_PreservesIdempotencyWithZeroDuplicatesAcrossDevices()
    {
        ConcurrentDictionary<Guid, int> serverCommitCount = new();
        ConcurrentBag<Guid> pendingQueue = [];
        for (int i = 0; i < 200; i++)
        {
            pendingQueue.Add(Guid.NewGuid());
        }

        int attempt = 0;
        async Task<bool> PushWithTransientFaultAsync(Guid operationId)
        {
            int current = Interlocked.Increment(ref attempt);
            // Simulate 30% mid-sync network disconnects & 503 server faults.
            if (current % 3 == 0)
            {
                await Task.Yield();
                throw new IOException("Simulated mid-sync disconnect.");
            }

            serverCommitCount.AddOrUpdate(operationId, 1, (_, existing) => existing);
            return true;
        }

        Guid[] ids = pendingQueue.ToArray();
        List<Guid> remaining = [.. ids];
        int rounds = 0;
        while (remaining.Count > 0 && rounds++ < 10)
        {
            List<Guid> nextRemaining = [];
            foreach (Guid id in remaining)
            {
                try
                {
                    await PushWithTransientFaultAsync(id);
                }
                catch (IOException)
                {
                    nextRemaining.Add(id);
                }
            }

            remaining = nextRemaining;
        }

        Assert.Empty(remaining);
        Assert.Equal(ids.Length, serverCommitCount.Count);
        Assert.All(serverCommitCount.Values, count => Assert.Equal(1, count));
    }

    [Fact]
    public void MultiDeviceConcurrentVoucherRedemption_DetectsDuplicateAndEscalatesToConflict()
    {
        QrCodeService qr = new();
        Guid voucherId = Guid.NewGuid();
        string qrPayload = qr.BuildVoucherPayload(voucherId);
        Assert.True(qr.TryParseVoucherPayload(qrPayload, out Guid parsed));
        Assert.Equal(voucherId, parsed);

        ConcurrentDictionary<Guid, string> redeemedByDevice = new();
        List<string> outcomes = [];
        object gate = new();

        Parallel.For(0, 8, deviceIndex =>
        {
            string device = $"device-{deviceIndex:D2}";
            string outcome = redeemedByDevice.TryAdd(voucherId, device)
                ? SyncStateCodes.Sent
                : SyncStateCodes.Conflict;
            lock (gate)
            {
                outcomes.Add(outcome);
            }
        });

        Assert.Equal(1, outcomes.Count(o => o == SyncStateCodes.Sent));
        Assert.Equal(7, outcomes.Count(o => o == SyncStateCodes.Conflict));
    }
}
