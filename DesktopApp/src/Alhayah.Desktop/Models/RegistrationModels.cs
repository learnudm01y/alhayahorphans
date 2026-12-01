using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;

namespace Alhayah.Desktop.Models;

/// <summary>
/// Device-side view of one family/guardian file (laravel.data). Field names match the Laravel columns so
/// patches can be replayed without a second mapping layer.
/// </summary>
public sealed record FamilyRecord
{
    public required Guid ClientUuid { get; init; }

    public string? CanonicalId { get; init; }

    public string? RowVersion { get; init; }

    public string FileIdNumber { get; init; } = string.Empty;

    public string DataIdNumber { get; init; } = string.Empty;

    public string FirstName { get; init; } = string.Empty;

    public string FatherName { get; init; } = string.Empty;

    public string GrandFatherName { get; init; } = string.Empty;

    public string FamilyName { get; init; } = string.Empty;

    public string PhoneNumber { get; init; } = string.Empty;

    public string AltPhoneNumber { get; init; } = string.Empty;

    public string CurrentAddress { get; init; } = string.Empty;

    public string BirthDate { get; init; } = string.Empty;

    public int? Gender { get; init; }

    public int? NumberOfIndividuals { get; init; }

    public int? RequestStatus { get; init; } = 1;

    public bool IsDeleted { get; init; }

    public DateTimeOffset CreatedAtUtc { get; init; }

    public DateTimeOffset UpdatedAtUtc { get; init; }

    public string DisplayName =>
        string.Join(' ', new[] { FirstName, FatherName, GrandFatherName, FamilyName }.Where(part => !string.IsNullOrWhiteSpace(part)));
}

/// <summary>
/// Device-side view of one orphan/family member (laravel.re_people). The family link is kept as the
/// family ClientUuid so the record can be saved before any canonical identifier exists.
/// </summary>
public sealed record OrphanRecord
{
    public required Guid ClientUuid { get; init; }

    public string? CanonicalId { get; init; }

    public string? RowVersion { get; init; }

    public Guid FamilyClientUuid { get; init; }

    public string? FamilyFileNumber { get; init; }

    public string FirstName { get; init; } = string.Empty;

    public string SecondName { get; init; } = string.Empty;

    public string ThirdName { get; init; } = string.Empty;

    public string LastName { get; init; } = string.Empty;

    public string BirthDate { get; init; } = string.Empty;

    public int? Age { get; init; }

    public int? Gender { get; init; }

    public string BirthCertificateNumber { get; init; } = string.Empty;

    public int? SponsorshipStatus { get; init; } = 1;

    public int? HealthStatusId { get; init; }

    public int? GuaranteeTypeId { get; init; }

    public bool IsDeleted { get; init; }

    public DateTimeOffset CreatedAtUtc { get; init; }

    public DateTimeOffset UpdatedAtUtc { get; init; }

    public string DisplayName =>
        string.Join(' ', new[] { FirstName, SecondName, ThirdName, LastName }.Where(part => !string.IsNullOrWhiteSpace(part)));
}

public sealed record AttachmentRecord
{
    public required Guid ClientUuid { get; init; }

    public required Guid OwnerClientUuid { get; init; }

    public required string OwnerEntityType { get; init; }

    public required string ReferenceKind { get; init; }

    public string? CanonicalAttachmentId { get; init; }

    public required string FileName { get; init; }

    public required string MimeType { get; init; }

    public long FileSize { get; init; }

    public string Sha256 { get; init; } = string.Empty;

    public string StorageName { get; init; } = string.Empty;

    public bool ReusedExistingContent { get; init; }

    public string StagedAtUtc { get; init; } = string.Empty;

    public string OriginDeviceId { get; init; } = string.Empty;

    public string SyncState { get; init; } = SyncStateCodes.Queued;
}

public sealed record RecordReferenceState
{
    public required string FieldName { get; init; }

    public required string TargetEntityType { get; init; }

    public required string State { get; init; }

    public string? TargetCanonicalId { get; init; }
}

public sealed record AttachmentStateSummary
{
    public int Total { get; init; }

    public int Sent { get; init; }

    public int Queued { get; init; }

    public int Held { get; init; }

    public int AwaitingOwnerCanonicalId { get; init; }
}

/// <summary>
/// The committed device truth for one record: identity resolution, outbox state, conflict exposure and
/// attachment progress. Never inferred locally.
/// </summary>
public sealed record RecordState
{
    public required Guid ClientUuid { get; init; }

    public string? CanonicalId { get; init; }

    public required string IdentityState { get; init; }

    public required string SyncState { get; init; }

    public bool HasConflict { get; init; }

    public string? ConflictClass { get; init; }

    public IReadOnlyList<RecordReferenceState> References { get; init; } = [];

    public AttachmentStateSummary Attachments { get; init; } = new();

    public string OriginDeviceId { get; init; } = string.Empty;

    public string SourceId { get; init; } = string.Empty;

    public DateTimeOffset? CreatedAtUtc { get; init; }

    public DateTimeOffset? UpdatedAtUtc { get; init; }

    public DateTimeOffset? DeletedAtUtc { get; init; }
}

/// <summary>
/// A locally chosen file waiting to be encrypted into the device vault. The attachment client UUID is
/// supplied by the caller when a rejected stage is retried so the retry stays idempotent.
/// </summary>
public sealed record AttachmentDraft
{
    public Guid AttachmentClientUuid { get; init; } = Guid.Empty;

    public required Guid OwnerClientUuid { get; init; }

    public required string OwnerEntityType { get; init; }

    public required string ReferenceKind { get; init; }

    public required string LocalSourcePath { get; init; }

    public required string MimeType { get; init; }

    public long FileSize { get; init; }
}

/// <summary>
/// Honest result of one registration write: the record is only returned when the service confirmed the
/// local commit, and the message explains every non-committed outcome.
/// </summary>
public sealed record RegistrationResult<T>
{
    private RegistrationResult(bool saved, T? record, RecordState? state, string message, string? errorCode)
    {
        Saved = saved;
        Record = record;
        State = state;
        Message = message;
        ErrorCode = errorCode;
    }

    public bool Saved { get; }

    public T? Record { get; }

    public RecordState? State { get; }

    public string Message { get; }

    public string? ErrorCode { get; }

    public static RegistrationResult<T> Committed(T record, RecordState state, string message) =>
        new(true, record, state, message, state.HasConflict ? "conflict" : null);

    public static RegistrationResult<T> CommittedWithoutState(T record, string message) =>
        new(true, record, null, message, null);

    public static RegistrationResult<T> Rejected(string message, string? errorCode) =>
        new(false, default, null, message, errorCode);
}
