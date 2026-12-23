{{-- زر حذف الفرد: المعالج في show.blade.php يسأل نقطة المعاينة أولاً، فالقرار كله عند الخادم --}}
@can('تعديل سجل')
    @if(!empty($dropdownItem))
        <li class="{{ trim($liExtraClass ?? '') }}">
            <button type="button" class="dropdown-item delete-member-check text-danger"
                    data-member-id="{{ $memberId }}"
                    data-member-identity="{{ $memberIdentity }}"
                    data-member-name="{{ $memberName }}">
                <i class="bi bi-person-x me-2"></i>حذف مع فحص المرفقات
            </button>
        </li>
    @else
        <button type="button" class="btn btn-sm btn-outline-danger delete-member-check"
                data-member-id="{{ $memberId }}"
                data-member-identity="{{ $memberIdentity }}"
                data-member-name="{{ $memberName }}">
            <i class="bi bi-person-x"></i> حذف مع فحص المرفقات
        </button>
    @endif
@endcan
