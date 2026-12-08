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

public sealed class AidExpenseTests
{
    [Fact]
    public async Task CreateAidOffline_CommitsThroughIpcWithoutAnyNetworkCall()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Aid);
        edit.SetValue("aidType", "مساعدة غذائية");
        edit.SetValue("amount", "150.25");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");

        AidExpenseSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(edit)!);

        Assert.True(result.Committed);
        Assert.NotNull(result.Record);
        Assert.Single(h.Saves);
        Assert.Equal(SyncOperationType.Create, h.Saves[0].Envelope.OperationType);
        Assert.Equal(AidExpenseEntityTypes.AidOperation, h.Saves[0].Envelope.Entity.EntityType);
        Assert.Empty(h.Saves[0].Envelope.Patches);
        Assert.Contains("تم الحفظ المحلي", result.Message);
        Assert.DoesNotContain("اعتمد", result.Message);
    }

    [Fact]
    public async Task CreateExpenseOffline_SendsCreateEnvelopeOnly()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Expense);
        edit.SetValue("category", "وقود");
        edit.SetValue("amount", "40");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("incurredAtUtc", "2026-12-08T09:00:00Z");

        AidExpenseSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(edit)!);

        Assert.True(result.Committed);
        Assert.Single(h.Saves);
        Assert.Equal(AidExpenseEntityTypes.Expense, h.Saves[0].Envelope.Entity.EntityType);
        Assert.Null(h.Saves[0].Envelope.RowVersion);
        Assert.Null(h.Saves[0].Envelope.BaseVersion);
    }

    [Fact]
    public async Task SaveFailure_IsNeverReportedAsALocalCommit()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        h.FailNextSave = "storage_unavailable";
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Aid);
        edit.SetValue("aidType", "مساعدة غذائية");
        edit.SetValue("amount", "10");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");

        AidExpenseSaveResult result = await h.Service.SaveAsync(h.Service.Prepare(edit)!);

        Assert.False(result.Committed);
        Assert.Null(result.Record);
        Assert.True(result.RetrySameOperation);
        Assert.DoesNotContain("تم الحفظ المحلي", result.Message);
        Assert.Empty(h.Rows);
    }

    [Fact]
    public async Task Totals_SumStoredAmountsPerCurrency_AndCountUnreadableRows()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        h.SeedOperation(AidExpenseKind.Aid, new JsonObject
        {
            ["aidType"] = "مساعدة غذائية",
            ["amount"] = JsonValue.Create(10.5m),
            ["currencyCode"] = "ils",
            ["occurredAtUtc"] = "2026-12-01T10:00:00Z"
        });
        h.SeedOperation(AidExpenseKind.Aid, new JsonObject
        {
            ["aidType"] = "مساعدة دوائية",
            ["amount"] = JsonValue.Create(20m),
            ["currencyCode"] = "ILS",
            ["occurredAtUtc"] = "2026-12-02T10:00:00Z"
        });
        h.SeedOperation(AidExpenseKind.Aid, new JsonObject
        {
            ["aidType"] = "سجل بلا مبلغ",
            ["currencyCode"] = "ILS",
            ["occurredAtUtc"] = "2026-12-03T10:00:00Z"
        });

        AidExpenseSummary summary = await h.Service.ReadTotalsAsync(AidExpenseKind.Aid);

        Assert.Equal("partial_stored_amounts", summary.ReasonCode);
        Assert.Equal(1, summary.SkippedCount);
        AidExpenseTotal total = Assert.Single(summary.Totals);
        Assert.Equal("ILS", total.CurrencyCode);
        Assert.Equal(30.5m, total.Amount);
        Assert.Contains("غير مكتمل", summary.Message);
    }

    [Fact]
    public async Task Totals_WithNothingStored_SaySoInsteadOfShowingZero()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();

        AidExpenseSummary summary = await h.Service.ReadTotalsAsync(AidExpenseKind.Expense);

        Assert.Equal("no_stored_amounts", summary.ReasonCode);
        Assert.Empty(summary.Totals);
        Assert.Equal(0, summary.SkippedCount);
    }

    [Fact]
    public async Task ExistingRecord_CannotBeTurnedIntoAnUpdateEnvelope()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        Guid id = h.SeedOperation(AidExpenseKind.Aid, new JsonObject
        {
            ["aidType"] = "مساعدة غذائية",
            ["amount"] = JsonValue.Create(5m),
            ["currencyCode"] = "ILS",
            ["occurredAtUtc"] = "2026-12-01T10:00:00Z"
        });

        AidExpenseEdit edit = await h.Service.OpenAsync(AidExpenseKind.Aid, id);

        Assert.True(edit.IsExisting);
        Assert.Null(h.Service.Prepare(edit));
    }

    [Fact]
    public async Task SessionWithoutSavePermission_IsRejectedBeforeAnythingIsSent()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync([LocalPermissions.Read, LocalPermissions.Query]);
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Aid);
        edit.SetValue("aidType", "مساعدة غذائية");
        edit.SetValue("amount", "10");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");

        Assert.Throws<UnauthorizedAccessException>(() => h.Service.Prepare(edit));
        Assert.Empty(h.Saves);
    }

    [Fact]
    public async Task SessionWithoutReadPermission_CannotOpenAnEditor()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync([LocalPermissions.Save]);

        Assert.Throws<UnauthorizedAccessException>(() => h.Service.NewEdit(AidExpenseKind.Aid));
    }

    [Fact]
    public async Task SavedOperations_SurviveARestartOfTheDesktopProcess()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseEdit edit = h.Service.NewEdit(AidExpenseKind.Aid);
        edit.SetValue("aidType", "مساعدة غذائية");
        edit.SetValue("amount", "75");
        edit.SetValue("currencyCode", "ILS");
        edit.SetValue("occurredAtUtc", "2026-12-08T10:00:00Z");
        AidExpenseSaveResult saved = await h.Service.SaveAsync(h.Service.Prepare(edit)!);

        AidExpenseService restarted = await h.RestartAsync();

        IReadOnlyList<AidExpenseRecord> records = await restarted.SearchAsync(AidExpenseKind.Aid, "مساعدة غذائية");
        Assert.Single(records);
        Assert.Equal(saved.Record!.ClientUuid, records[0].ClientUuid);
        Assert.Equal("75", records[0].Text("amount"));
    }

    [Fact]
    public async Task ViewModel_SavesLocallyAndNeverAnnouncesARemoteApproval()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        AidExpenseViewModel viewModel = new(h.Service);
        await viewModel.LoadAsync();
        FillRequiredFields(viewModel);

        await viewModel.SaveCommand.ExecuteAsync(null);

        Assert.Single(h.Saves);
        Assert.Contains("تم الحفظ المحلي", viewModel.StatusMessage);
        Assert.Contains("ILS", viewModel.TotalsText);
    }

    [Fact]
    public async Task ViewModel_KeepsTheEditorClosedWhenTheSaveNeverCommitted()
    {
        await using AidExpenseHarness h = await AidExpenseHarness.CreateAsync();
        h.FailNextSave = "storage_unavailable";
        AidExpenseViewModel viewModel = new(h.Service);
        await viewModel.LoadAsync();
        FillRequiredFields(viewModel);

        await viewModel.SaveCommand.ExecuteAsync(null);

        Assert.DoesNotContain("تم الحفظ المحلي", viewModel.StatusMessage);
        Assert.Single(h.Saves);
    }

    internal static void FillRequiredFields(AidExpenseViewModel viewModel)
    {
        foreach (AidExpenseFieldViewModel field in viewModel.Fields)
        {
            if (field.IsLookup)
            {
                continue;
            }

            field.Value = field.Name switch
            {
                "aidType" => "مساعدة غذائية",
                "category" => "وقود",
                "amount" => "150.25",
                "currencyCode" => "ILS",
                "occurredAtUtc" => "2026-12-08T10:00:00Z",
                "incurredAtUtc" => "2026-12-08T10:00:00Z",
                _ => string.Empty
            };
        }
    }
}

// This transport double checks Desktop behavior, not the real service's transaction or reconciliation.
internal sealed class AidExpenseHarness : IAsyncDisposable
{
    public FakeSyncServiceHost Host { get; } = new() { EnforcePermissions = true };
    public SyncServiceClient Client { get; private set; } = null!;
    public LocalAuthService Authentication { get; private set; } = null!;
    public AidExpenseService Service { get; private set; } = null!;
    public AidExpenseTestLogger Log { get; } = new();
    public Dictionary<Guid, RepositoryEntity> Rows { get; } = [];
    public List<SaveEntityRequest> Saves { get; } = [];
    public List<QueryEntitiesRequest> Queries { get; } = [];
    public List<AuditEventRequest> Audits { get; } = [];
    public string SyncState { get; set; } = SyncStateCodes.Queued;
    public string? FailNextSave { get; set; }
    public DateTimeOffset? LastPull { get; set; }
    private readonly Dictionary<Guid, SaveEntityResponse> _receipts = [];
    private readonly Dictionary<Guid, List<EntityReference>> _references = [];
    private LocalSession _session = null!;

    public static async Task<AidExpenseHarness> CreateAsync(string[]? permissions = null)
    {
        AidExpenseHarness h = new();
        h._session = IpcTestData.NewSession(permissions ??
            [LocalPermissions.Read, LocalPermissions.Query, LocalPermissions.Save, LocalPermissions.WriteAudit]) with
        {
            SourceId = "local:synthetic"
        };
        h.Host.Handler = h.HandleAsync;
        h.Client = IpcTestData.CreateClient(h.Host);
        h.Authentication = new LocalAuthService(h.Client);
        h.Service = new AidExpenseService(new AidExpenseRepository(h.Client), h.Authentication, new AuditService(h.Client), h.Log);
        await h.Authentication.LoginAsync(NewLoginRequest());
        return h;
    }

    /// <summary>Rebinds a fresh client and session to the same stored rows, as a relaunched desktop process would.</summary>
    public async Task<AidExpenseService> RestartAsync()
    {
        Client = IpcTestData.CreateClient(Host);
        Authentication = new LocalAuthService(Client);
        Service = new AidExpenseService(new AidExpenseRepository(Client), Authentication, new AuditService(Client), Log);
        await Authentication.LoginAsync(NewLoginRequest());
        return Service;
    }

    public Guid SeedOperation(AidExpenseKind kind, JsonObject payload)
    {
        Guid id = Guid.NewGuid();
        Rows[id] = new RepositoryEntity
        {
            ClientUuid = id,
            SourceId = "local:synthetic",
            EntityType = kind == AidExpenseKind.Aid ? AidExpenseEntityTypes.AidOperation : AidExpenseEntityTypes.Expense,
            PayloadJson = payload.ToJsonString(),
            RowVersion = "version-1",
            CreatedAtUtc = DateTimeOffset.Parse("2026-12-01T00:00:00Z", CultureInfo.InvariantCulture),
            UpdatedAtUtc = DateTimeOffset.Parse("2026-12-02T00:00:00Z", CultureInfo.InvariantCulture)
        };
        return id;
    }

    public Guid SeedEntitlement(string? canonicalId, string? beneficiary = null)
    {
        Guid id = Guid.NewGuid();
        JsonObject payload = [];
        if (beneficiary is not null)
        {
            payload["beneficiaryFullNameSnapshot"] = beneficiary;
        }

        Rows[id] = new RepositoryEntity
        {
            ClientUuid = id,
            SourceId = "local:synthetic",
            EntityType = EntityTypes.AidEntitlement,
            CanonicalId = canonicalId,
            PayloadJson = payload.ToJsonString(),
            RowVersion = "1",
            CreatedAtUtc = DateTimeOffset.Parse("2026-12-01T00:00:00Z", CultureInfo.InvariantCulture),
            UpdatedAtUtc = DateTimeOffset.Parse("2026-12-01T00:00:00Z", CultureInfo.InvariantCulture)
        };
        return id;
    }

    /// <summary>Publishes the canonical id the Local Server later assigns to a referenced entity.</summary>
    public void GrantCanonicalId(Guid operationUuid, string fieldName, string canonicalId)
    {
        List<EntityReference> references = _references[operationUuid];
        EntityReference existing = references.Single(reference => reference.FieldName == fieldName);
        references.RemoveAll(reference => reference.FieldName == fieldName);
        references.Add(new EntityReference
        {
            FieldName = existing.FieldName,
            TargetEntityType = existing.TargetEntityType,
            TargetClientUuid = existing.TargetClientUuid,
            TargetCanonicalId = canonicalId,
            Kind = existing.Kind
        });
    }

    private static LoginRequest NewLoginRequest() => new()
    {
        UserName = "synthetic-user",
        Password = "synthetic-password-not-a-hash",
        DeviceId = "synthetic-device",
        SourceId = "local:synthetic"
    };

    private bool HasSourcePermission(string sourceId, string permission) =>
        sourceId == _session.SourceId && _session.Permissions.Contains(permission, StringComparer.Ordinal);

    private Task<SyncServiceResponse> HandleAsync(SyncServiceRequest request, CancellationToken token) =>
        Task.FromResult(Respond(request));

    private SyncServiceResponse Respond(SyncServiceRequest request)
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
                RepositoryEntity[] rows = Rows.Values.Where(row =>
                    row.SourceId == query.SourceId && row.EntityType == query.EntityType && row.DeletedAtUtc is null)
                    .OrderBy(row => row.ClientUuid).ToArray();
                return Host.Ok(request, new EntityListResponse
                {
                    Items = rows.Skip(query.Skip).Take(query.Take).ToArray(),
                    TotalCount = rows.Length
                });
            case RepositoryCommands.Read:
                ReadEntityRequest read = request.Payload.Deserialize<ReadEntityRequest>()!;
                if (!HasSourcePermission(read.SourceId, LocalPermissions.Read)) return Host.Error(request, "unauthorized");
                RepositoryEntity? readEntity = Rows.GetValueOrDefault(read.ClientUuid);
                if (readEntity?.SourceId != read.SourceId || readEntity.EntityType != read.EntityType || readEntity.DeletedAtUtc is not null)
                {
                    readEntity = null;
                }

                return Host.Ok(request, new ReadEntityResponse { Entity = readEntity });
            case RepositoryCommands.EntityState:
                EntityStateRequest state = request.Payload.Deserialize<EntityStateRequest>()!;
                if (!HasSourcePermission(state.SourceId, LocalPermissions.Read)) return Host.Error(request, "unauthorized");
                RepositoryEntity entity = Rows[state.ClientUuid];
                List<EntityReference> references = _references.GetValueOrDefault(state.ClientUuid) ?? [];
                return Host.Ok(request, new EntityStateResponse
                {
                    ClientUuid = entity.ClientUuid,
                    RowVersion = entity.RowVersion,
                    CanonicalId = entity.CanonicalId,
                    SyncState = SyncState,
                    HasConflict = SyncState == SyncStateCodes.Conflict,
                    ConflictClass = SyncState == SyncStateCodes.Conflict ? "CriticalField" : null,
                    IdentityState = references.Any(reference => reference.TargetCanonicalId is null)
                        ? IdentityStateCodes.PendingReference
                        : IdentityStateCodes.Ready,
                    References = references.Select(reference => new EntityStateReference
                    {
                        FieldName = reference.FieldName,
                        TargetEntityType = reference.TargetEntityType,
                        TargetClientUuid = reference.TargetClientUuid,
                        TargetCanonicalId = reference.TargetCanonicalId,
                        Kind = "Field",
                        State = reference.TargetCanonicalId is null ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready
                    }).ToArray(),
                    Attachments = new AttachmentSummary(),
                    LastSuccessfulSourcePullAtUtc = LastPull,
                    Provenance = new EntityStateProvenance
                    {
                        SourceId = entity.SourceId,
                        DeviceId = "synthetic-device",
                        CreatedAtUtc = entity.CreatedAtUtc,
                        UpdatedAtUtc = entity.UpdatedAtUtc
                    }
                });
            case RepositoryCommands.Save:
                SaveEntityRequest save = request.Payload.Deserialize<SaveEntityRequest>()!;
                if (!HasSourcePermission(save.Envelope.SourceId.Value, LocalPermissions.Save)) return Host.Error(request, "unauthorized");
                Saves.Add(save);
                if (FailNextSave is not null)
                {
                    string code = FailNextSave;
                    FailNextSave = null;
                    return Host.Error(request, code);
                }

                if (_receipts.TryGetValue(save.Envelope.OperationId, out SaveEntityResponse? receipt)) return Host.Ok(request, receipt);
                Guid id = save.Envelope.Entity.ClientUuid;
                Rows.TryGetValue(id, out RepositoryEntity? current);
                if (save.Envelope.OperationType == SyncOperationType.Update && current?.RowVersion != save.Envelope.RowVersion)
                {
                    return Host.Error(request, "version_mismatch");
                }

                JsonObject payload = JsonNode.Parse(save.PayloadJson ?? current!.PayloadJson)!.AsObject();
                RepositoryEntity saved = new()
                {
                    ClientUuid = id,
                    SourceId = save.Envelope.SourceId.Value,
                    EntityType = save.Envelope.Entity.EntityType,
                    RowVersion = $"version-{Saves.Count + 1}",
                    PayloadJson = payload.ToJsonString(),
                    CreatedAtUtc = current?.CreatedAtUtc ?? save.Envelope.OccurredAtUtc,
                    UpdatedAtUtc = save.Envelope.OccurredAtUtc,
                    CanonicalId = current?.CanonicalId,
                    BaseVersion = current?.BaseVersion
                };
                Rows[id] = saved;
                _references[id] = save.Envelope.Entity.References;
                receipt = new SaveEntityResponse { Entity = saved };
                _receipts[save.Envelope.OperationId] = receipt;
                return Host.Ok(request, receipt);
            default: return Host.Error(request, "unexpected_command");
        }
    }

    public ValueTask DisposeAsync() => ValueTask.CompletedTask;
}

internal sealed class AidExpenseTestLogger : IAppLogger
{
    public List<AppLogEvent> Events { get; } = [];

    public bool TryLog(AppLogEvent logEvent)
    {
        Events.Add(logEvent);
        return true;
    }
}
