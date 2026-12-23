@include('admin.dashboard.records_management.partials.ops_common_actions', [
    'viewType' => 'family_member',
    'personIdentity' => $member->person_id,
    'fileId' => $data->file_id_number,
    'personName' => trim(($member->first_name ?? '') . ' ' . ($member->second_name ?? '') . ' ' . ($member->third_name ?? '') . ' ' . ($member->last_name ?? '')),
    'exportKey' => (string) $member->id,
    'recordId' => $data->id,
    'exportParams' => ['member_id' => (string) $member->id],
    'sponsors' => $sponsors ?? collect(),
    'alwaysShow' => true,
    'memberId' => $member->id,
])
@can('تعديل سجل')
    <li class="ops-grp-admin">
        <button type="button" class="dropdown-item transfer-family-member"
                data-member-id="{{ $member->id }}"
                data-mode="show"
                data-member-name="{{ trim(($member->first_name ?? '').' '.($member->second_name ?? '').' '.($member->third_name ?? '').' '.($member->last_name ?? '')) }}">
            <i class="bi bi-arrow-left-right me-2"></i>نقل إلى معيل آخر
        </button>
    </li>
@endcan
@include('admin.dashboard.records_management.partials.add_to_deaths', [
    'dropdownItem' => true,
    'personIdentity' => $member->person_id,
    'personName' => trim(($member->first_name ?? '') . ' ' . ($member->second_name ?? '') . ' ' . ($member->third_name ?? '') . ' ' . ($member->last_name ?? '')),
    'liExtraClass' => 'ops-grp-danger',
])
@include('admin.dashboard.records_management.partials.delete_member_check', [
    'dropdownItem' => true,
    'memberId' => $member->id,
    'memberIdentity' => $member->person_id,
    'memberName' => trim(($member->first_name ?? '') . ' ' . ($member->second_name ?? '') . ' ' . ($member->third_name ?? '') . ' ' . ($member->last_name ?? '')),
    'liExtraClass' => 'ops-grp-danger',
])
