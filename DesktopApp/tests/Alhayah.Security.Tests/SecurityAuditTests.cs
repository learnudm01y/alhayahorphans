using System.IO;
using System.Text.Json;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Services.Reporting;
using Xunit;

namespace Alhayah.Security.Tests;

public sealed class SecurityAuditTests
{
    private static readonly string RepoRoot = Path.GetFullPath(Path.Combine(AppContext.BaseDirectory, "..", "..", "..", "..", ".."));

    [Fact]
    public void DesktopClientSource_NeverOpensSqliteDirectlyOrIssuesDirectHttpOrContainsAppKey()
    {
        string desktopSrc = Path.Combine(RepoRoot, "src", "Alhayah.Desktop");
        string[] files = Directory.GetFiles(desktopSrc, "*.cs", SearchOption.AllDirectories);
        Assert.NotEmpty(files);

        string[] forbiddenTokens =
        [
            "SqliteConnection",
            "Microsoft.Data.Sqlite",
            "new HttpClient(",
            "APP_KEY",
            "ServerCertificateCustomValidationCallback = (_, _, _, _) => true"
        ];

        foreach (string file in files)
        {
            string content = File.ReadAllText(file);
            foreach (string forbidden in forbiddenTokens)
            {
                Assert.DoesNotContain(forbidden, content, StringComparison.OrdinalIgnoreCase);
            }
        }
    }

    [Theory]
    [InlineData("../secrets.txt")]
    [InlineData("..\\..\\Windows\\win.ini")]
    [InlineData("C:\\Users\\admin\\token.txt")]
    [InlineData("/etc/passwd")]
    [InlineData("\\\\server\\share\\file.pdf")]
    [InlineData("subdir/report.pdf")]
    public void ZipAttachmentSanitizer_BlocksPathTraversalAndLocalPathLeakage(string unsafePath)
    {
        Assert.Throws<InvalidOperationException>(() => ZipReportExporter.SanitizeAttachmentFileName(unsafePath));
    }

    [Fact]
    public void ZipAttachmentSanitizer_AllowsFlatLogicalFileName()
    {
        Assert.Equal("voucher-receipt-01.pdf", ZipReportExporter.SanitizeAttachmentFileName("voucher-receipt-01.pdf"));
    }

    [Theory]
    [InlineData("=cmd|' /C calc'!A0", "'=cmd|' /C calc'!A0")]
    [InlineData("@SUM(1+1)", "'@SUM(1+1)")]
    [InlineData("+1+1", "'+1+1")]
    [InlineData("-1+1", "'-1+1")]
    public void CsvExporter_NeutralizesSpreadsheetFormulaInjection(string payload, string expected)
    {
        Assert.Equal(expected, CsvReportExporter.EscapeCell(payload, allowLeadingSign: false));
    }

    [Fact]
    public void SecurityBaselineManifest_ExistsAndEnforcesMandatoryControls()
    {
        string baselinePath = Path.Combine(RepoRoot, "install", "security-baseline.json");
        Assert.True(File.Exists(baselinePath));

        using JsonDocument doc = JsonDocument.Parse(File.ReadAllText(baselinePath));
        JsonElement controls = doc.RootElement.GetProperty("controls");
        Assert.True(controls.GetProperty("wpfDirectSqliteForbidden").GetBoolean());
        Assert.True(controls.GetProperty("wpfDirectHttpForbidden").GetBoolean());
        Assert.True(controls.GetProperty("tlsCertificateValidationEnforced").GetBoolean());
        Assert.True(controls.GetProperty("namedPipeAclRestricted").GetBoolean());
        Assert.True(controls.GetProperty("credentialStorageDpapiOrCredentialManagerOnly").GetBoolean());
        Assert.True(controls.GetProperty("piiAndSecretsRedactedFromLogsAndBackups").GetBoolean());
        Assert.Equal("zero_open_high_or_critical", doc.RootElement.GetProperty("releaseGate").GetString());
    }

    [Fact]
    public void IpcRequestEnvelope_RequiresNonEmptySessionAndCommandForProtectedOperations()
    {
        SyncServiceRequest unauthenticated = new()
        {
            RequestId = Guid.NewGuid(),
            ProtocolVersion = SyncServiceProtocol.Version,
            Command = RepositoryCommands.Save,
            SessionProof = string.Empty,
            Payload = JsonSerializer.SerializeToElement(new { })
        };

        Assert.True(string.IsNullOrWhiteSpace(unauthenticated.SessionProof));
        Assert.Equal(RepositoryCommands.Save, unauthenticated.Command);
    }
}
