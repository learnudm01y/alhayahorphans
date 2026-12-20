<div class="d-flex justify-content-end gap-2">
    <button class="btn btn-icon btn-light-info btn-sm view-sponsorship"
            data-id="{{ $row->id }}"
            title="عرض التفاصيل">
        <i class="ki-duotone ki-eye fs-4">
            <span class="path1"></span>
            <span class="path2"></span>
            <span class="path3"></span>
        </i>
    </button>

    <button class="btn btn-icon btn-light-primary btn-sm edit-sponsorship"
            data-id="{{ $row->id }}"
            title="تعديل">
        <i class="ki-duotone ki-pencil fs-4">
            <span class="path1"></span>
            <span class="path2"></span>
        </i>
    </button>

    @can('إرسال رسائل نصية')
        <button class="btn btn-icon btn-light-success btn-sm send-sms-sponsorship"
                data-id="{{ $row->id }}"
                data-name="{{ $row->orphan_name }}"
                title="إرسال رسالة للمكفول">
            <i class="ki-duotone ki-message-text fs-4">
                <span class="path1"></span>
                <span class="path2"></span>
            </i>
        </button>
    @endcan

    <a class="btn btn-icon btn-light-primary btn-sm"
       href="{{ route('admin.sponsorships.data-form', $row->id) }}"
       title="تصدير استمارة بيانات PDF">
        <i class="ki-duotone ki-file-down fs-4">
            <span class="path1"></span>
            <span class="path2"></span>
        </i>
    </a>

    <button type="button"
            class="btn btn-icon btn-light-success btn-sm export-attachments-drive"
            data-id="{{ $row->id }}"
            data-name="{{ $row->orphan_name }}"
            title="تصدير المرفقات إلى Google Drive">
        <i class="ki-duotone ki-file-up fs-4">
            <span class="path1"></span>
            <span class="path2"></span>
        </i>
    </button>

    {{-- الأرقام فقط يقبلها مسار الإضافة الفردية، فيبقى الزر معطّلاً برأيه لا غائباً بلا سبب --}}
    @can('إضافة مواطن')
        @php
            $deathsIdentity = preg_match('/^\d{1,20}$/', trim((string) $row->identity_number))
                ? trim((string) $row->identity_number)
                : null;
        @endphp
        <button class="btn btn-icon btn-sm {{ $deathsIdentity ? 'btn-light-danger' : 'btn-light-secondary' }} add-death-sponsorship"
                title="{{ $deathsIdentity ? 'إضافة المكفول إلى قائمة الوفيات' : 'لا رقم هوية صالح لهذا المكفول' }}"
                @if ($deathsIdentity) data-identity="{{ $deathsIdentity }}" data-name="{{ $row->orphan_name }}" @else disabled @endif>
            <i class="ki-duotone ki-cross-circle fs-4">
                <span class="path1"></span>
                <span class="path2"></span>
            </i>
        </button>
    @endcan

    <button class="btn btn-icon btn-light-danger btn-sm delete-sponsorship"
            data-id="{{ $row->id }}"
            title="حذف">
        <i class="ki-duotone ki-trash fs-4">
            <span class="path1"></span>
            <span class="path2"></span>
            <span class="path3"></span>
            <span class="path4"></span>
            <span class="path5"></span>
        </i>
    </button>
</div>
