using System.IO;
using Alhayah.Contracts.Ipc;
using System.IO.Compression;
using System.Text;
using Alhayah.Contracts.Domain;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class PdfZipTests
{
    [Fact]
    public async Task PdfExporter_GeneratesValidRtlPdfOfflineWithArabicMetadata()
    {
        ReportResult report = BuildSampleVoucherReport();
        PdfReportExporter exporter = new();
        using MemoryStream stream = new();

        await exporter.ExportAsync(report, stream);
        byte[] bytes = stream.ToArray();
        string ascii = Encoding.ASCII.GetString(bytes);

        Assert.StartsWith("%PDF-1.4", ascii, StringComparison.Ordinal);
        Assert.Contains("/Direction /R2L", ascii, StringComparison.Ordinal);
        Assert.Contains("%%EOF", ascii, StringComparison.Ordinal);
        Assert.Contains("<FEFF", ascii, StringComparison.Ordinal);
    }

    [Fact]
    public async Task ZipExporter_PackagesReportsAndApprovedAttachmentsAndRejectsPathTraversal()
    {
        ReportResult report = BuildSampleVoucherReport();
        ZipReportExporter exporter = new(new CsvReportExporter(), new ExcelReportExporter(), new PdfReportExporter());

        using MemoryStream stream = new();
        await exporter.ExportBundleAsync(report, stream,
        [
            new ZipExportAttachment("receipt-01.png", [0x89, 0x50, 0x4E, 0x47], IsApproved: true),
            new ZipExportAttachment("private-id-card.png", [0x01, 0x02], IsApproved: false)
        ]);

        stream.Position = 0;
        using ZipArchive archive = new(stream, ZipArchiveMode.Read);
        string[] names = archive.Entries.Select(e => e.FullName).ToArray();

        Assert.Contains("reports/vouchers.csv", names);
        Assert.Contains("reports/vouchers.xlsx", names);
        Assert.Contains("reports/vouchers.pdf", names);
        Assert.Contains("attachments/receipt-01.png", names);
        Assert.Contains("manifest.json", names);
        Assert.DoesNotContain("attachments/private-id-card.png", names);
        Assert.All(names, n => Assert.DoesNotContain(":\\", n, StringComparison.Ordinal));

        using MemoryStream badStream = new();
        await Assert.ThrowsAsync<InvalidOperationException>(() => exporter.ExportBundleAsync(
            report,
            badStream,
            [new ZipExportAttachment("..\\..\\secrets.txt", [1, 2, 3], IsApproved: true)]));
    }

    private static ReportResult BuildSampleVoucherReport()
    {
        ReportDefinition def = ReportDefinition.For(ReportKind.Vouchers);
        Guid id = Guid.NewGuid();
        Dictionary<string, string> cells = new(StringComparer.Ordinal)
        {
            ["clientUuid"] = id.ToString("D"),
            ["serialNumber"] = "V-1001",
            ["beneficiaryName"] = "أسرة خالد الاصطناعي",
            ["amount"] = "150.00",
            ["currencyCode"] = "ILS",
            ["syncState"] = "قيد الإرسال (pending)",
            ["occurredAtUtc"] = "2026-12-10 10:30"
        };
        ReportRow row = new(id, null, "Voucher", cells, 150m, "ILS", DateTimeOffset.UtcNow, SyncStateCodes.Queued, true, true);
        return new ReportResult(def, "local:primary", DateTimeOffset.UtcNow, null, [row], [new ReportCurrencyTotal("ILS", 150m, 1)], 1, 1, 0, 0);
    }
}
