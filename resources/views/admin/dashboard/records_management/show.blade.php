@extends('admin.dashboard.toolbars.index')
@section('content')
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@700&display=swap" rel="stylesheet">
<!-- Modal Styles -->
<style>
    .profile-img {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 50%;
        border: 2px solid #eee;
        background: #fafafa;
    }
    .card-custom {
        border-radius: 18px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        margin-bottom: 1.5rem;
        background: #fff;
    }
    .info-label {
        color: #888;
        font-size: 1rem;
        margin-bottom: 2px;
    }
    .info-value {
        font-size: 1.1rem;
        font-weight: bold;
        color: #222;
        margin-bottom: 8px;
    }
    .attachment-thumb {
        width: 48px;
        height: 48px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid #ddd;
        margin-left: 8px;
        margin-bottom: 4px;
    }
    .main-header-row .d-flex span,
    .main-header-row .d-flex {
        font-size: 1.3rem;
    }
    .modal-backdrop.show { opacity: 0.3; }
    .modal-img-preview {
        display: block;
        margin: 0 auto;
        border-radius: 10px;
        box-sizing: border-box;
        object-fit: contain;
        width: 100%;
        height: auto;
        max-width: 100%;
        max-height: 60vh;
    }

    @media (max-width: 1200px) {
        .modal-img-preview {
            max-width: 100vw;
            max-height: 50vh;
        }
    }
    @media (max-width: 992px) {
        .modal-img-preview {
            max-width: 100vw;
            max-height: 40vh;
        }
    }
    @media (max-width: 767px) {
        .profile-img { width: 56px; height: 56px; }
        .card-custom { padding: 0.5rem; }
        .info-label, .info-value { font-size: 1.15rem !important; }
        .main-header-row {
            font-size: 1rem !important;
            padding: 10px 8px !important;
        }
        .main-header-row .d-flex span,
        .main-header-row .d-flex {
            font-size: 0.95rem !important;
        }
        .main-header-row .d-flex {
            gap: 4px !important;
        }
        .main-header-row .d-flex.gap-2 {
            gap: 4px !important;
            flex-wrap: wrap;
        }
        .main-header-row .btn {
            font-size: 0.85rem !important;
            padding: 4px 8px !important;
            min-width: 70px !important;
        }
        .modal-img-preview {
            max-width: 98vw !important;
            max-height: 32vh !important;
            width: 100% !important;
            height: auto !important;
        }
    }
    @media (max-width: 767px) {
        .card-custom > .main-header-row {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 8px !important;
        }
        .card-custom > .main-header-row > .d-flex:first-child {
            justify-content: center !important;
            margin-bottom: 0 !important;
        }
        .card-custom > .main-header-row > .d-flex.gap-2 {
            justify-content: center !important;
            align-self: auto !important;
            margin-bottom: 0 !important;
            margin-top: 0 !important;
        }
    }
    @media (max-width: 992px) {
        .family-scroll-row {
            flex-wrap: nowrap !important;
            overflow-x: auto;
            display: flex !important;
            gap: 12px;
            padding-bottom: 8px;
            margin-left: 0;
            margin-right: 0;
        }
        .family-scroll-row .family-member-card {
            min-width: 320px;
            max-width: 90vw;
            flex: 0 0 auto;
            margin-bottom: 0 !important;
        }
    }

    /* تنسيق زر الاعتماد - أخضر غامق */
    .btn-dark-green {
        background-color: #1a5f3b !important;
        border-color: #1a5f3b !important;
        color: #ffffff !important;
        font-weight: 600;
    }

    .btn-dark-green:disabled {
        background-color: #1a5f3b !important;
        border-color: #1a5f3b !important;
        opacity: 0.8;
        cursor: not-allowed;
    }

    .btn-outline-success:hover {
        background-color: #198754;
        border-color: #198754;
        color: #ffffff;
    }

    /* تنسيق للـ SweetAlert RTL */
    .swal-rtl {
        text-align: right !important;
        direction: rtl !important;
    }

    .swal-rtl .swal2-html-container {
        text-align: right !important;
    }

    /* Modal ملء الشاشة */
    .swal-fullscreen {
        min-height: 85vh !important;
        max-height: 90vh !important;
    }

    .swal-fullscreen .swal2-html-container {
        max-height: 70vh !important;
        overflow-y: auto !important;
    }

    .info-label {
        color: #888;
        font-size: 0.95rem;
        margin-bottom: 2px;
    }

    .info-value {
        font-weight: bold;
        color: #222;
        font-size: 1rem;
    }

    /* قوائم «عمليات»: توحيد الزر وعناصر القائمة ومنع تأثير قواعد .main-header-row */
    .main-header-row .record-ops-group .record-ops-toggle,
    .record-ops-group .record-ops-toggle {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 13px !important;
        font-weight: 600 !important;
        line-height: 1.4 !important;
        padding: 6px 14px !important;
        min-height: 34px;
        min-width: 112px !important;
        border: 1px solid #3E97FF !important;
        border-radius: 8px !important;
        background-color: #ffffff !important;
        color: #3E97FF !important;
        box-shadow: none !important;
    }
    .record-ops-group .record-ops-toggle:hover,
    .record-ops-group .record-ops-toggle.show,
    .record-ops-group .record-ops-toggle:focus-visible {
        background-color: #3E97FF !important;
        border-color: #3E97FF !important;
        color: #ffffff !important;
    }
    .record-ops-group .record-ops-toggle > i.bi {
        font-size: 14px !important;
        color: inherit !important;
        margin: 0 !important;
        width: auto;
    }
    .record-ops-group .record-ops-toggle > .record-ops-label,
    .main-header-row .record-ops-group .record-ops-toggle > .record-ops-label {
        font-size: 13px !important;
        color: inherit !important;
        line-height: 1.4;
    }

    .record-ops-menu {
        min-width: 264px !important;
        max-width: calc(100vw - 24px);
        padding: 6px 0 !important;
        border: 1px solid #e4e6ef !important;
        border-radius: 10px !important;
        background-color: #ffffff !important;
        font-family: inherit;
    }
    .record-ops-menu .dropdown-item {
        display: flex !important;
        align-items: center;
        gap: 8px;
        font-size: 13px !important;
        font-weight: 400;
        line-height: 1.5 !important;
        padding: 8px 14px !important;
        white-space: nowrap;
        text-align: right;
        min-height: 36px;
    }
    .record-ops-menu .dropdown-item:not(.text-danger) {
        color: #071437;
    }
    .record-ops-menu .dropdown-item:not(.text-danger):hover {
        background-color: #f4f7ff !important;
        color: #3E97FF !important;
    }
    .record-ops-menu .dropdown-item span {
        font-size: 13px !important;
    }
    .record-ops-menu .dropdown-item > i.bi {
        width: 18px;
        flex: 0 0 18px;
        text-align: center;
        font-size: 14px !important;
        color: inherit !important;
        margin: 0 !important;
    }
    .record-ops-menu .dropdown-item > .spinner-border {
        flex: 0 0 14px;
        margin: 0 2px !important;
    }
    .record-ops-menu .dropdown-item.text-danger {
        color: #d92d4f !important;
    }
    .record-ops-menu .dropdown-item.text-danger:hover {
        background-color: #fff1f4 !important;
    }
    .record-ops-menu > li.ops-grp-copy + li.ops-grp-view,
    .record-ops-menu > li.ops-grp-view + li.ops-grp-admin,
    .record-ops-menu > li.ops-grp-view + li.ops-grp-danger,
    .record-ops-menu > li.ops-grp-admin + li.ops-grp-danger {
        border-top: 1px solid #e4e6ef !important;
        margin-top: 6px;
        padding-top: 6px;
    }
    .record-ops-menu .ops-select-item {
        padding: 6px 14px 4px !important;
        font-size: 13px;
        text-align: right;
    }
    .record-ops-menu .record-ops-select-label {
        font-size: 12.5px !important;
        font-weight: 500;
        color: #5e6278 !important;
        margin-bottom: 6px !important;
    }
    .record-ops-menu .record-ops-select-label i.bi {
        color: #5e6278 !important;
        font-size: 13px !important;
        margin-left: 4px;
    }

    .sponsor-org-badge {
        background-color: #eef5ff;
        color: #1d5bd8;
        border: 1px solid #cfe0ff;
        font-weight: 600;
        font-size: 12px;
        padding: 5px 9px;
        border-radius: 6px;
        line-height: 1.4;
        white-space: normal;
        text-align: right;
    }
    .sponsor-org-badge.sponsor-org-cancelled {
        background-color: #fff1f4;
        color: #d92d4f;
        border-color: #ffd4dc;
    }
    .record-ops-menu .record-ops-select {
        width: 100%;
        font-size: 13px !important;
        min-height: 34px;
        border-color: #d5d9e8;
        border-radius: 7px;
        background-color: #fff;
    }
</style>
<!-- Modal HTML -->
<div class="modal fade" id="attachmentsModal" tabindex="-1" aria-labelledby="attachmentsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="direction: rtl;">
      <div class="modal-header">
        <h5 class="modal-title" id="attachmentsModalLabel">عرض المرفقات</h5>
        <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
      </div>
      <div class="modal-body">
        <div id="attachmentsModalContent" class="d-flex flex-wrap justify-content-center align-items-center" style="gap: 16px;"></div>
        <div id="attachmentPreview" class="mt-4 text-center"></div>
        <div id="attachmentActions" class="mt-3 d-flex flex-wrap justify-content-center gap-2"></div>
      </div>
    </div>
  </div>
</div>
@php
    $attachmentPayload = function ($attachments) use ($documentKind) {
        return $attachments->map(function ($a) use ($documentKind) {
            $fileName = $a->stored_file_name ?: basename($a->file_path);

            return [
                'id' => $a->id,
                'file_path' => route('admin.file.show', ['filename' => $fileName]),
                'stored_file_name' => $a->stored_file_name,
                'is_document' => (bool) ($documentKind[(string) $a->file_type] ?? false),
                'enhancement_status' => $a->document_enhancement_status,
            ];
        })->values();
    };
@endphp
<div class="container">

    <h2 class="mb-4 text-center" style="font-family: 'Cairo', Arial, Tahoma, sans-serif;">عرض تفاصيل السجل</h2>

    {{-- بيانات الملف --}}
    <div class="{{ \App\Support\DeceasedIdentityIndex::classes($data->data_id_number, $deceasedLabels, 'card card-custom p-3 mb-4') }}">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2 main-header-row"
             style="background: rgba(180,180,180,0.18); border-radius: 16px 16px 0 0; padding: 14px 24px; font-weight: bold; font-size: 1.3rem; font-family: 'Cairo', Arial, Tahoma, sans-serif; width: 100%;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 16px;">
                <span>رقم الملف: {{ $data->file_id_number }}</span>
                <span style="border-right: 2px solid #bbb; height: 22px; margin: 0 12px;"></span>
                <span>القسم: {{ optional($data->section)->description }}</span>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @php
                    $guardianFullName = trim(($data->data_first_name ?? '') . ' ' . ($data->data_father_name ?? '') . ' ' . ($data->data_grand_father_name ?? '') . ' ' . ($data->data_family_name ?? ''));
                    $guardianPhone = ($data->data_phone_number && (string) $data->data_phone_number !== '0') ? (string) $data->data_phone_number : '';
                    $guardianAltPhone = ($data->data_alt_phone_number && (string) $data->data_alt_phone_number !== '0') ? (string) $data->data_alt_phone_number : '';
                    $guardianCity = optional($data->city)->city ?: '';
                    $guardianAddress = $data->data_current_address ?: ($data->data_address_before_displacement ?: '');
                @endphp
                @include('admin.dashboard.records_management.partials.copy_person_button', [
                    'copyLabel' => 'نسخ البيانات',
                    'copyBtnExtraClass' => 'guardian-copy-btn',
                    'tsvBtnExtraClass' => 'guardian-tsv-btn',
                    'extraMenuItemsView' => 'admin.dashboard.records_management.partials.guardian_ops_items',
                    'extraMenuItemsData' => [
                        'viewType' => 'guardian',
                        'personIdentity' => $data->data_id_number,
                        'fileId' => $data->file_id_number,
                        'personName' => $guardianFullName,
                        'exportKey' => 'guardian_' . $data->id,
                        'recordId' => $data->id,
                        'exportParams' => ['person_type' => 'guardian'],
                        'sponsors' => $personSponsors->get($data->data_id_number, collect()),
                    ],
                    'copyTsv' => [[ $guardianFullName, $data->data_id_number, $guardianFullName, $data->data_id_number, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress ]],
                    'copyBlocks' => [[
                        'title' => 'بيانات المعيل',
                        'rows' => [
                            'رقم الملف' => (string) $data->file_id_number,
                            'رقم الهوية' => $data->data_id_number,
                            'الاسم الكامل' => trim(($data->data_first_name ?? '') . ' ' . ($data->data_father_name ?? '') . ' ' . ($data->data_grand_father_name ?? '') . ' ' . ($data->data_family_name ?? '')),
                            'تاريخ الميلاد' => $data->data_birth_date,
                            'حالة الطلب' => optional($data->requestStatus)->description,
                            'صلة القرابة' => optional($data->categoryOfRelation)->attribute,
                            'الحالة الصحية' => optional($data->healthStatus)->description,
                            'رقم الجوال' => ($data->data_phone_number && (string) $data->data_phone_number !== '0') ? $data->data_phone_number : null,
                            'رقم جوال إضافي' => ($data->data_alt_phone_number && (string) $data->data_alt_phone_number !== '0') ? $data->data_alt_phone_number : null,
                            'الحالة الاجتماعية' => optional($data->ciPersonalCd)->CI_PERSONAL_CD ?? optional($data->maritalStatus)->CI_PERSONAL_CD,
                            'المؤهل العلمي' => optional($data->academicQualification)->description,
                            'المدينة' => optional($data->city)->city,
                            'المحافظة' => optional($data->province)->description,
                            'العنوان الحالي' => $data->data_current_address ?? null,
                            'العنوان قبل النزوح' => $data->data_address_before_displacement ?? null,
                            'حالة عمل العائل' => optional($data->employmentStatusBreadwinner)->description,
                            'الحالة السكنية' => optional($data->housingStatus)->description,
                            'نوع السكن الحالي' => optional($data->currentHousingType)->description,
                            'المؤسسة الكافلة' => ($cardSponsorOrgs ?? collect())->get((string) $data->data_id_number, collect())->pluck('display')->implode('، ') ?: null,
                        ],
                    ]],
                ])
                <button onclick="window.history.back()" class="btn btn-warning btn-sm main-back-btn" style="white-space: nowrap; min-width: 80px;">
                    <i class="bi bi-arrow-left"></i> رجوع
                </button>
            </div>
        </div>
        <div class="row mt-3">
            <div class="col-12 mb-3">
                <div class="d-flex flex-column align-items-start" style="direction: rtl;">
                    <div>
                        <span class="info-label" style="font-size:1.1rem;"> رقم الهوية :</span>
                        <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($data->data_id_number, $deceasedLabels, 'info-value') }}" style="display:inline-block; font-size:1.25rem;">{{ $data->data_id_number }}{!! \App\Support\DeceasedIdentityIndex::badge($data->data_id_number, $deceasedLabels) !!}</span>
                    </div>
                    <div>
                        <span class="info-label" style="font-size:1.1rem;">الاسم الكامل :</span>
                        <span class="info-value" style="display:inline-block; font-size:1.25rem;">
                            {{ $data->data_first_name }} {{ $data->data_father_name }} {{ $data->data_grand_father_name }} {{ $data->data_family_name }}
                        </span>
                    </div>
                    <hr style="border-top: 3px solid #ffc107; width: 220px; margin: 8px 0 0 0; border-radius: 2px;">
                </div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">تاريخ الميلاد</div>
                <div class="info-value">{{ $data->data_birth_date }}</div>
            </div>
            @foreach($recordTimestamps as $dateLabel => $dateValue)
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">{{ $dateLabel }}</div>
                <div class="info-value" dir="ltr" style="text-align: start;">{{ $dateValue }}</div>
            </div>
            @endforeach
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">حالة الطلب</div>
                <div class="info-value">{{ optional($data->requestStatus)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">صلة القرابة</div>
                <div class="info-value">{{ optional($data->categoryOfRelation)->attribute }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">الحالة الصحية</div>
                <div class="info-value">{{ optional($data->healthStatus)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">رقم الجوال</div>
                <div class="info-value">{{ $data->data_phone_number }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">رقم جوال إضافي</div>
                <div class="info-value">{{ $data->data_alt_phone_number }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">الحالة الاجتماعية</div>
                <div class="info-value">{{ optional($data->ciPersonalCd)->CI_PERSONAL_CD }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">المؤهل العلمي</div>
                <div class="info-value">{{ optional($data->academicQualification)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">المدينة</div>
                <div class="info-value">{{ optional($data->city)->city }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">المحافظة</div>
                <div class="info-value">{{ optional($data->province)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">حالة عمل العائل</div>
                <div class="info-value">{{ optional($data->employmentStatusBreadwinner)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">الحالة السكنية</div>
                <div class="info-value">{{ optional($data->housingStatus)->description }}</div>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <div class="info-label">نوع السكن الحالي</div>
                <div class="info-value">{{ optional($data->currentHousingType)->description }}</div>
            </div>
            <div class="col-12 mb-2 sponsor-orgs-guardian">
                @include('admin.dashboard.records_management.partials.sponsor_organizations', [
                    'items' => ($cardSponsorOrgs ?? collect())->get((string) $data->data_id_number, collect()),
                ])
            </div>
            <div class="col-12 mb-2">
                <div class="info-label">وصف الاحتياج</div>
                <div class="info-value">{{ $data->data_description_needs }}</div>
            </div>
        </div>

        {{-- البيانات الإضافية للمعيل من portal_general_registration_field_values --}}
        @if(isset($guardianPortalFields) && $guardianPortalFields->count() > 0)
        <div class="mt-3 w-100">
            <div class="info-label mb-2" style="font-size: 1.05rem; font-weight: bold; color: #2c3e50;">
                معلومات إضافية للمعيل: <small style="font-size:0.75rem; color:#007bff;">(انقر على القيمة لتعديلها)</small>
            </div>
            <div class="row">
                @foreach($guardianPortalFields as $field)
                    <div class="col-md-4 col-6 mb-2">
                        <div class="info-label">{{ $field['key'] }}</div>
                        <div class="info-value portal-editable-field"
                             data-field-key="{{ $field['original_key'] }}"
                             style="font-weight:bold; cursor:pointer; display:flex; align-items:center; gap:5px;"
                             onclick="editServerField({{ $field['record_id'] }}, this)"
                             title="انقر للتعديل">
                            <span class="field-display-value">{{ $field['value'] ?? '-' }}</span>
                            <i class="fas fa-pencil-alt" style="font-size:0.7rem; color:#007bff; opacity:0.55; flex-shrink:0;"></i>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        {{-- معلومات الأم على قيد الحياة --}}
        @if(isset($liveMother))
        @php $liveMotherIdentity = $livingMotherFields->get('field_living_mother_id')?->field_value; @endphp
        <div class="mt-4 w-100">
            <div class="{{ \App\Support\DeceasedIdentityIndex::classes($liveMotherIdentity, $deceasedLabels, 'card') }}" style="border-right: 4px solid #17a2b8; background: #f8f9fa;">
                <div class="card-body" style="direction: rtl;">
                    <h6 class="mb-3" style="font-weight: bold; color: #17a2b8;">
                        معلومات الأم <small style="font-size:0.75rem; color:#17a2b8;">(انقر على القيمة لتعديلها)</small>
                    </h6>
                    <div class="row">
                        @php
                            $motherFieldMap = [
                                'field_living_mother_first_name'  => 'الاسم الأول',
                                'field_living_mother_second_name' => 'اسم الأب',
                                'field_living_mother_third_name'  => 'اسم الجد',
                                'field_living_mother_last_name'   => 'اسم العائلة',
                                'field_living_mother_id'          => 'رقم الهوية',
                                'field_living_mother_birth_date'  => 'تاريخ الميلاد',
                                'field_living_mother_health_status' => 'الحالة الصحية',
                                'field_living_mother_phone'       => 'رقم الهاتف',
                            ];
                        @endphp
                        @foreach($motherFieldMap as $fKey => $fLabel)
                            @if(isset($livingMotherFields[$fKey]))
                                @php $mf = $livingMotherFields[$fKey]; @endphp
                                <div class="col-md-4 col-6 mb-2">
                                    <div class="info-label">{{ $fLabel }}</div>
                                    <div class="info-value portal-editable-field"
                                         data-field-key="{{ $fKey }}"
                                         style="font-weight:bold; cursor:pointer; display:flex; align-items:center; gap:5px;"
                                         onclick="editServerField({{ $mf->id }}, this)"
                                         title="انقر للتعديل">
                                        @if($fKey === 'field_living_mother_id')
                                        <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($liveMotherIdentity, $deceasedLabels, 'field-display-value') }}">{{ $mf->field_value ?? '-' }}{!! \App\Support\DeceasedIdentityIndex::badge($liveMotherIdentity, $deceasedLabels) !!}</span>
                                        @else
                                        <span class="field-display-value">{{ $mf->field_value ?? '-' }}</span>
                                        @endif
                                        <i class="fas fa-pencil-alt" style="font-size:0.7rem; color:#17a2b8; opacity:0.55; flex-shrink:0;"></i>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                        {{-- العمر (محسوب لا يُعدَّل مباشرة) --}}
                        @if($liveMother->person_age)
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">العمر</div>
                            <div class="info-value">{{ $liveMother->person_age }}</div>
                        </div>
                        @endif
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">الجنس</div>
                            <div class="info-value">أنثى</div>
                        </div>
                    </div>

                    {{-- البيانات الإضافية للأم من portal_general_registration_field_values --}}
                    @if(isset($motherPortalFields) && $motherPortalFields->count() > 0)
                    <div class="mt-3">
                        <div class="info-label mb-2" style="font-size: 1.05rem; font-weight: bold;">معلومات إضافية:</div>
                        <div class="row">
                            @foreach($motherPortalFields as $field)
                                <div class="col-md-4 col-6 mb-2">
                                    <div class="info-label">{{ $field['key'] }}</div>
                                    <div class="info-value portal-editable-field"
                                         data-field-key="{{ $field['original_key'] }}"
                                         style="font-weight:bold; cursor:pointer; display:flex; align-items:center; gap:5px;"
                                         onclick="editServerField({{ $field['record_id'] }}, this)"
                                         title="انقر للتعديل">
                                        <span class="field-display-value">{{ $field['value'] ?? '-' }}</span>
                                        <i class="fas fa-pencil-alt" style="font-size:0.7rem; color:#17a2b8; opacity:0.55; flex-shrink:0;"></i>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- معلومات الكفالة لولي الأمر --}}
        @if(isset($guardianSponsorships) && $guardianSponsorships->count() > 0)
        <div class="mt-3 w-100">
            <div class="info-label mb-2" style="font-size: 1.1rem; font-weight: bold;">معلومات الكفالة:</div>
            @foreach($guardianSponsorships as $sponsorship)
            <div class="card mb-3" style="border-right: 4px solid #28a745; background: #f8f9fa;">
                <div class="card-body" style="direction: rtl;">
                    <div class="row">
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">رقم الملف الداخلي</div>
                            <div class="info-value">{{ $sponsorship->internal_file_number ?? '-' }}</div>
                        </div>
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">رقم الملف الخارجي</div>
                            <div class="info-value">{{ $sponsorship->external_file_number ?? '-' }}</div>
                        </div>
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">نوع الكفالة</div>
                            <div class="info-value">{{ optional($sponsorship->sponsorshipType)->description ?? '-' }}</div>
                        </div>
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">حالة الكفالة</div>
                            <div class="info-value">
                                <span class="badge" style="background-color: {{ optional($sponsorship->sponsorshipStatus)->color ?? '#6c757d' }}; color: #fff;">
                                    {{ optional($sponsorship->sponsorshipStatus)->description ?? '-' }}
                                </span>
                            </div>
                        </div>
                        @if($sponsorship->start_date)
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">تاريخ بداية الكفالة</div>
                            <div class="info-value">{{ $sponsorship->start_date }}</div>
                        </div>
                        @endif
                        @if($sponsorship->end_date)
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">تاريخ نهاية الكفالة</div>
                            <div class="info-value">{{ $sponsorship->end_date }}</div>
                        </div>
                        @endif
                        @if($sponsorship->duration_months)
                        <div class="col-md-4 col-6 mb-2">
                            <div class="info-label">مدة الكفالة</div>
                            <div class="info-value">{{ $sponsorship->duration_months }} شهر</div>
                        </div>
                        @endif
                        @if($sponsorship->sponsors && $sponsorship->sponsors->count() > 0)
                        <div class="col-12 mb-2">
                            <div class="info-label">الكفلاء</div>
                            <div class="info-value">
                                @foreach($sponsorship->sponsors as $sponsor)
                                    <span class="badge bg-primary me-1">{{ $sponsor->sponsor_name }}</span>
                                @endforeach
                            </div>
                        </div>
                        @endif
                        @if($sponsorship->notes)
                        <div class="col-12 mb-2">
                            <div class="info-label">ملاحظات</div>
                            <div class="info-value">{{ $sponsorship->notes }}</div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif

        <div class="mt-3 w-100">
                <div class="info-label mb-1">المعلومات البنكية:</div>
                @php
                    // جلب جميع الحسابات البنكية المرتبطة بنفس رقم السجل العام (file_id_number)
                    $bankAccounts = \App\Models\GuardianBankAccount::where('guardian_registration', $data->file_id_number)->get();
                @endphp
                @if($bankAccounts->count())
                    <div class="row mb-2">
                        <div class="col-12">
                            <table class="table table-bordered table-sm" style="background:#fff;">
                                <thead>
                                    <tr>
                                        <th>اسم البنك</th>
                                        <th>رقم الآيبان (شيكل)</th>
                                        <th>رقم الآيبان (دولار)</th>
                                        <th>اسم صاحب الحساب</th>
                                        <th>رقم الهاتف</th>
                                        <th style="width: 150px;">الحالة</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($bankAccounts as $account)
                                        <tr class="bank-account-row" data-account-id="{{ $account->id }}">
                                            <td>
                                                @php
                                                    // إذا كان bank_name رقم (id) فاعرض الوصف من جدول bank_names
                                                    $bankName = $account->bank_name;
                                                    if(is_numeric($bankName)) {
                                                        $bankModel = \App\Models\BankName::find($bankName);
                                                        $bankName = $bankModel ? $bankModel->description : $account->bank_name;
                                                    }
                                                @endphp
                                                {{ $bankName }}
                                            </td>
                                            <td>{{ $account->iban_shekel }}</td>
                                            <td>{{ $account->iban_usd }}</td>
                                            <td>{{ $account->re_guardian_name }}</td>
                                            <td>{{ $account->re_phone_number ?? '-' }}</td>
                                            <td class="text-center">
                                                @php
                                                    $isApproved = $account->check_account == 1;
                                                @endphp
                                                <button type="button"
                                                        class="btn btn-sm approve-bank-account-btn {{ $isApproved ? 'btn-dark-green' : 'btn-outline-success' }}"
                                                        data-account-id="{{ $account->id }}"
                                                        data-guardian-file-id="{{ $data->file_id_number }}"
                                                        {{ $isApproved ? 'disabled' : '' }}>
                                                    <i class="fas {{ $isApproved ? 'fa-check-circle' : 'fa-check' }} me-1"></i>
                                                    {{ $isApproved ? 'حساب معتمد' : 'اعتماد الحساب' }}
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <span class="text-muted">لا توجد بيانات بنكية مسجلة.</span>
                @endif
            </div>
        {{-- المرفقات الخاصة بالبيانات الأساسية --}}
        <div class="mt-3 w-100">
            <div class="info-label mb-1">المرفقات:</div>
            @if($data->attachments && count($data->attachments))
                <div class="d-flex flex-wrap">
                    @foreach($data->attachments as $att)
                        @php
                            $isImage = Str::endsWith(strtolower($att->stored_file_name), ['jpg','jpeg','png','gif']);
                        @endphp
                        <a href="javascript:void(0);" class="open-attachments-modal"
                            data-attachments='@json($attachmentPayload($data->attachments))'
                            data-index="{{ $loop->index }}">
                            @if($isImage)
                                <img src="{{ route('admin.file.show', ['filename' => $att->stored_file_name ?: basename($att->file_path)]) }}"
                                     class="attachment-thumb"
                                     alt="مرفق"
                                     oncontextmenu="return false;"
                                     ondragstart="return false;"
                                     style="user-select: none; -webkit-user-select: none;">
                            @else
                                <span class="attachment-thumb d-flex align-items-center justify-content-center bg-light">
                                    <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                                </span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @else
                <span class="text-muted">لا يوجد</span>
            @endif
        </div>

    </div>

    {{-- أفراد الأسرة --}}
    <div class="card card-custom p-3 mb-4">
        @php
            $memberCopyBlocks = ($data->rePeople ?? collect())->map(function ($member) use ($data, $cardSponsorOrgs) {
                $memberFullName = trim(($member->first_name ?? '') . ' ' . ($member->second_name ?? '') . ' ' . ($member->third_name ?? '') . ' ' . ($member->last_name ?? ''));
                return [
                    'title' => $memberFullName !== '' ? 'فرد الأسرة: ' . $memberFullName : 'فرد الأسرة',
                    'rows' => [
                        'رقم الملف' => (string) $data->file_id_number,
                        'رقم الهوية' => $member->person_id,
                        'الاسم الكامل' => $memberFullName,
                        'العمر' => $member->person_age,
                        'الجنس' => $member->person_gender == 1 ? 'ذكر' : ($member->person_gender == 2 ? 'أنثى' : null),
                        'تاريخ الميلاد' => $member->person_birth_date,
                        'الحالة الصحية' => optional($member->healthStatus)->description,
                        'نوع الكفالة' => optional($member->guaranteeType)->description,
                        'حالة الكفالة' => optional($member->sponsorshipStatus)->description,
                        'المؤسسة الكافلة' => ($cardSponsorOrgs ?? collect())->get((string) $member->person_id, collect())->pluck('display')->implode('، ') ?: null,
                    ],
                ];
            })->values()->all();
            $memberCopyTsvRows = ($data->rePeople ?? collect())->map(function ($member) use ($data, $guardianFullName, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress) {
                $memberFullName = trim(($member->first_name ?? '') . ' ' . ($member->second_name ?? '') . ' ' . ($member->third_name ?? '') . ' ' . ($member->last_name ?? ''));
                return [$memberFullName, $member->person_id, $guardianFullName, $data->data_id_number, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress];
            })->values()->all();
        @endphp
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h5 class="mb-0">أفراد الأسرة</h5>
            @include('admin.dashboard.records_management.partials.copy_person_button', [
                'copyLabel' => 'نسخ جميع الأفراد',
                'copyBtnExtraClass' => 'all-members-copy-btn',
                'copyBlocks' => $memberCopyBlocks,
                'tsvLabel' => 'نسخ جميع الأفراد لإكسل',
                'tsvBtnExtraClass' => 'all-members-tsv-btn',
                'copyTsv' => $memberCopyTsvRows,
            ])
        </div>
        @if($data->rePeople && count($data->rePeople))
            <div class="row family-scroll-row">
                @foreach($data->rePeople as $member)
                    <div class="col-md-6 col-lg-4 col-12 mb-4 family-member-card">
                        <div class="{{ \App\Support\DeceasedIdentityIndex::classes($member->person_id, $deceasedLabels, 'card h-100 shadow-sm border-0') }}">
                            <div class="card-body d-flex flex-column align-items-start" style="direction: rtl;">
                                <div class="info-value mb-2" style="font-size: 1.15rem; color: #2c3e50;">
                                    {{ $member->first_name ?? '' }} {{ $member->second_name ?? '' }} {{ $member->third_name ?? '' }} {{ $member->last_name ?? '' }}
                                </div>
                                <div class="info-label mb-1">رقم الهوية: <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($member->person_id, $deceasedLabels) }}">{{ $member->person_id ?? '-' }}{!! \App\Support\DeceasedIdentityIndex::badge($member->person_id, $deceasedLabels) !!}</span></div>
                                <div class="info-label mb-1">العمر: <span class="info-value">{{ $member->person_age ?? '-' }}</span></div>
                                <div class="info-label mb-1">الجنس: <span class="info-value">
                                    @if($member->person_gender == 1) ذكر @elseif($member->person_gender == 2) أنثى @else - @endif
                                </span></div>
                                <div class="info-label mb-1">تاريخ الميلاد: <span class="info-value">{{ $member->person_birth_date ?? '-' }}</span></div>
                                <div class="info-label mb-1">الحالة الصحية: <span class="info-value">{{ optional($member->healthStatus)->description ?? '-' }}</span></div>
                                <div class="info-label mb-1">نوع الكفالة: <span class="info-value">{{ optional($member->guaranteeType)->description ?? '-' }}</span></div>
                                <div class="info-label mb-1">حالة الكفالة: <span class="info-value">{{ optional($member->sponsorshipStatus)->description ?? '-' }}</span></div>
                                @include('admin.dashboard.records_management.partials.sponsor_organizations', [
                                    'items' => ($cardSponsorOrgs ?? collect())->get((string) $member->person_id, collect()),
                                ])

                                {{-- مرفقات الشخص --}}
                                @if($member->attachments && count($member->attachments) > 0)
                                    <div class="mt-2 w-100">
                                        <div class="info-label mb-1">المرفقات:</div>
                                        <div class="d-flex flex-wrap">
                                            @foreach($member->attachments as $att)
                                                @php
                                                    $isImage = Str::endsWith(strtolower($att->stored_file_name), ['jpg','jpeg','png','gif']);
                                                @endphp
                                                <a href="javascript:void(0);" class="open-attachments-modal"
                                                    data-attachments='@json($attachmentPayload($member->attachments))'
                                                    data-index="{{ $loop->index }}">
                                                    @if($isImage)
                                                        <img src="{{ route('admin.file.show', ['filename' => $att->stored_file_name ?: basename($att->file_path)]) }}"
                                                             class="attachment-thumb"
                                                             alt="مرفق"
                                                             oncontextmenu="return false;"
                                                             ondragstart="return false;"
                                                             style="user-select: none; -webkit-user-select: none;">
                                                    @else
                                                        <span class="attachment-thumb d-flex align-items-center justify-content-center bg-light">
                                                            <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                                                        </span>
                                                    @endif
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- أزرار الإجراءات --}}
                                <div class="mt-3 w-100 d-flex flex-column gap-2">
                                    {{-- الجمعيات المرتبطة بالشخص مجمّعة مسبقًا في الكنترولر باستعلام واحد --}}
                                    @php
                                        $memberSponsors = ($personSponsors ?? collect())->get($member->person_id, collect());
                                    @endphp

                                    <div class="d-flex justify-content-center flex-wrap">
                                        @include('admin.dashboard.records_management.partials.copy_person_button', [
                                            'copyLabel' => 'نسخ البيانات',
                                            'copyBtnExtraClass' => 'member-copy-btn',
                                            'copyBlocks' => [$memberCopyBlocks[$loop->index]],
                                            'tsvBtnExtraClass' => 'member-tsv-btn',
                                            'copyTsv' => [$memberCopyTsvRows[$loop->index]],
                                            'extraMenuItemsView' => 'admin.dashboard.records_management.partials.member_ops_items',
                                            'extraMenuItemsData' => [
                                                'data' => $data,
                                                'member' => $member,
                                                'sponsors' => $memberSponsors,
                                            ],
                                        ])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-muted">لا يوجد أفراد أسرة.</p>
        @endif
    </div>

    {{-- بيانات المتوفين --}}
    <div class="card card-custom p-3 mb-4">
        @php
            $deceasedCopyBlocks = [];
            $deceasedTsvRows = [];
            $fatherCopyBlock = null;
            $motherCopyBlock = null;
            $fatherTsvRow = null;
            $motherTsvRow = null;
            $adDeceasedTsvRows = [];
            if ($data->deadPepole) {
                if ($data->deadPepole->father_first_name || $data->deadPepole->father_last_name || $data->deadPepole->father_id) {
                    $fatherTsvRow = [trim(($data->deadPepole->father_first_name ?? '') . ' ' . ($data->deadPepole->father_second_name ?? '') . ' ' . ($data->deadPepole->father_third_name ?? '') . ' ' . ($data->deadPepole->father_last_name ?? '')), $data->deadPepole->father_id, $guardianFullName, $data->data_id_number, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress];
                    $deceasedTsvRows[] = $fatherTsvRow;
                    $fatherCopyBlock = [
                        'title' => 'الأب',
                        'rows' => [
                            'الاسم الكامل' => trim(($data->deadPepole->father_first_name ?? '') . ' ' . ($data->deadPepole->father_second_name ?? '') . ' ' . ($data->deadPepole->father_third_name ?? '') . ' ' . ($data->deadPepole->father_last_name ?? '')),
                            'رقم الهوية' => $data->deadPepole->father_id,
                            'صلة القرابة' => 'الأب',
                            'تاريخ الوفاة' => $data->deadPepole->father_death_date,
                            'سبب الوفاة' => optional($data->deadPepole->fatherDeathReason)->description,
                            'المؤسسة الكافلة' => ($cardSponsorOrgs ?? collect())->get((string) $data->deadPepole->father_id, collect())->pluck('display')->implode('، ') ?: null,
                            'رقم الملف' => (string) $data->file_id_number,
                        ],
                    ];
                }
                if ($data->deadPepole->mother_first_name || $data->deadPepole->mother_last_name || $data->deadPepole->mother_id) {
                    $motherTsvRow = [trim(($data->deadPepole->mother_first_name ?? '') . ' ' . ($data->deadPepole->mother_second_name ?? '') . ' ' . ($data->deadPepole->mother_third_name ?? '') . ' ' . ($data->deadPepole->mother_last_name ?? '')), $data->deadPepole->mother_id, $guardianFullName, $data->data_id_number, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress];
                    $deceasedTsvRows[] = $motherTsvRow;
                    $motherCopyBlock = [
                        'title' => 'الأم',
                        'rows' => [
                            'الاسم الكامل' => trim(($data->deadPepole->mother_first_name ?? '') . ' ' . ($data->deadPepole->mother_second_name ?? '') . ' ' . ($data->deadPepole->mother_third_name ?? '') . ' ' . ($data->deadPepole->mother_last_name ?? '')),
                            'رقم الهوية' => $data->deadPepole->mother_id,
                            'صلة القرابة' => 'الأم',
                            'تاريخ الوفاة' => $data->deadPepole->mother_death_date,
                            'سبب الوفاة' => optional($data->deadPepole->motherDeathReason)->description,
                            'المؤسسة الكافلة' => ($cardSponsorOrgs ?? collect())->get((string) $data->deadPepole->mother_id, collect())->pluck('display')->implode('، ') ?: null,
                            'رقم الملف' => (string) $data->file_id_number,
                        ],
                    ];
                }
                $deceasedCopyBlocks = array_values(array_filter([$fatherCopyBlock, $motherCopyBlock]));
            }
            $adDeceasedCopyBlocks = [];
            foreach (($additionalDeceased ?? collect()) as $adItem) {
                $adFullName = trim(($adItem->first_name ?? '') . ' ' . ($adItem->second_name ?? '') . ' ' . ($adItem->third_name ?? '') . ' ' . ($adItem->last_name ?? ''));
                $blk = [
                    'title' => 'متوفى إضافي' . ($adFullName !== '' ? ': ' . $adFullName : ''),
                    'rows' => [
                        'الاسم الكامل' => $adFullName,
                        'صلة القرابة' => $adItem->relationship_text ?? $adItem->relationship,
                        'رقم الهوية' => $adItem->person_id,
                        'تاريخ الوفاة' => $adItem->death_date ? $adItem->death_date->format('Y-m-d') : null,
                        'المؤسسة الكافلة' => ($cardSponsorOrgs ?? collect())->get((string) $adItem->person_id, collect())->pluck('display')->implode('، ') ?: null,
                        'رقم الملف' => (string) $data->file_id_number,
                    ],
                ];
                $adDeceasedCopyBlocks[$adItem->id] = $blk;
                $deceasedCopyBlocks[] = $blk;
                $adTsvRow = [$adFullName, $adItem->person_id, $guardianFullName, $data->data_id_number, $guardianPhone, $guardianAltPhone, $guardianCity, $guardianAddress];
                $adDeceasedTsvRows[$adItem->id] = $adTsvRow;
                $deceasedTsvRows[] = $adTsvRow;
            }
        @endphp
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h5 class="mb-0">بيانات المتوفين</h5>
            @include('admin.dashboard.records_management.partials.copy_person_button', [
                'copyLabel' => 'نسخ جميع الوفيات',
                'copyBtnExtraClass' => 'all-deceased-copy-btn',
                'copyBlocks' => $deceasedCopyBlocks,
                'tsvLabel' => 'نسخ جميع الوفيات لإكسل',
                'tsvBtnExtraClass' => 'all-deceased-tsv-btn',
                'copyTsv' => $deceasedTsvRows,
            ])
        </div>
        @if($data->deadPepole)
            <div class="row">
                {{-- الأب --}}
                @if($data->deadPepole->father_first_name || $data->deadPepole->father_last_name || $data->deadPepole->father_id)
                    @php
                        $fatherAttachments = $data->deadPepole->fatherAttachments ?? collect();
                    @endphp
                    <div class="col-md-6 col-12 mb-3">
                        <div class="{{ \App\Support\DeceasedIdentityIndex::classes($data->deadPepole->father_id, $deceasedLabels, 'card h-100 shadow-sm border-0') }}">
                            <div class="card-body d-flex flex-column align-items-start" style="direction: rtl;">
                                {{-- تم حذف صورة الأب --}}
                                <div class="info-value mb-1">الأب: {{ $data->deadPepole->father_first_name ?? '' }} {{ $data->deadPepole->father_second_name ?? '' }} {{ $data->deadPepole->father_third_name ?? '' }} {{ $data->deadPepole->father_last_name ?? '' }}</div>
                                <div class="info-label mb-1">رقم الهوية: <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($data->deadPepole->father_id, $deceasedLabels) }}">{{ $data->deadPepole->father_id ?? '-' }}{!! \App\Support\DeceasedIdentityIndex::badge($data->deadPepole->father_id, $deceasedLabels) !!}</span></div>
                                <div class="info-label mb-1">تاريخ الوفاة: <span class="info-value">{{ $data->deadPepole->father_death_date ?? '-' }}</span></div>
                                <div class="info-label mb-1">سبب الوفاة: <span class="info-value">{{ optional($data->deadPepole->fatherDeathReason)->description ?? '-' }}</span></div>
                                @include('admin.dashboard.records_management.partials.sponsor_organizations', [
                                    'items' => ($cardSponsorOrgs ?? collect())->get((string) $data->deadPepole->father_id, collect()),
                                ])
                                {{-- مرفقات الأب --}}
                                <div class="mt-2 w-100">
                                    <div class="info-label mb-1">المرفقات:</div>
                                    @if($fatherAttachments && count($fatherAttachments))
                                        <div class="d-flex flex-wrap">
                                            @foreach($fatherAttachments as $att)
                                                @php
                                                    $isImage = Str::endsWith(strtolower($att->stored_file_name), ['jpg','jpeg','png','gif']);
                                                @endphp
                                                <a href="javascript:void(0);" class="open-attachments-modal"
                                                    data-attachments='@json($attachmentPayload($fatherAttachments))'
                                                    data-index="{{ $loop->index }}">
                                                    @if($isImage)
                                                        <img src="{{ route('admin.file.show', ['filename' => $att->stored_file_name ?: basename($att->file_path)]) }}"
                                                             class="attachment-thumb"
                                                             alt="مرفق"
                                                             oncontextmenu="return false;"
                                                             ondragstart="return false;"
                                                             style="user-select: none; -webkit-user-select: none;">
                                                    @else
                                                        <span class="attachment-thumb d-flex align-items-center justify-content-center bg-light">
                                                            <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                                                        </span>
                                                    @endif
                                                </a>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-muted">لا يوجد</span>
                                    @endif
                                </div>

                                <div class="mt-2 w-100 d-flex justify-content-center">
                                    @include('admin.dashboard.records_management.partials.copy_person_button', [
                                        'copyLabel' => 'نسخ البيانات',
                                        'copyBtnExtraClass' => 'father-copy-btn',
                                        'copyBlocks' => [$fatherCopyBlock],
                                        'tsvBtnExtraClass' => 'father-tsv-btn',
                                        'copyTsv' => [$fatherTsvRow],
                                        'extraMenuItemsView' => 'admin.dashboard.records_management.partials.ops_common_actions',
                                        'extraMenuItemsData' => [
                                            'viewType' => 'father',
                                            'personIdentity' => $data->deadPepole->father_id,
                                            'fileId' => $data->file_id_number,
                                            'personName' => trim(($data->deadPepole->father_first_name ?? '') . ' ' . ($data->deadPepole->father_second_name ?? '') . ' ' . ($data->deadPepole->father_third_name ?? '') . ' ' . ($data->deadPepole->father_last_name ?? '')),
                                            'exportKey' => 'father_' . $data->id,
                                            'recordId' => $data->id,
                                            'exportParams' => ['person_type' => 'father'],
                                            'sponsors' => $personSponsors->get($data->deadPepole->father_id, collect()),
                                        ],
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
                {{-- الأم --}}
                @if($data->deadPepole->mother_first_name || $data->deadPepole->mother_last_name || $data->deadPepole->mother_id)
                    @php
                        $motherAttachments = $data->deadPepole->motherAttachments ?? collect();
                    @endphp
                    <div class="col-md-6 col-12 mb-3">
                        <div class="{{ \App\Support\DeceasedIdentityIndex::classes($data->deadPepole->mother_id, $deceasedLabels, 'card h-100 shadow-sm border-0') }}">
                            <div class="card-body d-flex flex-column align-items-start" style="direction: rtl;">
                                {{-- تم حذف صورة الأم --}}
                                <div class="info-value mb-1">الأم: {{ $data->deadPepole->mother_first_name ?? '' }} {{ $data->deadPepole->mother_second_name ?? '' }} {{ $data->deadPepole->mother_third_name ?? '' }} {{ $data->deadPepole->mother_last_name ?? '' }}</div>
                                <div class="info-label mb-1">رقم الهوية: <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($data->deadPepole->mother_id, $deceasedLabels) }}">{{ $data->deadPepole->mother_id ?? '-' }}{!! \App\Support\DeceasedIdentityIndex::badge($data->deadPepole->mother_id, $deceasedLabels) !!}</span></div>
                                <div class="info-label mb-1">تاريخ الوفاة: <span class="info-value">{{ $data->deadPepole->mother_death_date ?? '-' }}</span></div>
                                <div class="info-label mb-1">سبب الوفاة: <span class="info-value">{{ optional($data->deadPepole->motherDeathReason)->description ?? '-' }}</span></div>
                                @include('admin.dashboard.records_management.partials.sponsor_organizations', [
                                    'items' => ($cardSponsorOrgs ?? collect())->get((string) $data->deadPepole->mother_id, collect()),
                                ])
                                {{-- مرفقات الأم --}}
                                <div class="mt-2 w-100">
                                    <div class="info-label mb-1">المرفقات:</div>
                                    @if($motherAttachments && count($motherAttachments))
                                        <div class="d-flex flex-wrap">
                                            @foreach($motherAttachments as $att)
                                                @php
                                                    $isImage = Str::endsWith(strtolower($att->stored_file_name), ['jpg','jpeg','png','gif']);
                                                @endphp
                                                <a href="javascript:void(0);" class="open-attachments-modal"
                                                    data-attachments='@json($attachmentPayload($motherAttachments))'
                                                    data-index="{{ $loop->index }}">
                                                    @if($isImage)
                                                        <img src="{{ route('admin.file.show', ['filename' => $att->stored_file_name ?: basename($att->file_path)]) }}"
                                                             class="attachment-thumb"
                                                             alt="مرفق"
                                                             oncontextmenu="return false;"
                                                             ondragstart="return false;"
                                                             style="user-select: none; -webkit-user-select: none;">
                                                    @else
                                                        <span class="attachment-thumb d-flex align-items-center justify-content-center bg-light">
                                                            <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                                                        </span>
                                                    @endif
                                                </a>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-muted">لا يوجد</span>
                                    @endif
                                </div>

                                <div class="mt-2 w-100 d-flex justify-content-center">
                                    @include('admin.dashboard.records_management.partials.copy_person_button', [
                                        'copyLabel' => 'نسخ البيانات',
                                        'copyBtnExtraClass' => 'mother-copy-btn',
                                        'copyBlocks' => [$motherCopyBlock],
                                        'tsvBtnExtraClass' => 'mother-tsv-btn',
                                        'copyTsv' => [$motherTsvRow],
                                        'extraMenuItemsView' => 'admin.dashboard.records_management.partials.ops_common_actions',
                                        'extraMenuItemsData' => [
                                            'viewType' => 'mother',
                                            'personIdentity' => $data->deadPepole->mother_id,
                                            'fileId' => $data->file_id_number,
                                            'personName' => trim(($data->deadPepole->mother_first_name ?? '') . ' ' . ($data->deadPepole->mother_second_name ?? '') . ' ' . ($data->deadPepole->mother_third_name ?? '') . ' ' . ($data->deadPepole->mother_last_name ?? '')),
                                            'exportKey' => 'mother_' . $data->id,
                                            'recordId' => $data->id,
                                            'exportParams' => ['person_type' => 'mother'],
                                            'sponsors' => $personSponsors->get($data->deadPepole->mother_id, collect()),
                                        ],
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
            @endif

            {{-- المتوفون الإضافيون في صفحة العرض --}}
            @if(isset($additionalDeceased) && $additionalDeceased->count() > 0)
                <div class="mt-3">
                    <h6 class="text-danger fw-bold border-bottom pb-2 mb-3">
                        <i class="fas fa-users-slash me-2"></i>متوفون إضافيون
                    </h6>
                    <div class="row">
                        @foreach($additionalDeceased as $adDeceased)
                            <div class="col-md-4 col-12 mb-3">
                                <div class="{{ \App\Support\DeceasedIdentityIndex::classes($adDeceased->person_id, $deceasedLabels, 'card h-100 shadow-sm border border-danger-subtle') }}">
                                    <div class="card-body" style="direction: rtl;">
                                        <div class="fw-bold mb-2">
                                            {{ trim(($adDeceased->first_name ?? '') . ' ' . ($adDeceased->second_name ?? '') . ' ' . ($adDeceased->third_name ?? '') . ' ' . ($adDeceased->last_name ?? '')) ?: '-' }}
                                        </div>
                                        <div class="info-label mb-1">صلة القرابة:
                                            <span class="info-value">{{ $adDeceased->relationship_text ?? $adDeceased->relationship ?? '-' }}</span>
                                        </div>
                                        @if($adDeceased->person_id)
                                            <div class="info-label mb-1">رقم الهوية:
                                                <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($adDeceased->person_id, $deceasedLabels) }}">{{ $adDeceased->person_id }}{!! \App\Support\DeceasedIdentityIndex::badge($adDeceased->person_id, $deceasedLabels) !!}</span>
                                            </div>
                                        @endif
                                        @if($adDeceased->death_date)
                                            <div class="info-label mb-1">تاريخ الوفاة:
                                                <span class="info-value">{{ $adDeceased->death_date }}</span>
                                            </div>
                                        @endif
                                        @include('admin.dashboard.records_management.partials.sponsor_organizations', [
                                            'items' => ($cardSponsorOrgs ?? collect())->get((string) $adDeceased->person_id, collect()),
                                        ])

                                        @php
                                            $adAttachments = $adDeceased->attachments ?? collect();
                                        @endphp
                                        <div class="mt-2 w-100">
                                            <div class="info-label mb-1">المرفقات:</div>
                                            @if($adAttachments->isNotEmpty())
                                                <div class="d-flex flex-wrap">
                                                    @foreach($adAttachments as $att)
                                                        @php
                                                            $isImage = Str::endsWith(strtolower($att->stored_file_name), ['jpg','jpeg','png','gif']);
                                                        @endphp
                                                        <a href="javascript:void(0);" class="open-attachments-modal"
                                                            data-attachments='@json($attachmentPayload($adAttachments))'
                                                            data-index="{{ $loop->index }}">
                                                            @if($isImage)
                                                                <img src="{{ route('admin.file.show', ['filename' => $att->stored_file_name ?: basename($att->file_path)]) }}"
                                                                     class="attachment-thumb"
                                                                     alt="مرفق"
                                                                     oncontextmenu="return false;"
                                                                     ondragstart="return false;"
                                                                     style="user-select: none; -webkit-user-select: none;">
                                                            @else
                                                                <span class="attachment-thumb d-flex align-items-center justify-content-center bg-light">
                                                                    <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                                                                </span>
                                                            @endif
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span class="text-muted">لا يوجد</span>
                                            @endif
                                        </div>

                                        <div class="mt-2 w-100 d-flex justify-content-center">
                                            @include('admin.dashboard.records_management.partials.copy_person_button', [
                                                'copyLabel' => 'نسخ البيانات',
                                                'copyBtnExtraClass' => 'ad-deceased-copy-btn',
                                                'copyBlocks' => [$adDeceasedCopyBlocks[$adDeceased->id] ?? []],
                                                'tsvBtnExtraClass' => 'ad-deceased-tsv-btn',
                                                'copyTsv' => [$adDeceasedTsvRows[$adDeceased->id] ?? []],
                                                'extraMenuItemsView' => 'admin.dashboard.records_management.partials.ops_common_actions',
                                                'extraMenuItemsData' => [
                                                    'viewType' => 'additional_deceased',
                                                    'personIdentity' => $adDeceased->person_id,
                                                    'fileId' => $data->file_id_number,
                                                    'personName' => trim(($adDeceased->first_name ?? '') . ' ' . ($adDeceased->second_name ?? '') . ' ' . ($adDeceased->third_name ?? '') . ' ' . ($adDeceased->last_name ?? '')),
                                                    'exportKey' => 'ad_' . $adDeceased->id,
                                                    'recordId' => $data->id,
                                                    'exportParams' => ['person_type' => 'additional_deceased', 'additional_id' => $adDeceased->id],
                                                    'sponsors' => $personSponsors->get($adDeceased->person_id, collect()),
                                                ],
                                            ])
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

        @if(!$data->deadPepole && (!isset($additionalDeceased) || $additionalDeceased->isEmpty()))
            <p class="text-muted">لا توجد بيانات متوفين.</p>
        @endif
    </div>
</div>

@can('تعديل سجل')
    @include('admin.dashboard.records_management.partials.transfer_member_modal')
@endcan

<div class="modal fade" id="smsRecordLogsModal" tabindex="-1" aria-labelledby="smsRecordLogsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="smsRecordLogsModalLabel">سجل الرسائل المرسلة</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
            </div>
            <div class="modal-body" id="smsRecordLogsModalBody">
                <div class="text-center text-muted py-5">جارٍ تحميل السجل...</div>
            </div>
        </div>
    </div>
</div>

@push('scriptsCode')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var smsLogsModalEl = document.getElementById('smsRecordLogsModal');
    var smsLogsModalBody = document.getElementById('smsRecordLogsModalBody');

    if (smsLogsModalEl && smsLogsModalBody) {
        function loadSmsLogs(url) {
            smsLogsModalBody.innerHTML = '<div class="text-center text-muted py-5">جارٍ تحميل السجل...</div>';
            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-SMS-LOGS-MODAL': '1',
                    'Accept': 'text/html'
                },
                credentials: 'same-origin'
            }).then(function(response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.text();
            }).then(function(html) {
                smsLogsModalBody.innerHTML = html;
                smsLogsModalBody.querySelectorAll('a[href]').forEach(function(link) {
                    link.addEventListener('click', function(event) {
                        if (!link.hasAttribute('href') || link.getAttribute('href').charAt(0) === '#') return;
                        event.preventDefault();
                        loadSmsLogs(link.href);
                    });
                });
            }).catch(function() {
                smsLogsModalBody.innerHTML = '<div class="alert alert-danger">تعذر تحميل سجل الرسائل.</div>';
            });
        }

        document.addEventListener('click', function(event) {
            var smsLogsLink = event.target && event.target.closest
                ? event.target.closest('[data-sms-record-logs-open]')
                : null;
            if (!smsLogsLink) {
                return;
            }

            event.preventDefault();
            loadSmsLogs(smsLogsLink.href);

            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(smsLogsModalEl).show();
            } else if (window.jQuery && typeof window.jQuery.fn.modal === 'function') {
                window.jQuery(smsLogsModalEl).modal('show');
            } else {
                smsLogsModalEl.classList.add('show');
                smsLogsModalEl.style.display = 'block';
                smsLogsModalEl.removeAttribute('aria-hidden');
                document.body.classList.add('modal-open');
            }
        });
    }

    // ====================================================================
    // معالج زر مشاهدة المزيد (AJAX)
    // ====================================================================
    document.querySelectorAll('.view-more-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();

            const type = this.getAttribute('data-type');
            const personId = this.getAttribute('data-person-id');
            const fileId = this.getAttribute('data-file-id');
            const personName = this.getAttribute('data-person-name');

            // عرض مؤشر التحميل
            Swal.fire({
                title: 'جاري التحميل...',
                html: 'يتم جلب البيانات الإضافية',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            // إرسال طلب AJAX
            fetch('{{ route("admin.records.management.getAdditionalInfo") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    type: type,
                    person_id: personId,
                    file_id: fileId
                })
            })
            .then(response => response.json())
            .then(data => {
                Swal.close();
                window.showAdditionalInfoModal(data, personName, type);
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'حدث خطأ أثناء جلب البيانات'
                });
            });
        });
    });

    // =====================================================================
    // تعديل مباشر في المكان (Inline Edit) - بدون فتح أي مودال جديد
    // يعمل داخل مودال SweetAlert وخارجه على حدٍّ سواء
    // =====================================================================
    const _UPDATE_URL  = '{{ route("admin.records.management.updatePortalField") }}';
    const _CSRF        = '{{ csrf_token() }}';

    // إشعار خفيف لا يغلق مودال SweetAlert المفتوح
    function _showToast(message, type) {
        const colors = { success: '#28a745', error: '#dc3545', warning: '#ffc107' };
        const t = document.createElement('div');
        t.textContent = message;
        t.style.cssText =
            'position:fixed; top:18px; left:50%; transform:translateX(-50%);' +
            'background:' + (colors[type] || '#333') + '; color:#fff; padding:10px 22px;' +
            'border-radius:8px; font-size:0.95rem; z-index:999999;' +
            'box-shadow:0 4px 14px rgba(0,0,0,0.25); direction:rtl; white-space:nowrap;' +
            'animation:_fadeInOut 1.8s ease forwards;';
        if (!document.getElementById('_toastStyle')) {
            const s = document.createElement('style');
            s.id = '_toastStyle';
            s.textContent = '@keyframes _fadeInOut{0%{opacity:0;top:8px}15%{opacity:1;top:18px}75%{opacity:1;top:18px}100%{opacity:0;top:8px}}';
            document.head.appendChild(s);
        }
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 1900);
    }

    // خيارات الحقول التي تحتوي على قيم محددة مسبقاً (Enum / Lookup)
    // المصفوفة: القيمة = النص (نفس الشيء يُرسَل للخادم)
    // الكائن  : id → نص (في حقول العلاقات يُرسَل النص لا الـ id)
    const FIELD_OPTIONS = {
        'field_housing_status':        ['ممتاز','جيد','سيء'],
        'field_housing_type':          ['ملك','ايجار','عند الاقارب','خيمة','مستضاف'],
        'field_data_city':             ['غزة','شمال غزة','جباليا','جباليا البلد','بيت حانون','بيت لاهيا','الشاطئ','دير البلح','ديرالبلح','البريج','المغازي','النصيرات','الزهراء','الزوايدة','القرارة','خان يونس','خان يونس- البلد','خانيونس البيوك','خانيونس الشرقية','رفح','رفح البلد','رفح البيوك','رفح الشرقية','رفح الغربية','الوسطى','وادي غزة','بني سهيله','تل السلطان','مصبح','وادي السلقه','شوكة الصوفي','عبسان الجديدة','عبسان الكبيرة','قاع القرين','خربة العدس','خزاعة','جحر الديك'],
        'field_grade':                 ['ثانوي','اعدادي','ابتدائي','بستان','خريج','غير متعلم'],
        'field_student_level':         ['ممتاز','جيد جدًا','جيد','متوسط','ضعيف'],
        'field_weakness_reason':       ['لا يوجد','ظروف نفسية','ظروف مادية','انقطاع عن الدراسة','صعوبات تعلم','مرض'],
        'field_health_status':         ['سليم','مريض','مريض مزمن','معاق'],
        'field_guardian_health':       ['سليم','مريض','مريض مزمن','معاق'],
        'field_living_mother_health_status': ['سليم','مريض','مريض مزمن','معاق'],
        'field_orphan_needs':          ['احتياجات تعليمية','احتياجات غذائية','احتياجات سكن','احتياجات ملبس','احتياجات طارئة','احتياجات تقنية'],
        'field_creativity_aspects':    ['الرياضة والأنشطة الحركية','الأشغال اليدوية والحِرَف','الرسم والتلوين','التمثيل والمسرح','مساعدة الآخرين','التفكير وحل الألغاز','الإلقاء والتعبير','تعلم مهارات حياتية','استخدام الحاسوب','العمل الجماعي والتعاون'],
        'field_psychological_state':   ['مستقرة','قلق','اكتئاب','صدمة نفسية','بحاجة متابعة'],
        'field_behavioral_state':      ['جيدة','طبيعية','انطوائية','فرط حركة','عدوانية'],
        'field_orphan_behavior':       ['ملتزم','متوسط','غير منضبط'],
        'field_religious_commitment':  ['ملتزم','متوسط','ضعيف'],
        'field_quran_memorization':    ['لا يحفظ','جزء','2-5 أجزاء','أكثر من 5 أجزاء'],
        'field_prayer_commitment':     ['دائمًا','أحيانًا','نادرًا'],
        'field_sponsorship_impact':    ['إيجابي جدًا','إيجابي','متوسط','ضعيف'],
        'field_mother_status':         ['حية','متوفية'],
        'field_tent_school':           ['نعم','لا'],
        'field_receives_treatment':    ['نعم','لا'],
        'field_family_sick_member':    ['نعم','لا'],
        'field_guardian_job':          ['لا يعمل','عامل','موظف حكومي','موظف مؤسسات أهلية'],
        'field_guardian_relationship': ['الأم','جد/جدة جهة الأب','جد/جدة جهة الأم','الأخ/ت','عم/عمة','خال/خالة','ابن عم','زوجة الاب','زوج العمة','أخرى'],
        'field_data_relationship':     ['الأم','جد/جدة جهة الأب','جد/جدة جهة الأم','الأخ/ت','عم/عمة','خال/خالة','ابن عم','زوجة الاب','زوج العمة','أخرى'],
    };

    function _doInlineEdit(recordId, containerEl) {
        // تجنُّب فتح تعديلين في نفس الوقت على نفس الحقل
        if (containerEl.classList.contains('editing')) return;
        containerEl.classList.add('editing');

        const spanEl      = containerEl.querySelector('.field-display-value');
        const pencilEl    = containerEl.querySelector('.fa-pencil-alt');
        const currentText = spanEl ? spanEl.textContent.trim() : '';
        const inputVal    = currentText === '-' ? '' : currentText;

        // تحديد مفتاح الحقل لمعرفة إن كان له قيم محددة مسبقاً
        const fieldKey = containerEl.dataset.fieldKey || '';
        const options  = FIELD_OPTIONS[fieldKey];

        // إخفاء العرض الحالي
        if (spanEl)   spanEl.style.display   = 'none';
        if (pencilEl) pencilEl.style.display = 'none';
        containerEl.style.cursor = 'default';
        containerEl.onclick      = null;

        // ——— بناء عناصر التعديل ———
        const wrapper = document.createElement('div');
        wrapper.style.cssText = 'width:100%; display:flex; flex-direction:column; gap:4px;';

        let inputEl;
        if (options && options.length > 0) {
            // بناء <select> للحقول ذات القيم المحددة مسبقاً
            inputEl = document.createElement('select');
            inputEl.style.cssText =
                'width:100%; padding:4px 8px; font-size:0.9rem; border:1.5px solid #007bff;' +
                'border-radius:4px; direction:rtl; outline:none; box-sizing:border-box; background:#fff;';

            // خيار فارغ
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = '-- اختر --';
            inputEl.appendChild(emptyOpt);

            for (const val of options) {
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = val;
                if (val === inputVal) opt.selected = true;
                inputEl.appendChild(opt);
            }
        } else {
            // بناء <textarea> للحقول النصية الحرة
            inputEl = document.createElement('textarea');
            inputEl.value = inputVal;
            inputEl.rows  = 2;
            inputEl.style.cssText =
                'width:100%; padding:4px 8px; font-size:0.9rem; border:1.5px solid #007bff;' +
                'border-radius:4px; direction:rtl; resize:vertical; outline:none; box-sizing:border-box;';
        }

        const btnRow = document.createElement('div');
        btnRow.style.cssText = 'display:flex; gap:4px; justify-content:flex-end;';

        const saveBtn = document.createElement('button');
        saveBtn.type  = 'button';
        saveBtn.innerHTML = '<i class="fas fa-check" style="color:#fff;"></i>';
        saveBtn.title = 'حفظ (Ctrl+Enter)';
        saveBtn.style.cssText =
            'background:#28a745; color:#fff; border:none; border-radius:5px;' +
            'padding:5px 14px; cursor:pointer; font-size:1rem; line-height:1;';

        const cancelBtn = document.createElement('button');
        cancelBtn.type  = 'button';
        cancelBtn.innerHTML = '<i class="fas fa-times" style="color:#fff;"></i>';
        cancelBtn.title = 'إلغاء (Esc)';
        cancelBtn.style.cssText =
            'background:#dc3545; color:#fff; border:none; border-radius:5px;' +
            'padding:5px 14px; cursor:pointer; font-size:1rem; line-height:1;';

        btnRow.append(saveBtn, cancelBtn);
        wrapper.append(inputEl, btnRow);
        containerEl.appendChild(wrapper);
        inputEl.focus();

        // ——— استعادة العرض الأصلي ———
        function restore() {
            if (!containerEl.contains(wrapper)) return;
            containerEl.removeChild(wrapper);
            if (spanEl)   spanEl.style.display   = '';
            if (pencilEl) pencilEl.style.display = '';
            containerEl.style.cursor = 'pointer';
            containerEl.onclick = function(){ _doInlineEdit(recordId, containerEl); };
            containerEl.classList.remove('editing');
        }

        cancelBtn.addEventListener('click', function(e) { e.stopPropagation(); restore(); });

        // ——— حفظ ———
        function doSave() {
            const newValue = inputEl.value;
            saveBtn.disabled = cancelBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin" style="color:#fff;"></i>';

            fetch(_UPDATE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': _CSRF },
                body: JSON.stringify({ record_id: recordId, new_value: newValue })
            })
            .then(r => r.json())
            .then(json => {
                if (json.success) {
                    if (spanEl) spanEl.textContent = newValue.trim() || '-';
                    // تحديث بيانات السياق إن وُجدت (للمودال)
                    const ctx = window._portalModalCtx;
                    if (ctx && ctx.data && ctx.data.portal_fields) {
                        const f = ctx.data.portal_fields.find(f => f.record_id == recordId);
                        if (f) f.value = newValue;
                    }
                    restore();
                    _showToast('تم الحفظ بنجاح ✓', 'success');
                } else {
                    saveBtn.disabled = cancelBtn.disabled = false;
                    saveBtn.innerHTML = '<i class="fas fa-check" style="color:#fff;"></i>';
                    _showToast(json.message || 'حدث خطأ', 'error');
                }
            })
            .catch(() => {
                saveBtn.disabled = cancelBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fas fa-check" style="color:#fff;"></i>';
                _showToast('خطأ في الاتصال بالخادم', 'error');
            });
        }

        saveBtn.addEventListener('click', function(e) { e.stopPropagation(); doSave(); });
        inputEl.addEventListener('keydown', function(e) {
            if (e.key === 'Escape')                { e.preventDefault(); restore(); }
            if (e.key === 'Enter' && e.ctrlKey)    { e.preventDefault(); doSave(); }
        });
    }

    // واجهتان عامتان (onclick في HTML يستدعيهما)
    window.editPortalField = function(recordId, el) { _doInlineEdit(recordId, el); };
    window.editServerField = function(recordId, el) { _doInlineEdit(recordId, el); };

    // سياق المودال الأصلي
    window._portalModalCtx = { data: null, personName: null, type: null };
    const DECEASED_LABELS = @json($deceasedLabels);
    // الطباعة مطابقة لـ window.deceasedNormalize في deceased-highlight.js (الملف يُحمَّل في الـ layout)
    const deceasedLabelFor = (identity) => DECEASED_LABELS[window.deceasedNormalize(identity)] || '';

    window.showAdditionalInfoModal = function(data, personName, type) {
        // حفظ السياق
        window._portalModalCtx = { data, personName, type };

        let htmlContent = '<div style="direction: rtl; text-align: right; max-height: 75vh; overflow-y: auto; padding: 10px;">';

        // عرض البيانات الإضافية
        if (data.portal_fields && data.portal_fields.length > 0) {
            htmlContent += '<h5 class="mb-3" style="color: #495057; border-bottom: 2px solid #007bff; padding-bottom: 8px;">البيانات الإضافية <small style="font-size:0.75rem; color:#007bff;">(انقر على القيمة لتعديلها)</small></h5>';
            htmlContent += '<div class="row mb-4">';
            data.portal_fields.forEach(field => {
                const displayVal = field.value || '-';
                htmlContent += `
                    <div class="col-md-4 col-sm-6 col-12 mb-2">
                        <div class="info-label" style="color: #888; font-size: 0.95rem;">${field.key}</div>
                        <div class="info-value portal-editable-field"
                             data-field-key="${field.original_key}"
                             style="font-weight: bold; color: #222; cursor: pointer; display: flex; align-items: center; gap: 5px;"
                             onclick="editPortalField(${field.record_id}, this)"
                             title="انقر للتعديل">
                            <span class="field-display-value">${displayVal}</span>
                            <i class="fas fa-pencil-alt" style="font-size:0.7rem; color:#007bff; opacity:0.55; flex-shrink:0;"></i>
                        </div>
                    </div>
                `;
            });
            htmlContent += '</div>';
        } else {
            htmlContent += '<p class="text-muted mb-3">لا توجد بيانات إضافية</p>';
        }

        // عرض معلومات الكفالة
        if (data.sponsorships && data.sponsorships.length > 0) {
            htmlContent += '<h5 class="mb-3 mt-3" style="color: #495057; border-bottom: 2px solid #28a745; padding-bottom: 8px;">معلومات الكفالة</h5>';
            data.sponsorships.forEach((sponsorship, index) => {
                const roleColor = sponsorship.role === 'معيل' ? '#28a745' : '#007bff';
                const roleBadge = sponsorship.role === 'معيل' ? 'bg-success' : 'bg-primary';
                const deceasedLabel = deceasedLabelFor(sponsorship.identity_number);

                htmlContent += `
                    <div class="card mb-3${deceasedLabel ? ' is-deceased' : ''}" style="border: 2px solid ${roleColor}; border-radius: 10px;${deceasedLabel ? '' : ' background: #f8f9fa;'}">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0" style="color: ${roleColor}; font-weight: bold;">
                                    <i class="bi bi-person-badge"></i>
                                    معلومات الكفالة ${index + 1}
                                </h6>
                                <span class="badge ${roleBadge}" style="font-size: 0.9rem;">الدور: ${sponsorship.role}</span>
                                ${deceasedLabel ? `<span class="deceased-badge">${deceasedLabel}</span>` : ''}
                            </div>
                            <div class="row">
                                ${sponsorship.internal_file_number ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">رقم الملف الداخلي</div><div class="info-value">${sponsorship.internal_file_number}</div></div>` : ''}
                                ${sponsorship.external_file_number ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">رقم الملف الخارجي</div><div class="info-value">${sponsorship.external_file_number}</div></div>` : ''}
                                ${sponsorship.sponsorship_type ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">نوع الكفالة</div><div class="info-value" style="color: #28a745; font-weight: bold;">${sponsorship.sponsorship_type}</div></div>` : ''}
                                ${sponsorship.sponsorship_status ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">حالة الكفالة</div><div class="info-value" style="color: #007bff; font-weight: bold;">${sponsorship.sponsorship_status}</div></div>` : ''}
                                ${sponsorship.start_date ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">تاريخ بداية الكفالة</div><div class="info-value">${sponsorship.start_date}</div></div>` : ''}
                                ${sponsorship.end_date ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">تاريخ نهاية الكفالة</div><div class="info-value">${sponsorship.end_date}</div></div>` : ''}
                                ${sponsorship.duration_months ? `<div class="col-md-6 col-sm-6 col-12 mb-2"><div class="info-label">مدة الكفالة</div><div class="info-value">${sponsorship.duration_months} شهر</div></div>` : ''}
                            </div>
                            ${sponsorship.sponsors && sponsorship.sponsors.length > 0 ? `
                                <div class="mt-3 p-2" style="background: white; border-radius: 6px; border: 1px solid #dee2e6;">
                                    <div class="info-label mb-2">الجمعيات الكافلة:</div>
                                    <div>
                                        ${sponsorship.sponsors.map(s => `<span class="badge bg-primary me-1 mb-1" style="font-size: 0.85rem;">${s}</span>`).join('')}
                                    </div>
                                </div>
                            ` : ''}
                            ${sponsorship.notes ? `
                                <div class="mt-3">
                                    <div class="info-label mb-1">ملاحظات:</div>
                                    <div class="p-2" style="background: white; border-radius: 6px; border: 1px solid #dee2e6;">
                                        ${sponsorship.notes}
                                    </div>
                                </div>
                            ` : ''}
                        </div>
                    </div>
                `;
            });
        } else {
            htmlContent += '<div class="alert alert-info" role="alert" style="direction: rtl;">لا توجد معلومات كفالة لهذا الشخص</div>';
        }

        htmlContent += '</div>';

        Swal.fire({
            title: `<strong>${personName}</strong>`,
            html: htmlContent,
            width: '95%',
            heightAuto: false,
            confirmButtonText: 'إغلاق',
            showCloseButton: true,
            customClass: {
                popup: 'swal-rtl swal-fullscreen',
                confirmButton: 'btn btn-primary',
                container: 'swal-fullscreen-container'
            }
        });
    }

    // ====================================================================
    // معالج زر اعتماد الحساب البنكي
    // ====================================================================
    document.querySelectorAll('.approve-bank-account-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();

            const accountId = this.getAttribute('data-account-id');
            const guardianFileId = this.getAttribute('data-guardian-file-id');
            const originalHtml = this.innerHTML;

            // تعطيل الزر مؤقتاً
            this.disabled = true;
            this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>جاري الاعتماد...';

            // إرسال طلب AJAX
            fetch('{{ route("admin.records.management.approveBankAccount") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    account_id: accountId,
                    guardian_file_id: guardianFileId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // تحديث جميع الأزرار: إعادتها للحالة الافتراضية (غير معتمد)
                    document.querySelectorAll('.approve-bank-account-btn').forEach(function(otherBtn) {
                        otherBtn.classList.remove('btn-dark-green');
                        otherBtn.classList.add('btn-outline-success');
                        otherBtn.innerHTML = '<i class="fas fa-check me-1"></i>اعتماد الحساب';
                        otherBtn.disabled = false;
                    });

                    // تحديث الزر الحالي فقط (أخضر غامق ومعطل)
                    this.classList.remove('btn-outline-success');
                    this.classList.add('btn-dark-green');
                    this.innerHTML = '<i class="fas fa-check-circle me-1"></i>حساب معتمد';
                    this.disabled = true;

                    // عرض رسالة نجاح
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الاعتماد',
                        text: data.message,
                        timer: 2000,
                        showConfirmButton: false
                    });
                } else {
                    this.innerHTML = originalHtml;
                    this.disabled = false;

                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: data.message || 'حدث خطأ أثناء اعتماد الحساب'
                    });
                }
            })
            .catch(error => {
                this.innerHTML = originalHtml;
                this.disabled = false;

                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'حدث خطأ أثناء اعتماد الحساب البنكي'
                });
            });
        });
    });

    // ====================================================================
    // دعم جميع مناطق المرفقات (الرئيسية، أفراد الأسرة، المتوفين)
    // ====================================================================
    document.querySelectorAll('.open-attachments-modal').forEach(function(el) {
        el.addEventListener('click', function(e) {
            e.preventDefault();
            let attachments = [];
            try {
                attachments = JSON.parse(this.getAttribute('data-attachments'));
            } catch {}
            let index = parseInt(this.getAttribute('data-index')) || 0;
            showAttachmentsModal(attachments, index);
        });
    });

    const ATTACHMENT_ENHANCE_URL = @json(url('admin/records-management/enhance-attachment'));
    const ATTACHMENT_ENHANCE_STATUS_URL = @json(url('admin/records-management/enhancement-status'));
    const ATTACHMENT_ROTATE_URL = @json(url('admin/records-management/rotate-attachment'));
    const ATTACHMENT_CSRF = @json(csrf_token());
    const CAN_ENHANCE_ATTACHMENTS = @json(\Illuminate\Support\Facades\Gate::allows('تعديل سجل'));
    const attachmentPolling = new Set();

    function withAttachmentVersion(url, version) {
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'v=' + encodeURIComponent(version);
    }

    function refreshAttachmentImages(oldUrl, version) {
        document.querySelectorAll('img').forEach(function(img) {
            const src = img.getAttribute('src') || '';
            if (src === oldUrl || src.indexOf(oldUrl + '?') === 0) {
                img.setAttribute('src', withAttachmentVersion(oldUrl, version));
            }
        });
    }

    function rotateAttachmentImage(att, button) {
        if (button.getAttribute('data-busy') === '1') {
            return;
        }
        const label = button.innerHTML;
        button.setAttribute('data-busy', '1');
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> جارٍ التدوير...';

        fetch(ATTACHMENT_ROTATE_URL + '/' + att.id, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': ATTACHMENT_CSRF }
        })
        .then(function(response) { return response.json().catch(function() { return {}; }); })
        .then(function(data) {
            if (data.success) {
                refreshAttachmentImages(att.file_path, data.version);
                _showToast(data.message || 'تم تدوير المرفق', 'success');
            } else {
                _showToast(data.message || 'تعذّر تدوير المرفق', 'error');
            }
        })
        .catch(function() {
            _showToast('حدث خطأ أثناء طلب التدوير', 'error');
        })
        .finally(function() {
            button.removeAttribute('data-busy');
            button.disabled = false;
            button.innerHTML = label;
        });
    }

    function startAttachmentEnhancement(att, button) {
        if (attachmentPolling.has(att.id)) {
            return;
        }
        attachmentPolling.add(att.id);
        att.enhancement_status = 'queued';
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> جارٍ التحسين...';

        fetch(ATTACHMENT_ENHANCE_URL + '/' + att.id, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': ATTACHMENT_CSRF }
        })
        .then(function(response) { return response.json().catch(function() { return {}; }); })
        .then(function(data) {
            if (data.status === 'queued' || data.status === 'processing') {
                pollAttachmentEnhancement(att, button);
                return;
            }
            attachmentPolling.delete(att.id);
            button.disabled = false;
            button.innerHTML = '<i class="bi bi-magic"></i> تحسين المستند';
            _showToast(data.message || 'تعذر بدء التحسين', 'error');
        })
        .catch(function() {
            attachmentPolling.delete(att.id);
            button.disabled = false;
            button.innerHTML = '<i class="bi bi-magic"></i> تحسين المستند';
            _showToast('حدث خطأ أثناء إرسال طلب التحسين', 'error');
        });
    }

    function pollAttachmentEnhancement(att, button) {
        let attempts = 0;
        const finish = function() {
            attachmentPolling.delete(att.id);
            if (button) {
                button.disabled = false;
                button.innerHTML = '<i class="bi bi-magic"></i> تحسين المستند';
            }
        };
        const tick = function() {
            attempts++;
            fetch(ATTACHMENT_ENHANCE_STATUS_URL + '/' + att.id, { headers: { 'Accept': 'application/json' } })
                .then(function(response) { return response.json().catch(function() { return {}; }); })
                .then(function(data) {
                    if (data.status === 'queued' || data.status === 'processing') {
                        if (attempts >= 40) {
                            finish();
                            _showToast('التحسين ما زال جارياً، أعد فتح المرفقات لاحقاً', 'warning');
                            return;
                        }
                        setTimeout(tick, 2500);
                        return;
                    }
                    finish();
                    att.enhancement_status = data.status;
                    if (data.status === 'enhanced') {
                        const base = String(att.file_path).split('?')[0];
                        refreshAttachmentImages(base, data.version);
                        document.querySelectorAll('#attachmentActions a[href]').forEach(function(link) {
                            const href = link.getAttribute('href') || '';
                            if (href === base || href.indexOf(base + '?') === 0) {
                                link.setAttribute('href', withAttachmentVersion(base, data.version));
                            }
                        });
                        att.file_path = withAttachmentVersion(base, data.version);
                        _showToast('تم تحسين المستند بنجاح', 'success');
                    } else if (data.status === 'unchanged') {
                        _showToast('لم يلزم تحسين هذا المستند', 'warning');
                    } else if (data.status === 'failed') {
                        _showToast('تعذر تحسين المستند، بقي الملف كما هو', 'error');
                    }
                })
                .catch(function() {
                    finish();
                    _showToast('انتهت متابعة حالة التحسين', 'error');
                });
        };
        setTimeout(tick, 1500);
    }

    function showAttachmentsModal(attachments, activeIndex) {
        const modalContent = document.getElementById('attachmentsModalContent');
        const preview = document.getElementById('attachmentPreview');
        const actions = document.getElementById('attachmentActions');
        modalContent.innerHTML = '';
        preview.innerHTML = '';
        actions.innerHTML = '';

        attachments.forEach(function(att, idx) {
            let isImage = /\.(jpg|jpeg|png|gif)$/i.test(att.stored_file_name);
            let thumb = '';
            if(isImage) {
                thumb = `<img src="${att.file_path}" class="attachment-thumb" style="cursor:pointer;" data-preview-index="${idx}" alt="مرفق" oncontextmenu="return false;" ondragstart="return false;">`;
            } else {
                thumb = `<span class="attachment-thumb d-flex align-items-center justify-content-center bg-light" style="cursor:pointer;" data-preview-index="${idx}">
                    <i class="bi bi-file-earmark-pdf" style="font-size: 1.5rem; color: #d9534f;"></i>
                </span>`;
            }
            modalContent.innerHTML += `<a href="javascript:void(0);" data-preview-index="${idx}" class="me-2">${thumb}</a>`;
        });

        function renderActions(idx) {
            const att = attachments[idx];
            const isImage = /\.(jpg|jpeg|png|gif)$/i.test(att.stored_file_name || '');
            actions.innerHTML = '';

            if (isImage) {
                const openLink = document.createElement('a');
                openLink.className = 'btn btn-sm btn-outline-primary';
                openLink.href = att.file_path;
                openLink.target = '_blank';
                openLink.rel = 'noopener';
                openLink.innerHTML = '<i class="bi bi-box-arrow-up-right"></i> فتح في تبويب جديد';
                actions.appendChild(openLink);
            }

            if (isImage && CAN_ENHANCE_ATTACHMENTS) {
                const rotateButton = document.createElement('button');
                rotateButton.type = 'button';
                rotateButton.className = 'btn btn-sm btn-outline-secondary';
                rotateButton.innerHTML = '<i class="bi bi-arrow-clockwise"></i> تدوير 90°';
                rotateButton.addEventListener('click', function() {
                    rotateAttachmentImage(att, rotateButton);
                });
                actions.appendChild(rotateButton);
            }

            if (att.is_document && isImage && CAN_ENHANCE_ATTACHMENTS) {
                const enhanceButton = document.createElement('button');
                enhanceButton.type = 'button';
                enhanceButton.className = 'btn btn-sm btn-success';
                enhanceButton.innerHTML = '<i class="bi bi-magic"></i> تحسين المستند';
                enhanceButton.addEventListener('click', function() {
                    startAttachmentEnhancement(att, enhanceButton);
                });
                actions.appendChild(enhanceButton);

                if ((att.enhancement_status === 'queued' || att.enhancement_status === 'processing')
                    && !attachmentPolling.has(att.id)) {
                    attachmentPolling.add(att.id);
                    enhanceButton.disabled = true;
                    enhanceButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> جارٍ التحسين...';
                    pollAttachmentEnhancement(att, enhanceButton);
                }
            }
        }

        function renderPreview(idx) {
            let att = attachments[idx];
            let isImage = /\.(jpg|jpeg|png|gif)$/i.test(att.stored_file_name);

            if(isImage) {
                preview.innerHTML = `<img src="${att.file_path}" class="modal-img-preview" alt="مرفق" oncontextmenu="return false;" ondragstart="return false;">`;
            } else {
                preview.innerHTML = `
                    <div class="text-center">
                        <div class="mb-3">
                            <i class="bi bi-file-earmark-pdf" style="font-size: 4rem; color: #d9534f;"></i>
                        </div>
                        <h5>${att.stored_file_name}</h5>
                        <a href="${att.file_path}" target="_blank" class="btn btn-primary">
                            <i class="bi bi-eye"></i> عرض الملف
                        </a>
                    </div>
                `;
            }
            renderActions(idx);
        }

        renderPreview(activeIndex);

        modalContent.querySelectorAll('[data-preview-index]').forEach(function(el) {
            el.addEventListener('click', function() {
                renderPreview(parseInt(this.getAttribute('data-preview-index')));
            });
        });

        var modal = new bootstrap.Modal(document.getElementById('attachmentsModal'));
        modal.show();
    }
});

// «تصدير التقرير»: البناء دائماً في الخلفية، والتنزيل يبدأ تلقائياً في نفس الصفحة.
(function() {
    const CSRF = @json(csrf_token());
    const STATUS_URL = @json(route('admin.records.management.familyReportExportStatus'));
    const START_URL = @json(route('admin.records.management.exportFamilyReport', ['id' => '__RECORD__']));
    const IDLE_LABEL = 'تصدير التقرير';
    const POLL_MS = 2000;
    const QUEUE_HINT_AFTER_MS = 20000;
    const GIVE_UP_AFTER_MS = 10 * 60 * 1000;

    // status_key -> { btns: Set, startedAt, timer } — بناء واحد لكل (شخص + جمعية).
    const builds = {};

    function paint(btn, busy, text) {
        btn.disabled = Boolean(busy);
        btn.innerHTML = busy
            ? '<span class="spinner-border spinner-border-sm"></span> <span class="export-report-label"></span>'
            : '<i class="bi bi-file-earmark-pdf"></i> <span class="export-report-label"></span>';
        btn.querySelector('.export-report-label').textContent = text;
    }

    function show(key, busy, text) {
        const state = builds[key];
        if (state) { state.btns.forEach(function(b) { paint(b, busy, text); }); }
    }

    function end(key, text, revertAfterMs) {
        const state = builds[key];
        const btns = state ? Array.from(state.btns) : [];
        stop(key);
        btns.forEach(function(b) { paint(b, false, text); });
        if (revertAfterMs) {
            setTimeout(function() {
                btns.forEach(function(b) { if (!b.disabled) { paint(b, false, IDLE_LABEL); } });
            }, revertAfterMs);
        }
    }

    function paramsOf(btn) {
        let params = {};
        try { params = JSON.parse(btn.getAttribute('data-params') || '{}'); } catch (e) { params = {}; }
        const personKey = btn.getAttribute('data-export-key') || btn.getAttribute('data-member-id');
        const sponsorSelect = personKey ? document.getElementById('sponsor_select_' + personKey) : null;
        if (sponsorSelect && sponsorSelect.value) {
            params.sponsor_id = sponsorSelect.value;
        }
        return params;
    }

    async function asJson(url, options) {
        let res;
        try {
            res = await fetch(url, options);
        } catch (e) {
            throw new Error('تعذّر التواصل مع الخادم');
        }
        if (res.redirected) {
            throw new Error('انتهت الجلسة، أعد تسجيل الدخول ثم حاول مجدداً');
        }
        let data;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error('انتهت الجلسة أو وصل رد غير متوقع من الخادم');
        }
        return { status: res.status, data: data || {} };
    }

    function download(url) {
        const link = document.createElement('a');
        link.href = url;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    function stop(key) {
        const state = builds[key];
        if (state && state.timer) { clearInterval(state.timer); }
        delete builds[key];
    }

    async function tick(key) {
        const state = builds[key];
        if (!state) { return; }

        if (Date.now() - state.startedAt > GIVE_UP_AFTER_MS) {
            end(key, 'استغرق البناء وقتاً طويلاً، حاول مجدداً', 6000);
            return;
        }

        let out;
        try {
            out = await asJson(STATUS_URL + '?key=' + encodeURIComponent(key), { headers: { 'Accept': 'application/json' } });
        } catch (e) {
            end(key, e.message, 6000);
            return;
        }

        if (builds[key] !== state) { return; }

        const payload = out.data.status || {};

        if (payload.stage === 'completed') {
            const url = out.data.download_url;
            if (!url) {
                end(key, 'الملف لم يعد متاحاً، اطلب التقرير من جديد', 6000);
                return;
            }
            end(key, 'يبدأ التنزيل الآن…', 4000);
            download(url);
            return;
        }

        if (payload.stage === 'failed' || out.status === 404) {
            end(key, payload.message || out.data.message || 'تعذّر بناء التقرير', 8000);
            return;
        }

        const waitingTooLong = Date.now() - state.startedAt > QUEUE_HINT_AFTER_MS;
        show(key, true, payload.stage === 'running' ? 'جارٍ بناء التقرير…'
            : (waitingTooLong ? 'في انتظار عامل الطابور…' : 'تم إرسال الطلب للطابور…'));
    }

    function follow(btn, key) {
        if (!builds[key]) {
            builds[key] = { btns: new Set(), startedAt: Date.now(), timer: setInterval(function() { tick(key); }, POLL_MS) };
        }
        builds[key].btns.add(btn);
        paint(btn, true, 'تم إرسال الطلب للطابور…');
        tick(key);
    }

    async function start(btn) {
        const recordId = btn.getAttribute('data-record-id');
        if (!recordId) { return; }

        const params = paramsOf(btn);
        paint(btn, true, 'جارٍ إرسال الطلب…');

        let out;
        try {
            out = await asJson(START_URL.replace('__RECORD__', encodeURIComponent(recordId)), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(params)
            });
        } catch (e) {
            paint(btn, false, e.message);
            setTimeout(function() { if (!btn.disabled) { paint(btn, false, IDLE_LABEL); } }, 6000);
            return;
        }

        const key = out.data.status_key;
        if (!key) {
            paint(btn, false, out.data.message || 'تعذّر بدء بناء التقرير');
            setTimeout(function() { if (!btn.disabled) { paint(btn, false, IDLE_LABEL); } }, 6000);
            return;
        }

        // 409 = بناء جارٍ لنفس الشخص، ننضم إليه بدل تكراره.
        follow(btn, key);
    }

    document.addEventListener('click', function(ev) {
        const btn = ev.target.closest ? ev.target.closest('button.export-report-btn') : null;
        if (!btn) { return; }
        ev.preventDefault();
        if (btn.disabled) { return; }
        start(btn);
    });
})();
</script>
<script>
// أزرار «إضافة إلى قائمة الوفيات»: مفوَّض على document فلا يتعلّق بترتيب تحميل البطاقات
(function () {
    const CSRF = @json(csrf_token());
    const STORE_URL = @json(route('civil-registry.deaths.store'));
    const DEATHS_URL = @json(route('civil-registry.deaths.index'));
    const IDLE_HTML = '<i class="bi bi-plus-circle"></i> إضافة إلى قائمة الوفيات';
    const DONE_HTML = '<i class="bi bi-check2-circle"></i> في قائمة الوفيات';

    function paint(btn, html, busy) {
        btn.innerHTML = html;
        btn.disabled = Boolean(busy);
    }

    async function asJson(url, options) {
        let res;
        try {
            res = await fetch(url, options);
        } catch (e) {
            throw new Error('تعذّر التواصل مع الخادم');
        }
        if (res.redirected) {
            throw new Error('انتهت الجلسة، أعد تسجيل الدخول ثم حاول مجدداً');
        }
        let data;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error('استجابة غير متوقعة من الخادم');
        }
        if (!data || typeof data !== 'object') {
            throw new Error('استجابة غير متوقعة من الخادم');
        }
        return data;
    }

    async function save(btn) {
        const identity = btn.getAttribute('data-identity');
        const name = (btn.getAttribute('data-name') || '').trim();
        const label = name || identity;

        const question = 'سيُضاف «' + label + '» (الهوية ' + identity + ') إلى قائمة الوفيات،'
            + ' وسيُوسم في السجل المدني فوراً كمتوفى أو يُنشأ له سجل متوفى إن لم يكن مسجّلاً. متابعة؟';
        if (!window.confirm(question)) { return; }

        paint(btn, 'جارٍ الحفظ…', true);

        let out;
        try {
            out = await asJson(STORE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ identity_number: identity, name: name, status: 'متوفى' })
            });
        } catch (e) {
            paint(btn, IDLE_HTML, false);
            Swal.fire({ icon: 'error', title: 'لم تُضف الوفاة', text: e.message });
            return;
        }

        // 403 من صلاحية أو تحقّق مرفوض: لا مفتاح success، فخطأ الخادم يُعرض كما جاء
        if (out.success !== true) {
            paint(btn, IDLE_HTML, false);
            const detail = out.errors ? Object.values(out.errors).flat().join('، ') : '';
            Swal.fire({
                icon: 'error',
                title: 'لم تُضف الوفاة',
                text: [out.message, detail].filter(Boolean).join(' — ')
            });
            return;
        }

        // Duplicate يعني الصف موجود فعلاً، فالزر يبقى «في قائمة الوفيات» بلا رجوع
        paint(btn, DONE_HTML, true);
        Swal.fire({
            icon: 'success',
            title: label,
            text: out.message,
            footer: '<a href="' + DEATHS_URL + '" target="_blank" rel="noopener">فتح قائمة الوفيات</a>'
        });
    }

    document.addEventListener('click', function(ev) {
        const btn = ev.target.closest ? ev.target.closest('button.add-to-deaths-btn') : null;
        if (!btn) { return; }
        ev.preventDefault();
        if (btn.disabled) { return; }
        save(btn);
    });
})();

// حذف فرد الأسرة: تُسأل نقطة المعاينة أولاً فلا يُعرض التأكيد إلا بعد معرفة مآل المرفقات
(function() {
    const PREVIEW_URL = @json(route('admin.records-management.family-member-delete-preview', ['id' => '__ID__']));
    const DELETE_URL = @json(route('admin.records-management.delete-family-member', ['id' => '__ID__']));
    const urlFor = function(base, id) { return base.replace('__ID__', id); };
    const esc = function(value) {
        const node = document.createElement('span');
        node.textContent = (value === null || value === undefined) ? '' : String(value);
        return node.innerHTML;
    };

    function describe(info) {
        const count = Number(info.attachments || 0);
        if (count === 0) {
            return '<p>لا مرفقات مسجّلة لهذه الهوية، فلن يُحذف من الملفات شيء.</p>';
        }
        if (info.keep_attachments) {
            const items = (info.reasons || []).map(function(line) {
                return '<li>' + esc(line) + '</li>';
            }).join('');
            return '<p><strong>' + count + '</strong> مرفقات ستُحفظ لأن الهوية ما زالت مكرّرة في:</p><ul>' + items + '</ul>';
        }
        return '<p><strong class="text-danger">' + count
            + '</strong> مرفقات ستُحذف مع الفرد: لا تكرار لهذه الهوية في الوفيات أو المعيلين أو الأفراد.</p>';
    }

    function remove(btn) {
        btn.disabled = true;
        fetch(urlFor(DELETE_URL, btn.getAttribute('data-member-id')), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(function(response) { return response.json(); })
        .then(function(out) {
            btn.disabled = false;
            if (!out.success) {
                Swal.fire('خطأ!', out.message || 'حدث خطأ أثناء الحذف.', 'error');
                return;
            }
            const card = btn.closest('.family-member-card');
            if (card) { card.remove(); }
            const kept = Number(out.attachments_kept || 0);
            const gone = Number(out.attachments_deleted || 0);
            let text = 'تم حذف فرد الأسرة.';
            if (kept > 0) { text += ' حُفظت ' + kept + ' مرفقات.'; }
            else if (gone > 0) { text += ' حُذفت ' + gone + ' مرفقات.'; }
            Swal.fire('تم', text, 'success');
        })
        .catch(function() {
            btn.disabled = false;
            Swal.fire('خطأ!', 'تعذّر تنفيذ الحذف.', 'error');
        });
    }

    document.addEventListener('click', function(ev) {
        const btn = ev.target.closest ? ev.target.closest('button.delete-member-check') : null;
        if (!btn || btn.disabled) { return; }
        ev.preventDefault();

        fetch(urlFor(PREVIEW_URL, btn.getAttribute('data-member-id')), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function(response) { return response.json(); })
        .then(function(info) {
            if (!info.success) {
                Swal.fire('خطأ!', info.message || 'تعذّر فحص مرفقات الفرد.', 'error');
                return;
            }
            Swal.fire({
                title: 'حذف فرد الأسرة',
                html: '<p>سيُحذف صف <strong>' + esc(btn.getAttribute('data-member-name'))
                    + '</strong> (هوية ' + esc(btn.getAttribute('data-member-identity'))
                    + ') من هذا الملف.</p>' + describe(info),
                icon: info.keep_attachments ? 'info' : 'warning',
                showCancelButton: true,
                confirmButtonText: 'نعم، احذف',
                cancelButtonText: 'إلغاء'
            }).then(function(result) {
                if (result.isConfirmed) { remove(btn); }
            });
        })
        .catch(function() {
            Swal.fire('خطأ!', 'تعذّر فحص مرفقات الفرد.', 'error');
        });
    });
})();
</script>
<script>
(function() {
    function formatPayloadText(payload) {
        return (payload.blocks || []).map(function(blk) {
            var lines = [];
            if (blk.title) { lines.push(blk.title); }
            Object.keys(blk.rows || {}).forEach(function(k) {
                var v = blk.rows[k];
                if (v !== null && v !== undefined) {
                    var s = String(v).trim();
                    if (s !== '' && s !== '-') { lines.push(k + ': ' + s); }
                }
            });
            return lines.join('\n');
        }).filter(Boolean).join('\n\n');
    }

    function writeClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function(resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try {
                var ok = document.execCommand('copy');
                document.body.removeChild(ta);
                ok ? resolve() : reject(new Error('copy failed'));
            } catch (err) {
                document.body.removeChild(ta);
                reject(err);
            }
        });
    }

    function formatTsvText(rows) {
        return (rows || []).map(function(row) {
            var cells = [];
            for (var i = 0; i < 8; i++) {
                var v = (row && row[i] !== undefined && row[i] !== null) ? String(row[i]) : '';
                cells.push(v.replace(/[\t\r\n]+/g, ' ').trim());
            }
            return cells.join('\t');
        }).join('\n');
    }

    document.addEventListener('click', function(ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('button.record-copy-btn, button.record-tsv-btn') : null;
        if (!btn) { return; }
        ev.preventDefault();
        ev.stopPropagation();

        var isTsv = btn.classList.contains('record-tsv-btn');
        var text = '';
        try {
            if (isTsv) {
                text = formatTsvText(JSON.parse(btn.getAttribute('data-copy-tsv') || '[]'));
            } else {
                text = formatPayloadText(JSON.parse(btn.getAttribute('data-copy-payload') || '{}'));
            }
        } catch (e) {
            text = '';
        }
        if (!text) { return; }

        var labelEl = btn.querySelector(isTsv ? '.record-tsv-label' : '.record-copy-label');
        var originalLabel = btn.getAttribute('data-original-label') || (labelEl ? labelEl.textContent : 'نسخ البيانات');
        btn.setAttribute('data-original-label', originalLabel);

        var group = btn.closest('.record-ops-group');
        var toggleBtn = group ? group.querySelector('.record-ops-toggle') : null;
        var toggleLabelEl = toggleBtn ? toggleBtn.querySelector('.record-ops-label') : null;
        var toggleOriginalLabel = toggleBtn ? (toggleBtn.getAttribute('data-original-label') || (toggleLabelEl ? toggleLabelEl.textContent : 'عمليات')) : 'عمليات';
        if (toggleBtn) { toggleBtn.setAttribute('data-original-label', toggleOriginalLabel); }

        writeClipboard(text).then(function() {
            btn.classList.add('record-copy-done');
            if (labelEl) { labelEl.textContent = 'تم النسخ'; }
            if (btn._copyTimer) { clearTimeout(btn._copyTimer); }
            btn._copyTimer = setTimeout(function() {
                btn.classList.remove('record-copy-done');
                if (labelEl) { labelEl.textContent = originalLabel; }
            }, 1600);

            if (toggleBtn) {
                if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                    var ddInst = bootstrap.Dropdown.getInstance(toggleBtn);
                    if (ddInst) { ddInst.hide(); }
                }
                toggleBtn.classList.add('record-ops-done');
                if (toggleLabelEl) { toggleLabelEl.textContent = 'تم النسخ'; }
                if (toggleBtn._opsTimer) { clearTimeout(toggleBtn._opsTimer); }
                toggleBtn._opsTimer = setTimeout(function() {
                    toggleBtn.classList.remove('record-ops-done');
                    if (toggleLabelEl) { toggleLabelEl.textContent = toggleOriginalLabel; }
                }, 1600);
            }
        }).catch(function() {
            if (typeof Swal !== 'undefined') {
                Swal.fire('خطأ', 'تعذّر النسخ إلى الحافظة.', 'error');
            }
        });
    });

    // إبقاء الإغلاق عند النقر خارج القائمة مع منع تضارب نسختي Bootstrap المحمّلتين في القالب العام
    var OPS_DD_CONFIG = {
        autoClose: 'outside',
        popperConfig: {
            modifiers: [
                { name: 'preventOverflow', options: { boundary: 'viewport', altAxis: true, padding: 12 } },
                { name: 'flip', options: { boundary: 'viewport' } }
            ]
        }
    };
    document.querySelectorAll('.record-ops-toggle').forEach(function(toggleBtn) {
        toggleBtn.addEventListener('click', function(ev) {
            ev.preventDefault();
            ev.stopPropagation();
            if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                bootstrap.Dropdown.getOrCreateInstance(toggleBtn, OPS_DD_CONFIG).toggle();
            }
        });
    });

    document.addEventListener('click', function(ev) {
        var item = ev.target && ev.target.closest ? ev.target.closest('.record-ops-group .dropdown-menu .dropdown-item') : null;
        if (!item || item.classList.contains('export-report-btn') || item.closest('.ops-select-item')) { return; }
        var group = item.closest('.record-ops-group');
        var toggleBtn = group ? group.querySelector('.record-ops-toggle') : null;
        if (toggleBtn && typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
            var inst = bootstrap.Dropdown.getInstance(toggleBtn);
            if (inst) { inst.hide(); }
        }
    });
})();
</script>
@endpush
@include('admin.dashboard.records_management.partials.sms-quick-send')
@endsection
