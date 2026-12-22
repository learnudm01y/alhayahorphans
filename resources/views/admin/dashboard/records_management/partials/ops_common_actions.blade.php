{{-- خيارات مشتركة داخل قائمة «عمليات»: مشاهدة المزيد + اختيار الجمعية + تصدير التقرير --}}
@if(!empty($alwaysShow) || trim((string) ($personIdentity ?? '')) !== '')
    <li>
        <button type="button" class="dropdown-item view-more-btn"
                data-type="{{ $viewType }}"
                data-person-id="{{ $personIdentity }}"
                data-file-id="{{ $fileId }}"
                data-person-name="{{ $personName }}">
            <i class="bi bi-eye me-2"></i>مشاهدة المزيد
        </button>
    </li>
    @if(!empty($sponsors) && $sponsors->count() > 0)
        <li class="px-3 py-2 ops-select-item" onclick="event.stopPropagation();">
            <label for="sponsor_select_{{ $exportKey }}" class="form-label text-end d-block mb-1" style="font-size: 0.85rem;">
                <i class="bi bi-building"></i> اختر الجمعية لتصدير التقرير
            </label>
            <select id="sponsor_select_{{ $exportKey }}" class="form-select form-select-sm sponsor-selector" style="font-size: 0.85rem;" onchange="event.stopPropagation();">
                <option value="">-- اختر الجمعية --</option>
                @foreach($sponsors as $sponsor)
                    <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                @endforeach
            </select>
        </li>
    @endif
    <li>
        <button type="button" class="dropdown-item export-report-btn"
                data-record-id="{{ $recordId }}"
                data-export-key="{{ $exportKey }}"
                @if(isset($memberId)) data-member-id="{{ $memberId }}" @endif
                data-params='@json($exportParams)'>
            <i class="bi bi-file-earmark-pdf me-2"></i><span class="export-report-label">تصدير التقرير</span>
        </button>
    </li>
@endif
