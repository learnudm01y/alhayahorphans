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
<li class="ops-grp-admin">
    <a href="{{ route('admin.records.management.edit', $recordId) }}" class="dropdown-item">
        <i class="bi bi-pencil-square me-2"></i>تعديل
    </a>
</li>
@can('إرسال رسائل نصية')
    <li class="ops-grp-admin">
        <button type="button" class="dropdown-item" id="sms-record-open">
            <i class="bi bi-chat-dots me-2"></i>رسالة نصية
        </button>
    </li>
@endcan
@can('عرض سجل الرسائل')
    <li class="ops-grp-admin">
        <a href="{{ route('admin.records.management.smsLogs', $recordId) }}" class="dropdown-item" id="sms-record-logs-open">
            <i class="bi bi-chat-left-text me-2"></i>سجل الرسائل المرسلة
        </a>
    </li>
@endcan
@include('admin.dashboard.records_management.partials.guardian_to_civil_registry', [
    'dropdownItem' => true,
    'recordId' => $recordId,
    'personIdentity' => $personIdentity,
    'liExtraClass' => 'ops-grp-admin',
])
@include('admin.dashboard.records_management.partials.add_to_deaths', [
    'dropdownItem' => true,
    'personIdentity' => $personIdentity,
    'personName' => $personName,
    'liExtraClass' => 'ops-grp-danger',
])
<li class="ops-grp-danger">
    <form action="{{ route('admin.records.management.delete', $recordId) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف السجل؟');">
        @csrf
        @method('DELETE')
        <button type="submit" class="dropdown-item text-danger">
            <i class="bi bi-trash me-2"></i>حذف السجل
        </button>
    </form>
</li>
