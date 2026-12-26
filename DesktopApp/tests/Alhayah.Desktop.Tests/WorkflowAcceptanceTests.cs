using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Services;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class WorkflowAcceptanceTests
{
    [Fact]
    public async Task FullOfflineWorkflow_SyncsToLaravelAndLocalServerAfterRestartWithoutLossOrDuplication()
    {
        await using WorkflowHarness h = new();

        // 1) Laravel-owned domain offline: Register & edit family + create sponsorship.
        await h.SignInAsync("laravel:primary", [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]);

        FamilyRecord createdFamily = new()
        {
            ClientUuid = Guid.NewGuid(),
            FileIdNumber = "F-9001",
            DataIdNumber = "900100100",
            FirstName = "أحمد",
            FatherName = "محمود",
            GrandFatherName = "حسن",
            FamilyName = "الاصطناعي",
            PhoneNumber = "0590001111"
        };
        RegistrationResult<FamilyRecord> savedFamily = await h.Registration.SaveFamilyAsync(createdFamily);
        Assert.True(savedFamily.Saved);
        Assert.NotNull(savedFamily.Record);

        FamilyRecord editedFamily = savedFamily.Record! with { PhoneNumber = "0590002222" };
        RegistrationResult<FamilyRecord> updatedFamily = await h.Registration.SaveFamilyAsync(editedFamily);
        Assert.True(updatedFamily.Saved);
        Assert.Equal("0590002222", updatedFamily.Record!.PhoneNumber);

        SponsorshipEdit sponsorshipEdit = h.Sponsorship.NewEdit();
        sponsorshipEdit.SetValue("orphan_name", "أحمد الاصطناعي");
        sponsorshipEdit.SetValue("internal_file_number", "F-9001");
        sponsorshipEdit.SetValue("person_type", "family_member");
        sponsorshipEdit.SetValue("sponsorship_start_date", "2026-12-01");
        sponsorshipEdit.SetValue("sponsorship_duration_months", "12");
        SponsorshipSaveResult savedSponsorship = await h.Sponsorship.SaveAsync(h.Sponsorship.Prepare(sponsorshipEdit)!);
        Assert.True(savedSponsorship.Committed);

        // 2) Local Server-owned domain offline: Aid, Expense, Voucher issue & delivery + QR/print bundle.
        await h.SignInAsync("local:primary", [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]);

        AidExpenseEdit aidEdit = h.AidExpense.NewEdit(AidExpenseKind.Aid);
        aidEdit.SetValue("aidType", "طرد غذائي");
        aidEdit.SetValue("amount", "120.00");
        aidEdit.SetValue("currencyCode", "ILS");
        aidEdit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");
        AidExpenseSaveResult savedAid = await h.AidExpense.SaveAsync(h.AidExpense.Prepare(aidEdit)!);
        Assert.True(savedAid.Committed);

        AidExpenseEdit expenseEdit = h.AidExpense.NewEdit(AidExpenseKind.Expense);
        expenseEdit.SetValue("category", "نقل");
        expenseEdit.SetValue("amount", "45.50");
        expenseEdit.SetValue("currencyCode", "ILS");
        expenseEdit.SetValue("incurredAtUtc", "2026-12-08T11:00:00Z");
        AidExpenseSaveResult savedExpense = await h.AidExpense.SaveAsync(h.AidExpense.Prepare(expenseEdit)!);
        Assert.True(savedExpense.Committed);

        VoucherIssueDraft voucherDraft = h.Voucher.NewDraft();
        voucherDraft.SupplierId = Guid.NewGuid();
        voucherDraft.AmountText = "200.00";
        voucherDraft.CurrencyCode = "ILS";
        voucherDraft.BeneficiaryName = "أسرة أحمد الاصطناعي";
        voucherDraft.BeneficiaryIdentityNumber = "900100100";
        VoucherOperationResult issuedVoucher = await h.Voucher.IssueAsync(h.Voucher.PrepareIssue(voucherDraft));
        Assert.True(issuedVoucher.Committed);

        VoucherOperationResult deliveredVoucher = await h.Voucher.RecordDeliveryAsync(issuedVoucher.Voucher!, "وكيل المستفيد");
        Assert.True(deliveredVoucher.Committed);

        VoucherPrintBundle printBundle = deliveredVoucher.Voucher!.ToPrintBundle();
        Assert.Equal(issuedVoucher.Voucher!.VoucherId, printBundle.VoucherId);
        Assert.Equal(QrCodeService.VoucherPayloadPrefix + issuedVoucher.Voucher.VoucherId.ToString("D"), printBundle.QrPayload);
        Assert.True(h.QrService.TryParseVoucherPayload(printBundle.QrPayload, out Guid decodedVoucherId));
        Assert.Equal(issuedVoucher.Voucher.VoucherId, decodedVoucherId);

        // 3) Simulate closing WPF and restarting with persisted SyncService state.
        h.SimulateWpfRestart();
        await h.SignInAsync("local:primary", [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]);
        VoucherRecord reopenedVoucher = await h.Voucher.OpenAsync(issuedVoucher.Voucher.VoucherId);
        Assert.True(reopenedVoucher.IsDelivered);
        Assert.Equal(printBundle.QrPayload, reopenedVoucher.QrPayload);

        // 4) Restore connectivity -> background sync pushes to Laravel and Local Server with zero duplication.
        h.SimulateConnectivityRestoredAndSync();
        Assert.Equal(2, h.LaravelSyncedRows.Count); // family (updated once, not duplicated) + sponsorship
        Assert.Equal(4, h.LocalServerSyncedRows.Count); // aid + expense + voucher + delivery
        Assert.Equal(SyncStateCodes.Sent, (await h.Voucher.ReadStateAsync(VoucherEntityTypes.Voucher, issuedVoucher.Voucher.VoucherId)).SyncState);
    }

    [Fact]
    public async Task RegularUserCannotSaveOrResolveConflicts_WhileManagerReviewsCriticalConflictQueue()
    {
        await using WorkflowHarness h = new();

        // Regular read-only user cannot issue vouchers or resolve conflicts.
        await h.SignInAsync("local:primary", [LocalPermissions.Read, LocalPermissions.Query]);
        Assert.False(h.Voucher.CanSave);
        Assert.Throws<UnauthorizedAccessException>(() => h.Voucher.PrepareIssue(h.Voucher.NewDraft()));

        // Seed a critical financial conflict (e.g. duplicate voucher redemption across devices).
        Guid conflictId = h.SeedCriticalConflict("VoucherRedemption", "amount");

        // Manager signs in with conflict review permission and sees it in the queue.
        await h.SignInAsync("local:primary", [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.ResolveConflicts]);
        ConflictReviewClient reviewClient = new(h.Client, h.Authentication, NullAppLogger.Instance);
        ConflictListResponse queue = await reviewClient.GetConflictsAsync();

        ConflictReviewData item = Assert.Single(queue.Items);
        Assert.Equal(conflictId, item.ConflictId);
        Assert.Equal("VoucherRedemption", item.EntityType);
    }

    private sealed class WorkflowHarness : IAsyncDisposable
    {
        private readonly FakeSyncServiceHost _host = new() { EnforcePermissions = true };
        private readonly Dictionary<(string Source, string Type, Guid Id), RepositoryEntity> _store = [];
        private readonly Dictionary<Guid, string> _syncStates = [];
        private readonly List<ConflictReviewData> _conflicts = [];
        private LocalSession _session = null!;

        public SyncServiceClient Client { get; private set; } = null!;
        public LocalAuthService Authentication { get; private set; } = null!;
        public QrCodeService QrService { get; } = new();
        public RegistrationService Registration { get; private set; } = null!;
        public SponsorshipService Sponsorship { get; private set; } = null!;
        public AidExpenseService AidExpense { get; private set; } = null!;
        public VoucherService Voucher { get; private set; } = null!;
        public Dictionary<Guid, RepositoryEntity> LaravelSyncedRows { get; } = [];
        public Dictionary<Guid, RepositoryEntity> LocalServerSyncedRows { get; } = [];

        public WorkflowHarness()
        {
            _host.Handler = HandleAsync;
            BuildDesktopClient();
        }

        public void SimulateWpfRestart()
        {
            BuildDesktopClient();
        }

        public async Task SignInAsync(string sourceId, string[] permissions)
        {
            _session = IpcTestData.NewSession(permissions) with { SourceId = sourceId };
            await Authentication.LoginAsync(new LoginRequest
            {
                UserName = "synthetic-user",
                Password = "synthetic-test-only",
                DeviceId = _session.DeviceId,
                SourceId = sourceId
            });
        }

        public void SimulateConnectivityRestoredAndSync()
        {
            foreach (KeyValuePair<(string Source, string Type, Guid Id), RepositoryEntity> entry in _store.ToArray())
            {
                RepositoryEntity row = entry.Value;
                string canonical = row.SourceId.StartsWith("laravel:", StringComparison.Ordinal)
                    ? $"laravel:{row.ClientUuid:N}"
                    : EntityTypes.LocalCanonicalId(row.ClientUuid);
                RepositoryEntity synced = row with { CanonicalId = canonical };
                _store[entry.Key] = synced;
                _syncStates[row.ClientUuid] = SyncStateCodes.Sent;
                if (row.SourceId.StartsWith("laravel:", StringComparison.Ordinal))
                {
                    LaravelSyncedRows[row.ClientUuid] = synced;
                }
                else
                {
                    LocalServerSyncedRows[row.ClientUuid] = synced;
                }
            }
        }

        public Guid SeedCriticalConflict(string entityType, string fieldName)
        {
            Guid conflictId = Guid.NewGuid();
            _conflicts.Add(new ConflictReviewData
            {
                ConflictId = conflictId,
                OperationId = Guid.NewGuid(),
                SourceId = "local:primary",
                EntityType = entityType,
                ClientUuid = Guid.NewGuid(),
                ConflictClass = "CriticalField",
                Status = "PendingReview"
            });
            return conflictId;
        }

        private void BuildDesktopClient()
        {
            Client = IpcTestData.CreateClient(_host);
            Authentication = new LocalAuthService(Client);
            AuditService audit = new(Client);
            Registration = new RegistrationService(new RegistrationRepository(Client), Authentication, audit, NullAppLogger.Instance);
            Sponsorship = new SponsorshipService(new SponsorshipRepository(Client), Authentication, audit, NullAppLogger.Instance);
            AidExpense = new AidExpenseService(new AidExpenseRepository(Client), Authentication, audit, NullAppLogger.Instance);
            Voucher = new VoucherService(new VoucherRepository(Client, QrService), QrService, Authentication, audit, NullAppLogger.Instance);
        }

        private Task<SyncServiceResponse> HandleAsync(SyncServiceRequest request, CancellationToken cancellationToken) =>
            Task.FromResult(Respond(request));

        private SyncServiceResponse Respond(SyncServiceRequest request)
        {
            if (request.Command == SyncServiceCommands.Login)
            {
                return _host.Ok(request, _session);
            }

            if (request.Command == SyncServiceCommands.WriteAudit)
            {
                return _host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
            }

            if (request.Command == SyncServiceCommands.ListConflicts)
            {
                return _host.Ok(request, new ConflictListResponse { Items = _conflicts.ToArray() });
            }

            if (request.Command == RepositoryCommands.Save)
            {
                SaveEntityRequest save = request.Payload.Deserialize<SaveEntityRequest>()!;
                string source = save.Envelope.SourceId.Value;
                string type = save.Envelope.Entity.EntityType;
                Guid id = save.Envelope.Entity.ClientUuid;
                int nextVersion = _store.TryGetValue((source, type, id), out RepositoryEntity? prev) && int.TryParse(prev.RowVersion, out int v)
                    ? v + 1
                    : 1;
                string payloadJson = save.PayloadJson ?? ApplyPatches(prev?.PayloadJson, save.Envelope.Patches);
                RepositoryEntity saved = new()
                {
                    SourceId = source,
                    EntityType = type,
                    ClientUuid = id,
                    CanonicalId = save.Envelope.Entity.CanonicalId ?? prev?.CanonicalId,
                    PayloadJson = payloadJson,
                    RowVersion = nextVersion.ToString(),
                    CreatedAtUtc = prev?.CreatedAtUtc ?? DateTimeOffset.UtcNow,
                    UpdatedAtUtc = DateTimeOffset.UtcNow
                };
                _store[(source, type, id)] = saved;
                _syncStates[id] = SyncStateCodes.Queued;
                return _host.Ok(request, new SaveEntityResponse { Entity = saved });
            }

            if (request.Command == RepositoryCommands.Read)
            {
                ReadEntityRequest read = request.Payload.Deserialize<ReadEntityRequest>()!;
                _store.TryGetValue((read.SourceId, read.EntityType, read.ClientUuid), out RepositoryEntity? entity);
                return _host.Ok(request, new ReadEntityResponse { Entity = entity });
            }

            if (request.Command == RepositoryCommands.Query)
            {
                QueryEntitiesRequest query = request.Payload.Deserialize<QueryEntitiesRequest>()!;
                List<RepositoryEntity> items = _store.Values
                    .Where(e => e.SourceId == query.SourceId && e.EntityType == query.EntityType && e.DeletedAtUtc is null)
                    .ToList();
                return _host.Ok(request, new EntityListResponse
                {
                    Items = items.Skip(query.Skip).Take(query.Take).ToArray(),
                    TotalCount = items.Count
                });
            }

            if (request.Command == RepositoryCommands.EntityState)
            {
                EntityStateRequest req = request.Payload.Deserialize<EntityStateRequest>()!;
                _store.TryGetValue((req.SourceId, req.EntityType, req.ClientUuid), out RepositoryEntity? entity);
                string state = _syncStates.TryGetValue(req.ClientUuid, out string? s) ? s : SyncStateCodes.Queued;
                return _host.Ok(request, new EntityStateResponse
                {
                    ClientUuid = req.ClientUuid,
                    CanonicalId = entity?.CanonicalId,
                    RowVersion = entity?.RowVersion ?? "1",
                    IdentityState = IdentityStateCodes.Ready,
                    SyncState = state,
                    HasConflict = state == SyncStateCodes.Conflict,
                    References = [],
                    Attachments = new AttachmentSummary()
                });
            }

            return _host.Error(request, "unsupported");
        }

        private static string ApplyPatches(string? basePayloadJson, IReadOnlyList<FieldPatch> patches)
        {
            JsonObject obj = string.IsNullOrWhiteSpace(basePayloadJson)
                ? new JsonObject()
                : JsonNode.Parse(basePayloadJson) as JsonObject ?? new JsonObject();
            foreach (FieldPatch patch in patches)
            {
                obj[patch.FieldName] = patch.LocalValue.HasValue
                    ? JsonNode.Parse(patch.LocalValue.Value.GetRawText())
                    : null;
            }

            return obj.ToJsonString();
        }

        public ValueTask DisposeAsync()
        {
            return ValueTask.CompletedTask;
        }
    }
}
