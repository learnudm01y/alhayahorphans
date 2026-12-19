
@extends('user.dashboard.toolbars.index')

@section('contentUser')
    @php
        // مساران للخطأ في index() يمرّران sponsorship=null بلا بقية الوسائط
        $deceasedLabels = $deceasedLabels ?? [];
    @endphp
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@700&display=swap" rel="stylesheet">
<style>
    .card-custom {
        border-radius: 18px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        margin-bottom: 1.5rem;
        background: #fff;
        border: none;
    }
    .info-label {
        color: #6c757d;
        font-size: 0.9rem;
        margin-bottom: 5px;
        font-weight: 500;
    }
    .info-value {
        font-size: 1.05rem;
        font-weight: 600;
        color: #2c3e50;
    }
    .category-title {
        font-size: 1.3rem;
        font-weight: bold;
        color: #2563eb;
        margin: 2rem 0 1rem 0;
        padding-bottom: 0.5rem;
        border-bottom: 3px solid #3b82f6;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .form-control, .form-select {
        border-radius: 10px;
        border: 2px solid #e5e7eb;
        font-size: 0.95rem;
        padding: 0.65rem 1rem;
        transition: all 0.3s ease;
    }
    .form-control:focus, .form-select:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.15);
        outline: none;
    }
    .header-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 18px;
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
    }
    .header-card h2 {
        font-size: 1.8rem;
        margin-bottom: 0.5rem;
        font-weight: 700;
    }
    .header-card p {
        margin-bottom: 0.3rem;
        font-size: 1rem;
        opacity: 0.95;
    }
    .btn-save {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
        padding: 12px 35px;
        font-size: 1.1rem;
        font-weight: 600;
        border-radius: 12px;
        color: white;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    }
    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
    }
    .btn-back {
        background: #6c757d;
        border: none;
        padding: 12px 35px;
        font-size: 1.1rem;
        font-weight: 600;
        border-radius: 12px;
        color: white;
    }
    .field-icon {
        font-size: 1.3rem;
        color: #3b82f6;
    }
    .no-fields-alert {
        text-align: center;
        padding: 3rem;
        background: #fff3cd;
        border-radius: 15px;
        border: 2px solid #ffc107;
    }
    .family-member-card {
        background: #f8f9fa;
        border: 2px solid #e9ecef !important;
        border-radius: 12px;
        transition: all 0.3s ease;
    }
    .family-member-card:hover {
        border-color: #667eea !important;
        box-shadow: 0 4px 12px rgba(102, 126, 234, 0.15);
    }

    /* Skeleton Loading Animation */
    .skeleton {
        background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
        background-size: 200% 100%;
        animation: skeleton-loading 1.5s infinite;
        border-radius: 8px;
        min-height: 38px;
    }
    .skeleton-text {
        height: 20px;
        margin-bottom: 8px;
    }
    .skeleton-input {
        height: 42px;
        width: 100%;
    }
    @keyframes skeleton-loading {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

    /* Guardian Search Styles */
    .search-success {
        border-color: #28a745 !important;
        background-color: rgba(40, 167, 69, 0.05);
    }
    .search-error {
        border-color: #dc3545 !important;
        background-color: rgba(220, 53, 69, 0.05);
    }
    .field-updated {
        animation: field-highlight 1s ease;
    }
    @keyframes field-highlight {
        0% { background-color: rgba(40, 167, 69, 0.2); }
        100% { background-color: transparent; }
    }

    /* بطاقات مرفقات صفحة تحديث البيانات */
    .attachment-tile-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 991.98px) {
        .attachment-tile-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .attachment-tile-grid { grid-template-columns: minmax(0, 1fr); }
    }
    .attachment-tile {
        display: flex;
        flex-direction: column;
        border: 1px solid #e3e6ec;
        border-radius: 12px;
        background: #fff;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(16, 24, 40, 0.06);
    }
    .attachment-tile-preview {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 140px;
        background: #f7f8fb;
        color: #6c757d;
        font-size: 2.4rem;
        text-decoration: none;
    }
    .attachment-tile-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .attachment-tile-body {
        display: flex;
        flex-direction: column;
        gap: 4px;
        padding: 8px 10px;
    }
    .attachment-tile-name {
        font-size: 0.82rem;
        font-weight: 600;
        word-break: break-all;
        line-height: 1.3;
    }
    .attachment-tile-meta {
        font-size: 0.74rem;
        color: #6c757d;
    }
    .attachment-tile-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        padding: 0 10px 10px;
        margin-top: auto;
    }
    .attachment-tile .progress { height: 6px; }
    .attachment-tile-pending { border-style: dashed; }
    .attachment-tile-uploading { border-color: #0d6efd; }
    .attachment-tile-uploaded { border-color: #28a745; }
    .attachment-tile-failed { border-color: #dc3545; }
    .attachment-tile-remove {
        border: 0;
        background: transparent;
        color: #dc3545;
        font-size: 1.1rem;
        line-height: 1;
        padding: 0;
    }
</style>

<div class="container py-4">
    @if(isset($sponsorship) && $sponsorship)
        {{-- Form --}}
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2" id="update-draft-banner">
            <div><div id="update-draft-status" role="status" aria-live="polite">جاري فحص المسودة المحفوظة على هذا الجهاز...</div>
                <small>المسودة خاصة بهذا المتصفح. فتح الصفحة من جديد يحتاج اتصالاً. لا تمسح بيانات المتصفح قبل الحفظ النهائي.</small></div>
            <button type="button" class="btn btn-sm btn-outline-danger" id="update-draft-clear">حذف المسودة من الجهاز</button>
        </div>
        {{-- رفض الحفظ القادم من الخادم: أسباب تسمّي الحقول ورمز متابعة، بدل نافذة تختفي. --}}
        @include('user.generalRegistration.component.rejectionNotice', [
            'sessionKey' => 'update_error',
            'formSelector' => '#sponsorshipForm',
            'noticeTitle' => 'لم يتم حفظ التعديلات',
        ])
        <form method="POST" action="{{ route('user.update-sponsorship-data') }}" id="sponsorshipForm" enctype="multipart/form-data" novalidate>
            @csrf
            <input type="hidden" name="sponsorship_id" value="{{ $sponsorship->id }}">

            {{-- 🆕 عرض نوع الشخص (person_type) --}}
            @php
                $personTypeLabels = [
                    'breadwinner' => ['label' => 'معيل', 'icon' => 'bi-person-badge', 'color' => 'primary', 'table' => 'جدول البيانات الأساسية (data)'],
                    'family_member' => ['label' => 'فرد عائلة', 'icon' => 'bi-people-fill', 'color' => 'success', 'table' => 'جدول أفراد الأسرة (re_people)'],
                    'deceased_father' => ['label' => 'أب متوفي', 'icon' => 'bi-person-x', 'color' => 'secondary', 'table' => 'جدول المتوفين (dead_people)'],
                    'deceased_mother' => ['label' => 'أم متوفية', 'icon' => 'bi-person-x', 'color' => 'secondary', 'table' => 'جدول المتوفين (dead_people)'],
                ];
                $currentPersonType = $fieldValues['_stored_person_type'] ?? null;
                $personTypeInfo = $personTypeLabels[$currentPersonType] ?? null;
            @endphp

            @if($personTypeInfo)
                <div class="alert alert-{{ $personTypeInfo['color'] }} d-flex align-items-center mb-4" role="alert">
                    <i class="bi {{ $personTypeInfo['icon'] }} fs-4 me-3"></i>
                    <div>
                        <h5 class="alert-heading mb-1">
                            يجب ادخال البيانات بشكل دقيق والالتزام بالاسم الظاهر وعدم التعديل عليه واستبداله بشخص آخر
                        </h5>
                    </div>
                </div>
            @else
                <div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle fs-4 me-3"></i>
                    <div>
                        <h5 class="alert-heading mb-1">نوع الشخص غير محدد</h5>
                        <small class="opacity-75">
                            لم يتم تحديد نوع الشخص لهذه الكفالة. سيتم استخدام الطريقة الافتراضية للتخزين.
                        </small>
                    </div>
                </div>
            @endif

            @if(isset($groupedFields) && count($groupedFields) > 0)
                {{-- Display Fields by Category --}}
                @foreach($groupedFields as $categoryId => $categoryData)
                    @php
                        // 🆕 إخفاء الأقسام التالية عندما يكون الشخص من نوع معيل (breadwinner):
                        // - معلومات المكفول الأساسية (category 1)
                        // - المعلومات الدراسية (category 3)
                        // - الحالة النفسية والسلوكية (category 4)
                        // - الجوانب الدينية (category 5)
                        // - احتياجات وإبداع (category 7)
                        $hiddenCategoriesForBreadwinner = [1, 3, 4, 5, 7];
                        $personType = $sponsorship->person_type ?? null;

                        // تخطي هذه الفئات إذا كان الشخص معيل
                        if ($personType === 'breadwinner' && in_array($categoryId, $hiddenCategoriesForBreadwinner)) {
                            continue;
                        }
                    @endphp

                    <div class="card card-custom p-4 mb-4">
                        <h3 class="category-title">
                            <i class="bi bi-folder2-open field-icon"></i>
                            {{ $categoryData['name'] }}
                        </h3>

                        <div class="row g-3">
                            @foreach($categoryData['fields'] as $field)
                                @php
                                    $value = $fieldValues[$field['db_column']] ?? '';
                                    $fieldKey = str_replace('field_', '', $field['db_column']);

                                    // === متغيرات التحكم في مصدر البيانات ===
                                    $sponsoredDataSource = $fieldValues['_sponsored_data_source'] ?? 'none';
                                    $guardianDataSource = $fieldValues['_guardian_data_source'] ?? 'none';
                                    $sponsoredShow4Fields = $fieldValues['_sponsored_show_4_fields'] ?? false;
                                    $guardianShow4Fields = $fieldValues['_guardian_show_4_fields'] ?? true;
                                    $guardianNeedsCivilSearch = $fieldValues['_guardian_needs_civil_search'] ?? false;

                                    // 🆕 متغير جديد: هل نحتاج لإنشاء بيانات مركزية جديدة؟
                                    $needsCentralDataEntry = $fieldValues['_needs_central_data_entry'] ?? false;
                                    $sponsorshipOrphanName = $fieldValues['_sponsorship_orphan_name'] ?? '';
                                    $sponsorshipGuardianName = $fieldValues['_sponsorship_guardian_name'] ?? '';

                                    // تحديد الحقول التي تتطلب عرض 4 حقول منفصلة للاسم
                                    $nameFieldsMapping = [
                                        'field_sponsor_name' => [
                                            'prefix' => 'sponsored',
                                            'label' => 'المكفول',
                                            'type' => 'sponsored', // لتحديد نوع الشخص
                                            'fields' => ['first_name' => 'الاسم الأول', 'second_name' => 'اسم الأب', 'third_name' => 'اسم الجد', 'last_name' => 'اسم العائلة']
                                        ],
                                        'field_father_first_name' => [
                                            'prefix' => 'father',
                                            'label' => 'الأب المتوفى',
                                            'type' => 'parent',
                                            'fields' => ['first_name' => 'الاسم الأول', 'second_name' => 'اسم الأب', 'third_name' => 'اسم الجد', 'last_name' => 'اسم العائلة']
                                        ],
                                        'field_mother_first_name' => [
                                            'prefix' => 'mother',
                                            'label' => 'الأم المتوفية',
                                            'type' => 'parent',
                                            'fields' => ['first_name' => 'الاسم الأول', 'second_name' => 'اسم الأب', 'third_name' => 'اسم الجد', 'last_name' => 'اسم العائلة']
                                        ],
                                        'field_first_name' => [
                                            'prefix' => 'orphan',
                                            'label' => 'اليتيم',
                                            'type' => 'sponsored',
                                            'fields' => ['first_name' => 'الاسم الأول', 'second_name' => 'اسم الأب', 'third_name' => 'اسم الجد', 'last_name' => 'اسم العائلة']
                                        ],
                                        'field_guardian_name' => [
                                            'prefix' => 'guardian',
                                            'label' => 'المعيل',
                                            'type' => 'guardian',
                                            'fields' => ['first_name' => 'الاسم الأول', 'second_name' => 'اسم الأب', 'third_name' => 'اسم الجد', 'last_name' => 'اسم العائلة']
                                        ],
                                    ];

                                    $isNameField = array_key_exists($field['db_column'], $nameFieldsMapping);

                                    // تحديد هل هذا حقل اسم للمكفول ويجب عرضه كحقل واحد
                                    $isSponsoredNameField = ($field['db_column'] === 'field_sponsor_name');
                                    $showSponsoredAs1Field = $isSponsoredNameField && !$sponsoredShow4Fields && !$needsCentralDataEntry;

                                    // تحديد حقول الأم المتوفية
                                    $motherDeathFields = ['field_mother_first_name', 'field_mother_id', 'field_mother_death_date', 'field_mother_death_reason'];
                                    $isMotherDeathField = in_array($field['db_column'], $motherDeathFields);

                                    // تحديد حقول الأم الحية
                                    $livingMotherFields = ['field_living_mother_first_name', 'field_living_mother_second_name', 'field_living_mother_third_name', 'field_living_mother_last_name', 'field_living_mother_id'];
                                    $isLivingMotherField = in_array($field['db_column'], $livingMotherFields);

                                    // 🆕 تحديد حقول رقم هوية الأب والأم (المكررة - تُخفى عند عرضها في البحث التلقائي)
                                    $deceasedIdFields = ['field_father_id', 'field_mother_id'];
                                    $isDeceasedIdField = in_array($field['db_column'], $deceasedIdFields);

                                    // 🆕 تعريف $fieldRequired لتجنب خطأ Undefined variable
                                    $fieldRequired = ($field['required'] ?? false);
                                @endphp

                                {{-- 🆕 إخفاء حقول رقم هوية الأب والأم العادية - أصبحت مدمجة في قسم الأسماء --}}
                                @if($isDeceasedIdField)
                                    @continue
                                @endif

                                @if($isNameField && $showSponsoredAs1Field)
                                    {{-- عرض حقل واحد فقط للاسم (البيانات من sponsorship فقط) مع 4 حقول للإدخال في re_people --}}
                                    @php
                                        $nameConfig = $nameFieldsMapping[$field['db_column']];
                                        $prefix = $nameConfig['prefix'];
                                    @endphp

                                    <div class="col-12">
                                        <div class="border rounded p-3 bg-light mb-2">
                                            <label class="info-label fw-bold mb-2">
                                                <i class="bi bi-person-badge me-1"></i>
                                                {{ $field['display_name'] }}
                                                @if($field['required'] ?? false)
                                                    <span class="text-danger">*</span>
                                                @endif
                                                <span class="badge bg-secondary ms-2">حقل موحد</span>
                                            </label>
                                            <input
                                                type="text"
                                                name="fields[{{ $field['db_column'] }}]"
                                                class="form-control"
                                                value="{{ old('fields.' . $field['db_column'], $value) }}"
                                                placeholder="أدخل {{ $field['display_name'] }}"
                                                {{ $fieldRequired ? 'required' : '' }}
                                                readonly
                                            >
                                            <small class="text-muted d-block mt-1">
                                                <i class="bi bi-info-circle me-1"></i>
                                                قاعدة البيانات الموحدة - قم بإدخال الاسم الكامل أدناه
                                            </small>

                                            {{-- 🆕 4 حقول منفصلة للاسم لحفظه في re_people --}}
                                            <div class="row g-2 mt-2">
                                                <div class="col-12">
                                                    <label class="small fw-bold text-primary">
                                                        <i class="bi bi-pencil-square me-1"></i>
                                                        إدخال الاسم الكامل (لحفظه في قاعدة البيانات)
                                                    </label>
                                                </div>
                                                @foreach($nameConfig['fields'] as $namePart => $nameLabel)
                                                    @php
                                                        $nameFieldKey = "field_{$prefix}_{$namePart}";
                                                        $nameValue = $fieldValues[$nameFieldKey] ?? '';
                                                    @endphp
                                                    <div class="col-md-3 col-6">
                                                        <label class="small text-muted">{{ $nameLabel }}</label>
                                                        <input
                                                            type="text"
                                                            name="names[{{ $prefix }}][{{ $namePart }}]"
                                                            class="form-control"
                                                            value="{{ old("names.{$prefix}.{$namePart}", $nameValue) }}"
                                                            placeholder="{{ $nameLabel }}"
                                                            {{ $field['required'] ?? false ? 'required' : '' }}
                                                        >
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @elseif($isNameField && $needsCentralDataEntry)
                                    {{-- 🆕 عرض الاسم من sponsorships + تنبيه + 4 حقول للإدخال --}}
                                    @php
                                        $nameConfig = $nameFieldsMapping[$field['db_column']];
                                        $prefix = $nameConfig['prefix'];

                                        // تحديد إذا كان حقل متوفي (أب أو أم) - لا نعرض التنبيه لهم
                                        $isDeceasedField = in_array($prefix, ['father', 'mother']);

                                        // تحديد الاسم الحالي من sponsorships
                                        $currentFullName = '';
                                        if ($prefix == 'sponsored') {
                                            $currentFullName = $sponsorshipOrphanName;
                                        } elseif ($prefix == 'guardian') {
                                            $currentFullName = $sponsorshipGuardianName;
                                        }

                                        // $fieldValues مدموجة بـ old('fields') فلا تفوت قيمة كتبها الراعي
                                        $deceasedIdentity = $fieldValues['field_' . $prefix . '_id'] ?? null;
                                        $deceasedIdentityLabel = \App\Support\DeceasedIdentityIndex::label($deceasedIdentity, $deceasedLabels);
                                    @endphp

                                    @if($isDeceasedField)
                                        {{-- حقول المتوفين - عرض عادي مع إمكانية البحث في قاعدة البيانات المركزية --}}
                                        <div class="col-12">
                                            <div class="border rounded p-3 bg-light mb-2 {{ $deceasedIdentityLabel === null ? '' : 'is-deceased' }}" data-deceased-card>
                                                <label class="info-label fw-bold mb-2">
                                                    <i class="bi bi-person-badge me-1"></i>
                                                    {{ $field['display_name'] }}
                                                    <span class="deceased-badge" data-deceased-badge @if($deceasedIdentityLabel === null) hidden @endif>{{ $deceasedIdentityLabel }}</span>
                                                </label>

                                                {{-- حقل رقم الهوية مع البحث التلقائي --}}
                                                <div class="mb-3">
                                                    <label class="small text-muted">رقم هوية {{ $prefix == 'father' ? 'الأب' : 'الأم' }} المتوفى/ة</label>
                                                    <div class="input-group">
                                                        <input
                                                            type="text"
                                                            id="deceased_{{ $prefix }}_id"
                                                            data-deceased-check
                                                            name="fields[field_{{ $prefix }}_id]"
                                                            class="form-control"
                                                            value="{{ $fieldValues['field_' . $prefix . '_id'] ?? '' }}"
                                                            placeholder="أدخل رقم الهوية (9 أرقام) - البحث تلقائي"
                                                            pattern="[0-9]{9,10}"
                                                            maxlength="10"
                                                            oninput="this.value = this.value.replace(/[^0-9]/g, ''); autoSearchDeceased('{{ $prefix }}', this.value);"
                                                        >
                                                        <span class="input-group-text bg-light" id="deceased_{{ $prefix }}_spinner" style="display: none;">
                                                            <i class="bi bi-hourglass-split text-primary"></i>
                                                        </span>
                                                    </div>
                                                    <div id="deceased_{{ $prefix }}_search_status" class="mt-1" style="display: none;">
                                                        <small class="text-info">
                                                            <i class="bi bi-hourglass-split me-1"></i>
                                                            <span id="deceased_{{ $prefix }}_status_text">جاري البحث...</span>
                                                        </small>
                                                    </div>
                                                </div>

                                                {{-- 4 حقول للاسم --}}
                                                <div class="row g-2">
                                                    @foreach($nameConfig['fields'] as $namePart => $nameLabel)
                                                        @php
                                                            $nameFieldKey = "field_{$prefix}_{$namePart}";
                                                            $nameValue = $fieldValues[$nameFieldKey] ?? '';
                                                        @endphp
                                                        <div class="col-md-3 col-6">
                                                            <label class="small text-muted">{{ $nameLabel }}</label>
                                                            <input
                                                                type="text"
                                                                id="deceased_{{ $prefix }}_{{ $namePart }}"
                                                                name="names[{{ $prefix }}][{{ $namePart }}]"
                                                                class="form-control"
                                                                value="{{ old("names.{$prefix}.{$namePart}", $nameValue) }}"
                                                                placeholder="{{ $nameLabel }}"
                                                            >
                                                        </div>
                                                    @endforeach
                                                </div>

                                                {{-- حقل تاريخ الميلاد (يُجلب من قاعدة البيانات المركزية) --}}
                                                <div class="row g-2 mt-2">
                                                    <div class="col-md-4">
                                                        <label class="small text-muted">
                                                            <i class="bi bi-calendar-date me-1"></i>
                                                            تاريخ ميلاد {{ $prefix == 'father' ? 'الأب' : 'الأم' }}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            id="deceased_{{ $prefix }}_birth_date"
                                                            class="form-control bg-light"
                                                            placeholder="يُجلب تلقائياً"
                                                            readonly
                                                        >
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @else
                                    {{-- حقول المكفول والمعيل - عرض التنبيه مع 4 حقول --}}
                                    <div class="col-12">
                                        <div class="border rounded p-3 mb-2" style="background: linear-gradient(135deg, #fff9e6 0%, #fff3cd 100%); border-color: #ffc107 !important;">
                                            <label class="info-label fw-bold mb-2">
                                                <i class="bi bi-person-badge me-1"></i>
                                                {{ $field['display_name'] }}
                                                @if($field['required'] ?? false)
                                                    <span class="text-danger">*</span>
                                                @endif
                                                <span class="badge bg-warning text-dark ms-2">يتطلب تأكيد البيانات</span>
                                            </label>

                                            @if($currentFullName)
                                                {{-- عرض الاسم الحالي من sponsorships (غير قابل للتعديل) --}}
                                                <div class="alert alert-info py-2 mb-3">
                                                    <i class="bi bi-info-circle me-1"></i>
                                                    <strong>الاسم المسجل حالياً:</strong>
                                                    <span class="fw-bold">{{ $currentFullName }}</span>
                                                </div>
                                            @endif

                                            {{-- تنبيه للمستخدم --}}
                                            <div class="alert alert-warning py-2 mb-3">
                                                <i class="bi bi-exclamation-triangle me-1"></i>
                                                <strong>تنبيه مهم:</strong>
                                                يرجى إعادة إدخال الاسم بشكل صحيح في الحقول أدناه للتأكد من دقة البيانات.
                                            </div>

                                            {{-- 4 حقول منفصلة للإدخال --}}
                                            <div class="row g-2">
                                                @foreach($nameConfig['fields'] as $namePart => $nameLabel)
                                                    @php
                                                        $nameFieldKey = "field_{$prefix}_{$namePart}";
                                                        $nameValue = $fieldValues[$nameFieldKey] ?? '';
                                                    @endphp
                                                    <div class="col-md-3 col-6">
                                                        <label class="small text-dark fw-bold">{{ $nameLabel }} <span class="text-danger">*</span></label>
                                                        <input
                                                            type="text"
                                                            name="names[{{ $prefix }}][{{ $namePart }}]"
                                                            class="form-control border-warning"
                                                            value="{{ old("names.{$prefix}.{$namePart}", $nameValue) }}"
                                                            placeholder="{{ $nameLabel }}"
                                                            required
                                                        >
                                                    </div>
                                                @endforeach
                                            </div>

                                            <small class="text-muted d-block mt-2">
                                                <i class="bi bi-database me-1"></i>
                                                سيتم إنشاء سجل جديد في النظام المركزي
                                            </small>
                                        </div>
                                    </div>
                                    @endif
                                    </div>
                                @elseif($isNameField)
                                    {{-- عرض 4 حقول منفصلة للأسماء --}}
                                    @php
                                        $nameConfig = $nameFieldsMapping[$field['db_column']];
                                        $prefix = $nameConfig['prefix'];
                                        // تحديد إذا كان حقل للوالدين المتوفين
                                        $isDeceasedParentField = in_array($prefix, ['father', 'mother']);
                                        // 🔥 حقول الأم المتوفية مخفية افتراضياً
                                        $nameWrapperStyle = ($prefix == 'mother') ? 'display: none;' : '';
                                        $nameWrapperClass = ($prefix == 'mother') ? 'mother-deceased-field' : '';
                                    @endphp
                                    <div class="col-12 {{ $nameWrapperClass }}" @if($nameWrapperStyle) style="{{ $nameWrapperStyle }}" @endif>
                                        @php
                                            $parentIdentityValue = old('fields.field_' . $prefix . '_id', $fieldValues['field_' . $prefix . '_id'] ?? '');
                                            $parentIdentityLabel = \App\Support\DeceasedIdentityIndex::label($parentIdentityValue, $deceasedLabels);
                                        @endphp
                                        <div class="border rounded p-3 bg-light mb-2 {{ $parentIdentityLabel === null ? '' : 'is-deceased' }}" data-deceased-card>
                                            <label class="info-label fw-bold mb-2">
                                                <i class="bi bi-person-badge me-1"></i>
                                                {{ $field['display_name'] }}
                                                <span class="deceased-badge" data-deceased-badge @if($parentIdentityLabel === null) hidden @endif>{{ $parentIdentityLabel }}</span>
                                                @if($field['required'] ?? false)
                                                    <span class="text-danger">*</span>
                                                @endif
                                            </label>

                                            {{-- 🆕 حقل رقم الهوية للوالدين المتوفين - يظهر أولاً --}}
                                            @if($isDeceasedParentField)
                                                <div class="mb-3">
                                                    <label class="small text-muted">
                                                        <i class="bi bi-card-text me-1"></i>
                                                        رقم هوية {{ $prefix == 'father' ? 'الأب' : 'الأم' }}
                                                    </label>
                                                    <input
                                                        type="text"
                                                        data-deceased-check
                                                        name="fields[field_{{ $prefix }}_id]"
                                                        class="form-control"
                                                        value="{{ old('fields.field_' . $prefix . '_id', $fieldValues['field_' . $prefix . '_id'] ?? '') }}"
                                                        placeholder="أدخل رقم هوية {{ $prefix == 'father' ? 'الأب' : 'الأم' }}"
                                                        pattern="[0-9]{9,10}"
                                                        maxlength="10"
                                                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                                                    >
                                                </div>
                                            @endif

                                            <div class="row g-2">
                                                @foreach($nameConfig['fields'] as $namePart => $nameLabel)
                                                    @php
                                                        $nameFieldKey = "field_{$prefix}_{$namePart}";
                                                        $nameValue = $fieldValues[$nameFieldKey] ?? '';
                                                    @endphp
                                                    <div class="col-md-3 col-6">
                                                        <label class="small text-muted">{{ $nameLabel }}</label>
                                                        <input
                                                            type="text"
                                                            name="names[{{ $prefix }}][{{ $namePart }}]"
                                                            class="form-control"
                                                            value="{{ old("names.{$prefix}.{$namePart}", $nameValue) }}"
                                                            placeholder="{{ $nameLabel }}"
                                                            {{ ($field['required'] ?? false) && $namePart == 'first_name' && $prefix != 'mother' ? 'required' : '' }}
                                                        >
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @else
                                {{-- تحديد الحقول المشروطة التي تحتاج إخفاء/إظهار --}}
                                @php
                                    // 🆕 حقول الأم مخفية افتراضياً - يتحكم فيها JavaScript
                                    $isMotherField = $isMotherDeathField || $isLivingMotherField;

                                    $isConditionalField = in_array($field['db_column'], ['field_treatment_cost', 'field_family_disease_cost', 'field_orphan_health']);
                                    $conditionalWrapperId = '';
                                    $conditionalWrapperStyle = '';

                                    // 🔥 إزالة required من الحقول المخفية - حل جذري
                                    $fieldRequired = ($field['required'] ?? false);
                                    if ($isMotherField || $isConditionalField) {
                                        $fieldRequired = false; // حقول مشروطة لا تكون required في HTML
                                    }

                                    if ($field['db_column'] == 'field_treatment_cost') {
                                        $conditionalWrapperId = 'treatment_cost_field_wrapper';
                                        $conditionalWrapperStyle = ($fieldValues['field_receives_treatment'] ?? '') == 'نعم' ? '' : 'display: none;';
                                    } elseif ($field['db_column'] == 'field_orphan_health') {
                                        $conditionalWrapperId = 'orphan_health_field_wrapper';
                                        $conditionalWrapperStyle = ($fieldValues['field_receives_treatment'] ?? '') == 'نعم' ? '' : 'display: none;';
                                    } elseif ($field['db_column'] == 'field_family_disease_cost') {
                                        $conditionalWrapperId = 'family_disease_cost_field_wrapper';
                                        $conditionalWrapperStyle = ($fieldValues['field_family_sick_member'] ?? '') == 'نعم' ? '' : 'display: none;';
                                    } elseif ($isMotherField) {
                                        // حقول الأم مخفية افتراضياً
                                        $conditionalWrapperStyle = 'display: none;';
                                    }

                                    // حقول الهويات التي تُلوَّن عند وجودها في سجل المتوفين. old() أولًا
                                    // لأن التحقق الفاشل يعيد الصفحة بالقيمة المكتوبة لا المخزّنة.
                                    $identityFieldColumns = ['field_data_id_number', 'field_guardian_id_owner', 'field_living_mother_id'];
                                    $identityForField = in_array($field['db_column'], $identityFieldColumns, true)
                                        ? old('fields.' . $field['db_column'], $value)
                                        : null;
                                    $identityForFieldLabel = \App\Support\DeceasedIdentityIndex::label($identityForField, $deceasedLabels);
                                @endphp
                                <div class="col-md-6 col-12 {{ $identityForFieldLabel === null ? '' : 'is-deceased' }}" data-deceased-card @if($isConditionalField) id="{{ $conditionalWrapperId }}" @endif @if($conditionalWrapperStyle) style="{{ $conditionalWrapperStyle }}" @endif>
                                    <label class="info-label">
                                        <i class="bi bi-dot me-1"></i>
                                        {{ $field['display_name'] }}
                                        <span class="deceased-badge" data-deceased-badge @if($identityForFieldLabel === null) hidden @endif>{{ $identityForFieldLabel }}</span>
                                        @if($field['required'] ?? false)
                                            <span class="text-danger">*</span>
                                        @endif
                                    </label>

                                    @if($field['db_column'] == 'field_data_id_number')
                                        {{-- حقل رقم هوية المعيل مع البحث في قاعدة البيانات المركزية --}}
                                        <div class="input-group">
                                            <input
                                                type="text"
                                                name="fields[{{ $field['db_column'] }}]"
                                                id="guardian_identity_search"
                                                data-deceased-check
                                                class="form-control"
                                                value="{{ old('fields.' . $field['db_column'], $value) }}"
                                                placeholder="أدخل رقم الهوية (9 أرقام)"
                                                pattern="[0-9]{9,10}"
                                                maxlength="10"
                                                {{ $fieldRequired ? 'required' : '' }}
                                                oninput="handleGuardianIdentityInput(this)"
                                            >
                                            <button type="button" class="btn btn-outline-primary" onclick="searchGuardianInCivilRegistry()" id="searchGuardianBtn">
                                                <i class="bi bi-search"></i>
                                            </button>
                                        </div>
                                        <div id="guardianSearchStatus" class="mt-1" style="display: none;">
                                            <small class="text-info">
                                                <i class="bi bi-hourglass-split me-1"></i>
                                                <span id="searchStatusText">جاري البحث عن بيانات المعيل...</span>
                                            </small>
                                        </div>
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>
                                           أدخل رقم الهوية بشكل دقيق
                                        </small>
                                    @elseif($field['db_column'] == 'field_mother_status')
                                        {{-- Mother Status Dropdown - حالة الأم --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            id="field_mother_status"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر حالة الأم</option>
                                            <option value="حية" {{ $value == 'حية' ? 'selected' : '' }}>حية</option>
                                            <option value="متوفية" {{ $value == 'متوفية' ? 'selected' : '' }}>متوفية</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_health_status')
                                        {{-- Health Status Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الحالة الصحية</option>
                                            @foreach($healthStatuses as $status)
                                                <option value="{{ $status->description }}"
                                                    {{ $value == $status->description ? 'selected' : '' }}>
                                                    {{ $status->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_housing_status')
                                        {{-- Housing Status Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر حالة السكن</option>
                                            @foreach($housingStatuses as $status)
                                                <option value="{{ $status->description }}"
                                                    {{ $value == $status->description ? 'selected' : '' }}>
                                                    {{ $status->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_housing_type')
                                        {{-- Housing Type Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر نوع السكن</option>
                                            @foreach($housingTypes as $type)
                                                <option value="{{ $type->description }}"
                                                    {{ $value == $type->description ? 'selected' : '' }}>
                                                    {{ $type->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_house_demolition')
                                        {{-- House Demolition Dropdown - هل المنزل هدم كلي او جزئي --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر حالة الهدم</option>
                                            <option value="غير مهدوم" {{ $value == 'غير مهدوم' ? 'selected' : '' }}>غير مهدوم</option>
                                            <option value="هدم جزئي" {{ $value == 'هدم جزئي' ? 'selected' : '' }}>هدم جزئي</option>
                                            <option value="هدم كلي" {{ $value == 'هدم كلي' ? 'selected' : '' }}>هدم كلي</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_house_repair_need')
                                        {{-- House Repair Need Dropdown - هل المنزل بحاجة الى ترميم او بناء --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر حالة الترميم</option>
                                            <option value="لا يحتاج" {{ $value == 'لا يحتاج' ? 'selected' : '' }}>لا يحتاج</option>
                                            <option value="ترميم" {{ $value == 'ترميم' ? 'selected' : '' }}>ترميم</option>
                                            <option value="بناء جزئي" {{ $value == 'بناء جزئي' ? 'selected' : '' }}>بناء جزئي</option>
                                            <option value="بناء كامل" {{ $value == 'بناء كامل' ? 'selected' : '' }}>بناء كامل</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_grade')
                                        {{-- Academic Grade Dropdown - الصف --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الصف</option>
                                            @foreach($academicDegrees as $degree)
                                                <option value="{{ $degree->description }}"
                                                    {{ $value == $degree->description ? 'selected' : '' }}>
                                                    {{ $degree->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_student_level')
                                        {{-- Student Level Dropdown - مستوى الطالب --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر مستوى الطالب</option>
                                            <option value="ممتاز" {{ $value == 'ممتاز' ? 'selected' : '' }}>ممتاز</option>
                                            <option value="جيد جدًا" {{ $value == 'جيد جدًا' ? 'selected' : '' }}>جيد جدًا</option>
                                            <option value="جيد" {{ $value == 'جيد' ? 'selected' : '' }}>جيد</option>
                                            <option value="متوسط" {{ $value == 'متوسط' ? 'selected' : '' }}>متوسط</option>
                                            <option value="ضعيف" {{ $value == 'ضعيف' ? 'selected' : '' }}>ضعيف</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_weakness_reason')
                                        {{-- Weakness Reason Dropdown - سبب الضعف --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر سبب الضعف</option>
                                            <option value="ظروف نفسية" {{ $value == 'ظروف نفسية' ? 'selected' : '' }}>ظروف نفسية</option>
                                            <option value="ظروف مادية" {{ $value == 'ظروف مادية' ? 'selected' : '' }}>ظروف مادية</option>
                                            <option value="انقطاع عن الدراسة" {{ $value == 'انقطاع عن الدراسة' ? 'selected' : '' }}>انقطاع عن الدراسة</option>
                                            <option value="صعوبات تعلم" {{ $value == 'صعوبات تعلم' ? 'selected' : '' }}>صعوبات تعلم</option>
                                            <option value="مرض" {{ $value == 'مرض' ? 'selected' : '' }}>مرض</option>
                                            <option value="لا يوجد" {{ $value == 'لا يوجد' ? 'selected' : '' }}>لا يوجد</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_tent_school')
                                        {{-- Tent School Dropdown - هل يكمل تعليمه في خيمة مدرسية --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر</option>
                                            <option value="نعم" {{ $value == 'نعم' ? 'selected' : '' }}>نعم</option>
                                            <option value="لا" {{ $value == 'لا' ? 'selected' : '' }}>لا</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_psychological_state')
                                        {{-- Psychological State Dropdown - الحالة النفسية --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الحالة النفسية</option>
                                            <option value="مستقرة" {{ $value == 'مستقرة' ? 'selected' : '' }}>مستقرة</option>
                                            <option value="قلق" {{ $value == 'قلق' ? 'selected' : '' }}>قلق</option>
                                            <option value="اكتئاب" {{ $value == 'اكتئاب' ? 'selected' : '' }}>اكتئاب</option>
                                            <option value="صدمة نفسية" {{ $value == 'صدمة نفسية' ? 'selected' : '' }}>صدمة نفسية</option>
                                            <option value="بحاجة متابعة" {{ $value == 'بحاجة متابعة' ? 'selected' : '' }}>بحاجة متابعة</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_behavioral_state')
                                        {{-- Behavioral State Dropdown - الحالة السلوكية --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الحالة السلوكية</option>
                                            <option value="جيدة" {{ $value == 'جيدة' ? 'selected' : '' }}>جيدة</option>
                                            <option value="عدوانية" {{ $value == 'عدوانية' ? 'selected' : '' }}>عدوانية</option>
                                            <option value="انطوائية" {{ $value == 'انطوائية' ? 'selected' : '' }}>انطوائية</option>
                                            <option value="فرط حركة" {{ $value == 'فرط حركة' ? 'selected' : '' }}>فرط حركة</option>
                                            <option value="طبيعية" {{ $value == 'طبيعية' ? 'selected' : '' }}>طبيعية</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_orphan_behavior')
                                        {{-- Orphan Behavior Dropdown - سلوك اليتيم --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر سلوك اليتيم</option>
                                            <option value="ملتزم" {{ $value == 'ملتزم' ? 'selected' : '' }}>ملتزم</option>
                                            <option value="متوسط" {{ $value == 'متوسط' ? 'selected' : '' }}>متوسط</option>
                                            <option value="غير منضبط" {{ $value == 'غير منضبط' ? 'selected' : '' }}>غير منضبط</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_religious_commitment')
                                        {{-- Religious Commitment Dropdown - الإلتزام الديني --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الإلتزام الديني</option>
                                            <option value="ملتزم" {{ $value == 'ملتزم' ? 'selected' : '' }}>ملتزم</option>
                                            <option value="متوسط" {{ $value == 'متوسط' ? 'selected' : '' }}>متوسط</option>
                                            <option value="ضعيف" {{ $value == 'ضعيف' ? 'selected' : '' }}>ضعيف</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_quran_memorization')
                                        {{-- Quran Memorization Dropdown - مقدار حفظه للقرآن --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر مقدار الحفظ</option>
                                            <option value="لا يحفظ" {{ $value == 'لا يحفظ' ? 'selected' : '' }}>لا يحفظ</option>
                                            <option value="جزء" {{ $value == 'جزء' ? 'selected' : '' }}>جزء</option>
                                            <option value="2–5 أجزاء" {{ $value == '2–5 أجزاء' ? 'selected' : '' }}>2–5 أجزاء</option>
                                            <option value="أكثر من 5 أجزاء" {{ $value == 'أكثر من 5 أجزاء' ? 'selected' : '' }}>أكثر من 5 أجزاء</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_prayer_commitment')
                                        {{-- Prayer Commitment Dropdown - التزام اليتيم بالصلاة --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر مستوى الالتزام</option>
                                            <option value="دائمًا" {{ $value == 'دائمًا' ? 'selected' : '' }}>دائمًا</option>
                                            <option value="أحيانًا" {{ $value == 'أحيانًا' ? 'selected' : '' }}>أحيانًا</option>
                                            <option value="نادرًا" {{ $value == 'نادرًا' ? 'selected' : '' }}>نادرًا</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_receives_treatment')
                                        {{-- Receives Treatment Dropdown - هل يتلقى العلاج --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            id="field_receives_treatment"
                                            {{ $fieldRequired ? 'required' : '' }}
                                            onchange="toggleTreatmentCost(this.value)"
                                        >
                                            <option value="">اختر</option>
                                            <option value="لا" {{ $value == 'لا' ? 'selected' : '' }}>لا</option>
                                            <option value="نعم" {{ $value == 'نعم' ? 'selected' : '' }}>نعم</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_treatment_cost')
                                        {{-- Treatment Cost Dropdown - تكاليف العلاج (يظهر فقط عند اختيار نعم في هل يتلقى العلاج) --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر تكاليف العلاج</option>
                                            <option value="لا يوجد" {{ $value == 'لا يوجد' ? 'selected' : '' }}>لا يوجد</option>
                                            <option value="بسيطة" {{ $value == 'بسيطة' ? 'selected' : '' }}>بسيطة</option>
                                            <option value="متوسطة" {{ $value == 'متوسطة' ? 'selected' : '' }}>متوسطة</option>
                                            <option value="مرتفعة" {{ $value == 'مرتفعة' ? 'selected' : '' }}>مرتفعة</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_family_sick_member')
                                        {{-- Family Sick Member Dropdown - هل يوجد أحد من افراد الأسرة مريض --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            id="field_family_sick_member"
                                            {{ $fieldRequired ? 'required' : '' }}
                                            onchange="toggleFamilyDiseaseCost(this.value)"
                                        >
                                            <option value="">اختر</option>
                                            <option value="لا" {{ $value == 'لا' ? 'selected' : '' }}>لا</option>
                                            <option value="نعم" {{ $value == 'نعم' ? 'selected' : '' }}>نعم</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_guardian_health')
                                        {{-- Guardian Health Status Dropdown - حالته الصحية --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الحالة الصحية</option>
                                            @foreach($healthStatuses as $status)
                                                <option value="{{ $status->description }}"
                                                    {{ $value == $status->description ? 'selected' : '' }}>
                                                    {{ $status->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_guardian_job')
                                        {{-- Guardian Job Dropdown - وظيفته --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر الحالة</option>
                                            @foreach($employmentStatuses as $employment)
                                                <option value="{{ $employment->description }}"
                                                    {{ $value == $employment->description ? 'selected' : '' }}>
                                                    {{ $employment->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_orphan_needs')
                                        {{-- Orphan Needs Dropdown - احتياجات المكفول --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر احتياج المكفول</option>
                                            @foreach($orphanNeeds as $need)
                                                <option value="{{ $need->description }}"
                                                    {{ $value == $need->description ? 'selected' : '' }}>
                                                    {{ $need->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_creativity_aspects')
                                        {{-- Creativity Aspects Dropdown - جوانب الإبداع --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر جانب الإبداع</option>
                                            @foreach($creativityAspects as $aspect)
                                                <option value="{{ $aspect->description }}"
                                                    {{ $value == $aspect->description ? 'selected' : '' }}>
                                                    {{ $aspect->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_dependents_female' || $field['db_column'] == 'field_dependents_male')
                                        {{-- Dependents Number Fields - حقول عددية --}}
                                        <input
                                            type="number"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            min="0"
                                            placeholder="أدخل {{ $field['display_name'] }}"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @elseif($field['db_column'] == 'field_sponsorship_impact')
                                        {{-- Sponsorship Impact Dropdown - تأثير الكفالة --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر تأثير الكفالة</option>
                                            <option value="إيجابي جدًا" {{ $value == 'إيجابي جدًا' ? 'selected' : '' }}>إيجابي جدًا</option>
                                            <option value="إيجابي" {{ $value == 'إيجابي' ? 'selected' : '' }}>إيجابي</option>
                                            <option value="متوسط" {{ $value == 'متوسط' ? 'selected' : '' }}>متوسط</option>
                                            <option value="ضعيف" {{ $value == 'ضعيف' ? 'selected' : '' }}>ضعيف</option>
                                        </select>
                                    @elseif($field['db_column'] == 'field_guardian_bank_name')
                                        {{-- Bank Name Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر اسم البنك</option>
                                            @foreach($bankNames as $bank)
                                                <option value="{{ $bank->id }}"
                                                    {{ $value == $bank->id ? 'selected' : '' }}>
                                                    {{ $bank->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_father_death_reason' || $field['db_column'] == 'field_mother_death_reason')
                                        {{-- Death Reason Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر سبب الوفاة</option>
                                            @foreach($deathReasons as $reason)
                                                <option value="{{ $reason->description }}"
                                                    {{ $value == $reason->description ? 'selected' : '' }}>
                                                    {{ $reason->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_data_city')
                                        {{-- City Dropdown --}}
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر المدينة</option>
                                            @foreach($cities as $city)
                                                <option value="{{ $city->city }}"
                                                    {{ $value == $city->city ? 'selected' : '' }}>
                                                    {{ $city->city }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_guardian_relationship')
                                        {{-- Guardian Relationship Dropdown - صلة القرابة --}}
                                        @php
                                            $currentRelationship = $fieldValues['field_guardian_relationship'] ?? '';
                                        @endphp
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            id="guardian_relationship"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر صلة القرابة</option>
                                            @foreach($categoryOfRelations as $relation)
                                                <option value="{{ $relation->id }}"
                                                    {{ $currentRelationship == $relation->id ? 'selected' : '' }}>
                                                    {{ $relation->attribute }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif($field['db_column'] == 'field_data_relationship')
                                        {{-- Guardian Data Relationship Dropdown - صلة قرابة المعيل --}}
                                        @php
                                            $currentDataRelationship = $fieldValues['field_data_relationship'] ?? $fieldValues['field_guardian_relationship'] ?? '';
                                        @endphp
                                        <select
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-select"
                                            id="data_relationship"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                            <option value="">اختر صلة القرابة</option>
                                            @foreach($categoryOfRelations as $relation)
                                                <option value="{{ $relation->id }}"
                                                    {{ $currentDataRelationship == $relation->id ? 'selected' : '' }}>
                                                    {{ $relation->attribute }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @elseif(Str::contains($fieldKey, ['notes', 'note']) && !Str::contains($fieldKey, ['reason']))
                                        {{-- Text Area --}}
                                        <textarea
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            rows="3"
                                            placeholder="أدخل {{ $field['display_name'] }}"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >{{ old('fields.' . $field['db_column'], $value) }}</textarea>
                                    @elseif(Str::contains($fieldKey, ['_date', '_birth_date']) || (Str::contains($fieldKey, ['death']) && Str::contains($fieldKey, ['date'])))
                                        {{-- Date Input - فقط للحقول التي تحتوي على _date أو _birth_date أو death_date --}}
                                        <input
                                            type="date"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @elseif(Str::contains($fieldKey, ['phone', 'mobile', 'tel']))
                                        {{-- Phone Input --}}
                                        <input
                                            type="tel"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            placeholder="مثال: 0599123456"
                                            pattern="[0-9]*"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @elseif(Str::contains($fieldKey, ['email', 'mail']))
                                        {{-- Email Input --}}
                                        <input
                                            type="email"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            placeholder="example@email.com"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @elseif($field['db_column'] == 'field_guardian_id_owner')
                                        {{-- حقل رقم هوية صاحب الحساب مع البحث في قاعدة البيانات المركزية --}}
                                        <div class="input-group">
                                            <input
                                                type="text"
                                                name="fields[{{ $field['db_column'] }}]"
                                                id="bank_owner_identity"
                                                data-deceased-check
                                                class="form-control"
                                                value="{{ old('fields.' . $field['db_column'], $value) }}"
                                                placeholder="أدخل رقم الهوية (9 أرقام) للبحث في البيانات المركزية"
                                                pattern="[0-9]{9,10}"
                                                maxlength="10"
                                                oninput="this.value = this.value.replace(/[^0-9]/g, ''); searchBankOwnerInCivil(this.value);"
                                                {{ $fieldRequired ? 'required' : '' }}
                                            >
                                            <span class="input-group-text bg-light" id="bank_owner_spinner" style="display: none;">
                                                <i class="bi bi-hourglass-split text-primary"></i>
                                            </span>
                                        </div>
                                        <div id="bank_owner_search_status" class="mt-1" style="display: none;">
                                            <small class="text-info">
                                                <i class="bi bi-hourglass-split me-1"></i>
                                                <span id="bank_owner_status_text">جاري البحث...</span>
                                            </small>
                                        </div>
                                    @elseif(Str::contains($fieldKey, ['iban', 'id_owner', 'account_owner']))
                                        {{-- IBAN and Account Fields - Text Input --}}
                                        <input
                                            type="text"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            placeholder="أدخل {{ $field['display_name'] }}"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @elseif($field['db_column'] == 'field_living_mother_id')
                                        {{-- حقل رقم هوية الأم الحية مع البحث في السجل المدني --}}
                                        <div class="input-group">
                                            <input
                                                type="text"
                                                name="fields[{{ $field['db_column'] }}]"
                                                id="living_mother_identity"
                                                data-deceased-check
                                                class="form-control"
                                                value="{{ old('fields.' . $field['db_column'], $value) }}"
                                                placeholder="أدخل رقم الهوية (9 أرقام)"
                                                pattern="[0-9]{9,10}"
                                                maxlength="10"
                                                oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                                                {{ $fieldRequired ? 'required' : '' }}
                                            >
                                            <span class="input-group-text bg-light">
                                                <i class="bi bi-search text-primary"></i>
                                            </span>
                                        </div>

                                    @elseif(Str::contains($fieldKey, ['age', 'count', 'duration', 'months']) && !Str::contains($fieldKey, ['account', 'phone', 'iban', 'id']))
                                        {{-- Number Input --}}
                                        <input
                                            type="number"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            min="0"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @else
                                        {{-- Text Input (Default) --}}
                                        <input
                                            type="text"
                                            name="fields[{{ $field['db_column'] }}]"
                                            class="form-control"
                                            value="{{ old('fields.' . $field['db_column'], $value) }}"
                                            placeholder="أدخل {{ $field['display_name'] }}"
                                            {{ $fieldRequired ? 'required' : '' }}
                                        >
                                    @endif

                                    @error('fields.' . $field['db_column'])
                                        <div class="text-danger small mt-1">
                                            <i class="bi bi-exclamation-circle me-1"></i>
                                            {{ $message }}
                                        </div>
                                    @enderror
                                </div>
                                @endif

                                {{-- 🆕 مرفقات الأب/الأم المتوفيين تأتي مباشرة بعد مجموعة الاسم --}}
                                @if(($showAttachmentsSection ?? true) && !empty($attachmentTargetsByField[$field['db_column']]))
                                    <div class="col-12">
                                        @foreach($attachmentTargetsByField[$field['db_column']] as $attachmentTarget)
                                            <div class="update-attachment-target mt-1" data-person-key="{{ $attachmentTarget }}"></div>
                                        @endforeach
                                    </div>
                                @endif
                            @endforeach
                        </div>

                        {{-- 🆕 تم حذف حقل «المستوى التعليمي للشخص المكفول»:
                             «الصف» (field_grade) هي المصدر والقيمة المعتمدة للمستوى التعليمي --}}

                        {{-- 🆕 مرفقات القسم — توزيع admin/DocumentType_name --}}
                        @if(($showAttachmentsSection ?? true) && !empty($attachmentTargetsByCategory[$categoryId]))
                            @foreach($attachmentTargetsByCategory[$categoryId] as $attachmentTarget)
                                <div class="update-attachment-target mt-3" data-person-key="{{ $attachmentTarget }}"></div>
                            @endforeach
                        @endif
                    </div>
                @endforeach

                {{-- 🆕 بطاقة احتياطية: مرفقات الوالدين المتوفين عندما لا تجد بطاقة فئة 14 مكاناً لها --}}
                @if(($showAttachmentsSection ?? true) && !empty($unplacedDeceasedTargets))
                    <div class="card card-custom p-4 mb-4">
                        <h3 class="category-title">
                            <i class="bi bi-folder2-open field-icon"></i>
                            معلومات الوالدين المتوفين
                        </h3>
                        <div class="row g-3">
                            @foreach($unplacedDeceasedTargets as $attachmentTarget)
                                <div class="col-12">
                                    <div class="update-attachment-target mt-1" data-person-key="{{ $attachmentTarget }}"></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- أفراد الأسرة - عرض ديناميكي من re_people --}}
                @if($showFamilyMembersSection ?? true)
                <div class="card card-custom p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="category-title mb-0">
                            <i class="bi bi-people-fill field-icon"></i>
                            أفراد الأسرة
                        </h3>
                        <button type="button" class="btn btn-sm btn-primary" onclick="addFamilyMember()">
                            <i class="bi bi-plus-circle me-1"></i>
                            إضافة فرد جديد
                        </button>
                    </div>

                    <div id="family-members-container">
                        @if(isset($familyMembers) && $familyMembers->count() > 0)
                            @foreach($familyMembers as $index => $member)
                                @php
                                    $memberIdentityValue = old("family_members.$index.identity_number", $member->person_id ?? '');
                                    $memberIdentityLabel = \App\Support\DeceasedIdentityIndex::label($memberIdentityValue, $deceasedLabels);
                                @endphp
                                <div class="family-member-card card mb-3 p-3 {{ $memberIdentityLabel === null ? '' : 'is-deceased' }}" data-deceased-card data-member-id="{{ $member->id }}">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h5 class="mb-0">فرد رقم {{ $index + 1 }} <span class="deceased-badge" data-deceased-badge @if($memberIdentityLabel === null) hidden @endif>{{ $memberIdentityLabel }}</span></h5>
                                        <button type="button" class="btn btn-sm btn-danger" onclick="removeFamilyMember(this)">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>

                                    <input type="hidden" name="family_members[{{ $index }}][id]" value="{{ $member->id }}">
                                    <input type="hidden" name="family_members[{{ $index }}][person_id]" value="{{ $member->person_id }}">

                                    <div class="row">
                                        {{-- حقل رقم الهوية مع البحث في قاعدة البيانات المركزية --}}
                                        <div class="col-12 mb-3">
                                            <label class="form-label fw-bold">
                                                <i class="bi bi-card-text me-1"></i>
                                                رقم هوية فرد الأسرة
                                            </label>
                                            <div class="input-group">
                                                <input type="text"
                                                       name="family_members[{{ $index }}][identity_number]"
                                                       id="family_member_identity_{{ $index }}"
                                                       data-deceased-check
                                                       class="form-control"
                                                       value="{{ old("family_members.$index.identity_number", $member->person_id ?? '') }}"
                                                       placeholder="أدخل رقم الهوية (9 أرقام) "
                                                       pattern="[0-9]{9,10}"
                                                       maxlength="10"
                                                       oninput="this.value = this.value.replace(/[^0-9]/g, ''); searchFamilyMemberInCivil({{ $index }}, this.value);">
                                                <span class="input-group-text bg-light" id="family_member_spinner_{{ $index }}" style="display: none;">
                                                    <i class="bi bi-hourglass-split text-primary"></i>
                                                </span>
                                            </div>
                                            <div id="family_member_search_status_{{ $index }}" class="mt-1" style="display: none;">
                                                <small class="text-info">
                                                    <i class="bi bi-hourglass-split me-1"></i>
                                                    <span id="family_member_status_text_{{ $index }}">جاري البحث...</span>
                                                </small>
                                            </div>
                                        </div>

                                        {{-- 4 حقول منفصلة للاسم --}}
                                        <div class="col-12 mb-3">
                                            <label class="form-label fw-bold">اسم فرد الأسرة</label>
                                            <div class="row g-2">
                                                <div class="col-md-3 col-6">
                                                    <label class="small text-muted">الاسم الأول</label>
                                                    <input type="text" name="family_members[{{ $index }}][first_name]"
                                                           id="family_member_first_name_{{ $index }}"
                                                           class="form-control"
                                                           value="{{ old("family_members.$index.first_name", $member->first_name ?? '') }}"
                                                           placeholder="الاسم الأول">
                                                </div>
                                                <div class="col-md-3 col-6">
                                                    <label class="small text-muted">اسم الأب</label>
                                                    <input type="text" name="family_members[{{ $index }}][second_name]"
                                                           id="family_member_second_name_{{ $index }}"
                                                           class="form-control"
                                                           value="{{ old("family_members.$index.second_name", $member->second_name ?? '') }}"
                                                           placeholder="اسم الأب">
                                                </div>
                                                <div class="col-md-3 col-6">
                                                    <label class="small text-muted">اسم الجد</label>
                                                    <input type="text" name="family_members[{{ $index }}][third_name]"
                                                           id="family_member_third_name_{{ $index }}"
                                                           class="form-control"
                                                           value="{{ old("family_members.$index.third_name", $member->third_name ?? '') }}"
                                                           placeholder="اسم الجد">
                                                </div>
                                                <div class="col-md-3 col-6">
                                                    <label class="small text-muted">اسم العائلة</label>
                                                    <input type="text" name="family_members[{{ $index }}][last_name]"
                                                           id="family_member_last_name_{{ $index }}"
                                                           class="form-control"
                                                           value="{{ old("family_members.$index.last_name", $member->last_name ?? '') }}"
                                                           placeholder="اسم العائلة">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">تاريخ الميلاد (للأخ/الأخت)</label>
                                            <input type="date" name="family_members[{{ $index }}][birthdate]"
                                                   id="family_member_birthdate_{{ $index }}"
                                                   class="form-control"
                                                   value="{{ old("family_members.$index.birthdate", $member->person_birth_date) }}">
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">الجنس</label>
                                            <select name="family_members[{{ $index }}][gender]"
                                                    id="family_member_gender_{{ $index }}"
                                                    class="form-select">
                                                <option value="">اختر الجنس</option>
                                                <option value="1" {{ old("family_members.$index.gender", $member->person_gender) == 1 ? 'selected' : '' }}>ذكر</option>
                                                <option value="2" {{ old("family_members.$index.gender", $member->person_gender) == 2 ? 'selected' : '' }}>أنثى</option>
                                            </select>
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">الحالة الصحية</label>
                                            <select name="family_members[{{ $index }}][person_health_status]"
                                                    id="family_member_health_status_{{ $index }}"
                                                    class="form-select">
                                                <option value="">اختر الحالة الصحية</option>
                                                @foreach($healthStatuses->where('description', '!=', 'Unknown') as $healthStatus)
                                                    <option value="{{ $healthStatus->id }}" {{ old("family_members.$index.person_health_status", $member->person_health_status) == $healthStatus->id ? 'selected' : '' }}>
                                                        {{ $healthStatus->description }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">المستوى التعليمي</label>
                                            <select name="family_members[{{ $index }}][person_academic_degree]"
                                                    id="family_member_academic_degree_{{ $index }}"
                                                    class="form-select">
                                                <option value="">اختر المستوى التعليمي</option>
                                                @foreach($academicDegrees as $academicDegree)
                                                    <option value="{{ $academicDegree->id }}" {{ old("family_members.$index.person_academic_degree", $member->person_academic_degree) == $academicDegree->id ? 'selected' : '' }}>
                                                        {{ $academicDegree->description }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="col-md-12 mb-3">
                                            <label class="form-label">وصف الحالة الصحية</label>
                                            <textarea name="family_members[{{ $index }}][person_health_note]"
                                                      id="family_member_health_note_{{ $index }}"
                                                      data-optional="1"
                                                      class="form-control"
                                                      rows="2"
                                                      placeholder="أدخل وصف الحالة الصحية">{{ old("family_members.$index.person_health_note", $member->person_health_note ?? '') }}</textarea>
                                        </div>

                                        <div class="col-md-12 mb-3">
                                            <label class="form-label">ملاحظات</label>
                                            <textarea name="family_members[{{ $index }}][notes]"
                                                      data-optional="1"
                                                      class="form-control"
                                                      rows="3"
                                                      placeholder="أدخل ملاحظات فرد الأسرة">{{ old("family_members.$index.notes", $member->person_note ?? '') }}</textarea>
                                        </div>

                                        @if(($showAttachmentsSection ?? true) && ($showFamilyAttachmentsSection ?? true))
                                            <div class="col-12">
                                                <div class="family-attachment-target" data-person-key="family_{{ $index }}"></div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle me-2"></i>
                                لا يوجد أفراد أسرة مسجلين. يمكنك إضافة أفراد جدد بالضغط على زر "إضافة فرد جديد".
                            </div>
                        @endif
                    </div>
                </div>
                @endif

                {{-- 🆕 لم يعد هناك قسم مرفقات موحّد: البطاقات موزّعة داخل أقسامها --}}
                {{-- يبقى شريط التقدّم فقط ليستخدمه زر الحفظ --}}
                <div id="update-upload-status" class="alert alert-primary d-none my-3" role="status"></div>

                {{-- تم إزالة القسم المنفصل للحساب البنكي - الحقول الآن ضمن النموذج القابل للتعديل --}}

                {{-- Action Buttons --}}
                <div class="card card-custom p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <a href="{{ route('user.dashboard') }}" class="btn btn-back">
                            <i class="bi bi-arrow-right me-2"></i>
                            رجوع
                        </a>
                        <button type="submit" class="btn btn-save">
                            <i class="bi bi-save me-2"></i>
                            حفظ التغييرات
                        </button>
                    </div>
                </div>
            @else
                {{-- No Fields Enabled --}}
                <div class="no-fields-alert">
                    <i class="bi bi-exclamation-triangle" style="font-size: 3rem; color: #ffc107;"></i>
                    <h3 class="mt-3 mb-2">لا توجد حقول مفعلة</h3>
                    <p class="text-muted">
                        لم يتم تفعيل أي حقول للعرض من قبل الجمعية.
                        <br>
                        يرجى التواصل مع الإدارة لتفعيل الحقول المطلوبة.
                    </p>
                    <a href="{{ route('user.dashboard') }}" class="btn btn-back mt-3">
                        <i class="bi bi-arrow-right me-2"></i>
                        العودة للرئيسية
                    </a>
                </div>
            @endif
        </form>

        <script src="{{ asset("js/vendor/sweetalert2.all.min.js") }}"></script>
        <script>
        // خريطة هويات المتوفين لهذه الصفحة فقط (من DeceasedIdentityIndex::index)
        window.DECEASED_LABELS = @json($deceasedLabels);

        // التحكم الديناميكي الكامل في حقول الأم
        function updateMotherFieldsVisibility() {
            const guardianRelationship = document.querySelector('[name="fields[field_guardian_relationship]"]') ||
                                        document.querySelector('[name="fields[field_data_relationship]"]') ||
                                        document.getElementById('guardian_relationship');
            const motherStatusSelect = document.querySelector('[name="fields[field_mother_status]"]');

            if (!motherStatusSelect) return;

            // ✅ FIX: التحقق من أن المعيل هو الأم (ID = 1)
            const isMotherGuardian = guardianRelationship && guardianRelationship.value == '1';
            const motherStatus = motherStatusSelect.value;

            console.log('تحديث ظهور حقول الأم:', { isMotherGuardian, motherStatus });

            // حقول الأم المتوفية
            const motherDeathFields = [
                'field_mother_first_name',
                'field_mother_id',
                'field_mother_death_date',
                'field_mother_death_reason'
            ];

            // حقول الأم الحية (مع رقم الهوية أولاً)
            const livingMotherFields = [
                'field_living_mother_id',
                'field_living_mother_first_name',
                'field_living_mother_second_name',
                'field_living_mother_third_name',
                'field_living_mother_last_name'
            ];

            // إخفاء/إظهار قسم اختيار حالة الأم
            const motherStatusWrapper = motherStatusSelect.closest('.col-6, .col-12, .col-md-6');
            if (motherStatusWrapper) {
                motherStatusWrapper.style.display = isMotherGuardian ? 'none' : '';
            }

            if (isMotherGuardian) {
                // المعيل هو الأم - إخفاء جميع الحقول
                livingMotherFields.forEach(fieldName => {
                    const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                    const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                    if (wrapper) wrapper.style.display = 'none';
                    if (input) input.removeAttribute('required');
                });
                motherDeathFields.forEach(fieldName => {
                    const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                    const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                    if (wrapper) wrapper.style.display = 'none';
                    if (input) input.removeAttribute('required');
                });
                // 🔥 إخفاء wrapper حقول اسم الأم المتوفية
                document.querySelectorAll('.mother-deceased-field').forEach(el => {
                    el.style.display = 'none';
                    el.querySelectorAll('input, select, textarea').forEach(input => input.removeAttribute('required'));
                });
            } else {
                // المعيل ليس الأم - عرض الحقول حسب الاختيار
                if (motherStatus === 'متوفية') {
                    // عرض حقول الأم المتوفية فقط
                    motherDeathFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        if (wrapper) wrapper.style.display = '';
                    });
                    // 🔥 عرض wrapper حقول اسم الأم المتوفية
                    document.querySelectorAll('.mother-deceased-field').forEach(el => {
                        el.style.display = '';
                    });
                    livingMotherFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                        if (wrapper) wrapper.style.display = 'none';
                        if (input) input.removeAttribute('required');
                    });
                } else if (motherStatus === 'حية') {
                    // عرض حقول الأم الحية فقط
                    livingMotherFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        if (wrapper) wrapper.style.display = '';
                    });
                    motherDeathFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                        if (wrapper) wrapper.style.display = 'none';
                        if (input) input.removeAttribute('required');
                    });
                    // 🔥 إخفاء wrapper حقول اسم الأم المتوفية
                    document.querySelectorAll('.mother-deceased-field').forEach(el => {
                        el.style.display = 'none';
                        el.querySelectorAll('input, select, textarea').forEach(input => input.removeAttribute('required'));
                    });
                } else {
                    // لم يتم الاختيار - إخفاء جميع حقول البيانات
                    livingMotherFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                        if (wrapper) wrapper.style.display = 'none';
                        if (input) input.removeAttribute('required');
                    });
                    motherDeathFields.forEach(fieldName => {
                        const wrapper = document.querySelector(`[name="fields[${fieldName}]"]`)?.closest('.col-6, .col-12, .col-md-6');
                        const input = document.querySelector(`[name="fields[${fieldName}]"]`);
                        if (wrapper) wrapper.style.display = 'none';
                        if (input) input.removeAttribute('required');
                    });
                    // 🔥 إخفاء wrapper حقول اسم الأم المتوفية
                    document.querySelectorAll('.mother-deceased-field').forEach(el => {
                        el.style.display = 'none';
                        el.querySelectorAll('input, select, textarea').forEach(input => input.removeAttribute('required'));
                    });
                }
            }

            // مرفقات الأم تتبع القرار نفسه فوراً. الحالة الفارغة تُترك كما صيِّرت
            // الصفحة، لأن مرجعها حينها القيمة المحفوظة أو dead_people.
            if (typeof syncUpdateMotherAttachmentCards === 'function') {
                if (isMotherGuardian) {
                    syncUpdateMotherAttachmentCards(false);
                } else if (motherStatus === 'حية' || motherStatus === 'متوفية') {
                    syncUpdateMotherAttachmentCards(motherStatus === 'متوفية');
                }
            }
        }

        // دالة مساعدة للتوافق
        function toggleMotherFields(status) {
            updateMotherFieldsVisibility();
        }

        // التحكم في إظهار/إخفاء حقول العلاج (تكاليف العلاج + الوضع الصحي للمكفول)
        function toggleTreatmentCost(value) {
            const treatmentCostWrapper = document.getElementById('treatment_cost_field_wrapper');
            const orphanHealthWrapper = document.getElementById('orphan_health_field_wrapper');

            if (value === 'نعم') {
                if (treatmentCostWrapper) treatmentCostWrapper.style.display = '';
                if (orphanHealthWrapper) orphanHealthWrapper.style.display = '';
            } else {
                if (treatmentCostWrapper) treatmentCostWrapper.style.display = 'none';
                if (orphanHealthWrapper) orphanHealthWrapper.style.display = 'none';
            }
        }

        // التحكم في إظهار/إخفاء حقل نوع المرض والتكاليف
        function toggleFamilyDiseaseCost(value) {
            const wrapper = document.getElementById('family_disease_cost_field_wrapper');
            if (wrapper) {
                if (value === 'نعم') {
                    wrapper.style.display = '';
                } else {
                    wrapper.style.display = 'none';
                }
            }
        }

        // تهيئة حالة الحقول المشروطة عند تحميل الصفحة
        document.addEventListener('DOMContentLoaded', function() {
            const motherStatusSelect = document.querySelector('[name="fields[field_mother_status]"]');
            const guardianRelationship = document.querySelector('[name="fields[field_guardian_relationship]"]') ||
                                        document.querySelector('[name="fields[field_data_relationship]"]') ||
                                        document.getElementById('guardian_relationship');

            if (motherStatusSelect) {
                // التهيئة الأولية
                // ✅ FIX: إذا كان المعيل هو الأم (ID = 1)، تعيين حالة الأم إلى "حية" تلقائياً
                if (guardianRelationship && guardianRelationship.value == '1' && !motherStatusSelect.value) {
                    motherStatusSelect.value = 'حية';
                    motherStatusSelect.disabled = true;
                }

                // تحديث الظهور عند التحميل
                updateMotherFieldsVisibility();

                // مراقبة تغيير حالة الأم
                motherStatusSelect.addEventListener('change', function() {
                    updateMotherFieldsVisibility();
                });

                // مراقبة تغيير صلة القرابة
                if (guardianRelationship) {
                    guardianRelationship.addEventListener('change', function() {
                        // ✅ FIX: إذا كان المعيل هو الأم (ID = 1)
                        if (this.value == '1') {
                            // المعيل هو الأم
                            motherStatusSelect.value = 'حية';
                            motherStatusSelect.disabled = true;
                        } else {
                            // المعيل ليس الأم
                            motherStatusSelect.disabled = false;
                            // إذا كانت القيمة "حية" تلقائياً، إفراغها
                            if (motherStatusSelect.value === 'حية') {
                                motherStatusSelect.value = '';
                            }
                        }
                        updateMotherFieldsVisibility();
                    });
                }
            }

            // تهيئة حقل تكاليف العلاج والوضع الصحي
            const receivesTreatmentSelect = document.getElementById('field_receives_treatment');
            if (receivesTreatmentSelect) {
                toggleTreatmentCost(receivesTreatmentSelect.value);
            }

            // تهيئة حقل نوع المرض والتكاليف
            const familySickMemberSelect = document.getElementById('field_family_sick_member');
            if (familySickMemberSelect) {
                toggleFamilyDiseaseCost(familySickMemberSelect.value);
            }

            // 🔥 حذف الحقول المخفية قبل الإرسال - حل جذري نهائي
            const form = document.getElementById('sponsorshipForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    // حذف required من جميع الحقول المخفية
                    removeRequiredFromHiddenFields();
                });
            }
        });

        // 🔥 دالة إزالة required من الحقول المخفية - حل جذري 100%
        function removeRequiredFromHiddenFields() {
            // البحث عن جميع الحقول في الفورم
            const allInputs = document.querySelectorAll('#sponsorshipForm input, #sponsorshipForm select, #sponsorshipForm textarea');

            allInputs.forEach(input => {
                // تحقق إذا كان الحقل مخفي (غير مرئي)
                if (!isElementVisible(input)) {
                    // إزالة required
                    input.removeAttribute('required');
                    console.log('🔥 إزالة required من حقل مخفي:', input.name);
                }
            });

            console.log('✅ تم إزالة required من جميع الحقول المخفية');
        }

        // دالة فحص إذا كان العنصر مرئي
        function isElementVisible(el) {
            if (!el) return false;

            // فحص الحقل نفسه
            const style = window.getComputedStyle(el);
            if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
                return false;
            }

            // فحص جميع العناصر الأب
            let parent = el.parentElement;
            while (parent && parent !== document.body) {
                const parentStyle = window.getComputedStyle(parent);
                if (parentStyle.display === 'none' || parentStyle.visibility === 'hidden') {
                    return false;
                }
                parent = parent.parentElement;
            }

            return true;
        }

        // البحث في قاعدة البيانات المركزية عند إدخال رقم الهوية
        function searchCivilRegistry(identityNumber, personType) {
            if (!identityNumber || identityNumber.length < 9) {
                return;
            }

            fetch('{{ route("user.search-civil-registry") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    identity_number: identityNumber,
                    person_type: personType
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    fillNameFieldsFromCivilRegistry(data.data, personType);
                }
            })
            .catch(error => {
                console.error('خطأ في البحث في قاعدة البيانات المركزية:', error);
            });
        }

        // ملء حقول الاسم من قاعدة البيانات المركزية
        function fillNameFieldsFromCivilRegistry(data, personType) {
            if (personType === 'father') {
                setInputValue('names[father][first_name]', data.first_name);
                setInputValue('names[father][second_name]', data.second_name);
                setInputValue('names[father][third_name]', data.third_name);
                setInputValue('names[father][last_name]', data.last_name);
            } else if (personType === 'mother') {
                setInputValue('names[mother][first_name]', data.first_name);
                setInputValue('names[mother][second_name]', data.second_name);
                setInputValue('names[mother][third_name]', data.third_name);
                setInputValue('names[mother][last_name]', data.last_name);
            } else if (personType === 'living_mother') {
                // ملء حقول الأم الحية
                setInputValue('fields[field_living_mother_first_name]', data.first_name);
                setInputValue('fields[field_living_mother_second_name]', data.second_name);
                setInputValue('fields[field_living_mother_third_name]', data.third_name);
                setInputValue('fields[field_living_mother_last_name]', data.last_name);
            }

            Swal.fire({
                icon: 'success',
                title: 'تم جلب البيانات',
                text: 'تم جلب بيانات الاسم من قاعدة البيانات المركزية',
                timer: 2000,
                showConfirmButton: false
            });
        }

        // دالة مساعدة لتعيين قيمة حقل
        function setInputValue(name, value) {
            const input = document.querySelector('[name="' + name + '"]');
            if (input && value) {
                input.value = value;
            }
        }

        // إضافة مستمعي أحداث لحقول رقم هوية الأب والأم
        document.addEventListener('DOMContentLoaded', function() {
            // حقل رقم هوية الأب
            const fatherIdInput = document.querySelector('[name="fields[field_father_id]"]');
            if (fatherIdInput) {
                fatherIdInput.addEventListener('blur', function() {
                    searchCivilRegistry(this.value, 'father');
                });
            }

            // حقل رقم هوية الأم المتوفية
            const motherIdInput = document.querySelector('[name="fields[field_mother_id]"]');
            if (motherIdInput) {
                motherIdInput.addEventListener('blur', function() {
                    searchCivilRegistry(this.value, 'mother');
                });
            }

            // 🆕 حقل رقم هوية الأم الحية
            const livingMotherIdInput = document.querySelector('[name="fields[field_living_mother_id]"]');
            if (livingMotherIdInput) {
                livingMotherIdInput.addEventListener('blur', function() {
                    if (this.value && this.value.length >= 9) {
                        searchCivilRegistry(this.value, 'living_mother');
                    }
                });
            }
        });

        // === دوال البحث عن المعيل في قاعدة البيانات المركزية ===
        let guardianSearchTimeout = null;

        // التعامل مع إدخال رقم هوية المعيل
        function handleGuardianIdentityInput(input) {
            const value = input.value.replace(/\D/g, ''); // إزالة غير الأرقام
            input.value = value;

            // إظهار حالة البحث عند إدخال 9 أرقام
            if (value.length >= 9) {
                clearTimeout(guardianSearchTimeout);
                guardianSearchTimeout = setTimeout(function() {
                    searchGuardianInCivilRegistry();
                }, 500); // انتظار 500ms قبل البحث
            }
        }

        // البحث عن المعيل في قاعدة البيانات المركزية
        function searchGuardianInCivilRegistry() {
            const identityInput = document.getElementById('guardian_identity_search');
            const statusDiv = document.getElementById('guardianSearchStatus');
            const statusText = document.getElementById('searchStatusText');
            const searchBtn = document.getElementById('searchGuardianBtn');

            if (!identityInput) return;

            const identityNumber = identityInput.value.trim();

            if (identityNumber.length < 9) {
                Swal.fire({
                    icon: 'warning',
                    title: 'رقم هوية غير صالح',
                    text: 'يجب إدخال 9 أرقام على الأقل',
                    timer: 2000,
                    showConfirmButton: false
                });
                return;
            }

            // إظهار حالة البحث
            if (statusDiv) statusDiv.style.display = 'block';
            if (statusText) statusText.textContent = 'جاري البحث عن بيانات المعيل في قاعدة البيانات المركزية...';
            identityInput.classList.remove('search-success', 'search-error');
            if (searchBtn) searchBtn.disabled = true;

            fetch('{{ route("user.search-civil-registry") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    identity_number: identityNumber,
                    person_type: 'guardian'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (searchBtn) searchBtn.disabled = false;

                if (data.success) {
                    identityInput.classList.add('search-success');
                    // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة أو عدمها
                    if (statusText) statusText.innerHTML = '<span class="text-success"><i class="bi bi-check-circle me-1"></i>تم العثور على البيانات وتعبئة الحقول</span>';

                    // ملء حقول المعيل مع جميع البيانات المرتبطة بملفه
                    fillGuardianFieldsFromCivilRegistry(data.data, data.linked);

                    setTimeout(function() {
                        if (statusDiv) statusDiv.style.display = 'none';
                    }, 3000);
                } else {
                    identityInput.classList.add('search-error');
                    if (statusText) statusText.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i>' + (data.message || 'لم يتم العثور على بيانات') + '</span>';
                }
            })
            .catch(error => {
                if (searchBtn) searchBtn.disabled = false;
                identityInput.classList.add('search-error');
                if (statusText) statusText.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i>حدث خطأ أثناء البحث</span>';
                console.error('خطأ في البحث:', error);
            });
        }

        // ملء حقول المعيل من قاعدة البيانات المركزية
        function fillGuardianFieldsFromCivilRegistry(data, linked) {
            // حقول الاسم
            setInputValueWithHighlight('fields[field_data_first_name]', data.first_name);
            setInputValueWithHighlight('fields[field_data_father_name]', data.second_name);
            setInputValueWithHighlight('fields[field_data_grand_father_name]', data.third_name);
            setInputValueWithHighlight('fields[field_data_family_name]', data.last_name);

            // تاريخ الميلاد
            if (data.birth_date) {
                setInputValueWithHighlight('fields[field_data_birth_date]', data.birth_date);
            }

            // المدينة
            if (data.city) {
                setSelectValueWithHighlight('fields[field_data_city]', data.city);
            }

            // صلة قابة المعيل (يوجد فقط عند الجلب من جدول data)
            if (data.relationship) {
                setSelectValueWithHighlight('fields[field_data_relationship]', data.relationship);
            }

            // رقم الهاتف والعنوان الحالي
            if (data.phone_number) {
                setInputValueWithHighlight('fields[field_data_phone_number]', data.phone_number);
            }
            if (data.current_address) {
                setInputValueWithHighlight('fields[field_housing_address_detail]', data.current_address);
            }

            // جميع البيانات المرتبطة بملف المعيل
            applyLinkedFileData(linked);

            // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة أو ما تم استرجاعه
            Swal.fire({
                icon: 'success',
                title: 'تم تعبئة الحقول',
                text: 'تم جلب البيانات بنجاح',
                timer: 3000,
                showConfirmButton: false
            });
        }

        // تطبيق جميع البيانات المرتبطة بملف المعيل (أفراد الأسرة، المتوفون، الحساب البنكي، حقول البوابة)
        function applyLinkedFileData(linked) {
            const summary = { family: 0, dead: 0, bank: 0, portal: 0 };
            if (!linked) return summary;

            // 1) أفراد الأسرة
            const members = Array.isArray(linked.family_members) ? linked.family_members : [];
            const container = document.getElementById('family-members-container');
            if (container && members.length) {
                const existing = new Set();
                container.querySelectorAll('input[name$="[identity_number]"]').forEach(function(el) {
                    const v = (el.value || '').trim();
                    if (v) existing.add(v);
                });

                members.forEach(function(member) {
                    const personId = String(member.person_id || '').trim();
                    if (!personId || existing.has(personId)) return;

                    addFamilyMember();
                    const idx = familyMemberIndex - 1;
                    setInputValueWithHighlight('family_members[' + idx + '][identity_number]', personId);
                    setInputValueWithHighlight('family_members[' + idx + '][first_name]', member.first_name);
                    setInputValueWithHighlight('family_members[' + idx + '][second_name]', member.second_name);
                    setInputValueWithHighlight('family_members[' + idx + '][third_name]', member.third_name);
                    setInputValueWithHighlight('family_members[' + idx + '][last_name]', member.last_name);
                    setInputValueWithHighlight('family_members[' + idx + '][birthdate]', member.birth_date);
                    setSelectValueWithHighlight('family_members[' + idx + '][gender]', member.gender ? String(member.gender) : '');
                    setInputValueWithHighlight('family_members[' + idx + '][notes]', member.notes);

                    existing.add(personId);
                    summary.family++;
                });
            }

            // 2) المتوفون (الأب والأم)
            const dead = Array.isArray(linked.dead_people) ? linked.dead_people : [];
            if (dead.length) {
                const d = dead[0];
                if (d.father_id || d.father_first_name || d.father_death_date) {
                    setInputValueWithHighlight('fields[field_father_id]', d.father_id);
                    setInputValueWithHighlight('fields[field_father_first_name]', d.father_first_name);
                    setInputValueWithHighlight('fields[field_father_death_date]', d.father_death_date);
                    setInputValueWithHighlight('fields[field_father_death_reason]', d.father_death_reason);
                    summary.dead++;
                }
                if (d.mother_id || d.mother_first_name || d.mother_death_date) {
                    setInputValueWithHighlight('fields[field_mother_id]', d.mother_id);
                    setInputValueWithHighlight('fields[field_mother_first_name]', d.mother_first_name);
                    setInputValueWithHighlight('fields[field_mother_death_date]', d.mother_death_date);
                    setInputValueWithHighlight('fields[field_mother_death_reason]', d.mother_death_reason);
                    if (d.mother_death_date) {
                        setSelectValueWithHighlight('fields[field_mother_status]', 'متوفية');
                    }
                    summary.dead++;
                }
            }

            // 3) الحساب البنكي المعتمد
            const accounts = Array.isArray(linked.bank_accounts) ? linked.bank_accounts : [];
            if (accounts.length) {
                const account = accounts.find(function(a) { return Number(a.check_account) === 1; }) || accounts[0];
                setSelectValueWithHighlight('fields[field_guardian_bank_name]', account.bank_name !== null && account.bank_name !== undefined ? String(account.bank_name) : '');
                setInputValueWithHighlight('fields[field_guardian_account_owner_name]', account.account_owner_name);
                setInputValueWithHighlight('fields[field_guardian_id_owner]', account.person_owner_identity_number);
                setInputValueWithHighlight('fields[field_guardian_phone_number]', account.phone_number);
                setInputValueWithHighlight('fields[field_guardian_iban_usd]', account.iban_usd);
                setInputValueWithHighlight('fields[field_guardian_iban_shekel]', account.iban_shekel);
                summary.bank = 1;
            }

            // 4) حقول البوابة المحفوظة سابقاً (تعبئة الحقول الفارغة فقط)
            const portalFields = linked.portal_fields || {};
            Object.keys(portalFields).forEach(function(key) {
                if (!key) return;
                const el = document.querySelector('[name="fields[' + key + ']"]');
                if (!el) return;
                const value = portalFields[key];
                if (value === null || value === undefined || value === '') return;
                if (el.tagName === 'SELECT') {
                    if (!el.value) setSelectValueWithHighlight('fields[' + key + ']', String(value));
                } else if (!el.value) {
                    setInputValueWithHighlight('fields[' + key + ']', value);
                    summary.portal++;
                }
            });

            return summary;
        }

        // متغير لتتبع عملية البحث التلقائي للمتوفين
        let deceasedSearchTimeout = {};
        let deceasedSearchInProgress = {};
        let deceasedLastSearchedId = {}; // لتتبع آخر رقم هوية تم البحث عنه بنجاح

        // دالة البحث التلقائي عند إدخال رقم الهوية
        function autoSearchDeceased(personType, value) {
            // إلغاء أي بحث سابق
            if (deceasedSearchTimeout[personType]) {
                clearTimeout(deceasedSearchTimeout[personType]);
            }

            // مسح الحقول إذا كان الرقم غير مكتمل
            if (value.length < 9) {
                const spinner = document.getElementById('deceased_' + personType + '_spinner');
                if (spinner) spinner.style.display = 'none';
                return;
            }

            // إذا كان البحث جاري بالفعل أو تم البحث عن نفس الرقم سابقاً، لا تبدأ بحث جديد
            if (deceasedSearchInProgress[personType] || deceasedLastSearchedId[personType] === value) {
                return;
            }

            // تأخير قصير للتأكد من اكتمال الإدخال
            deceasedSearchTimeout[personType] = setTimeout(function() {
                searchDeceasedInCivilRegistry(personType);
            }, 300);
        }

        // دالة البحث عن المتوفين (أب/أم) في قاعدة البيانات المركزية
        function searchDeceasedInCivilRegistry(personType) {
            const identityInput = document.getElementById('deceased_' + personType + '_id');
            const spinner = document.getElementById('deceased_' + personType + '_spinner');

            if (!identityInput) return;

            const identityNumber = identityInput.value.trim();

            if (identityNumber.length < 9) {
                return;
            }

            // تفعيل حالة البحث
            deceasedSearchInProgress[personType] = true;
            if (spinner) spinner.style.display = 'flex';
            identityInput.classList.remove('search-success', 'search-error');

            fetch('{{ route("user.search-civil-registry") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    identity_number: identityNumber,
                    person_type: personType
                })
            })
            .then(response => response.json())
            .then(data => {
                deceasedSearchInProgress[personType] = false;
                const spinner = document.getElementById('deceased_' + personType + '_spinner');
                if (spinner) spinner.style.display = 'none';

                const identityInput = document.getElementById('deceased_' + personType + '_id');

                if (data.success) {
                    // حفظ رقم الهوية الذي تم البحث عنه بنجاح
                    deceasedLastSearchedId[personType] = identityNumber;

                    if (identityInput) {
                        identityInput.classList.remove('search-error');
                        identityInput.classList.add('search-success');
                    }

                    // ملء حقول المتوفي
                    fillDeceasedFieldsFromCivilRegistry(personType, data.data);
                } else {
                    if (identityInput) {
                        identityInput.classList.remove('search-success');
                        identityInput.classList.add('search-error');
                    }
                }
            })
            .catch(error => {
                deceasedSearchInProgress[personType] = false;
                const spinner = document.getElementById('deceased_' + personType + '_spinner');
                if (spinner) spinner.style.display = 'none';

                const identityInput = document.getElementById('deceased_' + personType + '_id');
                if (identityInput) {
                    identityInput.classList.remove('search-success');
                    identityInput.classList.add('search-error');
                }
                console.error('خطأ في البحث:', error);
            });
        }

        // ملء حقول المتوفي من قاعدة البيانات المركزية
        function fillDeceasedFieldsFromCivilRegistry(personType, data) {
            // حقول الاسم
            setDeceasedInputValueWithHighlight('deceased_' + personType + '_first_name', data.first_name);
            setDeceasedInputValueWithHighlight('deceased_' + personType + '_second_name', data.second_name);
            setDeceasedInputValueWithHighlight('deceased_' + personType + '_third_name', data.third_name);
            setDeceasedInputValueWithHighlight('deceased_' + personType + '_last_name', data.last_name);

            // تاريخ الميلاد
            if (data.birth_date) {
                setDeceasedInputValueWithHighlight('deceased_' + personType + '_birth_date', data.birth_date);
            }
        }

        // دالة مساعدة لتعيين قيمة حقل متوفي مع تأثير التمييز
        function setDeceasedInputValueWithHighlight(fieldId, value) {
            const input = document.getElementById(fieldId);
            if (input && value) {
                input.value = value;
                input.classList.add('field-updated');
                setTimeout(function() {
                    input.classList.remove('field-updated');
                }, 1000);
            }
        }

        // دالة مساعدة لتعيين قيمة حقل مع تأثير التمييز
        function setInputValueWithHighlight(name, value) {
            const input = document.querySelector('[name="' + name + '"]');
            if (!input || !value) return;

            // القوائم المنسدلة تُعبأ عبر دالة مخصصة لضمان مطابقة الخيارات
            if (input.tagName === 'SELECT') {
                setSelectValueWithHighlight(name, value);
                return;
            }

            input.value = value;
            input.classList.add('field-updated');
            // التعبئة من السجل المدني لا تُطلق input، فلا بدّ من تحديث التلوين يدويًا
            if (input.hasAttribute('data-deceased-check') && window.deceasedLiveMark) {
                window.deceasedLiveMark(input);
            }
            setTimeout(function() {
                input.classList.remove('field-updated');
            }, 1000);
        }

        // دالة مساعدة لتعيين قيمة select مع تأثير التمييز
        function setSelectValueWithHighlight(name, value) {
            const select = document.querySelector('[name="' + name + '"]');
            if (select && value) {
                // البحث عن الخيار المطابق
                const expected = String(value);
                for (let option of select.options) {
                    if (String(option.value) === expected || option.text === expected) {
                        select.value = option.value;
                        select.classList.add('field-updated');
                        setTimeout(function() {
                            select.classList.remove('field-updated');
                        }, 1000);
                        break;
                    }
                }
            }
        }

        // ============================================================
        // ✅ تحقق قبل الحفظ: جميع الحقول الظاهرة يجب أن تكون معبأة
        // ============================================================
        const FIELDS_TO_SKIP_ON_VALIDATE = ['hidden', 'file', 'checkbox', 'radio', 'submit', 'button', 'image', 'reset'];

        function getFieldLabelForValidation(el) {
            var label = '';
            if (el.labels && el.labels.length > 0) {
                label = el.labels[0].textContent || '';
            }
            if (!label) {
                var container = el.closest('.col, .mb-3, .form-group, .border, .input-group');
                var containerLabel = container ? container.querySelector('label') : null;
                if (containerLabel) label = containerLabel.textContent || '';
            }
            if (!label) label = el.placeholder || '';
            if (!label) label = el.name || '';
            return label.replace(/[*\n\r\t]+/g, ' ').replace(/\s+/g, ' ').trim();
        }

        function collectEmptyVisibleFields(form) {
            var empty = [];
            if (!form) return empty;
            form.querySelectorAll('input[name], select[name], textarea[name]').forEach(function(el) {
                if (el.disabled || el.readOnly || el.dataset.optional === '1') return;
                var type = (el.type || '').toLowerCase();
                if (FIELDS_TO_SKIP_ON_VALIDATE.indexOf(type) !== -1) return;
                if (typeof isElementVisible === 'function' && !isElementVisible(el)) return;
                if ((el.value || '').trim() === '') empty.push(el);
            });
            return empty;
        }

        function markFieldAsMissing(el) {
            el.style.border = '2px solid red';
            if (el.dataset.missingListener !== '1') {
                el.dataset.missingListener = '1';
                var clearIfFilled = function() {
                    if ((el.value || '').trim() !== '') {
                        el.style.border = '';
                        el.removeEventListener('input', clearIfFilled);
                        el.removeEventListener('change', clearIfFilled);
                        delete el.dataset.missingListener;
                    }
                };
                el.addEventListener('input', clearIfFilled);
                el.addEventListener('change', clearIfFilled);
            }
        }

        function validateVisibleFieldsBeforeSubmit(form) {
            var missing = collectEmptyVisibleFields(form);
            if (missing.length === 0) return true;

            missing.forEach(markFieldAsMissing);

            var labels = missing.map(getFieldLabelForValidation);
            var shown = labels.slice(0, 15);
            var html = '<div style="text-align: right; line-height: 1.9;">';
            html += '<p style="margin-bottom: 8px;">يجب إدخال جميع الحقول الظاهرة قبل الحفظ. الحقول الناقصة (<b>' + missing.length + '</b>):</p>';
            html += '<ul style="padding-right: 18px; margin: 0;">';
            shown.forEach(function(t) { html += '<li>' + t + '</li>'; });
            if (labels.length > shown.length) {
                html += '<li>... و' + (labels.length - shown.length) + ' حقلاً آخر</li>';
            }
            html += '</ul></div>';

            if (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function') {
                Swal.fire({
                    icon: 'warning',
                    title: 'حقول غير معبأة',
                    html: html,
                    confirmButtonText: 'حسناً',
                    customClass: { htmlContainer: 'text-start' }
                });
            } else {
                alert('يجب إدخال جميع الحقول الظاهرة قبل الحفظ. الحقول الناقصة: ' + labels.join('، '));
            }

            var first = missing[0];
            setTimeout(function() {
                if (first && typeof first.scrollIntoView === 'function') {
                    first.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (first && typeof first.focus === 'function') first.focus({ preventScroll: true });
            }, 350);

            return false;
        }

        @php
            // المرفقات القديمة المحفوظة لا تُرسل للصفحة أصلاً: المطلوب في كل
            // إرسال تحديث ملفات جديدة، فلا وجه لكشف روابط أرشيف المكفول هنا.
            $motherDeathCardHiddenFlag = !empty($motherDeathCardHidden);
            $updateAttachmentPeopleJson = json_encode(collect($attachmentPeople ?? [])->map(function ($person) use ($motherDeathCardHiddenFlag) {
                return [
                    'key' => $person['key'],
                    'label' => $person['label'],
                    'name' => $person['name'],
                    'scope' => $person['scope'] ?? 'family',
                    'drive_eligible' => $person['drive_eligible'],
                    // بطاقة الأم المتوفية تُبنى وتُخفى: التبديل في نفس الصفحة يظهرها
                    // بلا إعادة تحميل، فتبقى مطابقة الحفظ ممكنة دائماً.
                    'hidden' => $person['key'] === 'deceased_mother' && $motherDeathCardHiddenFlag,
                ];
            })->values(), JSON_UNESCAPED_UNICODE);

            // الإلزام وطبيعة الملف (مستند/صورة) من admin/DocumentType_name،
            // وتُبنى في الكونترولر حتى يتطابق ما تعرضه الواجهة مع ما يفرضه الحفظ.
            $updateAttachmentDocTypesJson = json_encode($attachmentDocTypesPayload ?? [], JSON_UNESCAPED_UNICODE);
        @endphp
        const updateAttachmentPeople = <?= $updateAttachmentPeopleJson ?>;
        const updateAttachmentDocumentTypes = <?= $updateAttachmentDocTypesJson ?>;
        const updateAttachmentUploadUrl = '{{ route("user.generalRegistration.uploadChunk") }}';
        const updateAttachmentClientLogUrl = '{{ route("client.log") }}';
        const updateAttachmentSponsorshipId = {{ (int) $sponsorship->id }};
        const updateDraftUserId = {{ (int) auth()->id() }};
        const updateAttachmentFiles = new WeakMap();
        let updateDraftStore = null;
        let updateDraftRestoring = true;
        let updateDraftStopped = false;
        let updateDraftFailed = false;
        let updateDraftPending = 0;
        let updateDraftRevision = 0;
        let updateDraftFingerprint = '';
        let updateDraftPreservedFields = [];
        let updateDraftPreservedRows = [];
        let updateDraftUnplaced = [];
        let updateDraftReady = Promise.resolve();

        function showUpdateDraftStatus(message, warning = false) {
            const status = document.getElementById('update-draft-status');
            if (status) {
                status.textContent = message;
                status.className = warning ? 'text-danger fw-bold' : 'text-success';
            }
        }

        function captureUpdateDraft() {
            const form = document.getElementById('sponsorshipForm');
            const fields = Array.from(form.elements).filter(function (element) {
                return window.PortalUpdateDraft.fieldAllowed(element.name) && !['file', 'password'].includes(element.type);
            }).map(function (element) {
                return {name: element.name, value: element.multiple
                    ? Array.from(element.selectedOptions).map(option => option.value) : element.value,
                    checked: ['checkbox', 'radio'].includes(element.type) ? element.checked : undefined};
            });
            const familyRows = Array.from(form.querySelectorAll('.family-member-card')).map(function (card) {
                const field = card.querySelector('[name^="family_members["]');
                return {index: Number(field.name.match(/^family_members\[(\d+)\]/)[1]), id: card.dataset.memberId};
            });
            const attachments = [];
            form.querySelectorAll('.update-attachment-input').forEach(function (input) {
                (updateAttachmentFiles.get(input) || []).filter(item => !item.removed).forEach(function (item) {
                    attachments.push({id: item.uploadUid, personKey: input.dataset.personKey,
                        docTypeId: input.dataset.docTypeId, needsCrop: !!item.needsCrop, file: item.file});
                });
            });
            return {fields: fields.concat(updateDraftPreservedFields), familyRows: familyRows.concat(updateDraftPreservedRows),
                attachments: attachments.concat(updateDraftUnplaced)};
        }

        function saveUpdateDraft() {
            if (updateDraftRestoring || updateDraftStopped || !updateDraftStore) return Promise.resolve(false);
            const snapshot = captureUpdateDraft();
            const fingerprint = JSON.stringify({...snapshot, attachments: snapshot.attachments.map(function (item) {
                return {...item, file: {name: item.file.name, size: item.file.size, type: item.file.type, lastModified: item.file.lastModified}};
            })});
            if (fingerprint === updateDraftFingerprint) return Promise.resolve(!updateDraftFailed);
            updateDraftFingerprint = fingerprint;
            const revision = ++updateDraftRevision;
            updateDraftPending++;
            showUpdateDraftStatus('جاري حفظ التغييرات والمرفقات على الجهاز...');
            return updateDraftStore.save(snapshot).then(function () {
                if (revision === updateDraftRevision && !updateDraftStopped) {
                    updateDraftFailed = false;
                    showUpdateDraftStatus(updateDraftUnplaced.length
                        ? 'حُفظت المسودة؛ بعض المرفقات تخص بطاقات غير متاحة حالياً ولن تُرسل.'
                        : 'حُفظت المسودة والمرفقات على هذا الجهاز' + (navigator.onLine ? '.' : ' — لا يوجد اتصال بالإنترنت.'), !!updateDraftUnplaced.length);
                }
                return true;
            }).catch(function () {
                updateDraftFailed = true;
                updateDraftFingerprint = '';
                showUpdateDraftStatus('تعذر حفظ أحدث التغييرات على الجهاز؛ قد تكون المساحة ممتلئة. لا تغلق الصفحة قبل الحفظ النهائي أو توفير مساحة.', true);
                return false;
            }).finally(function () { updateDraftPending--; });
        }

        function restoreUpdateDraft(draft) {
            const form = document.getElementById('sponsorshipForm');
            const container = document.getElementById('family-members-container');
            if (container) {
                container.replaceChildren();
                familyMemberIndex = 0;
                draft.familyRows.forEach(function (row) {
                    familyMemberIndex = row.index;
                    addFamilyMember();
                    const card = container.lastElementChild;
                    card.dataset.memberId = row.id;
                    if (!String(row.id).startsWith('new-')) card.querySelector('[name$="[is_new]"]')?.remove();
                });
                familyMemberIndex = Math.max(0, ...draft.familyRows.map(row => row.index + 1));
            } else {
                updateDraftPreservedRows = draft.familyRows;
            }
            draft.fields.forEach(function (field) {
                if (!window.PortalUpdateDraft.fieldAllowed(field.name)) return;
                let elements = Array.from(form.elements).filter(element => element.name === field.name);
                const family = field.name.match(/^family_members\[(\d+)\]\[(id|person_id)\]$/);
                if (!elements.length && family && container) {
                    const card = Array.from(container.querySelectorAll('.family-member-card')).find(function (row) {
                        return row.querySelector('[name^="family_members[' + family[1] + ']"]');
                    });
                    if (card) {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = field.name;
                        card.appendChild(hidden);
                        elements = [hidden];
                    }
                }
                if (!elements.length) updateDraftPreservedFields.push(field);
                elements.forEach(function (element) {
                    if (element.type === 'file' || element.type === 'password') return;
                    if (element.tagName === 'SELECT') {
                        const values = element.multiple ? (field.value || []) : [field.value];
                        values.forEach(function (value) {
                            if (value !== '' && !Array.from(element.options).some(option => option.value === value)) {
                                element.add(new Option('قيمة محفوظة في المسودة: ' + value, value));
                            }
                        });
                    }
                    if (element.multiple) {
                        Array.from(element.options).forEach(option => { option.selected = (field.value || []).includes(option.value); });
                    } else if (element.type === 'radio') {
                        if (element.value === field.value) element.checked = !!field.checked;
                    } else {
                        element.value = field.value;
                        if (element.type === 'checkbox') element.checked = !!field.checked;
                    }
                });
            });
            draft.attachments.forEach(function (saved) {
                const input = Array.from(form.querySelectorAll('.update-attachment-input')).find(function (element) {
                    return element.dataset.personKey === saved.personKey && element.dataset.docTypeId === saved.docTypeId;
                });
                if (!input) {
                    updateDraftUnplaced.push(saved);
                    return;
                }
                const items = updateAttachmentFiles.get(input) || [];
                const item = queueUpdateAttachment(items, saved.file);
                item.uploadUid = saved.id;
                item.needsCrop = !!saved.needsCrop;
                updateAttachmentFiles.set(input, items);
                renderUpdateAttachmentFileList(input);
            });
            updateMotherFieldsVisibility();
            const treatment = form.elements.namedItem('fields[field_receives_treatment]');
            const disease = form.elements.namedItem('fields[field_family_sick_member]');
            if (treatment) toggleTreatmentCost(treatment.value);
            if (disease) toggleFamilyDiseaseCost(disease.value);
        }

        function resumeUpdateDraftUploads() {
            if (updateDraftRestoring || updateAttachmentSubmitting || !navigator.onLine) return;
            collectUpdateAttachmentItems().forEach(function (entry) {
                if (entry.item.needsCrop || entry.item.status === 'uploaded' || entry.item.status === 'uploading') return;
                retryUpdateAttachmentUpload(entry.input, entry.item);
            });
        }

        async function initializeUpdateDraft(form) {
            form.inert = true;
            try {
                updateDraftStore = await window.PortalUpdateDraft.open(updateDraftUserId + ':' + updateAttachmentSponsorshipId);
                const draft = await updateDraftStore.load();
                if (draft) restoreUpdateDraft(draft);
                showUpdateDraftStatus(draft ? 'استُعيدت المسودة والمرفقات من هذا الجهاز؛ لم يتم إرسال حفظ نهائي.' : 'الحفظ المؤقت تلقائي على هذا الجهاز عند تعديل البيانات أو اختيار المرفقات.');
                updateDraftRestoring = false;
                if (draft) await saveUpdateDraft();
                resumeUpdateDraftUploads();
            } catch (_) {
                updateDraftFailed = true;
                updateDraftStopped = true;
                showUpdateDraftStatus('تعذر فتح المسودة المحلية. لا تغلق الصفحة قبل الحفظ النهائي؛ لم تُحذف المسودة السابقة.', true);
            } finally {
                updateDraftRestoring = false;
                form.inert = false;
            }
            form.addEventListener('input', saveUpdateDraft);
            form.addEventListener('change', saveUpdateDraft);
            setInterval(saveUpdateDraft, 2000);
            document.addEventListener('visibilitychange', function () { if (document.hidden) saveUpdateDraft(); });
            window.addEventListener('online', resumeUpdateDraftUploads);
            window.addEventListener('beforeunload', function (event) {
                if (updateDraftFailed || (!updateDraftStopped && updateDraftPending)) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
            form.addEventListener('portal-save-error', function (event) {
                updateAttachmentSubmitting = false;
                form.inert = false;
                Swal.close();
                if (event.detail.status === 422) {
                    collectUpdateAttachmentItems().forEach(function (entry) {
                        entry.item.tempPath = null;
                        entry.item.storedFileName = null;
                        entry.item.uploadPromise = null;
                        entry.item.status = 'pending';
                        entry.item.progress = 0;
                    });
                }
                form.querySelectorAll('.update-attachment-input').forEach(renderUpdateAttachmentFileList);
            });
            form.addEventListener('portal-save-success', function (event) {
                updateDraftStopped = true;
                updateDraftFailed = false;
                updateAttachmentSubmitting = false;
                Swal.close();
                if (updateDraftStore) event.detail.waitUntil(updateDraftStore.clear());
            });
            document.getElementById('update-draft-clear')?.addEventListener('click', async function () {
                if (updateAttachmentSubmitting || !updateDraftStore) return;
                const result = await Swal.fire({icon: 'warning', title: 'حذف المسودة من الجهاز؟',
                    text: 'ستُحذف البيانات والمرفقات غير المحفوظة من هذه المسودة وتُعاد الصفحة إلى بيانات الخادم.',
                    showCancelButton: true, confirmButtonText: 'حذف المسودة', cancelButtonText: 'إلغاء'});
                if (!result.isConfirmed) return;
                const wasStopped = updateDraftStopped;
                updateDraftStopped = true;
                try {
                    await updateDraftStore.clear();
                    updateDraftFailed = false;
                    window.location.reload();
                } catch (_) {
                    updateDraftStopped = wasStopped;
                    showUpdateDraftStatus('تعذر حذف المسودة؛ لم تُعد تحميل الصفحة.', true);
                }
            });
        }
        let updateAttachmentSequence = 0;
        let updateAttachmentSubmitting = false;
        // رفعة واحدة في الوقت نفسه: الاختيار المتعدد لعدة ملفات كان سيُطلق
        // رفعة متزامنة لكل ملف على نفس الجلسة، فتتضارب الأجزاء المؤقتة.
        let updateUploadGate = Promise.resolve();

        // معرّف لكل رفعة: الخادم يبني به اسماً مؤقتاً فريداً، وإلا تقاطع ملفان
        // بنفس الاسم (IMG_1234.JPG من الهاتف) على نفس المسار المؤقت.
        function makeUpdateUploadUid() {
            if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID().replace(/-/g, '').slice(0, 24);
            }
            return String(Date.now()) + Math.random().toString(36).slice(2, 10);
        }

        function escapeUpdateAttachmentHtml(value) {
            return String(value ?? '').replace(/[&<>'"]/g, function (character) {
                return {'&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'}[character];
            });
        }

        const updateAttachmentImageExtensions = /\.(jpe?g|png|gif|webp|heic|heif|bmp|avif|tiff?)$/i;
        const updateAttachmentVideoExtensions = /\.(mp4|avi|mov|wmv|webm|m4v)$/i;
        const updateAttachmentTypeIcons = {
            pdf: 'bi-file-earmark-pdf text-danger',
            video: 'bi-file-earmark-play text-primary',
            file: 'bi-file-earmark-text text-secondary'
        };

        function getUpdateAttachmentKind(attachment) {
            const mime = String(attachment.mime || '').toLowerCase();
            const name = String(attachment.name || '');

            if (mime.indexOf('image/') === 0 || updateAttachmentImageExtensions.test(name)) return 'image';
            if (mime.indexOf('video/') === 0 || updateAttachmentVideoExtensions.test(name)) return 'video';
            if (mime === 'application/pdf' || /\.pdf$/i.test(name)) return 'pdf';
            return 'file';
        }

        function formatUpdateAttachmentSize(bytes) {
            const size = Number(bytes) || 0;
            if (size < 1024) return size + ' بايت';
            if (size < 1048576) return Math.round(size / 1024) + ' KB';
            return (size / 1048576).toFixed(1) + ' MB';
        }

        function getUpdateAttachmentStatusText(status) {
            if (status === 'uploaded') return 'تم الرفع';
            if (status === 'failed') return 'فشل الرفع';
            if (status === 'uploading') return 'جاري الرفع';
            return 'بانتظار الرفع';
        }

        // معاينة محلية للملف قبل رفعه؛ تُخزَّن على العنصر لتُعاد بين الترسمات وتُلغى عند الإزالة
        function getUpdateAttachmentObjectUrl(item) {
            if (item.previewUrl === undefined || item.previewUrl === null) {
                const canPreview = typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function';
                item.previewUrl = canPreview ? URL.createObjectURL(item.file) : '';
            }
            return item.previewUrl;
        }

        function tilePreviewIcon(kind) {
            const icon = document.createElement('i');
            icon.className = 'bi ' + (updateAttachmentTypeIcons[kind] || updateAttachmentTypeIcons.file);
            return icon;
        }

        function buildUpdateAttachmentTile(data) {
            const tile = document.createElement('div');
            tile.className = 'attachment-tile attachment-tile-' + data.state;
            if (data.itemId) tile.dataset.itemId = data.itemId;

            const preview = data.url ? document.createElement('a') : document.createElement('div');
            preview.className = 'attachment-tile-preview';
            if (data.url) {
                preview.href = data.url;
                preview.target = '_blank';
                preview.rel = 'noopener';
            }
            if (data.previewUrl) {
                const image = document.createElement('img');
                image.src = data.previewUrl;
                image.alt = '';
                image.loading = 'lazy';
                image.addEventListener('error', function () {
                    image.replaceWith(tilePreviewIcon(data.kind));
                });
                preview.appendChild(image);
            } else {
                preview.appendChild(tilePreviewIcon(data.kind));
            }
            tile.appendChild(preview);

            const body = document.createElement('div');
            body.className = 'attachment-tile-body';
            body.innerHTML = '<div class="attachment-tile-name">' + escapeUpdateAttachmentHtml(data.name) + '</div>'
                + '<div class="attachment-tile-meta">' + escapeUpdateAttachmentHtml(data.meta) + '</div>';
            tile.appendChild(body);

            if (typeof data.progress === 'number') {
                const progress = document.createElement('div');
                progress.className = 'progress mx-2 mb-1';
                progress.innerHTML = '<div class="progress-bar '
                    + (data.state === 'failed' ? 'bg-danger' : (data.state === 'uploaded' ? 'bg-success' : '')) + '"'
                    + ' role="progressbar" style="width: ' + data.progress + '%"'
                    + ' aria-valuenow="' + data.progress + '" aria-valuemin="0" aria-valuemax="100"></div>';
                tile.appendChild(progress);

                const percent = document.createElement('div');
                percent.className = 'attachment-tile-meta text-end px-2';
                percent.textContent = data.progress + '%';
                tile.appendChild(percent);
            }

            const footer = document.createElement('div');
            footer.className = 'attachment-tile-footer';
            footer.innerHTML = data.url
                ? '<a class="btn btn-sm btn-outline-primary flex-grow-1" href="' + escapeUpdateAttachmentHtml(data.url) + '" target="_blank" rel="noopener">'
                    + '<i class="bi bi-eye me-1"></i>عرض</a>'
                : '<span class="small ' + (data.state === 'failed' ? 'text-danger' : (data.state === 'uploaded' ? 'text-success' : 'text-muted')) + '">'
                    + escapeUpdateAttachmentHtml(data.statusText || '') + '</span>'
                + (data.canRemove
                    ? '<button type="button" class="attachment-tile-remove" title="إزالة الملف"><i class="bi bi-x-circle"></i></button>'
                    : '');
            tile.appendChild(footer);

            return tile;
        }

        function getUpdateAttachmentPerson(personKey) {
            return updateAttachmentPeople.find(function (person) {
                return person.key === personKey;
            }) || {
                key: personKey,
                label: 'فرد الأسرة',
                name: '',
                scope: 'family',
                drive_eligible: false
            };
        }

        function getUpdateAttachmentDocuments(person) {
            const scope = (person && person.scope) ? person.scope : 'family';
            return (updateAttachmentDocumentTypes && updateAttachmentDocumentTypes[scope])
                ? updateAttachmentDocumentTypes[scope]
                : [];
        }

        function renderUpdateAttachmentPerson(person, target) {
            const documents = getUpdateAttachmentDocuments(person);
            if (!person || !target || documents.length === 0) {
                return;
            }

            const wrapper = document.createElement('div');
            wrapper.className = 'person-attachment-group border rounded p-3 mb-3 bg-white';
            wrapper.dataset.personKey = person.key;
            if (person.hidden) {
                wrapper.style.display = 'none';
            }

            const storageLabel = person.drive_eligible
                ? 'الموقع وGoogle Drive'
                : 'الموقع فقط';
            let html = '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">'
                + '<div><h5 class="mb-1 text-primary"><i class="bi bi-person-vcard me-2"></i>'
                + escapeUpdateAttachmentHtml(person.label) + '</h5>'
                + (person.name ? '<div class="text-muted small">' + escapeUpdateAttachmentHtml(person.name) + '</div>' : '')
                + '</div><span class="badge ' + (person.drive_eligible ? 'bg-info' : 'bg-secondary') + '">'
                + storageLabel + '</span></div>'
                + '<div class="alert alert-info py-2 mb-3" style="font-size: 0.88rem;">'
                + '<i class="bi bi-info-circle me-1"></i>صور أو PDF أو فيديو حتى 50MB — '
                + 'الوثيقة المعلَّمة بـ<span class="text-danger">★</span> إجبارية بمرفق جديد في هذا التحديث وغيرها اختياري. '
                + 'تُقصّ الصور ويُفحص الوجه فيها قبل قبولها، ومرفقاتك السابقة تبقى محفوظة على النظام لا تُحذف ولا تُعدَّل.'
                + '</div>';

            documents.forEach(function (documentType) {
                const inputId = 'update-file-' + person.key + '-' + documentType.id;
                const personName = person.name || person.label;
                html += '<div class="attachment-card update-attachment-card border rounded p-3 mb-3"'
                    + ' data-doc-type-id="' + documentType.id + '" data-person-key="' + escapeUpdateAttachmentHtml(person.key) + '"'
                    + ' data-required="' + (documentType.required ? '1' : '0') + '">'
                    + '<h6 class="fw-bold mb-3"><i class="bi bi-file-earmark-text me-2"></i>'
                    + (documentType.required ? '<span class="text-danger me-1">★</span>' : '')
                    + escapeUpdateAttachmentHtml(documentType.description)
                    + ' <span class="text-primary">— ' + escapeUpdateAttachmentHtml(personName) + '</span>'
                    + '<span class="text-muted small"> (' + escapeUpdateAttachmentHtml(person.label) + ')</span>'
                    + '</h6>'
                    + '<button type="button" class="btn btn-outline-success btn-sm"'
                    + ' onclick="document.getElementById(\'' + inputId + '\').click()">'
                    + '<i class="bi bi-plus-circle me-1"></i>إضافة مرفقات جديدة</button>'
                    + '<input type="file" id="' + inputId + '" class="d-none update-attachment-input"'
                    + ' data-person-key="' + escapeUpdateAttachmentHtml(person.key) + '" data-doc-type-id="' + documentType.id + '"'
                    + ' data-file-type="' + escapeUpdateAttachmentHtml(documentType.fileType || 'document') + '"'
                    + ' accept=".jpg,.jpeg,.png,.gif,.webp,.heic,.heif,.bmp,.avif,.tif,.tiff,.pdf,.mp4,.avi,.mov,.wmv,.webm"'
                    + ' multiple onchange="handleUpdateAttachmentSelection(this)">'
                    + '<div class="update-attachment-list attachment-tile-grid mt-3"></div></div>';
            });

            wrapper.innerHTML = html;
            target.appendChild(wrapper);
        }

        function initializeUpdateAttachmentCards() {
            // بطاقات المكفول والمعيل والأب والأم داخل أقسامهم الخاصة
            document.querySelectorAll('.update-attachment-target').forEach(function (target) {
                const person = updateAttachmentPeople.find(function (item) {
                    return item.key === target.dataset.personKey;
                });
                if (person) {
                    renderUpdateAttachmentPerson(person, target);
                }
            });

            document.querySelectorAll('.family-attachment-target').forEach(function (target) {
                renderUpdateAttachmentPerson(getUpdateAttachmentPerson(target.dataset.personKey), target);
            });
        }

        function queueUpdateAttachment(items, file) {
            items.push({
                id: ++updateAttachmentSequence,
                file: file,
                status: 'pending',
                progress: 0,
                tempPath: null,
                storedFileName: null,
                uploadPromise: null,
                uploadError: null,
                uploadUid: makeUpdateUploadUid(),
                removed: false
            });
            return items[items.length - 1];
        }

        function scheduleUpdateAttachmentUpload(input, item) {
            if (item.removed || item.status === 'uploaded') {
                return Promise.resolve();
            }
            if (item.uploadPromise) {
                return item.uploadPromise;
            }
            const task = updateUploadGate.then(function () {
                if (item.removed || item.needsCrop || !input.isConnected
                    || !isElementVisible(input.closest('.update-attachment-card'))) {
                    return null;
                }
                return uploadUpdateAttachmentItem(input, item);
            });
            // البوابة لا تُحمَّل بالفشل، وإلا توقفت كل رفعات البطاقات التالية.
            updateUploadGate = task.catch(function () { return null; });
            const surfaced = task.catch(function (error) {
                item.status = 'failed';
                item.progress = 0;
                item.uploadError = (error && error.message) ? String(error.message) : 'تعذر رفع الملف.';
                reportUpdateClientError('upload-chunk', {
                    message: item.uploadError,
                    status: error && error.status ? error.status : null,
                    file_name: item.file.name,
                    file_size: item.file.size,
                    chunk_index: error ? error.chunkIndex : null,
                    total_chunks: error ? error.totalChunks : null,
                    upload_uid: item.uploadUid
                });
                renderUpdateAttachmentFileList(input);
                throw error;
            });
            // البدء عند الاختيار وزر إعادة المحاولة لا ينتظران الوعد: بلا هذا الفرع
            // يتحوّل كل فشل رفع إلى unhandled rejection في قائمة الأخطاء.
            item.uploadPromise = surfaced.finally(function () { item.uploadPromise = null; });
            item.uploadPromise.catch(function () { return null; });
            return item.uploadPromise;
        }

        function retryUpdateAttachmentUpload(input, item) {
            item.uploadPromise = null;
            item.uploadError = null;
            item.status = 'pending';
            item.progress = 0;
            renderUpdateAttachmentFileList(input);
            return scheduleUpdateAttachmentUpload(input, item);
        }

        // مسار صفحة التسجيل الخارجية نفسه: قصّ الصورة، ثم فحص الوجه في المتصفح،
        // ثم تأكيد الخادم عبر face.verify. كل صورة تمرّ بحوار واحد دورياً حتى لا
        // تتزاحم نافذة القص على نفس عناصر DOM.
        function runUpdateAttachmentCropper(file, fileType) {
            return new Promise(function (resolve) {
                file._fileType = fileType;
                window.showCropperModal(file, function (processed, reason) {
                    resolve({ file: processed || null, reason: reason || '' });
                });
            });
        }

        async function cropUpdateAttachmentItem(input, item) {
            if (item.removed || item.cropping || !item.needsCrop || updateAttachmentSubmitting) return;
            if (typeof window.showCropperModal !== 'function') {
                item.uploadError = 'أداة القص غير جاهزة؛ بقيت الصورة في المسودة.';
                renderUpdateAttachmentFileList(input);
                return;
            }
            item.cropping = true;
            renderUpdateAttachmentFileList(input);
            try {
                const result = await runUpdateAttachmentCropper(item.file, input.dataset.fileType || 'document');
                if (item.removed || !input.isConnected) return;
                if (!result.file || result.file.size > 250 * 1024) {
                    item.uploadError = result.file ? 'الصورة بعد القص تتجاوز 250KB؛ أعد القص.'
                        : (result.reason === '__cancel__' ? '' : result.reason || 'تعذر إكمال القص؛ أعد المحاولة.');
                    return;
                }
                if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
                item.previewUrl = null;
                item.file = result.file;
                item.needsCrop = false;
                item.uploadError = null;
                await saveUpdateDraft();
                scheduleUpdateAttachmentUpload(input, item);
            } finally {
                item.cropping = false;
                renderUpdateAttachmentFileList(input);
            }
        }

        async function handleUpdateAttachmentSelection(input) {
            const selected = Array.from(input.files || []);
            input.value = '';
            if (updateAttachmentSubmitting || updateDraftRestoring) return;
            const allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp', 'avif', 'tif', 'tiff', 'pdf', 'mp4', 'avi', 'mov', 'wmv', 'webm'];
            const items = updateAttachmentFiles.get(input) || [];
            const added = [];
            const rejected = [];
            for (const file of selected) {
                const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
                const isPicture = getUpdateAttachmentKind({mime: file.type, name: file.name}) === 'image';
                if (file.size <= 0 || file.size > 50 * 1024 * 1024 || !allowedExtensions.includes(extension)
                    || (input.dataset.fileType === 'image' && !isPicture)) {
                    rejected.push(file.name);
                    continue;
                }
                const item = queueUpdateAttachment(items, file);
                item.needsCrop = isPicture;
                added.push(item);
            }
            updateAttachmentFiles.set(input, items);
            renderUpdateAttachmentFileList(input);
            await saveUpdateDraft();
            for (const item of added) {
                if (item.needsCrop) await cropUpdateAttachmentItem(input, item);
                else scheduleUpdateAttachmentUpload(input, item);
            }
            if (rejected.length) {
                Swal.fire({icon: 'warning', title: 'ملفات غير مقبولة',
                    text: 'بطاقة الصورة تقبل الصور فقط، وحد الملف 50MB: ' + rejected.join('، '), confirmButtonText: 'حسناً'});
            }
        }

        function renderUpdateAttachmentFileList(input) {
            const card = input.closest('.update-attachment-card');
            const list = card.querySelector('.update-attachment-list');
            const items = updateAttachmentFiles.get(input) || [];
            list.innerHTML = '';

            items.forEach(function (item) {
                const kind = getUpdateAttachmentKind({ mime: item.file.type, name: item.file.name });
                const tile = buildUpdateAttachmentTile({
                    state: item.status,
                    itemId: item.id,
                    kind: kind,
                    name: item.file.name,
                    meta: formatUpdateAttachmentSize(item.file.size),
                    previewUrl: kind === 'image' ? getUpdateAttachmentObjectUrl(item) : '',
                    url: '',
                    progress: item.progress,
                    statusText: item.needsCrop ? (item.cropping ? 'جاري القص' : 'بانتظار إكمال القص') : getUpdateAttachmentStatusText(item.status),
                    canRemove: !updateAttachmentSubmitting && item.status !== 'uploading'
                });
                if (item.needsCrop || item.status === 'failed') {
                    const footer = tile.querySelector('.attachment-tile-footer');
                    if (item.uploadError) {
                        // السبب مرئي لا tooltip فقط: «فشل الرفع» وحده لا يُقال لصاحب البوابة
                        const reason = document.createElement('div');
                        reason.className = 'attachment-tile-meta text-danger px-2';
                        reason.textContent = String(item.uploadError).slice(0, 120);
                        const tileBody = tile.querySelector('.attachment-tile-body');
                        if (tileBody) {
                            tileBody.appendChild(reason);
                        }
                    }
                    const retryButton = document.createElement('button');
                    retryButton.type = 'button';
                    retryButton.className = 'btn btn-sm btn-outline-danger py-0 px-1 ms-1 attachment-tile-retry';
                    retryButton.title = item.uploadError || 'أعد المحاولة';
                    retryButton.textContent = item.needsCrop ? 'إكمال القص' : 'إعادة الرفع';
                    retryButton.disabled = updateAttachmentSubmitting || !!item.cropping;
                    retryButton.addEventListener('click', function () {
                        if (item.needsCrop) cropUpdateAttachmentItem(input, item);
                        else retryUpdateAttachmentUpload(input, item);
                    });
                    if (footer) {
                        const removeButton = footer.querySelector('.attachment-tile-remove');
                        if (removeButton) {
                            footer.insertBefore(retryButton, removeButton);
                        } else {
                            footer.appendChild(retryButton);
                        }
                    }
                }
                const removeButton = tile.querySelector('.attachment-tile-remove');
                if (removeButton) {
                    removeButton.addEventListener('click', function () {
                        item.removed = true;
                        if (item.previewUrl) {
                            URL.revokeObjectURL(item.previewUrl);
                            item.previewUrl = null;
                        }
                        const remaining = (updateAttachmentFiles.get(input) || []).filter(function (candidate) {
                            return candidate.id !== item.id;
                        });
                        updateAttachmentFiles.set(input, remaining);
                        renderUpdateAttachmentFileList(input);
                        saveUpdateDraft();
                    });
                }
                list.appendChild(tile);
            });
        }

        function syncUpdateMotherAttachmentCards(show) {
            document.querySelectorAll('[data-person-key="deceased_mother"]').forEach(function (el) {
                if (el.classList.contains('person-attachment-group') || el.classList.contains('update-attachment-card')
                    || el.classList.contains('update-attachment-target')) {
                    el.style.display = show ? '' : 'none';
                }
            });

            if (show) resumeUpdateDraftUploads();
        }

        function updateUpdateAttachmentItem(input, item) {
            const card = input.closest('.update-attachment-card');
            const row = card.querySelector('[data-item-id="' + item.id + '"]');
            if (!row) {
                return;
            }
            const progressBar = row.querySelector('.progress-bar');
            const progressText = row.querySelector('.text-end');
            progressBar.style.width = item.progress + '%';
            progressBar.setAttribute('aria-valuenow', item.progress);
            progressText.textContent = item.progress + '%';
        }

        function updateAttachmentCsrfToken() {
            const field = document.querySelector('#sponsorshipForm input[name="_token"]')
                || document.querySelector('meta[name="csrf-token"]');
            return (field && (field.value || field.content)) || '';
        }

        // 419 و413 يرجعان بصفحة HTML لا JSON، فكان await response.json() يفشل
        // قبل قراءة الحالة ويضيع رمز الرفض الحقيقي.
        async function readUpdateChunkResponse(response) {
            const body = await response.text();
            try {
                return JSON.parse(body);
            } catch (_) {
                return { success: false, error: body ? body.slice(0, 120).replace(/\s+/g, ' ') : '' };
            }
        }

        // الخادم يرسل السبب تحت المفتاح error (كل ردود uploadAttachmentChunk)،
        // فقراءة message وحدها هي ما كان يحوّل كل رفض إلى «تعذر رفع جزء».
        async function sendUpdateAttachmentChunk(formData, meta) {
            let lastError = null;
            for (let attempt = 0; attempt < 3; attempt++) {
                const controller = new AbortController();
                const timeout = setTimeout(() => controller.abort(), 45000);
                try {
                    const response = await fetch(updateAttachmentUploadUrl, {
                        signal: controller.signal,
                        method: 'POST',
                        body: formData,
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': updateAttachmentCsrfToken()
                        },
                        credentials: 'same-origin'
                    });
                    const result = await readUpdateChunkResponse(response);
                    if (!response.ok) {
                        const err = new Error(result.error || ('فشل الرفع، رمز الخطأ: ' + response.status));
                        err.status = response.status;
                        if (response.status === 419) {
                            err.message = 'انتهت صلاحية الجلسة. حدّث الصفحة ثم أعد المحاولة.';
                            err.noRetry = true;
                        } else if (response.status === 400 || response.status === 413 || response.status === 422) {
                            // رفض قاطع للبيانات/النوع/الحجم: إعادة المحاولة لن تفيد
                            err.noRetry = true;
                        }
                        throw err;
                    }
                    if (!result.success) {
                        const err = new Error(result.error || 'رفض الخادم الجزء المرفوع.');
                        err.status = response.status;
                        throw err;
                    }
                    return result;
                } catch (error) {
                    lastError = error?.name === 'AbortError'
                        ? new Error('انتهت مهلة رفع الملف؛ بقيت النسخة على الجهاز لإعادة المحاولة.')
                        : (error instanceof Error ? error : new Error(String(error)));
                    if (lastError.noRetry) {
                        break;
                    }
                } finally {
                    clearTimeout(timeout);
                }
            }
            if (!lastError) {
                throw new Error('تعذر رفع الملف.');
            }
            lastError.chunkIndex = meta ? meta.chunkIndex : null;
            lastError.totalChunks = meta ? meta.totalChunks : null;
            lastError.fileName = meta ? meta.fileName : null;
            lastError.fileSize = meta ? meta.fileSize : null;
            lastError.uploadUid = meta ? meta.uploadUid : null;
            throw lastError;
        }

        // تشخيص صامت: تعذّر الإرسال نفسه لا يغيّر حالة البلاطة ولا يوقف البوابة.
        function reportUpdateClientError(stage, payload) {
            try {
                const form = new FormData();
                form.append('_token', updateAttachmentCsrfToken());
                form.append('stage', String(stage || 'unknown').slice(0, 40));
                Object.keys(payload || {}).forEach(function (key) {
                    const value = payload[key];
                    if (value !== null && value !== undefined && value !== '') {
                        form.append(key, String(value).slice(0, 500));
                    }
                });
                fetch(updateAttachmentClientLogUrl, {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': updateAttachmentCsrfToken() },
                    keepalive: true
                }).catch(function () { return null; });
            } catch (_) {
            }
        }

        async function uploadUpdateAttachmentItem(input, item) {
            if (item.removed || item.status === 'uploaded') {
                return;
            }
            // رفعة جارية بدأت عند الاختيار: لا تبدأ فوقها ثانية، بل انتظر انتهائها.
            if (item.status === 'uploading') {
                if (item.uploadPromise) {
                    await item.uploadPromise;
                }
                return;
            }

            item.status = 'uploading';
            item.progress = 0;
            renderUpdateAttachmentFileList(input);
            const chunkSize = 1024 * 1024;
            const totalChunks = Math.max(1, Math.ceil(item.file.size / chunkSize));
            let finalResult = null;

            for (let chunkIndex = 0; chunkIndex < totalChunks; chunkIndex++) {
                const formData = new FormData();
                formData.append('sponsorship_id', updateAttachmentSponsorshipId);
                formData.append('file_name', item.file.name);
                formData.append('upload_uid', item.uploadUid);
                formData.append('file_size', item.file.size);
                formData.append('chunk_index', chunkIndex);
                formData.append('total_chunks', totalChunks);
                formData.append('chunk', item.file.slice(chunkIndex * chunkSize, Math.min(item.file.size, (chunkIndex + 1) * chunkSize)), item.file.name);
                finalResult = await sendUpdateAttachmentChunk(formData, {
                    chunkIndex: chunkIndex,
                    totalChunks: totalChunks,
                    fileName: item.file.name,
                    fileSize: item.file.size,
                    uploadUid: item.uploadUid
                });
                item.progress = Math.round(((chunkIndex + 1) / totalChunks) * 100);
                updateUpdateAttachmentItem(input, item);
            }

            if (!finalResult || !finalResult.complete || !finalResult.path) {
                throw new Error('لم يكتمل تجهيز الملف على الخادم.');
            }

            item.tempPath = finalResult.path;
            item.storedFileName = finalResult.path.split('/').pop();
            item.status = 'uploaded';
            item.progress = 100;
            renderUpdateAttachmentFileList(input);
        }

        function collectUpdateAttachmentItems() {
            const pending = [];
            document.querySelectorAll('.update-attachment-input').forEach(function (input) {
                if (!isElementVisible(input.closest('.update-attachment-card'))) return;
                (updateAttachmentFiles.get(input) || []).forEach(function (item) {
                    if (!item.removed) pending.push({input: input, item: item});
                });
            });
            return pending;
        }

        function appendUpdateAttachmentHiddenFields(form, items) {
            form.querySelectorAll('.update-attachment-hidden').forEach(function (input) {
                input.remove();
            });
            let index = 0;
            items.forEach(function (entry) {
                const input = entry.input;
                const item = entry.item;
                const values = {
                    person_key: input.dataset.personKey,
                    doc_type_id: input.dataset.docTypeId,
                    temp_path: item.tempPath,
                    stored_file_name: item.storedFileName
                };
                Object.keys(values).forEach(function (key) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.className = 'update-attachment-hidden';
                    hidden.name = 'attachment_uploads[' + index + '][' + key + ']';
                    hidden.value = values[key];
                    form.appendChild(hidden);
                });
                index++;
            });
        }

        async function processUpdateAttachmentUploadsAndSubmit(form) {
            if (updateAttachmentSubmitting || updateDraftRestoring) return;
            const items = collectUpdateAttachmentItems();
            if (items.some(entry => entry.item.needsCrop || entry.item.cropping)) {
                Swal.fire({icon: 'warning', title: 'القص غير مكتمل', text: 'أكمل قص الصور أو أزلها قبل الحفظ النهائي.'});
                return;
            }
            const status = document.getElementById('update-upload-status');
            updateAttachmentSubmitting = true;
            form.inert = true;
            form.querySelectorAll('[type="submit"]').forEach(function (button) {
                button.disabled = true;
            });
            collectUpdateAttachmentItems().forEach(function (entry) {
                renderUpdateAttachmentFileList(entry.input);
            });

            try {
                // صار الرفع عند الاختيار، فلا يُعاد هنا إلا ما فشل أو ما لم يبدأ رفعه.
                const queueable = items.filter(function (entry) { return entry.item.status !== 'uploaded'; });
                for (let index = 0; index < queueable.length; index++) {
                    const entry = queueable[index];
                    if (status) {
                        status.className = 'alert alert-primary';
                        status.textContent = 'جاري رفع الملف ' + (index + 1) + ' من ' + queueable.length + ': ' + entry.item.file.name;
                        status.scrollIntoView({behavior: 'smooth', block: 'center'});
                    }
                    await (entry.item.status === 'failed'
                        ? retryUpdateAttachmentUpload(entry.input, entry.item)
                        : scheduleUpdateAttachmentUpload(entry.input, entry.item));
                }

                appendUpdateAttachmentHiddenFields(form, items);
                if (status) {
                    status.className = 'alert alert-success';
                    status.textContent = 'اكتمل رفع جميع المرفقات، جاري حفظ بيانات الاستمارة.';
                }
                Swal.close();
                form.submit();
            } catch (error) {
                updateAttachmentSubmitting = false;
                form.inert = false;
                form.querySelectorAll('[type="submit"]').forEach(function (button) {
                    button.disabled = false;
                });
                items.forEach(function (entry) {
                    if (entry.item.status === 'uploading') {
                        entry.item.status = 'failed';
                    }
                    renderUpdateAttachmentFileList(entry.input);
                });
                if (status) {
                    status.className = 'alert alert-danger';
                    status.textContent = 'توقف الحفظ لأن رفع أحد المرفقات لم يكتمل. يمكنك المحاولة مرة أخرى.';
                }
                Swal.fire({
                    icon: 'error',
                    title: 'لم يكتمل رفع المرفق',
                    text: window.portalSafeMessage(error, 'تعذر رفع الملف. حاول مرة أخرى، وإن تكرر الأمر تواصل مع الإدارة.'),
                    confirmButtonText: 'حسناً'
                });
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            initializeUpdateAttachmentCards();
            const form = document.getElementById('sponsorshipForm');

            if (form) {
                updateDraftReady = initializeUpdateDraft(form);
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    if (updateAttachmentSubmitting) {
                        return;
                    }

                    if (!validateVisibleFieldsBeforeSubmit(form)) {
                        return;
                    }

                    // كل بطاقة ظاهرة (مكفول/معيل/متوفون/أفراد أسرة) تتطلب ملفاً جديداً،
                    // والمرفق المحفوظ سابقاً لم يعد يُحتسب لأن الصفحة لا تعرضه أصلاً.
                    const missingDocs = [];
                    document.querySelectorAll('.update-attachment-card[data-required="1"]').forEach(function(card) {
                        // البطاقة المخفية (كمرفقات الأم وحالتها «حية») لا تُطالب بشيء:
                        // الخادم لا يطالب بها في نفس الحالة، والمطالبة توقف الحفظ بلا مخرج.
                        if (typeof isElementVisible === 'function' && !isElementVisible(card)) {
                            return;
                        }
                        const input = card.querySelector('.update-attachment-input');
                        const hasNew = input && (updateAttachmentFiles.get(input) || []).length > 0;
                        if (!hasNew) {
                            // ★ علامة الإلزام في العنوان لا محل لها داخل قائمة الوثائق الناقصة
                            missingDocs.push(card.querySelector('h6').textContent.replace('★', ' ').replace(/\s+/g, ' ').trim());
                        }
                    });

                    if (missingDocs.length > 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'مرفقات ناقصة: يجب رفع ملف جديد لكل وثيقة',
                            html: '<div style="text-align: right;">لم يتم رفع مرفق جديد للوثائق التالية:<ul>'
                                + missingDocs.map(function (name) { return '<li>' + escapeUpdateAttachmentHtml(name) + '</li>'; }).join('')
                                + '</ul></div>',
                            confirmButtonText: 'حسناً'
                        });
                        return;
                    }

                    Swal.fire({
                        title: 'تأكيد الحفظ',
                        text: 'هل أنت متأكد من حفظ التغييرات على بياناتك؟',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'نعم، احفظ التغييرات',
                        cancelButtonText: 'إلغاء',
                        confirmButtonColor: '#667eea',
                        cancelButtonColor: '#6c757d',
                        reverseButtons: true
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            processUpdateAttachmentUploadsAndSubmit(form);
                        }
                    });
                });
            }
        });

        // Attachments Management
        let cameraStream = null;
        let currentDocTypeId = null;

        // فتح الكاميرا للصور
        async function openCameraForPhoto(docTypeId) {
            currentDocTypeId = docTypeId;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: false
                });

                showCameraModal(stream, 'photo', docTypeId);
            } catch (error) {
                console.error('خطأ في فتح الكاميرا:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'تعذر الوصول إلى الكاميرا. يرجى التأكد من منح الأذونات اللازمة.',
                    confirmButtonColor: '#667eea'
                });
            }
        }

        // فتح الكاميرا للفيديو
        async function openCameraForVideo(docTypeId) {
            currentDocTypeId = docTypeId;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: true
                });

                showCameraModal(stream, 'video', docTypeId);
            } catch (error) {
                console.error('خطأ في فتح الكاميرا:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'تعذر الوصول إلى الكاميرا والميكروفون. يرجى التأكد من منح الأذونات اللازمة.',
                    confirmButtonColor: '#667eea'
                });
            }
        }

        // عرض نافذة الكاميرا
        function showCameraModal(stream, type, docTypeId) {
            cameraStream = stream;
            const isVideo = type === 'video';

            const modalHtml = `
                <div id="camera-modal" class="modal fade show" style="display: block; background: rgba(0,0,0,0.8);">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title">
                                    <i class="bi bi-camera${isVideo ? '-video' : ''}-fill me-2"></i>
                                    ${isVideo ? 'تسجيل فيديو' : 'التقاط صورة'}
                                </h5>
                                <button type="button" class="btn-close btn-close-white" onclick="closeCameraModal()"></button>
                            </div>
                            <div class="modal-body text-center">
                                <video id="camera-preview" autoplay playsinline style="width: 100%; max-height: 500px; border-radius: 10px;"></video>
                                ${isVideo ? '<div id="recording-indicator" class="d-none mt-2 text-danger fw-bold"><i class="bi bi-record-circle-fill me-2"></i>جاري التسجيل...</div>' : ''}
                            </div>
                            <div class="modal-footer justify-content-center">
                                ${isVideo ?
                                    '<button type="button" class="btn btn-danger btn-lg" id="record-btn" onclick="toggleRecording()"><i class="bi bi-record-circle me-2"></i>بدء التسجيل</button>' :
                                    '<button type="button" class="btn btn-primary btn-lg" onclick="capturePhoto()"><i class="bi bi-camera me-2"></i>التقاط الصورة</button>'
                                }
                                <button type="button" class="btn btn-secondary btn-lg" onclick="closeCameraModal()">إلغاء</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', modalHtml);
            document.getElementById('camera-preview').srcObject = stream;
        }

        // التقاط صورة
        function capturePhoto() {
            const video = document.getElementById('camera-preview');
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);

            canvas.toBlob((blob) => {
                const file = new File([blob], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' });
                addFileToInput(file, currentDocTypeId);
                closeCameraModal();

                Swal.fire({
                    icon: 'success',
                    title: 'تم!',
                    text: 'تم التقاط الصورة بنجاح',
                    timer: 2000,
                    showConfirmButton: false
                });
            }, 'image/jpeg', 0.95);
        }

        // تسجيل الفيديو
        let mediaRecorder = null;
        let recordedChunks = [];

        function toggleRecording() {
            const recordBtn = document.getElementById('record-btn');
            const indicator = document.getElementById('recording-indicator');

            if (!mediaRecorder || mediaRecorder.state === 'inactive') {
                // بدء التسجيل
                recordedChunks = [];
                mediaRecorder = new MediaRecorder(cameraStream, { mimeType: 'video/webm' });

                mediaRecorder.ondataavailable = (e) => {
                    if (e.data.size > 0) {
                        recordedChunks.push(e.data);
                    }
                };

                mediaRecorder.onstop = () => {
                    const blob = new Blob(recordedChunks, { type: 'video/webm' });
                    const file = new File([blob], `video-${Date.now()}.webm`, { type: 'video/webm' });
                    addFileToInput(file, currentDocTypeId);
                    closeCameraModal();

                    Swal.fire({
                        icon: 'success',
                        title: 'تم!',
                        text: 'تم تسجيل الفيديو بنجاح',
                        timer: 2000,
                        showConfirmButton: false
                    });
                };

                mediaRecorder.start();
                recordBtn.innerHTML = '<i class="bi bi-stop-circle me-2"></i>إيقاف التسجيل';
                recordBtn.classList.remove('btn-danger');
                recordBtn.classList.add('btn-warning');
                indicator.classList.remove('d-none');
            } else {
                // إيقاف التسجيل
                mediaRecorder.stop();
            }
        }

        // إغلاق نافذة الكاميرا
        function closeCameraModal() {
            if (cameraStream) {
                cameraStream.getTracks().forEach(track => track.stop());
                cameraStream = null;
            }
            document.getElementById('camera-modal')?.remove();
        }

        // إضافة ملف إلى الإدخال
        function addFileToInput(file, docTypeId) {
            const input = document.getElementById(`file-${docTypeId}`);
            const dataTransfer = new DataTransfer();

            // إضافة الملفات الموجودة
            for (let i = 0; i < input.files.length; i++) {
                dataTransfer.items.add(input.files[i]);
            }

            // إضافة الملف الجديد
            dataTransfer.items.add(file);
            input.files = dataTransfer.files;

            // تحديث المعاينة
            previewFiles(input, docTypeId);
        }

        // معاينة الملفات
        function previewFiles(input, docTypeId) {
            const previewContainer = document.getElementById(`preview-${docTypeId}`);
            const previewGrid = document.getElementById(`preview-grid-${docTypeId}`);

            if (input.files.length > 0) {
                previewContainer.classList.remove('d-none');
                previewGrid.innerHTML = '';

                Array.from(input.files).forEach((file, index) => {
                    const reader = new FileReader();
                    reader.onload = (e) => {
                        const col = document.createElement('div');
                        col.className = 'col-md-3 mb-2';

                        let content = '';
                        if (file.type.startsWith('image/')) {
                            content = `<img src="${e.target.result}" class="img-thumbnail" style="width: 100%; height: 150px; object-fit: cover;">`;
                        } else if (file.type.startsWith('video/')) {
                            content = `<video class="img-thumbnail" style="width: 100%; height: 150px; object-fit: cover;" controls><source src="${e.target.result}" type="${file.type}"></video>`;
                        }

                        col.innerHTML = `
                            <div class="position-relative">
                                ${content}
                                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1" onclick="removePreviewFile(${docTypeId}, ${index})">
                                    <i class="bi bi-x"></i>
                                </button>
                                <small class="d-block text-center mt-1 text-muted">${file.name}</small>
                            </div>
                        `;
                        previewGrid.appendChild(col);
                    };
                    reader.readAsDataURL(file);
                });
            } else {
                previewContainer.classList.add('d-none');
            }
        }

        // حذف ملف من المعاينة
        function removePreviewFile(docTypeId, fileIndex) {
            const input = document.getElementById(`file-${docTypeId}`);
            const dataTransfer = new DataTransfer();

            Array.from(input.files).forEach((file, index) => {
                if (index !== fileIndex) {
                    dataTransfer.items.add(file);
                }
            });

            input.files = dataTransfer.files;
            previewFiles(input, docTypeId);
        }

        // Family Members Management
        let familyMemberIndex = {{ isset($familyMembers) ? $familyMembers->count() : 0 }};

        function addFamilyMember() {
            const container = document.getElementById('family-members-container');
            const alertInfo = container.querySelector('.alert-info');
            if (alertInfo) {
                alertInfo.remove();
            }

            const newMemberHtml = `
                <div class="family-member-card card mb-3 p-3" data-deceased-card data-member-id="new-${familyMemberIndex}">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">فرد رقم ${familyMemberIndex + 1} <span class="deceased-badge" data-deceased-badge hidden></span></h5>
                        <button type="button" class="btn btn-sm btn-danger" onclick="removeFamilyMember(this)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>

                    <input type="hidden" name="family_members[${familyMemberIndex}][is_new]" value="1">

                    <div class="row">
                        <!-- حقل رقم الهوية مع البحث في قاعدة البيانات المركزية -->
                        <div class="col-12 mb-3">
                            <label class="form-label fw-bold">
                                <i class="bi bi-card-text me-1"></i>
                                رقم هوية فرد الأسرة
                            </label>
                            <div class="input-group">
                                <input type="text"
                                       name="family_members[${familyMemberIndex}][identity_number]"
                                       id="family_member_identity_${familyMemberIndex}"
                                       data-deceased-check
                                       class="form-control"
                                       placeholder="أدخل رقم الهوية (9 أرقام) "
                                       pattern="[0-9]{9,10}"
                                       maxlength="10"
                                       oninput="this.value = this.value.replace(/[^0-9]/g, ''); searchFamilyMemberInCivil(${familyMemberIndex}, this.value);">
                                <span class="input-group-text bg-light" id="family_member_spinner_${familyMemberIndex}" style="display: none;">
                                    <i class="bi bi-hourglass-split text-primary"></i>
                                </span>
                            </div>
                            <div id="family_member_search_status_${familyMemberIndex}" class="mt-1" style="display: none;">
                                <small class="text-info">
                                    <i class="bi bi-hourglass-split me-1"></i>
                                    <span id="family_member_status_text_${familyMemberIndex}">جاري البحث...</span>
                                </small>
                            </div>
                        </div>

                        <div class="col-12 mb-3">
                            <label class="form-label fw-bold">اسم فرد الأسرة</label>
                            <div class="row g-2">
                                <div class="col-md-3 col-6">
                                    <label class="small text-muted">الاسم الأول</label>
                                    <input type="text" name="family_members[${familyMemberIndex}][first_name]"
                                           id="family_member_first_name_${familyMemberIndex}"
                                           class="form-control"
                                           placeholder="الاسم الأول">
                                </div>
                                <div class="col-md-3 col-6">
                                    <label class="small text-muted">اسم الأب</label>
                                    <input type="text" name="family_members[${familyMemberIndex}][second_name]"
                                           id="family_member_second_name_${familyMemberIndex}"
                                           class="form-control"
                                           placeholder="اسم الأب">
                                </div>
                                <div class="col-md-3 col-6">
                                    <label class="small text-muted">اسم الجد</label>
                                    <input type="text" name="family_members[${familyMemberIndex}][third_name]"
                                           id="family_member_third_name_${familyMemberIndex}"
                                           class="form-control"
                                           placeholder="اسم الجد">
                                </div>
                                <div class="col-md-3 col-6">
                                    <label class="small text-muted">اسم العائلة</label>
                                    <input type="text" name="family_members[${familyMemberIndex}][last_name]"
                                           id="family_member_last_name_${familyMemberIndex}"
                                           class="form-control"
                                           placeholder="اسم العائلة">
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">تاريخ الميلاد (للأخ/الأخت)</label>
                            <input type="date" name="family_members[${familyMemberIndex}][birthdate]"
                                   id="family_member_birthdate_${familyMemberIndex}"
                                   class="form-control">
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">الجنس</label>
                            <select name="family_members[${familyMemberIndex}][gender]"
                                    id="family_member_gender_${familyMemberIndex}"
                                    class="form-select">
                                <option value="">اختر الجنس</option>
                                <option value="1">ذكر</option>
                                <option value="2">أنثى</option>
                            </select>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">الحالة الصحية</label>
                            <select name="family_members[${familyMemberIndex}][person_health_status]"
                                    id="family_member_health_status_${familyMemberIndex}"
                                    class="form-select">
                                <option value="">اختر الحالة الصحية</option>
                                @foreach($healthStatuses->where('description', '!=', 'Unknown') as $healthStatus)
                                    <option value="{{ $healthStatus->id }}">{{ $healthStatus->description }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">المستوى التعليمي</label>
                            <select name="family_members[${familyMemberIndex}][person_academic_degree]"
                                    id="family_member_academic_degree_${familyMemberIndex}"
                                    class="form-select">
                                <option value="">اختر المستوى التعليمي</option>
                                @foreach($academicDegrees as $academicDegree)
                                    <option value="{{ $academicDegree->id }}">{{ $academicDegree->description }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12 mb-3">
                            <label class="form-label">وصف الحالة الصحية</label>
                            <textarea name="family_members[${familyMemberIndex}][person_health_note]"
                                      id="family_member_health_note_${familyMemberIndex}"
                                      data-optional="1"
                                      class="form-control"
                                      rows="2"
                                      placeholder="أدخل وصف الحالة الصحية"></textarea>
                        </div>

                        <div class="col-md-12 mb-3">
                            <label class="form-label">ملاحظات</label>
                            <textarea name="family_members[${familyMemberIndex}][notes]"
                                      data-optional="1"
                                      class="form-control"
                                      rows="3"
                                      placeholder="أدخل ملاحظات فرد الأسرة"></textarea>
                        </div>

                        @if(($showAttachmentsSection ?? true) && ($showFamilyAttachmentsSection ?? true))
                            <div class="col-12">
                                <div class="family-attachment-target" data-person-key="family_${familyMemberIndex}"></div>
                            </div>
                        @endif
                    </div>
                </div>
            `;

            container.insertAdjacentHTML('beforeend', newMemberHtml);
            const newAttachmentTarget = container.querySelector('.family-attachment-target[data-person-key="family_' + familyMemberIndex + '"]');
            if (newAttachmentTarget) {
                renderUpdateAttachmentPerson(getUpdateAttachmentPerson(newAttachmentTarget.dataset.personKey), newAttachmentTarget);
            }
            familyMemberIndex++;
            saveUpdateDraft();
        }

        function removeFamilyMember(button) {
            Swal.fire({
                title: 'تأكيد الحذف',
                text: 'هل أنت متأكد من حذف هذا الفرد؟',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'نعم، احذف',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
            }).then((result) => {
                if (result.isConfirmed) {
                    const card = button.closest('.family-member-card');
                    card.remove();
                    saveUpdateDraft();

                    // إعادة ترقيم الأفراد
                    const allCards = document.querySelectorAll('.family-member-card');
                    allCards.forEach((card, index) => {
                        card.querySelector('h5').textContent = `فرد رقم ${index + 1}`;
                    });

                    // إذا لم يتبق أي فرد، أظهر رسالة
                    if (allCards.length === 0) {
                        const container = document.getElementById('family-members-container');
                        container.innerHTML = `
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle me-2"></i>
                                لا يوجد أفراد أسرة مسجلين. يمكنك إضافة أفراد جدد بالضغط على زر "إضافة فرد جديد".
                            </div>
                        `;
                    }
                }
            });
        }

        // 🆕 دالة البحث في قاعدة البيانات المركزية لأفراد العائلة
        let familyMemberSearchTimeout = {};

        function searchFamilyMemberInCivil(index, identityNumber) {
            // تنظيف الـ timeout السابق
            if (familyMemberSearchTimeout[index]) {
                clearTimeout(familyMemberSearchTimeout[index]);
            }

            // إخفاء حالة البحث إذا كان الرقم أقل من 9 أرقام
            if (identityNumber.length < 9) {
                document.getElementById(`family_member_search_status_${index}`).style.display = 'none';
                document.getElementById(`family_member_spinner_${index}`).style.display = 'none';
                return;
            }

            // عرض حالة البحث
            document.getElementById(`family_member_search_status_${index}`).style.display = 'block';
            document.getElementById(`family_member_spinner_${index}`).style.display = 'flex';
            document.getElementById(`family_member_status_text_${index}`).textContent = 'جاري البحث في قاعدة البيانات المركزية...';
            document.getElementById(`family_member_status_text_${index}`).className = 'text-info';

            // تأخير البحث 500ms لتجنب الطلبات المتكررة
            familyMemberSearchTimeout[index] = setTimeout(() => {
                fetch(`{{ route('user.generalRegistration.searchCivilRegistry') }}?identity_number=${identityNumber}`, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    document.getElementById(`family_member_spinner_${index}`).style.display = 'none';

                    if (data.found) {
                        // تم العثور على البيانات - تعبئة الحقول
                        document.getElementById(`family_member_status_text_${index}`).innerHTML = '<i class="bi bi-check-circle me-1"></i> تم العثور على البيانات';
                        document.getElementById(`family_member_status_text_${index}`).className = 'text-success';

                        // تعبئة الأسماء
                        const firstNameField = document.getElementById(`family_member_first_name_${index}`) ||
                                              document.querySelector(`[name="family_members[${index}][first_name]"]`);
                        const secondNameField = document.getElementById(`family_member_second_name_${index}`) ||
                                               document.querySelector(`[name="family_members[${index}][second_name]"]`);
                        const thirdNameField = document.getElementById(`family_member_third_name_${index}`) ||
                                              document.querySelector(`[name="family_members[${index}][third_name]"]`);
                        const lastNameField = document.getElementById(`family_member_last_name_${index}`) ||
                                             document.querySelector(`[name="family_members[${index}][last_name]"]`);
                        const birthdateField = document.getElementById(`family_member_birthdate_${index}`) ||
                                              document.querySelector(`[name="family_members[${index}][birthdate]"]`);
                        const genderField = document.getElementById(`family_member_gender_${index}`) ||
                                           document.querySelector(`[name="family_members[${index}][gender]"]`);

                        if (firstNameField && data.first_name) firstNameField.value = data.first_name;
                        if (secondNameField && data.second_name) secondNameField.value = data.second_name;
                        if (thirdNameField && data.third_name) thirdNameField.value = data.third_name;
                        if (lastNameField && data.last_name) lastNameField.value = data.last_name;
                        if (birthdateField && data.birth_date) birthdateField.value = data.birth_date;
                        if (genderField && data.gender) genderField.value = data.gender;

                    } else {
                        // لم يتم العثور على البيانات
                        document.getElementById(`family_member_status_text_${index}`).innerHTML = '<i class="bi bi-x-circle me-1"></i> لم يتم العثور على البيانات - يمكنك إدخالها يدوياً';
                        document.getElementById(`family_member_status_text_${index}`).className = 'text-warning';
                    }
                })
                .catch(error => {
                    console.error('Error searching civil registry:', error);
                    document.getElementById(`family_member_spinner_${index}`).style.display = 'none';
                    document.getElementById(`family_member_status_text_${index}`).innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> حدث خطأ في البحث';
                    document.getElementById(`family_member_status_text_${index}`).className = 'text-danger';
                });
            }, 500);
        }

        // 🆕 دالة البحث في قاعدة البيانات المركزية لصاحب الحساب البنكي
        let bankOwnerSearchTimeout = null;

        function searchBankOwnerInCivil(identityNumber) {
            // تنظيف الـ timeout السابق
            if (bankOwnerSearchTimeout) {
                clearTimeout(bankOwnerSearchTimeout);
            }

            // إخفاء حالة البحث إذا كان الرقم أقل من 9 أرقام
            if (identityNumber.length < 9) {
                document.getElementById('bank_owner_search_status').style.display = 'none';
                document.getElementById('bank_owner_spinner').style.display = 'none';
                return;
            }

            // عرض حالة البحث
            document.getElementById('bank_owner_search_status').style.display = 'block';
            document.getElementById('bank_owner_spinner').style.display = 'flex';
            document.getElementById('bank_owner_status_text').textContent = 'جاري البحث في قاعدة البيانات المركزية ...';
            document.getElementById('bank_owner_status_text').className = 'text-info';

            // تأخير البحث 500ms لتجنب الطلبات المتكررة
            bankOwnerSearchTimeout = setTimeout(() => {
                fetch(`{{ route('user.generalRegistration.searchCivilRegistry') }}?identity_number=${identityNumber}`, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    document.getElementById('bank_owner_spinner').style.display = 'none';

                    if (data.found) {
                        // تم العثور على البيانات - تعبئة اسم صاحب الحساب
                        document.getElementById('bank_owner_status_text').innerHTML = '<i class="bi bi-check-circle me-1"></i> تم العثور على البيانات وتعبئة الاسم';
                        document.getElementById('bank_owner_status_text').className = 'text-success';

                        // بناء الاسم الكامل
                        const fullName = [
                            data.first_name || '',
                            data.second_name || '',
                            data.third_name || '',
                            data.last_name || ''
                        ].filter(n => n.trim() !== '').join(' ');

                        // تعبئة حقل اسم صاحب الحساب
                        const ownerNameField = document.querySelector('[name="fields[field_guardian_account_owner_name]"]');
                        if (ownerNameField && fullName) {
                            ownerNameField.value = fullName;
                        }

                    } else {
                        // لم يتم العثور على البيانات
                        document.getElementById('bank_owner_status_text').innerHTML = '<i class="bi bi-x-circle me-1"></i> لم يتم العثور على البيانات - أدخل الاسم يدوياً';
                        document.getElementById('bank_owner_status_text').className = 'text-warning';
                    }
                })
                .catch(error => {
                    console.error('Error searching civil registry for bank owner:', error);
                    document.getElementById('bank_owner_spinner').style.display = 'none';
                    document.getElementById('bank_owner_status_text').innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> حدث خطأ في البحث';
                    document.getElementById('bank_owner_status_text').className = 'text-danger';
                });
            }, 500);
        }
        </script>
    @else
        {{-- لا كفالة للعرض: رسالة الحجب الفعلية من الكونترولر إن وُجدت --}}
        <div class="card card-custom p-5 text-center">
            <i class="bi bi-exclamation-circle" style="font-size: 4rem; color: #dc3545;"></i>
            <h2 class="mt-4 mb-3">{{ empty($error) ? 'لم يتم العثور على بيانات الكفالة' : 'الملف غير مفتوح للتحديث' }}</h2>
            <p class="text-muted mb-4">
                {{ $error ?: 'عذراً، لم نتمكن من إيجاد بيانات الكفالة الخاصة بك.' }}
                <br>
                يرجى التواصل مع الإدارة للحصول على المساعدة.
            </p>
            <a href="{{ route('user.dashboard') }}" class="btn btn-back">
                <i class="bi bi-arrow-right me-2"></i>
                العودة للرئيسية
            </a>
        </div>
    @endif
</div>

@if(session('success'))
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                title: 'نجح!',
                text: '{{ session("success") }}',
                icon: 'success',
                confirmButtonText: 'حسناً',
                confirmButtonColor: '#667eea'
            });
        });
    </script>
@endif

@if(session('error'))
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                title: 'خطأ!',
                text: '{{ session("error") }}',
                icon: 'error',
                confirmButtonText: 'حسناً',
                confirmButtonColor: '#dc3545'
            });
        });
    </script>
@endif

<script>
// تمرير إعداد الضغط إلى JavaScript
window._compressAttachmentsEnabled = {{ json_encode($compressAttachments ?? true) }};

// صفحة تحديث البيانات ترفض الصورة عند تعذّر فحص الوجه (قرار المالك 2026-11-30)،
// بعكس بوابة التسجيل التي تُدخل الملف للمراجعة حتى لا يتعطل تسجيل يتيم.
window.FACE_CHECK_FAIL_OPEN = false;
// الرفض يعود لهذه الصفحة لتحدّث قائمة بطاقاتها، لا لحوار اختيار صورة جديد داخل المحرّك.
window.FACE_CHECK_RETURN_ON_REJECT = true;


// إضافة هذا السطر لتحميل Cropper.js إذا لم يكن محملاً
document.addEventListener('DOMContentLoaded', function() {
    // التحقق من تحميل Cropper.js
    if (typeof Cropper === 'undefined') {
        var script = document.createElement('script');
        script.src = '{{ asset("js/cropper.min.js") }}';
        document.head.appendChild(script);
        
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = '{{ asset("css/cropper.min.css") }}';
        document.head.appendChild(link);
    }
    
    // التحقق من تحميل browser-image-compression
    if (typeof imageCompression === 'undefined') {
        var script = document.createElement('script');
        script.src = '{{ asset("js/browser-image-compression.js") }}';
        document.head.appendChild(script);
    }

    // تحميل heic2any لتحويل صور HEIC
    if (typeof heic2any === 'undefined') {
        var heicScript = document.createElement('script');
        heicScript.src = '{{ asset("js/heic2any.min.js") }}';
        document.head.appendChild(heicScript);
    }
});
</script>

@include('user.generalRegistration.javascript.safeMessage')
@include('user.generalRegistration.javascript.cropper')

<script src="{{ asset('js/portal-update-draft.js') }}"></script>
<script src="{{ asset('js/portal-save-progress.js') }}"></script>

@endsection

