namespace Alhayah.LocalServer.Domain.Entities;

public sealed class AidEntitlement : LocalEntity
{
    public ulong FamilyFileIdNumber { get; set; }
    public Guid? FamilyMemberClientUuid { get; set; }
    public string BeneficiaryIdentityNumberSnapshot { get; set; } = string.Empty;
    public string BeneficiaryFullNameSnapshot { get; set; } = string.Empty;
    public Guid AidCycleId { get; set; }
    public Guid AidCategoryId { get; set; }
    public Guid? AidItemId { get; set; }
    public Guid DonorOrganizationId { get; set; }
    public Guid? SupplierId { get; set; }
    public Guid? SponsorshipClientUuid { get; set; }
    public decimal? Amount { get; set; }
    public decimal? Quantity { get; set; }
    public string? CurrencyCode { get; set; }
    public string Status { get; set; } = string.Empty;
    public DateTimeOffset EligibleAt { get; set; }
    public string? Notes { get; set; }
}
