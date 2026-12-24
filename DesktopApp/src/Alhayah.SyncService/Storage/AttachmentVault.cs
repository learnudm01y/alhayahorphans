using System.Collections.Concurrent;
using System.Security.AccessControl;
using System.Security.Principal;
using Alhayah.LocalData.Data;

namespace Alhayah.SyncService.Storage;

public sealed record StagedAttachmentRead(string StagedPath, DateTimeOffset ExpiresAtUtc, long FileSize);

/// <summary>
/// Short-lived, single-use decrypted views of device-local attachments. Encrypted bytes stay in the
/// service account vault; only these staged copies are handed to the desktop process, and only until
/// the client releases them or the lifetime expires.
/// </summary>
public sealed class AttachmentVault
{
    private const int MaximumConcurrentReads = 8;
    private const string ViewExtension = ".view";
    private static readonly TimeSpan ReadLifetime = TimeSpan.FromMinutes(2);

    private readonly string _stagingDirectory;
    private readonly TimeProvider _timeProvider;
    private readonly ConcurrentDictionary<string, StagedAttachmentRead> _active = new(StringComparer.Ordinal);

    public AttachmentVault(string stagingDirectory, TimeProvider timeProvider)
    {
        ArgumentException.ThrowIfNullOrWhiteSpace(stagingDirectory);
        _stagingDirectory = LocalStorePathGuard.EnsureLocalPath(stagingDirectory);
        _timeProvider = timeProvider ?? throw new ArgumentNullException(nameof(timeProvider));
        Directory.CreateDirectory(_stagingDirectory);
        ApplyDirectoryAcl(_stagingDirectory);
    }

    public string StagingDirectory => _stagingDirectory;

    public int ActiveReadCount
    {
        get
        {
            CleanupExpired();
            return _active.Count;
        }
    }

    public StagedAttachmentRead BeginRead(long fileSize)
    {
        CleanupExpired();
        if (_active.Count >= MaximumConcurrentReads)
        {
            throw new SyncServiceCapacityException("The device attachment view limit is reached.");
        }

        if (fileSize <= 0)
        {
            throw new InvalidDataException("A staged attachment must contain bytes.");
        }

        string stagedPath = Path.Combine(_stagingDirectory, $"{Guid.NewGuid():N}{ViewExtension}");
        StagedAttachmentRead entry = new(
            stagedPath,
            _timeProvider.GetUtcNow().Add(ReadLifetime),
            fileSize);
        if (!_active.TryAdd(stagedPath, entry))
        {
            throw new SyncServiceCapacityException("The device attachment view could not be registered.");
        }

        return entry;
    }

    public void FinalizeRead(StagedAttachmentRead entry)
    {
        ArgumentNullException.ThrowIfNull(entry);
        ApplyFileAcl(entry.StagedPath);
    }

    public bool Release(string stagedPath)
    {
        if (!_active.TryRemove(RequireInside(stagedPath), out StagedAttachmentRead? entry))
        {
            return false;
        }

        TryDelete(entry.StagedPath);
        return true;
    }

    public int CleanupExpired()
    {
        DateTimeOffset now = _timeProvider.GetUtcNow();
        int removed = 0;
        foreach (KeyValuePair<string, StagedAttachmentRead> pair in _active.ToArray())
        {
            if (pair.Value.ExpiresAtUtc > now)
            {
                continue;
            }

            if (_active.TryRemove(pair.Key, out _))
            {
                TryDelete(pair.Value.StagedPath);
                removed++;
            }
        }

        foreach (string orphan in Directory.EnumerateFiles(_stagingDirectory, "*" + ViewExtension))
        {
            if (!_active.ContainsKey(orphan))
            {
                TryDelete(orphan);
                removed++;
            }
        }

        return removed;
    }

    private string RequireInside(string stagedPath)
    {
        ArgumentException.ThrowIfNullOrWhiteSpace(stagedPath);
        string root = Path.GetFullPath(_stagingDirectory).TrimEnd('\\');
        string full = Path.GetFullPath(stagedPath);
        if (!string.Equals(Path.GetDirectoryName(full), root, StringComparison.OrdinalIgnoreCase) ||
            !full.EndsWith(ViewExtension, StringComparison.OrdinalIgnoreCase))
        {
            throw new ArgumentException("The staged attachment path is outside the device attachment vault.", nameof(stagedPath));
        }

        return full;
    }

    private static void TryDelete(string path)
    {
        try
        {
            if (File.Exists(path))
            {
                File.Delete(path);
            }
        }
        catch (IOException)
        {
        }
        catch (UnauthorizedAccessException)
        {
        }
    }

    private static void ApplyDirectoryAcl(string path)
    {
        if (!OperatingSystem.IsWindows())
        {
            return;
        }

        DirectorySecurity security = new();
        security.SetAccessRuleProtection(isProtected: true, preserveInheritance: false);
        AddDirectoryRule(security, WellKnownSidType.LocalSystemSid, FileSystemRights.FullControl);
        AddDirectoryRule(security, WellKnownSidType.BuiltinAdministratorsSid, FileSystemRights.FullControl);
        security.AddAccessRule(new FileSystemAccessRule(
            new SecurityIdentifier(WellKnownSidType.BuiltinUsersSid, null),
            FileSystemRights.ReadAndExecute,
            InheritanceFlags.ContainerInherit | InheritanceFlags.ObjectInherit,
            PropagationFlags.None,
            AccessControlType.Allow));
        new DirectoryInfo(path).SetAccessControl(security);
    }

    private static void ApplyFileAcl(string path)
    {
        if (!OperatingSystem.IsWindows())
        {
            return;
        }

        FileSecurity security = new();
        security.SetAccessRuleProtection(isProtected: true, preserveInheritance: false);
        security.AddAccessRule(new FileSystemAccessRule(
            new SecurityIdentifier(WellKnownSidType.LocalSystemSid, null),
            FileSystemRights.FullControl,
            AccessControlType.Allow));
        security.AddAccessRule(new FileSystemAccessRule(
            new SecurityIdentifier(WellKnownSidType.BuiltinAdministratorsSid, null),
            FileSystemRights.FullControl,
            AccessControlType.Allow));
        security.AddAccessRule(new FileSystemAccessRule(
            new SecurityIdentifier(WellKnownSidType.BuiltinUsersSid, null),
            FileSystemRights.Read,
            AccessControlType.Allow));
        new FileInfo(path).SetAccessControl(security);
    }

    private static void AddDirectoryRule(
        FileSystemSecurity security,
        WellKnownSidType sidType,
        FileSystemRights rights) =>
        security.AddAccessRule(new FileSystemAccessRule(
            new SecurityIdentifier(sidType, null),
            rights,
            InheritanceFlags.ContainerInherit | InheritanceFlags.ObjectInherit,
            PropagationFlags.None,
            AccessControlType.Allow));
}

public sealed class SyncServiceCapacityException(string message) : Exception(message);
