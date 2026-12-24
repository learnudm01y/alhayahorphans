namespace Alhayah.SyncService.Services.Monitoring;

public sealed record ChannelHealthSnapshot(
    string SourceId,
    bool IsReachable,
    DateTimeOffset? LastSyncedAtUtc,
    int PendingOutboxCount,
    int HeldReferenceCount,
    int OpenConflictCount,
    string? LastErrorCode);

public sealed record SyncHealthReport(
    DateTimeOffset CapturedAtUtc,
    string OverallStatus,
    long FreeDiskBytes,
    int TotalPendingOutbox,
    int TotalHeldReferences,
    int TotalOpenConflicts,
    IReadOnlyList<ChannelHealthSnapshot> Channels,
    IReadOnlyList<string> Alerts);

public interface IHealthReporter
{
    SyncHealthReport BuildReport(
        IReadOnlyList<ChannelHealthSnapshot> channels,
        string dataDirectoryPath);
}

/// <summary>
/// Produces sanitized operational health reports and threshold alerts without ever
/// including PII, raw payloads, session tokens, passwords, or connection credentials.
/// </summary>
public sealed class HealthReporter(TimeProvider? timeProvider = null) : IHealthReporter
{
    public const int PendingWarningThreshold = 500;
    public const long LowDiskWarningBytes = 512L * 1024L * 1024L;

    private readonly TimeProvider _clock = timeProvider ?? TimeProvider.System;

    public SyncHealthReport BuildReport(
        IReadOnlyList<ChannelHealthSnapshot> channels,
        string dataDirectoryPath)
    {
        ArgumentNullException.ThrowIfNull(channels);
        DateTimeOffset now = _clock.GetUtcNow();

        int totalPending = 0;
        int totalHeld = 0;
        int totalConflicts = 0;
        List<string> alerts = [];
        List<ChannelHealthSnapshot> sanitizedChannels = new(channels.Count);

        foreach (ChannelHealthSnapshot channel in channels)
        {
            totalPending += Math.Max(0, channel.PendingOutboxCount);
            totalHeld += Math.Max(0, channel.HeldReferenceCount);
            totalConflicts += Math.Max(0, channel.OpenConflictCount);

            string? safeCode = SanitizeErrorCode(channel.LastErrorCode);
            sanitizedChannels.Add(channel with { LastErrorCode = safeCode });

            if (channel.OpenConflictCount > 0)
            {
                alerts.Add($"conflict_queue_non_empty:{channel.SourceId}:{channel.OpenConflictCount}");
            }

            if (channel.PendingOutboxCount >= PendingWarningThreshold)
            {
                alerts.Add($"outbox_backlog_high:{channel.SourceId}:{channel.PendingOutboxCount}");
            }

            if (channel.HeldReferenceCount > 0)
            {
                alerts.Add($"held_references_waiting:{channel.SourceId}:{channel.HeldReferenceCount}");
            }
        }

        long freeBytes = TryReadFreeDiskBytes(dataDirectoryPath);
        if (freeBytes >= 0 && freeBytes < LowDiskWarningBytes)
        {
            alerts.Add($"low_disk_space_bytes:{freeBytes}");
        }

        string status = totalConflicts > 0
            ? "degraded_conflicts"
            : alerts.Count > 0
                ? "warning"
                : "healthy";

        return new SyncHealthReport(
            now,
            status,
            freeBytes,
            totalPending,
            totalHeld,
            totalConflicts,
            sanitizedChannels,
            alerts);
    }

    private static string? SanitizeErrorCode(string? raw)
    {
        if (string.IsNullOrWhiteSpace(raw))
        {
            return null;
        }

        string trimmed = raw.Trim();
        char[] safe = trimmed
            .Where(c => char.IsLetterOrDigit(c) || c is '_' or '-' or '.')
            .Take(64)
            .ToArray();
        return safe.Length == 0 ? "error" : new string(safe);
    }

    private static long TryReadFreeDiskBytes(string path)
    {
        try
        {
            string? root = Path.GetPathRoot(Path.GetFullPath(path));
            if (string.IsNullOrWhiteSpace(root))
            {
                return -1;
            }

            return new DriveInfo(root).AvailableFreeSpace;
        }
        catch
        {
            return -1;
        }
    }
}
