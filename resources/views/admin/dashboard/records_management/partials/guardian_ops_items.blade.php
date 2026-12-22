<li>
    <a href="{{ route('admin.records.management.edit', $recordId) }}" class="dropdown-item">
        <i class="bi bi-pencil-square me-2"></i>تعديل
    </a>
</li>
@can('إرسال رسائل نصية')
    <li>
        <button type="button" class="dropdown-item" id="sms-record-open">
            <i class="bi bi-chat-dots me-2"></i>رسالة نصية
        </button>
    </li>
@endcan
@include('admin.dashboard.records_management.partials.ops_common_actions', [
    'viewType' => $viewType,
    'personIdentity' => $personIdentity,
    'fileId' => $fileId,
    'personName' => $personName,
    'exportKey' => $exportKey,
    'recordId' => $recordId,
    'exportParams' => $exportParams,
    'sponsors' => $sponsors,
    'alwaysShow' => false,
])
@include('admin.dashboard.records_management.partials.add_to_deaths', [
    'dropdownItem' => true,
    'personIdentity' => $personIdentity,
    'personName' => $personName,
])
@include('admin.dashboard.records_management.partials.guardian_to_civil_registry', [
    'dropdownItem' => true,
    'recordId' => $recordId,
    'personIdentity' => $personIdentity,
])
<li>
    <form action="{{ route('admin.records.management.delete', $recordId) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف السجل؟');">
        @csrf
        @method('DELETE')
        <button type="submit" class="dropdown-item text-danger">
            <i class="bi bi-trash me-2"></i>حذف
        </button>
    </form>
</li>
