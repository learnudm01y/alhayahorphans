using System.Text.Json;
using System.Text.Json.Nodes;
using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Repositories;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.ViewModels;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class VoucherTests
{
    [Fact]
    public async Task IssueOffline_GeneratesStableVoucherIdAndQrIndependentOfSerialNumber()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        VoucherSequenceBlock block = new(Guid.NewGuid(), "VCH", 100, 105);
        VoucherIssueDraft draft = h.Service.NewDraft(block);
        draft.SupplierId = Guid.NewGuid();
        draft.AmountText = "200.00";
        draft.CurrencyCode = "ILS";
        draft.BeneficiaryName = "مستفيد اصطناعي";
        draft.BeneficiaryIdentityNumber = "900000001";

        VoucherOperationResult result = await h.Service.IssueAsync(h.Service.PrepareIssue(draft));

        Assert.True(result.Committed);
        Assert.NotNull(result.Voucher);
        Assert.Equal("VCH-000100", result.Voucher!.DisplaySerial);
        Assert.Equal(QrCodeService.VoucherPayloadPrefix + draft.VoucherId.ToString("D"), result.Voucher.QrPayload);
        Assert.DoesNotContain("VCH-000100", result.Voucher.QrPayload);
        QrCodeMatrix qr = h.Service.GenerateQr(draft.VoucherId);
        Assert.True(qr.Size >= 21);
        Assert.True(h.QrService.TryParseVoucherPayload(result.Voucher.QrPayload, out Guid parsedId));
        Assert.Equal(draft.VoucherId, parsedId);

        // Even if the server rewrites the display serial after sync, QR stays anchored to VoucherId.
        h.SimulateSyncSerialReassignment(draft.VoucherId, "SRV-999999");
        VoucherRecord synced = await h.Service.OpenAsync(draft.VoucherId);
        Assert.Equal("SRV-999999", synced.DisplaySerial);
        Assert.Equal(QrCodeService.VoucherPayloadPrefix + draft.VoucherId.ToString("D"), synced.QrPayload);
    }

    [Fact]
    public async Task ExhaustedDeviceSequenceBlock_DoesNotBlockOfflineIssuance()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        VoucherSequenceBlock exhausted = new(Guid.NewGuid(), "VCH", 51, 50);
        Assert.True(exhausted.IsExhausted);

        VoucherIssueDraft draft = h.Service.NewDraft(exhausted);
        draft.SupplierId = Guid.NewGuid();
        draft.AmountText = "120";
        draft.CurrencyCode = "ILS";
        draft.BeneficiaryName = "مستفيد دون كتلة أرقام";
        draft.BeneficiaryIdentityNumber = "900000002";

        VoucherOperationResult result = await h.Service.IssueAsync(h.Service.PrepareIssue(draft));

        Assert.True(result.Committed);
        Assert.Null(result.Voucher!.DisplaySerial);
        Assert.NotEqual(Guid.Empty, result.Voucher.VoucherId);
        Assert.Equal(QrCodeService.VoucherPayloadPrefix + draft.VoucherId.ToString("D"), result.Voucher.QrPayload);
    }

    [Fact]
    public async Task DeliveryAndProvisionalRedemption_WorkOfflineAndPreventDuplicateLocalRedemption()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        VoucherRecord issued = await IssueSampleAsync(h);

        VoucherOperationResult delivered = await h.Service.RecordDeliveryAsync(issued, "مستلم اصطناعي", "تسليم ميداني");
        Assert.True(delivered.Committed);
        Assert.True(delivered.Voucher!.IsDelivered);

        VoucherOperationResult redeemed = await h.Service.RedeemAsync(delivered.Voucher, "REF-LOCAL-1");
        Assert.True(redeemed.Committed);
        Assert.True(redeemed.IsProvisional);
        Assert.False(redeemed.IsConflict);
        Assert.Equal(VoucherLifecycleStates.RedeemedProvisional, redeemed.Voucher!.LifecycleState);
        Assert.Contains("provisional", redeemed.Message);

        VoucherOperationResult duplicate = await h.Service.RedeemAsync(redeemed.Voucher, "REF-LOCAL-2");
        Assert.False(duplicate.Committed);
        Assert.Equal("already_redeemed_locally", duplicate.ErrorCode);
    }

    [Fact]
    public async Task IssuedVoucher_SurvivesDesktopRestartWithPrintBundleIntact()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        VoucherRecord issued = await IssueSampleAsync(h);

        VoucherService restarted = await h.RestartAsync();
        VoucherRecord reloaded = await restarted.OpenAsync(issued.VoucherId);

        Assert.Equal(issued.VoucherId, reloaded.VoucherId);
        Assert.Equal(issued.QrPayload, reloaded.QrPayload);
        VoucherPrintBundle bundle = reloaded.ToPrintBundle();
        Assert.Equal(issued.VoucherId, bundle.VoucherId);
        Assert.Equal(issued.QrPayload, bundle.QrPayload);
        Assert.Equal(150m, bundle.Amount);
        Assert.Equal("ILS", bundle.CurrencyCode);
    }

    [Fact]
    public async Task ViewModel_SavesPrintBundleLocallyAndDoesNotClaimPhysicalPrinting()
    {
        await using VoucherHarness h = await VoucherHarness.CreateAsync();
        VoucherViewModel vm = new(h.Service, h.QrService);
        await vm.LoadAsync();
        await vm.NewVoucherCommand.ExecuteAsync(null);
        vm.SupplierIdText = Guid.NewGuid().ToString("D");
        vm.AmountText = "90.50";
        vm.CurrencyCode = "ILS";
        vm.BeneficiaryName = "يتيم اصطناعي";
        vm.BeneficiaryIdentityNumber = "900000003";

        await vm.IssueCommand.ExecuteAsync(null);

        Assert.NotEmpty(vm.ActiveVoucherId);
        Assert.StartsWith(QrCodeService.VoucherPayloadPrefix, vm.QrPayloadText);
        Assert.Contains("مؤجلة", vm.PrintBundleSummary);
        Assert.Contains("محليًا", vm.StatusMessage);
    }

    internal static async Task<VoucherRecord> IssueSampleAsync(VoucherHarness h, VoucherBeneficiaryLookup? beneficiary = null)
    {
        VoucherIssueDraft draft = h.Service.NewDraft();
        draft.SupplierId = Guid.NewGuid();
        draft.AmountText = "150";
        draft.CurrencyCode = "ILS";
        draft.BeneficiaryName = beneficiary?.FullName ?? "مستفيد اصطناعي";
        draft.BeneficiaryIdentityNumber = beneficiary?.IdentityNumber ?? "900000099";
        draft.SetBeneficiary(beneficiary);
        VoucherOperationResult result = await h.Service.IssueAsync(h.Service.PrepareIssue(draft));
        Assert.True(result.Committed);
        return result.Voucher!;
    }
}

internal sealed class VoucherHarness : IAsyncDisposable
{
    public FakeSyncServiceHost Host { get; } = new() { EnforcePermissions = true };
    public SyncServiceClient Client { get; private set; } = null!;
    public LocalAuthService Authentication { get; private set; } = null!;
    public QrCodeService QrService { get; } = new();
    public VoucherService Service { get; private set; } = null!;
    public AidExpenseTestLogger Log { get; } = new();
    public Dictionary<Guid, RepositoryEntity> Rows { get; } = [];
    public List<SaveEntityRequest> Saves { get; } = [];
    public Dictionary<Guid, string> SyncStates { get; } = [];
    public string DefaultSyncState { get; set; } = SyncStateCodes.Queued;
    private readonly Dictionary<Guid, List<EntityReference>> _references = [];
    private LocalSession _session = null!;

    public static async Task<VoucherHarness> CreateAsync(string deviceId = "device-a", string[]? permissions = null)
    {
        VoucherHarness h = new();
        h._session = IpcTestData.NewSession(permissions ??
            [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]) with
        {
            SourceId = "local:synthetic",
            DeviceId = deviceId
        };
        h.Host.Handler = h.HandleAsync;
        h.Client = IpcTestData.CreateClient(h.Host);
        h.Authentication = new LocalAuthService(h.Client);
        h.Service = new VoucherService(new VoucherRepository(h.Client, h.QrService), h.QrService, h.Authentication, new AuditService(h.Client), h.Log);
        await h.Authentication.LoginAsync(new LoginRequest
        {
            UserName = "synthetic-user",
            Password = "synthetic-test-only",
            DeviceId = deviceId,
            SourceId = "local:synthetic"
        });
        return h;
    }

    public async Task<VoucherService> RestartAsync()
    {
        Client = IpcTestData.CreateClient(Host);
        Authentication = new LocalAuthService(Client);
        Service = new VoucherService(new VoucherRepository(Client, QrService), QrService, Authentication, new AuditService(Client), Log);
        await Authentication.LoginAsync(new LoginRequest
        {
            UserName = "synthetic-user",
            Password = "synthetic-test-only",
            DeviceId = _session.DeviceId,
            SourceId = _session.SourceId
        });
        return Service;
    }

    public Guid SeedBeneficiary(string? canonicalId, string fullName = "مستفيد مستحق", string identity = "900001111")
    {
        Guid id = Guid.NewGuid();
        Rows[id] = new RepositoryEntity
        {
            SourceId = "local:synthetic",
            EntityType = EntityTypes.AidEntitlement,
            ClientUuid = id,
            CanonicalId = canonicalId,
            PayloadJson = JsonSerializer.Serialize(new
            {
                beneficiaryFullNameSnapshot = fullName,
                beneficiaryIdentityNumberSnapshot = identity,
                beneficiaryPhoneSnapshot = "0590000000"
            }),
            RowVersion = "1",
            CreatedAtUtc = DateTimeOffset.UtcNow,
            UpdatedAtUtc = DateTimeOffset.UtcNow
        };
        return id;
    }

    public void GrantCanonicalId(Guid ownerId, string fieldName, string canonicalId)
    {
        if (!_references.TryGetValue(ownerId, out List<EntityReference>? refs))
        {
            return;
        }

        for (int i = 0; i < refs.Count; i++)
        {
            if (refs[i].FieldName == fieldName)
            {
                refs[i] = refs[i] with { TargetCanonicalId = canonicalId };
            }
        }

        SyncStates[ownerId] = SyncStateCodes.Queued;
    }

    public void SimulateSyncSerialReassignment(Guid voucherId, string newSerial)
    {
        RepositoryEntity entity = Rows[voucherId];
        JsonObject payload = JsonNode.Parse(entity.PayloadJson)!.AsObject();
        payload["serialNumber"] = newSerial;
        Rows[voucherId] = entity with
        {
            CanonicalId = EntityTypes.LocalCanonicalId(voucherId),
            PayloadJson = payload.ToJsonString(),
            RowVersion = "2"
        };
        SyncStates[voucherId] = SyncStateCodes.Sent;
    }

    public void MarkRedemptionConflict(Guid redemptionId)
    {
        SyncStates[redemptionId] = SyncStateCodes.Conflict;
    }

    public void SeedSyncedVoucher(RepositoryEntity voucher)
    {
        Rows[voucher.ClientUuid] = voucher;
        SyncStates[voucher.ClientUuid] = SyncStateCodes.Sent;
    }

    public ValueTask DisposeAsync()
    {
        return ValueTask.CompletedTask;
    }

    private Task<SyncServiceResponse> HandleAsync(SyncServiceRequest request, CancellationToken token) =>
        Task.FromResult(Respond(request));

    private SyncServiceResponse Respond(SyncServiceRequest request)
    {
        if (request.Command == SyncServiceCommands.Login)
        {
            return Host.Ok(request, _session);
        }

        if (request.Command == SyncServiceCommands.WriteAudit)
        {
            return Host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
        }

        if (request.Command == RepositoryCommands.Save)
        {
            SaveEntityRequest save = request.Payload.Deserialize<SaveEntityRequest>()!;
            Saves.Add(save);
            Guid id = save.Envelope.Entity.ClientUuid;
            if (!Rows.TryGetValue(id, out RepositoryEntity? existing))
            {
                existing = new RepositoryEntity
                {
                    SourceId = save.Envelope.SourceId.Value,
                    EntityType = save.Envelope.Entity.EntityType,
                    ClientUuid = id,
                    CanonicalId = save.Envelope.Entity.CanonicalId,
                    PayloadJson = save.PayloadJson,
                    RowVersion = "1",
                    CreatedAtUtc = DateTimeOffset.UtcNow,
                    UpdatedAtUtc = DateTimeOffset.UtcNow
                };
                Rows[id] = existing;
                _references[id] = [.. save.Envelope.Entity.References];
                bool hasUnresolved = save.Envelope.Entity.References.Any(r => string.IsNullOrWhiteSpace(r.TargetCanonicalId));
                SyncStates[id] = hasUnresolved ? SyncStateCodes.Held : DefaultSyncState;
            }

            return Host.Ok(request, new SaveEntityResponse { Entity = existing });
        }

        if (request.Command == RepositoryCommands.Read)
        {
            ReadEntityRequest read = request.Payload.Deserialize<ReadEntityRequest>()!;
            Rows.TryGetValue(read.ClientUuid, out RepositoryEntity? entity);
            return Host.Ok(request, new ReadEntityResponse { Entity = entity });
        }

        if (request.Command == RepositoryCommands.Query)
        {
            QueryEntitiesRequest query = request.Payload.Deserialize<QueryEntitiesRequest>()!;
            List<RepositoryEntity> matching = Rows.Values
                .Where(row => row.SourceId == query.SourceId && row.EntityType == query.EntityType && row.DeletedAtUtc is null)
                .ToList();
            return Host.Ok(request, new EntityListResponse
            {
                Items = matching.Skip(query.Skip).Take(query.Take).ToArray(),
                TotalCount = matching.Count
            });
        }

        if (request.Command == RepositoryCommands.EntityState)
        {
            EntityStateRequest stateReq = request.Payload.Deserialize<EntityStateRequest>()!;
            Rows.TryGetValue(stateReq.ClientUuid, out RepositoryEntity? entity);
            List<EntityReference> refs = _references.TryGetValue(stateReq.ClientUuid, out List<EntityReference>? list) ? list : [];
            bool pending = refs.Any(r => string.IsNullOrWhiteSpace(r.TargetCanonicalId));
            string syncState = SyncStates.TryGetValue(stateReq.ClientUuid, out string? s) ? s : DefaultSyncState;
            return Host.Ok(request, new EntityStateResponse
            {
                ClientUuid = stateReq.ClientUuid,
                CanonicalId = entity?.CanonicalId,
                RowVersion = entity?.RowVersion ?? "1",
                IdentityState = pending ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready,
                SyncState = syncState,
                References = refs.Select(r => new EntityStateReference
                {
                    FieldName = r.FieldName,
                    TargetEntityType = r.TargetEntityType,
                    TargetClientUuid = r.TargetClientUuid,
                    TargetCanonicalId = r.TargetCanonicalId,
                    Kind = "Field",
                    State = string.IsNullOrWhiteSpace(r.TargetCanonicalId) ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready
                }).ToArray(),
                Attachments = new AttachmentSummary()
            });
        }

        return Host.Error(request, "unsupported");
    }

}
