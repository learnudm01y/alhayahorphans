{{-- زر حذف الفرد: المعالج في show.blade.php يسأل نقطة المعاينة أولاً، فالقرار كله عند الخادم --}}
@can('تعديل سجل')
    <button type="button" class="btn btn-sm btn-outline-danger delete-member-check"
            data-member-id="{{ $memberId }}"
            data-member-identity="{{ $memberIdentity }}"
            data-member-name="{{ $memberName }}">
        <i class="bi bi-person-x"></i> حذف مع فحص المرفقات
    </button>
@endcan
