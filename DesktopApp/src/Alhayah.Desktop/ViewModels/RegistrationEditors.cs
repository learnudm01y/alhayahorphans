using System.Globalization;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;

namespace Alhayah.Desktop.ViewModels;

public sealed record RegistrationOption(int Key, string Label);

/// <summary>
/// Editable copy of one family/guardian file. The client UUID is assigned once and survives every
/// save, edit, and reopen so the device record never splits into two identities.
/// </summary>
public sealed class FamilyEditorViewModel : ViewModelBase
{
    private string _fileIdNumber = string.Empty;
    private string _dataIdNumber = string.Empty;
    private string _firstName = string.Empty;
    private string _fatherName = string.Empty;
    private string _grandFatherName = string.Empty;
    private string _familyName = string.Empty;
    private string _phoneNumber = string.Empty;
    private string _altPhoneNumber = string.Empty;
    private string _currentAddress = string.Empty;
    private string _birthDate = string.Empty;
    private string _genderText = string.Empty;
    private string _numberOfIndividuals = string.Empty;
    private string _requestStatus = string.Empty;

    public Guid ClientUuid { get; set; } = Guid.NewGuid();

    public string? CanonicalId { get; private set; }

    public string? RowVersion { get; private set; }

    public bool IsExisting { get; private set; }

    public string FileIdNumber
    {
        get => _fileIdNumber;
        set => SetProperty(ref _fileIdNumber, value);
    }

    public string DataIdNumber
    {
        get => _dataIdNumber;
        set => SetProperty(ref _dataIdNumber, value);
    }

    public string FirstName
    {
        get => _firstName;
        set => SetProperty(ref _firstName, value);
    }

    public string FatherName
    {
        get => _fatherName;
        set => SetProperty(ref _fatherName, value);
    }

    public string GrandFatherName
    {
        get => _grandFatherName;
        set => SetProperty(ref _grandFatherName, value);
    }

    public string FamilyName
    {
        get => _familyName;
        set => SetProperty(ref _familyName, value);
    }

    public string PhoneNumber
    {
        get => _phoneNumber;
        set => SetProperty(ref _phoneNumber, value);
    }

    public string AltPhoneNumber
    {
        get => _altPhoneNumber;
        set => SetProperty(ref _altPhoneNumber, value);
    }

    public string CurrentAddress
    {
        get => _currentAddress;
        set => SetProperty(ref _currentAddress, value);
    }

    public string BirthDate
    {
        get => _birthDate;
        set => SetProperty(ref _birthDate, value);
    }

    public string GenderText
    {
        get => _genderText;
        set => SetProperty(ref _genderText, value);
    }

    public string NumberOfIndividuals
    {
        get => _numberOfIndividuals;
        set => SetProperty(ref _numberOfIndividuals, value);
    }

    public string RequestStatus
    {
        get => _requestStatus;
        set => SetProperty(ref _requestStatus, value);
    }

    public string Title => IsExisting ? "تحرير ملف أسرة" : "ملف أسرة جديد";

    public FamilyRecord ToRecord() => new()
    {
        ClientUuid = ClientUuid,
        CanonicalId = CanonicalId,
        RowVersion = RowVersion,
        FileIdNumber = Clean(FileIdNumber),
        DataIdNumber = Clean(DataIdNumber),
        FirstName = Clean(FirstName),
        FatherName = Clean(FatherName),
        GrandFatherName = Clean(GrandFatherName),
        FamilyName = Clean(FamilyName),
        PhoneNumber = Clean(PhoneNumber),
        AltPhoneNumber = Clean(AltPhoneNumber),
        CurrentAddress = Clean(CurrentAddress),
        BirthDate = Clean(BirthDate),
        Gender = ParseOptionalNumber(GenderText),
        NumberOfIndividuals = ParseOptionalNumber(NumberOfIndividuals),
        RequestStatus = ParseOptionalNumber(RequestStatus) ?? 1
    };

    public void LoadFrom(FamilyRecord record)
    {
        ClientUuid = record.ClientUuid;
        CanonicalId = record.CanonicalId;
        RowVersion = record.RowVersion;
        IsExisting = true;
        FileIdNumber = record.FileIdNumber;
        DataIdNumber = record.DataIdNumber;
        FirstName = record.FirstName;
        FatherName = record.FatherName;
        GrandFatherName = record.GrandFatherName;
        FamilyName = record.FamilyName;
        PhoneNumber = record.PhoneNumber;
        AltPhoneNumber = record.AltPhoneNumber;
        CurrentAddress = record.CurrentAddress;
        BirthDate = record.BirthDate;
        GenderText = record.Gender?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        NumberOfIndividuals = record.NumberOfIndividuals?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        RequestStatus = record.RequestStatus?.ToString(CultureInfo.InvariantCulture) ?? "1";
        OnPropertyChanged(nameof(Title));
    }

    public void ApplyCommit(FamilyRecord saved)
    {
        ClientUuid = saved.ClientUuid;
        CanonicalId = saved.CanonicalId;
        RowVersion = saved.RowVersion;
        IsExisting = true;
        OnPropertyChanged(nameof(Title));
    }

    public void Reset()
    {
        ClientUuid = Guid.NewGuid();
        CanonicalId = null;
        RowVersion = null;
        IsExisting = false;
        FileIdNumber = DataIdNumber = FirstName = FatherName = GrandFatherName = FamilyName = string.Empty;
        PhoneNumber = AltPhoneNumber = CurrentAddress = BirthDate = string.Empty;
        GenderText = NumberOfIndividuals = RequestStatus = string.Empty;
        OnPropertyChanged(nameof(Title));
    }

    public string? Validate()
    {
        if (string.IsNullOrWhiteSpace(FileIdNumber))
        {
            return "رقم الملف مطلوب لحفظ ملف الأسرة.";
        }

        if (string.IsNullOrWhiteSpace(FirstName) || string.IsNullOrWhiteSpace(FamilyName))
        {
            return "اسم المعيل ولقب العائلة مطلوبان لحفظ ملف الأسرة.";
        }

        return null;
    }

    private static string Clean(string value) => value?.Trim() ?? string.Empty;

    private static int? ParseOptionalNumber(string value) =>
        int.TryParse(value?.Trim(), NumberStyles.Integer, CultureInfo.InvariantCulture, out int parsed) ? parsed : null;
}

/// <summary>
/// Editable copy of one orphan/member row. The family link is stored as the family client UUID so a
/// newly created family can receive members before the server assigns any canonical identifier.
/// </summary>
public sealed class OrphanEditorViewModel : ViewModelBase
{
    private Guid _familyClientUuid = Guid.Empty;
    private string _familyLabel = "لم تُحدَّد الأسرة";
    private string _firstName = string.Empty;
    private string _secondName = string.Empty;
    private string _thirdName = string.Empty;
    private string _lastName = string.Empty;
    private string _birthDate = string.Empty;
    private string _age = string.Empty;
    private string _genderText = string.Empty;
    private string _birthCertificateNumber = string.Empty;
    private string _sponsorshipStatus = string.Empty;
    private string _healthStatus = string.Empty;
    private string _guaranteeType = string.Empty;

    public Guid ClientUuid { get; set; } = Guid.NewGuid();

    public string? CanonicalId { get; private set; }

    public string? RowVersion { get; private set; }

    public bool IsExisting { get; private set; }

    public Guid FamilyClientUuid
    {
        get => _familyClientUuid;
        set
        {
            if (SetProperty(ref _familyClientUuid, value))
            {
                OnPropertyChanged(nameof(HasFamily));
            }
        }
    }

    public string FamilyLabel
    {
        get => _familyLabel;
        set => SetProperty(ref _familyLabel, value);
    }

    public bool HasFamily => FamilyClientUuid != Guid.Empty;

    public string FirstName
    {
        get => _firstName;
        set => SetProperty(ref _firstName, value);
    }

    public string SecondName
    {
        get => _secondName;
        set => SetProperty(ref _secondName, value);
    }

    public string ThirdName
    {
        get => _thirdName;
        set => SetProperty(ref _thirdName, value);
    }

    public string LastName
    {
        get => _lastName;
        set => SetProperty(ref _lastName, value);
    }

    public string BirthDate
    {
        get => _birthDate;
        set => SetProperty(ref _birthDate, value);
    }

    public string Age
    {
        get => _age;
        set => SetProperty(ref _age, value);
    }

    public string GenderText
    {
        get => _genderText;
        set => SetProperty(ref _genderText, value);
    }

    public string BirthCertificateNumber
    {
        get => _birthCertificateNumber;
        set => SetProperty(ref _birthCertificateNumber, value);
    }

    public string SponsorshipStatus
    {
        get => _sponsorshipStatus;
        set => SetProperty(ref _sponsorshipStatus, value);
    }

    public string HealthStatus
    {
        get => _healthStatus;
        set => SetProperty(ref _healthStatus, value);
    }

    public string GuaranteeType
    {
        get => _guaranteeType;
        set => SetProperty(ref _guaranteeType, value);
    }

    public string Title => IsExisting ? "تحرير بيانات المكفول" : "مكفول جديد";

    public OrphanRecord ToRecord() => new()
    {
        ClientUuid = ClientUuid,
        CanonicalId = CanonicalId,
        RowVersion = RowVersion,
        FamilyClientUuid = FamilyClientUuid,
        FamilyFileNumber = FamilyLabel,
        FirstName = Clean(FirstName),
        SecondName = Clean(SecondName),
        ThirdName = Clean(ThirdName),
        LastName = Clean(LastName),
        BirthDate = Clean(BirthDate),
        Age = ParseOptionalNumber(Age),
        Gender = ParseOptionalNumber(GenderText),
        BirthCertificateNumber = Clean(BirthCertificateNumber),
        SponsorshipStatus = ParseOptionalNumber(SponsorshipStatus) ?? 1,
        HealthStatusId = ParseOptionalNumber(HealthStatus),
        GuaranteeTypeId = ParseOptionalNumber(GuaranteeType)
    };

    public void LoadFrom(OrphanRecord record)
    {
        ClientUuid = record.ClientUuid;
        CanonicalId = record.CanonicalId;
        RowVersion = record.RowVersion;
        IsExisting = true;
        FamilyClientUuid = record.FamilyClientUuid;
        FamilyLabel = string.IsNullOrWhiteSpace(record.FamilyFileNumber)
            ? record.FamilyClientUuid == Guid.Empty ? "لم تُحدَّد الأسرة" : "أسرة برقم تعريف محلي"
            : record.FamilyFileNumber;
        FirstName = record.FirstName;
        SecondName = record.SecondName;
        ThirdName = record.ThirdName;
        LastName = record.LastName;
        BirthDate = record.BirthDate;
        Age = record.Age?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        GenderText = record.Gender?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        BirthCertificateNumber = record.BirthCertificateNumber;
        SponsorshipStatus = record.SponsorshipStatus?.ToString(CultureInfo.InvariantCulture) ?? "1";
        HealthStatus = record.HealthStatusId?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        GuaranteeType = record.GuaranteeTypeId?.ToString(CultureInfo.InvariantCulture) ?? string.Empty;
        OnPropertyChanged(nameof(Title));
    }

    public void ApplyCommit(OrphanRecord saved)
    {
        ClientUuid = saved.ClientUuid;
        CanonicalId = saved.CanonicalId;
        RowVersion = saved.RowVersion;
        IsExisting = true;
        OnPropertyChanged(nameof(Title));
    }

    public void Reset()
    {
        ClientUuid = Guid.NewGuid();
        CanonicalId = null;
        RowVersion = null;
        IsExisting = false;
        FamilyClientUuid = Guid.Empty;
        FamilyLabel = "لم تُحدَّد الأسرة";
        FirstName = SecondName = ThirdName = LastName = string.Empty;
        BirthDate = Age = GenderText = BirthCertificateNumber = string.Empty;
        SponsorshipStatus = HealthStatus = GuaranteeType = string.Empty;
        OnPropertyChanged(nameof(Title));
    }

    public string? Validate()
    {
        if (string.IsNullOrWhiteSpace(FirstName) || string.IsNullOrWhiteSpace(LastName))
        {
            return "اسم المكفول ولقبه مطلوبان للحفظ.";
        }

        if (FamilyClientUuid == Guid.Empty)
        {
            return "اختر ملف الأسرة قبل حفظ بيانات المكفول.";
        }

        return null;
    }

    private static string Clean(string value) => value?.Trim() ?? string.Empty;

    private static int? ParseOptionalNumber(string value) =>
        int.TryParse(value?.Trim(), NumberStyles.Integer, CultureInfo.InvariantCulture, out int parsed) ? parsed : null;
}

public sealed class AttachmentItemViewModel
{
    public required AttachmentRecord Attachment { get; init; }

    public string FileName => Attachment.FileName;

    public string MimeType => Attachment.MimeType;

    public string SizeText => FormatSize(Attachment.FileSize);

    public string SyncText => Attachment.SyncState switch
    {
        SyncStateCodes.Sent => "أرسلت إلى الخادم",
        SyncStateCodes.Held => "معلّقة حتى قرار المدير",
        SyncStateCodes.Deferred => "سيُعاد الإرسال تلقائيًا",
        _ => "محفوظة على الجهاز، بانتظار معرّف الخادم"
    };

    public string IdentityText => string.IsNullOrWhiteSpace(Attachment.CanonicalAttachmentId)
        ? "مرتبطة بمعرّف محلي"
        : "مرتبطة بمعرّف الخادم";

    public string ProvenanceText => string.IsNullOrWhiteSpace(Attachment.OriginDeviceId)
        ? "الأصل: هذا الجهاز"
        : $"الأصل: جهاز مُسجَّل ({Attachment.OriginDeviceId})";

    private static string FormatSize(long bytes) => bytes switch
    {
        <= 0 => "غير معروف",
        < 1024 => $"{bytes} بايت",
        < 1024 * 1024 => $"{bytes / 1024.0:0.#} كيلوبايت",
        _ => $"{bytes / (1024.0 * 1024.0):0.#} ميجابايت"
    };
}
