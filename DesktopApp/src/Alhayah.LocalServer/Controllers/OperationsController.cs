using System.Security.Claims;
using Alhayah.Contracts.Domain;
using Alhayah.LocalServer.Authentication;
using Alhayah.LocalServer.Data;
using Alhayah.LocalServer.Domain.Entities;
using Alhayah.LocalServer.Services;
using Microsoft.AspNetCore.Authorization;
using Microsoft.AspNetCore.Mvc;
using Microsoft.EntityFrameworkCore;

namespace Alhayah.LocalServer.Controllers;

[ApiController]
[Authorize(Policy = DevicePolicies.Operations)]
[Route("local/operations")]
public sealed class OperationsController(
    IdempotencyService idempotencyService,
    ConflictService conflictService,
    LocalDbContext dbContext) : ControllerBase
{
    private readonly IdempotencyService _idempotencyService = idempotencyService
        ?? throw new ArgumentNullException(nameof(idempotencyService));
    private readonly ConflictService _conflictService = conflictService ?? throw new ArgumentNullException(nameof(conflictService));
    private readonly LocalDbContext _dbContext = dbContext ?? throw new ArgumentNullException(nameof(dbContext));

    [HttpPost("aid")]
    public async Task<ActionResult<LocalOperationResult>> CreateAid(
        CreateAidOperationRequest request,
        CancellationToken cancellationToken)
    {
        string deviceId = GetDeviceId();
        LocalOperationResult result = await _idempotencyService.ExecuteAsync(
            request.OperationId,
            request.IdempotencyKey,
            deviceId,
            "aid.create",
            request.Envelope,
            (db, envelope, _) =>
            {
                AidOperation aid = new()
                {
                    Id = envelope.Entity.ClientUuid,
                    OperationId = request.OperationId,
                    AidType = request.AidType,
                    EntitlementId = request.EntitlementId,
                    Amount = request.Amount,
                    CurrencyCode = request.CurrencyCode,
                    Status = "Requested",
                    OccurredAtUtc = request.OccurredAtUtc,
                    Notes = request.Notes,
                    LastModifiedByDeviceId = deviceId
                };
                db.AidOperations.Add(aid);
                return Task.FromResult(LocalBusinessResult.Completed(aid.Id, 1));
            },
            cancellationToken).ConfigureAwait(false);
        return ToActionResult(result);
    }

    [HttpPost("entitlements")]
    public async Task<ActionResult<LocalOperationResult>> CreateEntitlement(
        CreateAidEntitlementRequest request,
        CancellationToken cancellationToken)
    {
        string? failure = EntitlementValidation.Validate(request);
        if (failure is not null)
        {
            return BadRequest(failure);
        }

        string status = EntitlementValidation.NormalizeStatus(request.Status);
        string? currencyCode = EntitlementValidation.NormalizeCurrencyCode(request.CurrencyCode);
        string canonicalId = EntityTypes.LocalCanonicalId(request.Envelope.Entity.ClientUuid);
        string deviceId = GetDeviceId();
        await _idempotencyService.RegisterClientUuidAsync(
            EntityTypes.AidEntitlement,
            request.Envelope.Entity.ClientUuid,
            canonicalId,
            cancellationToken).ConfigureAwait(false);
        LocalOperationResult result = await _idempotencyService.ExecuteAsync(
            request.OperationId,
            request.IdempotencyKey,
            deviceId,
            "aid_entitlement.create",
            request.Envelope,
            async (db, envelope, token) =>
            {
                bool compositeKeyTaken = await db.AidEntitlements
                    .IgnoreQueryFilters()
                    .AnyAsync(
                        item => item.FamilyFileIdNumber == request.FamilyFileIdNumber &&
                            item.FamilyMemberClientUuid == request.FamilyMemberClientUuid &&
                            item.AidCycleId == request.AidCycleId &&
                            item.AidCategoryId == request.AidCategoryId,
                        token)
                    .ConfigureAwait(false);
                if (compositeKeyTaken)
                {
                    return LocalBusinessResult.Conflict(
                        envelope.Entity.ClientUuid,
                        null,
                        EntitlementValidation.CollisionConflictType);
                }

                AidEntitlement entitlement = new()
                {
                    Id = envelope.Entity.ClientUuid,
                    FamilyFileIdNumber = request.FamilyFileIdNumber,
                    FamilyMemberClientUuid = request.FamilyMemberClientUuid,
                    BeneficiaryIdentityNumberSnapshot = request.BeneficiaryIdentityNumberSnapshot.Trim(),
                    BeneficiaryFullNameSnapshot = request.BeneficiaryFullNameSnapshot.Trim(),
                    AidCycleId = request.AidCycleId,
                    AidCategoryId = request.AidCategoryId,
                    AidItemId = request.AidItemId,
                    DonorOrganizationId = request.DonorOrganizationId,
                    SupplierId = request.SupplierId,
                    SponsorshipClientUuid = request.SponsorshipClientUuid,
                    Amount = request.Amount,
                    Quantity = request.Quantity,
                    CurrencyCode = currencyCode,
                    Status = status,
                    EligibleAt = request.EligibleAt,
                    Notes = request.Notes,
                    LastModifiedByDeviceId = deviceId
                };
                db.AidEntitlements.Add(entitlement);
                return LocalBusinessResult.Completed(entitlement.Id, 1);
            },
            cancellationToken).ConfigureAwait(false);
        return ToActionResult(result);
    }

    [HttpPost("expenses")]
    public async Task<ActionResult<LocalOperationResult>> CreateExpense(
        CreateExpenseOperationRequest request,
        CancellationToken cancellationToken)
    {
        string deviceId = GetDeviceId();
        LocalOperationResult result = await _idempotencyService.ExecuteAsync(
            request.OperationId,
            request.IdempotencyKey,
            deviceId,
            "expense.create",
            request.Envelope,
            (db, envelope, _) =>
            {
                Expense expense = new()
                {
                    Id = envelope.Entity.ClientUuid,
                    OperationId = request.OperationId,
                    Category = request.Category,
                    SupplierId = request.SupplierId,
                    Amount = request.Amount,
                    CurrencyCode = request.CurrencyCode,
                    IncurredAtUtc = request.IncurredAtUtc,
                    Description = request.Description,
                    LastModifiedByDeviceId = deviceId
                };
                db.Expenses.Add(expense);
                return Task.FromResult(LocalBusinessResult.Completed(expense.Id, 1));
            },
            cancellationToken).ConfigureAwait(false);
        return ToActionResult(result);
    }

    [HttpGet("{operationId:guid}")]
    public async Task<ActionResult<LocalOperationResult>> GetResult(
        Guid operationId,
        CancellationToken cancellationToken)
    {
        LocalOperationResult? result = await _idempotencyService.GetResultAsync(operationId, cancellationToken)
            .ConfigureAwait(false);
        return result is null ? NotFound() : Ok(result);
    }

    [HttpPut("identities/{clientUuid:guid}")]
    public async Task<ActionResult<ClientIdentityMappingView>> ResolveIdentity(
        Guid clientUuid,
        ClientIdentityResolutionRequest request,
        CancellationToken cancellationToken)
    {
        await _idempotencyService.RegisterClientUuidAsync(
            request.EntityType,
            clientUuid,
            request.CanonicalId,
            cancellationToken).ConfigureAwait(false);
        ClientIdentityMappingView? mapping = await _idempotencyService.GetClientIdentityAsync(
            request.EntityType,
            clientUuid,
            cancellationToken).ConfigureAwait(false);
        return Ok(mapping);
    }

    [HttpGet("retention-warnings")]
    public async Task<ActionResult<IReadOnlyList<IdempotencyRetentionWarning>>> GetRetentionWarnings(
        CancellationToken cancellationToken) =>
        Ok(await _idempotencyService.GetRetentionWarningsAsync(cancellationToken).ConfigureAwait(false));

    [HttpGet("conflicts")]
    public async Task<ActionResult<IReadOnlyList<CriticalConflict>>> GetConflicts(
        CancellationToken cancellationToken) =>
        Ok(await _dbContext.CriticalConflicts.AsNoTracking()
            .OrderBy(item => item.CreatedAtUtc)
            .ToListAsync(cancellationToken)
            .ConfigureAwait(false));

    [Authorize(Policy = DevicePolicies.Admin)]
    [HttpPost("conflicts/{conflictId:guid}/decision")]
    public async Task<IActionResult> RecordConflictDecision(
        Guid conflictId,
        ConflictDecisionRequest request,
        CancellationToken cancellationToken)
    {
        bool recorded = await _conflictService.RecordDecisionAsync(
            conflictId,
            request.Decision,
            GetDeviceId(),
            cancellationToken).ConfigureAwait(false);
        return recorded ? NoContent() : NotFound();
    }

    [Authorize(Policy = DevicePolicies.Admin)]
    [HttpPost("cleanup-expired")]
    public async Task<ActionResult<int>> CleanupExpired(CancellationToken cancellationToken) =>
        Ok(await _idempotencyService.CleanupExpiredAsync(cancellationToken).ConfigureAwait(false));

    private ActionResult<LocalOperationResult> ToActionResult(LocalOperationResult result) => result.Status switch
    {
        LocalOperationStatus.Pending => Accepted(result),
        LocalOperationStatus.Conflict => Conflict(result),
        _ => Ok(result)
    };

    private string GetDeviceId() => User.FindFirstValue(DeviceClaimTypes.DeviceId)
        ?? throw new InvalidOperationException("The authenticated device claim is missing.");
}

/// <summary>
/// The server-side contract for a locally created aid entitlement: which values are accepted at all, how they
/// are normalized before they are stored, and the conflict signal used when the composite key is already held by
/// a row the query filter hides (including a soft-deleted one). Every rejection returns a stable machine code so
/// the desktop can show which rule failed instead of a contentless HTTP status.
/// </summary>
public static class EntitlementValidation
{
    public const string CollisionConflictType = "duplicate_entitlement_key";
    public const string SponsorshipReferenceField = "sponsorship_client_uuid";
    public const string FamilyMemberReferenceField = "family_member_client_uuid";
    public const int BeneficiaryIdentityMaxLength = 100;
    public const int BeneficiaryFullNameMaxLength = 400;

    private static readonly string[] AcceptedStatuses = ["approved", "rejected", "cancelled"];
    private static readonly string[] AcceptedReferenceFields =
        [SponsorshipReferenceField, FamilyMemberReferenceField];

    public static IReadOnlyList<string> StatusValues => AcceptedStatuses;

    public static string NormalizeStatus(string status) => status.Trim().ToLowerInvariant();

    public static string? NormalizeCurrencyCode(string? currencyCode) =>
        string.IsNullOrWhiteSpace(currencyCode) ? null : currencyCode.Trim().ToUpperInvariant();

    public static string? Validate(CreateAidEntitlementRequest request)
    {
        ArgumentNullException.ThrowIfNull(request);
        SyncEnvelope envelope = request.Envelope;
        if (envelope.OperationId != request.OperationId ||
            envelope.OperationType != SyncOperationType.Create ||
            !string.Equals(envelope.Entity.EntityType, EntityTypes.AidEntitlement, StringComparison.Ordinal) ||
            StatesAnIdentityTheServerWouldNotAssign(envelope.Entity))
        {
            return FailureCodes.Envelope;
        }

        if (envelope.Entity.ClientUuid == Guid.Empty)
        {
            return FailureCodes.ClientUuid;
        }

        if (envelope.ExtensionData is { } metadata &&
            metadata.Keys.Any(SyncRequestMetadata.InternalKeys.Contains))
        {
            return FailureCodes.InternalMetadata;
        }

        if (request.FamilyFileIdNumber == 0)
        {
            return FailureCodes.FamilyFileIdNumber;
        }

        if (OutsideLength(request.BeneficiaryIdentityNumberSnapshot, BeneficiaryIdentityMaxLength))
        {
            return FailureCodes.BeneficiaryIdentity;
        }

        if (OutsideLength(request.BeneficiaryFullNameSnapshot, BeneficiaryFullNameMaxLength))
        {
            return FailureCodes.BeneficiaryFullName;
        }

        if (request.AidCycleId == Guid.Empty)
        {
            return FailureCodes.AidCycleId;
        }

        if (request.AidCategoryId == Guid.Empty)
        {
            return FailureCodes.AidCategoryId;
        }

        if (request.DonorOrganizationId == Guid.Empty)
        {
            return FailureCodes.DonorOrganization;
        }

        if (request.AidItemId == Guid.Empty || request.SupplierId == Guid.Empty ||
            request.FamilyMemberClientUuid == Guid.Empty || request.SponsorshipClientUuid == Guid.Empty)
        {
            return FailureCodes.OptionalIdentifier;
        }

        if (!AcceptedStatuses.Contains(NormalizeStatus(request.Status), StringComparer.Ordinal))
        {
            return FailureCodes.Status;
        }

        if (request.Amount is decimal amount && amount <= 0m)
        {
            return FailureCodes.Amount;
        }

        if (request.Quantity is decimal quantity && quantity <= 0m)
        {
            return FailureCodes.Quantity;
        }

        string? currencyCode = NormalizeCurrencyCode(request.CurrencyCode);
        if (currencyCode is not null && !IsCurrencyCode(currencyCode))
        {
            return FailureCodes.CurrencyCode;
        }

        bool moneySupplied = request.Amount is not null;
        bool currencySupplied = currencyCode is not null;
        if (moneySupplied != currencySupplied)
        {
            return FailureCodes.CurrencyCode;
        }

        return ValidateReferences(request, envelope);
    }

    /// <summary>
    /// The create endpoint assigns the entitlement identity itself, so a request may state one only in the single
    /// spelling that identity has. A request carrying any other form is refused rather than stored under two ids.
    /// </summary>
    private static bool StatesAnIdentityTheServerWouldNotAssign(EntityDescriptor entity) =>
        entity.CanonicalId is string canonicalId &&
        !string.Equals(canonicalId, EntityTypes.LocalCanonicalId(entity.ClientUuid), StringComparison.Ordinal);

    private static bool OutsideLength(string value, int maxLength) =>
        string.IsNullOrWhiteSpace(value) || value.Trim().Length > maxLength;

    private static bool IsCurrencyCode(string value) =>
        value.Length == 3 && value.All(char.IsLetter) && value == value.ToUpperInvariant();

    private static string? ValidateReferences(CreateAidEntitlementRequest request, SyncEnvelope envelope)
    {
        List<EntityReference> references = envelope.Entity.References;
        string[] fieldNames = [.. references.Select(reference => reference.FieldName)];
        if (fieldNames.Distinct(StringComparer.Ordinal).Count() != fieldNames.Length)
        {
            return FailureCodes.DuplicateReferenceField;
        }

        if (fieldNames.Any(name => string.IsNullOrWhiteSpace(name)) ||
            fieldNames.Any(name => !AcceptedReferenceFields.Contains(name, StringComparer.Ordinal)))
        {
            return FailureCodes.ReferenceField;
        }

        foreach (EntityReference reference in references)
        {
            if (reference.Kind != EntityReferenceKind.Field ||
                reference.TargetClientUuid is not Guid targetUuid ||
                targetUuid == Guid.Empty ||
                reference.IsDeleted)
            {
                return FailureCodes.ReferenceTarget;
            }

            if (reference.FieldName == SponsorshipReferenceField)
            {
                if (reference.TargetEntityType != EntityTypes.Sponsorship ||
                    targetUuid != request.SponsorshipClientUuid)
                {
                    return FailureCodes.ReferenceTarget;
                }
            }
            else if (reference.TargetEntityType != EntityTypes.Family || targetUuid != request.FamilyMemberClientUuid)
            {
                return FailureCodes.ReferenceTarget;
            }
        }

        bool referencesSponsorship = fieldNames.Contains(SponsorshipReferenceField, StringComparer.Ordinal);
        bool referencesMember = fieldNames.Contains(FamilyMemberReferenceField, StringComparer.Ordinal);
        bool sponsorsSupplied = request.SponsorshipClientUuid is not null;
        bool memberSupplied = request.FamilyMemberClientUuid is not null;
        if (referencesSponsorship != sponsorsSupplied || referencesMember != memberSupplied)
        {
            return FailureCodes.ReferenceField;
        }

        return null;
    }

    public static class FailureCodes
    {
        public const string Envelope = "entitlement_envelope";
        public const string ClientUuid = "entitlement_client_uuid";
        public const string InternalMetadata = "entitlement_internal_metadata";
        public const string FamilyFileIdNumber = "entitlement_family_file_id";
        public const string BeneficiaryIdentity = "entitlement_beneficiary_identity";
        public const string BeneficiaryFullName = "entitlement_beneficiary_name";
        public const string AidCycleId = "entitlement_aid_cycle";
        public const string AidCategoryId = "entitlement_aid_category";
        public const string DonorOrganization = "entitlement_donor_organization";
        public const string OptionalIdentifier = "entitlement_optional_identifier";
        public const string Status = "entitlement_status";
        public const string Amount = "entitlement_amount";
        public const string Quantity = "entitlement_quantity";
        public const string CurrencyCode = "entitlement_currency_code";
        public const string ReferenceField = "entitlement_reference_field";
        public const string ReferenceTarget = "entitlement_reference_target";
        public const string DuplicateReferenceField = "entitlement_duplicate_reference";
    }
}

public sealed class CreateAidOperationRequest
{
    public required Guid OperationId { get; init; }

    public string? IdempotencyKey { get; init; }

    public required SyncEnvelope Envelope { get; init; }

    public required string AidType { get; init; }

    public Guid? EntitlementId { get; init; }

    public required decimal Amount { get; init; }

    public required string CurrencyCode { get; init; }

    public required DateTimeOffset OccurredAtUtc { get; init; }

    public string? Notes { get; init; }
}

public sealed class CreateAidEntitlementRequest
{
    public required Guid OperationId { get; init; }

    public string? IdempotencyKey { get; init; }

    public required SyncEnvelope Envelope { get; init; }

    public required ulong FamilyFileIdNumber { get; init; }

    public Guid? FamilyMemberClientUuid { get; init; }

    public required string BeneficiaryIdentityNumberSnapshot { get; init; }

    public required string BeneficiaryFullNameSnapshot { get; init; }

    public required Guid AidCycleId { get; init; }

    public required Guid AidCategoryId { get; init; }

    public Guid? AidItemId { get; init; }

    public required Guid DonorOrganizationId { get; init; }

    public Guid? SupplierId { get; init; }

    public Guid? SponsorshipClientUuid { get; init; }

    public decimal? Amount { get; init; }

    public decimal? Quantity { get; init; }

    public string? CurrencyCode { get; init; }

    public required string Status { get; init; }

    public required DateTimeOffset EligibleAt { get; init; }

    public string? Notes { get; init; }
}

public sealed class CreateExpenseOperationRequest
{
    public required Guid OperationId { get; init; }

    public string? IdempotencyKey { get; init; }

    public required SyncEnvelope Envelope { get; init; }

    public required string Category { get; init; }

    public Guid? SupplierId { get; init; }

    public required decimal Amount { get; init; }

    public required string CurrencyCode { get; init; }

    public required DateTimeOffset IncurredAtUtc { get; init; }

    public string? Description { get; init; }
}

public sealed class ClientIdentityResolutionRequest
{
    public required string EntityType { get; init; }

    public string? CanonicalId { get; init; }
}

public sealed class ConflictDecisionRequest
{
    public required string Decision { get; init; }
}
