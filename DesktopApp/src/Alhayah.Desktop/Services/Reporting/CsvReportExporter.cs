using System.Globalization;
using System.IO;
using System.Text;

namespace Alhayah.Desktop.Services.Reporting;

public interface ICsvReportExporter
{
    Task ExportAsync(ReportResult report, Stream destination, CancellationToken token = default);
    Task ExportToFileAsync(ReportResult report, string filePath, CancellationToken token = default);
}

public sealed class CsvReportExporter : ICsvReportExporter
{
    private static readonly Encoding Utf8WithBom = new UTF8Encoding(encoderShouldEmitUTF8Identifier: true);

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

        await using StreamWriter writer = new(destination, Utf8WithBom, bufferSize: 16384, leaveOpen: true);

        await writer.WriteLineAsync(string.Join(',', report.Definition.Columns.Select(c => EscapeCell(c.HeaderArabic)))).ConfigureAwait(false);

        foreach (ReportRow row in report.Rows)
        {
            token.ThrowIfCancellationRequested();
            string line = string.Join(',', report.Definition.Columns.Select(col =>
            {
                string raw = row.Cell(col.Key);
                bool numeric = col.Kind is ReportColumnKind.Number or ReportColumnKind.CurrencyAmount;
                return EscapeCell(raw, allowLeadingSign: numeric);
            }));
            await writer.WriteLineAsync(line).ConfigureAwait(false);
        }

        await writer.WriteLineAsync().ConfigureAwait(false);
        await writer.WriteLineAsync($"{EscapeCell("عدد السجلات")},{report.TotalCount.ToString(CultureInfo.InvariantCulture)}").ConfigureAwait(false);
        await writer.WriteLineAsync($"{EscapeCell("سجلات قيد المزامنة (pending)")},{report.PendingCount.ToString(CultureInfo.InvariantCulture)}").ConfigureAwait(false);
        await writer.WriteLineAsync($"{EscapeCell("سجلات مؤقتة (provisional)")},{report.ProvisionalCount.ToString(CultureInfo.InvariantCulture)}").ConfigureAwait(false);
        await writer.WriteLineAsync($"{EscapeCell("حالة المزامنة")},{EscapeCell(report.FreshnessNotice)}").ConfigureAwait(false);

        foreach (ReportCurrencyTotal total in report.CurrencyTotals)
        {
            token.ThrowIfCancellationRequested();
            await writer.WriteLineAsync(
                $"{EscapeCell($"إجمالي ({total.CurrencyCode})")},{total.TotalAmount.ToString("0.00", CultureInfo.InvariantCulture)},{total.RowCount.ToString(CultureInfo.InvariantCulture)}").ConfigureAwait(false);
        }

        await writer.FlushAsync(token).ConfigureAwait(false);
    }

    public static string EscapeCell(string? value, bool allowLeadingSign = false)
    {
        string text = value ?? string.Empty;
        if (text.Length > 0 && IsSpreadsheetFormulaPrefix(text[0], allowLeadingSign))
        {
            text = "'" + text;
        }

        bool needsQuotes = text.IndexOfAny([',', '"', '\r', '\n']) >= 0;
        if (!needsQuotes)
        {
            return text;
        }

        return "\"" + text.Replace("\"", "\"\"", StringComparison.Ordinal) + "\"";
    }

    private static bool IsSpreadsheetFormulaPrefix(char first, bool allowLeadingSign) =>
        first is '=' or '@' or '\t' or '\r' || (!allowLeadingSign && first is '+' or '-');
}
