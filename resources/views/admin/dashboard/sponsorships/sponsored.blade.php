@extends('admin.dashboard.toolbars.index')

@push('styles')
<style>
    .sponsorship-import-summary {
        white-space: pre-line;
    }

    /* إزالة جميع الهوامش والحشو بشكل قاسي */
    #kt_app_content {
        padding: 0 !important;
        margin: 0 !important;
    }

    #kt_app_content_container {
        max-width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .card {
        margin: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
    }

    .card-header {
        padding-left: 1.5rem !important;
        padding-right: 1.5rem !important;
    }

    .card-body {
        padding-left: 1.5rem !important;
        padding-right: 1.5rem !important;
    }

    /* جعل الجدول يملأ العرض بالكامل */
    #sponsorships-table_wrapper {
        width: 100% !important;
    }

    .dataTables_wrapper {
        width: 100% !important;
    }

    /* عرض أسماء المؤسسات بشكل عمودي */
    #sponsorships-table td:first-child > div,
    #sponsorships-table td:nth-child(2) > div {
        display: flex !important;
        flex-direction: column !important;
        gap: 5px !important;
        width: 100% !important;
    }

    #sponsorships-table td:first-child > div > div,
    #sponsorships-table td:nth-child(2) > div > div {
        display: block !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        margin-bottom: 3px !important;
        padding: 2px 5px !important;
        background-color: #f8f9fa !important;
        border-radius: 3px !important;
    }

    /* إصلاح Select2 للعربية - RTL */
    .select2-container--bootstrap5 .select2-selection--multiple:not(.form-select-sm):not(.form-select-lg) .select2-selection__choice .select2-selection__choice__display {
        margin-left: 0.1rem;
        font-size: 1.1rem;
        padding-right: 16px;
    }
    .select2-container--bootstrap5 .select2-dropdown .select2-results__option.select2-results__option--selected {
        background-color: var(--bs-component-hover-bg);
        color: var(--bs-component-hover-color);
        transition: color 0.2s ease;
        position: relative;
        padding-right: 32px;
    }
    .select2-container--bootstrap5 .select2-selection--single.form-select-solid .select2-selection__rendered {
        color: var(--bs-gray-700);
        padding-right: 43px;
    }

    /* تنسيق النقطة الخضراء لحالة "محدث" */
    .status-indicator-dot {
        display: inline-block;
        width: 8px;
        height: 8px;
        background-color: #50cd89;
        border-radius: 50%;
        margin-left: 6px;
        box-shadow: 0 0 6px rgba(80, 205, 137, 0.6);
        animation: pulse-green 2s infinite;
    }

    @keyframes pulse-green {
        0%, 100% {
            box-shadow: 0 0 6px rgba(80, 205, 137, 0.6);
        }
        50% {
            box-shadow: 0 0 12px rgba(80, 205, 137, 0.9);
        }
    }

    /* تنسيق علامة الصح السوداء لحالة "ذهب للصرف" */
    .status-check-mark {
        display: inline-block;
        font-weight: bold;
        color: #000000;
        margin-left: 6px;
        font-size: 14px;
        text-shadow: 0 0 2px rgba(0, 0, 0, 0.3);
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

    /* تنسيق alert-light للمودال */
    .alert-light {
        color: #000000;
        border-color: var(--bs-light);
        background-color: var(--bs-light-light);
    }

    /* تنسيق النقطة في القائمة المنسدلة */
    .change-sponsorship-status option {
        padding: 5px 10px;
    }

    /* 🔥 تنسيقات نظام Pagination في المودال */
    #importExcelModal .modal-body {
        max-height: 70vh;
        overflow-y: auto;
    }

    #missing_persons_section .table-responsive {
        max-height: 350px;
        overflow-y: auto;
        border: 1px solid #dee2e6;
        border-radius: 8px;
    }

    #missing_persons_section .table thead {
        position: sticky;
        top: 0;
        z-index: 10;
    }

    #missing_persons_section .pagination .page-link {
        padding: 0.35rem 0.65rem;
        font-size: 0.875rem;
    }

    /* 🆕 تنسيقات الجداول مع pagination في المودال */
    .table-primary-soft {
        background-color: rgba(13, 110, 253, 0.05) !important;
    }

    .table-success-soft {
        background-color: rgba(25, 135, 84, 0.05) !important;
    }

    .table-info-soft {
        background-color: rgba(13, 202, 240, 0.05) !important;
    }

    .table-warning-soft {
        background-color: rgba(255, 193, 7, 0.08) !important;
    }

    .table-secondary-soft {
        background-color: rgba(108, 117, 125, 0.05) !important;
    }

    .bg-light-primary {
        background-color: rgba(13, 110, 253, 0.1) !important;
    }

    .bg-light-success {
        background-color: rgba(25, 135, 84, 0.1) !important;
    }

    .bg-light-info {
        background-color: rgba(13, 202, 240, 0.1) !important;
    }

    .bg-light-warning {
        background-color: rgba(255, 193, 7, 0.15) !important;
    }

    .bg-light-secondary {
        background-color: rgba(108, 117, 125, 0.1) !important;
    }

    /* تنسيق pagination controls داخل جميع أقسام الجداول */
    #validation_results .pagination .page-item.active .page-link {
        background-color: var(--bs-primary);
        border-color: var(--bs-primary);
    }

    #validation_results .pagination .page-link {
        padding: 0.35rem 0.65rem;
        font-size: 0.875rem;
        margin: 0 1px;
    }

    /* تنسيق scrollable tables */
    #validation_results .table-responsive {
        border: 1px solid #dee2e6;
        border-radius: 8px;
    }

    #validation_results .table thead.sticky-top {
        z-index: 10;
    }

    #missing_persons_section .pagination .page-item.active .page-link {
        background-color: #f1c40f;
        border-color: #f1c40f;
        color: #000;
    }

    #missing_persons_section .form-select-sm {
        padding: 0.25rem 2rem 0.25rem 0.75rem;
        font-size: 0.875rem;
    }
</style>
@endpush

@section('content')
<!--begin::Content-->
<div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">
        <!--begin::Card-->
        <div class="card">
            <div id="sponsorship_background_import" class="alert alert-info m-5" role="status" hidden>
                <strong>استيراد الكفالات في الخلفية</strong>
                <div id="sponsorship_background_status" class="mt-2"></div>
                <button type="button" id="sponsorship_import_result" class="btn btn-sm btn-light mt-3" hidden>عرض النتيجة</button>
                <a id="sponsorship_import_report" class="btn btn-sm btn-light-primary mt-3" href="#" hidden>تنزيل تقرير CSV</a>
                <div class="small mt-2">يمكنك مغادرة الصفحة؛ تستمر العملية على السيرفر وتظهر حالتها عند العودة.</div>
            </div>
            <!--begin::Card header-->
            <div class="card-header border-0 pt-6">
                <div class="card-title">
                    <div class="d-flex align-items-center position-relative my-1">
                        <i class="ki-duotone ki-magnifier fs-3 position-absolute ms-5">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        <input type="text" id="kt_sponsorship_search"
                               class="form-control form-control-solid w-250px ps-13"
                               placeholder="بحث في الكفالات..." />
                    </div>
                </div>
                <div class="card-toolbar">
                    <div class="d-flex justify-content-end gap-2" data-kt-sponsorship-table-toolbar="base">
                        <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                            <i class="ki-duotone ki-file-up fs-2">
                                <span class="path1"></span>
                                <span class="path2"></span>
                            </i>
                            رفع ملف Excel
                        </button>

                        <button type="button" class="btn btn-light-primary btn-sm" data-bs-toggle="modal" data-bs-target="#bulkAddIdentitiesModal">
                            <i class="ki-duotone ki-user-tick fs-2">
                                <span class="path1"></span>
                                <span class="path2"></span>
                                <span class="path3"></span>
                            </i>
                            أضف هويات
                        </button>

                        <!-- أزرار التصدير -->
                        <button type="button" class="btn btn-success btn-sm" id="export_excel_full_btn">
                            <i class="ki-duotone ki-file-down fs-2">
                                <span class="path1"></span>
                                <span class="path2"></span>
                            </i>
                            تصدير كامل
                        </button>

                        <button type="button" class="btn btn-info btn-sm" id="export_excel_login_btn">
                            <i class="ki-duotone ki-profile-user fs-2">
                                <span class="path1"></span>
                                <span class="path2"></span>
                                <span class="path3"></span>
                                <span class="path4"></span>
                            </i>
                            تصدير تسجيل دخول
                        </button>

                        <button type="button" class="btn btn-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#bulkStatusModal">
                            <i class="ki-duotone ki-refresh fs-2">
                                <span class="path1"></span>
                                <span class="path2"></span>
                            </i>
                            تغيير حالة الكفالات
                        </button>

                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#sponsorshipModal">
                            <i class="ki-duotone ki-plus fs-2"></i>
                            إضافة كفالة جديدة
                        </button>
                    </div>
                </div>
            </div>
            <!--end::Card header-->

            <!--begin::Filters-->
            <div class="card-body border-top pt-6">
                <div class="row g-3 mb-5">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">المؤسسات الكافلة</label>
                        <select class="form-select form-select-solid" id="filter_sponsor" data-control="select2" data-placeholder="جميع المؤسسات" data-allow-clear="true">
                            <option value="">جميع المؤسسات</option>
                            @foreach($sponsors as $sponsor)
                                <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">نوع الكفالة</label>
                        <select class="form-select form-select-solid" id="filter_sponsorship_type" data-control="select2" data-placeholder="جميع الأنواع" data-allow-clear="true">
                            <option value="">جميع الأنواع</option>
                            @foreach($sponsorshipTypes as $type)
                                <option value="{{ $type->id }}">{{ $type->description }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">حالة الكفالة</label>
                        <select class="form-select form-select-solid" id="filter_sponsorship_status" data-control="select2" data-placeholder="جميع الحالات" multiple>
                            @foreach($sponsorshipStatuses as $status)
                                <option value="{{ $status->id }}">{{ $status->description }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">حالة المكفول</label>
                        <select class="form-select form-select-solid" id="filter_death_status" data-control="select2" data-placeholder="جميع المكفولين" data-allow-clear="true">
                            <option value="">جميع المكفولين</option>
                            <option value="deceased">متوفون فقط</option>
                            <option value="alive">أحياء فقط</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-end">
                    <button type="button" class="btn btn-light btn-sm me-2" id="reset_filters">
                        <i class="ki-duotone ki-arrows-circle fs-3">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        إعادة تعيين
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" id="apply_filters">
                        <i class="ki-duotone ki-filter fs-3">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        تطبيق الفلاتر
                    </button>
                </div>
            </div>
            <!--end::Filters-->

            <!--begin::Card body-->
            <div class="card-body pt-0">
                {{ $dataTable->table(['class' => 'table align-middle table-row-dashed fs-6 gy-5']) }}
            </div>
            <!--end::Card body-->
        </div>
        <!--end::Card-->
    </div>
</div>
<!--end::Content-->

<!-- Modal for Import Excel -->
<div class="modal fade" id="importExcelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="fw-bold">رفع ملف Excel</h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-duotone ki-cross fs-1">
                        <span class="path1"></span>
                        <span class="path2"></span>
                    </i>
                </div>
            </div>

            <form id="importExcelForm" enctype="multipart/form-data">
                @csrf
                <div class="modal-body py-10 px-lg-17">

                    <!--begin::تعليمات-->
                    <div class="alert alert-info d-flex align-items-center mb-7">
                        <i class="ki-duotone ki-information-5 fs-2x text-info me-4">
                            <span class="path1"></span>
                            <span class="path2"></span>
                            <span class="path3"></span>
                        </i>
                        <div class="d-flex flex-column flex-grow-1">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="mb-1">تعليمات رفع الملف</h5>
                                    <span>تُقرأ الأعمدة بحسب عناوينها، ويمكن ترتيبها بأي شكل. العنوان المطلوب هو <strong>رقم هوية المكفول</strong>.</span>
                                    <small class="text-muted mt-2 d-block">
                                        الأعمدة المدعومة: ID، اسم المكفول، رقم هوية المكفول، نوع الشخص، اسم المعيل، هوية المعيل،
                                        الهاتف، جوال بديل، المحافظة، المدينة، العنوان، اسم الكافل أو المؤسسة،
                                        هوية صاحب المحفظة أو هوية المحفظة، صاحب المحفظة، المحفظة، جوال المحفظة.
                                    </small>
                                    <div class="alert alert-warning mt-3 mb-0 py-2">
                                        <small>
                                            <strong> مهم:</strong>
                                            <strong>"نوع الشخص"</strong> يقبل: معيل، فرد أسرة، أب متوفي، أم متوفية، متوفى آخر |
                                            <strong>"المحفظة"</strong> = اسم البنك كما هو مسجل في النظام
                                        </small>
                                    </div>
                                </div>
                                <a href="{{ asset('templates/sponsorships_import_template.xlsx') }}"
                                   class="btn btn-sm btn-light-info" download>
                                    <i class="ki-duotone ki-file-down fs-3">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                    </i>
                                    تحميل القالب
                                </a>
                            </div>
                        </div>
                    </div>
                    <!--end::تعليمات-->

                    <!--begin::الفلاتر-->
                    <div class="mb-7">
                        <h3 class="fw-bold text-gray-900 mb-5">إعدادات الاستيراد</h3>
                        <div class="separator mb-5"></div>
                    </div>

                    <div class="row g-9 mb-7">
                        <div class="col-md-4 fv-row">
                            <label class="fs-6 fw-semibold mb-2 required">المؤسسة الكافلة</label>
                            <select class="form-select form-select-solid" id="import_sponsor_id" name="sponsor_id" required>
                                <option value="">اختر المؤسسة</option>
                                @foreach($sponsors as $sponsor)
                                    <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4 fv-row">
                            <label class="fs-6 fw-semibold mb-2 required">نوع الكفالة</label>
                            <select class="form-select form-select-solid" id="import_sponsorship_type_id" name="sponsorship_type_id" required>
                                <option value="">اختر النوع</option>
                                @foreach($sponsorshipTypes as $type)
                                    <option value="{{ $type->id }}">{{ $type->description }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4 fv-row">
                            <label class="fs-6 fw-semibold mb-2 required">حالة الكفالة</label>
                            <select class="form-select form-select-solid" id="import_sponsorship_status_id" name="sponsorship_status_id" required>
                                <option value="">اختر الحالة</option>
                                @foreach($sponsorshipStatuses as $status)
                                    <option value="{{ $status->id }}">{{ $status->description }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <!--end::الفلاتر-->

                    <!--begin::رفع الملف-->
                    <div class="row g-9 mb-7">
                        <div class="col-md-12 fv-row">
                            <label class="fs-6 fw-semibold mb-2 required">ملف Excel</label>
                            <input type="file" class="form-control form-control-solid"
                                   id="excel_file" name="excel_file"
                                   accept=".xlsx,.xls" required>
                            <div class="form-text">يدعم ملفات Excel فقط (.xlsx, .xls)</div>
                        </div>
                    </div>
                    <!--end::رفع الملف-->

                    <fieldset class="mb-7">
                        <legend class="fs-6 fw-semibold">تحديث البيانات من Excel</legend>
                        <label class="form-check form-check-inline form-check-solid me-5">
                            <input class="form-check-input" type="radio" name="update_from_excel" value="0" checked>
                            <span class="form-check-label">غير مفعّل: بيانات الموقع أولاً</span>
                        </label>
                        <label class="form-check form-check-inline form-check-solid">
                            <input class="form-check-input" type="radio" name="update_from_excel" value="1">
                            <span class="form-check-label">مفعّل: تحديث البيانات من Excel</span>
                        </label>
                        <div class="form-text">في وضع بيانات الموقع أولاً تُستخدم بيانات الشخص ومعيل ملف الأسرة الحي والاتصال والعنوان من الموقع، ويُستخدم Excel للقيم غير الموجودة فقط. لا يُستبدل هاتف موجود أو حساب بنكي نشط.</div>
                    </fieldset>

                    <fieldset class="mb-7">
                        <legend class="fs-6 fw-semibold">تعديل اسم المكفول من ملف Excel</legend>
                        <label class="form-check form-check-inline form-check-solid me-5">
                            <input class="form-check-input" type="radio" name="update_sponsored_name" value="0" checked>
                            <span class="form-check-label">لا تعدّل الأسماء</span>
                        </label>
                        <label class="form-check form-check-inline form-check-solid">
                            <input class="form-check-input" type="radio" name="update_sponsored_name" value="1">
                            <span class="form-check-label">نعم، عدّل اسم المكفول</span>
                        </label>
                        <div class="form-text">عند التفعيل يُحدّث الاسم في جميع كفالات الهوية وجدول الأفراد إن وُجد الفرد. لا يُعدّل السجل المدني، ولا يُستبدل الاسم باسم فارغ.</div>
                    </fieldset>

                    <!--begin::Progress Bar-->
                    <div id="import_progress_container" style="display: none;">
                        <div class="progress" style="height: 30px;">
                            <div id="import_progress_bar" class="progress-bar progress-bar-striped progress-bar-animated"
                                 role="progressbar" style="width: 0%">
                                <span id="import_progress_text">0%</span>
                            </div>
                        </div>
                        <div id="import_status_text" class="text-center mt-3 fw-bold"></div>
                    </div>
                    <!--end::Progress Bar-->

                    <!--begin::نتائج الفحص-->
                    <div id="validation_results_container" style="display: none;">
                        <div class="separator my-5"></div>
                        <h3 class="fw-bold text-gray-900 mb-5">نتائج الفحص</h3>

                        <div id="validation_results"></div>
                        <div id="import_name_changes" class="mt-5" hidden>
                            <h4>تغييرات الاسم المتوقعة</h4>
                            <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                                <table class="table table-bordered">
                                    <thead><tr><th>الهوية</th><th>الاسم الحالي في الأفراد</th><th>اسم الملف</th><th>الإجراء</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="import_data_resolution" class="mt-5" hidden>
                            <h4>الفروقات التي سيحدثها الاستيراد</h4>
                            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                                <table class="table table-bordered align-middle">
                                    <thead><tr><th>صف Excel</th><th>الهوية</th><th>الحقل</th><th>القيمة الحالية</th><th>القيمة الجديدة</th><th>المصدر</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>

                        <div class="alert alert-success d-flex align-items-center mt-5" id="validation_success" style="display: none !important;">
                            <i class="ki-duotone ki-shield-tick fs-2x text-success me-4">
                                <span class="path1"></span>
                                <span class="path2"></span>
                            </i>
                            <div>
                                <h5 class="mb-1"> الملف جاهز للاستيراد</h5>
                                <span>جميع البيانات صحيحة ويمكنك الآن بدء عملية الاستيراد</span>
                            </div>
                        </div>
                    </div>
                    <!--end::نتائج الفحص-->

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-warning" id="check_file_btn">
                        <i class="ki-duotone ki-shield-search fs-2">
                            <span class="path1"></span>
                            <span class="path2"></span>
                            <span class="path3"></span>
                        </i>
                        فحص الملف
                    </button>
                    <button type="button" class="btn btn-primary" id="import_submit_btn" style="display: none;">
                        <i class="ki-duotone ki-file-up fs-2">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        تنفيذ الاستيراد
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for Bulk Add by Identities -->
<div class="modal fade" id="bulkAddIdentitiesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="fw-bold">أضف هويات للكفالات</h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-duotone ki-cross fs-1">
                        <span class="path1"></span>
                        <span class="path2"></span>
                    </i>
                </div>
            </div>

            <form id="bulkAddIdentitiesForm">
                @csrf
                <div class="modal-body py-8 px-lg-14">
                    <div class="row g-4 mb-5">
                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2">المؤسسة الكافلة</label>
                            <select class="form-select form-select-solid" id="bulk_identities_sponsor_id" name="sponsor_id" required>
                                <option value="">اختر المؤسسة...</option>
                                @foreach($sponsors as $sponsor)
                                    <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2">نوع الكفالة</label>
                            <select class="form-select form-select-solid" id="bulk_identities_type_id" name="sponsorship_type_id" required>
                                <option value="">اختر نوع الكفالة...</option>
                                @foreach($sponsorshipTypes as $type)
                                    <option value="{{ $type->id }}">{{ $type->description }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2">حالة الكفالة</label>
                            <select class="form-select form-select-solid" id="bulk_identities_status_id" name="sponsorship_status_id" required>
                                <option value="">اختر حالة الكفالة...</option>
                                @foreach($sponsorshipStatuses as $status)
                                    <option value="{{ $status->id }}">{{ $status->description }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="row g-4 mb-5">
                        <div class="col-md-5">
                            <label class="fs-6 fw-semibold mb-2">نوع الشخص الافتراضي لغير المسجلين بالموقع</label>
                            <select class="form-select form-select-solid" id="bulk_identities_default_person_type" name="default_person_type">
                                <option value="family_member" selected>فرد أسرة</option>
                                <option value="breadwinner">معيل</option>
                                <option value="deceased_father">أب متوفي</option>
                                <option value="deceased_mother">أم متوفية</option>
                                <option value="deceased_other">متوفى آخر</option>
                            </select>
                            <div class="form-text">الموجودون في قاعدة بيانات الموقع يُكتشف نوعهم وبياناتهم ومعيلهم تلقائياً.</div>
                        </div>

                        <div class="col-md-7">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="required fs-6 fw-semibold mb-0" for="bulk_identities_text">أرقام الهويات (رقم هوية في كل سطر)</label>
                                <span class="badge badge-light-primary" id="bulk_identities_counter">0 رقم</span>
                            </div>
                            <textarea class="form-control form-control-solid font-monospace" id="bulk_identities_text" name="identities_text" rows="7" dir="ltr" placeholder="401234567&#10;402345678&#10;403456789" required></textarea>
                            <div class="form-text">يُقبل إدخال أكثر من رقم هوية فوق بعضها (9 أرقام لكل هوية، وتُحوّل الأرقام العربية تلقائياً وتُزال التكرارات).</div>
                        </div>
                    </div>

                    <div id="bulk_identities_preview" class="mt-4" hidden>
                        <div class="d-flex flex-wrap gap-2 mb-4" id="bulk_identities_summary_badges"></div>

                        <div class="alert alert-warning py-3 mb-4" id="bulk_identities_warnings" hidden></div>

                        <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                            <table class="table table-row-bordered table-sm align-middle fs-7 mb-0">
                                <thead class="bg-light fw-bold">
                                    <tr>
                                        <th>#</th>
                                        <th>رقم الهوية</th>
                                        <th>المصدر / الحالة</th>
                                        <th>نوع الشخص</th>
                                        <th>اسم المكفول</th>
                                        <th>المعيل</th>
                                        <th>رقم الملف</th>
                                    </tr>
                                </thead>
                                <tbody id="bulk_identities_preview_tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="button" class="btn btn-info" id="check_bulk_identities_btn">
                        <i class="ki-duotone ki-magnifier fs-2">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        فحص الهويات
                    </button>
                    <button type="button" class="btn btn-primary" id="submit_bulk_identities_btn" style="display: none;">
                        <i class="ki-duotone ki-check fs-2"></i>
                        تأكيد الإضافة
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for Bulk Status Change -->
<div class="modal fade" id="bulkStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="fw-bold">تغيير حالة الكفالات</h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-duotone ki-cross fs-1">
                        <span class="path1"></span>
                        <span class="path2"></span>
                    </i>
                </div>
            </div>

            <form id="bulkStatusForm">
                @csrf
                <div class="modal-body py-10 px-lg-17">

                    <!--begin::نطاق التغيير-->
                    <div class="mb-6">
                        <h3 class="fw-bold text-gray-900 mb-4">نطاق التغيير</h3>
                        <ul class="nav nav-tabs nav-line-tabs nav-line-tabs-2x mb-5 fs-6 fw-bold" id="bulkScopeTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="bulk_scope_filtered_tab" data-bs-toggle="tab"
                                        data-bs-target="#bulk_scope_filtered" type="button" role="tab"
                                        aria-controls="bulk_scope_filtered" aria-selected="true">
                                    المعروضون في الشاشة
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="bulk_scope_sponsor_tab" data-bs-toggle="tab"
                                        data-bs-target="#bulk_scope_sponsor" type="button" role="tab"
                                        aria-controls="bulk_scope_sponsor" aria-selected="false">
                                    مؤسسة محددة
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="bulkScopeContent">
                            <!--begin::المعروضون في الشاشة-->
                            <div class="tab-pane fade show active" id="bulk_scope_filtered" role="tabpanel"
                                 aria-labelledby="bulk_scope_filtered_tab">
                                <div class="alert alert-light py-4 mb-0">
                                    <div class="fw-semibold mb-3">سيتم تغيير حالة جميع الكفالات المطابقة لفلاتر الجدول الحالية:</div>
                                    <div id="bulk_scope_filters" class="d-flex flex-wrap gap-2"></div>
                                    <small class="text-muted d-block mt-3">
                                        الفلاتر المطبَّقة على الجدول الآن فقط (لا يشمل نص البحث).
                                        غيّر الفلاتر في الصفحة ثم أعد فتح النافذة لتحديث النطاق.
                                    </small>
                                </div>
                            </div>
                            <!--end::المعروضون في الشاشة-->

                            <!--begin::مؤسسة محددة-->
                            <div class="tab-pane fade" id="bulk_scope_sponsor" role="tabpanel"
                                 aria-labelledby="bulk_scope_sponsor_tab">
                                <div class="fv-row">
                                    <label class="fs-6 fw-semibold mb-2 required">المؤسسة الكافلة</label>
                                    <select class="form-select form-select-solid" id="bulk_sponsor_id">
                                        <option value="">اختر المؤسسة</option>
                                        @foreach($sponsors as $sponsor)
                                            <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <!--end::مؤسسة محددة-->
                        </div>
                    </div>
                    <!--end::نطاق التغيير-->

                    <div class="fv-row mb-7">
                        <label class="fs-6 fw-semibold mb-2 required">الحالة الجديدة</label>
                        <select class="form-select form-select-solid" id="bulk_status_id">
                            <option value="">اختر الحالة</option>
                            @foreach($sponsorshipStatuses as $status)
                                <option value="{{ $status->id }}">{{ $status->description }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!--begin::معاينة-->
                    <div class="alert alert-light py-4 d-none" id="bulk_status_preview">
                        <div class="d-flex align-items-center">
                            <i class="ki-duotone ki-information-2 fs-2x text-primary me-3">
                                <span class="path1"></span>
                                <span class="path2"></span>
                                <span class="path3"></span>
                            </i>
                            <div>
                                <div id="bulk_status_preview_text" class="fw-semibold"></div>
                                <small class="text-muted" id="bulk_status_preview_note"></small>
                            </div>
                        </div>
                    </div>
                    <!--end::معاينة-->

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary" id="bulk_status_submit_btn" disabled>
                        <i class="ki-duotone ki-refresh fs-2">
                            <span class="path1"></span>
                            <span class="path2"></span>
                        </i>
                        تغيير الحالة
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for Add/Edit Sponsorship -->
<div class="modal fade" id="sponsorshipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="fw-bold" id="modalTitle">إضافة كفالة جديدة</h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-duotone ki-cross fs-1">
                        <span class="path1"></span>
                        <span class="path2"></span>
                    </i>
                </div>
            </div>

            <form id="sponsorshipForm">
                @csrf
                <input type="hidden" id="sponsorship_id" name="sponsorship_id">
                <input type="hidden" id="form_method" name="_method" value="POST">

                <div class="modal-body py-10 px-lg-17">
                    <div class="scroll-y me-n7 pe-7" style="max-height: 600px; overflow-y: auto;">

                        <!--begin::معلومات الكافل-->
                        <div class="mb-7">
                            <h3 class="fw-bold text-gray-900 mb-5">معلومات الكافل</h3>
                            <div class="separator mb-5"></div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">المؤسسات الكافلة (يمكن اختيار أكثر من مؤسسة)</label>
                                <select class="form-select form-select-solid" name="sponsor_ids[]" id="sponsor_ids" multiple>
                                    @foreach($sponsors as $sponsor)
                                        <option value="{{ $sponsor->id }}">{{ $sponsor->sponsor_name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">الكافل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم الكافل" name="sponsoring_organization"
                                       id="sponsoring_organization" />
                            </div>
                        </div>

                        <!--begin::معلومات المكفول-->
                        <div class="mb-7 mt-10">
                            <h3 class="fw-bold text-gray-900 mb-5">معلومات المكفول</h3>
                            <div class="separator mb-5"></div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">
                                    <i class="bi bi-file-earmark-text text-primary me-1"></i>
                                    رقم الملف الداخلي
                                    <span class="badge badge-light-success ms-2">يُولّد تلقائياً</span>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light-primary">
                                        <i class="bi bi-hash text-primary"></i>
                                    </span>
                                    <input type="text" class="form-control form-control-solid bg-light-primary fw-bold"
                                           placeholder="سيتم توليده تلقائياً" name="internal_file_number"
                                           id="internal_file_number" readonly />
                                </div>
                                <div class="form-text text-muted">
                                    <i class="bi bi-info-circle me-1"></i>
                                    رقم الملف يُولّد تلقائياً عند فتح النموذج
                                </div>
                            </div>

                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">رقم الملف الخارجي</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="رقم الملف الخارجي" name="external_file_number"
                                       id="external_file_number" />
                            </div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">رقم هوية المكفول</label>
                                <div class="position-relative">
                                    <input type="text" class="form-control form-control-solid"
                                           placeholder="ابحث برقم هوية المكفول" name="identity_number"
                                           id="identity_number" autocomplete="off" />
                                    <div id="sponsored_search_results" class="position-absolute w-100 bg-white border rounded shadow-sm" style="display: none; z-index: 1050; max-height: 200px; overflow-y: auto;"></div>
                                </div>
                                <div class="form-text">أدخل رقم الهوية للبحث في قاعدة البيانات المركزية</div>
                            </div>

                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">نوع الشخص</label>
                                <select class="form-select form-select-solid" name="person_type" id="person_type">
                                    <option value="">اختر نوع الشخص</option>
                                    <option value="breadwinner">معيل</option>
                                    <option value="family_member">فرد عائلة</option>
                                    <option value="deceased_father">أب متوفي</option>
                                    <option value="deceased_mother">أم متوفية</option>
                                    <option value="deceased_other">متوفى آخر</option>
                                </select>
                            </div>
                        </div>

                        <!--begin::الاسم الرباعي-->
                        <div class="row g-9 mb-7">
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">الاسم الأول</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="الاسم الأول" name="orphan_first_name"
                                       id="orphan_first_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم الأب</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم الأب" name="orphan_father_name"
                                       id="orphan_father_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم الجد</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم الجد" name="orphan_grandfather_name"
                                       id="orphan_grandfather_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم العائلة</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم العائلة" name="orphan_family_name"
                                       id="orphan_family_name" />
                            </div>
                            <input type="hidden" name="orphan_name" id="orphan_name" />
                        </div>
                        <!--end::الاسم الرباعي-->

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">تاريخ ميلاد المكفول</label>
                                <input type="date" class="form-control form-control-solid"
                                       name="sponsored_birth_date"
                                       id="sponsored_birth_date" />
                            </div>
                        </div>

                        <!--begin::بيانات المعيل-->
                        <div class="mb-7 mt-10">
                            <h3 class="fw-bold text-gray-900 mb-5">
                                <i class="bi bi-person-badge me-2"></i>بيانات المعيل
                            </h3>
                            <div class="separator mb-5"></div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">رقم هوية المعيل</label>
                                <div class="position-relative">
                                    <input type="text" class="form-control form-control-solid"
                                           placeholder="ابحث برقم هوية المعيل" name="guardian_identity_number"
                                           id="guardian_identity_number" autocomplete="off" />
                                    <div id="guardian_search_results" class="position-absolute w-100 bg-white border rounded shadow-sm" style="display: none; z-index: 1050; max-height: 200px; overflow-y: auto;"></div>
                                </div>
                                <div class="form-text">أدخل رقم الهوية للبحث في قاعدة البيانات المركزية</div>
                            </div>
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">تاريخ ميلاد المعيل</label>
                                <input type="date" class="form-control form-control-solid"
                                       name="guardian_birth_date"
                                       id="guardian_birth_date" />
                            </div>
                        </div>

                        <!--begin::الاسم الرباعي للمعيل-->
                        <div class="row g-9 mb-7">
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">الاسم الأول للمعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="الاسم الأول" name="guardian_first_name"
                                       id="guardian_first_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم أب المعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم الأب" name="guardian_father_name"
                                       id="guardian_father_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم جد المعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم الجد" name="guardian_grandfather_name"
                                       id="guardian_grandfather_name" />
                            </div>
                            <div class="col-md-3 fv-row">
                                <label class="fs-6 fw-semibold mb-2">اسم عائلة المعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="اسم العائلة" name="guardian_family_name"
                                       id="guardian_family_name" />
                            </div>
                            <input type="hidden" name="guardian_name" id="guardian_name" />
                        </div>
                        <!--end::الاسم الرباعي للمعيل-->

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">رقم هاتف المعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="رقم هاتف المعيل" name="guardian_phone"
                                       id="guardian_phone" />
                            </div>
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">جوال بديل للمعيل</label>
                                <input type="text" class="form-control form-control-solid"
                                       placeholder="جوال بديل للمعيل" name="guardian_alt_phone"
                                       id="guardian_alt_phone" />
                            </div>
                        </div>

                        <!--begin::معلومات الكفالة-->
                        <div class="mb-7 mt-10">
                            <h3 class="fw-bold text-gray-900 mb-5">تفاصيل الكفالة</h3>
                            <div class="separator mb-5"></div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-4 fv-row">
                                <label class="fs-6 fw-semibold mb-2">مدة الكفالة (بالأشهر)</label>
                                <input type="number" class="form-control form-control-solid"
                                       placeholder="عدد الأشهر" name="sponsorship_duration_months"
                                       id="sponsorship_duration_months" min="1" />
                            </div>

                            <div class="col-md-4 fv-row">
                                <label class="fs-6 fw-semibold mb-2">تاريخ البداية</label>
                                <input type="date" class="form-control form-control-solid"
                                       name="sponsorship_start_date" id="sponsorship_start_date" />
                            </div>

                            <div class="col-md-4 fv-row">
                                <label class="fs-6 fw-semibold mb-2">تاريخ النهاية</label>
                                <input type="date" class="form-control form-control-solid"
                                       name="sponsorship_end_date" id="sponsorship_end_date" />
                            </div>
                        </div>

                        <div class="row g-9 mb-7">
                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">نوع الكفالة</label>
                                <select class="form-select form-select-solid" name="sponsorship_type_id" id="sponsorship_type_id">
                                    <option value="">اختر نوع الكفالة</option>
                                    @foreach($sponsorshipTypes as $type)
                                        <option value="{{ $type->id }}">{{ $type->description }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6 fv-row">
                                <label class="fs-6 fw-semibold mb-2">حالة الكفالة</label>
                                <select class="form-select form-select-solid" name="sponsorship_status_id" id="sponsorship_status_id">
                                    <option value="">اختر حالة الكفالة</option>
                                    @foreach($sponsorshipStatuses as $status)
                                        <option value="{{ $status->id }}">{{ $status->description }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="fv-row mb-7">
                            <label class="fs-6 fw-semibold mb-2">ملاحظات</label>
                            <textarea class="form-control form-control-solid" rows="3"
                                      name="notes" id="notes" placeholder="أي ملاحظات إضافية"></textarea>
                        </div>

                        <!--begin::المعلومات البنكية-->
                        <div class="mb-7 mt-10">
                            <h3 class="fw-bold text-gray-900 mb-5">
                                <i class="fas fa-university text-primary me-2"></i>المعلومات البنكية
                            </h3>
                            <div class="separator mb-5"></div>
                        </div>

                        <!--begin::عرض البيانات البنكية الموجودة-->
                        <div id="existingBankAccountsSection" class="d-none mb-7">
                            <div class="alert alert-success d-flex align-items-center py-3 mb-4">
                                <i class="fas fa-check-circle fs-2 me-3"></i>
                                <span class="fw-semibold">البيانات البنكية المسجلة للشخص</span>
                            </div>
                            <div id="existingBankAccountsList">
                                <!-- سيتم عرض البيانات البنكية الموجودة هنا -->
                            </div>
                        </div>
                        <!--end::عرض البيانات البنكية الموجودة-->

                        <div class="alert alert-info d-flex align-items-center py-3 mb-5">
                            <i class="fas fa-info-circle fs-2 me-3"></i>
                            <span>يمكنك إضافة حتى 10 حسابات بنكية للمكفول. جميع الحقول اختيارية.</span>
                            <button type="button" class="btn btn-sm btn-primary ms-auto" id="addSponsoredBankAccount">
                                <i class="fas fa-plus me-1"></i>إضافة حساب بنكي
                            </button>
                        </div>

                        <div id="sponsoredBankAccountsContainer" class="d-none">
                            <!-- سيتم إضافة الحسابات البنكية هنا ديناميكياً -->
                        </div>
                    </div>
                </div>

                <div class="modal-footer flex-center">
                    <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span class="indicator-label">حفظ</span>
                        <span class="indicator-progress">جاري الحفظ...
                            <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for View Sponsorship Details -->
<div class="modal fade" id="viewSponsorshipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h2 class="fw-bold text-gray-800">
                    <i class="ki-duotone ki-information-5 fs-1 text-info me-2">
                        <span class="path1"></span>
                        <span class="path2"></span>
                        <span class="path3"></span>
                    </i>
                    تفاصيل الكفالة
                </h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-duotone ki-cross fs-1">
                        <span class="path1"></span>
                        <span class="path2"></span>
                    </i>
                </div>
            </div>

            <div class="modal-body py-10 px-lg-17">
                <div class="scroll-y me-n7 pe-7" style="max-height: 600px; overflow-y: auto;">
                    <div id="viewSponsorshipContent">
                        <div class="text-center py-10">
                            <span class="spinner-border spinner-border-lg text-primary"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">إغلاق</button>
            </div>
        </div>
    </div>
</div>

@include('admin.dashboard.sponsorships.partials.sms-quick-send')

@endsection

@push('scriptsCode')
    {{ $dataTable->scripts(attributes: ['type' => 'module']) }}
    <script type="text/javascript">
        $(function() {
            // ============================================
            // إدارة الحسابات البنكية في مودال المكفولين
            // ============================================
            let sponsoredBankAccountCount = 0;
            const maxSponsoredBankAccounts = 10;
            const bankNames = @json($bankNames ?? []);

            // ============================================
            // تفعيل Select2 للفلاتر
            // ============================================
            $('#filter_sponsor, #filter_sponsorship_type, #filter_sponsorship_status, #filter_death_status').select2({
                dir: 'rtl',
                width: '100%'
            });

            // ============================================
            // تطبيق الفلاتر بشكل تلقائي عند التغيير (كل فلتر مستقل)
            // ============================================
            function applyFilters() {
                if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                    const table = $('#sponsorships-table').DataTable();

                    const sponsorFilter = $('#filter_sponsor').val();
                    const typeFilter = $('#filter_sponsorship_type').val();
                    const statusFilter = $('#filter_sponsorship_status').val();
                    const deathFilter = $('#filter_death_status').val();

                    // بناء الـ URL مع المعاملات
                    let baseUrl = window.location.pathname;
                    const params = [];

                    if (sponsorFilter) params.push('sponsor_id=' + encodeURIComponent(sponsorFilter));
                    if (typeFilter) params.push('sponsorship_type_id=' + encodeURIComponent(typeFilter));
                    (statusFilter || []).forEach(function(statusId) {
                        params.push('sponsorship_status_id[]=' + encodeURIComponent(statusId));
                    });
                    if (deathFilter) params.push('death_status=' + encodeURIComponent(deathFilter));

                    const queryString = params.length > 0 ? '?' + params.join('&') : '';

                    // تحديث الـ AJAX URL وإعادة تحميل البيانات
                    table.ajax.url(baseUrl + queryString).load();
                }
            }

            // تفعيل الفلاتر بشكل تلقائي عند التغيير
            $('#filter_sponsor').on('change', function() {
                console.log('🔴 Sponsor filter changed:', $(this).val());
                applyFilters();
            });

            $('#filter_sponsorship_type').on('change', function() {
                console.log('🔵 Type filter changed:', $(this).val());
                applyFilters();
            });

            $('#filter_sponsorship_status').on('change', function() {
                console.log('🟢 Status filter changed:', $(this).val());
                applyFilters();
            });

            $('#filter_death_status').on('change', function() {
                console.log('⚫ Death status filter changed:', $(this).val());
                applyFilters();
            });

            // زر تطبيق الفلاتر (احتياطي للتطبيق اليدوي)
            $('#apply_filters').on('click', function() {
                applyFilters();
                Swal.fire({
                    icon: 'success',
                    title: 'تم تطبيق الفلاتر',
                    text: 'تم تحديث النتائج بنجاح',
                    timer: 1500,
                    showConfirmButton: false
                });
            });

            // ============================================
            // إعادة تعيين الفلاتر بشكل تلقائي
            // ============================================
            $('#reset_filters').on('click', function() {
                console.log('♻️ Resetting all filters...');

                // إزالة القيم مؤقتاً بدون تفعيل change event
                $('#filter_sponsor').val(null).trigger('change.select2');
                $('#filter_sponsorship_type').val(null).trigger('change.select2');
                $('#filter_sponsorship_status').val(null).trigger('change.select2');
                $('#filter_death_status').val(null).trigger('change.select2');

                if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                    const table = $('#sponsorships-table').DataTable();
                    table.ajax.url(window.location.pathname).load(function() {
                        Swal.fire({
                            icon: 'info',
                            title: 'تم إعادة تعيين الفلاتر',
                            text: 'تم عرض جميع السجلات',
                            timer: 1500,
                            showConfirmButton: false
                        });
                    });
                }
            });

            // ============================================
            // 🍪 نظام حفظ إعدادات عرض الأعمدة (Column Visibility)
            // ============================================

            const COLUMN_COOKIE_NAME = 'sponsorships_table_columns';
            const COOKIE_EXPIRY_DAYS = 365; // سنة واحدة

            // دالة لحفظ Cookie
            function setCookie(name, value, days) {
                const expires = new Date();
                expires.setTime(expires.getTime() + (days * 24 * 60 * 60 * 1000));
                document.cookie = name + '=' + encodeURIComponent(value) + ';expires=' + expires.toUTCString() + ';path=/';
            }

            // دالة لقراءة Cookie
            function getCookie(name) {
                const nameEQ = name + "=";
                const ca = document.cookie.split(';');
                for(let i = 0; i < ca.length; i++) {
                    let c = ca[i];
                    while (c.charAt(0) == ' ') c = c.substring(1, c.length);
                    if (c.indexOf(nameEQ) == 0) return decodeURIComponent(c.substring(nameEQ.length, c.length));
                }
                return null;
            }

            // دالة لحذف Cookie
            function deleteCookie(name) {
                document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:01 GMT;path=/';
            }

            // دالة لحفظ حالة الأعمدة
            function saveColumnVisibility() {
                if (!$.fn.DataTable.isDataTable('#sponsorships-table')) return;

                const table = $('#sponsorships-table').DataTable();
                const columnStates = [];

                // جلب حالة كل عمود
                table.columns().every(function() {
                    const column = this;
                    columnStates.push({
                        index: column.index(),
                        visible: column.visible()
                    });
                });

                // حفظ الحالة في Cookie
                setCookie(COLUMN_COOKIE_NAME, JSON.stringify(columnStates), COOKIE_EXPIRY_DAYS);
                console.log('🍪 تم حفظ إعدادات الأعمدة:', columnStates);
            }

            // دالة لاستعادة حالة الأعمدة
            function restoreColumnVisibility() {
                const savedState = getCookie(COLUMN_COOKIE_NAME);

                if (!savedState) {
                    console.log('🍪 لا توجد إعدادات محفوظة للأعمدة');
                    return;
                }

                if (!$.fn.DataTable.isDataTable('#sponsorships-table')) return;

                try {
                    const columnStates = JSON.parse(savedState);
                    const table = $('#sponsorships-table').DataTable();

                    console.log('🍪 استعادة إعدادات الأعمدة:', columnStates);

                    // تطبيق الحالة المحفوظة
                    columnStates.forEach(function(state) {
                        table.column(state.index).visible(state.visible, false);
                    });

                    // إعادة رسم الجدول مرة واحدة فقط
                    table.columns.adjust().draw(false);

                    console.log(' تم استعادة إعدادات الأعمدة بنجاح');
                } catch (e) {
                    console.error('❌ خطأ في استعادة إعدادات الأعمدة:', e);
                    deleteCookie(COLUMN_COOKIE_NAME);
                }
            }

            // استعادة الإعدادات عند تحميل الصفحة
            setTimeout(function() {
                if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                    restoreColumnVisibility();

                    // مراقبة تغييرات رؤية الأعمدة
                    const table = $('#sponsorships-table').DataTable();

                    // عند الضغط على زر التحكم بالأعمدة
                    table.on('column-visibility.dt', function(e, settings, column, state) {
                        console.log('🔄 تغيير رؤية العمود:', column, '→', state ? 'مرئي' : 'مخفي');
                        saveColumnVisibility();
                    });

                    console.log(' تم تفعيل نظام حفظ إعدادات الأعمدة');
                }
            }, 1000); // انتظار ثانية لضمان تحميل DataTable

            function createSponsoredBankAccountForm(index, bankData = {}) {
                const isApproved = bankData.check_account == 1;
                const accountId = bankData.id || '';
                const guardianFileId = bankData.guardian_file_id || '';

                return `
                <div class="sponsored-bank-account-form border rounded p-4 mb-4 position-relative bank-account-card"
                     data-index="${index}"
                     data-account-id="${accountId}"
                     style="border: 2px dashed #009ef7 !important; background-color: ${isApproved ? '#f1faff' : '#d8d8d8'};">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h6 class="mb-0 text-primary fw-bold">
                            <i class="fas fa-university me-2"></i>حساب بنكي رقم ${index + 1}
                        </h6>
                        <div class="d-flex gap-2">
                            ${accountId ? `
                                <button type="button"
                                        class="btn btn-sm approve-bank-account-btn ${isApproved ? 'btn-dark-green' : 'btn-outline-success'}"
                                        data-account-id="${accountId}"
                                        data-guardian-file-id="${guardianFileId}"
                                        ${isApproved ? 'disabled' : ''}>
                                    <i class="fas ${isApproved ? 'fa-check-circle' : 'fa-check'} me-1"></i>
                                    ${isApproved ? 'حساب معتمد' : 'اعتماد الحساب'}
                                </button>
                            ` : ''}
                            <button type="button"
                                    class="btn btn-sm btn-danger remove-sponsored-bank-btn"
                                    title="حذف الحساب">
                                <i class="fas fa-trash-alt me-1"></i>حذف
                            </button>
                        </div>
                    </div>
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">اسم البنك</label>
                            <select name="bank_accounts[${index}][bank_name]" class="form-select form-select-solid">
                                <option value="">اختر البنك</option>
                                ${bankNames.map(bank => `
                                    <option value="${bank.id}" ${bankData.bank_name == bank.id ? 'selected' : ''}>
                                        ${bank.description}
                                    </option>
                                `).join('')}
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">اسم صاحب الحساب</label>
                            <input type="text" name="bank_accounts[${index}][re_guardian_name]"
                                   class="form-control form-control-solid" maxlength="100"
                                   placeholder="أدخل اسم صاحب الحساب"
                                   value="${bankData.re_guardian_name || ''}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">رقم هوية صاحب الحساب</label>
                            <input type="text" name="bank_accounts[${index}][person_owner_identity_number]"
                                   class="form-control form-control-solid" maxlength="20"
                                   placeholder="أدخل رقم الهوية"
                                   value="${bankData.person_owner_identity_number || ''}"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">رقم هاتف صاحب الحساب</label>
                            <input type="text" name="bank_accounts[${index}][re_phone_number]"
                                   class="form-control form-control-solid" maxlength="20"
                                   placeholder="أدخل رقم الهاتف"
                                   value="${bankData.re_phone_number || ''}"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">رقم IBAN بالدولار</label>
                            <input type="text" name="bank_accounts[${index}][iban_usd]"
                                   class="form-control form-control-solid" maxlength="34"
                                   placeholder="مثال: PS00XXXX0000000000000000000"
                                   value="${bankData.iban_usd || ''}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">رقم IBAN بالشيكل</label>
                            <input type="text" name="bank_accounts[${index}][iban_shekel]"
                                   class="form-control form-control-solid" maxlength="34"
                                   placeholder="مثال: PS00XXXX0000000000000000000"
                                   value="${bankData.iban_shekel || ''}">
                        </div>
                        <input type="hidden" name="bank_accounts[${index}][id]" value="${bankData.id || ''}">
                    </div>
                </div>
                `;
            }

            function updateRemoveSponsoredBankButtons() {
                $('.remove-sponsored-bank-btn').off('click').on('click', function(e) {
                    e.preventDefault();
                    Swal.fire({
                        title: 'تأكيد الحذف',
                        text: 'هل أنت متأكد من حذف هذا الحساب البنكي؟',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: 'نعم، احذف',
                        cancelButtonText: 'إلغاء'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            $(this).closest('.sponsored-bank-account-form').remove();
                            sponsoredBankAccountCount--;

                            // إعادة ترقيم
                            $('.sponsored-bank-account-form').each(function(idx) {
                                $(this).attr('data-index', idx);
                                $(this).find('h6').html(`<i class="fas fa-university me-2"></i>حساب بنكي رقم ${idx + 1}`);
                            });

                            if (sponsoredBankAccountCount === 0) {
                                $('#sponsoredBankAccountsContainer').addClass('d-none');
                            }

                            $('#addSponsoredBankAccount').prop('disabled', false);

                            Swal.fire({
                                icon: 'success',
                                title: 'تم الحذف',
                                text: 'تم حذف الحساب البنكي بنجاح',
                                timer: 1500,
                                showConfirmButton: false
                            });
                        }
                    });
                });
            }

            $('#addSponsoredBankAccount').on('click', function() {
                if (sponsoredBankAccountCount < maxSponsoredBankAccounts) {
                    $('#sponsoredBankAccountsContainer').removeClass('d-none');
                    $('#sponsoredBankAccountsContainer').append(createSponsoredBankAccountForm(sponsoredBankAccountCount));
                    sponsoredBankAccountCount++;
                    updateRemoveSponsoredBankButtons();

                    if (sponsoredBankAccountCount >= maxSponsoredBankAccounts) {
                        $(this).prop('disabled', true);
                    }
                } else {
                    Swal.fire({
                        icon: 'warning',
                        title: 'تنبيه',
                        text: 'لا يمكن إضافة أكثر من 10 حسابات بنكية'
                    });
                }
            });

            // مسح الحسابات البنكية عند إغلاق المودال
            $('#sponsorshipModal').on('hidden.bs.modal', function() {
                $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                $('#existingBankAccountsSection').addClass('d-none');
                $('#existingBankAccountsList').html('');
                sponsoredBankAccountCount = 0;
                $('#addSponsoredBankAccount').prop('disabled', false);
                // مسح نتائج البحث في السجل المدني
                $('#guardian_search_results').hide().html('');
                $('#sponsored_search_results').hide().html('');
                // مسح حقول الاسم الرباعي للمكفول
                $('#orphan_first_name').val('');
                $('#orphan_father_name').val('');
                $('#orphan_grandfather_name').val('');
                $('#orphan_family_name').val('');
                $('#orphan_name').val('');
                // مسح حقول الاسم الرباعي للمعيل
                $('#guardian_first_name').val('');
                $('#guardian_father_name').val('');
                $('#guardian_grandfather_name').val('');
                $('#guardian_family_name').val('');
                $('#guardian_name').val('');
                $('#guardian_birth_date').val('');
                // مسح حقل نوع الشخص
                $('#person_type').val('');
            });

            const sponsoredProfileRoute = @json(route('api.sponsorships.person-profile'));

            // ===== بداية جلب بيانات المكفول بالهوية =====
            const sponsoredProfileTargets = {
                sponsored: {
                    '#orphan_first_name': 'first_name',
                    '#orphan_father_name': 'father_name',
                    '#orphan_grandfather_name': 'grandfather_name',
                    '#orphan_family_name': 'family_name',
                    '#sponsored_birth_date': 'birth_date'
                },
                guardian: {
                    '#guardian_identity_number': 'identity_number',
                    '#guardian_first_name': 'first_name',
                    '#guardian_father_name': 'father_name',
                    '#guardian_grandfather_name': 'grandfather_name',
                    '#guardian_family_name': 'family_name',
                    '#guardian_birth_date': 'birth_date',
                    '#guardian_phone': 'phone',
                    '#guardian_alt_phone': 'alt_phone'
                }
            };

            const sponsoredProfileLabels = {
                '#orphan_first_name': 'الاسم الأول للمكفول',
                '#orphan_father_name': 'اسم الأب',
                '#orphan_grandfather_name': 'اسم الجد',
                '#orphan_family_name': 'اسم العائلة',
                '#sponsored_birth_date': 'تاريخ ميلاد المكفول',
                '#orphan_name': 'الاسم الكامل للمكفول',
                '#guardian_identity_number': 'رقم هوية المعيل',
                '#guardian_first_name': 'الاسم الأول للمعيل',
                '#guardian_father_name': 'اسم أب المعيل',
                '#guardian_grandfather_name': 'اسم جد المعيل',
                '#guardian_family_name': 'اسم عائلة المعيل',
                '#guardian_birth_date': 'تاريخ ميلاد المعيل',
                '#guardian_phone': 'رقم هاتف المعيل',
                '#guardian_alt_phone': 'جوال بديل للمعيل',
                '#guardian_name': 'الاسم الكامل للمعيل'
            };

            function sponsoredIdentityDigits(raw) {
                const arabic = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9' };
                return String(raw || '').split('')
                    .map(function(char) { return arabic[char] !== undefined ? arabic[char] : char; })
                    .join('').replace(/\D/g, '');
            }

            function sponsoredProfileValues(response) {
                const values = {};
                Object.keys(sponsoredProfileTargets).forEach(function(block) {
                    const source = response[block];
                    if (!source) return;
                    Object.keys(sponsoredProfileTargets[block]).forEach(function(selector) {
                        const value = String(source[sponsoredProfileTargets[block][selector]] ?? '').trim();
                        if (value !== '') values[selector] = value;
                    });
                });
                ['#orphan', '#guardian'].forEach(function(prefix) {
                    const full = [prefix + '_first_name', prefix + '_father_name', prefix + '_grandfather_name', prefix + '_family_name']
                        .map(function(selector) { return values['#' + selector.slice(1)]; })
                        .filter(Boolean).join(' ');
                    if (full) values['#' + prefix.slice(1) + '_name'] = full;
                });
                return values;
            }

            function sponsoredProfileChanges(values) {
                return Object.keys(values).filter(function(selector) {
                    return String($(selector).val() ?? '').trim() !== '' && String($(selector).val()).trim() !== values[selector];
                }).map(function(selector) {
                    return { label: sponsoredProfileLabels[selector] || selector, from: String($(selector).val()).trim(), to: values[selector] };
                });
            }

            function applySponsoredProfile(values) {
                Object.keys(values).forEach(function(selector) { $(selector).val(values[selector]); });
            }

            function confirmSponsoredProfile(values) {
                const changes = sponsoredProfileChanges(values);
                if (!changes.length) {
                    applySponsoredProfile(values);
                    return;
                }
                const rows = changes.map(function(change) {
                    return '<tr><td>' + $('<div>').text(change.label).html() + '</td><td class="text-muted">'
                        + $('<div>').text(change.from).html() + '</td><td class="fw-bold text-primary">'
                        + $('<div>').text(change.to).html() + '</td></tr>';
                }).join('');
                Swal.fire({
                    title: 'استبدال البيانات بالمجلوبة؟',
                    html: '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>'
                        + '<th>الحقل</th><th>المكتوب حالياً</th><th>المجلوب من قاعدة البيانات</th></tr></thead><tbody>'
                        + rows + '</tbody></table></div>',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'استبدال',
                    cancelButtonText: 'إبقاء ما كُتب'
                }).then(function(result) {
                    if (result.isConfirmed) applySponsoredProfile(values);
                });
            }

            function loadSponsoredProfile(identity) {
                $.get(sponsoredProfileRoute, { identity_number: identity }).done(function(response) {
                    if (!response || !response.success) return;
                    const values = sponsoredProfileValues(response);
                    if (!Object.keys(values).length) return;
                    confirmSponsoredProfile(values);
                });
            }

            let sponsoredProfileTimeout = null;

            $('#identity_number').on('input', function() {
                const identity = sponsoredIdentityDigits($(this).val());
                if (sponsoredProfileTimeout) clearTimeout(sponsoredProfileTimeout);
                if (identity.length !== 9) return;
                sponsoredProfileTimeout = setTimeout(function() { loadSponsoredProfile(identity); }, 500);
            });
            // ===== نهاية جلب بيانات المكفول بالهوية =====

            // ============================================
            // البحث في السجل المدني لرقم هوية المكفول
            // ============================================
            let sponsoredSearchTimeout = null;

            $('#identity_number').on('input', function() {
                const query = $(this).val().trim();
                const resultsDiv = $('#sponsored_search_results');

                // إلغاء البحث السابق
                if (sponsoredSearchTimeout) {
                    clearTimeout(sponsoredSearchTimeout);
                }

                // إخفاء النتائج إذا كان الحقل فارغاً
                if (query.length < 3) {
                    resultsDiv.hide().html('');
                    return;
                }

                // تأخير البحث لتجنب الطلبات المتكررة
                sponsoredSearchTimeout = setTimeout(function() {
                    resultsDiv.html('<div class="p-2 text-center text-muted"><i class="bi bi-hourglass-split me-1"></i>جاري البحث...</div>').show();

                    $.ajax({
                        url: '/admin/api/search-civil-registry',
                        type: 'GET',
                        data: { identity_number: query },
                        success: function(response) {
                            if (response.success && response.data) {
                                const person = response.data;
                                const fullName = `${person.first_name} ${person.second_name} ${person.third_name} ${person.last_name}`.trim();
                                resultsDiv.html(`
                                    <div class="sponsored-result p-2 border-bottom cursor-pointer" style="cursor: pointer;"
                                         data-identity="${person.identity_number}"
                                         data-name="${fullName}"
                                         data-first="${person.first_name}"
                                         data-second="${person.second_name}"
                                         data-third="${person.third_name}"
                                         data-last="${person.last_name}"
                                         data-birth="${person.birth_date || ''}">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong class="text-primary">${person.identity_number}</strong>
                                                <span class="text-muted mx-2">-</span>
                                                <span>${fullName}</span>
                                            </div>
                                            <span class="badge bg-info">السجل المدني</span>
                                        </div>
                                    </div>
                                `).show();
                            } else {
                                resultsDiv.html('<div class="p-2 text-center text-muted"><i class="bi bi-x-circle me-1"></i>لم يتم العثور على نتائج</div>').show();
                            }
                        },
                        error: function() {
                            resultsDiv.html('<div class="p-2 text-center text-danger"><i class="bi bi-exclamation-triangle me-1"></i>حدث خطأ أثناء البحث</div>').show();
                        }
                    });
                }, 300);
            });

            // اختيار نتيجة من بحث المكفول
            $(document).on('click', '.sponsored-result', function() {
                const identity = $(this).data('identity');
                const firstName = $(this).data('first');
                const secondName = $(this).data('second');
                const thirdName = $(this).data('third');
                const lastName = $(this).data('last');
                const birthDate = $(this).data('birth');

                // ملء حقول الاسم الرباعي
                $('#identity_number').val(identity);
                $('#orphan_first_name').val(firstName || '');
                $('#orphan_father_name').val(secondName || '');
                $('#orphan_grandfather_name').val(thirdName || '');
                $('#orphan_family_name').val(lastName || '');
                // تحديث الحقل المخفي بالاسم الكامل
                const fullName = [firstName, secondName, thirdName, lastName].filter(n => n).join(' ');
                $('#orphan_name').val(fullName);

                if (birthDate) {
                    $('#sponsored_birth_date').val(birthDate);
                }
                $('#sponsored_search_results').hide().html('');
            });

            // إخفاء نتائج بحث المكفول عند النقر خارجها
            $(document).on('click', function(e) {
                if (!$(e.target).closest('#identity_number, #sponsored_search_results').length) {
                    $('#sponsored_search_results').hide();
                }
            });

            // ============================================
            // البحث في السجل المدني لرقم هوية المعيل
            // ============================================
            let guardianSearchTimeout = null;

            $('#guardian_identity_number').on('input', function() {
                const query = $(this).val().trim();
                const resultsDiv = $('#guardian_search_results');

                // إلغاء البحث السابق
                if (guardianSearchTimeout) {
                    clearTimeout(guardianSearchTimeout);
                }

                // إخفاء النتائج إذا كان الحقل فارغاً
                if (query.length < 3) {
                    resultsDiv.hide().html('');
                    return;
                }

                // تأخير البحث لتجنب الطلبات المتكررة
                guardianSearchTimeout = setTimeout(function() {
                    resultsDiv.html('<div class="p-2 text-center text-muted"><i class="bi bi-hourglass-split me-1"></i>جاري البحث...</div>').show();

                    $.ajax({
                        url: '/admin/api/search-civil-registry',
                        type: 'GET',
                        data: { identity_number: query },
                        success: function(response) {
                            if (response.success && response.data) {
                                const person = response.data;
                                const fullName = `${person.first_name} ${person.second_name} ${person.third_name} ${person.last_name}`.trim();
                                resultsDiv.html(`
                                    <div class="guardian-result p-2 border-bottom cursor-pointer" style="cursor: pointer;"
                                         data-identity="${person.identity_number}"
                                         data-name="${fullName}"
                                         data-first="${person.first_name}"
                                         data-second="${person.second_name}"
                                         data-third="${person.third_name}"
                                         data-last="${person.last_name}"
                                         data-birth="${person.birth_date || ''}">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong class="text-primary">${person.identity_number}</strong>
                                                <span class="text-muted mx-2">-</span>
                                                <span>${fullName}</span>
                                            </div>
                                            <span class="badge bg-success">السجل المدني</span>
                                        </div>
                                    </div>
                                `).show();
                            } else {
                                resultsDiv.html('<div class="p-2 text-center text-muted"><i class="bi bi-x-circle me-1"></i>لم يتم العثور على نتائج</div>').show();
                            }
                        },
                        error: function() {
                            resultsDiv.html('<div class="p-2 text-center text-danger"><i class="bi bi-exclamation-triangle me-1"></i>حدث خطأ أثناء البحث</div>').show();
                        }
                    });
                }, 300);
            });

            // اختيار نتيجة من البحث
            $(document).on('click', '.guardian-result', function() {
                const identity = $(this).data('identity');
                const firstName = $(this).data('first');
                const secondName = $(this).data('second');
                const thirdName = $(this).data('third');
                const lastName = $(this).data('last');
                const birthDate = $(this).data('birth');

                // ملء رقم الهوية
                $('#guardian_identity_number').val(identity);

                // ملء حقول الاسم الرباعي للمعيل
                $('#guardian_first_name').val(firstName || '');
                $('#guardian_father_name').val(secondName || '');
                $('#guardian_grandfather_name').val(thirdName || '');
                $('#guardian_family_name').val(lastName || '');

                // تحديث الحقل المخفي بالاسم الكامل
                const fullName = [firstName, secondName, thirdName, lastName].filter(n => n).join(' ');
                $('#guardian_name').val(fullName);

                // ملء تاريخ ميلاد المعيل
                if (birthDate) {
                    $('#guardian_birth_date').val(birthDate);
                }

                $('#guardian_search_results').hide().html('');
            });

            // إخفاء النتائج عند النقر خارجها
            $(document).on('click', function(e) {
                if (!$(e.target).closest('#guardian_identity_number, #guardian_search_results').length) {
                    $('#guardian_search_results').hide();
                }
            });

            // ============================================
            // وظيفة لجلب وعرض البيانات البنكية الموجودة باستخدام رقم الملف مباشرة
            // ============================================
            function loadExistingBankAccountsByFileId(fileId) {
                if (!fileId) {
                    $('#existingBankAccountsSection').addClass('d-none');
                    $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                    return;
                }

                $.ajax({
                    url: '/admin/records-management/get-bank-accounts-by-file-id',
                    type: 'GET',
                    data: { file_id: fileId },
                    success: function(response) {
                        if (response.success && response.accounts && response.accounts.length > 0) {
                            // إخفاء قسم العرض للقراءة فقط
                            $('#existingBankAccountsSection').addClass('d-none');

                            // عرض الحسابات بشكل قابل للتعديل
                            sponsoredBankAccountCount = 0;
                            $('#sponsoredBankAccountsContainer').html('').removeClass('d-none');

                            response.accounts.forEach((account, index) => {
                                const bankData = {
                                    id: account.id,
                                    bank_name: account.bank_name,
                                    re_guardian_name: account.re_guardian_name,
                                    person_owner_identity_number: account.person_owner_identity_number,
                                    re_phone_number: account.re_phone_number,
                                    iban_usd: account.iban_usd,
                                    iban_shekel: account.iban_shekel,
                                    check_account: account.check_account,
                                    guardian_file_id: response.guardian_file_id
                                };

                                $('#sponsoredBankAccountsContainer').append(
                                    createSponsoredBankAccountForm(sponsoredBankAccountCount, bankData)
                                );
                                sponsoredBankAccountCount++;
                            });

                            updateRemoveSponsoredBankButtons();

                            // تحديث حالة زر الإضافة
                            if (sponsoredBankAccountCount >= maxSponsoredBankAccounts) {
                                $('#addSponsoredBankAccount').prop('disabled', true);
                            } else {
                                $('#addSponsoredBankAccount').prop('disabled', false);
                            }
                        } else {
                            $('#existingBankAccountsSection').addClass('d-none');
                            $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                        }
                    },
                    error: function(xhr) {
                        console.error('Error loading bank accounts by file ID:', xhr);
                        $('#existingBankAccountsSection').addClass('d-none');
                        $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                    }
                });
            }

            // ============================================
            // وظيفة لجلب وعرض البيانات البنكية الموجودة باستخدام رقم الهوية
            // ============================================
            function loadExistingBankAccounts(identityNumber) {
                if (!identityNumber) {
                    $('#existingBankAccountsSection').addClass('d-none');
                    $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                    return;
                }

                $.ajax({
                    url: '/admin/records-management/get-bank-accounts',
                    type: 'GET',
                    data: { guardian_identity: identityNumber },
                    success: function(response) {
                        if (response.success && response.accounts && response.accounts.length > 0) {
                            // إخفاء قسم العرض للقراءة فقط
                            $('#existingBankAccountsSection').addClass('d-none');

                            // عرض الحسابات بشكل قابل للتعديل
                            sponsoredBankAccountCount = 0;
                            $('#sponsoredBankAccountsContainer').html('').removeClass('d-none');

                            response.accounts.forEach((account, index) => {
                                const bankData = {
                                    id: account.id,
                                    bank_name: account.bank_name,
                                    re_guardian_name: account.re_guardian_name,
                                    person_owner_identity_number: account.person_owner_identity_number,
                                    re_phone_number: account.re_phone_number,
                                    iban_usd: account.iban_usd,
                                    iban_shekel: account.iban_shekel,
                                    check_account: account.check_account,
                                    guardian_file_id: response.guardian_file_id
                                };

                                $('#sponsoredBankAccountsContainer').append(
                                    createSponsoredBankAccountForm(sponsoredBankAccountCount, bankData)
                                );
                                sponsoredBankAccountCount++;
                            });

                            updateRemoveSponsoredBankButtons();

                            // تحديث حالة زر الإضافة
                            if (sponsoredBankAccountCount >= maxSponsoredBankAccounts) {
                                $('#addSponsoredBankAccount').prop('disabled', true);
                            } else {
                                $('#addSponsoredBankAccount').prop('disabled', false);
                            }
                        } else {
                            $('#existingBankAccountsSection').addClass('d-none');
                            $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                        }
                    },
                    error: function(xhr) {
                        console.error('Error loading bank accounts:', xhr);
                        $('#existingBankAccountsSection').addClass('d-none');
                        $('#sponsoredBankAccountsContainer').html('').addClass('d-none');
                    }
                });
            }

            // ============================================
            // Search functionality
            // ============================================
            let searchInitialized = false;

            $(document).on('init.dt', function(e, settings) {
                if (settings.sTableId === 'sponsorships-table' && !searchInitialized) {
                    initSearch();
                }
            });

            setTimeout(function() {
                if (!searchInitialized && $.fn.DataTable.isDataTable('#sponsorships-table')) {
                    initSearch();
                }
            }, 1000);

            function initSearch() {
                try {
                    const table = $('#sponsorships-table').DataTable();
                    const searchInput = $('#kt_sponsorship_search');

                    // إزالة أي event handlers سابقة
                    searchInput.off('keyup input change');

                    // تفعيل البحث الفوري
                    searchInput.on('keyup input change', function() {
                        const searchValue = this.value;
                        console.log('🔍 Searching for:', searchValue);
                        table.search(searchValue).draw();
                    });

                    // مسح البحث عند الضغط على Escape
                    searchInput.on('keydown', function(e) {
                        if (e.key === 'Escape') {
                            $(this).val('');
                            table.search('').draw();
                        }
                    });

                    searchInitialized = true;
                    console.log(' Search engine activated successfully!');
                    console.log('🔍 You can now search for: names, IDs, files, etc.');
                } catch (error) {
                    console.error('❌ Error initializing search:', error);
                }
            }

            // ============================================
            // تغيير حالة الكفالة من الجدول مباشرة
            // ============================================
            $(document).on('change', '.change-sponsorship-status', function() {
                const select = $(this);
                const sponsorshipId = select.data('sponsorship-id');
                const newStatusId = select.val();
                const oldValue = select.data('old-value') || select.val();

                // حفظ القيمة القديمة
                select.data('old-value', newStatusId);

                $.ajax({
                    url: `/admin/sponsorships/${sponsorshipId}/update-status`,
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sponsorship_status_id: newStatusId
                    },
                    success: function(response) {
                        Swal.fire({
                            icon: 'success',
                            title: 'تم التحديث',
                            text: response.message || 'تم تحديث حالة الكفالة بنجاح',
                            timer: 2000,
                            showConfirmButton: false
                        });

                        // إعادة تحميل الجدول
                        if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                            $('#sponsorships-table').DataTable().ajax.reload(null, false);
                        }
                    },
                    error: function(xhr) {
                        // إرجاع القيمة القديمة
                        select.val(oldValue);
                        select.data('old-value', oldValue);

                        let errorMessage = 'حدث خطأ أثناء تحديث حالة الكفالة';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        }

                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ!',
                            text: errorMessage,
                            confirmButtonText: 'حسناً'
                        });
                    }
                });
            });

            // ============================================
            // تغيير حالة كفالات مؤسسة بالجملة
            // ============================================
            $('#bulk_sponsor_id, #bulk_status_id').select2({
                dir: 'rtl',
                width: '100%',
                dropdownParent: $('#bulkStatusModal')
            });

            function resetBulkStatusPreview() {
                $('#bulk_status_preview').addClass('d-none');
                $('#bulk_status_preview_text').text('');
                $('#bulk_status_preview_note').text('');
                $('#bulk_status_submit_btn').prop('disabled', true);
            }

            // النطاق الحالي: 'filtered' (المعروضون في الشاشة) أو 'sponsor' (مؤسسة محددة)
            function getBulkScope() {
                const target = $('#bulkScopeTabs .nav-link.active').data('bs-target');
                return target === '#bulk_scope_sponsor' ? 'sponsor' : 'filtered';
            }

            function getBulkScopeLabel() {
                return getBulkScope() === 'sponsor'
                    ? 'المؤسسة: <strong>' + $('#bulk_sponsor_id option:selected').text() + '</strong>'
                    : 'النطاق: <strong>المعروضون في الشاشة</strong>';
            }

            // بناء بيانات الطلب حسب النطاق المحدد
            function buildBulkRequest(preview) {
                const data = {
                    _token: '{{ csrf_token() }}',
                    url: getBulkScope() === 'sponsor'
                        ? '{{ route("admin.sponsorships.bulkUpdateStatus") }}'
                        : '{{ route("admin.sponsorships.bulkUpdateStatusFiltered") }}'
                };

                if (getBulkScope() === 'sponsor') {
                    data.sponsor_id = $('#bulk_sponsor_id').val();
                    data.sponsorship_status_id = $('#bulk_status_id').val();
                } else {
                    data.new_status_id = $('#bulk_status_id').val();
                    data.sponsor_id = $('#filter_sponsor').val() || '';
                    data.sponsorship_type_id = $('#filter_sponsorship_type').val() || '';
                    data.sponsorship_status_id = $('#filter_sponsorship_status').val() || [];
                }

                if (preview) {
                    data.preview = 1;
                }

                return data;
            }

            function loadBulkStatusPreview() {
                const requestData = buildBulkRequest(true);
                const url = requestData.url;
                delete requestData.url;

                const statusId = requestData.new_status_id || requestData.sponsorship_status_id;
                const missingSponsor = getBulkScope() === 'sponsor' && !requestData.sponsor_id;

                if (!statusId || missingSponsor) {
                    resetBulkStatusPreview();
                    return;
                }

                $('#bulk_status_preview').removeClass('d-none');
                $('#bulk_status_preview_text').text('جاري حساب السجلات المتأثرة...');
                $('#bulk_status_preview_note').text('');
                $('#bulk_status_submit_btn').prop('disabled', true);

                $.ajax({
                    url: url,
                    type: 'POST',
                    data: requestData,
                    success: function(response) {
                        if (!response.success) {
                            resetBulkStatusPreview();
                            return;
                        }

                        const statusName = $('#bulk_status_id option:selected').text();

                        $('#bulk_status_preview_text').html(
                            getBulkScopeLabel() + ' — الحالة الجديدة: <strong>' + statusName + '</strong>'
                        );

                        if (response.to_update > 0) {
                            $('#bulk_status_preview_note').html(
                                'سيتم تحديث <strong>' + response.to_update + '</strong> كفالة من أصل <strong>' +
                                response.total + '</strong> — و<strong>' + response.unchanged +
                                '</strong> سجل بدون تغيير.'
                            );
                            $('#bulk_status_submit_btn').prop('disabled', false);
                        } else {
                            $('#bulk_status_preview_note').html(
                                'جميع السجلات (<strong>' + response.total +
                                '</strong>) بالحالة المحددة بالفعل — لا يوجد ما يُحدَّث.'
                            );
                            $('#bulk_status_submit_btn').prop('disabled', true);
                        }
                    },
                    error: function() {
                        resetBulkStatusPreview();
                        $('#bulk_status_preview').removeClass('d-none');
                        $('#bulk_status_preview_text').text('تعذر حساب السجلات المتأثرة');
                    }
                });
            }

            $('#bulk_sponsor_id, #bulk_status_id').on('change', loadBulkStatusPreview);

            // عرض فلاتر الشاشة الحالية كشرائح داخل نطاق "المعروضون في الشاشة"
            function renderScreenFilterChips() {
                const filters = [
                    { label: 'المؤسسة', el: '#filter_sponsor', all: 'جميع المؤسسات' },
                    { label: 'نوع الكفالة', el: '#filter_sponsorship_type', all: 'جميع الأنواع' },
                    { label: 'الحالة', el: '#filter_sponsorship_status', all: 'جميع الحالات' }
                ];

                const chips = [];
                let activeCount = 0;

                filters.forEach(function(filter) {
                    const value = $(filter.el).val();
                    const hasValue = Array.isArray(value) ? value.length > 0 : Boolean(value);

                    if (hasValue) {
                        activeCount++;
                        const selectedTexts = $(filter.el).find('option:selected').map(function() {
                            return $(this).text();
                        }).get().join('، ');
                        chips.push('<span class="badge badge-light-primary fs-7">' + filter.label + ': ' +
                            selectedTexts + '</span>');
                    } else {
                        chips.push('<span class="badge badge-light-secondary fs-7">' + filter.label + ': ' +
                            filter.all + '</span>');
                    }
                });

                if (activeCount === 0) {
                    chips.push('<span class="badge badge-warning fs-7">جميع السجلات (بدون فلاتر)</span>');
                }

                $('#bulk_scope_filters').html(chips.join(''));
            }

            // تغيير النطاق (تبويب) → إعادة المعاينة
            $('#bulkScopeTabs .nav-link').on('shown.bs.tab', function() {
                resetBulkStatusPreview();

                if ($('#bulk_status_id').val()) {
                    loadBulkStatusPreview();
                }
            });

            $('#bulkStatusModal').on('show.bs.modal', function() {
                resetBulkStatusPreview();
                renderScreenFilterChips();

                // النطاق الافتراضي: المعروضون في الشاشة
                $('#bulkScopeTabs .nav-link').removeClass('active').attr('aria-selected', 'false');
                $('#bulk_scope_filtered_tab').addClass('active').attr('aria-selected', 'true');
                $('#bulkScopeContent .tab-pane').removeClass('show active');
                $('#bulk_scope_filtered').addClass('show active');

                // ملء تلقائي من فلتر "المؤسسات الكافلة" الحالي في الصفحة (لنطاق المؤسسة المحددة)
                const filterSponsor = $('#filter_sponsor').val();
                if (filterSponsor && $('#bulk_sponsor_id option[value="' + filterSponsor + '"]').length) {
                    $('#bulk_sponsor_id').val(filterSponsor).trigger('change.select2');
                }
            });

            $('#bulkStatusModal').on('hidden.bs.modal', function() {
                $('#bulkStatusForm')[0].reset();
                $('#bulk_sponsor_id, #bulk_status_id').val('').trigger('change.select2');
                resetBulkStatusPreview();
            });

            $('#bulkStatusForm').on('submit', function(e) {
                e.preventDefault();

                const requestData = buildBulkRequest(false);
                const url = requestData.url;
                delete requestData.url;

                const statusId = requestData.new_status_id || requestData.sponsorship_status_id;
                const missingSponsor = getBulkScope() === 'sponsor' && !requestData.sponsor_id;

                if (!statusId || missingSponsor) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'تنبيه',
                        text: 'يرجى اختيار المؤسسة الكافلة (إذا كان النطاق مؤسسة محددة) والحالة الجديدة'
                    });
                    return;
                }

                const statusName = $('#bulk_status_id option:selected').text();
                const previewNote = $('#bulk_status_preview_note').html() || '';

                Swal.fire({
                    title: 'تغيير حالة الكفالات',
                    html: getBulkScopeLabel() + '<br>الحالة الجديدة: <strong>' + statusName +
                        '</strong>.<br><br>' + previewNote,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'نعم، غيّر الحالة',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (!result.isConfirmed) {
                        return;
                    }

                    const $btn = $('#bulk_status_submit_btn');
                    const originalHtml = $btn.html();
                    $btn.prop('disabled', true).html(
                        '<span class="spinner-border spinner-border-sm align-middle me-2"></span> جاري التحديث...'
                    );

                    $.ajax({
                        url: url,
                        type: 'POST',
                        data: requestData,
                        success: function(response) {
                            $btn.html(originalHtml).prop('disabled', false);

                            if (response.success) {
                                const summary = response.summary || {};
                                $('#bulkStatusModal').modal('hide');

                                Swal.fire({
                                    icon: 'success',
                                    title: 'تم التحديث',
                                    html: response.message +
                                        '<br><br>السجلات المتأثرة: <strong>' + (summary.updated || 0) + '</strong>' +
                                        '<br>بدون تغيير: <strong>' + (summary.unchanged || 0) + '</strong>',
                                    timer: 3000,
                                    showConfirmButton: false
                                }).then(() => {
                                    // إزالة ظلّ Bootstrap المتبقي بعد إغلاق SweetAlert (تعارض backdrop)
                                    cleanupModalBackdrop();
                                });

                                if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                                    $('#sponsorships-table').DataTable().ajax.reload(null, false);
                                }
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'خطأ!',
                                    text: response.message || 'حدث خطأ أثناء تغيير الحالة'
                                });
                            }
                        },
                        error: function(xhr) {
                            $btn.html(originalHtml).prop('disabled', false);

                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ!',
                                text: (xhr.responseJSON && xhr.responseJSON.message) ||
                                    'حدث خطأ أثناء تغيير الحالة'
                            });
                        }
                    });
                });
            });

            // Initialize Select2 for multiple sponsors
            $('#sponsor_ids').select2({
                placeholder: 'اختر المؤسسات الكافلة',
                allowClear: true,
                dir: 'rtl',
                dropdownParent: $('#sponsorshipModal')
            });

            // ============================================
            // 🆕 توليد رقم الملف الداخلي عند فتح المودال
            // ============================================
            $('#sponsorshipModal').on('show.bs.modal', function (e) {
                // التحقق من أنه ليس تعديل (في حالة التعديل، الرقم موجود مسبقاً)
                const isEdit = $('#sponsorship_id').val() !== '';

                if (!isEdit) {
                    // توليد رقم ملف جديد
                    generateNewFileNumber();
                }
            });

            // دالة توليد رقم الملف
            function generateNewFileNumber() {
                $('#internal_file_number').val('جاري التوليد...').prop('readonly', true);

                $.ajax({
                    url: '/api/files/generate-record-number',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        table: 'sponsorships',
                        column: 'internal_file_number'
                    },
                    success: function(response) {
                        if (response.success && response.record_number) {
                            $('#internal_file_number').val(response.record_number);
                            console.log(' تم توليد رقم الملف:', response.record_number);
                        } else {
                            // محاولة بديلة باستخدام timestamp
                            const fallbackNumber = 'SP' + Date.now().toString().slice(-8);
                            $('#internal_file_number').val(fallbackNumber);
                            console.warn(' استخدام رقم بديل:', fallbackNumber);
                        }
                    },
                    error: function(xhr) {
                        console.error('❌ خطأ في توليد رقم الملف:', xhr);
                        // رقم بديل في حالة الخطأ
                        const fallbackNumber = 'SP' + Date.now().toString().slice(-8);
                        $('#internal_file_number').val(fallbackNumber);
                    },
                    complete: function() {
                        $('#internal_file_number').prop('readonly', true);
                    }
                });
            }

            // Reset form when modal is hidden
            $('#sponsorshipModal').on('hidden.bs.modal', function () {
                $('#sponsorshipForm')[0].reset();
                $('#sponsor_ids').val(null).trigger('change');
                $('#sponsorship_id').val('');
                $('#form_method').val('POST');
                $('#modalTitle').text('إضافة كفالة جديدة');
            });

            // Submit Form
            $('#sponsorshipForm').on('submit', function(e) {
                e.preventDefault();

                const sponsorshipId = $('#sponsorship_id').val();
                const method = $('#form_method').val();
                let url = '/admin/sponsorships';

                if (method === 'PUT') {
                    url = `/admin/sponsorships/${sponsorshipId}`;
                }

                const formData = $(this).serialize();
                const submitBtn = $('#submitBtn');

                submitBtn.attr('data-kt-indicator', 'on');
                submitBtn.prop('disabled', true);

                $.ajax({
                    url: url,
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        $('#sponsorshipModal').modal('hide');

                        // تنظيف modal backdrop بعد إغلاق المودال
                        cleanupModalBackdrop();

                        // 🔍 التحقق من وجود تحذيرات حسابات بنكية مكررة
                        let message = response.message;
                        let icon = 'success';

                        if (response.info && response.info.bank_duplicates && response.info.bank_duplicates.length > 0) {
                            icon = 'warning';
                            message += '\n\n تم تجاهل الحسابات البنكية المكررة التالية:\n\n';
                            response.info.bank_duplicates.forEach(function(dup) {
                                message += `${dup.index}. ${dup.message}\n\n`;
                            });
                        }

                        Swal.fire({
                            icon: icon,
                            title: icon === 'success' ? 'نجح!' : 'نجح مع تحذيرات',
                            html: message.replace(/\n/g, '<br>'),
                            timer: icon === 'success' ? 2000 : null,
                            showConfirmButton: true,
                            confirmButtonText: 'حسناً'
                        }).then(function() {
                            // تنظيف modal backdrop مرة أخرى بعد إغلاق SweetAlert
                            cleanupModalBackdrop();
                        });

                        if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                            $('#sponsorships-table').DataTable().ajax.reload();
                        }
                    },
                    error: function(xhr) {
                        let errorMessage = 'حدث خطأ أثناء العملية';
                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            errorMessage = Object.values(xhr.responseJSON.errors).join('<br>');
                        } else if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        }

                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ!',
                            html: errorMessage,
                            confirmButtonText: 'حسناً'
                        });
                    },
                    complete: function() {
                        submitBtn.removeAttr('data-kt-indicator');
                        submitBtn.prop('disabled', false);
                    }
                });
            });

            // Edit Sponsorship
            $(document).on('click', '.edit-sponsorship', function() {
                const sponsorshipId = $(this).data('id');

                $.ajax({
                    url: `/admin/sponsorships/${sponsorshipId}/edit`,
                    type: 'GET',
                    success: function(response) {
                        $('#modalTitle').text('تعديل الكفالة');
                        $('#sponsorship_id').val(response.id);
                        $('#form_method').val('PUT');

                        // تعيين المؤسسات الكافلة المتعددة
                        if (response.sponsor_ids && response.sponsor_ids.length > 0) {
                            $('#sponsor_ids').val(response.sponsor_ids).trigger('change');
                        } else {
                            $('#sponsor_ids').val(null).trigger('change');
                        }

                        $('#sponsoring_organization').val(response.sponsoring_organization);
                        $('#internal_file_number').val(response.internal_file_number);
                        $('#external_file_number').val(response.external_file_number);
                        $('#identity_number').val(response.identity_number);

                        // ملء حقول الاسم الرباعي من الاسم الكامل
                        const fullName = response.orphan_name || '';
                        const nameParts = fullName.split(' ').filter(n => n);
                        $('#orphan_first_name').val(nameParts[0] || '');
                        $('#orphan_father_name').val(nameParts[1] || '');
                        $('#orphan_grandfather_name').val(nameParts[2] || '');
                        $('#orphan_family_name').val(nameParts.slice(3).join(' ') || '');
                        $('#orphan_name').val(fullName);

                        // ملء نوع الشخص
                        $('#person_type').val(response.person_type || '');

                        $('#sponsored_birth_date').val(response.sponsored_birth_date || '');

                        // ملء حقول الاسم الرباعي للمعيل
                        const guardianFullName = response.guardian_name || '';
                        const guardianNameParts = guardianFullName.split(' ').filter(n => n);
                        $('#guardian_first_name').val(guardianNameParts[0] || '');
                        $('#guardian_father_name').val(guardianNameParts[1] || '');
                        $('#guardian_grandfather_name').val(guardianNameParts[2] || '');
                        $('#guardian_family_name').val(guardianNameParts.slice(3).join(' ') || '');
                        $('#guardian_name').val(guardianFullName);

                        $('#guardian_identity_number').val(response.guardian_identity_number);

                        // ملء تاريخ ميلاد المعيل
                        $('#guardian_birth_date').val(response.guardian_birth_date || '');

                        // 📞 تحميل أرقام هواتف المعيل
                        $('#guardian_phone').val(response.guardian_phone || '-');
                        $('#guardian_alt_phone').val(response.guardian_alt_phone || '-');

                        $('#sponsorship_duration_months').val(response.sponsorship_duration_months);

                        // 📅 تحميل التواريخ بصيغة صحيحة لحقول input[type="date"]
                        console.log('📅 تواريخ الكفالة:', {
                            start: response.sponsorship_start_date,
                            end: response.sponsorship_end_date
                        });
                        $('#sponsorship_start_date').val(response.sponsorship_start_date || '');
                        $('#sponsorship_end_date').val(response.sponsorship_end_date || '');

                        $('#sponsorship_type_id').val(response.sponsorship_type_id);
                        $('#sponsorship_status_id').val(response.sponsorship_status_id);
                        $('#notes').val(response.notes);

                        // 🆕 تحميل البيانات البنكية الموجودة للمعيل
                        // استخدام guardian_file_id (رقم الملف) الذي يتم جلبه من الخادم
                        const fileIdToLoad = response.guardian_file_id || response.relation_id_number || response.internal_file_number;
                        if (fileIdToLoad) {
                            console.log('🏦 تحميل الحسابات البنكية لرقم الملف:', fileIdToLoad);
                            loadExistingBankAccountsByFileId(fileIdToLoad);
                        } else {
                            // fallback: استخدام الطريقة القديمة
                            const identityToLoad = response.guardian_identity_number || response.identity_number;
                            if (identityToLoad) {
                                console.log('🏦 تحميل الحسابات البنكية للهوية:', identityToLoad);
                                loadExistingBankAccounts(identityToLoad);
                            }
                        }

                        $('#sponsorshipModal').modal('show');
                    },
                    error: function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ!',
                            text: 'حدث خطأ أثناء تحميل البيانات',
                            confirmButtonText: 'حسناً'
                        });
                    }
                });
            });

            // Delete Sponsorship
            $(document).on('click', '.delete-sponsorship', function() {
                const sponsorshipId = $(this).data('id');

                Swal.fire({
                    title: 'هل أنت متأكد؟',
                    text: "لن تتمكن من التراجع عن هذا!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'نعم، احذف!',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: `/admin/sponsorships/${sponsorshipId}`,
                            type: 'DELETE',
                            data: {
                                _token: '{{ csrf_token() }}'
                            },
                            success: function(response) {
                                Swal.fire('تم الحذف!', response.message, 'success');
                                $('#sponsorships-table').DataTable().ajax.reload();
                            },
                            error: function() {
                                Swal.fire('خطأ!', 'حدث خطأ أثناء الحذف', 'error');
                            }
                        });
                    }
                });
            });

            // إضافة المكفول إلى قائمة الوفيات: الصف يُرسل هويته للمساس في شاشة الوفيات نفسه
            $(document).on('click', '.add-death-sponsorship', function() {
                const btn = $(this);
                const identity = String(btn.data('identity') || '').trim();
                const name = String(btn.data('name') || '').trim();

                if (!identity) {
                    return;
                }

                const safeName = $('<div>').text(name || identity).html();

                Swal.fire({
                    title: 'إضافة إلى قائمة الوفيات؟',
                    html: '<strong>' + safeName + '</strong><br>يُسجَّل «متوفى» في قائمة الوفيات، ثم تُوسم هويته في السجل المدني أو يُنشأ لها سجل متوفى إن لم يكن لها سجل.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'نعم، سجّل الوفاة',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (!result.isConfirmed) {
                        return;
                    }

                    btn.prop('disabled', true);

                    $.ajax({
                        url: '{{ route("civil-registry.deaths.store") }}',
                        type: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        data: {
                            _token: '{{ csrf_token() }}',
                            identity_number: identity,
                            name: name,
                            status: @json(\App\Models\DeathRecord::STATUS_DEAD)
                        },
                        success: function(response) {
                            Swal.fire(
                                response.success ? 'تم' : 'لم تُنفَّذ الكتابة',
                                response.message,
                                response.success ? 'success' : 'warning'
                            );
                            $('#sponsorships-table').DataTable().ajax.reload(null, false);
                        },
                        error: function(xhr) {
                            let message = 'تعذّر الحفظ، أعد المحاولة.';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                message = xhr.responseJSON.message;
                            } else if (xhr.status === 403) {
                                message = 'لا صلاحية «إضافة مواطن» لهذا الحساب.';
                            }
                            Swal.fire('خطأ', message, 'error');
                        },
                        complete: function() {
                            btn.prop('disabled', false);
                        }
                    });
                });
            });

            // تصدير مرفقات المكفول إلى Google Drive بنفس مسار التصدير الجماعي
            $(document).on('click', '.export-attachments-drive', function() {
                const btn = $(this);
                const sponsorshipId = btn.data('id');
                const name = String(btn.data('name') || '').trim();

                const safeName = $('<div>').text(name || String(sponsorshipId)).html();

                Swal.fire({
                    title: 'تصدير المرفقات إلى Google Drive؟',
                    html: '<strong>' + safeName + '</strong><br>تُرفع مرفقات المكفول إلى مجلده في الدرايف بنفس مسار التصدير.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'نعم، صدّر المرفقات',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (!result.isConfirmed) {
                        return;
                    }

                    btn.prop('disabled', true);

                    $.ajax({
                        url: `/admin/sponsorships/${sponsorshipId}/export-attachments-drive`,
                        type: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        data: {
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            Swal.fire(
                                response.success ? 'تم' : 'لم تُنفَّذ العملية',
                                response.message,
                                response.success ? 'success' : 'warning'
                            );
                        },
                        error: function(xhr) {
                            let message = 'تعذّر التصدير، أعد المحاولة.';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                message = xhr.responseJSON.message;
                            } else if (xhr.status === 403) {
                                message = 'لا صلاحية لهذا الحساب.';
                            }
                            Swal.fire('خطأ', message, 'error');
                        },
                        complete: function() {
                            btn.prop('disabled', false);
                        }
                    });
                });
            });

            // Regenerate File Number
            $(document).on('click', '.regenerate-file-number', function() {
                const btn = $(this);
                const sponsorshipId = btn.data('id');
                const currentNumber = btn.data('current');

                Swal.fire({
                    title: 'إعادة توليد رقم الملف الداخلي',
                    html: `الرقم الحالي: <strong>${currentNumber}</strong><br>سيتم توليد رقم جديد فريد`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'نعم، أعد التوليد',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (result.isConfirmed) {
                        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

                        $.ajax({
                            url: `/admin/sponsorships/${sponsorshipId}/regenerate-file-number`,
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}'
                            },
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'تم إعادة التوليد',
                                        html: response.message,
                                        timer: 3000,
                                        showConfirmButton: false
                                    });
                                    $('#sponsorships-table').DataTable().ajax.reload(null, false);
                                } else {
                                    Swal.fire('خطأ!', response.message || 'حدث خطأ', 'error');
                                }
                            },
                            error: function(xhr) {
                                let errorMessage = 'حدث خطأ أثناء إعادة توليد رقم الملف';
                                if (xhr.responseJSON && xhr.responseJSON.message) {
                                    errorMessage = xhr.responseJSON.message;
                                }
                                Swal.fire('خطأ!', errorMessage, 'error');
                            },
                            complete: function() {
                                btn.prop('disabled', false).html('<i class="ki-duotone ki-refresh fs-4"><span class="path1"></span><span class="path2"></span></i>');
                            }
                        });
                    }
                });
            });

            // View Sponsorship
            $(document).on('click', '.view-sponsorship', function() {
                const sponsorshipId = $(this).data('id');

                $('#viewSponsorshipModal').modal('show');
                $('#viewSponsorshipContent').html('<div class="text-center py-10"><span class="spinner-border spinner-border-lg text-primary"></span></div>');

                $.ajax({
                    url: `/admin/sponsorships/${sponsorshipId}/edit`,
                    type: 'GET',
                    success: function(data) {
                        let html = `
                            <div class="mb-10">
                                <h3 class="fw-bold text-gray-900 mb-5">معلومات الكافل</h3>
                                <div class="separator separator-dashed mb-7"></div>
                                <div class="row g-5">
                                    <div class="col-md-12">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">المؤسسات الكافلة</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsors && data.sponsors.length > 0 ? data.sponsors.map(s => s.sponsor_name).join(', ') : (data.sponsor?.sponsor_name || data.sponsoring_organization || '-')}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">إسم المؤسسة</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsoring_organization || '-'}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-10">
                                <h3 class="fw-bold text-gray-900 mb-5">معلومات المكفول</h3>
                                <div class="separator separator-dashed mb-7"></div>
                                <div class="row g-5">
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم الملف الداخلي</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.internal_file_number || '-'}</span>
                                    </div>
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم الملف الخارجي</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.external_file_number || '-'}</span>
                                    </div>
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم الهوية</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.identity_number || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">الإسم</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.orphan_name || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">إسم المعيل</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.guardian_name || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم هوية المعيل</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.guardian_identity_number || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم هاتف المعيل</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.guardian_phone || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">جوال بديل للمعيل</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.guardian_alt_phone || '-'}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-10">
                                <h3 class="fw-bold text-gray-900 mb-5">تفاصيل الكفالة</h3>
                                <div class="separator separator-dashed mb-7"></div>
                                <div class="row g-5">
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">مدة الكفالة</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsorship_duration_months ? data.sponsorship_duration_months + ' شهر' : '-'}</span>
                                    </div>
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">تاريخ البداية</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsorship_start_date || '-'}</span>
                                    </div>
                                    <div class="col-md-4">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">تاريخ النهاية</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsorship_end_date || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">نوع الكفالة</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.sponsorship_type?.description || '-'}</span>
                                    </div>
                                    <div class="col-md-6">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">حالة الكفالة</span>
                                        <span class="fw-bold text-gray-800 fs-6">
                                            ${data.sponsorship_status_id == 3 || (data.sponsorship_status?.description || '').includes('محدث')
                                                ? '<span class="status-indicator-dot"></span>'
                                                : ''}
                                            ${data.sponsorship_status_id == 5 || (data.sponsorship_status?.description || '').includes('ذهب') || (data.sponsorship_status?.description || '').includes('صرف')
                                                ? '<span class="status-check-mark">✓</span>'
                                                : ''}
                                            ${data.sponsorship_status?.description || '-'}
                                        </span>
                                    </div>
                                    <div class="col-md-12">
                                        <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">ملاحظات</span>
                                        <span class="fw-bold text-gray-800 fs-6">${data.notes || '-'}</span>
                                    </div>
                                </div>
                            </div>
                        `;

                        $('#viewSponsorshipContent').html(html);

                        // 🏦 عرض البيانات البنكية مباشرة من الاستجابة (تم جلبها مع بيانات الكفالة)
                        let bankHtml = `
                            <div class="mb-10">
                                <h3 class="fw-bold text-gray-900 mb-5">
                                    <i class="fas fa-university text-primary me-2"></i>المعلومات البنكية
                                </h3>
                                <div class="separator separator-dashed mb-7"></div>
                        `;

                        if (data.bank_accounts && data.bank_accounts.length > 0) {
                            data.bank_accounts.forEach((account, index) => {
                                const isApproved = account.check_account == 1;
                                const bankName = account.bank ? account.bank.description : '-';

                                bankHtml += `
                                    <div class="border rounded p-4 mb-4 bank-account-card" data-account-id="${account.id}" style="background-color: #f1faff; border: 2px solid #009ef7 !important;">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6 class="mb-0 text-primary fw-bold">
                                                <i class="fas fa-university me-2"></i>حساب بنكي رقم ${index + 1}
                                            </h6>
                                            <button type="button"
                                                    class="btn btn-sm approve-bank-account-btn ${isApproved ? 'btn-dark-green' : 'btn-outline-success'}"
                                                    data-account-id="${account.id}"
                                                    data-guardian-file-id="${data.guardian_file_id || ''}"
                                                    ${isApproved ? 'disabled' : ''}>
                                                <i class="fas ${isApproved ? 'fa-check-circle' : 'fa-check'} me-1"></i>
                                                ${isApproved ? 'حساب معتمد' : 'اعتماد الحساب'}
                                            </button>
                                        </div>
                                        <div class="row g-4">
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">اسم البنك</span>
                                                <span class="fw-bold text-gray-800 fs-6">${bankName}</span>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">اسم صاحب الحساب</span>
                                                <span class="fw-bold text-gray-800 fs-6">${account.re_guardian_name || '-'}</span>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم هوية صاحب الحساب</span>
                                                <span class="fw-bold text-gray-800 fs-6">${account.person_owner_identity_number || '-'}</span>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم هاتف صاحب الحساب</span>
                                                <span class="fw-bold text-gray-800 fs-6">${account.re_phone_number || '-'}</span>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم IBAN بالدولار</span>
                                                <span class="fw-bold text-gray-800 fs-6">${account.iban_usd || '-'}</span>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="fw-semibold text-gray-600 fs-7 d-block mb-1">رقم IBAN بالشيكل</span>
                                                <span class="fw-bold text-gray-800 fs-6">${account.iban_shekel || '-'}</span>
                                            </div>
                                        </div>
                                    </div>
                                `;
                            });
                        } else {
                            bankHtml += `
                                <div class="alert alert-warning d-flex align-items-center">
                                    <i class="fas fa-exclamation-triangle fs-2 me-3"></i>
                                    <span class="fw-semibold">لا توجد بيانات بنكية مسجلة لهذا الشخص</span>
                                </div>
                            `;
                        }

                        bankHtml += `</div>`;
                        $('#viewSponsorshipContent').append(bankHtml);
                    },
                    error: function() {
                        $('#viewSponsorshipContent').html('<div class="alert alert-danger">حدث خطأ في تحميل البيانات</div>');
                    }
                });
            });

            // ============================================
            // تصدير Excel مع الفلاتر
            // ============================================

            // ✅ تصدير كامل البيانات - بناءً على الأعمدة المرئية
            $('#export_excel_full_btn').click(function() {
                exportExcel('full');
            });

            // تصدير بيانات تسجيل الدخول
            $('#export_excel_login_btn').click(function() {
                exportExcel('login');
            });

            // دالة التصدير الموحدة
            function exportExcel(type) {
                console.log('📊 بدء التصدير - النوع:', type);

                // جمع الفلاتر الحالية
                const sponsorFilter = $('#filter_sponsor').val();
                const typeFilter = $('#filter_sponsorship_type').val();
                const statusFilter = $('#filter_sponsorship_status').val();

                // ✅ جمع الأعمدة المرئية من DataTable (من زر التحكم بالأعمدة)
                const visibleColumns = [];
                if (type === 'full' && $.fn.DataTable.isDataTable('#sponsorships-table')) {
                    const table = $('#sponsorships-table').DataTable();
                    const columns = table.settings()[0].aoColumns;

                    console.log('📋 جميع الأعمدة:', columns.length);

                    columns.forEach(function(column, index) {
                        // تحقق من أن العمود مرئي وله اسم data
                        if (column.bVisible && column.data) {
                            // استثناء أعمدة الإجراءات والأعمدة التي لا يجب تصديرها
                            if (column.data !== 'actions' &&
                                column.data !== 'sponsorship_status_dropdown' &&
                                column.data !== 'bank_account_numbers') {
                                visibleColumns.push(column.data);
                                console.log('✅ عمود مرئي:', column.data, '| العنوان:', column.sTitle);
                            }
                        } else if (column.data) {
                            console.log('❌ عمود مخفي:', column.data);
                        }
                    });

                    console.log('📊 إجمالي الأعمدة المرئية للتصدير:', visibleColumns.length);
                    console.log('📋 قائمة الأعمدة:', visibleColumns);
                }

                // بناء الـ URL
                let exportUrl = '{{ route("admin.sponsorships.export") }}';
                const params = [];

                // إضافة نوع التصدير
                params.push('export_type=' + type);

                if (sponsorFilter) params.push('sponsor_id=' + encodeURIComponent(sponsorFilter));
                if (typeFilter) params.push('sponsorship_type_id=' + encodeURIComponent(typeFilter));
                (statusFilter || []).forEach(function(statusId) {
                    params.push('sponsorship_status_id[]=' + encodeURIComponent(statusId));
                });

                // إضافة البحث من DataTable
                const searchValue = $('#sponsorships-table_filter input').val();
                if (searchValue) params.push('search=' + encodeURIComponent(searchValue));

                // ✅ إضافة الأعمدة المرئية للتصدير الكامل
                if (type === 'full' && visibleColumns.length > 0) {
                    visibleColumns.forEach(function(col) {
                        params.push('visible_columns[]=' + encodeURIComponent(col));
                    });
                }

                const queryString = params.length > 0 ? '?' + params.join('&') : '';

                // عرض رسالة تحميل
                const title = type === 'login' ? 'جاري تصدير بيانات تسجيل الدخول...' : 'جاري التصدير...';
                Swal.fire({
                    title: title,
                    html: 'يرجى الانتظار حتى يتم تجهيز الملف',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                // فتح الرابط للتحميل
                window.location.href = exportUrl + queryString;

                // إغلاق رسالة التحميل بعد ثانيتين
                setTimeout(function() {
                    Swal.close();
                    Swal.fire({
                        icon: 'success',
                        title: 'تم التصدير بنجاح',
                        text: 'تم تحميل الملف إلى جهازك',
                        timer: 2000,
                        showConfirmButton: false
                    });
                }, 2000);
            }

            // ============================================
            // رفع ملف Excel واستيراد البيانات
            // ============================================

            // دالة مساعدة لتنظيف modal backdrop
            function cleanupModalBackdrop() {
                $('.modal-backdrop').remove();
                $('body').removeClass('modal-open');
                $('body').css('padding-right', '');
                $('body').css('overflow', '');
            }

            // فحص الملف قبل الاستيراد
            // ============================================
            $('#import_sponsor_id, #import_sponsorship_type_id, #import_sponsorship_status_id').select2({
                dir: 'rtl',
                width: '100%',
                dropdownParent: $('#importExcelModal')
            });

            let sponsorshipImportId = null;
            let sponsorshipImportRequestId = null;
            let sponsorshipImportResult = null;
            let sponsorshipImportTimer = null;
            let sponsorshipImportPending = false;
            let sponsorshipImportNotified = false;

            function showSponsorshipImportResult(response) {
                const summary = response.summary;
                const lines = [
                    'إجمالي الصفوف: ' + summary.total,
                    'كفالات جديدة: ' + summary.success,
                    'كفالات مرتبطة بملفات: ' + (summary.linked || 0),
                    'كفالات بدون ربط: ' + (summary.unlinked || 0),
                    'كفالات موجودة مسبقًا: ' + (summary.skipped || 0),
                    'كفالات تم تحديث حالتها: ' + (summary.status_updated || 0),
                    'حسابات بنكية مضافة للكفالات الموجودة: ' + (summary.bank_accounts_added_for_skipped || 0),
                    'أسماء تم تحديثها: ' + (summary.names_updated || 0),
                    'أسماء لم تُحدّث لعدم وجود الفرد: ' + (summary.names_skipped || 0),
                    'أخطاء تحديث الأسماء: ' + (summary.name_errors || 0),
                    'الأخطاء: ' + summary.errors,
                ];
                if (response.errors?.length) {
                    lines.push(...response.errors);
                }
                Swal.fire({
                    icon: summary.errors > 0 ? 'warning' : 'success',
                    title: 'اكتملت عملية الاستيراد',
                    text: lines.join('\n'),
                    customClass: { htmlContainer: 'text-start sponsorship-import-summary' },
                    width: '650px',
                }).then(cleanupModalBackdrop);
            }

            function pollSponsorshipImport(notify = false) {
                clearTimeout(sponsorshipImportTimer);
                $.ajax({
                    url: '{{ route("admin.sponsorships.import-status") }}',
                    data: sponsorshipImportId ? { import_id: sponsorshipImportId } : {},
                    success: function(response) {
                        const status = response.status;
                        if (!status) {
                            return;
                        }
                        sponsorshipImportId = status.import_id;
                        sponsorshipImportPending = ['queued', 'running'].includes(status.stage);
                        $('#sponsorship_background_import').prop('hidden', false);
                        const processed = Number(status.processed || 0);
                        const total = Number(status.total || 0);
                        const messages = {
                            queued: 'بانتظار الوركر', running: 'جارٍ الاستيراد: ' + processed + ' / ' + total + ' صف',
                            completed: 'اكتملت عملية الاستيراد', failed: status.message || 'فشل الاستيراد',
                        };
                        $('#sponsorship_background_status, #import_status_text').text(messages[status.stage]);
                        $('#import_progress_container').show();
                        const percent = status.stage === 'completed' ? 100 : (total > 0 ? Math.min(98, Math.round(processed / total * 100)) : 0);
                        $('#import_progress_bar').css('width', percent + '%').attr('aria-valuenow', percent);
                        $('#import_progress_text').text(percent + '%');
                        $('#check_file_btn, #import_submit_btn, #check_bulk_identities_btn, #submit_bulk_identities_btn').prop('disabled', sponsorshipImportPending);
                        $('#importExcelForm input, #importExcelForm select, #bulkAddIdentitiesForm input, #bulkAddIdentitiesForm select, #bulkAddIdentitiesForm textarea').prop('disabled', sponsorshipImportPending);
                        if (sponsorshipImportPending) {
                            sponsorshipImportTimer = setTimeout(() => pollSponsorshipImport(notify), 3000);
                            return;
                        }
                        if (status.stage === 'completed') {
                            sponsorshipImportResult = status.result;
                            $('#sponsorship_import_result').prop('hidden', false);
                            const reportUrl = '{{ route("admin.sponsorships.import-report") }}?import_id=' + encodeURIComponent(status.import_id);
                            $('#sponsorship_import_report').attr('href', reportUrl).prop('hidden', false);
                            if (!sponsorshipImportNotified) {
                                sponsorshipImportNotified = true;
                                if ($.fn.DataTable.isDataTable('#sponsorships-table')) {
                                    $('#sponsorships-table').DataTable().ajax.reload();
                                }
                                if (notify) {
                                    $('#importExcelModal, #bulkAddIdentitiesModal').modal('hide');
                                    showSponsorshipImportResult(status.result);
                                }
                            }
                        } else if (status.stage === 'failed' && notify && !sponsorshipImportNotified) {
                            sponsorshipImportNotified = true;
                            Swal.fire({ icon: 'error', title: 'فشل الاستيراد', text: status.message }).then(cleanupModalBackdrop);
                        }
                    },
                    error: function(xhr) {
                        if ([401, 403, 404, 422].includes(xhr.status)) {
                            $('#sponsorship_background_import').prop('hidden', false);
                            $('#sponsorship_background_status').text('تعذرت متابعة العملية. أعد فتح الصفحة بعد التحقق من تسجيل الدخول.');
                            return;
                        }
                        $('#sponsorship_background_status').text('تعذر الاتصال؛ ستُستأنف متابعة العملية تلقائيًا.');
                        sponsorshipImportTimer = setTimeout(() => pollSponsorshipImport(notify), 5000);
                    },
                });
            }

            $('#sponsorship_import_result').on('click', function() {
                if (!sponsorshipImportResult) {
                    return;
                }
                showSponsorshipImportResult(sponsorshipImportResult);
                const viewedImportId = sponsorshipImportId;
                clearTimeout(sponsorshipImportTimer);
                sponsorshipImportPending = false;
                sponsorshipImportId = null;
                sponsorshipImportResult = null;
                $('#sponsorship_background_import').prop('hidden', true);
                $.ajax({
                    type: 'POST',
                    url: '{{ route("admin.sponsorships.import-status.dismiss") }}',
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                    data: Object.assign({_token: '{{ csrf_token() }}'}, viewedImportId ? {import_id: viewedImportId} : {}),
                });
            });
            pollSponsorshipImport();

            $('#importExcelForm').on('change', 'input, select', function() {
                if (!sponsorshipImportPending) {
                    $('#import_submit_btn').hide();
                    $('#import_name_changes, #import_data_resolution').prop('hidden', true);
                }
            });

            $('#importExcelForm').on('submit', function(e) {
                e.preventDefault();
                if (sponsorshipImportPending) {
                    return;
                }
                sponsorshipImportId = null;
                sponsorshipImportNotified = false;
                sponsorshipImportResult = null;
                $('#sponsorship_import_result, #sponsorship_import_report').prop('hidden', true);
                $('#import_name_changes, #import_data_resolution').prop('hidden', true);

                // التحقق من الحقول المطلوبة
                if (!$('#import_sponsor_id').val() || !$('#import_sponsorship_type_id').val() ||
                    !$('#import_sponsorship_status_id').val() || !$('#excel_file').val()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'تنبيه',
                        text: 'يرجى ملء جميع الحقول المطلوبة'
                    });
                    return;
                }

                // حفظ الملف للاستخدام في الاستيراد لاحقاً (تجنب الرفع المكرر)
                const excelFileInput = document.getElementById('excel_file');
                if (excelFileInput && excelFileInput.files.length > 0) {
                    window._cachedExcelFile = excelFileInput.files[0];
                }

                const formData = new FormData(this);
                formData.append('check_only', '1'); // فحص فقط
                $('#importExcelForm input, #importExcelForm select').prop('disabled', true);

                // إظهار شريط التقدم
                $('#import_progress_container').show();
                $('#validation_results_container').hide();
                $('#import_progress_bar').css('width', '0%');
                $('#import_progress_text').text('0%');
                $('#import_status_text').text('جاري تحميل الملف...');
                $('#check_file_btn').prop('disabled', true);
                $('#import_submit_btn').hide();

                // 🔥 نظام تقدم واقعي متعدد المراحل
                let currentProgress = 0;
                let progressInterval = null;
                let uploadComplete = false;

                function updateProgress(progress, statusText) {
                    currentProgress = progress;
                    $('#import_progress_bar').css('width', progress + '%');
                    $('#import_progress_text').text(progress + '%');
                    if (statusText) {
                        $('#import_status_text').text(statusText);
                    }
                }

                $.ajax({
                    url: '{{ route("admin.sponsorships.import") }}',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        const xhr = new window.XMLHttpRequest();
                        xhr.upload.addEventListener('progress', function(e) {
                            if (e.lengthComputable) {
                                // رفع الملف: 0-100%
                                const uploadPercent = Math.round((e.loaded / e.total) * 90);
                                updateProgress(uploadPercent, 'جاري تحميل الملف...');

                                if (e.loaded === e.total && !uploadComplete) {
                                    uploadComplete = true;
                                    updateProgress(90, 'جاري معالجة البيانات...');
                                }
                            }
                        }, false);
                        return xhr;
                    },
                    success: function(response) {
                        $('#importExcelForm input, #importExcelForm select').prop('disabled', false);
                        console.log(' Response received:', response);
                        sponsorshipImportRequestId = response.import_id;
                        const nameChanges = response.validation?.name_changes || [];
                        const nameBody = $('#import_name_changes tbody').empty();
                        nameChanges.forEach(change => {
                            const row = $('<tr>');
                            [change.identity, change.old_name || '-', change.new_name,
                                change.member_found ? 'تحديث الكفالات والأفراد' : 'تجاهل الاسم: الفرد غير موجود'
                            ].forEach(value => row.append($('<td>').text(value)));
                            nameBody.append(row);
                        });
                        $('#import_name_changes').prop('hidden', nameChanges.length === 0);

                        const resolutions = response.validation?.data_resolution || [];
                        const diffBody = $('#import_data_resolution tbody').empty();
                        let diffCount = 0;
                        resolutions.forEach(item => {
                            (item.changes || []).forEach(change => {
                                diffCount++;
                                const tr = $('<tr>');
                                [
                                    item.row,
                                    item.identity_number,
                                    change.label || change.field,
                                    change.old || '-',
                                    change.new || '-',
                                    change.source === 'site' ? 'الموقع' : 'Excel',
                                ].forEach(val => tr.append($('<td>').text(val)));
                                diffBody.append(tr);
                            });
                        });
                        $('#import_data_resolution').prop('hidden', diffCount === 0);

                        // إكمال التقدم إلى 100%
                        updateProgress(100, 'اكتمل الفحص ✓');
                        $('#check_file_btn').prop('disabled', false);

                        setTimeout(() => {
                            if (!sponsorshipImportPending) {
                                $('#import_progress_container').hide();
                            }
                        }, 1000);

                        if (response.success) {
                            console.log(' Displaying validation results...');
                            displayValidationResults(response);
                        } else {
                            console.error('❌ Response success is false:', response);
                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ',
                                text: response.message || 'حدث خطأ أثناء فحص الملف'
                            });
                        }
                    },
                    error: function(xhr) {
                        $('#importExcelForm input, #importExcelForm select').prop('disabled', false);
                        console.error('❌ AJAX Error:', xhr);
                        console.error('Status:', xhr.status);
                        console.error('Response:', xhr.responseText);

                        $('#check_file_btn').prop('disabled', false);
                        $('#import_progress_container').hide();

                        let errorMessage = 'حدث خطأ أثناء فحص الملف';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        } else if (xhr.responseText) {
                            errorMessage = 'خطأ في الخادم: ' + xhr.responseText.substring(0, 200);
                        }

                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ',
                            html: errorMessage
                        }).then(() => {
                            cleanupModalBackdrop();
                        });
                    }
                });
            });

            // دوال مساعدة لعرض نوع الشخص
            function getPersonTypeLabel(type) {
                const types = {
                    'معيل': 'معيل',
                    'معيل اسره': 'معيل أسرة',
                    'معيل اسرة': 'معيل أسرة',
                    'معيل أسرة': 'معيل أسرة',
                    'معيل عائله': 'معيل عائلة',
                    'معيل عائلة': 'معيل عائلة',
                    'فرد عايله': 'فرد عائلة',
                    'فرد عائله': 'فرد عائلة',
                    'فرد عائلة': 'فرد عائلة',
                    'فرد اسره': 'فرد أسرة',
                    'فرد اسرة': 'فرد أسرة',
                    'فرد أسرة': 'فرد أسرة',
                    'فرد الع ائله': 'فرد عائلة',
                    'أب متوفي': 'أب متوفي',
                    'اب متوفي': 'أب متوفي',
                    'الاب المتوفي': 'أب متوفي',
                    'أم متوفيه': 'أم متوفية',
                    'ام متوفيه': 'أم متوفية',
                    'الام المتوفيه': 'أم متوفية',
                    'أم متوفية': 'أم متوفية',
                    'ام متوفية': 'أم متوفية',
                    'متوفى آخر': 'متوفى آخر',
                    'متوفي اخر': 'متوفى آخر',
                    'deceased_other': 'متوفى آخر'
                };
                return types[type] || type;
            }

            function getPersonTypeBadge(type) {
                if (type.includes('معيل')) {
                    return 'badge-primary';
                } else if (type.includes('فرد')) {
                    return 'badge-info';
                } else if (type.includes('متوفي') || type.includes('متوفى') || type.includes('متوفيه') || type.includes('متوفية') || type === 'deceased_other') {
                    return 'badge-secondary';
                }
                return 'badge-light';
            }

            function getTableNameInArabic(tableName) {
                const tables = {
                    'data': 'بيانات المعيلين',
                    're_people': 'أفراد الأسرة',
                    'dead_people (father)': 'المتوفين (أب)',
                    'dead_people (mother)': 'المتوفين (أم)',
                    'additional_deceased': 'المتوفين الإضافيين'
                };
                return tables[tableName] || tableName;
            }

            // 🔥 دوال Pagination للأشخاص المفقودين
            function renderMissingPersonsPage(page) {
                const data = window.missingPersonsData || [];
                const itemsPerPage = window.missingPersonsItemsPerPage || 20;
                const startIndex = (page - 1) * itemsPerPage;
                const endIndex = Math.min(startIndex + itemsPerPage, data.length);
                const totalPages = Math.ceil(data.length / itemsPerPage);

                const tbody = $('#missing_persons_tbody');
                tbody.empty();

                for (let i = startIndex; i < endIndex; i++) {
                    const person = data[i];
                    const typeLabel = getPersonTypeLabel(person.type);
                    const typeBadge = getPersonTypeBadge(person.type);

                    let phoneDisplay = '-';
                    let altPhoneDisplay = '-';
                    let phoneStatusBadge = '';

                    if (person.type === 'معيل') {
                        phoneDisplay = person.phone || '-';
                        altPhoneDisplay = person.alt_phone || '-';
                        if (person.phone_status) {
                            phoneStatusBadge = `<br><small class="text-muted">${person.phone_status}</small>`;
                        }
                    }

                    tbody.append(`
                        <tr>
                            <td class="text-center fw-bold">${i + 1}</td>
                            <td><span class="badge ${typeBadge}">${typeLabel}</span></td>
                            <td class="font-monospace">${person.identity || '-'}</td>
                            <td>${person.name || '-'}</td>
                            <td class="font-monospace">${phoneDisplay}${phoneStatusBadge}</td>
                            <td class="font-monospace">${altPhoneDisplay}</td>
                            <td><code class="text-primary">${getTableNameInArabic(person.target_table)}</code></td>
                            <td class="text-center"><span class="badge badge-light-primary">${person.row}</span></td>
                        </tr>
                    `);
                }

                // تحديث معلومات Pagination
                $('#pagination_info').html(`عرض ${startIndex + 1}-${endIndex} من ${data.length}`);
                $('#pagination_info_bottom').html(`صفحة ${page} من ${totalPages}`);
            }

            function renderPaginationControls(currentPage, totalPages) {
                const paginationHtml = buildPaginationHtml(currentPage, totalPages);
                $('#pagination_controls').html(paginationHtml);
                $('#pagination_controls_bottom').html(paginationHtml);

                // إضافة event listeners للأزرار
                $('.pagination-page-btn').off('click').on('click', function(e) {
                    e.preventDefault();
                    const page = parseInt($(this).data('page'));
                    if (page >= 1 && page <= totalPages) {
                        renderMissingPersonsPage(page);
                        renderPaginationControls(page, totalPages);
                    }
                });
            }

            function buildPaginationHtml(currentPage, totalPages) {
                if (totalPages <= 1) return '';

                let html = '';

                // زر الصفحة الأولى والسابقة
                html += `
                    <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                        <a class="page-link pagination-page-btn" href="#" data-page="1" title="الأولى">
                            <i class="bi bi-chevron-double-right"></i>
                        </a>
                    </li>
                    <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                        <a class="page-link pagination-page-btn" href="#" data-page="${currentPage - 1}" title="السابقة">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                `;

                // حساب نطاق الصفحات المعروضة
                let startPage = Math.max(1, currentPage - 2);
                let endPage = Math.min(totalPages, currentPage + 2);

                // ضبط النطاق إذا كنا في البداية أو النهاية
                if (currentPage <= 3) {
                    endPage = Math.min(5, totalPages);
                }
                if (currentPage >= totalPages - 2) {
                    startPage = Math.max(1, totalPages - 4);
                }

                // نقاط البداية
                if (startPage > 1) {
                    html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
                }

                // أرقام الصفحات
                for (let i = startPage; i <= endPage; i++) {
                    html += `
                        <li class="page-item ${i === currentPage ? 'active' : ''}">
                            <a class="page-link pagination-page-btn" href="#" data-page="${i}">${i}</a>
                        </li>
                    `;
                }

                // نقاط النهاية
                if (endPage < totalPages) {
                    html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
                }

                // زر الصفحة التالية والأخيرة
                html += `
                    <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                        <a class="page-link pagination-page-btn" href="#" data-page="${currentPage + 1}" title="التالية">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                        <a class="page-link pagination-page-btn" href="#" data-page="${totalPages}" title="الأخيرة">
                            <i class="bi bi-chevron-double-left"></i>
                        </a>
                    </li>
                `;

                return html;
            }

            // 🆕 نظام Pagination معمم لجميع الجداول
            window.paginatedTables = {};

            function initPaginatedTable(tableId, data, renderRowFn, options = {}) {
                const defaults = {
                    itemsPerPage: 20,
                    tbodyId: `${tableId}_tbody`,
                    paginationTopId: `${tableId}_pagination_top`,
                    paginationBottomId: `${tableId}_pagination_bottom`,
                    infoTopId: `${tableId}_info_top`,
                    infoBottomId: `${tableId}_info_bottom`,
                    perPageSelectId: `${tableId}_per_page`
                };

                const config = { ...defaults, ...options };

                window.paginatedTables[tableId] = {
                    data: data,
                    itemsPerPage: config.itemsPerPage,
                    currentPage: 1,
                    config: config,
                    renderRowFn: renderRowFn
                };

                renderTablePage(tableId, 1);

                // Event listener لتغيير عدد العناصر
                $(document).off('change', `#${config.perPageSelectId}`).on('change', `#${config.perPageSelectId}`, function() {
                    window.paginatedTables[tableId].itemsPerPage = parseInt($(this).val());
                    renderTablePage(tableId, 1);
                });
            }

            function renderTablePage(tableId, page) {
                const tableData = window.paginatedTables[tableId];
                if (!tableData) return;

                const { data, itemsPerPage, config, renderRowFn } = tableData;
                const startIndex = (page - 1) * itemsPerPage;
                const endIndex = Math.min(startIndex + itemsPerPage, data.length);
                const totalPages = Math.ceil(data.length / itemsPerPage);

                tableData.currentPage = page;

                const tbody = $(`#${config.tbodyId}`);
                tbody.empty();

                for (let i = startIndex; i < endIndex; i++) {
                    tbody.append(renderRowFn(data[i], i));
                }

                // تحديث معلومات Pagination
                $(`#${config.infoTopId}`).html(`عرض ${startIndex + 1}-${endIndex} من ${data.length}`);
                $(`#${config.infoBottomId}`).html(`صفحة ${page} من ${totalPages}`);

                // تحديث أزرار Pagination
                const paginationHtml = buildPaginationHtmlForTable(tableId, page, totalPages);
                $(`#${config.paginationTopId}`).html(paginationHtml);
                $(`#${config.paginationBottomId}`).html(paginationHtml);

                // Event listeners للأزرار
                $(`.${tableId}-page-btn`).off('click').on('click', function(e) {
                    e.preventDefault();
                    const newPage = parseInt($(this).data('page'));
                    if (newPage >= 1 && newPage <= totalPages) {
                        renderTablePage(tableId, newPage);
                    }
                });
            }

            function buildPaginationHtmlForTable(tableId, currentPage, totalPages) {
                if (totalPages <= 1) return '';

                let html = '';

                html += `
                    <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                        <a class="page-link ${tableId}-page-btn" href="#" data-page="1" title="الأولى">
                            <i class="bi bi-chevron-double-right"></i>
                        </a>
                    </li>
                    <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                        <a class="page-link ${tableId}-page-btn" href="#" data-page="${currentPage - 1}" title="السابقة">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                `;

                let startPage = Math.max(1, currentPage - 2);
                let endPage = Math.min(totalPages, currentPage + 2);

                if (currentPage <= 3) endPage = Math.min(5, totalPages);
                if (currentPage >= totalPages - 2) startPage = Math.max(1, totalPages - 4);

                if (startPage > 1) {
                    html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
                }

                for (let i = startPage; i <= endPage; i++) {
                    html += `
                        <li class="page-item ${i === currentPage ? 'active' : ''}">
                            <a class="page-link ${tableId}-page-btn" href="#" data-page="${i}">${i}</a>
                        </li>
                    `;
                }

                if (endPage < totalPages) {
                    html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
                }

                html += `
                    <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                        <a class="page-link ${tableId}-page-btn" href="#" data-page="${currentPage + 1}" title="التالية">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                        <a class="page-link ${tableId}-page-btn" href="#" data-page="${totalPages}" title="الأخيرة">
                            <i class="bi bi-chevron-double-left"></i>
                        </a>
                    </li>
                `;

                return html;
            }

            // 🆕 دالة مساعدة لإنشاء HTML كامل للجدول مع pagination
            function createPaginatedTableHtml(tableId, headerHtml, alertClass, options = {}) {
                const itemsPerPage = options.itemsPerPage || 20;
                const maxHeight = options.maxHeight || '400px';

                return `
                    <div class="d-flex justify-content-between align-items-center mb-3 p-3 bg-light-${alertClass.replace('alert-', '')} rounded">
                        <div class="d-flex align-items-center gap-2">
                            <label class="form-label mb-0">عرض:</label>
                            <select class="form-select form-select-sm" id="${tableId}_per_page" style="width: auto;">
                                <option value="10" ${itemsPerPage === 10 ? 'selected' : ''}>10</option>
                                <option value="20" ${itemsPerPage === 20 ? 'selected' : ''}>20</option>
                                <option value="50" ${itemsPerPage === 50 ? 'selected' : ''}>50</option>
                                <option value="100" ${itemsPerPage === 100 ? 'selected' : ''}>100</option>
                            </select>
                            <span class="text-muted">سجل</span>
                        </div>
                        <div id="${tableId}_info_top" class="fw-bold text-primary"></div>
                        <nav aria-label="Pagination">
                            <ul class="pagination pagination-sm mb-0" id="${tableId}_pagination_top"></ul>
                        </nav>
                    </div>

                    <div class="table-responsive" style="max-height: ${maxHeight}; overflow-y: auto;">
                        <table class="table table-bordered table-hover table-sm align-middle">
                            <thead class="${options.theadClass || 'table-dark'} sticky-top">
                                ${headerHtml}
                            </thead>
                            <tbody id="${tableId}_tbody"></tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 p-3 bg-light rounded">
                        <div id="${tableId}_info_bottom" class="text-muted"></div>
                        <nav aria-label="Pagination Bottom">
                            <ul class="pagination pagination-sm mb-0" id="${tableId}_pagination_bottom"></ul>
                        </nav>
                    </div>
                `;
            }

            // عرض نتائج الفحص
            function displayValidationResults(response) {
                console.log('🔍 Displaying Validation Results...');
                console.log('📊 Full Response:', response);
                console.log(' Response.validation exists:', !!response.validation);

                if (!response.validation) {
                    console.error('❌ No validation data in response!');
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: 'لم يتم استلام بيانات التحقق من الخادم'
                    });
                    return;
                }

                console.log(' Missing Persons:', response.validation.missing_persons);
                console.log('🏦 Missing Banks:', response.validation.missing_banks);

                const container = $('#validation_results');
                container.empty();

                let hasErrors = false;

                // المعلومات الأساسية
                let summaryHtml = `
                    <div class="alert alert-primary d-flex align-items-center mb-5">
                        <i class="ki-duotone ki-information-5 fs-2x text-primary me-4">
                            <span class="path1"></span>
                            <span class="path2"></span>
                            <span class="path3"></span>
                        </i>
                        <div>
                            <h5 class="mb-1">معلومات الملف</h5>
                            <p class="mb-0">إجمالي السجلات: <strong>${response.validation.total_rows}</strong></p>
                        </div>
                    </div>
                `;
                container.append(summaryHtml);

                // الأشخاص غير الموجودين (معيلين، أفراد عائلة، متوفين) - تحذير فقط، لا يمنع الاستيراد
                if (response.validation.missing_persons && response.validation.missing_persons.length > 0) {
                    // 🆕 لا يعتبر خطأ - سيتم الإدخال بدون relation_id_number
                    // hasErrors = false; // لا نغير hasErrors

                    // 🔥 نظام Pagination - عرض 20 سجل في كل صفحة
                    const missingPersons = response.validation.missing_persons;
                    const itemsPerPage = 20;
                    const totalPages = Math.ceil(missingPersons.length / itemsPerPage);
                    let currentPage = 1;

                    // حفظ البيانات في متغير عام للوصول إليها
                    window.missingPersonsData = missingPersons;
                    window.missingPersonsItemsPerPage = itemsPerPage;

                    let personsTableHtml = `
                        <div class="alert alert-warning mb-5" id="missing_persons_section">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-information-5 fs-2x text-warning me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> أشخاص غير موجودين في قاعدة البيانات (${missingPersons.length})</h5>
                                    <p class="mb-1"><strong>ملاحظة:</strong> سيتم إدخال هؤلاء الأشخاص في جدول الكفالات <strong>بدون ربطهم</strong> برقم ملف (relation_id_number).</p>
                                    <p class="mb-3">يمكنك إنشاء سجلاتهم أولاً ثم إعادة الفحص، أو المتابعة بالاستيراد مباشرة:</p>
                                </div>
                            </div>

                            <!-- 🔥 Pagination Controls - Top -->
                            <div class="d-flex justify-content-between align-items-center mb-3 p-3 bg-light rounded">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="text-muted">عرض:</span>
                                    <select id="persons_per_page" class="form-select form-select-sm" style="width: 80px;">
                                        <option value="10">10</option>
                                        <option value="20" selected>20</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                    </select>
                                    <span class="text-muted">سجل</span>
                                </div>
                                <div id="pagination_info" class="fw-bold text-primary">
                                    عرض 1-${Math.min(itemsPerPage, missingPersons.length)} من ${missingPersons.length}
                                </div>
                                <nav aria-label="Pagination">
                                    <ul class="pagination pagination-sm mb-0" id="pagination_controls">
                                        <!-- سيتم ملؤها بواسطة JavaScript -->
                                    </ul>
                                </nav>
                            </div>

                            <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                <table class="table table-bordered table-hover table-sm align-middle">
                                    <thead class="table-dark sticky-top">
                                        <tr>
                                            <th class="text-center" style="width: 60px;">#</th>
                                            <th>نوع الشخص</th>
                                            <th>رقم الهوية</th>
                                            <th>الاسم</th>
                                            <th>الهاتف</th>
                                            <th>جوال بديل</th>
                                            <th>الجدول المستهدف</th>
                                            <th class="text-center" style="width: 80px;">الصف</th>
                                        </tr>
                                    </thead>
                                    <tbody id="missing_persons_tbody">
                                        <!-- سيتم ملؤها بواسطة JavaScript -->
                                    </tbody>
                                </table>
                            </div>

                            <!-- 🔥 Pagination Controls - Bottom -->
                            <div class="d-flex justify-content-between align-items-center mt-3 p-3 bg-light rounded">
                                <div id="pagination_info_bottom" class="text-muted">
                                    صفحة 1 من ${totalPages}
                                </div>
                                <nav aria-label="Pagination Bottom">
                                    <ul class="pagination pagination-sm mb-0" id="pagination_controls_bottom">
                                        <!-- سيتم ملؤها بواسطة JavaScript -->
                                    </ul>
                                </nav>
                            </div>
                    `;

                    // إضافة HTML للجدول أولاً
                    container.append(personsTableHtml);

                    // ثم إضافة ملاحظة التذييل
                    container.append(`
                            <div class="alert alert-success mt-4 mb-0">
                                <i class="ki-duotone ki-information-5 fs-2x text-success me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> هؤلاء الأشخاص غير مسجلين في النظام. سيتم إدخال بيانات الكفالة الخاصة بهم في جدول الكفالات فقط بدون ربطهم بالملف الذي يحمل المعلومات المسبقة عنهم.
                                <br><small class="text-muted">لإضافة بياناتهم الكاملة، يرجى استخدام بوابة إدارة  التسجيلات.</small>
                            </div>
                        </div>
                    `);

                    // 🔥 تهيئة نظام Pagination
                    renderMissingPersonsPage(1);
                    renderPaginationControls(1, totalPages);

                    // إضافة event listener لتغيير عدد العناصر في الصفحة
                    $(document).off('change', '#persons_per_page').on('change', '#persons_per_page', function() {
                        window.missingPersonsItemsPerPage = parseInt($(this).val());
                        const newTotalPages = Math.ceil(window.missingPersonsData.length / window.missingPersonsItemsPerPage);
                        renderMissingPersonsPage(1);
                        renderPaginationControls(1, newTotalPages);
                    });
                }

                // عرض المعيلين الذين تم تحديث أرقام هواتفهم
                if (response.validation.updated_phones && response.validation.updated_phones.length > 0) {
                    const updatedPhones = response.validation.updated_phones;

                    let updatedPhonesHtml = `
                        <div class="alert alert-info mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-phone fs-2x text-info me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">📞 تم تحديث أرقام الهاتف (${updatedPhones.length})</h5>
                                    <p class="mb-3">سيتم تحديث أرقام الهاتف التالية في قاعدة البيانات عند الاستيراد:</p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('updated_phones', `
                                <tr>
                                    <th class="text-center" style="width: 60px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم</th>
                                    <th>رقم الهاتف القديم</th>
                                    <th>رقم الهاتف الجديد</th>
                                    <th>جوال بديل قديم</th>
                                    <th>جوال بديل جديد</th>
                                    <th class="text-center" style="width: 80px;">الصف</th>
                                </tr>
                            `, 'info', { theadClass: 'table-info', maxHeight: '350px' })}
                        </div>
                    `;
                    container.append(updatedPhonesHtml);

                    // تهيئة pagination للهواتف المحدثة
                    initPaginatedTable('updated_phones', updatedPhones, (person, index) => {
                        const phoneOld = person.changes.phone ? person.changes.phone.old : '-';
                        const phoneNew = person.changes.phone ? person.changes.phone.new : '-';
                        const altPhoneOld = person.changes.alt_phone ? person.changes.alt_phone.old : '-';
                        const altPhoneNew = person.changes.alt_phone ? person.changes.alt_phone.new : '-';

                        return `
                            <tr>
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace">${person.identity}</td>
                                <td>${person.name}</td>
                                <td class="font-monospace ${person.changes.phone ? 'text-decoration-line-through text-muted' : ''}">${phoneOld}</td>
                                <td class="font-monospace ${person.changes.phone ? 'fw-bold text-success' : ''}">${phoneNew}</td>
                                <td class="font-monospace ${person.changes.alt_phone ? 'text-decoration-line-through text-muted' : ''}">${altPhoneOld}</td>
                                <td class="font-monospace ${person.changes.alt_phone ? 'fw-bold text-success' : ''}">${altPhoneNew}</td>
                                <td class="text-center"><span class="badge badge-light-primary">${person.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض الأشخاص الذين سيتم ربطهم بسجلات موجودة مسبقاً
                if (response.validation.existing_persons && response.validation.existing_persons.length > 0) {
                    const existingPersons = response.validation.existing_persons;

                    let existingPersonsHtml = `
                        <div class="alert alert-primary mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-abstract-26 fs-2x text-primary me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> أشخاص سيتم ربطهم بسجلات موجودة (${existingPersons.length})</h5>
                                    <p class="mb-3">هؤلاء الأشخاص موجودون مسبقاً في قاعدة البيانات وسيتم ربط الكفالات الجديدة بسجلاتهم:</p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('existing_persons', `
                                <tr>
                                    <th class="text-center" style="width: 60px;">#</th>
                                    <th>النوع</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من الملف</th>
                                    <th>الاسم في قاعدة البيانات</th>
                                    <th>الجدول</th>
                                    <th>رقم التسجيل/الملف</th>
                                    <th class="text-center" style="width: 80px;">الصف</th>
                                </tr>
                            `, 'primary', { theadClass: 'table-primary', maxHeight: '350px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-primary me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> سيتم ربط الكفالات الجديدة بالسجلات الموجودة تلقائياً دون إنشاء سجلات مكررة.
                            </div>
                        </div>
                    `;
                    container.append(existingPersonsHtml);

                    // تهيئة pagination للأشخاص الموجودين
                    initPaginatedTable('existing_persons', existingPersons, (person, index) => {
                        const typeLabel = person.type === 'guardian' ? 'معيل' : (person.type === 'أب متوفي' || person.type === 'أم متوفية' ? person.type : 'فرد عائلة');
                        const typeBadge = person.type === 'guardian' ? 'badge-light-warning' : (person.type === 'أب متوفي' || person.type === 'أم متوفية' ? 'badge-light-dark' : 'badge-light-info');
                        const tableLabel = person.table === 're_people' ? 'أفراد الأسرة' : (person.table === 'data' ? 'بيانات المعيلين' : 'المتوفين');
                        const idLabel = person.registration_id || person.file_id_number || '-';

                        return `
                            <tr class="table-primary-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td><span class="badge ${typeBadge}">${typeLabel}</span></td>
                                <td class="font-monospace fw-bold">${person.identity}</td>
                                <td>${person.name || '-'}</td>
                                <td class="fw-bold text-success">${person.existing_name || '-'}</td>
                                <td><code class="text-primary">${tableLabel}</code></td>
                                <td class="font-monospace">${idLabel}</td>
                                <td class="text-center"><span class="badge badge-light-primary">${person.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المعيلين الذين سيتم إنشاؤهم تلقائياً من السجل المدني
                if (response.validation.guardians_to_create && response.validation.guardians_to_create.length > 0) {
                    const guardiansToCreate = response.validation.guardians_to_create;

                    let guardiansHtml = `
                        <div class="alert alert-success mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-user-tick fs-2x text-success me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> معيلون سيتم إنشاؤهم تلقائياً من السجل المدني (${guardiansToCreate.length})</h5>
                                    <p class="mb-3">تم العثور على هؤلاء المعيلين في السجل المدني وسيتم إنشاء سجلاتهم تلقائياً في جدول البيانات عند الاستيراد:</p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('guardians_to_create', `
                                <tr>
                                    <th class="text-center" style="width: 60px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من السجل المدني</th>
                                    <th>رقم الهاتف</th>
                                    <th>جوال بديل</th>
                                    <th class="text-center" style="width: 80px;">الصف</th>
                                </tr>
                            `, 'success', { theadClass: 'table-success', maxHeight: '350px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-primary me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> سيتم إنشاء هؤلاء المعيلين في جدول <code>data</code> مع حجز أرقام ملفات جديدة لهم تلقائياً، ثم سيتم ربط المكفولين بهم.
                            </div>
                        </div>
                    `;
                    container.append(guardiansHtml);

                    // تهيئة pagination للمعيلين الجدد
                    initPaginatedTable('guardians_to_create', guardiansToCreate, (guardian, index) => {
                        const civilName = guardian.civil_registry ? guardian.civil_registry.full_name : guardian.name;
                        return `
                            <tr class="table-success-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${guardian.identity}</td>
                                <td>
                                    <span class="fw-bold">${civilName}</span>
                                    ${guardian.civil_registry && guardian.civil_registry.birth_date ?
                                        `<br><small class="text-muted">تاريخ الميلاد: ${guardian.civil_registry.birth_date}</small>` : ''}
                                </td>
                                <td class="font-monospace">${guardian.phone || '-'}</td>
                                <td class="font-monospace">${guardian.alt_phone || '-'}</td>
                                <td class="text-center"><span class="badge badge-light-success">${guardian.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المكفولين (أفراد العائلة) الذين سيتم إنشاؤهم تلقائياً من السجل المدني
                if (response.validation.sponsored_to_create && response.validation.sponsored_to_create.length > 0) {
                    const sponsoredToCreate = response.validation.sponsored_to_create;

                    let sponsoredHtml = `
                        <div class="alert alert-info mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-people fs-2x text-info me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                    <span class="path4"></span>
                                    <span class="path5"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> مكفولون (أفراد عائلة) سيتم إنشاؤهم تلقائياً من السجل المدني (${sponsoredToCreate.length})</h5>
                                    <p class="mb-3">تم العثور على هؤلاء المكفولين في السجل المدني وسيتم إنشاء سجلاتهم تلقائياً في جدول <code>re_people</code> عند الاستيراد:</p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('sponsored_to_create', `
                                <tr>
                                    <th class="text-center" style="width: 60px;">#</th>
                                    <th>رقم هوية المكفول</th>
                                    <th>الاسم من السجل المدني</th>
                                    <th>هوية المعيل</th>
                                    <th>تاريخ الميلاد</th>
                                    <th class="text-center" style="width: 80px;">الصف</th>
                                </tr>
                            `, 'info', { theadClass: 'table-info', maxHeight: '350px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-info me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> سيتم إنشاء هؤلاء المكفولين في جدول <code>re_people</code> مع ربطهم بالمعيلين تلقائياً.
                            </div>
                        </div>
                    `;
                    container.append(sponsoredHtml);

                    // تهيئة pagination للمكفولين الجدد
                    initPaginatedTable('sponsored_to_create', sponsoredToCreate, (sponsored, index) => {
                        const civilName = sponsored.civil_registry ? sponsored.civil_registry.full_name : sponsored.name;
                        const birthDate = sponsored.civil_registry && sponsored.civil_registry.birth_date ? sponsored.civil_registry.birth_date : '-';
                        return `
                            <tr class="table-info-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${sponsored.identity}</td>
                                <td><span class="fw-bold">${civilName}</span></td>
                                <td class="font-monospace">${sponsored.guardian_identity || '-'}</td>
                                <td>${birthDate}</td>
                                <td class="text-center"><span class="badge badge-light-info">${sponsored.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المتوفين (أب/أم) الذين سيتم إنشاؤهم تلقائياً من السجل المدني
                if (response.validation.deceased_to_create && response.validation.deceased_to_create.length > 0) {
                    const deceasedToCreate = response.validation.deceased_to_create;

                    let deceasedHtml = `
                        <div class="alert alert-primary mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-user fs-2x text-primary me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">🕯️ متوفين (أب/أم) سيتم إنشاؤهم تلقائياً من السجل المدني (${deceasedToCreate.length})</h5>
                                    <p class="mb-3">تم العثور على هؤلاء المتوفين في السجل المدني وسيتم إنشاء سجلاتهم تلقائياً في جدول <code>dead_people</code> عند الاستيراد:</p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('deceased_to_create', `
                                <tr>
                                    <th class="text-center" style="width: 60px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من السجل المدني</th>
                                    <th>النوع</th>
                                    <th>تاريخ الميلاد</th>
                                    <th class="text-center" style="width: 80px;">الصف</th>
                                </tr>
                            `, 'primary', { theadClass: 'table-primary', maxHeight: '350px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-primary me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> سيتم إنشاء هؤلاء المتوفين في جدول <code>dead_people</code> مع حجز أرقام ملفات جديدة لهم تلقائياً، ثم سيتم ربط الكفالات بهم.
                            </div>
                        </div>
                    `;
                    container.append(deceasedHtml);

                    // تهيئة pagination للمتوفين الجدد
                    initPaginatedTable('deceased_to_create', deceasedToCreate, (deceased, index) => {
                        const civilName = deceased.civil_registry ? deceased.civil_registry.full_name : deceased.name;
                        const birthDate = deceased.civil_registry && deceased.civil_registry.birth_date ? deceased.civil_registry.birth_date : '-';
                        const typeLabel = deceased.type === 'deceased_father' ? 'أب متوفي' : 'أم متوفية';
                        const typeBadge = deceased.type === 'deceased_father' ? 'badge-light-primary' : 'badge-light-danger';
                        return `
                            <tr class="table-primary-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${deceased.identity}</td>
                                <td><span class="fw-bold">${civilName}</span></td>
                                <td><span class="badge ${typeBadge}">${typeLabel}</span></td>
                                <td>${birthDate}</td>
                                <td class="text-center"><span class="badge badge-light-primary">${deceased.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المتوفين الذين سيتم تقسيم أسمائهم (غير موجودين في السجل المدني)
                if (response.validation.deceased_from_segmentation && response.validation.deceased_from_segmentation.length > 0) {
                    const deceasedSegmented = response.validation.deceased_from_segmentation;

                    let deceasedSegHtml = `
                        <div class="alert alert-secondary mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-abstract-24 fs-2x text-secondary me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">🕯️ متوفين غير موجودين في السجل المدني - سيتم تقسيم أسمائهم (${deceasedSegmented.length})</h5>
                                    <p class="mb-3">
                                        هؤلاء المتوفون <strong class="text-danger">غير موجودين في السجل المدني</strong>، لذا سيتم استخدام
                                        <span class="badge badge-secondary">خوارزمية تقسيم الأسماء (NameSegmentation)</span>
                                        لتقسيم أسمائهم من ملف Excel:
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('deceased_segmented', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من Excel</th>
                                    <th>الاسم الأول</th>
                                    <th>اسم الأب</th>
                                    <th>العائلة</th>
                                    <th>النوع</th>
                                    <th class="text-center" style="width: 60px;">الصف</th>
                                </tr>
                            `, 'secondary', { theadClass: 'table-secondary', maxHeight: '350px' })}

                            <div class="alert alert-success mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-check-circle fs-4 text-success me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <strong>✅ سيتم إدخال البيانات بنجاح:</strong> سيتم إنشاء سجل لكل متوفي في جدول <code>dead_people</code> باستخدام الاسم المقسم.
                            </div>
                        </div>
                    `;
                    container.append(deceasedSegHtml);

                    // تهيئة pagination للمتوفين المقسمة أسماؤهم
                    initPaginatedTable('deceased_segmented', deceasedSegmented, (deceased, index) => {
                        const seg = deceased.segmented_name || {};
                        const typeLabel = deceased.type === 'deceased_father' ? 'أب متوفي' : 'أم متوفية';
                        const typeBadge = deceased.type === 'deceased_father' ? 'badge-light-primary' : 'badge-light-danger';
                        return `
                            <tr class="table-secondary-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${deceased.identity}</td>
                                <td><span class="text-muted">${deceased.name || '-'}</span></td>
                                <td class="fw-bold text-dark">${seg.first_name || '-'}</td>
                                <td class="fw-bold text-dark">${seg.father_name || '-'}</td>
                                <td class="fw-bold text-dark">${seg.family_name || '-'}</td>
                                <td><span class="badge ${typeBadge}">${typeLabel}</span></td>
                                <td class="text-center"><span class="badge badge-light-secondary">${deceased.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المعيلين الذين سيتم تقسيم أسمائهم (غير موجودين في السجل المدني)
                if (response.validation.guardians_from_segmentation && response.validation.guardians_from_segmentation.length > 0) {
                    const guardiansSegmented = response.validation.guardians_from_segmentation;

                    let guardiansSegHtml = `
                        <div class="alert alert-warning mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-abstract-24 fs-2x text-warning me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> معيلون غير موجودين في السجل المدني - سيتم تقسيم أسمائهم (${guardiansSegmented.length})</h5>
                                    <p class="mb-3">
                                        هؤلاء المعيلون <strong class="text-danger">غير موجودين في السجل المدني</strong>، لذا سيتم استخدام
                                        <span class="badge badge-warning">خوارزمية تقسيم الأسماء (NameSegmentation)</span>
                                        لتقسيم أسمائهم من ملف Excel إلى الأعمدة المطلوبة:
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('guardians_segmented', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من Excel</th>
                                    <th>الاسم الأول</th>
                                    <th>اسم الأب</th>
                                    <th>اسم الجد</th>
                                    <th>العائلة</th>
                                    <th>الهاتف</th>
                                    <th class="text-center" style="width: 60px;">الصف</th>
                                </tr>
                            `, 'warning', { theadClass: 'table-warning', maxHeight: '350px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-warning me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>تنبيه:</strong> تم تقسيم الأسماء تلقائياً باستخدام الخوارزمية الذكية. يُرجى التحقق من صحة التقسيم قبل الاستيراد.
                                <br><small class="text-muted">سيتم إنشاء هؤلاء المعيلين في جدول <code>data</code> مع الأسماء المقسمة.</small>
                            </div>
                        </div>
                    `;
                    container.append(guardiansSegHtml);

                    // تهيئة pagination للمعيلين المقسمة أسماؤهم
                    initPaginatedTable('guardians_segmented', guardiansSegmented, (guardian, index) => {
                        const seg = guardian.segmented_name || {};
                        return `
                            <tr class="table-warning-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${guardian.identity}</td>
                                <td>
                                    <span class="text-muted">${guardian.name || '-'}</span>
                                </td>
                                <td class="fw-bold text-primary">${seg.first_name || '-'}</td>
                                <td class="fw-bold text-primary">${seg.father_name || '-'}</td>
                                <td class="fw-bold text-primary">${seg.grand_father_name || '-'}</td>
                                <td class="fw-bold text-primary">${seg.family_name || '-'}</td>
                                <td class="font-monospace">${guardian.phone || '-'}</td>
                                <td class="text-center"><span class="badge badge-light-warning">${guardian.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض المكفولين الذين سيتم تقسيم أسمائهم (غير موجودين في السجل المدني)
                if (response.validation.sponsored_from_segmentation && response.validation.sponsored_from_segmentation.length > 0) {
                    const sponsoredSegmented = response.validation.sponsored_from_segmentation;

                    let sponsoredSegHtml = `
                        <div class="alert alert-info mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-abstract-45 fs-2x text-info me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2"> مكفولون غير موجودين في السجل المدني - سيتم تقسيم أسمائهم (${sponsoredSegmented.length})</h5>
                                    <p class="mb-3">
                                        هؤلاء المكفولون <strong class="text-primary">غير موجودين في السجل المدني</strong>، لذا سيتم:
                                        <br>• استخدام <span class="badge badge-info">خوارزمية تقسيم الأسماء (NameSegmentation)</span> لتقسيم أسمائهم تلقائياً
                                        <br>• <strong class="text-success"> إنشاء سجل لهم في جدول <code>re_people</code></strong> مع الاسم المقسم
                                        <br>• <strong class="text-success"> ربطهم بالمعيل الخاص بهم</strong> عبر <code>registration_id</code>
                                        <br>• <strong class="text-success"> إدخال بيانات الكفالة في جدول <code>sponsorships</code></strong> مع <code>relation_id_number</code>
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('sponsored_segmented', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم من Excel</th>
                                    <th>الاسم الأول</th>
                                    <th>اسم الأب</th>
                                    <th>اسم الجد</th>
                                    <th>العائلة</th>
                                    <th>هوية المعيل</th>
                                    <th class="text-center" style="width: 60px;">الصف</th>
                                </tr>
                            `, 'info', { theadClass: 'table-info', maxHeight: '350px' })}

                            <div class="alert alert-success mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-check-circle fs-4 text-success me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <strong> سيتم إدخال البيانات بنجاح:</strong> سيتم إنشاء سجل لكل مكفول في جدول <code>re_people</code> باستخدام الاسم المقسم، وربطه بالمعيل، ثم إدخال بيانات الكفالة.
                            </div>
                        </div>
                    `;
                    container.append(sponsoredSegHtml);

                    // تهيئة pagination للمكفولين المقسمة أسماؤهم
                    initPaginatedTable('sponsored_segmented', sponsoredSegmented, (sponsored, index) => {
                        const seg = sponsored.segmented_name || {};
                        return `
                            <tr class="table-secondary-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${sponsored.identity}</td>
                                <td>
                                    <span class="text-muted">${sponsored.name || '-'}</span>
                                </td>
                                <td class="fw-bold text-dark">${seg.first_name || '-'}</td>
                                <td class="fw-bold text-dark">${seg.father_name || '-'}</td>
                                <td class="fw-bold text-dark">${seg.grand_father_name || '-'}</td>
                                <td class="fw-bold text-dark">${seg.family_name || '-'}</td>
                                <td class="font-monospace">${sponsored.guardian_identity || '-'}</td>
                                <td class="text-center"><span class="badge badge-light-secondary">${sponsored.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض التكرارات داخل ملف Excel (نفس الشخص أكثر من مرة في الملف)
                if (response.validation.duplicates_in_excel && response.validation.duplicates_in_excel.length > 0) {
                    const duplicatesExcel = response.validation.duplicates_in_excel;

                    let duplicatesExcelHtml = `
                        <div class="alert alert-info mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-copy fs-2x text-info me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">📋 تكرارات داخل ملف Excel (${duplicatesExcel.length})</h5>
                                    <p class="mb-3">
                                        تم اكتشاف أشخاص <strong>مكررين داخل ملف Excel</strong>.
                                        سيتم استيراد آخر صف فقط لكل شخص مكرر:
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('duplicates_excel', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الأسماء</th>
                                    <th>الأنواع</th>
                                    <th>عدد التكرارات</th>
                                    <th>أرقام الصفوف</th>
                                </tr>
                            `, 'info', { theadClass: 'table-info', maxHeight: '250px' })}
                        </div>
                    `;
                    container.append(duplicatesExcelHtml);

                    // تهيئة pagination للتكرارات داخل Excel
                    initPaginatedTable('duplicates_excel', duplicatesExcel, (dup, index) => {
                        const names = Array.isArray(dup.names) ? dup.names.join('، ') : (dup.names || '-');
                        const types = Array.isArray(dup.types) ? dup.types.map(t => `<span class="badge badge-light-primary me-1">${t}</span>`).join('') : (dup.types || '-');
                        const rows = Array.isArray(dup.rows) ? dup.rows.map(r => `<span class="badge badge-info me-1">${r}</span>`).join('') : (dup.rows || '-');

                        return `
                            <tr class="table-info-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${dup.identity}</td>
                                <td>${names}</td>
                                <td>${types}</td>
                                <td class="text-center"><span class="badge badge-primary">${dup.count}</span></td>
                                <td>${rows}</td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض السجلات المكررة في قاعدة البيانات (نفس الشخص مع نفس الجمعية)
                if (response.validation.duplicates_in_database && response.validation.duplicates_in_database.length > 0) {
                    // لا نمنع الاستيراد - سيتم تخطي السجلات المكررة فقط
                    const duplicatesDb = response.validation.duplicates_in_database;
                    const selectedStatusText = $('#import_sponsorship_status_id option:selected').text() || '-';

                    let duplicatesDbHtml = `
                        <div class="alert alert-warning mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-information-2 fs-2x text-warning me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">⚠️ سجلات مكررة سيتم تخطيها (${duplicatesDb.length})</h5>
                                    <p class="mb-3">
                                        هؤلاء الأشخاص <strong class="text-warning">مسجلون مسبقاً مع نفس الجمعية</strong>.
                                        <strong>سيتم تخطيهم تلقائياً</strong> وتحديث حالتهم إلى
                                        <span class="badge badge-light-warning fs-7">${selectedStatusText}</span>
                                        وإدخال باقي السجلات الصحيحة:
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('duplicates_db', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم</th>
                                    <th>النوع</th>
                                    <th>رقم الملف الموجود</th>
                                    <th>تاريخ التسجيل</th>
                                    <th class="text-center" style="width: 60px;">الصف</th>
                                </tr>
                            `, 'warning', { theadClass: 'table-warning', maxHeight: '300px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-warning me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> سيتم تخطي هذه السجلات المكررة، وتحديث حالتها إلى
                                <strong>${selectedStatusText}</strong>، وإدخال باقي البيانات الصحيحة.
                            </div>
                        </div>
                    `;
                    container.append(duplicatesDbHtml);

                    // تهيئة pagination للتكرارات في قاعدة البيانات
                    initPaginatedTable('duplicates_db', duplicatesDb, (dup, index) => {
                        return `
                            <tr class="table-warning-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${dup.identity}</td>
                                <td>${dup.name || '-'}</td>
                                <td><span class="badge badge-light-dark">${dup.type || '-'}</span></td>
                                <td class="font-monospace text-primary">${dup.existing_file_number || '-'}</td>
                                <td>${dup.existing_date || '-'}</td>
                                <td class="text-center"><span class="badge badge-warning">${dup.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض بيانات البنك الناقصة
                if (response.validation.incomplete_bank_data && response.validation.incomplete_bank_data.length > 0) {
                    const incompleteBanks = response.validation.incomplete_bank_data;

                    let incompleteBanksHtml = `
                        <div class="alert alert-warning mb-5">
                            <div class="d-flex align-items-start mb-3">
                                <i class="ki-duotone ki-bank fs-2x text-warning me-4">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                </i>
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">⚠️ بيانات بنكية ناقصة (${incompleteBanks.length})</h5>
                                    <p class="mb-3">
                                        هؤلاء الأشخاص لديهم <strong>بيانات بنكية جزئية</strong> - بعض الحقول مفقودة.
                                        يمكن المتابعة لكن ستكون البيانات البنكية غير مكتملة:
                                    </p>
                                </div>
                            </div>

                            ${createPaginatedTableHtml('incomplete_banks', `
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم</th>
                                    <th>الحقول الموجودة</th>
                                    <th>الحقول الناقصة</th>
                                    <th class="text-center" style="width: 60px;">الصف</th>
                                </tr>
                            `, 'warning', { theadClass: 'table-warning', maxHeight: '300px' })}

                            <div class="alert alert-light mt-3 mb-0 py-2">
                                <i class="ki-duotone ki-information fs-4 text-warning me-2">
                                    <span class="path1"></span>
                                    <span class="path2"></span>
                                    <span class="path3"></span>
                                </i>
                                <strong>ملاحظة:</strong> يمكنك المتابعة مع البيانات الناقصة، لكن يُفضل إكمال البيانات البنكية في ملف Excel.
                            </div>
                        </div>
                    `;
                    container.append(incompleteBanksHtml);

                    // تهيئة pagination للبيانات البنكية الناقصة
                    initPaginatedTable('incomplete_banks', incompleteBanks, (item, index) => {
                        // الحقول الموجودة
                        let existingFields = [];
                        if (item.has_fields.bank_name) existingFields.push(`<span class="badge badge-light-success me-1">المحفظة: ${item.has_fields.bank_name}</span>`);
                        if (item.has_fields.owner_identity) existingFields.push(`<span class="badge badge-light-success me-1">الهوية: ${item.has_fields.owner_identity}</span>`);
                        if (item.has_fields.owner_name) existingFields.push(`<span class="badge badge-light-success me-1">الاسم: ${item.has_fields.owner_name}</span>`);
                        if (item.has_fields.phone) existingFields.push(`<span class="badge badge-light-success me-1">الجوال: ${item.has_fields.phone}</span>`);

                        // الحقول الناقصة
                        const missingFields = item.missing_fields.map(f => `<span class="badge badge-light-danger me-1">${f}</span>`).join('');

                        return `
                            <tr class="table-warning-soft">
                                <td class="text-center fw-bold">${index + 1}</td>
                                <td class="font-monospace fw-bold">${item.identity}</td>
                                <td>${item.name || '-'}</td>
                                <td>${existingFields.join('') || '-'}</td>
                                <td>${missingFields}</td>
                                <td class="text-center"><span class="badge badge-warning">${item.row}</span></td>
                            </tr>
                        `;
                    });
                }

                // 🆕 عرض الحسابات البنكية التي ستتأثر (تعطيل أو إعادة تفعيل)
                if (response.validation.existing_active_accounts && response.validation.existing_active_accounts.length > 0) {
                    const allAccounts = response.validation.existing_active_accounts;

                    // فصل الحسابات حسب الإجراء
                    const accountsToDeactivate = allAccounts.filter(a => a.action === 'deactivate' || a.will_be_deactivated);
                    const accountsToReactivate = allAccounts.filter(a => a.action === 'reactivate' || a.will_be_reactivated);

                    // 🔴 عرض الحسابات التي ستُعطّل (من 1 إلى 0)
                    if (accountsToDeactivate.length > 0) {
                        let deactivateHtml = `
                            <div class="alert alert-warning mb-5">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="ki-duotone ki-arrows-circle fs-2x text-warning me-4">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                    </i>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-2">🔄 حسابات بنكية نشطة ستُعطّل (${accountsToDeactivate.length})</h5>
                                        <p class="mb-3">
                                            هذه الحسابات البنكية <strong class="text-success">نشطة حالياً (check_account = 1)</strong> وسيتم تحويلها إلى
                                            <span class="badge badge-light-danger">غير نشطة (check_account = 0)</span>
                                            لأن هناك حسابات جديدة بنفس رقم الملف (guardian_registration) ستكون هي النشطة:
                                        </p>
                                    </div>
                                </div>

                                ${createPaginatedTableHtml('accounts_to_deactivate', '<tr><th class="text-center" style="width: 50px;">#</th><th>رقم الهوية</th><th>الاسم</th><th>الحساب الحالي (سيُعطّل)</th><th>الحساب الجديد (سيُفعّل)</th><th class="text-center">الإجراء</th></tr>', 'warning', { theadClass: 'table-warning', maxHeight: '300px' })}

                                <div class="alert alert-success mt-3 mb-0 py-2">
                                    <i class="ki-duotone ki-check-circle fs-4 text-success me-2">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                    </i>
                                    <strong>✅ عملية آمنة:</strong> سيتم الاحتفاظ بالحسابات القديمة في قاعدة البيانات لكن بحالة غير نشطة.
                                </div>
                            </div>
                        `;
                        container.append(deactivateHtml);

                        initPaginatedTable('accounts_to_deactivate', accountsToDeactivate, (account, index) => {
                            let oldBankDisplay = account.old_bank_name || '-';
                            let newBankDisplay = account.new_bank_name || '-';

                            // شارات الاختلافات
                            let changesHtml = '';
                            if (account.difference) {
                                if (account.difference.bank_changed) changesHtml += '<span class="badge badge-light-warning fs-9 me-1">🏦</span>';
                                if (account.difference.phone_changed) changesHtml += '<span class="badge badge-light-warning fs-9 me-1">📱</span>';
                                if (account.difference.owner_changed) changesHtml += '<span class="badge badge-light-warning fs-9 me-1">👤</span>';
                                if (account.difference.re_id_changed) changesHtml += '<span class="badge badge-light-warning fs-9 me-1">🆔</span>';
                            }

                            return `
                                <tr>
                                    <td class="text-center fw-bold">${index + 1}</td>
                                    <td class="font-monospace fw-bold">${account.identity}</td>
                                    <td>${account.name || '-'}</td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span class="text-danger fs-9">🏦 ${oldBankDisplay}</span>
                                            <span class="text-danger fs-9">📱 ${account.old_phone || '-'}</span>
                                            <span class="text-danger fs-9">👤 ${account.old_owner_identity || '-'}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span class="text-success fs-9">🏦 ${newBankDisplay}</span>
                                            <span class="text-success fs-9">📱 ${account.new_phone || '-'}</span>
                                            <span class="text-success fs-9">👤 ${account.new_owner_identity || '-'}</span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-danger">1 → 0</span>
                                        <div class="mt-1">${changesHtml}</div>
                                        <small class="text-muted">صف ${account.row}</small>
                                    </td>
                                </tr>
                            `;
                        });
                    }

                    // 🟢 عرض الحسابات التي ستُعاد تفعيلها (من 0 إلى 1)
                    if (accountsToReactivate.length > 0) {
                        let reactivateHtml = `
                            <div class="alert alert-success mb-5">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="ki-duotone ki-check-circle fs-2x text-success me-4">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                    </i>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-2">✅ حسابات بنكية موجودة ستُعاد تفعيلها (${accountsToReactivate.length})</h5>
                                        <p class="mb-3">
                                            هذه الحسابات البنكية <strong class="text-danger">غير نشطة حالياً (check_account = 0)</strong> وموجودة مسبقاً بنفس البيانات الأربعة
                                            <span class="badge badge-light-info">(البنك، هوية الوصي، الهاتف، هوية المالك)</span>
                                            وسيتم إعادة تفعيلها إلى <span class="badge badge-light-success">نشطة (check_account = 1)</span>:
                                        </p>
                                    </div>
                                </div>

                                ${createPaginatedTableHtml('accounts_to_reactivate', '<tr><th class="text-center" style="width: 50px;">#</th><th>رقم الهوية</th><th>الاسم</th><th>بيانات الحساب</th><th class="text-center">الإجراء</th></tr>', 'success', { theadClass: 'table-success', maxHeight: '300px' })}
                            </div>
                        `;
                        container.append(reactivateHtml);

                        initPaginatedTable('accounts_to_reactivate', accountsToReactivate, (account, index) => {
                            let bankDisplay = account.old_bank_name || account.new_bank_name || '-';

                            return `
                                <tr>
                                    <td class="text-center fw-bold">${index + 1}</td>
                                    <td class="font-monospace fw-bold">${account.identity}</td>
                                    <td>${account.name || '-'}</td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span class="fs-9">🏦 ${bankDisplay}</span>
                                            <span class="fs-9">📱 ${account.old_phone || account.new_phone || '-'}</span>
                                            <span class="fs-9">👤 ${account.old_owner_identity || account.new_owner_identity || '-'}</span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-success">0 → 1</span>
                                        <br><small class="text-muted">صف ${account.row}</small>
                                    </td>
                                </tr>
                            `;
                        });
                    }
                }

                // ⚠️ عرض أفراد العائلة بدون معيل - سيتم إدخالهم في الكفالات فقط بدون ربط
                if (response.validation.family_members_without_guardian && response.validation.family_members_without_guardian.length > 0) {
                    // فقط الأشخاص الذين ليس لديهم هوية معيل
                    const membersWithoutGuardian = response.validation.family_members_without_guardian.filter(m => !m.guardian_identity);

                    if (membersWithoutGuardian.length > 0) {
                        let noGuardianHtml = `
                            <div class="alert alert-warning mb-5">
                                <div class="d-flex align-items-start mb-3">
                                    <i class="ki-duotone ki-information-5 fs-2x text-warning me-4">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                        <span class="path3"></span>
                                    </i>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-2"> أفراد عائلة بدون ولي أمر (${membersWithoutGuardian.length})</h5>
                                        <p class="mb-3">
                                            هؤلاء الأشخاص من نوع <strong class="text-warning">"فرد عائلة"</strong> ولكن <strong>ليس لديهم رقم هوية ولي أمر</strong>.
                                            <br><br>
                                            <strong class="text-primary"> ما سيحدث:</strong>
                                            <br>•  لن يتم إضافة البيانات الخاصة بجدول اولياء الأمور لعدم توفرها
                                            <br>•  عدم ربط افراد العائلة بجدول أولياء الأمور يعني عدم فتح سجلات داخلية للمكفولين في الجداول المركزية المخصصة للنظام
                                            <br>•  لن يتم ربطهم بملف ولي أمر (بدون رقم ملف داخلي)
                                            <br>•  يمكنك لاحقاً ربطهم يدوياً عند إضافة بيانات ولي الأمر
                                        </p>
                                    </div>
                                </div>

                                ${createPaginatedTableHtml('no_guardian_members', `
                                    <tr>
                                        <th class="text-center" style="width: 50px;">#</th>
                                        <th>رقم هوية المكفول</th>
                                        <th>الاسم من Excel</th>
                                        <th>هوية ولي الأمر</th>
                                        <th>الحالة</th>
                                        <th class="text-center" style="width: 60px;">الصف</th>
                                    </tr>
                                `, 'warning', { theadClass: 'table-warning', maxHeight: '300px' })}

                                <div class="alert alert-info mt-3 mb-0 py-2">
                                    <i class="ki-duotone ki-information fs-4 text-info me-2">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                        <span class="path3"></span>
                                    </i>
                                    <strong>ملاحظة:</strong> سيتم إدخال هؤلاء الأشخاص في سجل الكفالات، لكن بدون ربط بملف ولي أمر.
                                    <br><small class="text-muted">💡 نصيحة: إذا أردت ربطهم، أضف رقم هوية ولي الأمر في ملف Excel وأعد الاستيراد.</small>
                                </div>
                            </div>
                        `;
                        container.append(noGuardianHtml);

                        // تهيئة pagination لأفراد العائلة بدون معيل
                        initPaginatedTable('no_guardian_members', membersWithoutGuardian, (member, index) => {
                            return `
                                <tr class="table-warning-soft">
                                    <td class="text-center fw-bold">${index + 1}</td>
                                    <td class="font-monospace fw-bold">${member.identity}</td>
                                    <td>${member.name || '-'}</td>
                                    <td class="text-warning fw-bold">${member.guardian_identity || '<span class="badge badge-warning">غير محدد</span>'}</td>
                                    <td><span class="badge badge-light-info">سيتم الإدخال بدون ربط</span></td>
                                    <td class="text-center"><span class="badge badge-warning">${member.row}</span></td>
                                </tr>
                            `;
                        });
                    }
                }

                // البنوك المفقودة - هذه فقط تمنع الاستيراد
                if (response.validation.missing_banks && response.validation.missing_banks.length > 0) {
                    hasErrors = true; // البنوك فقط تمنع الاستيراد
                    let banksHtml = `
                        <div class="alert alert-danger d-flex align-items-start mb-5">
                            <i class="ki-duotone ki-cross-circle fs-2x text-danger me-4">
                                <span class="path1"></span>
                                <span class="path2"></span>
                            </i>
                            <div class="flex-grow-1">
                                <h5 class="mb-2">❌ بنوك غير موجودة (${response.validation.missing_banks.length})</h5>
                                <p class="mb-2">يجب إضافة هذه البنوك من قسم إدارة البنوك قبل الاستيراد:</p>
                                <div class="bg-light-danger p-3 rounded">
                                    ${response.validation.missing_banks.map(bank => `<span class="badge badge-danger me-2 mb-2">${bank}</span>`).join('')}
                                </div>
                            </div>
                        </div>
                    `;
                    container.append(banksHtml);
                }

                $('#validation_results_container').show();

                if (!hasErrors) {
                    $('#validation_success').show();
                    $('#import_submit_btn').show();
                } else {
                    $('#validation_success').hide();
                    $('#import_submit_btn').hide();
                }
            }

            // 🚫 تم إزالة كود إنشاء السجلات المفقودة
            // لأنه يُسبب إدخال بيانات خاطئة في الجداول (data, re_people, dead_people)
            // يجب إدخال هذه البيانات من خلال البوابات المخصصة فقط

            // تنفيذ الاستيراد الفعلي
            $('#import_submit_btn').on('click', function() {
                if (sponsorshipImportPending || $(this).prop('disabled')) {
                    return;
                }
                // استخدام الملف المخزن لتجنب الرفع المكرر
                const cachedFile = window._cachedExcelFile;
                const formData = new FormData($('#importExcelForm')[0]);
                if (cachedFile) {
                    formData.set('excel_file', cachedFile, cachedFile.name);
                }
                if (sponsorshipImportRequestId) {
                    formData.set('import_id', sponsorshipImportRequestId);
                }
                sponsorshipImportPending = true;
                $('#check_file_btn').prop('disabled', true);
                $('#importExcelForm input, #importExcelForm select').prop('disabled', true);

                $('#import_progress_container').show();
                $('#import_progress_bar').css('width', '0%');
                $('#import_progress_text').text('0%');
                $('#import_status_text').text('جاري تحميل الملف...');
                $('#import_submit_btn').prop('disabled', true);

                // 🔥 نظام تقدم واقعي للاستيراد
                let importProgress = 0;
                let importUploadComplete = false;

                function updateImportProgress(progress, statusText) {
                    importProgress = progress;
                    $('#import_progress_bar').css('width', progress + '%');
                    $('#import_progress_text').text(progress + '%');
                    if (statusText) {
                        $('#import_status_text').text(statusText);
                    }
                }

                $.ajax({
                    url: '{{ route("admin.sponsorships.import") }}',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        const xhr = new window.XMLHttpRequest();
                        xhr.upload.addEventListener('progress', function(e) {
                            if (e.lengthComputable) {
                                const uploadPercent = Math.round((e.loaded / e.total) * 90);
                                updateImportProgress(uploadPercent, 'جاري تحميل الملف...');

                                if (e.loaded === e.total && !importUploadComplete) {
                                    importUploadComplete = true;
                                    updateImportProgress(90, 'جاري معالجة البيانات...');
                                }
                            }
                        }, false);
                        return xhr;
                    },
                    success: function(response) {
                        sponsorshipImportId = response.import_id;
                        sponsorshipImportPending = true;
                        sponsorshipImportNotified = false;
                        $('#check_file_btn').prop('disabled', true);
                        $('#import_submit_btn').hide();
                        updateImportProgress(0, 'بانتظار الوركر');
                        pollSponsorshipImport(true);
                    },
                    error: function(xhr) {
                        sponsorshipImportPending = false;
                        $('#check_file_btn, #import_submit_btn').prop('disabled', false);
                        $('#importExcelForm input, #importExcelForm select').prop('disabled', false);
                        $('#import_progress_container').hide();

                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ',
                            text: xhr.responseJSON?.message || 'حدث خطأ أثناء الاستيراد'
                        }).then(() => {
                            cleanupModalBackdrop();
                        });
                    }
                });
            });

            // إعادة تعيين النموذج عند إغلاق المودال
            $('#importExcelModal').on('hidden.bs.modal', function() {
                $('#importExcelForm')[0].reset();
                $('#import_progress_container').hide();
                $('#validation_results_container').hide();
                $('#check_file_btn').prop('disabled', sponsorshipImportPending).show();
                $('#import_submit_btn').prop('disabled', sponsorshipImportPending).hide();
                $('#import_name_changes, #import_data_resolution').prop('hidden', true);
                $('#import_sponsor_id, #import_sponsorship_type_id, #import_sponsorship_status_id').val('').trigger('change');

                // تنظيف modal backdrop للتأكد
                cleanupModalBackdrop();
            });

            // ====================================================================
            // إضافة هويات متعددة للكفالات (أضف هويات)
            // ====================================================================
            $('#bulk_identities_sponsor_id, #bulk_identities_type_id, #bulk_identities_status_id').select2({
                dropdownParent: $('#bulkAddIdentitiesModal'),
                width: '100%'
            });

            function updateBulkIdentitiesCounter() {
                const lines = ($('#bulk_identities_text').val() || '')
                    .split(/\r\n|\r|\n/)
                    .map(line => line.trim())
                    .filter(Boolean);
                $('#bulk_identities_counter').text(lines.length + ' سطر');
            }

            function resetBulkIdentitiesPreview() {
                $('#submit_bulk_identities_btn').hide();
                $('#bulk_identities_preview').prop('hidden', true);
                $('#bulk_identities_summary_badges, #bulk_identities_preview_tbody').empty();
                $('#bulk_identities_warnings').prop('hidden', true).empty();
            }

            $('#bulk_identities_text').on('input', function() {
                updateBulkIdentitiesCounter();
                if (!sponsorshipImportPending) {
                    resetBulkIdentitiesPreview();
                }
            });

            $('#bulkAddIdentitiesForm').on('change', 'select', function() {
                if (!sponsorshipImportPending) {
                    resetBulkIdentitiesPreview();
                }
            });

            function renderBulkIdentitiesPreview(response) {
                const meta = response.identities_meta || {};
                const rows = meta.detected_rows || [];
                const invalidLines = meta.invalid_lines || [];
                const duplicateInputLines = meta.duplicate_input_lines || [];

                let siteCount = 0;
                let civilCount = 0;
                let notFoundCount = 0;
                let existingSameSponsorCount = 0;

                const $tbody = $('#bulk_identities_preview_tbody').empty();
                rows.forEach(function(item, index) {
                    if (item.detected_from === 'site') siteCount++;
                    else if (item.detected_from === 'civil_registry') civilCount++;
                    else notFoundCount++;
                    if (item.existing_same_sponsor) existingSameSponsorCount++;

                    const $tr = $('<tr>');
                    $tr.append($('<td>').text(index + 1));
                    $tr.append($('<td class="font-monospace">').text(item.identity || ''));

                    const $statusTd = $('<td>');
                    if (item.detected_from === 'site') {
                        $statusTd.append($('<span class="badge badge-light-success me-1">').text('موجود بالموقع'));
                    } else if (item.detected_from === 'civil_registry') {
                        $statusTd.append($('<span class="badge badge-light-info me-1">').text('السجل المدني'));
                    } else {
                        $statusTd.append($('<span class="badge badge-light-danger me-1">').text('غير موجود'));
                    }
                    if (item.existing_same_sponsor) {
                        $statusTd.append($('<span class="badge badge-light-warning">').text('مكرر لدى نفس المؤسسة'));
                    }
                    $tr.append($statusTd);
                    $tr.append($('<td>').text(item.person_type_label || ''));
                    $tr.append($('<td>').text(item.name || '-'));
                    $tr.append($('<td>').text(item.guardian_name || '-'));
                    $tr.append($('<td class="font-monospace">').text(item.file_number || '-'));
                    $tbody.append($tr);
                });

                const $badges = $('#bulk_identities_summary_badges').empty();
                [
                    ['الإجمالي الصالح: ' + rows.length, 'badge-light-primary'],
                    ['موجود بالموقع: ' + siteCount, 'badge-light-success'],
                    ['السجل المدني: ' + civilCount, 'badge-light-info'],
                    ['مكرر لنفس المؤسسة: ' + existingSameSponsorCount, 'badge-light-warning'],
                    ['غير موجود: ' + notFoundCount, 'badge-light-danger'],
                    ['مكرر بالنص: ' + duplicateInputLines.length, 'badge-light-secondary'],
                    ['أسطر غير صالحة: ' + invalidLines.length, 'badge-light-dark'],
                ].forEach(function(pair) {
                    $badges.append($('<span>').addClass('badge fs-7 ' + pair[1]).text(pair[0]));
                });

                const $warnings = $('#bulk_identities_warnings').empty();
                const warningLines = [];
                invalidLines.forEach(function(inv) {
                    warningLines.push('سطر ' + inv.line + ' (' + inv.raw + '): ' + inv.reason);
                });
                duplicateInputLines.forEach(function(dup) {
                    warningLines.push('سطر ' + dup.line + ' (' + dup.identity + '): رقم هوية مكرر في القائمة وسيُعالج مرة واحدة');
                });
                if (warningLines.length > 0) {
                    warningLines.forEach(function(msg) {
                        $warnings.append($('<div>').text(msg));
                    });
                    $warnings.prop('hidden', false);
                } else {
                    $warnings.prop('hidden', true);
                }

                $('#bulk_identities_preview').prop('hidden', false);
                if (rows.length > 0) {
                    $('#submit_bulk_identities_btn').show();
                } else {
                    $('#submit_bulk_identities_btn').hide();
                }
            }

            $('#check_bulk_identities_btn').on('click', function() {
                if (sponsorshipImportPending) {
                    return;
                }
                const sponsorId = $('#bulk_identities_sponsor_id').val();
                const typeId = $('#bulk_identities_type_id').val();
                const statusId = $('#bulk_identities_status_id').val();
                const identitiesText = ($('#bulk_identities_text').val() || '').trim();

                if (!sponsorId || !typeId || !statusId || !identitiesText) {
                    Swal.fire({ icon: 'warning', title: 'تنبيه', text: 'يرجى اختيار المؤسسة ونوع الكفالة وحالة الكفالة وإدخال أرقام الهويات.' });
                    return;
                }

                const $btn = $(this);
                $btn.prop('disabled', true);
                resetBulkIdentitiesPreview();

                $.ajax({
                    url: "{{ route('admin.sponsorships.import-identities') }}",
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sponsor_id: sponsorId,
                        sponsorship_type_id: typeId,
                        sponsorship_status_id: statusId,
                        default_person_type: $('#bulk_identities_default_person_type').val(),
                        identities_text: identitiesText,
                        check_only: 1,
                    },
                    success: function(response) {
                        renderBulkIdentitiesPreview(response);
                    },
                    error: function(xhr) {
                        if (xhr.responseJSON && xhr.responseJSON.identities_meta) {
                            renderBulkIdentitiesPreview(xhr.responseJSON);
                        }
                        Swal.fire({
                            icon: 'error',
                            title: 'تعذر الفحص',
                            text: xhr.responseJSON?.message || 'حدث خطأ أثناء فحص الهويات',
                        });
                    },
                    complete: function() {
                        $btn.prop('disabled', sponsorshipImportPending);
                    },
                });
            });

            $('#submit_bulk_identities_btn').on('click', function() {
                if (sponsorshipImportPending) {
                    return;
                }
                const sponsorId = $('#bulk_identities_sponsor_id').val();
                const typeId = $('#bulk_identities_type_id').val();
                const statusId = $('#bulk_identities_status_id').val();
                const identitiesText = ($('#bulk_identities_text').val() || '').trim();

                if (!sponsorId || !typeId || !statusId || !identitiesText) {
                    Swal.fire({ icon: 'warning', title: 'تنبيه', text: 'يرجى استكمال الحقول المطلوبة.' });
                    return;
                }

                sponsorshipImportId = null;
                sponsorshipImportNotified = false;
                sponsorshipImportResult = null;
                $('#sponsorship_import_result, #sponsorship_import_report').prop('hidden', true);

                const $btn = $(this);
                $btn.prop('disabled', true);
                $('#check_bulk_identities_btn').prop('disabled', true);

                $.ajax({
                    url: "{{ route('admin.sponsorships.import-identities') }}",
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sponsor_id: sponsorId,
                        sponsorship_type_id: typeId,
                        sponsorship_status_id: statusId,
                        default_person_type: $('#bulk_identities_default_person_type').val(),
                        identities_text: identitiesText,
                        check_only: 0,
                    },
                    success: function(response) {
                        if (response.success && response.import_id) {
                            sponsorshipImportId = response.import_id;
                            sponsorshipImportPending = true;
                            $('#bulkAddIdentitiesModal').modal('hide');
                            $('#sponsorship_background_import').prop('hidden', false);
                            $('#sponsorship_background_status').text('بانتظار الوركر');
                            pollSponsorshipImport(true);
                        } else {
                            Swal.fire({ icon: 'error', title: 'فشلت الإضافة', text: response.message || 'تعذر بدء عملية الإضافة' });
                        }
                    },
                    error: function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: 'فشلت الإضافة',
                            text: xhr.responseJSON?.message || 'حدث خطأ أثناء إرسال الهويات للإضافة',
                        });
                    },
                    complete: function() {
                        if (!sponsorshipImportPending) {
                            $btn.prop('disabled', false);
                            $('#check_bulk_identities_btn').prop('disabled', false);
                        }
                    },
                });
            });

            $('#bulkAddIdentitiesModal').on('hidden.bs.modal', function() {
                $('#bulkAddIdentitiesForm')[0].reset();
                $('#bulk_identities_sponsor_id, #bulk_identities_type_id, #bulk_identities_status_id').val('').trigger('change');
                $('#bulk_identities_default_person_type').val('family_member');
                updateBulkIdentitiesCounter();
                resetBulkIdentitiesPreview();
                cleanupModalBackdrop();
            });

            // ====================================================================
            // معالج زر اعتماد الحساب البنكي
            // ====================================================================
            $(document).on('click', '.approve-bank-account-btn', function(e) {
                e.preventDefault();

                const $btn = $(this);
                const accountId = $btn.data('account-id');
                const guardianFileId = $btn.data('guardian-file-id');

                // تعطيل الزر مؤقتاً
                $btn.prop('disabled', true);
                const originalHtml = $btn.html();
                $btn.html('<i class="fas fa-spinner fa-spin me-1"></i>جاري الاعتماد...');

                $.ajax({
                    url: '{{ route("admin.records.management.approveBankAccount") }}',
                    type: 'POST',
                    data: {
                        account_id: accountId,
                        guardian_file_id: guardianFileId,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        if (response.success) {
                            // تحديث جميع الأزرار: إعادتها للحالة الافتراضية (غير معتمد)
                            $('.bank-account-card').each(function() {
                                const $otherBtn = $(this).find('.approve-bank-account-btn');
                                $otherBtn.removeClass('btn-dark-green').addClass('btn-outline-success');
                                $otherBtn.html('<i class="fas fa-check me-1"></i>اعتماد الحساب');
                                $otherBtn.prop('disabled', false);
                            });

                            // تحديث الزر الحالي فقط (أخضر غامق ومعطل)
                            $btn.removeClass('btn-outline-success').addClass('btn-dark-green');
                            $btn.html('<i class="fas fa-check-circle me-1"></i>حساب معتمد');
                            $btn.prop('disabled', true);

                            // عرض رسالة نجاح
                            Swal.fire({
                                icon: 'success',
                                title: 'تم الاعتماد',
                                text: response.message,
                                timer: 2000,
                                showConfirmButton: false
                            });
                        } else {
                            $btn.html(originalHtml);
                            $btn.prop('disabled', false);

                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ',
                                text: response.message || 'حدث خطأ أثناء اعتماد الحساب'
                            });
                        }
                    },
                    error: function(xhr) {
                        $btn.html(originalHtml);
                        $btn.prop('disabled', false);

                        Swal.fire({
                            icon: 'error',
                            title: 'خطأ',
                            text: 'حدث خطأ أثناء اعتماد الحساب البنكي'
                        });
                    }
                });
            });
        });
    </script>
@endpush
