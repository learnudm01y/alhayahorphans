using System.Globalization;
using System.IO;
using System.IO.Compression;
using System.Text;
using System.Xml;

namespace Alhayah.Desktop.Services.Reporting;

public interface IExcelReportExporter
{
    Task ExportAsync(ReportResult report, Stream destination, CancellationToken token = default);
    Task ExportToFileAsync(ReportResult report, string filePath, CancellationToken token = default);
}

/// <summary>
/// Dependency-free streaming OOXML (.xlsx) exporter with RTL sheet direction,
/// Arabic headers, typed numeric cells, and summary totals.
/// </summary>
public sealed class ExcelReportExporter : IExcelReportExporter
{
    private const string SpreadsheetNs = "http://schemas.openxmlformats.org/spreadsheetml/2006/main";
    private const string RelNs = "http://schemas.openxmlformats.org/officeDocument/2006/relationships";

    public async Task ExportToFileAsync(ReportResult report, string filePath, CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(report);
        ArgumentException.ThrowIfNullOrWhiteSpace(filePath);

        string? directory = Path.GetDirectoryName(filePath);
        if (!string.IsNullOrEmpty(directory))
        {
            Directory.CreateDirectory(directory);
        }

        await using FileStream stream = new(filePath, FileMode.Create, FileAccess.Write, FileShare.None, 65536, useAsync: true);
        await ExportAsync(report, stream, token).ConfigureAwait(false);
    }

    public async Task ExportAsync(ReportResult report, Stream destination, CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(report);
        ArgumentNullException.ThrowIfNull(destination);

        using ZipArchive archive = new(destination, ZipArchiveMode.Create, leaveOpen: true, Encoding.UTF8);

        WriteStaticXml(archive, "[Content_Types].xml", ContentTypesXml);
        WriteStaticXml(archive, "_rels/.rels", RootRelsXml);
        WriteStaticXml(archive, "xl/workbook.xml", BuildWorkbookXml(SanitizeSheetName(report.Definition.TitleArabic)));
        WriteStaticXml(archive, "xl/_rels/workbook.xml.rels", WorkbookRelsXml);
        WriteStaticXml(archive, "xl/styles.xml", StylesXml);

        ZipArchiveEntry sheetEntry = archive.CreateEntry("xl/worksheets/sheet1.xml", CompressionLevel.Fastest);
        await using Stream sheetStream = sheetEntry.Open();
        XmlWriterSettings settings = new()
        {
            Async = true,
            Encoding = new UTF8Encoding(encoderShouldEmitUTF8Identifier: false),
            Indent = false
        };

        await using XmlWriter xml = XmlWriter.Create(sheetStream, settings);
        await xml.WriteStartDocumentAsync().ConfigureAwait(false);
        await xml.WriteStartElementAsync(null, "worksheet", SpreadsheetNs).ConfigureAwait(false);

        await xml.WriteStartElementAsync(null, "sheetViews", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteStartElementAsync(null, "sheetView", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "workbookViewId", null, "0").ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "rightToLeft", null, "1").ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);

        await xml.WriteStartElementAsync(null, "sheetData", SpreadsheetNs).ConfigureAwait(false);

        int rowIndex = 1;
        await WriteHeaderBannerRowAsync(xml, rowIndex++, report.Definition.TitleArabic, report.FreshnessNotice).ConfigureAwait(false);

        await xml.WriteStartElementAsync(null, "row", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "r", null, rowIndex.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);
        for (int c = 0; c < report.Definition.Columns.Count; c++)
        {
            await WriteInlineStringCellAsync(xml, ColumnRef(c, rowIndex), report.Definition.Columns[c].HeaderArabic, styleIndex: "1").ConfigureAwait(false);
        }

        await xml.WriteEndElementAsync().ConfigureAwait(false);
        rowIndex++;

        foreach (ReportRow row in report.Rows)
        {
            token.ThrowIfCancellationRequested();
            await xml.WriteStartElementAsync(null, "row", SpreadsheetNs).ConfigureAwait(false);
            await xml.WriteAttributeStringAsync(null, "r", null, rowIndex.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);

            for (int c = 0; c < report.Definition.Columns.Count; c++)
            {
                ReportColumn col = report.Definition.Columns[c];
                string cellRef = ColumnRef(c, rowIndex);
                string raw = row.Cell(col.Key);

                if (col.Kind is ReportColumnKind.CurrencyAmount or ReportColumnKind.Number &&
                    decimal.TryParse(raw, NumberStyles.Number, CultureInfo.InvariantCulture, out decimal numeric))
                {
                    string style = col.Kind == ReportColumnKind.CurrencyAmount ? "2" : "0";
                    await WriteNumberCellAsync(xml, cellRef, numeric, style).ConfigureAwait(false);
                }
                else
                {
                    await WriteInlineStringCellAsync(xml, cellRef, NeutralizeFormula(raw), styleIndex: "0").ConfigureAwait(false);
                }
            }

            await xml.WriteEndElementAsync().ConfigureAwait(false);
            rowIndex++;
        }

        rowIndex++;
        await WriteSummaryPairAsync(xml, rowIndex++, "إجمالي السجلات", report.TotalCount).ConfigureAwait(false);
        await WriteSummaryPairAsync(xml, rowIndex++, "سجلات قيد المزامنة (pending)", report.PendingCount).ConfigureAwait(false);
        await WriteSummaryPairAsync(xml, rowIndex++, "سجلات مؤقتة (provisional)", report.ProvisionalCount).ConfigureAwait(false);
        await WriteSummaryPairAsync(xml, rowIndex++, "تعارضات حرجة", report.ConflictCount).ConfigureAwait(false);

        foreach (ReportCurrencyTotal total in report.CurrencyTotals)
        {
            token.ThrowIfCancellationRequested();
            await xml.WriteStartElementAsync(null, "row", SpreadsheetNs).ConfigureAwait(false);
            await xml.WriteAttributeStringAsync(null, "r", null, rowIndex.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);
            await WriteInlineStringCellAsync(xml, ColumnRef(0, rowIndex), $"إجمالي ({total.CurrencyCode})", styleIndex: "1").ConfigureAwait(false);
            await WriteNumberCellAsync(xml, ColumnRef(1, rowIndex), total.TotalAmount, styleIndex: "2").ConfigureAwait(false);
            await WriteNumberCellAsync(xml, ColumnRef(2, rowIndex), total.RowCount, styleIndex: "0").ConfigureAwait(false);
            await xml.WriteEndElementAsync().ConfigureAwait(false);
            rowIndex++;
        }

        await xml.WriteEndElementAsync().ConfigureAwait(false); // sheetData
        await xml.WriteEndElementAsync().ConfigureAwait(false); // worksheet
        await xml.WriteEndDocumentAsync().ConfigureAwait(false);
        await xml.FlushAsync().ConfigureAwait(false);
    }

    private static async Task WriteHeaderBannerRowAsync(XmlWriter xml, int rowIndex, string title, string freshness)
    {
        await xml.WriteStartElementAsync(null, "row", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "r", null, rowIndex.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);
        await WriteInlineStringCellAsync(xml, ColumnRef(0, rowIndex), title, styleIndex: "1").ConfigureAwait(false);
        await WriteInlineStringCellAsync(xml, ColumnRef(1, rowIndex), freshness, styleIndex: "0").ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
    }

    private static async Task WriteSummaryPairAsync(XmlWriter xml, int rowIndex, string label, int count)
    {
        await xml.WriteStartElementAsync(null, "row", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "r", null, rowIndex.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);
        await WriteInlineStringCellAsync(xml, ColumnRef(0, rowIndex), label, styleIndex: "1").ConfigureAwait(false);
        await WriteNumberCellAsync(xml, ColumnRef(1, rowIndex), count, styleIndex: "0").ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
    }

    private static async Task WriteInlineStringCellAsync(XmlWriter xml, string cellRef, string text, string styleIndex)
    {
        await xml.WriteStartElementAsync(null, "c", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "r", null, cellRef).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "t", null, "inlineStr").ConfigureAwait(false);
        if (styleIndex != "0")
        {
            await xml.WriteAttributeStringAsync(null, "s", null, styleIndex).ConfigureAwait(false);
        }

        await xml.WriteStartElementAsync(null, "is", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteElementStringAsync(null, "t", SpreadsheetNs, SanitizeXmlText(text)).ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
    }

    private static async Task WriteNumberCellAsync(XmlWriter xml, string cellRef, decimal value, string styleIndex)
    {
        await xml.WriteStartElementAsync(null, "c", SpreadsheetNs).ConfigureAwait(false);
        await xml.WriteAttributeStringAsync(null, "r", null, cellRef).ConfigureAwait(false);
        if (styleIndex != "0")
        {
            await xml.WriteAttributeStringAsync(null, "s", null, styleIndex).ConfigureAwait(false);
        }

        await xml.WriteElementStringAsync(null, "v", SpreadsheetNs, value.ToString(CultureInfo.InvariantCulture)).ConfigureAwait(false);
        await xml.WriteEndElementAsync().ConfigureAwait(false);
    }

    private static void WriteStaticXml(ZipArchive archive, string entryPath, string content)
    {
        ZipArchiveEntry entry = archive.CreateEntry(entryPath, CompressionLevel.Fastest);
        using Stream stream = entry.Open();
        using StreamWriter writer = new(stream, new UTF8Encoding(false));
        writer.Write(content);
    }

    private static string ColumnRef(int zeroBasedColumn, int oneBasedRow)
    {
        int n = zeroBasedColumn + 1;
        StringBuilder sb = new(4);
        while (n > 0)
        {
            int rem = (n - 1) % 26;
            sb.Insert(0, (char)('A' + rem));
            n = (n - 1) / 26;
        }

        sb.Append(oneBasedRow.ToString(CultureInfo.InvariantCulture));
        return sb.ToString();
    }

    private static string NeutralizeFormula(string? text)
    {
        if (string.IsNullOrEmpty(text))
        {
            return string.Empty;
        }

        return text[0] is '=' or '+' or '-' or '@' ? "'" + text : text;
    }

    private static string SanitizeXmlText(string text)
    {
        StringBuilder sb = new(text.Length);
        foreach (char ch in text)
        {
            if (ch == 0x9 || ch == 0xA || ch == 0xD || (ch >= 0x20 && ch <= 0xD7FF) || (ch >= 0xE000 && ch <= 0xFFFD))
            {
                sb.Append(ch);
            }
        }

        return sb.ToString();
    }

    private static string SanitizeSheetName(string title)
    {
        char[] invalid = ['\\', '/', '?', '*', '[', ']', ':'];
        string cleaned = new(title.Where(c => !invalid.Contains(c)).ToArray());
        if (string.IsNullOrWhiteSpace(cleaned))
        {
            return "Report";
        }

        return cleaned.Length > 31 ? cleaned[..31] : cleaned;
    }

    private static string BuildWorkbookXml(string sheetName) =>
        $"""<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="{SpreadsheetNs}" xmlns:r="{RelNs}"><sheets><sheet name="{System.Security.SecurityElement.Escape(sheetName)}" sheetId="1" r:id="rId1"/></sheets></workbook>""";

    private const string ContentTypesXml =
        """<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>""";

    private const string RootRelsXml =
        """<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>""";

    private const string WorkbookRelsXml =
        """<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>""";

    private const string StylesXml =
        """<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Segoe UI"/></font><font><b/><sz val="11"/><name val="Segoe UI"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>""";
}
