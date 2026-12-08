using System.Text.Json;
using System.Text.Json.Serialization;

namespace Alhayah.Contracts.Domain;

[JsonConverter(typeof(JsonStringEnumConverter<EntityReferenceKind>))]
public enum EntityReferenceKind
{
    Field,
    Attachment
}

public static class EntityTypes
{
    public const string Family = "laravel.data";
    public const string Orphan = "laravel.re_people";
    public const string Attachment = "laravel.attachments";
    public const string Sponsorship = "laravel.sponsorships";
    public const string AidEntitlement = "AidEntitlement";

    /// <summary>
    /// The only canonical identifier format for rows that exist on this device and have no Laravel twin.
    /// The "D" form is what Local Server change-feed snapshots carry, so every writer and reader must use it.
    /// </summary>
    public static string LocalCanonicalId(Guid clientUuid) => $"local:{clientUuid:D}";
}

/// <summary>
/// Payload keys shared by the desktop editor that writes entitlements, the connector that turns a payload
/// into a Local Server request, and the sponsorship projection that reads them back.
/// </summary>
public static class EntitlementPayload
{
    public const string FamilyFileIdNumber = "familyFileIdNumber";
    public const string SponsorshipClientUuid = "sponsorshipClientUuid";
    public const string Status = "status";
    public const string Amount = "amount";
    public const string Quantity = "quantity";
    public const string CurrencyCode = "currencyCode";

    public static string[] All { get; } =
    [
        FamilyFileIdNumber,
        SponsorshipClientUuid,
        Status,
        Amount,
        Quantity,
        CurrencyCode
    ];
}

public sealed record EntityDescriptor
{
    [JsonPropertyName("entityType")]
    public required string EntityType { get; init; }

    [JsonPropertyName("clientUuid")]
    public required Guid ClientUuid { get; init; }

    [JsonPropertyName("canonicalId")]
    public string? CanonicalId { get; init; }

    [JsonPropertyName("references")]
    public required List<EntityReference> References { get; init; }

    [JsonExtensionData]
    public Dictionary<string, JsonElement>? ExtensionData { get; init; }
}

public sealed record EntityReference
{
    [JsonPropertyName("fieldName")]
    public required string FieldName { get; init; }

    [JsonPropertyName("targetEntityType")]
    public required string TargetEntityType { get; init; }

    [JsonPropertyName("targetClientUuid")]
    public Guid? TargetClientUuid { get; init; }

    [JsonPropertyName("targetCanonicalId")]
    public string? TargetCanonicalId { get; init; }

    [JsonPropertyName("kind")]
    public required EntityReferenceKind Kind { get; init; }

    [JsonPropertyName("isDeleted")]
    public bool IsDeleted { get; set; }

    [JsonExtensionData]
    public Dictionary<string, JsonElement>? ExtensionData { get; init; }
}
