{{-- خيارات مشتركة داخل قائمة «عمليات»: مشاهدة المزيد + اختيار الجمعية + تصدير التقرير --}}
@if(!empty($alwaysShow) || trim((string) ($personIdentity ?? '')) !== '')
    <li class="ops-grp-view">
        <button type="button" class="dropdown-item view-more-btn"
                data-type="{{ $viewType }}"
                data-person-id="{{ $personIdentity }}"
                data-file-id="{{ $fileId }}"
                data-person-name="{{ $personName }}">
            <i class="bi bi-eye me-2"></i>مشاهدة المزيد
        </button>
    </li>
    @if(!empty($sponsors) && $sponsors->count() > 0)
        <li class="ops-select-item ops-grp-view" onclick="event.stopPropagation();">
            <label for="sponsor_select_{{ $exportKey }}" class="form-label record-ops-select-label d-block text-end mb-1">
                <i class="bi bi-building"></i>اختر الجمعية لتصدير التقرير
            </label>
            <select id="sponsor_select_{{ $exportKey }}" class="form-select form-select-sm sponsor-selector record-ops-select" onchange="event.stopPropagation();">
                <option value="">-- اختر الجمعية --</option>
                @foreach($sponsors as $sponsor)
                    <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                @endforeach
            </select>
        </li>
    @endif
    <li class="ops-grp-view">
        <button type="button" class="dropdown-item export-report-btn"
                data-record-id="{{ $recordId }}"
                data-export-key="{{ $exportKey }}"
                @if(isset($memberId)) data-member-id="{{ $memberId }}" @endif
                data-params='@json($exportParams)'>
            <i class="bi bi-file-earmark-pdf me-2"></i><span class="export-report-label">تصدير التقرير</span>
        </button>
    </li>
@endif
