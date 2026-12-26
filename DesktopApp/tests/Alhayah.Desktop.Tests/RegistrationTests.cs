using System.IO;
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

/// <summary>
/// Registration is exercised through the real Desktop IPC client against a synthetic in-memory device
/// store. No SQLite, EF Core, HTTP, or Local Data type is referenced here or in the files under test.
/// </summary>
public sealed class RegistrationTests
{
    private const string NameMarker = "SyntheticGuardianNameMarker917";
    private const string PhoneMarker = "0599000111";
    private const string AddressMarker = "SyntheticAddressMarker4477";
    private const string DocumentMarker = "SNDUC5566";

    private static readonly string[] WritePermissions =
    [
        LocalPermissions.Read,
        LocalPermissions.Search,
        LocalPermissions.Save,
        LocalPermissions.Query,
        LocalPermissions.WriteAudit
    ];

    [StaFact]
    public async Task SaveFamilyCommand_WithSyntheticFamily_ConfirmsLocalCommitBeforeSuccessText()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();

        viewModel.Family.FileIdNumber = "F-1001";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        viewModel.Family.PhoneNumber = PhoneMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        Assert.True(viewModel.Family.IsExisting);
        Assert.Contains("قاعدة الجهاز", viewModel.StatusMessage, StringComparison.Ordinal);
        Assert.False(viewModel.StatusMessage.Contains("لم تؤكد", StringComparison.Ordinal));
        StoredRow row = store.Require(EntityTypes.Family, viewModel.Family.ClientUuid);
        Assert.Equal("F-1001", row.Payload["file_id_number"]!.GetValue<string>());
        string[] commands = [.. harness.Host.Commands];
        int readIndex = Array.IndexOf(commands, RepositoryCommands.Read);
        int saveIndex = Array.IndexOf(commands, RepositoryCommands.Save);
        int stateIndex = Array.IndexOf(commands, RepositoryCommands.EntityState);
        Assert.True(readIndex >= 0 && saveIndex > readIndex && stateIndex > saveIndex);
        Assert.DoesNotContain(SyncServiceCommands.SynchronizeNow, commands, StringComparer.Ordinal);
    }

    [StaFact]
    public async Task SaveFamilyCommand_WhenServiceRejectsWrite_ReportsFailureAndStoresNothing()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        harness.FailNextSave = "storage_unavailable";
        RegistrationViewModel viewModel = harness.CreateViewModel();

        viewModel.Family.FileIdNumber = "F-1002";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        Assert.False(viewModel.Family.IsExisting);
        Assert.Equal("تعذّر الوصول إلى مخزن الجهاز المشفّر.", viewModel.StatusMessage);
        Assert.Empty(store.Rows);
        AuditEventRequest rejection = Assert.Single(harness.AuditRequests);
        Assert.Equal(AuditResult.Failed, rejection.Result);
    }

    [StaFact]
    public async Task SearchCommand_AfterCreate_FindsStoredRecordThroughRepositoryContractsOnly()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1003";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        viewModel.SearchQuery = "F-1003";
        await viewModel.SearchCommand.ExecuteAsync(null);

        FamilyRecord match = Assert.Single(viewModel.FamilyResults);
        Assert.Equal("F-1003", match.FileIdNumber);
        Assert.Contains("محفوظ محليًا", viewModel.StatusMessage, StringComparison.Ordinal);
        Assert.Contains(RepositoryCommands.Search, harness.Host.Commands, StringComparer.Ordinal);
        Assert.DoesNotContain(SyncServiceCommands.SynchronizeNow, harness.Host.Commands, StringComparer.Ordinal);
    }

    [StaFact]
    public async Task ReopenCommand_AfterApplicationRestart_ReadsSameClientUuidFromDeviceStore()
    {
        using RegistrationDeviceStore store = new();
        Guid clientUuid;
        {
            await using RegistrationHarness first = await RegistrationHarness.CreateAsync(store, WritePermissions);
            RegistrationViewModel viewModel = first.CreateViewModel();
            viewModel.Family.FileIdNumber = "F-1004";
            viewModel.Family.FirstName = NameMarker;
            viewModel.Family.FamilyName = "SyntheticFamily";
            viewModel.Family.CurrentAddress = AddressMarker;
            await viewModel.SaveRecordCommand.ExecuteAsync(null);
            clientUuid = viewModel.Family.ClientUuid;
        }

        await using RegistrationHarness second = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel reopened = second.CreateViewModel();
        reopened.ReopenIdentifier = clientUuid.ToString();
        await reopened.ReopenCommand.ExecuteAsync(null);

        FamilyRecord record = Assert.IsType<FamilyRecord>(reopened.SelectedFamily);
        Assert.Equal(clientUuid, record.ClientUuid);
        Assert.Equal("F-1004", record.FileIdNumber);
        Assert.Equal(AddressMarker, record.CurrentAddress);
        Assert.Contains("أُعيد فتح", reopened.StatusMessage, StringComparison.Ordinal);
        Assert.DoesNotContain(RepositoryCommands.Save, second.Host.Commands, StringComparer.Ordinal);
    }

    [StaFact]
    public async Task ClientUuid_StaysIdenticalAcrossCreateEditAndReopen()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1005";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        Guid created = viewModel.Family.ClientUuid;

        viewModel.Family.CurrentAddress = AddressMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        viewModel.ReopenIdentifier = created.ToString();
        await viewModel.ReopenCommand.ExecuteAsync(null);

        Assert.Equal(created, viewModel.Family.ClientUuid);
        Assert.Equal(created, viewModel.SelectedFamily!.ClientUuid);
        Assert.Single(store.RowsOf(EntityTypes.Family));
        Assert.All(harness.Saves, save => Assert.Equal(created, save.Envelope.Entity.ClientUuid));
        Assert.Equal(SyncOperationType.Create, harness.Saves[0].Envelope.OperationType);
        Assert.All(harness.Saves.Skip(1), save => Assert.Equal(SyncOperationType.Update, save.Envelope.OperationType));
    }

    [StaFact]
    public async Task EditCommand_SendsOnlyChangedFieldsAsPatches()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1006";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        harness.Saves.Clear();
        viewModel.Family.CurrentAddress = AddressMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        SaveEntityRequest update = Assert.Single(harness.Saves);
        Assert.Equal(SyncOperationType.Update, update.Envelope.OperationType);
        FieldPatch patch = Assert.Single(update.Envelope.Patches);
        Assert.Equal("data_current_address", patch.FieldName);
        Assert.Equal(AddressMarker, patch.LocalValue!.Value.GetString());
        Assert.Equal("F-1006", store.Require(EntityTypes.Family, viewModel.Family.ClientUuid).Payload["file_id_number"]!.GetValue<string>());
    }

    [StaFact]
    public async Task SaveWithoutChanges_DoesNotIssueASecondWriteCommand()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1006b";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        viewModel.Family.CurrentAddress = AddressMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.Saves.Clear();

        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        Assert.Empty(harness.Saves);
        Assert.True(viewModel.Family.IsExisting);
        Assert.Contains("قاعدة الجهاز", viewModel.StatusMessage, StringComparison.Ordinal);
        Assert.Single(store.RowsOf(EntityTypes.Family));
    }

    [StaFact]
    public async Task EditCommand_WithStaleRowVersion_IsRejectedAndServerValuesSurvive()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1007";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        Guid clientUuid = viewModel.Family.ClientUuid;

        harness.SimulateRemoteRename(EntityTypes.Family, clientUuid, "ServerOwnedName");
        viewModel.Family.CurrentAddress = AddressMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        Assert.Contains("لم تُكتب التعديلات فوقها", viewModel.StatusMessage, StringComparison.Ordinal);
        JsonObject stored = store.Require(EntityTypes.Family, clientUuid).Payload;
        Assert.Equal("ServerOwnedName", stored["data_first_name"]!.GetValue<string>());
        Assert.NotEqual(AddressMarker, stored["data_current_address"]?.GetValue<string>());
    }

    [StaFact]
    public async Task DeleteCommand_SendsTombstoneAndDefersConflictSemanticsToManager()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1008";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.Saves.Clear();

        await viewModel.DeleteRecordCommand.ExecuteAsync(null);

        SaveEntityRequest delete = Assert.Single(harness.Saves);
        Assert.Equal(SyncOperationType.Delete, delete.Envelope.OperationType);
        Assert.True(store.Require(EntityTypes.Family, viewModel.Family.ClientUuid).DeletedAtUtc.HasValue);
        Assert.Contains("الحذف", viewModel.StatusMessage, StringComparison.Ordinal);
        Assert.Contains("المدير", viewModel.StatusMessage, StringComparison.Ordinal);
    }

    [StaFact]
    public async Task OrphanSave_BeforeFamilyCanonicalId_StaysPendingThenResolvesWithoutDuplicate()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1009";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        Guid familyUuid = viewModel.Family.ClientUuid;

        viewModel.Target = RegistrationTarget.Orphan;
        viewModel.NewRecordCommand.Execute(null);
        viewModel.Orphan.FirstName = "SyntheticOrphan";
        viewModel.Orphan.LastName = "SyntheticLastName";
        viewModel.Orphan.BirthCertificateNumber = DocumentMarker;
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        Guid orphanUuid = viewModel.Orphan.ClientUuid;

        Assert.Null(store.Require(EntityTypes.Orphan, orphanUuid).References.Single().TargetCanonicalId);
        Assert.Contains("بانتظار معرّف الخادم", viewModel.ReferenceText, StringComparison.Ordinal);

        harness.PublishCanonical(EntityTypes.Family, familyUuid, "4321");
        await viewModel.RefreshStateCommand.ExecuteAsync(null);

        Assert.Equal("4321", store.Require(EntityTypes.Orphan, orphanUuid).References.Single().TargetCanonicalId);
        Assert.Contains("مرتبط", viewModel.ReferenceText, StringComparison.Ordinal);
        Assert.Single(store.RowsOf(EntityTypes.Orphan));
    }

    [StaFact]
    public async Task AttachmentStage_BindsToOwnerClientUuidAndReportsAwaitingCanonicalId()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1010";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        Guid familyUuid = viewModel.Family.ClientUuid;
        harness.Saves.Clear();

        harness.PickFile(harness.WriteSyntheticSourceFile("attachment-1", "synthetic-bytes"));
        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        StageAttachmentRequest stage = Assert.Single(harness.Stages);
        Assert.Equal(familyUuid, stage.OwnerClientUuid);
        Assert.Equal(EntityTypes.Family, stage.EntityType);
        Assert.Equal("data", stage.AttachmentReferenceKind);
        Assert.Equal(stage.AttachmentClientUuid, stage.OperationId);
        Assert.Empty(harness.Saves);
        AttachmentRecord attachment = Assert.Single(viewModel.Attachments);
        Assert.Equal(familyUuid, attachment.OwnerClientUuid);
        Assert.Equal(SyncStateCodes.Queued, attachment.SyncState);
        Assert.Contains("بانتظار معرّف الخادم", viewModel.AttachmentText, StringComparison.Ordinal);
        StoredRow row = store.Require(EntityTypes.Attachment, attachment.ClientUuid);
        Assert.Equal(familyUuid.ToString("N"), row.Payload["clientUuid"]!.GetValue<string>());
        Assert.Equal(EntityReferenceKind.Attachment, row.References.Single().Kind);
    }

    [StaFact]
    public async Task AttachmentRetry_AfterTransientFailure_ReusesIdentityAndDoesNotDuplicateDescriptor()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1011";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.PickFile(harness.WriteSyntheticSourceFile("attachment-2", "same-bytes"));

        harness.FailNextStage = "timeout";
        await viewModel.AddAttachmentCommand.ExecuteAsync(null);
        Assert.Empty(viewModel.Attachments);
        Assert.Contains("لم يتم تأكيد الحفظ", viewModel.StatusMessage, StringComparison.Ordinal);

        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        Assert.Single(store.RowsOf(EntityTypes.Attachment));
        Assert.Equal(2, harness.Stages.Count);
        Assert.Equal(harness.Stages[0].OperationId, harness.Stages[1].OperationId);
        Assert.Equal(harness.Stages[0].AttachmentClientUuid, harness.Stages[1].AttachmentClientUuid);
    }

    [StaFact]
    public async Task AttachmentAfterOwnerCanonicalId_TransitionsToShowServerIdentifier()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1012";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.PickFile(harness.WriteSyntheticSourceFile("attachment-3", "bytes"));
        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        harness.PublishCanonical(EntityTypes.Family, viewModel.Family.ClientUuid, "5678");
        harness.MarkAttachmentsSent(viewModel.Family.ClientUuid);
        await viewModel.RetryAttachmentsCommand.ExecuteAsync(null);

        Assert.Contains("مُرسلة 1", viewModel.AttachmentText, StringComparison.Ordinal);
        Assert.False(viewModel.AttachmentText.Contains("بانتظار معرّف الخادم", StringComparison.Ordinal));
        Assert.Equal("5678", store.Require(EntityTypes.Attachment, viewModel.Attachments.Single().ClientUuid)
            .References.Single().TargetCanonicalId);
        Assert.Single(store.RowsOf(EntityTypes.Attachment));
    }

    [StaFact]
    public async Task OpenAttachmentCommand_CopiesPreviewAndReleasesStagedFileThroughIpc()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1013";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.PickFile(harness.WriteSyntheticSourceFile("attachment-4", "preview-bytes"));
        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        await viewModel.OpenAttachmentCommand.ExecuteAsync(null);

        Assert.Contains(RepositoryCommands.OpenAttachment, harness.Host.Commands, StringComparer.Ordinal);
        Assert.Contains(RepositoryCommands.ReleaseAttachment, harness.Host.Commands, StringComparer.Ordinal);
        Assert.Contains("تم فتح نسخة محلية مؤقتة", viewModel.StatusMessage, StringComparison.Ordinal);
        Assert.NotNull(harness.LastReleasedPath);
        Assert.False(File.Exists(harness.LastReleasedPath));
    }

    [StaFact]
    public async Task StateProjection_DisplaysDeviceProvenanceSyncStateAndConflict()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1014";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);

        Assert.Contains("بانتظار معرّف الخادم", viewModel.IdentityText, StringComparison.Ordinal);
        Assert.Equal("الإجراء في قائمة الإرسال إلى الخادم", viewModel.SyncText);
        Assert.Contains("synthetic-device", viewModel.ProvenanceText, StringComparison.Ordinal);
        Assert.Contains("لا توجد مراجع معلّقة", viewModel.ReferenceText, StringComparison.Ordinal);

        harness.MarkHeld(EntityTypes.Family, viewModel.Family.ClientUuid);
        await viewModel.RefreshStateCommand.ExecuteAsync(null);
        Assert.Equal("الإجراء معلّق حتى قرار المدير", viewModel.SyncText);

        harness.MarkConflict(EntityTypes.Family, viewModel.Family.ClientUuid);
        await viewModel.RefreshStateCommand.ExecuteAsync(null);
        Assert.Equal("يوجد تعارض يحتاج مراجعة المدير", viewModel.SyncText);
        Assert.Contains("تعارض", viewModel.StatusMessage, StringComparison.Ordinal);

        harness.PublishCanonical(EntityTypes.Family, viewModel.Family.ClientUuid, "9911");
        await viewModel.RefreshStateCommand.ExecuteAsync(null);
        Assert.Contains("مرتبط بمعرّف الخادم", viewModel.IdentityText, StringComparison.Ordinal);
    }

    [StaFact]
    public async Task ReadOnlyAccount_CannotSaveSearchOrStageAndNoWriteReachesIpc()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(
            store,
            LocalPermissions.Read,
            LocalPermissions.Query,
            LocalPermissions.WriteAudit);
        RegistrationViewModel viewModel = harness.CreateViewModel();

        Assert.False(viewModel.CanSave);
        Assert.False(viewModel.CanSearch);
        Assert.False(viewModel.SaveRecordCommand.CanExecute(null));
        Assert.False(viewModel.SearchCommand.CanExecute(null));
        Assert.False(viewModel.DeleteRecordCommand.CanExecute(null));
        Assert.False(viewModel.AddAttachmentCommand.CanExecute(null));
        viewModel.NewRecordCommand.Execute(null);
        Assert.Contains("لا يملك صلاحية", viewModel.StatusMessage, StringComparison.Ordinal);
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => harness.Service.SaveFamilyAsync(new FamilyRecord
        {
            ClientUuid = Guid.NewGuid(),
            FileIdNumber = "F-1015",
            FirstName = NameMarker,
            FamilyName = "SyntheticFamily"
        }));
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => harness.Service.SearchFamiliesAsync("F", 10));

        Assert.DoesNotContain(RepositoryCommands.Save, harness.Host.Commands, StringComparer.Ordinal);
        Assert.DoesNotContain(RepositoryCommands.Search, harness.Host.Commands, StringComparer.Ordinal);
        Assert.DoesNotContain(RepositoryCommands.StageAttachment, harness.Host.Commands, StringComparer.Ordinal);
        Assert.Empty(store.Rows);
    }

    [StaFact]
    public async Task AnyRegistrationRead_AfterLocalLogout_IsDenied()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1016";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        RegistrationService service = harness.Service;
        await harness.Client.LogoutAsync();

        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => service.SearchFamiliesAsync("F", 10));
        await Assert.ThrowsAsync<UnauthorizedAccessException>(() => service.SaveFamilyAsync(new FamilyRecord
        {
            ClientUuid = Guid.NewGuid(),
            FileIdNumber = "F-1017",
            FirstName = NameMarker,
            FamilyName = "SyntheticFamily"
        }));

        Assert.Single(store.RowsOf(EntityTypes.Family));
        Assert.Equal("F-1016", store.RowsOf(EntityTypes.Family).Single().Payload["file_id_number"]!.GetValue<string>());
    }

    [StaFact]
    public async Task Audit_And_Logs_ContainOnlyIdentifiersTypesAndStates()
    {
        using RegistrationDeviceStore store = new();
        using SyntheticTempDirectory temp = new();
        string logPath = temp.GetPath("registration.log");
        await using (RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, new AppLogger(logPath), WritePermissions))
        {
            RegistrationViewModel viewModel = harness.CreateViewModel();
            viewModel.Family.FileIdNumber = DocumentMarker;
            viewModel.Family.FirstName = NameMarker;
            viewModel.Family.FamilyName = "SyntheticFamily";
            viewModel.Family.PhoneNumber = PhoneMarker;
            viewModel.Family.CurrentAddress = AddressMarker;
            await viewModel.SaveRecordCommand.ExecuteAsync(null);
            harness.PickFile(harness.WriteSyntheticSourceFile("attachment-pii", "bytes"));
            await viewModel.AddAttachmentCommand.ExecuteAsync(null);

            RecordingAuditService recorder = new();
            RegistrationService audited = new(
                new RegistrationRepository(harness.Client),
                harness.Authentication,
                recorder,
                NullAppLogger.Instance);
            await audited.SearchFamiliesAsync(DocumentMarker, 10);
            await audited.SaveFamilyAsync(new FamilyRecord
            {
                ClientUuid = viewModel.Family.ClientUuid,
                FileIdNumber = DocumentMarker,
                FirstName = NameMarker,
                FamilyName = "SyntheticFamily",
                PhoneNumber = PhoneMarker,
                CurrentAddress = AddressMarker
            });

            string serializedAudits = string.Join(Environment.NewLine, harness.AuditRequests.Select(a => JsonSerializer.Serialize(a)));
            Assert.NotEmpty(harness.AuditRequests);
            Assert.False(serializedAudits.Contains(NameMarker, StringComparison.Ordinal));
            Assert.False(serializedAudits.Contains(PhoneMarker, StringComparison.Ordinal));
            Assert.False(serializedAudits.Contains(AddressMarker, StringComparison.Ordinal));
            Assert.False(serializedAudits.Contains(DocumentMarker, StringComparison.Ordinal));
            Assert.All(harness.AuditRequests, audit => Assert.Equal(64, audit.PayloadSha256.Length));

            string summaries = string.Join(Environment.NewLine, recorder.Payloads);
            Assert.Contains(EntityTypes.Family, summaries, StringComparison.Ordinal);
            Assert.False(summaries.Contains(NameMarker, StringComparison.Ordinal));
            Assert.False(summaries.Contains(PhoneMarker, StringComparison.Ordinal));
            Assert.False(summaries.Contains(AddressMarker, StringComparison.Ordinal));
            Assert.False(summaries.Contains(DocumentMarker, StringComparison.Ordinal));
        }

        string[] logLines = await File.ReadAllLinesAsync(logPath);
        Assert.NotEmpty(logLines);
        Assert.All(logLines, line => JsonObjectAssert.HasOnlyProperties(line, "timestampUtc", "eventName"));
        string logText = string.Join(Environment.NewLine, logLines);
        Assert.False(logText.Contains(NameMarker, StringComparison.Ordinal));
        Assert.False(logText.Contains(PhoneMarker, StringComparison.Ordinal));
        Assert.False(logText.Contains(AddressMarker, StringComparison.Ordinal));
        Assert.False(logText.Contains(DocumentMarker, StringComparison.Ordinal));
    }

    [StaFact]
    public async Task AttachmentRejectedByService_IsReportedWithoutWritingDescriptor()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1018";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        harness.PickFile(harness.WriteSyntheticSourceFile("attachment-oversized", new string('x', 4096)));
        harness.FailNextStage = "attachment_size_unsupported";

        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        Assert.Equal("حجم الملف يتجاوز الحد المسموح للمرفقات على الجهاز.", viewModel.StatusMessage);
        Assert.Empty(store.RowsOf(EntityTypes.Attachment));
    }

    [StaFact]
    public async Task MissingSourceFile_IsRejectedBeforeAnyIpcAttachmentCommand()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel viewModel = harness.CreateViewModel();
        viewModel.Family.FileIdNumber = "F-1019";
        viewModel.Family.FirstName = NameMarker;
        viewModel.Family.FamilyName = "SyntheticFamily";
        await viewModel.SaveRecordCommand.ExecuteAsync(null);
        string path = harness.WriteSyntheticSourceFile("attachment-gone", "bytes");
        File.Delete(path);
        harness.PickFile(path);

        await viewModel.AddAttachmentCommand.ExecuteAsync(null);

        Assert.Equal("الملف المختار لم يعد موجودًا على الجهاز.", viewModel.StatusMessage);
        Assert.DoesNotContain(RepositoryCommands.StageAttachment, harness.Host.Commands, StringComparer.Ordinal);
    }

    [StaFact]
    public async Task NavigateToRegistrationCommand_SelectsSectionAndLoadsFromDeviceStore()
    {
        using RegistrationDeviceStore store = new();
        await using RegistrationHarness harness = await RegistrationHarness.CreateAsync(store, WritePermissions);
        RegistrationViewModel registration = harness.CreateViewModel();
        registration.Family.FileIdNumber = "F-1020";
        registration.Family.FirstName = NameMarker;
        registration.Family.FamilyName = "SyntheticFamily";
        await registration.SaveRecordCommand.ExecuteAsync(null);
        harness.Host.Commands.Clear();

        MainViewModel main = new(
            new FakeDesktopIpcClient(),
            new ConnectionSettingsViewModel(
                new ConnectionSettingsService(harness.Client, harness.Authentication),
                harness.Authentication,
                new BackupClient(harness.Client, NullAppLogger.Instance),
                new RestoreClient(harness.Client, NullAppLogger.Instance)),
            new ConflictReviewViewModel(new ConflictReviewClient(harness.Client, harness.Authentication, NullAppLogger.Instance)),
            registration,
            new SponsorshipViewModel(new SponsorshipService(new SponsorshipRepository(harness.Client), harness.Authentication,
                new AuditService(harness.Client), NullAppLogger.Instance)),
            new AidExpenseViewModel(new AidExpenseService(new AidExpenseRepository(harness.Client), harness.Authentication,
                new AuditService(harness.Client), NullAppLogger.Instance)),
            new VoucherViewModel(new VoucherService(new VoucherRepository(harness.Client, new QrCodeService()), new QrCodeService(),
                harness.Authentication, new AuditService(harness.Client), NullAppLogger.Instance), new QrCodeService()));

        await main.NavigateToRegistrationCommand.ExecuteAsync(null);

        Assert.Equal(AppSection.Registration, main.SelectedSection);
        Assert.True(main.IsRegistrationSelected);
        Assert.Same(registration, main.Registration);
        Assert.Contains(RepositoryCommands.Search, harness.Host.Commands, StringComparer.Ordinal);
        Assert.Single(registration.FamilyResults);
    }

    [Fact]
    public void RegistrationSource_StaticInspection_KeepsDeviceTruthBehindTheIpcSeam()
    {
        string desktopDirectory = Path.GetFullPath(Path.Combine(FindProjectDirectory(), "..", "..", "src", "Alhayah.Desktop"));
        string[] registrationFiles =
        [
            Path.Combine(desktopDirectory, "Repositories", "RegistrationRepository.cs"),
            Path.Combine(desktopDirectory, "Services", "RegistrationService.cs"),
            Path.Combine(desktopDirectory, "ViewModels", "RegistrationViewModel.cs"),
            Path.Combine(desktopDirectory, "ViewModels", "RegistrationEditors.cs"),
            Path.Combine(desktopDirectory, "Models", "RegistrationModels.cs"),
            Path.Combine(desktopDirectory, "Views", "RegistrationView.xaml"),
            Path.Combine(desktopDirectory, "Views", "RegistrationView.xaml.cs")
        ];
        foreach (string file in registrationFiles)
        {
            Assert.True(File.Exists(file), $"Missing registration file: {file}");
        }

        string combined = string.Join(Environment.NewLine, registrationFiles.Select(File.ReadAllText));
        string inspectable = string.Join(
            Environment.NewLine,
            combined.Split('\n').Where(line => !line.Contains("schemas.microsoft.com", StringComparison.Ordinal)));
        string[] forbidden =
        [
            "Microsoft.Data.Sqlite",
            "SqliteConnection",
            "Microsoft.EntityFrameworkCore",
            "LocalStoreDbContext",
            "System.Net.Http",
            "HttpClient",
            "Alhayah.LocalData",
            "Alhayah.SyncService",
            "LaravelSyncConnector",
            "LocalServer",
            "DbContext",
            "http://",
            "https://"
        ];
        foreach (string token in forbidden)
        {
            Assert.DoesNotContain(token, inspectable, StringComparison.OrdinalIgnoreCase);
        }

        string ipcClientSource = File.ReadAllText(Path.Combine(desktopDirectory, "Services", "SyncServiceClient.cs"));
        Assert.Contains("ISyncServiceClient", combined, StringComparison.Ordinal);
        Assert.Contains("RepositoryCommands", ipcClientSource, StringComparison.Ordinal);
        Assert.Contains("FlowDirection=\"RightToLeft\"", combined, StringComparison.Ordinal);
    }

    [Fact]
    public void TestSource_StaticInspection_UsesNoSqliteEfOrHttpTypes()
    {
        string fullSource = File.ReadAllText(Path.Combine(FindProjectDirectory(), "RegistrationTests.cs"));
        int inspectionMarker = fullSource.IndexOf("public void RegistrationSource_StaticInspection_KeepsDeviceTruthBehindTheIpcSeam()", StringComparison.Ordinal);
        Assert.True(inspectionMarker > 0);
        string source = fullSource[..inspectionMarker];
        string[] forbidden =
        [
            "Microsoft.Data.Sqlite",
            "SqliteConnection",
            "Microsoft.EntityFrameworkCore",
            "System.Net.Http",
            "HttpClient",
            "Alhayah.LocalData",
            "Alhayah.SyncService",
            "TcpListener",
            "HttpListener"
        ];
        foreach (string token in forbidden)
        {
            Assert.DoesNotContain(token, source, StringComparison.OrdinalIgnoreCase);
        }
    }

    [Fact]
    public void RegistrationIpcContractNames_AreStable()
    {
        Assert.Equal("repository.attachment.stage", RepositoryCommands.StageAttachment);
        Assert.Equal("repository.attachment.list", RepositoryCommands.ListAttachments);
        Assert.Equal("repository.attachment.open", RepositoryCommands.OpenAttachment);
        Assert.Equal("repository.attachment.release", RepositoryCommands.ReleaseAttachment);
        Assert.Equal("repository.entity.state", RepositoryCommands.EntityState);
    }

    private static string FindProjectDirectory()
    {
        DirectoryInfo? directory = new(AppContext.BaseDirectory);
        while (directory is not null)
        {
            if (File.Exists(Path.Combine(directory.FullName, "Alhayah.Desktop.Tests.csproj")))
            {
                return directory.FullName;
            }

            directory = directory.Parent;
        }

        throw new DirectoryNotFoundException("The Desktop test project directory was not found.");
    }

    private sealed class RecordingAuditService : IAuditService
    {
        public List<string> Payloads { get; } = [];

        public Task RecordAsync(AuditEventContext context, string payloadJson, CancellationToken cancellationToken = default)
        {
            ArgumentNullException.ThrowIfNull(context);
            Payloads.Add(payloadJson);
            return Task.CompletedTask;
        }
    }
}

internal sealed class StoredRow
{
    public required string EntityType { get; init; }

    public required Guid ClientUuid { get; init; }

    public required string SourceId { get; init; }

    public required string DeviceId { get; init; }

    public JsonObject Payload { get; set; } = [];

    public string SearchText { get; set; } = string.Empty;

    public string RowVersion { get; set; } = "rv-1";

    public string? CanonicalId { get; set; }

    public string SyncState { get; set; } = SyncStateCodes.Queued;

    public DateTimeOffset CreatedAtUtc { get; set; }

    public DateTimeOffset UpdatedAtUtc { get; set; }

    public DateTimeOffset? DeletedAtUtc { get; set; }

    public List<EntityReference> References { get; set; } = [];
}

internal sealed class RegistrationDeviceStore : IDisposable
{
    private long _sequence;

    public Dictionary<string, StoredRow> Rows { get; } = new(StringComparer.Ordinal);

    public string Key(string entityType, Guid clientUuid) => $"{entityType}|{clientUuid:N}";

    public StoredRow? Find(string entityType, Guid clientUuid) =>
        Rows.TryGetValue(Key(entityType, clientUuid), out StoredRow? row) ? row : null;

    public StoredRow Require(string entityType, Guid clientUuid) =>
        Find(entityType, clientUuid) ?? throw new InvalidOperationException($"Synthetic row {entityType}/{clientUuid} is absent.");

    public StoredRow Add(StoredRow row)
    {
        DateTimeOffset stamp = DateTimeOffset.Parse("2026-11-29T08:00:00Z").AddSeconds(Interlocked.Increment(ref _sequence));
        row.CreatedAtUtc = stamp;
        row.UpdatedAtUtc = stamp;
        Rows[Key(row.EntityType, row.ClientUuid)] = row;
        return row;
    }

    public IReadOnlyList<StoredRow> RowsOf(string entityType) =>
        [.. Rows.Values.Where(row => row.EntityType == entityType).OrderBy(row => row.CreatedAtUtc)];

    public void Dispose() => Rows.Clear();
}

/// <summary>
/// Synthetic device truth reached only through the Desktop IPC client. It replays the contract shapes the
/// sync service uses so registration can be proven without SQLite, EF Core, or any network call.
/// </summary>
internal sealed class RegistrationHarness : IAsyncDisposable
{
    private readonly RegistrationDeviceStore _store;
    private readonly string _tempRoot;
    private string? _pickedPath;
    private int _openCounter;

    private RegistrationHarness(
        RegistrationDeviceStore store,
        FakeSyncServiceHost host,
        SyncServiceClient client,
        LocalAuthService authentication)
    {
        _store = store;
        _tempRoot = Path.Combine(Path.GetTempPath(), $"alhayah-registration-{Guid.NewGuid():N}");
        Directory.CreateDirectory(_tempRoot);
        Host = host;
        Client = client;
        Authentication = authentication;
    }

    public FakeSyncServiceHost Host { get; }

    public SyncServiceClient Client { get; }

    public LocalAuthService Authentication { get; }

    public List<SaveEntityRequest> Saves { get; } = [];

    public List<StageAttachmentRequest> Stages { get; } = [];

    public List<AuditEventRequest> AuditRequests { get; } = [];

    public string? FailNextSave { get; set; }

    public string? FailNextStage { get; set; }

    public string? LastReleasedPath { get; private set; }

    public static async Task<RegistrationHarness> CreateAsync(
        RegistrationDeviceStore store,
        params string[] permissions) =>
        await CreateAsync(store, NullAppLogger.Instance, permissions);

    public static async Task<RegistrationHarness> CreateAsync(
        RegistrationDeviceStore store,
        IAppLogger logger,
        string[] permissions)
    {
        FakeSyncServiceHost host = new() { EnforcePermissions = true };
        SyncServiceClient client = IpcTestData.CreateClient(host);
        LocalAuthService authentication = new(client);
        RegistrationHarness harness = new(store, host, client, authentication);
        harness.Logger = logger;
        harness.InstallHandler(permissions);
        await authentication.LoginAsync(IpcTestData.NewLoginRequest());
        host.Commands.Clear();
        return harness;
    }

    public IAppLogger Logger { get; private set; } = NullAppLogger.Instance;

    public RegistrationService Service => new(
        new RegistrationRepository(Client),
        Authentication,
        new AuditService(Client),
        Logger);

    public RegistrationViewModel CreateViewModel() => new(Service, () => _pickedPath);

    public void PickFile(string path) => _pickedPath = path;

    public string WriteSyntheticSourceFile(string name, string content)
    {
        string path = Path.Combine(_tempRoot, $"{name}-{Guid.NewGuid():N}.dat");
        File.WriteAllText(path, content);
        return path;
    }

    public void PublishCanonical(string entityType, Guid clientUuid, string canonicalId)
    {
        StoredRow row = _store.Require(entityType, clientUuid);
        row.CanonicalId = canonicalId;
        row.SyncState = SyncStateCodes.Sent;
        foreach (StoredRow dependent in _store.Rows.Values)
        {
            dependent.References = [.. dependent.References.Select(reference =>
                reference.TargetClientUuid == clientUuid && reference.TargetCanonicalId is null
                    ? reference with { TargetCanonicalId = canonicalId }
                    : reference)];
        }
    }

    public void MarkHeld(string entityType, Guid clientUuid) =>
        _store.Require(entityType, clientUuid).SyncState = SyncStateCodes.Held;

    public void MarkConflict(string entityType, Guid clientUuid) =>
        _store.Require(entityType, clientUuid).SyncState = SyncStateCodes.Conflict;

    public void MarkAttachmentsSent(Guid ownerClientUuid)
    {
        foreach (StoredRow attachment in _store
                     .RowsOf(EntityTypes.Attachment)
                     .Where(row => row.References.Any(reference => reference.TargetClientUuid == ownerClientUuid)))
        {
            attachment.CanonicalId ??= $"att-{attachment.ClientUuid:N}";
            attachment.SyncState = SyncStateCodes.Sent;
            attachment.Payload["canonicalAttachmentId"] = attachment.CanonicalId;
        }
    }

    public void SimulateRemoteRename(string entityType, Guid clientUuid, string newName)
    {
        StoredRow row = _store.Require(entityType, clientUuid);
        row.Payload["data_first_name"] = newName;
        row.RowVersion = $"{row.RowVersion}-remote";
        row.UpdatedAtUtc = DateTimeOffset.Parse("2026-11-29T09:00:00Z");
    }

    private void InstallHandler(string[] permissions)
    {
        Host.Handler = (request, _) => Task.FromResult(request.Command switch
        {
            SyncServiceCommands.Login => Host.Ok(request, IpcTestData.NewSession(permissions)),
            SyncServiceCommands.Logout => Host.Ok(request, new AcknowledgedResponse { Acknowledged = true }),
            SyncServiceCommands.WriteAudit => WriteAudit(request),
            RepositoryCommands.Read => Read(request),
            RepositoryCommands.Search => Search(request),
            RepositoryCommands.Query => Query(request),
            RepositoryCommands.Save => Save(request),
            RepositoryCommands.StageAttachment => Stage(request),
            RepositoryCommands.ListAttachments => ListAttachments(request),
            RepositoryCommands.OpenAttachment => Open(request),
            RepositoryCommands.ReleaseAttachment => Release(request),
            RepositoryCommands.EntityState => State(request),
            _ => Host.Error(request, "unknown_command")
        });
    }

    private SyncServiceResponse WriteAudit(SyncServiceRequest request)
    {
        AuditEventRequest audit = request.Payload.Deserialize<AuditEventRequest>() ?? throw new InvalidDataException();
        AuditRequests.Add(audit);
        return Host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
    }

    private SyncServiceResponse Read(SyncServiceRequest request)
    {
        ReadEntityRequest read = request.Payload.Deserialize<ReadEntityRequest>() ?? throw new InvalidDataException();
        StoredRow? row = _store.Find(read.EntityType, read.ClientUuid);
        return Host.Ok(request, new ReadEntityResponse { Entity = row is null ? null : Project(row) });
    }

    private SyncServiceResponse Search(SyncServiceRequest request)
    {
        SearchEntitiesRequest search = request.Payload.Deserialize<SearchEntitiesRequest>() ?? throw new InvalidDataException();
        IReadOnlyList<RepositoryEntity> items = [.. _store
            .RowsOf(search.EntityType)
            .Where(row => string.IsNullOrEmpty(search.Query) ||
                row.SearchText.Contains(search.Query, StringComparison.OrdinalIgnoreCase) ||
                (row.CanonicalId?.Contains(search.Query, StringComparison.OrdinalIgnoreCase) ?? false))
            .Take(search.Limit)
            .Select(Project)];
        return Host.Ok(request, new EntityListResponse { Items = items, TotalCount = items.Count });
    }

    private SyncServiceResponse Query(SyncServiceRequest request)
    {
        QueryEntitiesRequest query = request.Payload.Deserialize<QueryEntitiesRequest>() ?? throw new InvalidDataException();
        IReadOnlyList<RepositoryEntity> items = [.. _store
            .RowsOf(query.EntityType)
            .Where(row => query.IncludeDeleted || row.DeletedAtUtc is null)
            .Skip(query.Skip)
            .Take(query.Take)
            .Select(Project)];
        return Host.Ok(request, new EntityListResponse { Items = items, TotalCount = items.Count });
    }

    private SyncServiceResponse Save(SyncServiceRequest request)
    {
        SaveEntityRequest save = request.Payload.Deserialize<SaveEntityRequest>() ?? throw new InvalidDataException();
        Saves.Add(save);
        if (FailNextSave is string failure)
        {
            FailNextSave = null;
            return Host.Error(request, failure);
        }

        Guid clientUuid = save.Envelope.Entity.ClientUuid;
        string entityType = save.Envelope.Entity.EntityType;
        StoredRow? existing = _store.Find(entityType, clientUuid);
        if (save.Envelope.OperationType == SyncOperationType.Create)
        {
            if (existing is not null)
            {
                return Host.Error(request, "operation_rejected");
            }

            StoredRow created = _store.Add(new StoredRow
            {
                EntityType = entityType,
                ClientUuid = clientUuid,
                SourceId = save.Envelope.SourceId.Value,
                DeviceId = save.Envelope.DeviceId,
                Payload = JsonNode.Parse(save.PayloadJson ?? "{}")?.AsObject() ?? [],
                SearchText = save.SearchText ?? string.Empty,
                References = [.. save.Envelope.Entity.References]
            });
            return Host.Ok(request, new SaveEntityResponse { Entity = Project(created) });
        }

        if (existing is null)
        {
            return Host.Error(request, "not_found");
        }

        if (!string.Equals(existing.RowVersion, save.Envelope.RowVersion, StringComparison.Ordinal))
        {
            return Host.Error(request, "version_mismatch");
        }

        if (save.Envelope.OperationType == SyncOperationType.Delete)
        {
            existing.DeletedAtUtc = DateTimeOffset.Parse("2026-11-29T08:45:00Z");
            existing.UpdatedAtUtc = existing.DeletedAtUtc.Value;
        }
        else
        {
            foreach (FieldPatch patch in save.Envelope.Patches)
            {
                existing.Payload[patch.FieldName] = patch.LocalValue is JsonElement value
                    ? JsonNode.Parse(value.GetRawText())
                    : null;
            }

            existing.UpdatedAtUtc = DateTimeOffset.Parse("2026-11-29T08:30:00Z");
            existing.References = [.. save.Envelope.Entity.References];
        }

        existing.RowVersion = $"rv-{existing.RowVersion.Length + 1}";
        existing.SyncState = SyncStateCodes.Queued;
        return Host.Ok(request, new SaveEntityResponse { Entity = Project(existing) });
    }

    private SyncServiceResponse Stage(SyncServiceRequest request)
    {
        StageAttachmentRequest stage = request.Payload.Deserialize<StageAttachmentRequest>() ?? throw new InvalidDataException();
        Stages.Add(stage);
        if (FailNextStage is string stageFailure)
        {
            FailNextStage = null;
            return Host.Error(request, stageFailure);
        }

        StoredRow? owner = _store.Find(stage.EntityType, stage.OwnerClientUuid);
        if (owner is null)
        {
            return Host.Error(request, "owner_not_found");
        }

        if (owner.DeletedAtUtc is not null)
        {
            return Host.Error(request, "owner_deleted");
        }

        if (!File.Exists(stage.LocalSourcePath))
        {
            return Host.Error(request, "source_missing");
        }

        StoredRow? replay = _store.Find(EntityTypes.Attachment, stage.AttachmentClientUuid);
        if (replay is not null)
        {
            return Host.Ok(request, new StageAttachmentResponse
            {
                Entity = Project(replay),
                SyncState = replay.SyncState,
                ReusedExistingContent = true
            });
        }

        StoredRow attachment = _store.Add(new StoredRow
        {
            EntityType = EntityTypes.Attachment,
            ClientUuid = stage.AttachmentClientUuid,
            SourceId = stage.SourceId,
            DeviceId = "synthetic-device",
            SearchText = stage.OriginalFileName,
            Payload = new JsonObject
            {
                ["attachmentUuid"] = stage.AttachmentClientUuid.ToString("N"),
                ["entityType"] = stage.EntityType,
                ["clientUuid"] = stage.OwnerClientUuid.ToString("N"),
                ["attachmentReferenceKind"] = stage.AttachmentReferenceKind,
                ["originalFileName"] = stage.OriginalFileName,
                ["mimeType"] = stage.MimeType,
                ["fileSize"] = new FileInfo(stage.LocalSourcePath).Length,
                ["sha256"] = new string('a', 64),
                ["storageName"] = $"{stage.AttachmentClientUuid:N}.bin",
                ["deviceId"] = "synthetic-device",
                ["stagedAtUtc"] = "2026-11-29T08:00:00+00:00",
                ["sourceId"] = stage.SourceId
            },
            References =
            [
                new EntityReference
                {
                    FieldName = stage.AttachmentReferenceKind == "data" ? "file_id_number" : "person_identity_number",
                    TargetEntityType = stage.EntityType,
                    TargetClientUuid = stage.OwnerClientUuid,
                    TargetCanonicalId = owner.CanonicalId,
                    Kind = EntityReferenceKind.Attachment
                }
            ]
        });
        return Host.Ok(request, new StageAttachmentResponse
        {
            Entity = Project(attachment),
            SyncState = attachment.SyncState,
            ReusedExistingContent = false
        });
    }

    private SyncServiceResponse ListAttachments(SyncServiceRequest request)
    {
        ListAttachmentsRequest list = request.Payload.Deserialize<ListAttachmentsRequest>() ?? throw new InvalidDataException();
        IReadOnlyList<RepositoryEntity> items = [.. _store
            .RowsOf(EntityTypes.Attachment)
            .Where(row => row.References.Any(reference => reference.TargetClientUuid == list.OwnerClientUuid))
            .Select(Project)];
        return Host.Ok(request, new EntityListResponse { Items = items, TotalCount = items.Count });
    }

    private SyncServiceResponse Open(SyncServiceRequest request)
    {
        OpenAttachmentRequest open = request.Payload.Deserialize<OpenAttachmentRequest>() ?? throw new InvalidDataException();
        StoredRow row = _store.Require(EntityTypes.Attachment, open.AttachmentClientUuid);
        string path = Path.Combine(_tempRoot, $"view-{Interlocked.Increment(ref _openCounter)}.view");
        File.WriteAllText(path, "synthetic-decrypted-view");
        return Host.Ok(request, new OpenAttachmentResponse
        {
            StagedPath = path,
            OriginalFileName = row.Payload["originalFileName"]!.GetValue<string>(),
            MimeType = row.Payload["mimeType"]!.GetValue<string>(),
            FileSize = row.Payload["fileSize"]!.GetValue<long>()
        });
    }

    private SyncServiceResponse Release(SyncServiceRequest request)
    {
        ReleaseAttachmentRequest release = request.Payload.Deserialize<ReleaseAttachmentRequest>() ?? throw new InvalidDataException();
        LastReleasedPath = release.StagedPath;
        if (File.Exists(release.StagedPath))
        {
            File.Delete(release.StagedPath);
        }

        return Host.Ok(request, new AcknowledgedResponse { Acknowledged = true });
    }

    private SyncServiceResponse State(SyncServiceRequest request)
    {
        EntityStateRequest query = request.Payload.Deserialize<EntityStateRequest>() ?? throw new InvalidDataException();
        StoredRow? row = _store.Find(query.EntityType, query.ClientUuid);
        if (row is null)
        {
            return Host.Ok(request, new EntityStateResponse
            {
                ClientUuid = query.ClientUuid,
                IdentityState = IdentityStateCodes.Unknown,
                SyncState = SyncStateCodes.NotFound,
                References = [],
                Attachments = new AttachmentSummary()
            });
        }

        IReadOnlyList<EntityStateReference> references = [.. row.References.Select(reference => new EntityStateReference
        {
            FieldName = reference.FieldName,
            TargetEntityType = reference.TargetEntityType,
            TargetClientUuid = reference.TargetClientUuid,
            TargetCanonicalId = reference.TargetCanonicalId,
            Kind = reference.Kind.ToString(),
            State = ReferenceState(reference)
        })];
        StoredRow[] attachments = [.. _store
            .RowsOf(EntityTypes.Attachment)
            .Where(attachment => attachment.References.Any(reference => reference.TargetClientUuid == row.ClientUuid))];
        return Host.Ok(request, new EntityStateResponse
        {
            ClientUuid = row.ClientUuid,
            CanonicalId = row.CanonicalId,
            IdentityState = row.CanonicalId is null ? IdentityStateCodes.PendingReference : IdentityStateCodes.Ready,
            SyncState = row.SyncState,
            HasConflict = row.SyncState == SyncStateCodes.Conflict,
            ConflictClass = row.SyncState == SyncStateCodes.Conflict ? "delete_vs_update" : null,
            References = references,
            Attachments = new AttachmentSummary
            {
                Total = attachments.Length,
                Sent = attachments.Count(item => item.SyncState == SyncStateCodes.Sent),
                Queued = attachments.Count(item => item.SyncState == SyncStateCodes.Queued),
                Held = attachments.Count(item => item.SyncState == SyncStateCodes.Held),
                AwaitingOwnerCanonicalId = attachments.Count(item => item.CanonicalId is null)
            },
            Provenance = new EntityStateProvenance
            {
                SourceId = row.SourceId,
                DeviceId = row.DeviceId,
                CreatedAtUtc = row.CreatedAtUtc,
                UpdatedAtUtc = row.UpdatedAtUtc,
                DeletedAtUtc = row.DeletedAtUtc
            }
        });
    }

    private string ReferenceState(EntityReference reference)
    {
        if (reference.TargetCanonicalId is not null)
        {
            return IdentityStateCodes.Ready;
        }

        StoredRow? target = reference.TargetClientUuid is Guid targetUuid
            ? _store.Find(reference.TargetEntityType, targetUuid)
            : null;
        return target?.DeletedAtUtc is not null ? IdentityStateCodes.BlockedDeleted : IdentityStateCodes.PendingReference;
    }

    private static RepositoryEntity Project(StoredRow row) => new()
    {
        ClientUuid = row.ClientUuid,
        SourceId = row.SourceId,
        EntityType = row.EntityType,
        CanonicalId = row.CanonicalId,
        PayloadJson = row.Payload.ToJsonString(),
        BaseVersion = "1",
        RowVersion = row.RowVersion,
        CreatedAtUtc = row.CreatedAtUtc,
        UpdatedAtUtc = row.UpdatedAtUtc,
        DeletedAtUtc = row.DeletedAtUtc
    };

    public async ValueTask DisposeAsync()
    {
        await Task.CompletedTask;
        try
        {
            Directory.Delete(_tempRoot, recursive: true);
        }
        catch (IOException)
        {
        }
    }
}
