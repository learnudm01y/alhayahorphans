using Xunit;

namespace Alhayah.SyncService.Tests;

/// <summary>
/// Static contract checks for the sync-service installer. The script is never executed here because
/// service registration would mutate this machine, so every assertion reads the deployed source text.
/// </summary>
public sealed class InstallerContractTests
{
    private const string ContractServiceName = "AlhayahSyncService";
    private const string ContractPipeName = "Alhayah.SyncService";

    [Fact]
    public void SyncServiceInstaller_TargetsTheContractServiceAndPipeNamesWithoutHardCodingSecrets()
    {
        string installer = ReadInstaller();
        string contract = ReadContracts();

        Assert.Contains($"public const string DefaultServiceName = \"{ContractServiceName}\"", contract, StringComparison.Ordinal);
        Assert.Contains($"public const string DefaultPipeName = \"{ContractPipeName}\"", contract, StringComparison.Ordinal);
        Assert.Contains($"$contractServiceName = '{ContractServiceName}'", installer, StringComparison.Ordinal);
        Assert.Contains($"$contractPipeName = '{ContractPipeName}'", installer, StringComparison.Ordinal);
        Assert.Contains($"[string]$ServiceName = '{ContractServiceName}'", installer, StringComparison.Ordinal);
        Assert.Contains($"[string]$PipeName = '{ContractPipeName}'", installer, StringComparison.Ordinal);
        Assert.Contains("-cne $contractServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("-cne $contractPipeName", installer, StringComparison.Ordinal);
        Assert.Contains("$executableName = 'Alhayah.SyncService.exe'", installer, StringComparison.Ordinal);
        Assert.DoesNotContain("S-1-5-21", installer, StringComparison.Ordinal);
        Assert.DoesNotContain("ConvertTo-SecureString", installer, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("ConvertFrom-SecureString", installer, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("Set-Credential", installer, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("SqlPassword", installer, StringComparison.OrdinalIgnoreCase);
    }

    [Fact]
    public void SyncServiceInstaller_ReconfiguresAnExistingServiceAndNeverDeletesStoreData()
    {
        string installer = ReadInstaller();

        Assert.Contains("$ErrorActionPreference = 'Stop'", installer, StringComparison.Ordinal);
        Assert.Contains("Set-StrictMode -Version Latest", installer, StringComparison.Ordinal);
        Assert.Contains("#requires -Version 5.1", installer, StringComparison.Ordinal);
        Assert.Contains("#requires -RunAsAdministrator", installer, StringComparison.Ordinal);
        Assert.Contains("SupportsShouldProcess = $true", installer, StringComparison.Ordinal);
        Assert.Contains("$PSCmdlet.ShouldProcess", installer, StringComparison.Ordinal);
        Assert.Contains("if ($existingService)", installer, StringComparison.Ordinal);
        Assert.Contains("'config', $ServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("'create', $ServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("'binPath=', $binaryPath", installer, StringComparison.Ordinal);
        Assert.Contains("'start=', $StartupType", installer, StringComparison.Ordinal);
        Assert.Contains("'obj=', $ServiceAccount", installer, StringComparison.Ordinal);
        Assert.Contains("Stop-SyncService -Name $ServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("Start-SyncService -Name $ServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("Set-ServiceRecovery -Name $ServiceName", installer, StringComparison.Ordinal);
        Assert.Contains("[IO.Directory]::CreateDirectory", installer, StringComparison.Ordinal);
        Assert.Contains(
            "Move-Item -LiteralPath $temporaryConfigurationPath -Destination $configurationPath -Force",
            installer,
            StringComparison.Ordinal);
        Assert.DoesNotContain("Remove-Item", installer, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("[IO.Directory]::Delete", installer, StringComparison.Ordinal);
        Assert.DoesNotContain("[IO.File]::Delete", installer, StringComparison.Ordinal);
        Assert.DoesNotContain("sc.exe delete", installer, StringComparison.OrdinalIgnoreCase);
        Assert.DoesNotContain("is already installed", installer, StringComparison.Ordinal);
        foreach (string preserved in new[]
        {
            "'Store'",
            "'Backups'",
            "'Attachments'",
            "$databaseFileName",
            "connection-settings.json",
            "DatabasePreserved",
            "ConnectionSettingsPreserved",
            "Device store present",
            "the device store and pending outbox were not modified"
        })
        {
            Assert.Contains(preserved, installer, StringComparison.OrdinalIgnoreCase);
        }
    }

    [Fact]
    public void SyncServiceInstaller_SuppliesAndReusesTheStableDeviceIdRequiredByTheHost()
    {
        string installer = ReadInstaller();
        string program = File.ReadAllText(Path.Combine(
            FindDesktopAppDirectory(), "src", "Alhayah.SyncService", "Program.cs"));

        Assert.Contains("SyncService:DeviceId", program, StringComparison.Ordinal);
        Assert.Contains("A stable Laravel device identifier is required", program, StringComparison.Ordinal);
        Assert.Contains("[string]$DeviceId", installer, StringComparison.Ordinal);
        Assert.Contains("DeviceId = $effectiveDeviceId", installer, StringComparison.Ordinal);
        Assert.Contains("existingConfigValues['DeviceId']", installer, StringComparison.Ordinal);
        Assert.Contains("[Guid]::NewGuid().ToString('N')", installer, StringComparison.Ordinal);
        Assert.Contains("reused by later upgrades", installer, StringComparison.Ordinal);
        Assert.Contains(
            "Environment.SpecialFolder.CommonApplicationData",
            ReadProgramDataRootSource(),
            StringComparison.Ordinal);
        Assert.Contains("Path.Combine(root, \"Store\", \"device.db\")", ReadProgramDataRootSource(), StringComparison.Ordinal);
        Assert.Contains(
            "[string]$DataRoot = (Join-Path $env:ProgramData 'Alhayah\\SyncService')",
            installer,
            StringComparison.Ordinal);
        Assert.Contains("$configurationFileName = 'service-host.json'", installer, StringComparison.Ordinal);
        foreach (string configurationKey in new[]
        {
            "PermissionAuthorityPublicKey",
            "LaravelSourceId",
            "LocalServerSourceId",
            "LocalServerUserId",
            "LocalServerClientCertificateThumbprint",
            "RequestTimeoutSeconds",
            "MaxConcurrentConnections",
            "AllowedSids",
            "DeniedSids",
            "PipeName"
        })
        {
            Assert.Contains(configurationKey, installer, StringComparison.Ordinal);
            Assert.Contains($"SyncService:{configurationKey}", program, StringComparison.Ordinal);
        }
    }

    [Fact]
    public void SyncServiceInstaller_ValidatesEveryPathAndNeverExecutesConfigurationContent()
    {
        string installer = ReadInstaller();

        Assert.Contains("Assert-LocalFixedPath -Path $resolvedExecutable", installer, StringComparison.Ordinal);
        Assert.Contains("Assert-LocalFixedPath -Path $DataRoot", installer, StringComparison.Ordinal);
        Assert.Contains("not a UNC path", installer, StringComparison.Ordinal);
        Assert.Contains("[IO.DriveType]::Fixed", installer, StringComparison.Ordinal);
        Assert.Contains("[IO.FileAttributes]::ReparsePoint", installer, StringComparison.Ordinal);
        Assert.Contains("GetFileName($resolvedExecutable) -ine $executableName", installer, StringComparison.Ordinal);
        Assert.Contains("Assert-SyncServiceRuntime", installer, StringComparison.Ordinal);
        Assert.Contains("Alhayah.SyncService.runtimeconfig.json", installer, StringComparison.Ordinal);
        Assert.Contains("Assert-NoDatabaseSharing", installer, StringComparison.Ordinal);
        Assert.Contains("Assert-PermissionAuthorityPublicKey", installer, StringComparison.Ordinal);
        Assert.Contains("[Security.Principal.SecurityIdentifier]::new($sidText)", installer, StringComparison.Ordinal);
        Assert.Contains("ValidatePattern", installer, StringComparison.Ordinal);
        Assert.Contains("ValidateSet('delayed-auto', 'auto', 'demand')", installer, StringComparison.Ordinal);
        Assert.Contains("ValidateRange(1, 300)", installer, StringComparison.Ordinal);
        Assert.Contains("ValidateRange(1, 256)", installer, StringComparison.Ordinal);
        Assert.Contains("& sc.exe @Arguments", installer, StringComparison.Ordinal);
        Assert.Contains("was dropped because it is not a simple value", installer, StringComparison.Ordinal);
        Assert.Contains("only copied back into the JSON document", installer, StringComparison.Ordinal);
        foreach (string forbidden in new[]
        {
            "Invoke-Expression",
            "iex ",
            "cmd /c",
            "Start-Process",
            "powershell -Command",
            "Invoke-Command",
            "ExecuteCommand"
        })
        {
            Assert.DoesNotContain(forbidden, installer, StringComparison.OrdinalIgnoreCase);
        }
    }

    private static string ReadInstaller() => File.ReadAllText(Path.Combine(
        FindDesktopAppDirectory(), "install", "install-sync-service.ps1"));

    private static string ReadContracts() => File.ReadAllText(Path.Combine(
        FindDesktopAppDirectory(), "src", "Alhayah.Contracts", "Ipc", "SyncServiceContracts.cs"));

    /// <summary>The host reads its configuration from the same ProgramData root the installer creates.</summary>
    private static string ReadProgramDataRootSource() => File.ReadAllText(Path.Combine(
        FindDesktopAppDirectory(), "src", "Alhayah.SyncService", "Storage", "SyncServiceStore.cs"));

    private static string FindDesktopAppDirectory()
    {
        DirectoryInfo? directory = new(AppContext.BaseDirectory);
        while (directory is not null)
        {
            if (File.Exists(Path.Combine(directory.FullName, "DesktopApp.sln")))
            {
                return directory.FullName;
            }

            directory = directory.Parent;
        }

        throw new DirectoryNotFoundException("The DesktopApp solution directory was not found.");
    }
}
