namespace Alhayah.LocalServer.Domain.Entities;

public sealed class AidEntitlement : LocalEntity
{
    /// <summary>
    /// The beneficiary snapshots are the only readable identity of an entitlement once its parent rows are
    /// renamed or removed, so every construction site must state them. Entity Framework materializes through
    /// this constructor and is exempt from the required-member check.
    /// </summary>
    [System.Diagnostics.CodeAnalysis.RequiredMembers]
    public AidEntitlement()
    {
    }

    public ulong FamilyFileIdNumber { get; set; }
    public Guid? FamilyMemberClientUuid { get; set; }
    public required string BeneficiaryIdentityNumberSnapshot { get; set; }
    public required string BeneficiaryFullNameSnapshot { get; set; }
    public Guid AidCycleId { get; set; }
    public Guid AidCategoryId { get; set; }
    public Guid? AidItemId { get; set; }
    public Guid DonorOrganizationId { get; set; }
    public Guid? SupplierId { get; set; }
    public Guid? SponsorshipClientUuid { get; set; }
    public decimal? Amount { get; set; }
    public decimal? Quantity { get; set; }
    public string? CurrencyCode { get; set; }
    public required string Status { get; set; }
    public DateTimeOffset EligibleAt { get; set; }
    public string? Notes { get; set; }
}
