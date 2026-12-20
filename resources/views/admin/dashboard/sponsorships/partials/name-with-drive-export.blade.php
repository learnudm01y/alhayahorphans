{{-- زر تصدير المرفقات إلى Google Drive أمام اسم المكفول --}}
<span class="d-inline-flex align-items-center gap-2">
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
    <span>{{ $row->orphan_name ?: '-' }}</span>
</span>
