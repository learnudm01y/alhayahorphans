using System.Text.Json;

namespace Alhayah.Contracts.Domain;

/// <summary>
/// Envelope extension keys owned by the device service. They carry durable commit metadata and
/// must never reach a remote request body.
/// </summary>
public static class SyncRequestMetadata
{
    public const string Receipt = "desktopSaveRequestSha256";
    public const string CreatePayloadSnapshot = "desktopCreatePayloadSnapshot";
    public const string SponsorshipCreatePayload = "desktopSponsorshipCreatePayload";
    public const string ConflictSnapshot = "desktopConflictSnapshot";
    public const string ConflictResolutionDispatch = "desktopConflictResolution";
    public const string ServerConflict = "desktopServerConflict";
    public const string LocalRequestPath = "desktopLocalRequestPath";
    public const string LocalRequestBody = "desktopLocalRequestBody";

    public static IReadOnlySet<string> InternalKeys { get; } = new HashSet<string>(StringComparer.Ordinal)
    {
        Receipt,
        CreatePayloadSnapshot,
        SponsorshipCreatePayload,
        ConflictSnapshot,
        ConflictResolutionDispatch,
        ServerConflict,
        LocalRequestPath,
        LocalRequestBody
    };

    public static bool TryReadObjectSnapshot(
        IReadOnlyDictionary<string, JsonElement>? extensionData,
        string key,
        out JsonElement snapshot)
    {
        if (extensionData is not null &&
            extensionData.TryGetValue(key, out JsonElement candidate) &&
            candidate.ValueKind == JsonValueKind.Object)
        {
            snapshot = candidate;
            return true;
        }

        snapshot = default;
        return false;
    }

    public static Dictionary<string, JsonElement>? WithoutInternalKeys(
        IReadOnlyDictionary<string, JsonElement>? extensionData)
    {
        if (extensionData is null)
        {
            return null;
        }

        Dictionary<string, JsonElement> external = extensionData
            .Where(pair => !InternalKeys.Contains(pair.Key))
            .ToDictionary(pair => pair.Key, pair => pair.Value, StringComparer.Ordinal);
        return external.Count == 0 ? null : external;
    }
}
