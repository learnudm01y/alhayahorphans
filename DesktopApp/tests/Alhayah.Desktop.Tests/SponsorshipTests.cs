using System.Globalization;
using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Utilities;
using Alhayah.Desktop.ViewModels;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class SponsorshipTests
{
    [StaFact]
    public async Task CreateSearchEditAndReopen_UseCommittedIpcSnapshots()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.Fields.Single(f => f.Name == "orphan_name").Value = "Synthetic sponsored person";
        await vm.SaveCommand.ExecuteAsync(null);
        Guid id = vm.Edit!.ClientUuid;
        Assert.True(vm.Edit.IsExisting);
        vm.SearchQuery = "Synthetic sponsored";
        await vm.SearchCommand.ExecuteAsync(null);
        vm.SelectedRecord = Assert.Single(vm.Results);
        await vm.OpenCommand.ExecuteAsync(null);
        vm.Fields.Single(f => f.Name == "notes").Value = "Synthetic note";
        await vm.SaveCommand.ExecuteAsync(null);
        SponsorshipEdit reopened = await h.Service.OpenAsync(id);
        Assert.Equal(id, reopened.ClientUuid);
        Assert.Equal("Synthetic note", reopened.GetValue("notes"));
        Assert.DoesNotContain(SyncServiceCommands.CheckConnection, h.Host.Commands);
        Assert.DoesNotContain(SyncServiceCommands.SynchronizeNow, h.Host.Commands);
    }

    [Fact]
    public async Task Pagination_DoesNotLoseRecordsAfterTwoHundred()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        for (int i = 0; i < 405; i++) h.Seed(new JsonObject { ["orphan_name"] = $"Synthetic {i}" });
        Assert.Equal(405, (await h.Service.SearchAsync("")).Count);
        Assert.Single(await h.Service.SearchAsync("Synthetic 404"));
    }

    [Fact]
    public async Task Patch_UsesOriginalBaseAndVersion_PreservesUnknownAndSponsorRelationships()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject { ["notes"] = "original", ["sponsors"] = new JsonArray(7, 9), ["future_field"] = "keep" });
        SponsorshipEdit edit = await h.Service.OpenAsync(id);
        edit.SetValue("notes", "edited");
        h.Rows[id] = h.Rows[id] with { RowVersion = "newer", PayloadJson = "{\"notes\":\"remote\"}" };
        SponsorshipSubmission request = h.Service.Prepare(edit)!;
        FieldPatch patch = Assert.Single(request.Request.Envelope.Patches);
        Assert.Equal("original", patch.BaseValue!.Value.GetString());
        Assert.Equal("version-1", request.Request.Envelope.RowVersion);
        Assert.Null(request.Request.PayloadJson);
        SponsorshipSaveResult rejected = await h.Service.SaveAsync(request);
        Assert.False(rejected.Committed);
        Assert.Equal("version_mismatch", rejected.ErrorCode);
        Assert.Equal("newer", h.Rows[id].RowVersion);
    }

    [Fact]
    public async Task EditingOneField_DoesNotSendOrDropUnmodeledFields()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject { ["notes"] = "original", ["sponsors"] = new JsonArray(7, 9), ["future_field"] = "keep" });
        SponsorshipEdit edit = await h.Service.OpenAsync(id);
        edit.SetValue("notes", "edited");
        SponsorshipSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(edit)!);
        Assert.True(result.Committed);
        JsonObject payload = JsonNode.Parse(result.Record!.PayloadJson)!.AsObject();
        Assert.Equal("keep", payload["future_field"]!.GetValue<string>());
        Assert.Equal(2, payload["sponsors"]!.AsArray().Count);
        Assert.Single(h.Saves.Single().Envelope.Patches);
    }

    [Fact]
    public async Task NoOp_PreservesNullAndNumericRepresentations_WithoutWrites()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject { ["notes"] = null, ["sponsorship_status_id"] = "7" });
        SponsorshipEdit edit = await h.Service.OpenAsync(id);
        edit.SetValue("notes", "");
        Assert.Null(h.Service.Prepare(edit));
        Assert.Empty(h.Saves);
    }

    [Theory]
    [InlineData("2024-02-29", true)]
    [InlineData("2025-02-29", false)]
    [InlineData("2026-12-03T00:00:00Z", false)]
    [InlineData("03/12/2026", false)]
    public async Task DateOnlyBoundaries_DoNotApplyTimeZoneOrMonthlyAccrual(string date, bool valid)
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetValue("sponsorship_start_date", date);
        if (valid)
        {
            SponsorshipSubmission submission = h.Service.Prepare(edit)!;
            Assert.Equal(date, JsonNode.Parse(submission.Request.PayloadJson!)!["sponsorship_start_date"]!.GetValue<string>());
            Assert.Null(JsonNode.Parse(submission.Request.PayloadJson!)!["amount"]);
        }
        else Assert.Throws<ArgumentException>(() => h.Service.Prepare(edit));
    }

    [Theory]
    [InlineData("2026-12-31", "2026-01-01", "12")]
    [InlineData("2026-01-01", "2026-01-01", "1.5")]
    [InlineData("2026-01-01", "2026-01-01", "-1")]
    public async Task InvalidRangeOrFractionalDuration_IsRejectedBeforeIpc(string start, string end, string duration)
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetValue("sponsorship_start_date", start);
        edit.SetValue("sponsorship_end_date", end);
        edit.SetValue("sponsorship_duration_months", duration);
        Assert.Throws<ArgumentException>(() => h.Service.Prepare(edit));
        Assert.Empty(h.Saves);
    }

    [Fact]
    public async Task EqualDatesAndZeroDuration_AreNotConvertedToAPaymentSchedule()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetValue("sponsorship_start_date", "2026-12-03");
        edit.SetValue("sponsorship_end_date", "2026-12-03");
        edit.SetValue("sponsorship_duration_months", "0");
        JsonObject payload = JsonNode.Parse(h.Service.Prepare(edit)!.Request.PayloadJson!)!.AsObject();
        Assert.Equal(0, payload["sponsorship_duration_months"]!.GetValue<int>());
        Assert.False(payload.ContainsKey("monthly_amount"));
    }

    [Fact]
    public async Task PendingSponsor_UsesClientUuid_NotAnInventedStatusId()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid sponsorId = Guid.Parse("42cb44c8-1533-472f-b471-e314c76870f6");
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetLookup("sponsor_id", new SponsorshipLookup(sponsorId, null, "Synthetic sponsor", "laravel.sponsors", "laravel:synthetic"));
        SponsorshipSubmission submission = h.Service.Prepare(edit)!;
        EntityReference reference = Assert.Single(submission.Request.Envelope.Entity.References);
        Assert.Equal(sponsorId, reference.TargetClientUuid);
        Assert.Null(reference.TargetCanonicalId);
        JsonObject payload = JsonNode.Parse(submission.Request.PayloadJson!)!.AsObject();
        Assert.Null(payload["sponsorship_status_id"]);
        Assert.True((await h.Service.SaveAsync(submission)).Committed);
        SponsorshipEdit reopened = await h.Service.OpenAsync(edit.ClientUuid);
        Assert.Equal(IdentityStateCodes.PendingReference, reopened.Original!.State!.IdentityState);
    }

    [Fact]
    public async Task CriticalStatusAndIdentity_AreNotMergeablePatches()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject { ["identity_number"] = "synthetic-old", ["sponsorship_status_id"] = 7 });
        SponsorshipEdit edit = await h.Service.OpenAsync(id);
        edit.SetValue("identity_number", "synthetic-new");
        edit.SetLookup("sponsorship_status_id", new SponsorshipLookup(Guid.NewGuid(), "9", "Synthetic status", "laravel.sponsorship_statuses", "laravel:synthetic"));
        SponsorshipSubmission submission = h.Service.Prepare(edit)!;
        Assert.Equal(2, submission.Request.Envelope.Patches.Count);
        Assert.All(submission.Request.Envelope.Patches, patch => Assert.Equal(FieldCriticality.Critical, patch.Criticality));
    }

    [Fact]
    public async Task MissingLocalSourceGrant_IsUnavailableNotZeroDebt()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject { ["amount"] = 150m, ["currency_code"] = "USD" });
        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(id);
        Assert.False(result.IsAvailable);
        Assert.Null(result.Totals);
        Assert.Equal("local_source_grant_unavailable", result.ReasonCode);
        Assert.DoesNotContain(h.Queries, query => query.SourceId.StartsWith("local:", StringComparison.Ordinal));
    }

    [Fact]
    public async Task FinancialProjection_GroupsOnlyExplicitEntitlementAmountsByStatusAndCurrency()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        // Every seeded row below is a row the Local Server accepts: status from the accepted set, money only
        // together with a currency, quantity-only rows with neither. The proof is the grouping, not a defence.
        Guid sponsorshipId = h.Seed(new JsonObject { ["amount"] = 150m, ["currency_code"] = "USD" });
        h.SeedEntitlement(sponsorshipId, 80m, "ILS", "approved");
        h.SeedEntitlement(sponsorshipId, 20m, "ILS", "approved");
        h.SeedEntitlement(sponsorshipId, 30m, "USD", "approved");
        h.SeedEntitlement(sponsorshipId, 15m, "ILS", "cancelled");
        h.SeedEntitlement(sponsorshipId, 50m, "ILS", "rejected");
        h.SeedEntitlement(sponsorshipId, null, null, "approved", quantity: 500m);
        h.SeedEntitlement(Guid.NewGuid(), 777m, "ILS", "approved");
        h.SeedEntitlement(sponsorshipId, 400m, "ILS", "approved", deleted: true);

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.True(result.IsAvailable);
        Assert.Equal("stored_entitlement_amounts", result.ReasonCode);
        Assert.Equal(0, result.SkippedCount);
        Assert.NotNull(result.Totals);
        Assert.Collection(
            result.Totals,
            total =>
            {
                Assert.Equal("approved", total.Status);
                Assert.Equal("ILS", total.CurrencyCode);
                Assert.Equal(100m, total.Amount);
            },
            total =>
            {
                Assert.Equal("approved", total.Status);
                Assert.Equal("USD", total.CurrencyCode);
                Assert.Equal(30m, total.Amount);
            },
            total =>
            {
                Assert.Equal("cancelled", total.Status);
                Assert.Equal("ILS", total.CurrencyCode);
                Assert.Equal(15m, total.Amount);
            },
            total =>
            {
                Assert.Equal("rejected", total.Status);
                Assert.Equal("ILS", total.CurrencyCode);
                Assert.Equal(50m, total.Amount);
            });
        Assert.DoesNotContain("777", result.Message);
        Assert.DoesNotContain("400", result.Message);
        Assert.DoesNotContain("500", result.Message);
        Assert.DoesNotContain("لم تُقرأ", result.Message);
        Assert.All(h.Queries.Where(query => query.SourceId == "local:synthetic"), query =>
            Assert.Equal(EntityTypes.AidEntitlement, query.EntityType));
    }

    [Fact]
    public async Task FinancialProjection_WithRowsStoredBeforeServerValidation_CountsThemAndKeepsValidTotals()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        // A build predating the create-path validation (OperationsController.EntitlementValidation refuses money
        // without a currency and a status outside its accepted set) can leave exactly these rows in local storage,
        // and a Laravel page can carry a null the desktop column allows. This is that legacy shape: money whose
        // status or currency is absent. It is NOT proof that the current server accepts such a request — the
        // rejection itself is proven in AidEntitlementOperationsTests.
        Guid sponsorshipId = h.Seed(new JsonObject { ["amount"] = 150m, ["currency_code"] = "USD" });
        h.SeedEntitlement(sponsorshipId, 90m, "ILS", "approved");
        h.SeedEntitlement(sponsorshipId, 75m, null, "approved");
        h.SeedEntitlement(sponsorshipId, 75m, "ILS", null);

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.True(result.IsAvailable);
        Assert.Equal("partial_entitlement_amounts", result.ReasonCode);
        Assert.Equal(2, result.SkippedCount);
        Assert.NotNull(result.Totals);
        Assert.Collection(
            result.Totals,
            total =>
            {
                Assert.Equal("approved", total.Status);
                Assert.Equal("ILS", total.CurrencyCode);
                Assert.Equal(90m, total.Amount);
            });
        Assert.DoesNotContain("75", result.Message);
        Assert.Contains("لم تُقرأ 2 سجلّاً", result.Message);
        Assert.Contains("غير مكتمل", result.Message);
    }

    [Theory]
    [InlineData(SyncStateCodes.Conflict, "conflicted_local_work")]
    [InlineData(SyncStateCodes.Held, "unconfirmed_local_work")]
    [InlineData(SyncStateCodes.Deferred, "unconfirmed_local_work")]
    [InlineData(SyncStateCodes.Queued, "unconfirmed_local_work")]
    [InlineData(SyncStateCodes.Sent, null)]
    public async Task FinancialProjection_StatesTheRecordSyncEvidenceInsteadOfDiscardingIt(
        string syncState,
        string? expectedCaveat)
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(sponsorshipId, 90m, "ILS", "approved");
        h.SyncState = syncState;

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.True(result.IsAvailable);
        Assert.NotNull(result.Totals);
        Assert.Equal(90m, Assert.Single(result.Totals).Amount);
        if (expectedCaveat is null)
        {
            Assert.Empty(result.StateCaveats);
            Assert.DoesNotContain("تنبيه:", result.Message);
            return;
        }

        Assert.Equal(expectedCaveat, Assert.Single(result.StateCaveats));
        Assert.Contains("تنبيه:", result.Message);
    }

    [Fact]
    public async Task FinancialProjection_WithBlockedDeletedReference_StatesThatEvidenceWithTheTotals()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(sponsorshipId, 90m, "ILS", "approved");
        h.SyncState = SyncStateCodes.Sent;
        h.IdentityStateOverride = IdentityStateCodes.BlockedDeleted;

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.Equal("blocked_deleted_reference", Assert.Single(result.StateCaveats));
        Assert.Contains("محظور أو محذوف", result.Message);
        Assert.Contains("90.00", result.Message);
    }

    [Fact]
    public async Task FinancialProjection_UnavailableReadHasNoStateCaveats()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid sponsorshipId = h.Seed(new JsonObject());

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.False(result.IsAvailable);
        Assert.Empty(result.StateCaveats);
        Assert.DoesNotContain("تنبيه:", result.Message);
    }

    [Fact]
    public async Task FinancialProjection_FoldsStatusAndCurrencyCaseIntoOneTotalPerMoney()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(sponsorshipId, 80m, "ILS", "approved");
        h.SeedEntitlement(sponsorshipId, 20m, " ils ", " Approved ");
        h.SeedEntitlement(sponsorshipId, 15m, "USD", "REJECTED");

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.Equal(0, result.SkippedCount);
        Assert.Equal("stored_entitlement_amounts", result.ReasonCode);
        Assert.NotNull(result.Totals);
        Assert.Collection(
            result.Totals,
            total =>
            {
                Assert.Equal("approved", total.Status);
                Assert.Equal("ILS", total.CurrencyCode);
                Assert.Equal(100m, total.Amount);
            },
            total =>
            {
                Assert.Equal("rejected", total.Status);
                Assert.Equal("USD", total.CurrencyCode);
                Assert.Equal(15m, total.Amount);
            });
    }

    [Fact]
    public async Task FinancialProjection_WithUnreadableMoney_StatesPartialInsteadOfAbsence()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        // The first row is a stored payload whose money cannot be parsed, which no accepted create request can
        // produce; it is here only to prove the counter. The second is the contract-valid quantity-only shape:
        // no money and therefore no currency.
        h.SeedEntitlement(sponsorshipId, null, "ILS", "approved", rawAmount: "\"not-a-number\"");
        h.SeedEntitlement(sponsorshipId, null, null, "approved", quantity: 4m);

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.True(result.IsAvailable);
        Assert.Equal(1, result.SkippedCount);
        Assert.Equal("partial_entitlement_amounts", result.ReasonCode);
        Assert.NotNull(result.Totals);
        Assert.Empty(result.Totals);
        Assert.DoesNotContain("لا توجد مبالغ صريحة مخزنة", result.Message);
        Assert.Contains("غير مكتمل", result.Message);
    }

    [Fact]
    public async Task FinancialProjection_WithAuthorizedQuantityOnlyRows_IsEmptyNotInferredMoney()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(sponsorshipId, null, null, "approved", quantity: 12m);

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.True(result.IsAvailable);
        Assert.NotNull(result.Totals);
        Assert.Empty(result.Totals);
        Assert.Equal("no_stored_entitlement_amounts", result.ReasonCode);
        Assert.Contains("لا توجد مبالغ", result.Message);
    }

    [Fact]
    public async Task FinancialProjection_WithReadOnlyLocalGrant_DoesNotIssueQuery()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Read]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());

        SponsorshipFinancialProjection result = await h.Service.ReadFinancialsAsync(sponsorshipId);

        Assert.False(result.IsAvailable);
        Assert.DoesNotContain(h.Queries, query => query.SourceId == "local:synthetic");
    }

    [Fact]
    public async Task FinancialProjection_WithNonGuidSponsorshipKey_FailsLoudlyNotAsSilentlyEmpty()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(
            sponsorshipId,
            80m,
            "ILS",
            "approved",
            rawSponsorshipOwner: "\"not-a-guid\"");

        await Assert.ThrowsAnyAsync<InvalidOperationException>(() => h.Service.ReadFinancialsAsync(sponsorshipId));
    }

    [StaFact]
    public async Task Open_WithUnreadableEntitlementRow_KeepsEditorAndStatesUnreadable()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject
        {
            ["sponsorship_status_id"] = 7m,
            ["amount"] = 80m,
            ["currency_code"] = "ILS"
        });
        h.SeedEntitlement(
            sponsorshipId,
            80m,
            "ILS",
            "approved",
            rawSponsorshipOwner: "\"not-a-guid\"");
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.SelectedRecord = Assert.Single(vm.Results);

        await vm.OpenCommand.ExecuteAsync(null);

        Assert.NotNull(vm.Edit);
        Assert.Equal(sponsorshipId, vm.Edit.ClientUuid);
        Assert.Contains("تعذّر قراءة سجلات الكفالة", vm.FinancialText);
        Assert.DoesNotContain("لا توجد مبالغ صريحة مخزنة", vm.FinancialText);
    }

    [StaFact]
    public async Task OpenAndRefreshState_LoadFinancialProjectionInsteadOfStaticPlaceholder()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync(
            sourceGrants: [new LocalSourcePermissionGrant
            {
                SourceId = "local:synthetic",
                Permissions = [LocalPermissions.Query]
            }]);
        Guid sponsorshipId = h.Seed(new JsonObject());
        h.SeedEntitlement(sponsorshipId, 80m, "ILS", "approved");
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.SelectedRecord = Assert.Single(vm.Results);

        await vm.OpenCommand.ExecuteAsync(null);
        string openedText = vm.FinancialText;
        h.SeedEntitlement(sponsorshipId, 20m, "ILS", "approved");
        await vm.RefreshStateCommand.ExecuteAsync(null);

        Assert.Contains("80", openedText);
        Assert.Contains("100", vm.FinancialText);
    }

    [StaFact]
    public async Task Save_DoesNotAnnounceSuccessBeforeCommit_AndFreezesRetryPayload()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        TaskCompletionSource gate = new(TaskCreationOptions.RunContinuationsAsynchronously);
        h.BeforeSave = () => gate.Task;
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.Fields.Single(f => f.Name == "notes").Value = "Synthetic draft";
        Task saving = vm.SaveCommand.ExecuteAsync(null);
        Assert.False(vm.Edit!.IsExisting);
        Assert.DoesNotContain("تم الحفظ", vm.StatusMessage);
        gate.SetResult();
        await saving;
        Assert.True(vm.Edit.IsExisting);
    }

    [StaFact]
    public async Task LostAcknowledgment_RetriesSameOperation_NotANewCreate()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        h.LoseNextAcknowledgment = true;
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.Fields.Single(f => f.Name == "notes").Value = "Synthetic retry";
        await vm.SaveCommand.ExecuteAsync(null);
        Assert.False(vm.Edit!.IsExisting);
        Assert.False(vm.IsEditorEnabled);
        await vm.SaveCommand.ExecuteAsync(null);
        Assert.True(vm.Edit.IsExisting);
        Assert.Equal(h.Saves[0].Envelope.OperationId, h.Saves[1].Envelope.OperationId);
        Assert.Equal(JsonSerializer.Serialize(h.Saves[0]), JsonSerializer.Serialize(h.Saves[1]));
    }

    [Theory]
    [InlineData("held")]
    [InlineData("deferred")]
    [InlineData("conflict")]
    public async Task FinancialConflictOrDeferredState_IsNotPresentedAsServerConfirmation(string state)
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        h.SyncState = state;
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetValue("notes", "Synthetic pending");
        SponsorshipSaveResult saved = await h.Service.SaveAsync(h.Service.Prepare(edit)!);
        Assert.True(saved.Committed);
        Assert.Equal(state, saved.State!.SyncState);
        Assert.DoesNotContain("أكد الخادم", saved.Message);
    }

    [Fact]
    public async Task SyncTime_ComesFromState_NotRecordUpdatedAt()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Guid id = h.Seed(new JsonObject());
        SponsorshipEdit unknown = await h.Service.OpenAsync(id);
        Assert.Null(unknown.Original!.State!.LastSuccessfulSourcePullAtUtc);
        h.LastPull = DateTimeOffset.Parse("2026-12-01T04:00:00Z", CultureInfo.InvariantCulture);
        SponsorshipEdit known = await h.Service.OpenAsync(id);
        Assert.Equal(h.LastPull, known.Original!.State!.LastSuccessfulSourcePullAtUtc);
        Assert.NotEqual(known.Original.Entity.UpdatedAtUtc, h.LastPull);
        Assert.Equal("laravel:synthetic", known.Original.State.Provenance!.SourceId);
    }

    [Fact]
    public async Task LogoutAndSourceMismatch_DenyEvenPreparedRequests()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetLookup("sponsor_id", new SponsorshipLookup(Guid.NewGuid(), "1", "Synthetic", "laravel.sponsors", "laravel:other"));
        Assert.Throws<UnauthorizedAccessException>(() => h.Service.Prepare(edit));
        SponsorshipSubmission request = h.Service.Prepare(h.Service.NewEdit())!;
        await h.Authentication.LogoutAsync();
        Assert.False((await h.Service.SaveAsync(request)).Committed);
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => h.Service.SearchAsync(""));
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => h.Service.ReadFinancialsAsync(Guid.NewGuid()));
    }

    [Fact]
    public async Task ReadOnlySession_CannotSendSave()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync([LocalPermissions.Read, LocalPermissions.Query]);
        Assert.False(h.Service.CanSave);
        Assert.Throws<UnauthorizedAccessException>(() => h.Service.Prepare(h.Service.NewEdit()));
        Assert.Empty(h.Saves);
    }

    [StaFact]
    public async Task Navigation_LoadsSponsorshipWithoutConstructorIpc()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        int commands = h.Host.Commands.Count;
        SponsorshipViewModel vm = new(h.Service);
        MainViewModel main = new(
            new FakeDesktopIpcClient(),
            new ConnectionSettingsViewModel(new ConnectionSettingsService(h.Client, h.Authentication), h.Authentication,
                new BackupClient(h.Client, NullAppLogger.Instance), new RestoreClient(h.Client, NullAppLogger.Instance)),
            new ConflictReviewViewModel(new ConflictReviewClient(h.Client, h.Authentication, NullAppLogger.Instance)),
            new RegistrationViewModel(new RegistrationService(new RegistrationRepository(h.Client), h.Authentication,
                new AuditService(h.Client), NullAppLogger.Instance), () => null), vm,
            new AidExpenseViewModel(new AidExpenseService(new AidExpenseRepository(h.Client), h.Authentication,
                new AuditService(h.Client), NullAppLogger.Instance)),
            new VoucherViewModel(new VoucherService(new VoucherRepository(h.Client, new QrCodeService()), new QrCodeService(),
                h.Authentication, new AuditService(h.Client), NullAppLogger.Instance), new QrCodeService()));
        Assert.Equal(commands, h.Host.Commands.Count);
        Assert.Null(vm.Edit);
        await main.NavigateToSponsorshipCommand.ExecuteAsync(null);
        Assert.Equal(AppSection.Sponsorship, main.SelectedSection);
        Assert.True(main.IsSponsorshipSelected);
        Assert.NotNull(vm.Edit);
        Assert.NotEmpty(h.Queries);
    }

    [Fact]
    public async Task MalformedSaveResponse_RetainsTheSameOperationForRetry()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        h.Host.Handler = (request, _) => Task.FromResult(h.Host.Ok(request, new SaveEntityResponse
        {
            Entity = new RepositoryEntity
            {
                ClientUuid = Guid.NewGuid(), SourceId = "laravel:other", EntityType = EntityTypes.Sponsorship,
                PayloadJson = "{}",
                CreatedAtUtc = DateTimeOffset.UtcNow,
                UpdatedAtUtc = DateTimeOffset.UtcNow
            }
        }));
        SponsorshipSubmission submission = h.Service.Prepare(h.Service.NewEdit())!;
        SponsorshipSaveResult result = await h.Service.SaveAsync(submission);
        Assert.False(result.Committed);
        Assert.True(result.RetrySameOperation);
        Assert.Equal("invalid_response", result.ErrorCode);
    }

    [Fact]
    public async Task InternalHostFailureAfterCommit_RetainsIdempotentRetry()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Func<SyncServiceRequest, CancellationToken, Task<SyncServiceResponse>> original = h.Host.Handler;
        bool loseResponse = true;
        h.Host.Handler = async (request, token) =>
        {
            SyncServiceResponse response = await original(request, token);
            if (request.Command == RepositoryCommands.Save && loseResponse)
            {
                loseResponse = false;
                return h.Host.Error(request, "internal_error");
            }
            return response;
        };
        SponsorshipSubmission submission = h.Service.Prepare(h.Service.NewEdit())!;
        SponsorshipSaveResult first = await h.Service.SaveAsync(submission);
        Assert.False(first.Committed);
        Assert.True(first.RetrySameOperation);
        Assert.True((await h.Service.SaveAsync(submission)).Committed);
        Assert.Equal(h.Saves[0].Envelope.OperationId, h.Saves[1].Envelope.OperationId);
    }

    [Fact]
    public async Task StateReadFailure_DoesNotUndoConfirmedLocalCommit()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Func<SyncServiceRequest, CancellationToken, Task<SyncServiceResponse>> original = h.Host.Handler;
        h.Host.Handler = (request, token) => request.Command == RepositoryCommands.EntityState
            ? Task.FromResult(h.Host.Error(request, "storage_unavailable")) : original(request, token);
        SponsorshipSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(h.Service.NewEdit())!);
        Assert.True(result.Committed);
        Assert.NotNull(result.Record);
        Assert.Null(result.State);
        Assert.Contains("غير معروفة", result.Message);
    }

    [Fact]
    public async Task LogoutDuringPostCommitAudit_DoesNotExposeSavedRecord()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        Func<SyncServiceRequest, CancellationToken, Task<SyncServiceResponse>> original = h.Host.Handler;
        h.Host.Handler = async (request, token) =>
        {
            if (request.Command == SyncServiceCommands.WriteAudit) await h.Authentication.LogoutAsync();
            return await original(request, token);
        };
        SponsorshipSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(h.Service.NewEdit())!);
        Assert.Null(result.Record);
        Assert.Null(result.State);
        Assert.Equal("permission_denied", result.ErrorCode);
    }

    [StaFact]
    public async Task Reauthentication_DiscardsThePreviousEditorsSnapshot()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        vm.Fields.Single(field => field.Name == "notes").Value = "previous-session-draft";
        vm.SearchQuery = "previous-session-search";
        LocalSession next = IpcTestData.NewSession([LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save]) with
        {
            SessionId = Guid.NewGuid()
        };
        Func<SyncServiceRequest, CancellationToken, Task<SyncServiceResponse>> original = h.Host.Handler;
        h.Host.Handler = (request, token) => request.Command == SyncServiceCommands.Login
            ? Task.FromResult(h.Host.Ok(request, next)) : original(request, token);
        await h.Authentication.LoginAsync(IpcTestData.NewLoginRequest());
        await vm.LoadAsync();
        Assert.Equal(next.SessionId, vm.Edit!.SessionId);
        Assert.Equal(string.Empty, vm.SearchQuery);
        Assert.Equal(string.Empty, vm.Fields.Single(field => field.Name == "notes").Value);
    }

    [StaFact]
    public async Task BackendPermissionRevokedDuringLookup_ClearsEditor()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipViewModel vm = new(h.Service);
        await vm.LoadAsync();
        h.Host.Handler = (request, _) => Task.FromResult(h.Host.Error(request, "unauthorized"));
        await vm.NewCommand.ExecuteAsync(null);
        Assert.Null(vm.Edit);
        Assert.Empty(vm.Fields);
        Assert.Empty(vm.Results);
    }

    [Fact]
    public async Task LogEventsAndAudit_ContainNoBusinessPayload()
    {
        await using SponsorshipHarness h = await SponsorshipHarness.CreateAsync();
        SponsorshipEdit edit = h.Service.NewEdit();
        edit.SetValue("orphan_name", "SyntheticPIIMarker734");
        edit.SetValue("identity_number", "SyntheticIdentity229");
        await h.Service.SaveAsync(h.Service.Prepare(edit)!);
        string events = string.Join(' ', h.Log.Events);
        string audits = JsonSerializer.Serialize(h.Audits);
        Assert.Contains(nameof(AppLogEvent.SponsorshipSaved), events);
        Assert.DoesNotContain("SyntheticPIIMarker734", events + audits);
        Assert.DoesNotContain("SyntheticIdentity229", events + audits);
        Assert.All(h.Audits, audit => Assert.Equal(64, audit.PayloadSha256.Length));
    }
}

// This transport double checks Desktop behavior, not the real service's transaction or reconciliation.
internal sealed class SponsorshipHarness : IAsyncDisposable
{
    public FakeSyncServiceHost Host { get; } = new() { EnforcePermissions = true };
    public SyncServiceClient Client { get; private set; } = null!;
    public LocalAuthService Authentication { get; private set; } = null!;
    public SponsorshipService Service { get; private set; } = null!;
    public SponsorshipTestLogger Log { get; } = new();
    public Dictionary<Guid, RepositoryEntity> Rows { get; } = [];
    public List<SaveEntityRequest> Saves { get; } = [];
    public List<QueryEntitiesRequest> Queries { get; } = [];
    public List<AuditEventRequest> Audits { get; } = [];
    public string SyncState { get; set; } = SyncStateCodes.Queued;
    public string? IdentityStateOverride { get; set; }
    public DateTimeOffset? LastPull { get; set; }
    public Func<Task>? BeforeSave { get; set; }
    public bool LoseNextAcknowledgment { get; set; }
    private readonly Dictionary<Guid, SaveEntityResponse> _receipts = [];
    private readonly Dictionary<Guid, List<EntityReference>> _references = [];
    private LocalSession _session = null!;

    public static async Task<SponsorshipHarness> CreateAsync(
        string[]? permissions = null,
        IReadOnlyList<LocalSourcePermissionGrant>? sourceGrants = null)
    {
        SponsorshipHarness h = new();
        h._session = IpcTestData.NewSession(permissions ?? [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]) with
        {
            SourceGrants = sourceGrants ?? []
        };
        h.Host.Handler = h.HandleAsync;
        h.Client = IpcTestData.CreateClient(h.Host);
        h.Authentication = new LocalAuthService(h.Client);
        h.Service = new SponsorshipService(new SponsorshipRepository(h.Client), h.Authentication, new AuditService(h.Client), h.Log);
        await h.Authentication.LoginAsync(IpcTestData.NewLoginRequest());
        return h;
    }

    public Guid Seed(JsonObject payload)
    {
        Guid id = Guid.NewGuid();
        Rows[id] = new RepositoryEntity
        {
            ClientUuid = id, SourceId = "laravel:synthetic", EntityType = EntityTypes.Sponsorship,
            PayloadJson = payload.ToJsonString(), RowVersion = "version-1", BaseVersion = "4",
            CreatedAtUtc = DateTimeOffset.Parse("2026-11-01T00:00:00Z", CultureInfo.InvariantCulture),
            UpdatedAtUtc = DateTimeOffset.Parse("2026-11-02T00:00:00Z", CultureInfo.InvariantCulture)
        };
        return id;
    }

    public Guid SeedEntitlement(
        Guid sponsorshipUuid,
        decimal? amount,
        string? currencyCode,
        string? status,
        decimal? quantity = null,
        bool deleted = false,
        string? rawAmount = null,
        string? rawSponsorshipOwner = null)
    {
        Guid id = Guid.NewGuid();
        JsonObject payload = new()
        {
            [EntitlementPayload.Amount] = rawAmount is null ? amount : JsonNode.Parse(rawAmount),
            [EntitlementPayload.Quantity] = quantity,
            [EntitlementPayload.CurrencyCode] = currencyCode,
            [EntitlementPayload.Status] = status
        };
        payload[EntitlementPayload.SponsorshipClientUuid] = rawSponsorshipOwner is null
            ? JsonValue.Create(sponsorshipUuid)
            : JsonNode.Parse(rawSponsorshipOwner);
        Rows[id] = new RepositoryEntity
        {
            ClientUuid = id,
            SourceId = "local:synthetic",
            EntityType = EntityTypes.AidEntitlement,
            CanonicalId = EntityTypes.LocalCanonicalId(id),
            PayloadJson = payload.ToJsonString(),
            RowVersion = "1",
            CreatedAtUtc = DateTimeOffset.Parse("2026-12-01T00:00:00Z", CultureInfo.InvariantCulture),
            UpdatedAtUtc = DateTimeOffset.Parse("2026-12-01T00:00:00Z", CultureInfo.InvariantCulture),
            DeletedAtUtc = deleted ? DateTimeOffset.Parse("2026-12-02T00:00:00Z", CultureInfo.InvariantCulture) : null
        };
        return id;
    }

    private bool HasSourcePermission(string sourceId, string permission)
    {
        if (sourceId == _session.SourceId)
        {
            return _session.Permissions.Contains(permission, StringComparer.Ordinal);
        }

        return _session.SourceGrants.Any(grant =>
            grant.SourceId == sourceId && grant.Permissions.Contains(permission, StringComparer.Ordinal));
    }

    private async Task<SyncServiceResponse> HandleAsync(SyncServiceRequest request, CancellationToken token)
    {
        switch (request.Command)
        {
            case SyncServiceCommands.Login: return Host.Ok(request, _session);
            case SyncServiceCommands.Logout: return Host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
            case SyncServiceCommands.WriteAudit:
                Audits.Add(request.Payload.Deserialize<AuditEventRequest>()!);
                return Host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
            case RepositoryCommands.Query:
                QueryEntitiesRequest query = request.Payload.Deserialize<QueryEntitiesRequest>()!;
                if (!HasSourcePermission(query.SourceId, LocalPermissions.Query)) return Host.Error(request, "unauthorized");
                Queries.Add(query);
                RepositoryEntity[] rows = Rows.Values.Where(r =>
                    r.SourceId == query.SourceId && r.EntityType == query.EntityType && r.DeletedAtUtc is null)
                    .OrderBy(r => r.ClientUuid).ToArray();
                return Host.Ok(request, new EntityListResponse { Items = rows.Skip(query.Skip).Take(query.Take).ToArray(), TotalCount = rows.Length });
            case RepositoryCommands.Read:
                ReadEntityRequest read = request.Payload.Deserialize<ReadEntityRequest>()!;
                if (!HasSourcePermission(read.SourceId, LocalPermissions.Read)) return Host.Error(request, "unauthorized");
                RepositoryEntity? readEntity = Rows.GetValueOrDefault(read.ClientUuid);
                if (readEntity?.SourceId != read.SourceId || readEntity.EntityType != read.EntityType || readEntity.DeletedAtUtc is not null)
                    readEntity = null;
                return Host.Ok(request, new ReadEntityResponse { Entity = readEntity });
            case RepositoryCommands.EntityState:
                EntityStateRequest state = request.Payload.Deserialize<EntityStateRequest>()!;
                if (!HasSourcePermission(state.SourceId, LocalPermissions.Read)) return Host.Error(request, "unauthorized");
                RepositoryEntity entity = Rows[state.ClientUuid];
                List<EntityReference> references = _references.GetValueOrDefault(state.ClientUuid) ?? [];
                return Host.Ok(request, new EntityStateResponse
                {
                    ClientUuid = entity.ClientUuid, RowVersion = entity.RowVersion, CanonicalId = entity.CanonicalId,
                    SyncState = SyncState, HasConflict = SyncState == SyncStateCodes.Conflict,
                    ConflictClass = SyncState == SyncStateCodes.Conflict ? "CriticalField" : null,
                    IdentityState = IdentityStateOverride
                        ?? (references.Any(r => r.TargetCanonicalId is null) ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready),
                    References = references.Select(r => new EntityStateReference
                    {
                        FieldName = r.FieldName, TargetEntityType = r.TargetEntityType, TargetClientUuid = r.TargetClientUuid,
                        TargetCanonicalId = r.TargetCanonicalId, Kind = "Field", State = r.TargetCanonicalId is null ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready
                    }).ToArray(),
                    Attachments = new AttachmentSummary(), LastSuccessfulSourcePullAtUtc = LastPull,
                    Provenance = new EntityStateProvenance { SourceId = entity.SourceId, DeviceId = "synthetic-device", CreatedAtUtc = entity.CreatedAtUtc, UpdatedAtUtc = entity.UpdatedAtUtc }
                });
            case RepositoryCommands.Save:
                SaveEntityRequest save = request.Payload.Deserialize<SaveEntityRequest>()!;
                if (!HasSourcePermission(save.Envelope.SourceId.Value, LocalPermissions.Save)) return Host.Error(request, "unauthorized");
                Saves.Add(save);
                if (BeforeSave is not null) await BeforeSave();
                if (_receipts.TryGetValue(save.Envelope.OperationId, out SaveEntityResponse? receipt)) return Host.Ok(request, receipt);
                Guid id = save.Envelope.Entity.ClientUuid;
                Rows.TryGetValue(id, out RepositoryEntity? current);
                if (save.Envelope.OperationType == SyncOperationType.Update && current?.RowVersion != save.Envelope.RowVersion)
                    return Host.Error(request, "version_mismatch");
                JsonObject payload = JsonNode.Parse(save.PayloadJson ?? current!.PayloadJson)!.AsObject();
                foreach (FieldPatch patch in save.Envelope.Patches) payload[patch.FieldName] = patch.LocalValue is JsonElement value ? JsonNode.Parse(value.GetRawText()) : null;
                RepositoryEntity saved = new()
                {
                    ClientUuid = id, SourceId = save.Envelope.SourceId.Value, EntityType = EntityTypes.Sponsorship,
                    RowVersion = $"version-{Saves.Count + 1}", PayloadJson = payload.ToJsonString(),
                    CreatedAtUtc = current?.CreatedAtUtc ?? save.Envelope.OccurredAtUtc, UpdatedAtUtc = save.Envelope.OccurredAtUtc,
                    CanonicalId = current?.CanonicalId, BaseVersion = current?.BaseVersion
                };
                Rows[id] = saved;
                _references[id] = save.Envelope.Entity.References;
                receipt = new SaveEntityResponse { Entity = saved };
                _receipts[save.Envelope.OperationId] = receipt;
                if (LoseNextAcknowledgment) { LoseNextAcknowledgment = false; return Host.Error(request, "timeout"); }
                return Host.Ok(request, receipt);
            default: return Host.Error(request, "unexpected_command");
        }
    }

    public ValueTask DisposeAsync() => ValueTask.CompletedTask;
}

internal sealed class SponsorshipTestLogger : IAppLogger
{
    public List<AppLogEvent> Events { get; } = [];
    public bool TryLog(AppLogEvent logEvent) { Events.Add(logEvent); return true; }
}
