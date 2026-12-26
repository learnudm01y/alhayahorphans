using System.Text.Json;
using System.Globalization;
using System.Security.Claims;
using Alhayah.Contracts.Domain;
using Alhayah.LocalServer.Authentication;
using Alhayah.LocalServer.Controllers;
using Alhayah.LocalServer.Data;
using Alhayah.LocalServer.Domain.Entities;
using Alhayah.LocalServer.Services;
using Microsoft.AspNetCore.Http;
using Microsoft.AspNetCore.Mvc;
using Microsoft.EntityFrameworkCore;
using Xunit;

namespace Alhayah.LocalServer.Tests;

/// <summary>
/// Drives OperationsController.CreateEntitlement through the real Local Server pipeline, the same way
/// LocalServerSyncConnector.PushAsync does, so the stored canonical identity, the accepted value sets and
/// the persisted payload are the ones the desktop later reads.
/// </summary>
public sealed class AidEntitlementOperationsTests
{
    private const string DeviceId = "synthetic-device-034";
    private const ulong FamilyFileIdNumber = 42001;
    private static readonly Guid AidCycleId = Guid.Parse("bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb");
    private static readonly Guid AidCategoryId = Guid.Parse("cccccccc-cccc-cccc-cccc-cccccccccccc");
    private static readonly Guid DonorOrganizationId = Guid.Parse("eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee");

    [Fact]
    public async Task CreateEntitlement_WithContractValidRequest_StoresDCanonicalIdentityAndSnapshotPayload()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid operationId = Guid.NewGuid();
        Guid entitlementId = Guid.NewGuid();
        Guid sponsorshipId = Guid.NewGuid();

        SendOutcome outcome = await SendAsync(
            Controller(context, time),
            Request(operationId, entitlementId, sponsorshipId: sponsorshipId));

        Assert.Equal(StatusCodes.Status200OK, outcome.StatusCode);
        Assert.Equal(LocalOperationStatus.Completed, outcome.Body!.Status);
        Assert.Equal(operationId, outcome.Body.OperationId);
        Assert.Equal(entitlementId, outcome.Body.EntityId);
        AidEntitlement stored = await context.AidEntitlements.SingleAsync();
        Assert.Equal(FamilyFileIdNumber, stored.FamilyFileIdNumber);
        Assert.Equal(sponsorshipId, stored.SponsorshipClientUuid);
        Assert.Equal("ILS", stored.CurrencyCode);
        Assert.Equal("approved", stored.Status);
        ClientIdentityMappingEntity mapping = await context.ClientIdentities
            .SingleAsync(item => item.ClientUuid == entitlementId);
        Assert.Equal($"local:{entitlementId:D}", mapping.CanonicalId);
        using JsonDocument payload = JsonDocument.Parse((await context.LocalChangeLogs.SingleAsync()).PayloadJson!);
        Assert.Equal(sponsorshipId.ToString("D"), payload.RootElement.GetProperty("sponsorshipClientUuid").GetString());
        Assert.Equal(FamilyFileIdNumber, payload.RootElement.GetProperty("familyFileIdNumber").GetUInt64());
        Assert.Equal(80.00m, payload.RootElement.GetProperty("amount").GetDecimal());
        Assert.Equal("ILS", payload.RootElement.GetProperty("currencyCode").GetString());
        Assert.Equal(
            ["aidCategoryId", "aidCycleId", "aidItemId", "amount", "beneficiaryFullNameSnapshot",
                "beneficiaryIdentityNumberSnapshot", "concurrencyToken", "createdAtUtc", "currencyCode",
                "deletedAtUtc", "deletedByDeviceId", "donorOrganizationId", "eligibleAt", "familyFileIdNumber",
                "familyMemberClientUuid", "id", "lastModifiedByDeviceId", "notes", "quantity", "rowVersion",
                "sponsorshipClientUuid", "status", "supplierId", "updatedAtUtc"],
            payload.RootElement.EnumerateObject().Select(property => property.Name).OrderBy(name => name, StringComparer.Ordinal).ToArray());
    }

    [Fact]
    public async Task CreateEntitlement_WithInternalMetadataInEnvelope_RejectsBeforeAnyWrite()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        CreateAidEntitlementRequest request = Request(
            Guid.NewGuid(),
            Guid.NewGuid(),
            envelopeExtension: new Dictionary<string, System.Text.Json.JsonElement>
            {
                ["desktopSaveRequestSha256"] = System.Text.Json.JsonSerializer.SerializeToElement(new string('0', 64))
            });

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.InternalMetadata, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
        Assert.False(await context.ClientIdentities.AnyAsync());
        Assert.False(await context.IdempotencyRecords.AnyAsync());
        Assert.False(await context.LocalChangeLogs.AnyAsync());
    }

    [Theory]
    [InlineData("")]
    [InlineData("   ")]
    [InlineData("pending-review")]
    public async Task CreateEntitlement_WithStatusOutsideAcceptedSet_ReturnsBadRequestWithoutRows(string status)
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();

        SendOutcome outcome = await SendAsync(
            Controller(context, time),
            Request(Guid.NewGuid(), Guid.NewGuid(), status: status));

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.Status, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
        Assert.False(await context.ClientIdentities.AnyAsync());
        Assert.False(await context.IdempotencyRecords.AnyAsync());
        Assert.False(await context.LocalChangeLogs.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithZeroAidCycle_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        CreateAidEntitlementRequest request = Request(Guid.NewGuid(), Guid.NewGuid(), aidCycleId: Guid.Empty);

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.AidCycleId, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
        Assert.False(await context.ClientIdentities.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithBlankClientUuid_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();

        SendOutcome outcome = await SendAsync(Controller(context, time), Request(Guid.NewGuid(), Guid.Empty));

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.ClientUuid, outcome.Error);
        Assert.False(await context.ClientIdentities.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithOverlongBeneficiaryName_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        CreateAidEntitlementRequest request = Request(
            Guid.NewGuid(), Guid.NewGuid(), beneficiaryFullName: new string('ن', 401));

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.BeneficiaryFullName, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
    }

    [Theory]
    [InlineData(-1)]
    [InlineData(0)]
    public async Task CreateEntitlement_WithNonPositiveMoney_ReturnsBadRequestWithoutRows(decimal amount)
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();

        SendOutcome outcome = await SendAsync(
            Controller(context, time),
            Request(Guid.NewGuid(), Guid.NewGuid(), amount: amount));

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.Amount, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithUnknownReferenceFieldName_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid sponsorshipId = Guid.NewGuid();
        CreateAidEntitlementRequest request = Request(Guid.NewGuid(), Guid.NewGuid(), sponsorshipId: sponsorshipId);
        SetReferences(request.Envelope, new EntityReference
        {
            FieldName = "sponsorship_reference",
            TargetEntityType = EntityTypes.Sponsorship,
            TargetClientUuid = sponsorshipId,
            TargetCanonicalId = $"canonical-{sponsorshipId:N}",
            Kind = EntityReferenceKind.Field
        });

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.ReferenceField, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
        Assert.False(await context.ClientIdentities.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithEmptyTargetReference_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        CreateAidEntitlementRequest request = Request(Guid.NewGuid(), Guid.NewGuid());
        SetReferences(request.Envelope, MemberReference(Guid.Empty));

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.ReferenceTarget, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithDuplicatedReferenceField_ReturnsBadRequestWithoutRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid memberId = Guid.NewGuid();
        CreateAidEntitlementRequest request = Request(Guid.NewGuid(), Guid.NewGuid(), familyMemberClientUuid: memberId);
        SetReferences(request.Envelope, MemberReference(memberId), MemberReference(memberId));

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.DuplicateReferenceField, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
    }

    [Fact]
    public async Task CreateEntitlement_WithLowercaseAndPaddedMoneyAndStatus_NormalizesBeforeCommit()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        CreateAidEntitlementRequest request = Request(
            Guid.NewGuid(),
            Guid.NewGuid(),
            status: "  Approved  ",
            amount: 80.00m,
            currencyCode: " ils ");

        Assert.Equal(StatusCodes.Status200OK, (await SendAsync(Controller(context, time), request)).StatusCode);

        AidEntitlement stored = await context.AidEntitlements.SingleAsync();
        Assert.Equal("ILS", stored.CurrencyCode);
        Assert.Equal("approved", stored.Status);
        using JsonDocument payload = JsonDocument.Parse((await context.LocalChangeLogs.SingleAsync()).PayloadJson!);
        Assert.Equal("ILS", payload.RootElement.GetProperty("currencyCode").GetString());
        Assert.Equal("approved", payload.RootElement.GetProperty("status").GetString());
        Assert.Equal(80.00m, payload.RootElement.GetProperty("amount").GetDecimal());
    }

    [Fact]
    public async Task CreateEntitlement_AfterSameCompositeKeyWasSoftDeleted_ReturnsConflictWithoutNewRows()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid firstOperationId = Guid.NewGuid();
        Guid firstEntitlementId = Guid.NewGuid();
        Assert.Equal(
            StatusCodes.Status200OK,
            (await SendAsync(Controller(context, time), Request(firstOperationId, firstEntitlementId))).StatusCode);
        AidEntitlement survivor = await context.AidEntitlements.SingleAsync();
        survivor.DeletedAtUtc = new DateTimeOffset(2026, 12, 1, 0, 0, 0, TimeSpan.Zero);
        survivor.DeletedByDeviceId = DeviceId;
        await context.SaveChangesAsync();
        Guid secondOperationId = Guid.NewGuid();
        Guid secondEntitlementId = Guid.NewGuid();

        SendOutcome outcome = await SendAsync(
            Controller(context, time),
            Request(secondOperationId, secondEntitlementId));

        Assert.Equal(StatusCodes.Status409Conflict, outcome.StatusCode);
        Assert.Equal(LocalOperationStatus.Conflict, outcome.Body!.Status);
        Assert.Equal(EntitlementValidation.CollisionConflictType, outcome.Body.ConflictType);
        Assert.Equal(secondOperationId, outcome.Body.OperationId);
        List<AidEntitlement> rows = await context.AidEntitlements.IgnoreQueryFilters().ToListAsync();
        Assert.Single(rows);
        Assert.Equal(firstEntitlementId, rows[0].Id);
        Assert.Equal(0, await context.LocalChangeLogs.CountAsync(change => change.EntityId == secondEntitlementId));
        Assert.Equal(2, await context.IdempotencyRecords.CountAsync());
    }

    [Fact]
    public async Task CreateEntitlement_ReplayedWithTheSameIdentity_KeepsOneUnifiedCanonicalMapping()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid operationId = Guid.NewGuid();
        Guid entitlementId = Guid.NewGuid();
        CreateAidEntitlementRequest request = Request(operationId, entitlementId);

        SendOutcome first = await SendAsync(Controller(context, time), request);
        SendOutcome replay = await SendAsync(Controller(context, time), request);

        // The identity is registered before the business action runs, so a request that spells the canonical
        // identifier differently from the connector would fail this second call with a collision. One spelling is
        // what keeps a durable replay able to reach its stored result.
        Assert.Equal(StatusCodes.Status200OK, first.StatusCode);
        Assert.Equal(StatusCodes.Status200OK, replay.StatusCode);
        Assert.Equal(LocalOperationStatus.Completed, replay.Body!.Status);
        Assert.Equal(operationId, replay.Body.OperationId);
        Assert.Equal(entitlementId, replay.Body.EntityId);
        Assert.Single(await context.AidEntitlements.ToListAsync());
        Assert.Single(await context.LocalChangeLogs.Where(change => change.EntityId == entitlementId).ToListAsync());
        Assert.Equal(1, await context.IdempotencyRecords.CountAsync(record => record.OperationId == operationId));
        ClientIdentityMappingEntity mapping = await context.ClientIdentities
            .SingleAsync(item => item.ClientUuid == entitlementId);
        Assert.Equal(EntityTypes.LocalCanonicalId(entitlementId), mapping.CanonicalId, StringComparer.Ordinal);
        Assert.Equal($"local:{entitlementId:D}", mapping.CanonicalId, StringComparer.Ordinal);
    }

    [Fact]
    public async Task CreateEntitlement_StatingTheUnifiedLocalIdentity_IsAcceptedAndKeepsThatMapping()
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid entitlementId = Guid.NewGuid();
        CreateAidEntitlementRequest request = Request(
            Guid.NewGuid(),
            entitlementId,
            entityCanonicalId: EntityTypes.LocalCanonicalId(entitlementId));

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status200OK, outcome.StatusCode);
        ClientIdentityMappingEntity mapping = await context.ClientIdentities
            .SingleAsync(item => item.ClientUuid == entitlementId);
        Assert.Equal(EntityTypes.LocalCanonicalId(entitlementId), mapping.CanonicalId, StringComparer.Ordinal);
    }

    [Theory]
    [InlineData("N")]
    [InlineData("B")]
    [InlineData("empty")]
    [InlineData("foreign")]
    public async Task CreateEntitlement_StatingAnotherIdentitySpelling_IsRefusedBeforeAnyWrite(string spelling)
    {
        using LocalServerTestHarness harness = new();
        TestTimeProvider time = new();
        await using LocalDbContext context = harness.CreateContext();
        await context.Database.MigrateAsync();
        Guid entitlementId = Guid.NewGuid();
        string statedCanonicalId = spelling switch
        {
            "empty" => string.Empty,
            "foreign" => EntityTypes.LocalCanonicalId(Guid.Parse("11111111-1111-1111-1111-111111111111")),
            _ => $"local:{entitlementId.ToString(spelling, CultureInfo.InvariantCulture)}"
        };
        CreateAidEntitlementRequest request = Request(
            Guid.NewGuid(),
            entitlementId,
            entityCanonicalId: statedCanonicalId);

        SendOutcome outcome = await SendAsync(Controller(context, time), request);

        Assert.Equal(StatusCodes.Status400BadRequest, outcome.StatusCode);
        Assert.Equal(EntitlementValidation.FailureCodes.Envelope, outcome.Error);
        Assert.False(await context.AidEntitlements.AnyAsync());
        Assert.False(await context.ClientIdentities.AnyAsync());
        Assert.False(await context.IdempotencyRecords.AnyAsync());
        Assert.False(await context.LocalChangeLogs.AnyAsync());
    }

    private static EntityReference MemberReference(Guid memberClientUuid) => new()
    {
        FieldName = "family_member_client_uuid",
        TargetEntityType = EntityTypes.Family,
        TargetClientUuid = memberClientUuid,
        Kind = EntityReferenceKind.Field
    };

    /// <summary>
    /// Replaces the reference set of an already-built request. The descriptor exposes its references as an
    /// init-only list, so a negative case states its own set by mutating that list instead of assigning it.
    /// </summary>
    private static void SetReferences(SyncEnvelope envelope, params EntityReference[] references)
    {
        envelope.Entity.References.Clear();
        foreach (EntityReference reference in references)
        {
            envelope.Entity.References.Add(reference);
        }
    }

    private static CreateAidEntitlementRequest Request(
        Guid operationId,
        Guid entitlementId,
        Guid? familyMemberClientUuid = null,
        string status = "approved",
        decimal? amount = 80.00m,
        string? currencyCode = "ILS",
        Guid? sponsorshipId = null,
        string? entityCanonicalId = null,
        Guid? aidCycleId = null,
        string? beneficiaryFullName = null,
        Dictionary<string, System.Text.Json.JsonElement>? envelopeExtension = null)
    {
        List<EntityReference> references = [];
        if (familyMemberClientUuid is Guid memberUuid)
        {
            references.Add(MemberReference(memberUuid));
        }

        if (sponsorshipId is Guid sponsorshipUuid)
        {
            // The connector refuses to push an entitlement whose cross-owner reference is still unresolved, so a
            // request that reaches this endpoint already states the target canonical id. Without it the identity
            // map reports the operation as pending and no row is written.
            references.Add(new EntityReference
            {
                FieldName = "sponsorship_client_uuid",
                TargetEntityType = EntityTypes.Sponsorship,
                TargetClientUuid = sponsorshipUuid,
                TargetCanonicalId = $"canonical-{sponsorshipUuid:N}",
                Kind = EntityReferenceKind.Field
            });
        }

        SyncEnvelope envelope = new()
        {
            OperationId = operationId,
            SourceId = new SyncSourceId("local:synthetic-entitlements"),
            DeviceId = DeviceId,
            Entity = new EntityDescriptor
            {
                EntityType = EntityTypes.AidEntitlement,
                ClientUuid = entitlementId,
                CanonicalId = entityCanonicalId,
                References = references
            },
            OperationType = SyncOperationType.Create,
            RowVersion = null,
            BaseVersion = null,
            OccurredAtUtc = new DateTimeOffset(2026, 12, 6, 8, 0, 0, TimeSpan.Zero),
            Patches = Array.Empty<FieldPatch>(),
            ExtensionData = envelopeExtension
        };
        return new CreateAidEntitlementRequest
        {
            OperationId = operationId,
            IdempotencyKey = $"synthetic-entitlement-{operationId:N}",
            Envelope = envelope,
            FamilyFileIdNumber = FamilyFileIdNumber,
            FamilyMemberClientUuid = familyMemberClientUuid,
            BeneficiaryIdentityNumberSnapshot = "SYNTHETIC-ENTITLEMENT-IDENTITY",
            BeneficiaryFullNameSnapshot = beneficiaryFullName ?? "Synthetic entitlement beneficiary",
            AidCycleId = aidCycleId ?? AidCycleId,
            AidCategoryId = AidCategoryId,
            DonorOrganizationId = DonorOrganizationId,
            SponsorshipClientUuid = sponsorshipId,
            Amount = amount,
            Quantity = 4m,
            CurrencyCode = currencyCode,
            Status = status,
            EligibleAt = new DateTimeOffset(2026, 12, 6, 9, 0, 0, TimeSpan.Zero),
            Notes = null
        };
    }

    private static async Task<SendOutcome> SendAsync(
        OperationsController controller,
        CreateAidEntitlementRequest request)
    {
        ActionResult<LocalOperationResult> action = await controller.CreateEntitlement(request, CancellationToken.None);
        if (action.Value is LocalOperationResult direct)
        {
            return new SendOutcome(StatusCodes.Status200OK, direct, null);
        }

        ObjectResult result = Assert.IsAssignableFrom<ObjectResult>(action.Result);
        return new SendOutcome(
            result.StatusCode ?? StatusCodes.Status200OK,
            result.Value as LocalOperationResult,
            result.Value is LocalOperationResult ? null : result.Value);
    }

    private static OperationsController Controller(LocalDbContext context, TimeProvider time)
    {
        (ConflictService conflicts, IdempotencyService idempotency) = OperationsTests.CreateServices(
            context,
            time,
            new RecordingSyncNotifier());
        OperationsController controller = new(idempotency, conflicts, context);
        ClaimsIdentity identity = new([new Claim(DeviceClaimTypes.DeviceId, DeviceId)], authenticationType: "Synthetic");
        controller.ControllerContext = new ControllerContext
        {
            HttpContext = new DefaultHttpContext { User = new ClaimsPrincipal(identity) }
        };
        return controller;
    }

    private sealed record SendOutcome(int StatusCode, LocalOperationResult? Body, object? Error);
}
