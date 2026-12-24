using System.IO;
using System.IO.Compression;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace Alhayah.Desktop.Services.Reporting;

public sealed record ZipExportAttachment(string LogicalFileName, byte[] Content, bool IsApproved = true);

public interface IZipReportExporter
{
    Task ExportBundleAsync(
        ReportResult report,
        Stream destination,
        IReadOnlyList<ZipExportAttachment>? attachments = null,
        CancellationToken token = default);

    Task ExportBundleToFileAsync(
        ReportResult report,
        string filePath,
        IReadOnlyList<ZipExportAttachment>? attachments = null,
        CancellationToken token = default);
}

/// <summary>
/// Packages CSV, XLSX, PDF reports and explicitly approved attachments into a sanitized ZIP archive
/// without leaking local filesystem paths, traversal segments, or unapproved PII attachments.
/// </summary>
public sealed class ZipReportExporter(
    ICsvReportExporter csvExporter,
    IExcelReportExporter excelExporter,
    IPdfReportExporter pdfExporter) : IZipReportExporter
{
    private static readonly HashSet<string> AllowedAttachmentExtensions = new(StringComparer.OrdinalIgnoreCase)
    {
        ".pdf", ".png", ".jpg", ".jpeg", ".txt", ".csv", ".xlsx"
    };

    private readonly ICsvReportExporter _csvExporter = csvExporter ?? throw new ArgumentNullException(nameof(csvExporter));
    private readonly IExcelReportExporter _excelExporter = excelExporter ?? throw new ArgumentNullException(nameof(excelExporter));
    private readonly IPdfReportExporter _pdfExporter = pdfExporter ?? throw new ArgumentNullException(nameof(pdfExporter));

    public async Task ExportBundleToFileAsync(
        ReportResult report,
        string filePath,
        IReadOnlyList<ZipExportAttachment>? attachments = null,
        CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(report);
        ArgumentException.ThrowIfNullOrWhiteSpace(filePath);

        string? directory = Path.GetDirectoryName(filePath);
        if (!string.IsNullOrEmpty(directory))
        {
            Directory.CreateDirectory(directory);
        }

        await using FileStream stream = new(filePath, FileMode.Create, FileAccess.Write, FileShare.None, 65536, useAsync: true);
        await ExportBundleAsync(report, stream, attachments, token).ConfigureAwait(false);
    }

    public async Task ExportBundleAsync(
        ReportResult report,
        Stream destination,
        IReadOnlyList<ZipExportAttachment>? attachments = null,
        CancellationToken token = default)
    {
        ArgumentNullException.ThrowIfNull(report);
        ArgumentNullException.ThrowIfNull(destination);

        string baseName = report.Definition.Kind.ToString().ToLowerInvariant();
        List<object> manifestEntries = [];

        using ZipArchive archive = new(destination, ZipArchiveMode.Create, leaveOpen: true, Encoding.UTF8);

        byte[] csvBytes = await RenderToBytesAsync(s => _csvExporter.ExportAsync(report, s, token)).ConfigureAwait(false);
        WriteEntry(archive, $"reports/{baseName}.csv", csvBytes, manifestEntries);

        byte[] xlsxBytes = await RenderToBytesAsync(s => _excelExporter.ExportAsync(report, s, token)).ConfigureAwait(false);
        WriteEntry(archive, $"reports/{baseName}.xlsx", xlsxBytes, manifestEntries);

        byte[] pdfBytes = await RenderToBytesAsync(s => _pdfExporter.ExportAsync(report, s, token)).ConfigureAwait(false);
        WriteEntry(archive, $"reports/{baseName}.pdf", pdfBytes, manifestEntries);

        if (attachments is not null)
        {
            HashSet<string> usedNames = new(StringComparer.OrdinalIgnoreCase);
            foreach (ZipExportAttachment attachment in attachments)
            {
                token.ThrowIfCancellationRequested();
                if (!attachment.IsApproved)
                {
                    continue;
                }

                string safeName = SanitizeAttachmentFileName(attachment.LogicalFileName);
                string ext = Path.GetExtension(safeName);
                if (!AllowedAttachmentExtensions.Contains(ext))
                {
                    throw new InvalidOperationException($"امتداد المرفق غير مسموح به في التصدير: {ext}");
                }

                if (!usedNames.Add(safeName))
                {
                    string stem = Path.GetFileNameWithoutExtension(safeName);
                    safeName = $"{stem}_{usedNames.Count}{ext}";
                    usedNames.Add(safeName);
                }

                WriteEntry(archive, $"attachments/{safeName}", attachment.Content, manifestEntries);
            }
        }

        object manifest = new
        {
            reportKind = report.Definition.Kind.ToString(),
            title = report.Definition.TitleArabic,
            sourceId = report.SourceId,
            generatedAtUtc = report.GeneratedAtUtc,
            lastSyncedAtUtc = report.LastSyncedAtUtc,
            totalCount = report.TotalCount,
            pendingCount = report.PendingCount,
            provisionalCount = report.ProvisionalCount,
            conflictCount = report.ConflictCount,
            currencyTotals = report.CurrencyTotals,
            files = manifestEntries
        };

        byte[] manifestBytes = JsonSerializer.SerializeToUtf8Bytes(manifest, new JsonSerializerOptions { WriteIndented = true });
        ZipArchiveEntry manifestEntry = archive.CreateEntry("manifest.json", CompressionLevel.Optimal);
        await using Stream manifestStream = manifestEntry.Open();
        await manifestStream.WriteAsync(manifestBytes, token).ConfigureAwait(false);
    }

    public static string SanitizeAttachmentFileName(string rawName)
    {
        if (string.IsNullOrWhiteSpace(rawName))
        {
            throw new ArgumentException("Attachment file name is required.", nameof(rawName));
        }

        if (rawName.Contains("..", StringComparison.Ordinal) ||
            rawName.Contains(':', StringComparison.Ordinal) ||
            rawName.StartsWith('/') ||
            rawName.StartsWith('\\'))
        {
            throw new InvalidOperationException("اسم المرفق يحتوي على مسار غير آمن أو محاولة تخطي مجلدات.");
        }

        string fileName = Path.GetFileName(rawName.Replace('\\', '/'));
        if (string.IsNullOrWhiteSpace(fileName) || fileName != rawName)
        {
            throw new InvalidOperationException("يجب أن يكون اسم المرفق اسماً منطقياً مسطحاً دون مسارات محلية.");
        }

        char[] invalid = Path.GetInvalidFileNameChars();
        if (fileName.IndexOfAny(invalid) >= 0)
        {
            throw new InvalidOperationException("اسم المرفق يحتوي على محارف غير صالحة.");
        }

        return fileName;
    }

    private static async Task<byte[]> RenderToBytesAsync(Func<Stream, Task> writer)
    {
        using MemoryStream ms = new();
        await writer(ms).ConfigureAwait(false);
        return ms.ToArray();
    }

    private static void WriteEntry(ZipArchive archive, string entryPath, byte[] bytes, List<object> manifestEntries)
    {
        ZipArchiveEntry entry = archive.CreateEntry(entryPath, CompressionLevel.Optimal);
        using Stream stream = entry.Open();
        stream.Write(bytes, 0, bytes.Length);
        manifestEntries.Add(new
        {
            path = entryPath,
            sizeBytes = bytes.Length,
            sha256 = Convert.ToHexString(SHA256.HashData(bytes))
        });
    }
}
