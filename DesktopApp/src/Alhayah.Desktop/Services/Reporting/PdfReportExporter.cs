using System.Globalization;
using System.IO;
using System.IO.Compression;
using System.Text;
using System.Windows;
using System.Windows.Media;
using System.Windows.Media.Imaging;

namespace Alhayah.Desktop.Services.Reporting;

public interface IPdfReportExporter
{
    Task ExportAsync(ReportResult report, Stream destination, CancellationToken token = default);
    Task ExportToFileAsync(ReportResult report, string filePath, CancellationToken token = default);
}

/// <summary>
/// Offline Arabic RTL A4 PDF 1.4 exporter using native Windows DirectWrite shaping
/// via WPF DrawingVisual with FlateDecode page streams and UTF-16BE metadata.
/// </summary>
public sealed class PdfReportExporter : IPdfReportExporter
{
    private const double A4WidthPt = 595.28;
    private const double A4HeightPt = 841.89;
    private const double RenderDpi = 150.0;
    private const int RowsPerPage = 24;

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

        byte[] pdfBytes = await Task.Run(() => BuildPdfOnStaThread(report, token), token).ConfigureAwait(false);
        await destination.WriteAsync(pdfBytes, token).ConfigureAwait(false);
        await destination.FlushAsync(token).ConfigureAwait(false);
    }

    private static byte[] BuildPdfOnStaThread(ReportResult report, CancellationToken token)
    {
        List<RenderedPage> pages = [];
        Exception? renderFailure = null;

        Thread sta = new(() =>
        {
            try
            {
                int pageCount = Math.Max(1, (int)Math.Ceiling(report.Rows.Count / (double)RowsPerPage));
                for (int pageIndex = 0; pageIndex < pageCount; pageIndex++)
                {
                    token.ThrowIfCancellationRequested();
                    pages.Add(RenderA4Page(report, pageIndex, pageCount));
                }
            }
            catch (Exception ex)
            {
                renderFailure = ex;
            }
        });
        sta.SetApartmentState(ApartmentState.STA);
        sta.IsBackground = true;
        sta.Start();
        sta.Join();

        if (renderFailure is OperationCanceledException canceled)
        {
            throw canceled;
        }

        if (renderFailure is not null || pages.Count == 0)
        {
            return BuildMinimalTextPdf(report);
        }

        return AssembleImagePdf(report, pages);
    }

    private static RenderedPage RenderA4Page(ReportResult report, int pageIndex, int totalPages)
    {
        int pixelWidth = (int)Math.Round(A4WidthPt / 72.0 * RenderDpi);
        int pixelHeight = (int)Math.Round(A4HeightPt / 72.0 * RenderDpi);
        double dipWidth = A4WidthPt / 72.0 * 96.0;
        double dipHeight = A4HeightPt / 72.0 * 96.0;
        double margin = 36.0;
        double contentWidth = dipWidth - (margin * 2);

        Typeface arabicRegular = new(new FontFamily("Segoe UI, Tahoma, Arial"), FontStyles.Normal, FontWeights.Normal, FontStretches.Normal);
        Typeface arabicBold = new(new FontFamily("Segoe UI, Tahoma, Arial"), FontStyles.Normal, FontWeights.Bold, FontStretches.Normal);
        Brush inkBrush = new SolidColorBrush(Color.FromRgb(0x1E, 0x29, 0x3B));
        Brush mutedBrush = new SolidColorBrush(Color.FromRgb(0x47, 0x55, 0x69));
        Brush headerFill = new SolidColorBrush(Color.FromRgb(0x0F, 0x4C, 0x5C));
        Brush altFill = new SolidColorBrush(Color.FromRgb(0xF8, 0xFA, 0xFC));
        Pen gridPen = new(new SolidColorBrush(Color.FromRgb(0xCB, 0xD5, 0xE1)), 0.75);

        DrawingVisual visual = new();
        using (DrawingContext dc = visual.RenderOpen())
        {
            dc.DrawRectangle(Brushes.White, null, new Rect(0, 0, dipWidth, dipHeight));

            double y = margin;
            FormattedText title = CreateRtlText(report.Definition.TitleArabic, arabicBold, 16, inkBrush, contentWidth);
            dc.DrawText(title, new Point(margin, y));
            y += title.Height + 4;

            string metaLine = $"{report.FreshnessNotice}  |  صفحة {pageIndex + 1} من {totalPages}";
            FormattedText meta = CreateRtlText(metaLine, arabicRegular, 9.5, mutedBrush, contentWidth);
            dc.DrawText(meta, new Point(margin, y));
            y += meta.Height + 12;

            int colCount = Math.Max(1, report.Definition.Columns.Count);
            double colWidth = contentWidth / colCount;
            double headerHeight = 26.0;

            dc.DrawRectangle(headerFill, gridPen, new Rect(margin, y, contentWidth, headerHeight));
            for (int c = 0; c < colCount; c++)
            {
                // RTL column order: column 0 appears on the right edge.
                double x = margin + contentWidth - ((c + 1) * colWidth);
                FormattedText headerText = CreateRtlText(report.Definition.Columns[c].HeaderArabic, arabicBold, 9.5, Brushes.White, colWidth - 8);
                dc.DrawText(headerText, new Point(x + 4, y + 5));
                if (c > 0)
                {
                    dc.DrawLine(gridPen, new Point(x + colWidth, y), new Point(x + colWidth, y + headerHeight));
                }
            }

            y += headerHeight;
            int start = pageIndex * RowsPerPage;
            int end = Math.Min(report.Rows.Count, start + RowsPerPage);
            double rowHeight = 24.0;

            for (int r = start; r < end; r++)
            {
                ReportRow row = report.Rows[r];
                Rect rowRect = new(margin, y, contentWidth, rowHeight);
                if ((r - start) % 2 == 1)
                {
                    dc.DrawRectangle(altFill, null, rowRect);
                }

                dc.DrawRectangle(null, gridPen, rowRect);

                for (int c = 0; c < colCount; c++)
                {
                    double x = margin + contentWidth - ((c + 1) * colWidth);
                    string cellText = Truncate(row.Cell(report.Definition.Columns[c].Key), 36);
                    FormattedText formatted = CreateRtlText(cellText, arabicRegular, 8.8, inkBrush, colWidth - 8);
                    dc.DrawText(formatted, new Point(x + 4, y + 4));
                }

                y += rowHeight;
            }

            if (pageIndex == totalPages - 1)
            {
                y += 10;
                StringBuilder summary = new();
                summary.Append($"إجمالي السجلات: {report.TotalCount}  |  قيد المزامنة: {report.PendingCount}  |  مؤقت: {report.ProvisionalCount}");
                foreach (ReportCurrencyTotal total in report.CurrencyTotals)
                {
                    summary.Append($"  |  {total.CurrencyCode}: {total.TotalAmount.ToString("0.00", CultureInfo.InvariantCulture)}");
                }

                FormattedText footer = CreateRtlText(summary.ToString(), arabicBold, 9.5, inkBrush, contentWidth);
                dc.DrawText(footer, new Point(margin, Math.Min(y, dipHeight - margin - 24)));
            }
        }

        RenderTargetBitmap rtb = new(pixelWidth, pixelHeight, RenderDpi, RenderDpi, PixelFormats.Pbgra32);
        rtb.Render(visual);
        rtb.Freeze();

        int stride = pixelWidth * 4;
        byte[] bgra = new byte[stride * pixelHeight];
        rtb.CopyPixels(bgra, stride, 0);

        byte[] rgb = new byte[pixelWidth * pixelHeight * 3];
        for (int s = 0, d = 0; s < bgra.Length; s += 4, d += 3)
        {
            rgb[d] = bgra[s + 2];     // R
            rgb[d + 1] = bgra[s + 1]; // G
            rgb[d + 2] = bgra[s];     // B
        }

        using MemoryStream compressed = new();
        using (ZLibStream zlib = new(compressed, CompressionLevel.Fastest, leaveOpen: true))
        {
            zlib.Write(rgb, 0, rgb.Length);
        }

        return new RenderedPage(pixelWidth, pixelHeight, compressed.ToArray());
    }

    private static FormattedText CreateRtlText(string text, Typeface typeface, double fontSize, Brush brush, double maxWidth)
    {
        FormattedText formatted = new(
            text,
            new CultureInfo("ar"),
            FlowDirection.RightToLeft,
            typeface,
            fontSize,
            brush,
            pixelsPerDip: RenderDpi / 96.0);
        formatted.MaxTextWidth = Math.Max(20, maxWidth);
        formatted.Trimming = TextTrimming.CharacterEllipsis;
        formatted.MaxLineCount = 2;
        return formatted;
    }

    private static byte[] AssembleImagePdf(ReportResult report, IReadOnlyList<RenderedPage> pages)
    {
        using MemoryStream pdf = new();
        List<long> offsets = [0]; // object 0 is free

        WriteAscii(pdf, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");

        // Object 1: Catalog, Object 2: Pages, Object 3: Info
        // Per page i (0-based): Image = 4 + i*3, Content = 5 + i*3, Page = 6 + i*3
        int totalObjects = 3 + (pages.Count * 3);
        string kidsRefs = string.Join(' ', Enumerable.Range(0, pages.Count).Select(i => $"{6 + (i * 3)} 0 R"));

        AddObject(pdf, offsets, 1, "<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /Direction /R2L >> >>");
        AddObject(pdf, offsets, 2, $"<< /Type /Pages /Kids [{kidsRefs}] /Count {pages.Count} >>");
        AddObject(pdf, offsets, 3, $"<< /Title {ToPdfUtf16Hex(report.Definition.TitleArabic)} /Producer (Alhayah Desktop Offline Reporter) >>");

        for (int i = 0; i < pages.Count; i++)
        {
            RenderedPage page = pages[i];
            int imgObj = 4 + (i * 3);
            int contentObj = 5 + (i * 3);
            int pageObj = 6 + (i * 3);

            AddStreamObject(
                pdf,
                offsets,
                imgObj,
                $"<< /Type /XObject /Subtype /Image /Width {page.Width} /Height {page.Height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length {page.ZlibRgbBytes.Length} >>",
                page.ZlibRgbBytes);

            string drawCmd = $"q {A4WidthPt.ToString("0.00", CultureInfo.InvariantCulture)} 0 0 {A4HeightPt.ToString("0.00", CultureInfo.InvariantCulture)} 0 0 cm /Im{i} Do Q\n";
            byte[] drawBytes = Encoding.ASCII.GetBytes(drawCmd);
            AddStreamObject(pdf, offsets, contentObj, $"<< /Length {drawBytes.Length} >>", drawBytes);

            AddObject(
                pdf,
                offsets,
                pageObj,
                $"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {A4WidthPt.ToString("0.00", CultureInfo.InvariantCulture)} {A4HeightPt.ToString("0.00", CultureInfo.InvariantCulture)}] /Resources << /XObject << /Im{i} {imgObj} 0 R >> >> /Contents {contentObj} 0 R >>");
        }

        long xrefOffset = pdf.Position;
        WriteAscii(pdf, $"xref\n0 {totalObjects + 1}\n");
        WriteAscii(pdf, "0000000000 65535 f \n");
        for (int id = 1; id <= totalObjects; id++)
        {
            WriteAscii(pdf, $"{offsets[id]:D10} 00000 n \n");
        }

        WriteAscii(pdf, $"trailer\n<< /Size {totalObjects + 1} /Root 1 0 R /Info 3 0 R >>\nstartxref\n{xrefOffset}\n%%EOF\n");
        return pdf.ToArray();
    }

    private static byte[] BuildMinimalTextPdf(ReportResult report)
    {
        using MemoryStream pdf = new();
        List<long> offsets = [0];
        WriteAscii(pdf, "%PDF-1.4\n");

        string asciiSummary = $"BT /F1 12 Tf 40 780 Td (Alhayah Offline Report - Rows: {report.TotalCount}, Pending: {report.PendingCount}) Tj ET\n";
        byte[] contentBytes = Encoding.ASCII.GetBytes(asciiSummary);

        AddObject(pdf, offsets, 1, "<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /Direction /R2L >> >>");
        AddObject(pdf, offsets, 2, "<< /Type /Pages /Kids [5 0 R] /Count 1 >>");
        AddObject(pdf, offsets, 3, $"<< /Title {ToPdfUtf16Hex(report.Definition.TitleArabic)} /Producer (Alhayah Desktop Offline Reporter) >>");
        AddObject(pdf, offsets, 4, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>");
        AddObject(pdf, offsets, 5, $"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {A4WidthPt.ToString("0.00", CultureInfo.InvariantCulture)} {A4HeightPt.ToString("0.00", CultureInfo.InvariantCulture)}] /Resources << /Font << /F1 4 0 R >> >> /Contents 6 0 R >>");
        AddStreamObject(pdf, offsets, 6, $"<< /Length {contentBytes.Length} >>", contentBytes);

        long xrefOffset = pdf.Position;
        WriteAscii(pdf, "xref\n0 7\n0000000000 65535 f \n");
        for (int id = 1; id <= 6; id++)
        {
            WriteAscii(pdf, $"{offsets[id]:D10} 00000 n \n");
        }

        WriteAscii(pdf, $"trailer\n<< /Size 7 /Root 1 0 R /Info 3 0 R >>\nstartxref\n{xrefOffset}\n%%EOF\n");
        return pdf.ToArray();
    }

    private static void AddObject(MemoryStream pdf, List<long> offsets, int id, string body)
    {
        offsets.Add(pdf.Position);
        WriteAscii(pdf, $"{id} 0 obj\n{body}\nendobj\n");
    }

    private static void AddStreamObject(MemoryStream pdf, List<long> offsets, int id, string dict, byte[] data)
    {
        offsets.Add(pdf.Position);
        WriteAscii(pdf, $"{id} 0 obj\n{dict}\nstream\n");
        pdf.Write(data, 0, data.Length);
        WriteAscii(pdf, "\nendstream\nendobj\n");
    }

    private static void WriteAscii(Stream stream, string text)
    {
        byte[] bytes = Encoding.ASCII.GetBytes(text);
        stream.Write(bytes, 0, bytes.Length);
    }

    private static string ToPdfUtf16Hex(string text)
    {
        byte[] utf16 = Encoding.BigEndianUnicode.GetBytes(text);
        StringBuilder sb = new((utf16.Length * 2) + 6);
        sb.Append("<FEFF");
        foreach (byte b in utf16)
        {
            sb.Append(b.ToString("X2", CultureInfo.InvariantCulture));
        }

        sb.Append('>');
        return sb.ToString();
    }

    private static string Truncate(string value, int maxLength) =>
        value.Length <= maxLength ? value : value[..(maxLength - 1)] + "…";

    private sealed record RenderedPage(int Width, int Height, byte[] ZlibRgbBytes);
}
