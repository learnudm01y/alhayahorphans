using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class ExternalReferenceTests
{
    [Fact]
    public async Task AidWithUnresolvedReference_IsStoredLocallyAndKeptPending()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        h.SyncState = SyncStateCodes.Held;
        Guid entitlementId = h.SeedEntitlement(canonicalId: null, beneficiary: "مستفيد اصطناعي");
        AidExpenseEdit edit = NewAidEdit(h);
        AidExpenseLookup lookup = (await h.Service.LookupsAsync("entitlementId")).Single(option => option.ClientUuid == entitlementId);
        edit.SetLookup("entitlementId", lookup);
        AidExpenseSubmission submission = h.Service.Prepare(edit)!;

        AidExpenseSaveResult result = await h.Service.SaveAsync(submission);

        Assert.True(result.Committed);
        EntityReference reference = Assert.Single(submission.Request.Envelope.Entity.References);
        Assert.Equal("entitlementId", reference.FieldName);
        Assert.Equal(entitlementId, reference.TargetClientUuid);
        Assert.Null(reference.TargetCanonicalId);
        Assert.Equal(entitlementId.ToString("D"), new AidExpenseRecord(result.Record!).Text("entitlementId"));
        Assert.Equal(IdentityStateCodes.PendingReference, result.State!.IdentityState);
        Assert.Contains("محتجز", result.Message);
    }

    [Fact]
    public async Task ReferenceBecomesReady_OnceTheServerPublishesTheCanonicalId()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        Guid entitlementId = h.SeedEntitlement(canonicalId: null, beneficiary: "مستفيد اصطناعي");
        AidExpenseEdit edit = NewAidEdit(h);
        edit.SetLookup("entitlementId", (await h.Service.LookupsAsync("entitlementId")).Single(option => option.ClientUuid == entitlementId));
        AidExpenseSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(edit)!);
        Assert.Equal(IdentityStateCodes.PendingReference, result.State!.IdentityState);

        h.GrantCanonicalId(result.Record!.ClientUuid, "entitlementId", EntityTypes.LocalCanonicalId(entitlementId));

        EntityStateResponse state = await h.Service.ReadStateAsync(AidExpenseKind.Aid, result.Record.ClientUuid);
        Assert.Equal(IdentityStateCodes.Ready, state.IdentityState);
        EntityStateReference reference = Assert.Single(state.References);
        Assert.Equal(EntityTypes.LocalCanonicalId(entitlementId), reference.TargetCanonicalId);
        Assert.Equal(IdentityStateCodes.Ready, reference.State);
    }

    [Fact]
    public async Task ReplayingTheSameOperation_DoesNotCreateASecondRow()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = NewAidEdit(h);
        AidExpenseSubmission submission = h.Service.Prepare(edit)!;

        AidExpenseSaveResult first = await h.Service.SaveAsync(submission);
        AidExpenseSaveResult second = await h.Service.SaveAsync(submission);

        Assert.True(first.Committed);
        Assert.True(second.Committed);
        Assert.Equal(first.Record!.ClientUuid, second.Record!.ClientUuid);
        Assert.Equal(first.Record.RowVersion, second.Record!.RowVersion);
        Assert.Single(h.Rows);
    }

    [Fact]
    public async Task ReferenceFromAnotherSource_IsRejectedBeforeAnythingIsSent()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = NewAidEdit(h);
        edit.SetLookup("entitlementId", new AidExpenseLookup(
            Guid.NewGuid(), "synthetic-canonical", "مرجع من مصدر آخر", EntityTypes.AidEntitlement, "laravel:synthetic"));

        Assert.Throws<UnauthorizedAccessException>(() => h.Service.Prepare(edit));
        Assert.Empty(h.Saves);
    }

    [Fact]
    public async Task LookupWithoutASelection_StoresNoReferenceAtAll()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = NewAidEdit(h);
        AidExpenseSubmission submission = h.Service.Prepare(edit)!;

        AidExpenseSaveResult result = await h.Service.SaveAsync(submission);

        Assert.True(result.Committed);
        Assert.Empty(submission.Request.Envelope.Entity.References);
        JsonNode? stored = JsonNode.Parse(result.Record!.PayloadJson)!["entitlementId"];
        Assert.Null(stored);
    }

    [Fact]
    public async Task VoucherWithUnresolvedBeneficiaryReference_RemainsPendingUntilCanonicalIdArrives()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        Guid beneficiaryUuid = h.SeedBeneficiary(canonicalId: null, fullName: "مستفيد قسيمة اصطناعي");
        VoucherBeneficiaryLookup lookup = (await h.Service.BeneficiaryLookupsAsync()).Single(item => item.ClientUuid == beneficiaryUuid);

        VoucherIssueDraft draft = h.Service.NewDraft();
        draft.SupplierId = Guid.NewGuid();
        draft.AmountText = "180.00";
        draft.CurrencyCode = "ILS";
        draft.SetBeneficiary(lookup);

        VoucherOperationResult issued = await h.Service.IssueAsync(h.Service.PrepareIssue(draft));

        Assert.True(issued.Committed);
        Assert.Equal(IdentityStateCodes.PendingReference, issued.State!.IdentityState);
        Assert.Equal(SyncStateCodes.Held, issued.State.SyncState);

        string canonicalId = EntityTypes.LocalCanonicalId(beneficiaryUuid);
        h.GrantCanonicalId(issued.Voucher!.VoucherId, "beneficiaryId", canonicalId);

        EntityStateResponse afterGrant = await h.Service.ReadStateAsync(VoucherEntityTypes.Voucher, issued.Voucher.VoucherId);
        Assert.Equal(IdentityStateCodes.Ready, afterGrant.IdentityState);
        EntityStateReference reference = Assert.Single(afterGrant.References);
        Assert.Equal(canonicalId, reference.TargetCanonicalId);
        Assert.Equal(IdentityStateCodes.Ready, reference.State);
    }

    private static AidExpenseEdit NewAidEdit(AidExpenseHarness h)
    {
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Aid);
        edit.SetValue("aidType", "مساعدة غذائية");
        edit.SetValue("amount", "150.25");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");
        return edit;
    }
}
