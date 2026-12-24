using System.IO;
using Alhayah.Contracts.Ipc;
using System.IO.Compression;
using System.Text;
using System.Xml.Linq;
using Alhayah.Contracts.Domain;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class ExportTests
{
    [Fact]
    public async Task CsvExporter_WritesUtf8BomArabicHeadersAndNeutralizesFormulaCells()
    {
        ReportResult report = BuildSampleReport(rowCount: 3, includeFormulaInjection: true);
        CsvReportExporter exporter = new();
        using MemoryStream stream = new();

        await exporter.ExportAsync(report, stream);
        byte[] bytes = stream.ToArray();

        Assert.True(bytes.Length > 3);
        Assert.Equal(0xEF, bytes[0]);
        Assert.Equal(0xBB, bytes[1]);
        Assert.Equal(0xBF, bytes[2]);

        string text = Encoding.UTF8.GetString(bytes, 3, bytes.Length - 3);
        Assert.Contains("نوع المساعدة", text);
        Assert.Contains("'=SUM(A1:A5)", text);
        Assert.Contains("إجمالي (ILS)", text);
    }

    [Fact]
    public async Task ExcelExporter_ProducesValidRtlOoxmlWorkbookAndStreamsLargeDatasets()
    {
        ReportResult report = BuildSampleReport(rowCount: 5000, includeFormulaInjection: false);
        ExcelReportExporter exporter = new();
        using MemoryStream stream = new();

        await exporter.ExportAsync(report, stream);
        stream.Position = 0;

        using ZipArchive archive = new(stream, ZipArchiveMode.Read, leaveOpen: true);
        Assert.NotNull(archive.GetEntry("[Content_Types].xml"));
        Assert.NotNull(archive.GetEntry("xl/workbook.xml"));
        ZipArchiveEntry? sheetEntry = archive.GetEntry("xl/worksheets/sheet1.xml");
        Assert.NotNull(sheetEntry);

        using Stream sheetStream = sheetEntry!.Open();
        XDocument doc = XDocument.Load(sheetStream);
        XNamespace ns = "http://schemas.openxmlformats.org/spreadsheetml/2006/main";
        XElement? sheetView = doc.Descendants(ns + "sheetView").FirstOrDefault();
        Assert.NotNull(sheetView);
        Assert.Equal("1", sheetView!.Attribute("rightToLeft")?.Value);

        int dataRowCount = doc.Descendants(ns + "row").Count();
        Assert.True(dataRowCount >= 5002);
    }

    private static ReportResult BuildSampleReport(int rowCount, bool includeFormulaInjection)
    {
        ReportDefinition def = ReportDefinition.For(ReportKind.AidOperations);
        List<ReportRow> rows = new(rowCount);
        decimal total = 0m;
        for (int i = 0; i < rowCount; i++)
        {
            decimal amount = 10.50m;
            total += amount;
            string aidType = includeFormulaInjection && i == 0 ? "=SUM(A1:A5)" : $"مساعدة غذائية {i + 1}";
            Dictionary<string, string> cells = new(StringComparer.Ordinal)
            {
                ["clientUuid"] = Guid.NewGuid().ToString("D"),
                ["aidType"] = aidType,
                ["amount"] = amount.ToString("0.00", System.Globalization.CultureInfo.InvariantCulture),
                ["currencyCode"] = "ILS",
                ["syncState"] = "قيد الإرسال (pending)",
                ["occurredAtUtc"] = "2026-12-10 09:00"
            };
            rows.Add(new ReportRow(Guid.NewGuid(), null, "AidOperation", cells, amount, "ILS", DateTimeOffset.UtcNow, SyncStateCodes.Queued, true, true));
        }

        return new ReportResult(
            def,
            "local:primary",
            DateTimeOffset.UtcNow,
            null,
            rows,
            [new ReportCurrencyTotal("ILS", total, rowCount)],
            rowCount,
            rowCount,
            0,
            0);
    }
}
