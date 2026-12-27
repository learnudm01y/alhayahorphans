@extends('admin.dashboard.toolbars.index')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-6">
        <h1 class="h3 fw-bold">
            <i class="fas fa-search-plus me-2 text-primary"></i>
            فحص المرفقات
        </h1>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-light">
            <i class="fas fa-arrow-right me-2"></i>رجوع
        </a>
    </div>

    <ul class="nav nav-tabs nav-tabs-solid nav-tabs-line-border-2 border-primary mb-5" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#duplicates-tab" type="button" role="tab">
                <i class="fas fa-copy me-2"></i>الملفات المكررة
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" id="face-matching-tab-btn" data-bs-toggle="tab" data-bs-target="#face-matching-tab" type="button" role="tab">
                <i class="fas fa-user-check me-2"></i>فحص تطابق الوجوه
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#dup-paths-tab" type="button" role="tab">
                <i class="fas fa-file-export me-2"></i>الروابط المكررة للمسار
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#broken-links-tab" type="button" role="tab">
                <i class="fas fa-unlink me-2"></i>الروابط المكسورة
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#persons-tab" type="button" role="tab">
                <i class="fas fa-users me-2"></i>المعيلين والأفراد والمتوفين
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#dup-guardians-tab" type="button" role="tab">
                <i class="fas fa-user-friends me-2"></i>المعيلون المكررون
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#dup-persons-tab" type="button" role="tab">
                <i class="fas fa-users me-2"></i>الأفراد المكررون
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#deceased-members-tab" type="button" role="tab">
                <i class="fas fa-user-slash me-2"></i>المتوفون المسجلون كأفراد
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#orphan-tab" type="button" role="tab">
                <i class="fas fa-file-upload me-2"></i>ملفات بدون سجل
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#missing-guardians-tab" type="button" role="tab">
                <i class="fas fa-user-shield me-2"></i>بيانات المعيلين
            </button>
        </li>
    </ul>

    <div class="tab-content">
        {{-- ===== تبويب المكررات ===== --}}
        <div class="tab-pane fade show active" id="duplicates-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-copy me-2 text-warning"></i>
                        كشف المكررات حسب رقم الهوية + نوع الوثيقة
                    </h5>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" id="btn-find-duplicates">
                            <i class="fas fa-search me-2"></i>بدء الفحص
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="duplicates-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص المكررات...</p>
                    </div>

                    <div id="duplicates-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="dup-total-groups">0</h3>
                                        <small class="text-muted">مجموعات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="dup-total-count">0</h3>
                                        <small class="text-muted">إجمالي السجلات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="dup-total-delete">0</h3>
                                        <small class="text-muted">للحذف</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="dup-selected-count">0</h3>
                                        <small class="text-muted">محددة للحذف</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-4">
                            <button class="btn btn-danger" id="btn-delete-selected">
                                <i class="fas fa-trash me-2"></i>حذف المحددة
                            </button>
                            <button class="btn btn-warning" id="btn-delete-keep-newest">
                                <i class="fas fa-clock me-2"></i>حذف القديم (الاحتفاظ بالأحدث)
                            </button>
                            <button class="btn btn-outline-warning" id="btn-delete-keep-oldest">
                                <i class="fas fa-history me-2"></i>حذف الجديد (الاحتفاظ بالأقدم)
                            </button>
                            <button class="btn btn-outline-danger" id="btn-delete-keep-newest-doc">
                                <i class="fas fa-file-alt me-2"></i>حذف مكررات «وثيقة» و«بدون فحص» (الاحتفاظ بالأحدث)
                            </button>
                            <button class="btn btn-outline-secondary ms-auto" id="btn-select-none">
                                <i class="fas fa-times me-2"></i>إلغاء التحديد
                            </button>
                            <button class="btn btn-success" id="btn-export-duplicates">
                                <i class="fas fa-file-excel me-2"></i>تصدير CSV
                            </button>
                        </div>

                        <div id="duplicates-container"></div>

                        <div class="text-center mt-4" id="dup-load-more-section" style="display:none;">
                            <p class="text-muted mb-2" id="dup-page-info"></p>
                            <button class="btn btn-outline-primary" id="btn-load-more-duplicates">
                                <i class="fas fa-arrow-down me-2"></i>تحميل المزيد
                            </button>
                        </div>
                    </div>

                    <div id="duplicates-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-copy text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لاكتشاف المكررات</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب فحص تطابق الوجوه ===== --}}
        <div class="tab-pane fade" id="face-matching-tab" role="tabpanel">
            @include('admin.dashboard.attachment-audit.face-matching-panel')
        </div>

        {{-- ===== تبويب الروابط المكررة للمسار ===== --}}
        <div class="tab-pane fade" id="dup-paths-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-file-export me-2 text-info"></i>
                        كشف المكررات حسب المسار (نفس الملف مسجل أكثر من مرة)
                    </h5>
                    <button class="btn btn-primary" id="btn-find-dup-paths">
                        <i class="fas fa-search me-2"></i>بدء الفحص
                    </button>
                </div>
                <div class="card-body">
                    <div id="dup-paths-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص المكررات حسب المسار...</p>
                    </div>

                    <div id="dup-paths-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-4">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="dp-groups">0</h3>
                                        <small class="text-muted">مجموعات مكررة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="dp-total">0</h3>
                                        <small class="text-muted">إجمالي السجلات المكررة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="dp-to-delete">0</h3>
                                        <small class="text-muted">قابل للحذف</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="dup-paths-list"></div>
                    </div>

                    <div id="dup-paths-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-file-export text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لاكتشاف المكررات حسب المسار</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب الروابط المكسورة ===== --}}
        <div class="tab-pane fade" id="broken-links-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-unlink me-2 text-danger"></i>
                        فحص صحة روابط المرفقات
                    </h5>
                    <button class="btn btn-primary" id="btn-check-broken">
                        <i class="fas fa-search me-2"></i>بدء الفحص
                    </button>
                </div>
                <div class="card-body">
                    <div id="broken-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص الروابط...</p>
                    </div>

                    <div id="broken-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="brk-total">0</h3>
                                        <small class="text-muted">إجمالي المرفقات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-success border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-success mb-0" id="brk-valid">0</h3>
                                        <small class="text-muted">سليمة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="brk-broken">0</h3>
                                        <small class="text-muted">مكسورة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-secondary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-secondary mb-0" id="brk-skipped">0</h3>
                                        <small class="text-muted">بدون مسار</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2 mb-4">
                            <button class="btn btn-danger" id="btn-delete-all-broken">
                                <i class="fas fa-trash-alt me-2"></i>حذف كل الروابط المكسورة
                            </button>
                            <button class="btn btn-success" id="btn-export-broken">
                                <i class="fas fa-file-excel me-2"></i>تصدير CSV
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width:40px;">
                                            <input type="checkbox" id="select-all-broken" class="form-check-input">
                                        </th>
                                        <th class="text-center">ID</th>
                                        <th>رقم الهوية</th>
                                        <th>الاسم</th>
                                        <th>اسم الملف</th>
                                        <th>المسار</th>
                                        <th class="text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody id="broken-tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div id="broken-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-check-circle text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" للتحقق من صحة الروابط</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب المعيلين والأفراد والمتوفين ===== --}}
        <div class="tab-pane fade" id="persons-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-users me-2 text-info"></i>
                        فحص بيانات المعيلين والأفراد والمتوفين
                    </h5>
                    <button class="btn btn-primary" id="btn-find-persons">
                        <i class="fas fa-search me-2"></i>بدء الفحص
                    </button>
                </div>
                <div class="card-body">
                    <div id="persons-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص البيانات...</p>
                    </div>

                    <div id="persons-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="prs-total">0</h3>
                                        <small class="text-muted">إجمالي الأشخاص</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-success border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-success mb-0" id="prs-with">0</h3>
                                        <small class="text-muted">لديهم مرفقات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="prs-without">0</h3>
                                        <small class="text-muted">بدون مرفقات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="prs-in-spons">0</h3>
                                        <small class="text-muted">موجود في الكفالات</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2 mb-4">
                            <button class="btn btn-success" id="btn-export-persons">
                                <i class="fas fa-file-excel me-2"></i>تصدير Excel
                            </button>
                        </div>

                        <div class="row g-4 mb-4">
                            <div class="col-lg-6">
                                <div class="card border-danger border-2 h-100">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <strong>متوفون مكررون في جدول المتوفين</strong>
                                        <span class="badge badge-danger" id="prs-deceased-duplicate-count">0</span>
                                    </div>
                                    <div class="table-responsive" style="max-height:300px;">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead><tr><th>الهوية</th><th>الدور</th><th>الصفوف</th><th>إجراء</th></tr></thead>
                                            <tbody id="prs-deceased-duplicates"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="card border-warning border-2 h-100">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <strong>متوفون غير مرتبطين بملف معيل</strong>
                                        <span class="badge badge-warning" id="prs-deceased-unlinked-count">0</span>
                                    </div>
                                    <div class="table-responsive" style="max-height:300px;">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead><tr><th>الهوية</th><th>الدور</th><th>ملف الوفاة</th><th>إجراء</th></tr></thead>
                                            <tbody id="prs-deceased-unlinked"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width:50px;">#</th>
                                        <th>رقم الهوية</th>
                                        <th>الاسم الكامل</th>
                                        <th>نوع الشخص</th>
                                        <th class="text-center">موجود في الكفالات</th>
                                        <th class="text-center">عدد المرفقات</th>
                                    </tr>
                                </thead>
                                <tbody id="persons-tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div id="persons-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-users text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لفحص بيانات المعيلين والأفراد والمتوفين</p>
                    </div>

                    <div class="text-center mt-4" id="prs-load-more-section" style="display:none;">
                        <p class="text-muted mb-2" id="prs-page-info"></p>
                        <button class="btn btn-outline-primary" id="btn-load-more-persons">
                            <i class="fas fa-arrow-down me-2"></i>تحميل المزيد
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب المعيلين المكررين ===== --}}
        <div class="tab-pane fade" id="dup-guardians-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-user-friends me-2 text-danger"></i>
                        كشف ودمج ملفات المعيلين المكررة
                    </h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" id="btn-find-dup-guardians">
                            <i class="fas fa-search me-2"></i>بدء الفحص
                        </button>
                        <button class="btn btn-danger" id="btn-merge-all-guardians" style="display:none;">
                            <i class="fas fa-object-union me-2"></i>دمج الكل
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="alert alert-warning py-2 px-3 mb-4">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        الدمج ينقل كل السجلات المرتبطة بالملفات المكررة (الكفالات، الأفراد، المتوفون، الحسابات البنكية، حقول البوابة، المرفقات)
                        إلى الملف المختار، ثم يحذف بقية ملفات المعيل. لا يمكن التراجع عن العملية.
                    </div>

                    <div id="dupg-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted" id="dupg-loading-text">جاري فحص المعيلين...</p>
                    </div>

                    <div id="dupg-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="dupg-total-groups">0</h3>
                                        <small class="text-muted">معيل مكرر</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="dupg-total-rows">0</h3>
                                        <small class="text-muted">إجمالي الملفات</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="dupg-total-merge">0</h3>
                                        <small class="text-muted">ملفات سيتم دمجها</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="dupg-total-links">0</h3>
                                        <small class="text-muted">سجلات مرتبطة</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="dupg-container"></div>
                    </div>

                    <div id="dupg-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-user-friends text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لاكتشاف المعيلين الذين يملكون أكثر من ملف</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب الأفراد المكررين (re_people) ===== --}}
        <div class="tab-pane fade" id="dup-persons-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-users me-2 text-danger"></i>
                        كشف الأفراد المكررين (جدول re_people)
                    </h5>
                    <button class="btn btn-primary" id="btn-find-dup-persons">
                        <i class="fas fa-search me-2"></i>بدء الفحص
                    </button>
                </div>
                <div class="card-body">
                    <div class="alert alert-info py-2 px-3 mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        الفحص يجمّع حسب رقم الهوية فقط ويعرض جميع الملفات التي يظهر فيها هذا الهوية.
                        الحذف يزيل صف الأفراد المكرر فقط مع <b>الحفاظ على المرفقات</b> (المرفقات والكفالات مرتبطة برقم الهوية لا بمعرّف الصف)،
                        ويُبقي دائماً الصف الأقدم في كل هوية.
                    </div>

                    <div id="dupp-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص الأفراد المكررين...</p>
                    </div>

                    <div id="dupp-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="dupp-total-groups">0</h3>
                                        <small class="text-muted">فرد مكرر</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="dupp-total-rows">0</h3>
                                        <small class="text-muted">إجمالي الصفوف</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="dupp-total-extra">0</h3>
                                        <small class="text-muted">صفوف زائدة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="dupp-total-files">0</h3>
                                        <small class="text-muted">ملفات متأثرة</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="dupp-container"></div>
                    </div>

                    <div id="dupp-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-users text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لاكتشاف الأفراد المسجلين أكثر من مرة بنفس الملف والهوية</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب الملفات بدون سجل ===== --}}
        <div class="tab-pane fade" id="orphan-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-file-upload me-2 text-success"></i>
                        الملفات الموجودة على القرص بدون سجل في قاعدة البيانات
                    </h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" id="btn-find-orphan">
                            <i class="fas fa-search me-2"></i>بدء الفحص
                        </button>
                        <button class="btn btn-success" id="btn-add-all-orphan" style="display:none;">
                            <i class="fas fa-plus-circle me-2"></i>إضافة الكل
                        </button>
                        <button class="btn btn-info" id="btn-add-selected-orphan" style="display:none;">
                            <i class="fas fa-plus me-2"></i>إضافة المحدد
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="orphan-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted" id="orphan-loading-text">جاري فحص الملفات على القرص...</p>
                        <div class="progress mt-3" style="height: 6px; max-width: 400px; margin: 0 auto;">
                            <div id="orphan-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
                        </div>
                    </div>

                    <div id="orphan-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-primary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-primary mb-0" id="orph-total-disk">0</h3>
                                        <small class="text-muted">إجمالي الملفات على القرص</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-success border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-success mb-0" id="orph-in-db">0</h3>
                                        <small class="text-muted">مسجلة في DB</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="orph-count">0</h3>
                                        <small class="text-muted">بدون سجل</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="orph-added">0</h3>
                                        <small class="text-muted">تمت إضافتها</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-striped">
                                <thead class="table-dark">
                                    <tr>
                                        <th class="text-center" style="width:40px;">
                                            <input type="checkbox" id="select-all-orphan" class="form-check-input">
                                        </th>
                                        <th class="text-center">#</th>
                                        <th>مسار الملف</th>
                                        <th class="text-center">الحجم</th>
                                        <th class="text-center">النوع</th>
                                        <th class="text-center">رقم الهوية</th>
                                        <th>الاسم</th>
                                        <th class="text-center">رقم الملف</th>
                                        <th class="text-center">النوع (ID)</th>
                                        <th class="text-center">الإجراء</th>
                                    </tr>
                                </thead>
                                <tbody id="orphan-tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div id="orphan-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-file-upload text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" للبحث عن الملفات بدون سجل</p>
                    </div>

                    <div class="text-center mt-4" id="orphan-load-more-section" style="display:none;">
                        <p class="text-muted mb-2" id="orphan-page-info"></p>
                        <button class="btn btn-outline-primary" id="btn-load-more-orphan">
                            <i class="fas fa-arrow-down me-2"></i>تحميل المزيد
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب بيانات المعيلين (كشف الكفالات بدون معيل متطابق) ===== --}}
        <div class="tab-pane fade" id="missing-guardians-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-user-shield me-2 text-primary"></i>
                        كشف الكفالات بدون بيانات معيل متطابقة
                    </h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" id="btn-find-missing-guardians">
                            <i class="fas fa-search me-2"></i>فحص المعيلين
                        </button>
                        <button class="btn btn-warning" id="btn-fix-all-guardians" style="display:none;">
                            <i class="fas fa-tools me-2"></i>إصلاح الكل (كل الحالات)
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="alert alert-info py-2 px-3 mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        يُفحص هذا القسم الكفالات التي يكون فيها <b>رقم هوية المعيل فارغاً</b> أو
                        <b>غير موجود في جدول المعيلين (data)</b>.
                        كما يتحقق من <b>تطابق رقم ملف المعيل</b> مع ملف المعيل المسجّل لهذا الفرد في سجل الأسرة
                        (<code>re_people</code>) ومع رقم ملف صاحب هوية المعيل في <code>data</code>، ويكشف:
                        تعارض ملف المعيل، هوية معيل تخص ملفاً آخر، أو غياب رقم ملف المعيل.
                        عند تعذّر إيجاد المعيل في <code>data</code> يُبحث عن <b>هوية المكفول في جدول المتوفين</b>
                        (<code>dead_people</code>) ثم يُطابق <b>رقم ملف المتوفى</b> مع رقم الملف في <code>data</code>؛
                        فإن عُثر على معيل تتم إضافته، وإلا يتم تخطي الكفالة.
                        زر <b>إصلاح الكل</b> يعمل على كل الصفوف الظاهرة في الجدول بجميع حالاتها
                        (بما فيها «لا يوجد رقم ملف معيل»، «تعارض ملف المعيل»، «هوية تخص ملفاً آخر»)
                        ويعيد ربط الكفالة بأحدث ملف للمعيل ويحدّث الهوية والاسم.
                        أما زر <b>إصلاح</b> في كل صف فيتيح إدخال هوية المعيل يدوياً عند تعذّر المطابقة التلقائية.
                    </div>

                    <div id="mg-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted" id="mg-loading-text">جاري فحص بيانات المعيلين...</p>
                    </div>

                    <div id="mg-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="mg-total">0</h3>
                                        <small class="text-muted">كفالة بدون معيل متطابق</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="mg-empty-identity">0</h3>
                                        <small class="text-muted">هوية المعيل فارغة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-secondary border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-secondary mb-0" id="mg-not-found">0</h3>
                                        <small class="text-muted">هوية غير موجودة في جدول data</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-success border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-success mb-0" id="mg-auto-fixable">0</h3>
                                        <small class="text-muted">قابل للإصلاح التلقائي</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-4 mb-4">
                            <div class="col-md-4">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="mg-file-mismatch">0</h3>
                                        <small class="text-muted">ملف المعيل في سجل الأسرة يخالف رابط الكفالة</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="mg-other-file">0</h3>
                                        <small class="text-muted">هوية المعيل تخص ملفاً آخر في data</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="mg-file-missing">0</h3>
                                        <small class="text-muted">لا يوجد رقم ملف معيل في الكفالة</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="mg-container"></div>
                    </div>

                    <div id="mg-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-user-shield text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "فحص المعيلين" للكشف عن الكفالات بدون بيانات معيل متطابقة</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== تبويب المتوفين المسجلين كأفراد ===== --}}
        <div class="tab-pane fade" id="deceased-members-tab" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="fw-bold mb-0">
                        <i class="fas fa-user-slash me-2 text-danger"></i>
                        المتوفون المسجلون أيضاً في جدول الأفراد
                    </h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-danger" id="btn-delete-deceased-members" style="display:none;">
                            <i class="fas fa-trash-alt me-2"></i>حذف جماعي من الأفراد
                            <span class="badge bg-white text-danger ms-1" id="dm-selected-count">0</span>
                        </button>
                        <button class="btn btn-primary" id="btn-find-deceased-members">
                            <i class="fas fa-search me-2"></i>بدء الفحص
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="alert alert-info py-2 px-3 mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        يكشف كل متوفى (أب / أم / متوفى إضافي) له صف أيضاً في <b>الأفراد</b>، في أي ملف.
                        الحذف يزيل صف الأفراد فقط مع <b>الحفاظ على المرفقات</b> والكفالات وسجلات المتوفين كما هي.
                        <br>
                        الصفوف التي <b>لا يطابق اسمها اسم المتوفى</b> تُستثنى من الحذف الجماعي وتبقى في قسم المراجعة اليدوية أدناه.
                    </div>

                    <div id="dm-loading" class="text-center py-10" style="display:none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">جاري فحص المتوفين المسجلين كأفراد...</p>
                    </div>

                    <div id="dm-stats" style="display:none;">
                        <div class="row g-4 mb-4">
                            <div class="col-md-3">
                                <div class="card border-danger border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-danger mb-0" id="dm-total-rows">0</h3>
                                        <small class="text-muted">صف متوفى في الأفراد</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-success border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-success mb-0" id="dm-total-deletable">0</h3>
                                        <small class="text-muted">مطابق الاسم (قابل للحذف)</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-warning border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-warning mb-0" id="dm-total-review">0</h3>
                                        <small class="text-muted">للمراجعة اليدوية</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card border-info border-2">
                                    <div class="card-body text-center py-3">
                                        <h3 class="fw-bold text-info mb-0" id="dm-total-files">0</h3>
                                        <small class="text-muted">ملفات متأثرة</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-warning py-2 px-3 mb-4" id="dm-warning" style="display:none;">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <span id="dm-warning-text"></span>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <h6 class="fw-bold mb-0">
                                <i class="fas fa-check-double me-2 text-success"></i>
                                صفوف مطابقة الاسم — محددة افتراضياً للحذف الجماعي
                            </h6>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="dm-select-all" checked>
                                <label class="form-check-label fw-bold" for="dm-select-all">تحديد الكل</label>
                            </div>
                        </div>

                        <div id="dm-container" class="table-responsive"></div>

                        <div id="dm-review-section" class="mt-5" style="display:none;">
                            <div class="alert alert-danger py-2 px-3 mb-3">
                                <i class="fas fa-hand-paper me-2"></i>
                                <b>مراجعة يدوية مطلوبة.</b>
                                هذه صفوف هويتها تطابق متوفى لكن <b>اسمها مختلف</b>، وقد تكون لأفراد أحياء أُدخل رقم هوية المتوفى لهم خطأً.
                                <b>لا يوجد زر حذف لها</b> — افتح الملف وصحّح البيانات يدوياً.
                            </div>
                            <div id="dm-review-container" class="table-responsive"></div>
                        </div>
                    </div>

                    <div id="dm-empty" class="text-center py-10 text-muted">
                        <i class="fas fa-user-slash text-muted" style="font-size: 3rem;"></i>
                        <p class="mt-3">اضغط "بدء الفحص" لاكتشاف المتوفين المسجلين أيضاً في جدول الأفراد</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .dup-group-card { border: 2px solid #e0e0e0; border-radius: 12px; margin-bottom: 20px; overflow: hidden; transition: all 0.3s; }
    .dup-group-card:hover { border-color: #3699ff; box-shadow: 0 2px 8px rgba(54,153,255,0.15); }
    .dup-group-header { background: #f8f9fa; padding: 12px 20px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
    .dup-group-body { padding: 15px; }
    .dup-file-card { border: 2px solid #e0e0e0; border-radius: 10px; overflow: hidden; transition: all 0.2s; position: relative; cursor: pointer; height: 100%; }
    .dup-file-card:hover { border-color: #3699ff; box-shadow: 0 4px 12px rgba(54,153,255,0.2); }
    .dup-file-card.selected { border-color: #f64e60; background: #fff5f7; }
    .dup-checkbox { position: absolute; top: 8px; left: 8px; z-index: 3; width: 22px; height: 22px; cursor: pointer; accent-color: #f64e60; }
    .dup-thumb { width: 100%; height: 160px; object-fit: contain; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; cursor: pointer; }
    .dup-file-icon { width: 100%; height: 160px; display: flex; align-items: center; justify-content: center; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; font-size: 3rem; cursor: pointer; }
    .dup-file-info { padding: 10px 12px; font-size: 0.8rem; pointer-events: none; }
    .dup-file-info .name { font-weight: 600; word-break: break-all; margin-bottom: 4px; }
    .dup-file-info .meta { color: #999; }
    .dup-preview-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 9999; display: flex; align-items: center; justify-content: center; flex-direction: column; cursor: pointer; }
    .dup-preview-overlay img { max-width: 90vw; max-height: 80vh; object-fit: contain; border-radius: 8px; box-shadow: 0 4px 30px rgba(0,0,0,0.5); }
    .dup-preview-overlay .preview-info { color: #fff; margin-top: 15px; text-align: center; font-size: 0.95rem; }
    .dup-preview-overlay .preview-close { position: absolute; top: 20px; left: 20px; color: #fff; font-size: 2rem; cursor: pointer; background: rgba(255,255,255,0.15); border: none; border-radius: 50%; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; transition: background 0.2s; }
    .dup-preview-overlay .preview-close:hover { background: rgba(255,255,255,0.3); }
</style>

@push('scriptsCode')
<script>
$(document).ready(function() {

    // ===== تكوين CSRF عام =====
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    // ===== المتغيرات العامة =====
    let duplicatesData = [];
    let allDuplicatesGroups = [];
    let dupCurrentPage = 0;
    const DUP_PAGE_SIZE = 20;
    let brokenLinksData = [];
    let personsData = [];
    let allPersonsData = [];
    let prsCurrentPage = 0;
    const PRS_PAGE_SIZE = 50;
    let selectedForDelete = new Set();
    let orphanCurrentPage = 1;
    let orphanTotalPages = 0;
    let orphanTotalCount = 0;
    let orphanFilesDataMap = {};

    // ===== ثوابت =====
    const IMAGE_EXTS = ['jpg','jpeg','png','gif','webp','bmp'];
    const ORPHAN_IMAGE_EXTS = ['jpg','jpeg','png','gif','webp','bmp','heic','heif'];

    // ===== دوال مساعدة عامة =====
    function isImageFile(filename) {
        if (!filename) return false;
        const ext = filename.split('.').pop().toLowerCase();
        return IMAGE_EXTS.includes(ext);
    }

    function getFileUrl(filePath) {
        if (!filePath) return '';
        if (filePath.startsWith('storage/')) {
            return '/' + filePath;
        }
        if (filePath.includes(':')) {
            const parts = filePath.split('/');
            const fileName = parts.pop();
            const folder = parts.pop();
            return '/storage/uploads/' + folder + '/' + fileName;
        }
        if (/^(attachments|uploads|documents)\//.test(filePath)) {
            return '/storage/' + filePath;
        }
        return '/' + filePath;
    }

    function formatSize(bytes) {
        if (!bytes) return '0 B';
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function resetBtnSearch($btn) {
        $btn.prop('disabled', false).html('<i class="fas fa-search me-2"></i>بدء الفحص');
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    // تنزيل CSV عبر POST حتى لا تتجاوز البيانات الكبيرة حد طول الرابط (414)
    function downloadAuditCsv(type, rows) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route("attachment-audit.export") }}';
        form.style.display = 'none';
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = $('meta[name="csrf-token"]').attr('content');
        const typeInput = document.createElement('input');
        typeInput.type = 'hidden';
        typeInput.name = 'type';
        typeInput.value = type;
        const dataInput = document.createElement('input');
        dataInput.type = 'hidden';
        dataInput.name = 'data';
        dataInput.value = JSON.stringify(rows);
        form.appendChild(token);
        form.appendChild(typeInput);
        form.appendChild(dataInput);
        document.body.appendChild(form);
        form.submit();
        form.remove();
    }

    // ===== دوال حذف المرفقات =====
    function deleteAttachmentById(id) {
        return $.ajax({
            url: '{{ route("attachment-audit.broken-links.delete") }}',
            method: 'DELETE',
            data: { id: id }
        });
    }

    function deleteSequentially(ids, deleteFn, onProgress) {
        const deferred = $.Deferred();
        let deleted = 0;
        let i = 0;

        function next() {
            if (i >= ids.length) {
                deferred.resolve(deleted);
                return;
            }
            const id = ids[i];
            i++;
            deleteFn(id).then(function() {
                deleted++;
            }).always(function() {
                if (onProgress) onProgress(deleted, ids.length);
                next();
            });
        }
        next();
        return deferred.promise();
    }

    // ===== بناء FormData للملفات اليتيمة =====
    function buildOrphanFormData(files, offset) {
        const fd = new FormData();
        fd.append('_token', $('meta[name="csrf-token"]').attr('content'));
        files.forEach(function(file, i) {
            const prefix = 'files[' + (offset + i) + ']';
            fd.append(prefix + '[file_path]', file.file_path || '');
            fd.append(prefix + '[full_path]', file.full_path || '');
            fd.append(prefix + '[file_name]', file.file_name || '');
            fd.append(prefix + '[file_size]', file.file_size || 0);
            fd.append(prefix + '[extension]', file.extension || '');
            fd.append(prefix + '[folder]', file.folder || '');
            fd.append(prefix + '[identity_number]', file.identity_number || '');
            fd.append(prefix + '[doc_type_id]', file.doc_type_id || '');
            fd.append(prefix + '[file_id_number]', file.file_id_number || '');
        });
        return fd;
    }

    // =====================================================================
    // تبويب المكررات
    // =====================================================================
    $('#btn-find-duplicates').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#duplicates-loading').show();
        $('#duplicates-stats').hide();
        $('#duplicates-empty').hide();
        $('#dup-load-more-section').hide();
        $('#duplicates-container').empty();
        selectedForDelete.clear();
        updateSelectedCount();
        allDuplicatesGroups = [];
        dupCurrentPage = 0;

        $.ajax({
            url: '{{ route("attachment-audit.duplicates") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    duplicatesData = response.data.groups;
                    allDuplicatesGroups = response.data.groups;
                    renderDuplicatesStats(response.data);
                    renderDuplicatesPage();
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص المكررات', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#duplicates-loading').hide();
            }
        });
    });

    function renderDuplicatesStats(data) {
        if (data.total_groups === 0) {
            $('#duplicates-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد ملفات مكررة</p>'
            );
            return;
        }

        $('#dup-total-groups').text(data.total_groups);
        $('#dup-total-count').text(data.total_duplicates);
        $('#dup-total-delete').text(data.total_to_delete);
        $('#duplicates-stats').show();
    }

    function renderDuplicatesPage() {
        const start = dupCurrentPage * DUP_PAGE_SIZE;
        const end = Math.min(start + DUP_PAGE_SIZE, allDuplicatesGroups.length);
        const pageGroups = allDuplicatesGroups.slice(start, end);

        if (pageGroups.length === 0 && dupCurrentPage === 0) {
            $('#duplicates-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد ملفات مكررة</p>'
            );
            return;
        }

        const container = $('#duplicates-container');

        pageGroups.forEach(function(group, gi) {
            const globalGi = start + gi;
            let filesHtml = '';
            group.records.forEach(function(r) {
                const url = getFileUrl(r.file_path);
                const safeUrl = escapeHtml(url);
                const safeName = escapeHtml(r.stored_file_name || 'بدون اسم');
                const isSelected = selectedForDelete.has(r.id);
                const isImg = r.file_path && isImageFile(r.stored_file_name);
                const thumbContent = isImg
                    ? `<img src="${safeUrl}" class="dup-thumb" alt="" onerror="this.parentElement.innerHTML='<div class=\\'dup-file-icon\\'><i class=\\'fas fa-file\\'></i></div>'">`
                    : `<div class="dup-file-icon"><i class="fas ${isImageFile(r.stored_file_name) ? 'fa-file-image' : 'fa-file'}"></i></div>`;

                filesHtml += `
                    <div class="col-md-3 col-sm-4 col-6 mb-3">
                        <div class="dup-file-card ${isSelected ? 'selected' : ''}" data-id="${parseInt(r.id)}" data-group="${globalGi}" data-url="${safeUrl}" data-name="${safeName}" data-isimg="${isImg ? '1' : '0'}">
                            <input type="checkbox" class="dup-checkbox" data-id="${parseInt(r.id)}" ${isSelected ? 'checked' : ''}>
                            ${thumbContent}
                            <div class="dup-file-info">
                                <div class="name">${safeName}</div>
                                <div class="meta">
                                    ID: ${parseInt(r.id)} | ${formatSize(r.file_size)}
                                    ${r.created_at ? '<br>' + escapeHtml(r.created_at) : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });

            container.append(`
                <div class="dup-group-card">
                    <div class="dup-group-header">
                        <div>
                            <strong class="text-primary">الهوية: ${escapeHtml(group.person_identity_number)}</strong>
                            ${group.full_name ? '<span class="text-muted ms-2">— ' + escapeHtml(group.full_name) + '</span>' : ''}
                            <span class="badge bg-secondary ms-2">النوع: ${escapeHtml(group.file_type)}</span>
                            <span class="badge bg-warning ms-1">${parseInt(group.count)} سجلات</span>
                        </div>
                        <div>
                            <button class="btn btn-sm btn-outline-primary select-group-newest" data-group="${globalGi}" title="تحديد الأحدث للحذف">
                                <i class="fas fa-clock me-1"></i>تحديد الجديد للحذف
                            </button>
                            <button class="btn btn-sm btn-outline-warning select-group-oldest" data-group="${globalGi}" title="تحديد الأقدم للحذف">
                                <i class="fas fa-history me-1"></i>تحديد القديم للحذف
                            </button>
                        </div>
                    </div>
                    <div class="dup-group-body">
                        <div class="row">${filesHtml}</div>
                    </div>
                </div>
            `);
        });

        dupCurrentPage++;

        if (dupCurrentPage * DUP_PAGE_SIZE < allDuplicatesGroups.length) {
            const showing = Math.min(dupCurrentPage * DUP_PAGE_SIZE, allDuplicatesGroups.length);
            $('#dup-page-info').text('تم عرض ' + showing + ' من ' + allDuplicatesGroups.length + ' مجموعة');
            $('#dup-load-more-section').show();
        } else {
            $('#dup-page-info').text('تم عرض جميع المجموعات (' + allDuplicatesGroups.length + ')');
            $('#dup-load-more-section').hide();
        }
    }

    $('#btn-load-more-duplicates').on('click', function() {
        renderDuplicatesPage();
    });

    // معاينة الصور
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            $('.dup-preview-overlay').remove();
        }
    });

    $(document).on('click', '.dup-file-card', function(e) {
        if ($(e.target).hasClass('dup-checkbox')) return;
        const url = $(this).data('url');
        const name = $(this).data('name');
        const isImg = $(this).data('isimg');
        if (isImg && url) {
            const overlay = $('<div class="dup-preview-overlay">');
            const closeBtn = $('<button class="preview-close" title="إغلاق">&times;</button>');
            const imgEl = $('<img>').attr('src', url).attr('alt', name || '');
            const infoEl = $('<div class="preview-info">').append($('<strong>').text(name || ''));
            overlay.append(closeBtn, imgEl, infoEl);
            overlay.on('click', function(ev) {
                if (ev.target === this || $(ev.target).hasClass('preview-close')) {
                    $(this).remove();
                }
            });
            $('body').append(overlay);
        } else if (url) {
            window.open(url, '_blank');
        }
    });

    // تحديد المكررات
    $(document).on('change', '.dup-checkbox', function() {
        const id = parseInt($(this).data('id'));
        const $card = $(this).closest('.dup-file-card');
        if ($(this).is(':checked')) {
            selectedForDelete.add(id);
            $card.addClass('selected');
        } else {
            selectedForDelete.delete(id);
            $card.removeClass('selected');
        }
        updateSelectedCount();
    });

    function updateSelectedCount() {
        $('#dup-selected-count').text(selectedForDelete.size);
    }

    $(document).on('click', '.select-group-newest', function(e) {
        e.stopPropagation();
        const gi = parseInt($(this).data('group'));
        const group = duplicatesData[gi];
        if (!group) return;
        for (let i = 1; i < group.records.length; i++) {
            selectedForDelete.add(group.records[i].id);
        }
        refreshGroupSelection(gi);
        updateSelectedCount();
    });

    $(document).on('click', '.select-group-oldest', function(e) {
        e.stopPropagation();
        const gi = parseInt($(this).data('group'));
        const group = duplicatesData[gi];
        if (!group) return;
        for (let i = 0; i < group.records.length - 1; i++) {
            selectedForDelete.add(group.records[i].id);
        }
        refreshGroupSelection(gi);
        updateSelectedCount();
    });

    function refreshGroupSelection(gi) {
        $(`.dup-file-card[data-group="${gi}"]`).each(function() {
            const id = parseInt($(this).data('id'));
            const isSelected = selectedForDelete.has(id);
            $(this).toggleClass('selected', isSelected);
            $(this).find('.dup-checkbox').prop('checked', isSelected);
        });
    }

    // حذف المكررات
    $('#btn-delete-selected').on('click', function() {
        if (selectedForDelete.size === 0) {
            Swal.fire('تنبيه', 'لم تحدد أي ملف للحذف', 'info');
            return;
        }
        Swal.fire({
            title: 'حذف المحدد؟',
            html: `سيتم حذف <strong>${selectedForDelete.size}</strong> ملف`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
        }).then(result => {
            if (result.isConfirmed) {
                deleteMultiple(Array.from(selectedForDelete));
            }
        });
    });

    $('#btn-delete-keep-newest').on('click', function() {
        const allOldIds = [];
        duplicatesData.forEach(function(g) {
            for (let i = 0; i < g.records.length - 1; i++) {
                allOldIds.push(g.records[i].id);
            }
        });
        if (allOldIds.length === 0) return;
        Swal.fire({
            title: 'حذف القديم؟',
            html: `سيتم حذف <strong>${allOldIds.length}</strong> ملف قديم والاحتفاظ بالأحدث في كل مجموعة`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف القديم',
        }).then(result => {
            if (result.isConfirmed) {
                deleteMultiple(allOldIds);
            }
        });
    });

    $('#btn-delete-keep-oldest').on('click', function() {
        const allNewIds = [];
        duplicatesData.forEach(function(g) {
            for (let i = 1; i < g.records.length; i++) {
                allNewIds.push(g.records[i].id);
            }
        });
        if (allNewIds.length === 0) return;
        Swal.fire({
            title: 'حذف الجديد؟',
            html: `سيتم حذف <strong>${allNewIds.length}</strong> ملف جديد والاحتفاظ بالأقدم في كل مجموعة`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف الجديد',
        }).then(result => {
            if (result.isConfirmed) {
                deleteMultiple(allNewIds);
            }
        });
    });

    $('#btn-delete-keep-newest-doc').on('click', function() {
        const idsToDelete = [];
        let groupsCount = 0;
        duplicatesData.forEach(function(g) {
            if (g.file_type_nature !== 'document' && g.file_type_nature !== 'none') return;
            groupsCount++;
            for (let i = 0; i < g.records.length - 1; i++) {
                idsToDelete.push(g.records[i].id);
            }
        });
        if (idsToDelete.length === 0) {
            Swal.fire('تنبيه', 'لا توجد مكررات لأنواع طبيعتها «وثيقة» أو «بدون فحص»', 'info');
            return;
        }
        Swal.fire({
            title: 'حذف مكررات «وثيقة» و«بدون فحص»؟',
            html: `سيتم حذف <strong>${idsToDelete.length}</strong> ملف قديم من <strong>${groupsCount}</strong> مجموعة من أنواع طبيعتها «وثيقة» أو «بدون فحص»، والاحتفاظ بالأحدث في كل مجموعة`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف القديم',
        }).then(result => {
            if (result.isConfirmed) {
                deleteMultiple(idsToDelete);
            }
        });
    });

    function deleteMultiple(ids) {
        const total = ids.length;
        const BATCH_SIZE = 25;
        const stats = { deleted: 0, notFound: 0, failed: 0 };
        const chunks = [];
        for (let i = 0; i < total; i += BATCH_SIZE) {
            chunks.push(ids.slice(i, i + BATCH_SIZE));
        }

        Swal.fire({ title: 'جاري الحذف...', html: '<strong>0 / ' + total + '</strong>', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        function finish() {
            selectedForDelete.clear();
            updateSelectedCount();
            const summary = 'تم حذف ' + stats.deleted + ' من ' + total + ' ملف'
                + (stats.notFound > 0 ? ' — ' + stats.notFound + ' غير موجود' : '')
                + (stats.failed > 0 ? ' — فشل حذف ' + stats.failed : '');
            if (stats.failed > 0) {
                Swal.fire('انتهى الحذف بأخطاء', summary, 'warning');
            } else if (stats.notFound > 0) {
                Swal.fire('انتهى الحذف', summary, 'info');
            } else {
                Swal.fire('تم', summary, 'success');
            }
            $('#btn-find-duplicates').click();
        }

        function runBatch(index) {
            if (index >= chunks.length) {
                finish();
                return;
            }
            const batch = chunks[index];
            $.ajax({
                url: '{{ route("attachment-audit.duplicates.delete-batch") }}',
                method: 'DELETE',
                data: { ids: batch },
                success: function(response) {
                    const data = (response && response.data) ? response.data : {};
                    stats.deleted += parseInt(data.deleted_count || 0, 10);
                    stats.notFound += parseInt(data.not_found_count || 0, 10);
                    stats.failed += parseInt(data.failed_count || 0, 10);
                },
                error: function() {
                    stats.failed += batch.length;
                },
                complete: function() {
                    const processed = Math.min((index + 1) * BATCH_SIZE, total);
                    const htmlContainer = Swal.getHtmlContainer();
                    if (htmlContainer) {
                        htmlContainer.innerHTML = '<strong>' + processed + ' / ' + total + '</strong>';
                    }
                    runBatch(index + 1);
                }
            });
        }

        runBatch(0);
    }

    $('#btn-select-none').on('click', function() {
        selectedForDelete.clear();
        $('.dup-checkbox').prop('checked', false);
        $('.dup-file-card').removeClass('selected');
        updateSelectedCount();
    });

    $('#btn-export-duplicates').on('click', function() {
        if (duplicatesData.length === 0) {
            Swal.fire('تنبيه', 'لا توجد بيانات للتصدير', 'info');
            return;
        }
        let flatData = [];
        duplicatesData.forEach(g => g.records.forEach(r => flatData.push({...r, file_type: g.file_type})));
        downloadAuditCsv('duplicates', flatData);
    });

    // =====================================================================
    // تبويب الروابط المكررة للمسار
    // =====================================================================
    $('#btn-find-dup-paths').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#dup-paths-loading').show();
        $('#dup-paths-stats').hide();
        $('#dup-paths-empty').hide();

        $.ajax({
            url: '{{ route("attachment-audit.duplicate-paths") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    renderDupPaths(response.data);
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص المكررات', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#dup-paths-loading').hide();
            }
        });
    });

    function renderDupPaths(data) {
        if (data.total_groups === 0) {
            $('#dup-paths-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد مكررات حسب المسار</p>'
            );
            return;
        }

        $('#dp-groups').text(data.total_groups);
        $('#dp-total').text(data.total_duplicates);
        $('#dp-to-delete').text(data.total_to_delete);
        $('#dup-paths-stats').show();

        const container = $('#dup-paths-list').empty();

        data.groups.forEach(function(group, gi) {
            let filesHtml = '';
            group.records.forEach(function(r) {
                const isOldest = r.id === group.keep_id;
                filesHtml += `
                    <tr class="${isOldest ? 'table-success' : ''}">
                        <td class="text-center"><input type="checkbox" class="form-check-input dup-path-checkbox" data-id="${r.id}" ${isOldest ? 'disabled checked title="السجل الأقدم - يُحتفظ به"' : ''}></td>
                        <td class="text-center">${r.id}</td>
                        <td>${r.person_identity_number || '-'}</td>
                        <td>${r.full_name || '-'}</td>
                        <td>${r.stored_file_name || '-'}</td>
                        <td class="text-center">${r.file_type || '-'}</td>
                        <td class="text-center">${formatSize(r.file_size)}</td>
                        <td class="text-center">${isOldest ? '<span class="badge bg-success">الأقدم</span>' : '<span class="badge bg-danger">مكرر</span>'}</td>
                        <td class="text-center">
                            ${!isOldest ? '<button class="btn btn-sm btn-outline-danger delete-single-dup-path" data-id="' + r.id + '" title="حذف"><i class="fas fa-trash"></i></button>' : ''}
                        </td>
                    </tr>
                `;
            });

            container.append(`
                <div class="card mb-3 border-warning">
                    <div class="card-header bg-warning bg-opacity-10 d-flex justify-content-between align-items-center">
                        <div>
                            <strong>#${gi + 1}</strong> — <code class="text-muted">${group.file_path}</code>
                            <span class="badge bg-warning text-dark ms-2">${group.count} سجلات</span>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-sm btn-outline-danger delete-selected-dup-path" title="حذف المحدد">
                                <i class="fas fa-trash me-1"></i>حذف المحدد
                            </button>
                            <button class="btn btn-sm btn-outline-danger delete-dup-path-group" data-filepath="${group.file_path}" title="حذف المكررات والاحتفاظ بالأقدم">
                                <i class="fas fa-trash me-1"></i>حذف المكررات
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:40px"><input type="checkbox" class="form-check-input select-all-dup-path"></th>
                                    <th class="text-center">ID</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم</th>
                                    <th>اسم الملف</th>
                                    <th class="text-center">النوع</th>
                                    <th class="text-center">الحجم</th>
                                    <th class="text-center">الحالة</th>
                                    <th class="text-center">إجراء</th>
                                </tr>
                            </thead>
                            <tbody>${filesHtml}</tbody>
                        </table>
                    </div>
                </div>
            `);
        });
    }

    $(document).on('change', '.select-all-dup-path', function() {
        const $card = $(this).closest('.card');
        $card.find('.dup-path-checkbox:not(:disabled)').prop('checked', $(this).is(':checked'));
    });

    $(document).on('click', '.delete-dup-path-group', function() {
        const filePath = $(this).data('filepath');
        const $card = $(this).closest('.card');

        Swal.fire({
            title: 'حذف المكررات؟',
            text: 'سيتم حذف جميع السجلات المكررة للمسار: ' + filePath,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                const ids = [];
                $card.find('.dup-path-checkbox:not(:disabled):checked').each(function() {
                    ids.push($(this).data('id'));
                });
                if (ids.length === 0) {
                    Swal.fire('تنبيه', 'لم يتم تحديد أي سجلات', 'warning');
                    return;
                }
                Swal.fire({ title: 'جاري الحذف...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

                deleteSequentially(ids, deleteAttachmentById, function() {}).then(function(deleted) {
                    Swal.fire('تم', 'تم حذف ' + deleted + ' سجل', 'success');
                    $('#btn-find-dup-paths').click();
                });
            }
        });
    });

    $(document).on('click', '.delete-single-dup-path', function() {
        const id = $(this).data('id');
        const $row = $(this).closest('tr');
        Swal.fire({
            title: 'حذف السجل؟',
            text: 'سيتم حذف سجل المرفق رقم: ' + id,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'جاري الحذف...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                deleteAttachmentById(id).then(function() {
                    Swal.fire('تم', 'تم الحذف بنجاح', 'success');
                    $row.fadeOut(300, function() { $(this).remove(); });
                }).fail(function() {
                    Swal.fire('خطأ', 'حدث خطأ أثناء الحذف', 'error');
                });
            }
        });
    });

    $(document).on('click', '.delete-selected-dup-path', function() {
        const $card = $(this).closest('.card');
        const ids = [];
        $card.find('.dup-path-checkbox:not(:disabled):checked').each(function() {
            ids.push($(this).data('id'));
        });
        if (ids.length === 0) {
            Swal.fire('تنبيه', 'لم يتم تحديد أي سجلات', 'warning');
            return;
        }
        Swal.fire({
            title: 'حذف المحدد؟',
            text: 'سيتم حذف ' + ids.length + ' سجل',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'جاري الحذف...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                deleteSequentially(ids, deleteAttachmentById, function() {}).then(function(deleted) {
                    Swal.fire('تم', 'تم حذف ' + deleted + ' سجل', 'success');
                    $('#btn-find-dup-paths').click();
                });
            }
        });
    });

    // =====================================================================
    // تبويب الروابط المكسورة
    // =====================================================================
    $('#btn-check-broken').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#broken-loading').show();
        $('#broken-stats').hide();
        $('#broken-empty').hide();

        $.ajax({
            url: '{{ route("attachment-audit.broken-links") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    brokenLinksData = response.data.broken;
                    renderBrokenLinks(response.data);
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص الروابط', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#broken-loading').hide();
            }
        });
    });

    function renderBrokenLinks(data) {
        $('#brk-total').text(data.total);
        $('#brk-valid').text(data.valid);
        $('#brk-broken').text(data.broken_count);
        $('#brk-skipped').text(data.skipped);
        $('#broken-stats').show();

        if (data.broken_count === 0) {
            $('#broken-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">جميع الروابط سليمة</p>'
            );
            return;
        }

        const tbody = $('#broken-tbody').empty();
        data.broken.forEach(function(item) {
            tbody.append(`
                <tr>
                    <td class="text-center"><input type="checkbox" class="form-check-input broken-checkbox" data-id="${item.id}"></td>
                    <td class="text-center">${item.id}</td>
                    <td>${item.person_identity_number || '-'}</td>
                    <td>${item.full_name || '-'}</td>
                    <td>${item.stored_file_name || '-'}</td>
                    <td><code class="text-danger" style="font-size:0.75rem;word-break:break-all;">${item.file_path}</code></td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-danger delete-single-broken" data-id="${item.id}" title="حذف">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `);
        });
    }

    $('#select-all-broken').on('change', function() {
        $('.broken-checkbox').prop('checked', $(this).is(':checked'));
    });

    $(document).on('click', '.delete-single-broken', function() {
        const id = $(this).data('id');
        Swal.fire({
            title: 'حذف هذا السجل؟',
            text: 'لن تتمكن من التراجع',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
        }).then(result => {
            if (result.isConfirmed) {
                deleteAttachmentById(id).then(function() {
                    Swal.fire('تم', 'تم الحذف', 'success');
                    $('#btn-check-broken').click();
                });
            }
        });
    });

    $('#btn-delete-all-broken').on('click', function() {
        const selectedIds = $('.broken-checkbox:checked').map(function() { return $(this).data('id'); }).get();
        const idsToDelete = selectedIds.length > 0 ? selectedIds : brokenLinksData.map(b => b.id);

        if (idsToDelete.length === 0) {
            Swal.fire('تنبيه', 'لا توجد روابط مكسورة للحذف', 'info');
            return;
        }

        Swal.fire({
            title: 'حذف الروابط المكسورة؟',
            html: `سيتم حذف <strong>${idsToDelete.length}</strong> سجل`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف الكل',
        }).then(result => {
            if (result.isConfirmed) {
                $.ajax({
                    url: '{{ route("attachment-audit.broken-links.delete-all") }}',
                    method: 'DELETE',
                    data: JSON.stringify({ ids: idsToDelete }),
                    contentType: 'application/json',
                    success: function(response) {
                        Swal.fire('تم', response.message, 'success');
                        $('#btn-check-broken').click();
                    },
                    error: function() {
                        Swal.fire('خطأ', 'حدث خطأ أثناء الحذف', 'error');
                    }
                });
            }
        });
    });

    $('#btn-export-broken').on('click', function() {
        if (brokenLinksData.length === 0) {
            Swal.fire('تنبيه', 'لا توجد بيانات للتصدير', 'info');
            return;
        }
        downloadAuditCsv('broken', brokenLinksData);
    });

    // =====================================================================
    // تبويب المعيلين والأفراد والمتوفين
    // =====================================================================
    $('#btn-find-persons').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#persons-loading').show();
        $('#persons-stats').hide();
        $('#persons-empty').hide();
        $('#prs-load-more-section').hide();
        $('#persons-tbody').empty();
        allPersonsData = [];
        prsCurrentPage = 0;

        $.ajax({
            url: '{{ route("attachment-audit.without-attachments") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    personsData = response.data.persons;
                    allPersonsData = response.data.persons;
                    renderPersonsStats(response.data);
                    renderDeceasedIntegrity(response.data.deceased_integrity || {});
                    renderPersonsPage();
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص البيانات', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#persons-loading').hide();
            }
        });
    });

    function renderDeceasedIntegrity(data) {
        const duplicates = data.duplicates || [];
        const unlinked = data.unlinked || [];
        $('#prs-deceased-duplicate-count').text(data.duplicate_count || duplicates.length);
        $('#prs-deceased-unlinked-count').text(data.unlinked_count || unlinked.length);

        $('#prs-deceased-duplicates').html(duplicates.length ? duplicates.map(function(group) {
            const rows = group.rows || [];
            const ids = rows.map(function(row) {
                if ((row.id || 0) === (group.keep_id || 0)) {
                    return escapeHtml(row.id) + ' (احتفاظ)';
                }
                return escapeHtml(row.id);
            }).join('، ');
            const deleteButtons = rows
                .filter(function(row) { return (row.id || 0) !== (group.keep_id || 0); })
                .map(function(row) {
                    return '<button class="btn btn-sm btn-danger me-1 deceased-delete-row" data-row-id="' + escapeHtml(row.id) +
                        '" data-role="' + escapeHtml(group.role) + '" data-person-id="' + escapeHtml(group.person_id) + '">حذف صف ' + escapeHtml(row.id) + '</button>';
                }).join('');
            return '<tr><td>' + escapeHtml(group.person_id) + '</td><td>' + escapeHtml(group.role) +
                '</td><td>' + ids + '</td><td>' + deleteButtons + '</td></tr>';
        }).join('') : '<tr><td colspan="4" class="text-success text-center">لا توجد سجلات متوفين مكررة</td></tr>');

        $('#prs-deceased-unlinked').html(unlinked.length ? unlinked.map(function(row) {
            return '<tr><td>' + escapeHtml(row.person_id) + '</td><td>' + escapeHtml(row.role) +
                '</td><td>' + escapeHtml(row.re_file_id || 'فارغ') +
                '</td><td><button class="btn btn-sm btn-warning deceased-relink" data-row-id="' + escapeHtml(row.row_id) +
                '" data-role="' + escapeHtml(row.role) + '" data-person-id="' + escapeHtml(row.person_id) + '">ربط بمعيل</button></td></tr>';
        }).join('') : '<tr><td colspan="4" class="text-success text-center">جميع المتوفين مرتبطون بملف معيل صالح</td></tr>');
    }

    $(document).on('click', '.deceased-relink', function() {
        const $btn = $(this);
        Swal.fire({
            title: 'ربط المتوفى بملف المعيل؟',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'ربط',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (!result.isConfirmed) return;
            $btn.prop('disabled', true);
            $.ajax({
                url: '{{ route("attachment-audit.deceased.relink") }}',
                method: 'POST',
                data: { row_id: $btn.data('row-id'), role: $btn.data('role'), person_id: $btn.data('person-id') },
                success: function(response) {
                    Swal.fire('تم', response.message, 'success');
                    $('#btn-find-persons').trigger('click');
                },
                error: function(xhr) {
                    Swal.fire('تعذر الربط', xhr.responseJSON?.message || 'تعذر العثور على معيل حيّ مرتبط', 'error');
                }
            });
        });
    });

    $(document).on('click', '.deceased-delete-row', function() {
        const $btn = $(this);
        Swal.fire({
            title: 'حذف الصف المكرر؟',
            text: 'سيتم حذف صف dead_people المحدد فقط.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'حذف',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (!result.isConfirmed) return;
            $btn.prop('disabled', true);
            $.ajax({
                url: '{{ route("attachment-audit.deceased.delete-duplicate") }}',
                method: 'POST',
                data: { row_id: $btn.data('row-id'), role: $btn.data('role'), person_id: $btn.data('person-id') },
                success: function(response) {
                    Swal.fire('تم', response.message, 'success');
                    $('#btn-find-persons').trigger('click');
                },
                error: function(xhr) {
                    Swal.fire('تعذر الحذف', xhr.responseJSON?.message || 'تعذر حذف الصف', 'error');
                }
            });
        });
    });

    function renderPersonsStats(data) {
        $('#prs-total').text(data.total);
        $('#prs-with').text(data.with_attachments);
        $('#prs-without').text(data.without_attachments);
        $('#prs-in-spons').text(data.in_sponsorships);
        $('#persons-stats').show();

        if (data.total === 0) {
            $('#persons-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد بيانات</p>'
            );
        }
    }

    function renderPersonsPage() {
        if (allPersonsData.length === 0) return;

        const start = prsCurrentPage * PRS_PAGE_SIZE;
        const end = Math.min(start + PRS_PAGE_SIZE, allPersonsData.length);
        const pageItems = allPersonsData.slice(start, end);
        const tbody = $('#persons-tbody');

        pageItems.forEach(function(p, i) {
            const hasAttach = p.has_attachments;
            const inSpons = p.in_sponsorships;
            tbody.append(`
                <tr>
                    <td class="text-center">${start + i + 1}</td>
                    <td>${p.person_id || '-'}</td>
                    <td>${p.full_name || '-'}</td>
                    <td><span class="badge bg-secondary">${p.person_type_ar}</span></td>
                    <td class="text-center">
                        ${inSpons ? '<span class="badge bg-success">نعم</span>' : '<span class="badge bg-danger">لا</span>'}
                    </td>
                    <td class="text-center">
                        ${hasAttach ? '<span class="badge bg-success">' + p.attachment_count + '</span>' : '<span class="badge bg-danger">0</span>'}
                    </td>
                </tr>
            `);
        });

        prsCurrentPage++;

        if (prsCurrentPage * PRS_PAGE_SIZE < allPersonsData.length) {
            const showing = Math.min(prsCurrentPage * PRS_PAGE_SIZE, allPersonsData.length);
            $('#prs-page-info').text('تم عرض ' + showing + ' من ' + allPersonsData.length + ' شخص');
            $('#prs-load-more-section').show();
        } else {
            $('#prs-page-info').text('تم عرض جميع النتائج (' + allPersonsData.length + ' شخص)');
            $('#prs-load-more-section').hide();
        }
    }

    $('#btn-load-more-persons').on('click', function() {
        renderPersonsPage();
    });

    $('#btn-export-persons').on('click', function() {
        if (personsData.length === 0) {
            Swal.fire('تنبيه', 'لا توجد بيانات للتصدير', 'info');
            return;
        }
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route("attachment-audit.export-without-attachments") }}';
        form.target = '_blank';

        var csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = '_token';
        csrfInput.value = '{{ csrf_token() }}';
        form.appendChild(csrfInput);

        var dataInput = document.createElement('input');
        dataInput.type = 'hidden';
        dataInput.name = 'data';
        dataInput.value = JSON.stringify(personsData);
        form.appendChild(dataInput);

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    });

    // =====================================================================
    // تبويب الملفات بدون سجل
    // =====================================================================
    $('#btn-find-orphan').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#orphan-loading').show();
        $('#orphan-loading-text').text('جاري مسح الملفات على القرص...');
        $('#orphan-progress-bar').css('width', '0%');
        $('#orphan-stats').hide();
        $('#orphan-empty').hide();
        $('#orphan-load-more-section').hide();
        orphanCurrentPage = 1;
        orphanFilesDataMap = {};

        $.ajax({
            url: '{{ route("attachment-audit.orphan-files") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    const d = response.data;
                    $('#orph-total-disk').text(d.total_files_on_disk || 0);
                    $('#orph-in-db').text(d.total_in_db || 0);
                    $('#orph-count').text(d.orphan_count || 0);
                    $('#orph-added').text('0');
                    orphanTotalCount = d.orphan_count || 0;
                    orphanTotalPages = d.total_pages || 0;

                    $('#orphan-progress-bar').css('width', '100%');
                    $('#orphan-loading-text').text('اكتمل الفحص! جاري تحميل النتائج...');

                    if (orphanTotalCount === 0) {
                        $('#orphan-loading').hide();
                        $('#orphan-empty').show().html(
                            '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                            '<p class="mt-3 fw-bold text-success">جميع الملفات مسجلة في قاعدة البيانات</p>'
                        );
                        $('#btn-add-all-orphan').hide();
                        $('#btn-add-selected-orphan').hide();
                        return;
                    }

                    $('#btn-add-all-orphan').show();
                    $('#btn-add-selected-orphan').show();
                    $('#orphan-tbody').empty();
                    loadOrphanPage(1);
                } else {
                    $('#orphan-loading').hide();
                    resetBtnSearch($btn);
                    Swal.fire('خطأ', response.message, 'error');
                }
            },
            error: function() {
                $('#orphan-loading').hide();
                resetBtnSearch($btn);
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص الملفات', 'error');
            }
        });
    });

    function loadOrphanPage(page) {
        $('#orphan-loading-text').text('جاري تحميل الصفحة ' + page + ' من ' + orphanTotalPages + '...');
        $('#orphan-loading').show();

        $.ajax({
            url: '{{ route("attachment-audit.orphan-files-page") }}',
            method: 'GET',
            data: { page: page, per_page: 50 },
            success: function(response) {
                $('#orphan-loading').hide();
                $('#btn-find-orphan').prop('disabled', false).html('<i class="fas fa-search me-2"></i>بدء الفحص');

                if (response.success) {
                    renderOrphanPage(response.data, page);
                }
            },
            error: function() {
                $('#orphan-loading').hide();
                $('#btn-find-orphan').prop('disabled', false).html('<i class="fas fa-search me-2"></i>بدء الفحص');
                Swal.fire('خطأ', 'حدث خطأ أثناء تحميل الصفحة', 'error');
            }
        });
    }

    function renderOrphanPage(data, page) {
        const tbody = $('#orphan-tbody');
        const files = data.orphan_files || [];
        const baseIdx = (page - 1) * 50;

        files.forEach(function(item, i) {
            const idx = baseIdx + i;
            orphanFilesDataMap[idx] = item;
            const ext = (item.extension || '').toLowerCase();
            const isImg = ORPHAN_IMAGE_EXTS.includes(ext);
            const preview = isImg
                ? '<img src="/' + item.file_path + '" class="dup-thumb" style="height:50px;width:auto;border-radius:4px;">'
                : '<i class="fas fa-file fa-2x text-muted"></i>';

            tbody.append(`
                <tr>
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input orphan-checkbox" data-idx="${idx}">
                    </td>
                    <td class="text-center">${idx + 1}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            ${preview}
                            <span class="small">${item.file_path}</span>
                        </div>
                    </td>
                    <td class="text-center">${formatSize(item.file_size)}</td>
                    <td class="text-center"><span class="badge bg-secondary">${ext.toUpperCase()}</span></td>
                    <td class="text-center">${item.identity_number || '-'}</td>
                    <td>${item.full_name || '-'}</td>
                    <td class="text-center">${item.file_id_number || '-'}</td>
                    <td class="text-center">${item.doc_type_id || '-'}</td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-success add-orphan-single" data-idx="${idx}" title="إضافة">
                            <i class="fas fa-plus"></i>
                        </button>
                    </td>
                </tr>
            `);
        });

        orphanCurrentPage = data.current_page || page;

        if (orphanCurrentPage < orphanTotalPages) {
            $('#orphan-page-info').text('صفحة ' + orphanCurrentPage + ' من ' + orphanTotalPages + ' — تم عرض ' + tbody.find('tr').length + ' من ' + orphanTotalCount);
            $('#orphan-load-more-section').show();
        } else {
            $('#orphan-page-info').text('تم عرض جميع النتائج (' + orphanTotalCount + ' ملف)');
            $('#orphan-load-more-section').hide();
        }

        $('#orphan-stats').show();
        $('#orphan-empty').hide();
    }

    $('#btn-load-more-orphan').on('click', function() {
        loadOrphanPage(orphanCurrentPage + 1);
    });

    // إضافة ملف يتيم واحد
    $(document).on('click', '.add-orphan-single', function() {
        const idx = $(this).data('idx');
        const file = orphanFilesDataMap[idx];
        if (!file) return;

        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

        const fd = buildOrphanFormData([file], 0);

        $.ajax({
            url: '{{ route("attachment-audit.add-orphan-files") }}',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    Swal.fire('تم', response.message, 'success');
                    $btn.closest('tr').fadeOut(300, function() { $(this).remove(); });
                    const current = parseInt($('#orph-added').text()) || 0;
                    $('#orph-added').text(current + 1);
                    const remaining = parseInt($('#orph-count').text()) - 1;
                    $('#orph-count').text(Math.max(0, remaining));
                } else {
                    Swal.fire('خطأ', response.message, 'error');
                    $btn.prop('disabled', false).html('<i class="fas fa-plus"></i>');
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء الإضافة', 'error');
                $btn.prop('disabled', false).html('<i class="fas fa-plus"></i>');
            }
        });
    });

    // تحديد الكل في اليتيمة
    $('#select-all-orphan').on('change', function() {
        $('.orphan-checkbox').prop('checked', $(this).is(':checked'));
    });

    // إضافة المحدد
    $('#btn-add-selected-orphan').on('click', function() {
        const selected = [];
        $('.orphan-checkbox:checked').each(function() {
            const idx = $(this).data('idx');
            if (orphanFilesDataMap[idx]) selected.push(orphanFilesDataMap[idx]);
        });

        if (selected.length === 0) {
            Swal.fire('تنبيه', 'لم يتم تحديد أي ملفات', 'warning');
            return;
        }

        Swal.fire({
            title: 'إضافة ' + selected.length + ' ملف؟',
            text: 'سيتم إنشاء سجل لكل ملف في جدول المرفقات',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            confirmButtonText: 'نعم، أضفها',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                addOrphanFilesToDb(selected);
            }
        });
    });

    // إضافة الكل
    $('#btn-add-all-orphan').on('click', function() {
        if (orphanTotalCount === 0) return;

        Swal.fire({
            title: 'إضافة الكل؟',
            text: 'سيتم جمع جميع الملفات من كل الصفحات ثم إضافتها على دفعات',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            confirmButtonText: 'نعم، أضف الكل',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                collectAllOrphansAndAdd();
            }
        });
    });

    function addOrphanFilesToDb(files) {
        Swal.fire({ title: 'جاري الإضافة...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        const fd = buildOrphanFormData(files, 0);

        $.ajax({
            url: '{{ route("attachment-audit.add-orphan-files") }}',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            success: function(response) {
                Swal.close();
                if (response.success) {
                    Swal.fire('تم', response.message, 'success');
                    const added = response.data.added_count || 0;
                    const current = parseInt($('#orph-added').text()) || 0;
                    $('#orph-added').text(current + added);
                    const remaining = parseInt($('#orph-count').text()) - added;
                    $('#orph-count').text(Math.max(0, remaining));
                    $('#btn-find-orphan').click();
                } else {
                    Swal.fire('خطأ', response.message, 'error');
                }
            },
            error: function() {
                Swal.close();
                Swal.fire('خطأ', 'حدث خطأ أثناء الإضافة', 'error');
            }
        });
    }

    function collectAllOrphansAndAdd() {
        Swal.fire({ title: 'جاري جمع جميع الملفات...', html: 'تم جمع <b id="swal-collected-count">0</b> من ' + orphanTotalCount, allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        const allFiles = [];
        let page = 1;
        const bigPerPage = 5000;
        const totalPages = Math.ceil(orphanTotalCount / bigPerPage);

        function fetchNextPage() {
            if (page > totalPages) {
                addAllInBatches(allFiles, 0, allFiles.length);
                return;
            }
            $('#swal-collected-count').text(allFiles.length);
            $.ajax({
                url: '{{ route("attachment-audit.orphan-files-page") }}',
                method: 'GET',
                data: { page: page, per_page: bigPerPage },
                success: function(response) {
                    if (response.success && response.data.orphan_files) {
                        allFiles.push(...response.data.orphan_files);
                    }
                    page++;
                    fetchNextPage();
                },
                error: function() {
                    Swal.fire('خطأ', 'حدث خطأ أثناء جمع الملفات من الصفحة ' + page, 'error');
                }
            });
        }
        fetchNextPage();
    }

    function addAllInBatches(allFiles, startIdx, totalCount) {
        if (startIdx >= totalCount) {
            Swal.fire('تم!', 'تم إضافة ' + totalCount + ' ملف بنجاح', 'success');
            $('#btn-find-orphan').click();
            return;
        }

        const batch = allFiles.slice(startIdx, startIdx + 200);
        const progress = Math.round(((startIdx + batch.length) / totalCount) * 100);
        const batchNum = Math.floor(startIdx / 200) + 1;
        const totalBatches = Math.ceil(totalCount / 200);

        Swal.update({
            title: 'جاري الإضافة...',
            html: '<div>الدفعة ' + batchNum + ' من ' + totalBatches + ' — تم ' + (startIdx + batch.length) + ' من ' + totalCount + '</div>' +
                  '<div class="progress mt-2" style="height:6px;max-width:300px;margin:8px auto 0"><div class="progress-bar" style="width:' + progress + '%"></div></div>',
            showConfirmButton: false
        });

        const fd = buildOrphanFormData(batch, 0);

        $.ajax({
            url: '{{ route("attachment-audit.add-orphan-files") }}',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    const serverAdded = (response.data && response.data.added_count) ? response.data.added_count : batch.length;
                    addAllInBatches(allFiles, startIdx + serverAdded, totalCount);
                } else {
                    Swal.fire('خطأ', response.message || 'فشلت إضافة الدفعة', 'error');
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ في الدفعة ' + batchNum, 'error');
            }
        });
    }

    // =====================================================================
    // تبويب المعيلين المكررين
    // =====================================================================
    let dupGuardiansGroups = [];

    const DUPG_LINK_LABELS = {
        sponsorships: 'كفالات',
        re_people: 'أفراد',
        dead_people: 'متوفون',
        additional_deceased: 'متوفون إضافيون',
        guardian_bank_accounts: 'حسابات بنكية',
        portal_fields: 'حقول البوابة',
        google_drive_uploads: 'جوجل درايف',
        sync_progress: 'مزامنة',
        enhanced_attachments: 'مرفقات متقدمة',
        aid_management: 'مساعدات',
        attachments: 'مرفقات'
    };

    function countDupGuardianLinks(group) {
        let total = 0;
        (group.files || []).forEach(function(file) {
            Object.keys(file.counts || {}).forEach(function(key) {
                total += file.counts[key] || 0;
            });
        });
        return total;
    }

    function renderDupGuardianCounts(counts) {
        const parts = [];
        Object.keys(counts || {}).forEach(function(key) {
            const value = counts[key] || 0;
            if (value > 0) {
                parts.push('<span class="badge bg-info text-dark me-1">' + (DUPG_LINK_LABELS[key] || key) + ': ' + value + '</span>');
            }
        });
        return parts.length ? parts.join('') : '<span class="text-muted">لا توجد سجلات مرتبطة</span>';
    }

    function buildDupGuardianGroup(group, index) {
        let rows = '';

        (group.files || []).forEach(function(file) {
            const isRecommended = String(file.file_id_number) === String(group.recommended_keep);
            rows += '<tr class="' + (isRecommended ? 'table-success' : '') + '">' +
                '<td class="text-center"><input type="radio" name="dupg-keep-' + index + '" class="form-check-input dupg-keep" value="' + file.file_id_number + '"' + (isRecommended ? ' checked' : '') + '></td>' +
                '<td><span class="fw-bold">' + file.file_id_number + '</span></td>' +
                '<td>' + (file.full_name || '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + (file.phone || '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + (file.created_at || '—') + '</td>' +
                '<td>' + (file.source ? '<span class="badge bg-secondary">' + file.source + '</span>' : '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + renderDupGuardianCounts(file.counts) + '</td>' +
                '</tr>';
        });

        return '<div class="dup-group-card" id="dupg-group-' + index + '">' +
            '<div class="dup-group-header">' +
            '<div>' +
            '<span class="fw-bold fs-5">' + group.identity + '</span>' +
            '<span class="badge bg-danger mx-2">' + group.total + ' ملفات</span>' +
            '<small class="text-muted">الملف المقترح للاحتفاظ به: ' + group.recommended_keep + '</small>' +
            '</div>' +
            '<button class="btn btn-danger btn-sm dupg-merge-group" data-group="' + index + '">' +
            '<i class="fas fa-object-union me-1"></i>دمج هذه المجموعة' +
            '</button>' +
            '</div>' +
            '<div class="dup-group-body table-responsive">' +
            '<table class="table table-sm table-hover mb-0 align-middle">' +
            '<thead class="table-light">' +
            '<tr>' +
            '<th class="text-center" style="width:70px;">احتفاظ</th>' +
            '<th>رقم الملف</th>' +
            '<th>الاسم</th>' +
            '<th>الهاتف</th>' +
            '<th>تاريخ الإنشاء</th>' +
            '<th>المصدر</th>' +
            '<th>السجلات المرتبطة</th>' +
            '</tr>' +
            '</thead>' +
            '<tbody>' + rows + '</tbody>' +
            '</table>' +
            '</div>' +
            '</div>';
    }

    function renderDupGuardians(data) {
        dupGuardiansGroups = data.groups || [];

        if (!data.total_groups) {
            $('#dupg-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد معيلين مكررين</p>'
            );
            return;
        }

        $('#dupg-total-groups').text(data.total_groups);
        $('#dupg-total-rows').text(data.total_rows);
        $('#dupg-total-merge').text(data.rows_to_merge);

        let links = 0;
        dupGuardiansGroups.forEach(function(group) {
            links += countDupGuardianLinks(group);
        });
        $('#dupg-total-links').text(links);

        let html = '';
        dupGuardiansGroups.forEach(function(group, index) {
            html += buildDupGuardianGroup(group, index);
        });

        $('#dupg-container').html(html);
        $('#dupg-stats').show();
        $('#btn-merge-all-guardians').show();
    }

    function mergeDupGuardian(identity, keepFile, $btn, $groupBtn) {
        const original = $groupBtn.html();

        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

        $.ajax({
            url: '{{ route("attachment-audit.duplicate-guardians.merge") }}',
            method: 'POST',
            data: { identity: identity, keep_file_id_number: keepFile },
            success: function(response) {
                if (response.success) {
                    Swal.fire('تم', response.message || 'تم الدمج بنجاح', 'success').then(function() {
                        $('#btn-find-dup-guardians').trigger('click');
                    });
                } else {
                    Swal.fire('خطأ', response.message || 'فشل الدمج', 'error');
                    $btn.prop('disabled', false).html(original);
                }
            },
            error: function(xhr) {
                Swal.fire('خطأ', (xhr.responseJSON && xhr.responseJSON.message) || 'حدث خطأ أثناء الدمج', 'error');
                $btn.prop('disabled', false).html(original);
            }
        });
    }

    $('#btn-find-dup-guardians').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#dupg-loading-text').text('جاري فحص المعيلين...');
        $('#dupg-loading').show();
        $('#dupg-stats').hide();
        $('#dupg-empty').hide();
        $('#btn-merge-all-guardians').hide();
        $('#dupg-container').empty();

        $.ajax({
            url: '{{ route("attachment-audit.duplicate-guardians") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    renderDupGuardians(response.data);
                } else {
                    Swal.fire('خطأ', response.message || 'تعذر الفحص', 'error');
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص المعيلين المكررين', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#dupg-loading').hide();
            }
        });
    });

    $('#dupg-container').on('click', '.dupg-merge-group', function() {
        const $groupBtn = $(this);
        const index = $groupBtn.data('group');
        const group = dupGuardiansGroups[index];
        const keep = $('input[name="dupg-keep-' + index + '"]:checked').val() || group.recommended_keep;

        Swal.fire({
            title: 'تأكيد دمج المجموعة',
            html: 'سيتم دمج ملفات المعيل <b>' + group.identity + '</b> في الملف <b>' + keep + '</b>' +
                '<br>وسيتم حذف الملفات الأخرى نهائياً بعد نقل كل سجلاتها المرتبطة.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، ادمج',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (result.isConfirmed) {
                mergeDupGuardian(group.identity, keep, $groupBtn, $groupBtn);
            }
        });
    });

    $('#btn-merge-all-guardians').on('click', function() {
        const $btn = $(this);

        Swal.fire({
            title: 'دمج جميع المعيلين المكررين',
            html: 'سيتم دمج <b>' + dupGuardiansGroups.length + '</b> مجموعة. لا يمكن التراجع عن العملية.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، ادمج الكل',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الدمج...');
            $('#dupg-loading-text').text('جاري دجميع المعيلين المكررين...');
            $('#dupg-loading').show();
            $('#dupg-stats').hide();

            $.ajax({
                url: '{{ route("attachment-audit.duplicate-guardians.merge-all") }}',
                method: 'POST',
                success: function(response) {
                    if (response.success) {
                        Swal.fire('تم', response.message || 'اكتمل الدمج', 'success').then(function() {
                            $('#btn-find-dup-guardians').trigger('click');
                        });
                    } else {
                        Swal.fire('خطأ', response.message || 'فشل الدمج', 'error');
                    }
                },
                error: function(xhr) {
                    Swal.fire('خطأ', (xhr.responseJSON && xhr.responseJSON.message) || 'حدث خطأ أثناء الدمج', 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false)
                        .html('<i class="fas fa-object-union me-2"></i>دمج الكل')
                        .show();
                    $('#dupg-loading').hide();
                }
            });
        });
    });

    // =====================================================================
    // تبويب الأفراد المكررين (re_people) - فحص + حذف مع الحفاظ على المرفقات
    // =====================================================================
    let dupPersonsGroups = [];

    function buildDupPersonGroup(group, index) {
        let rows = '';

        (group.records || []).forEach(function(record) {
            const isKeep = record.id === group.keep_id;
            rows += '<tr class="' + (isKeep ? 'table-success' : '') + '">' +
                '<td class="text-center"><span class="fw-bold">' + record.id + '</span>' +
                (isKeep ? ' <span class="badge bg-success">الأقدم</span>' : '') + '</td>' +
                '<td class="text-center"><span class="badge bg-secondary">' + record.registration_id + '</span></td>' +
                '<td>' + (record.full_name || '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + (record.person_birth_date || '—') + '</td>' +
                '<td>' + (record.person_gender !== null && record.person_gender !== undefined && record.person_gender !== '' ? record.person_gender : '—') + '</td>' +
                '<td>' + (record.person_health_status || '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + (record.person_note || '<span class="text-muted">—</span>') + '</td>' +
                '<td>' + (record.created_at || '—') + '</td>' +
                '<td>' + (record.updated_at || '—') + '</td>' +
                '<td class="text-center">' +
                '<button class="btn btn-outline-danger btn-sm dupp-delete-row" data-row="' + record.id + '" data-person="' + group.person_id + '" data-file="' + record.registration_id + '" title="حذف السجل مع الحفاظ على المرفقات">' +
                '<i class="fas fa-trash"></i>' +
                '</button>' +
                '</td>' +
                '</tr>';
        });

        const hasExtra = (group.records || []).length > 1;

        return '<div class="dup-group-card" id="dupp-group-' + index + '">' +
            '<div class="dup-group-header">' +
            '<div>' +
            '<span class="fw-bold fs-5">الهوية: ' + group.person_id + '</span>' +
            '<span class="badge bg-danger mx-2">' + group.count + ' صفوف</span>' +
            '<small class="text-muted me-2">الملفات: ' +
            (group.files || []).map(function(f) {
                return f.registration_id + ' (' + f.count + ')';
            }).join('، ') +
            '</small>' +
            '<small class="text-muted">' + (group.full_name || '—') + '</small>' +
            '</div>' +
            (hasExtra ?
                '<button class="btn btn-danger btn-sm dupp-delete-group" data-group="' + index + '">' +
                '<i class="fas fa-trash-alt me-1"></i>حذف الصفوف الزائدة' +
                '</button>' : '') +
            '</div>' +
            '<div class="dup-group-body table-responsive">' +
            '<table class="table table-sm table-hover mb-0 align-middle">' +
            '<thead class="table-light">' +
            '<tr>' +
            '<th class="text-center" style="width:130px;">معرّف الصف</th>' +
            '<th class="text-center">رقم الملف</th>' +
            '<th>الاسم</th>' +
            '<th>تاريخ الميلاد</th>' +
            '<th>الجنس</th>' +
            '<th>الحالة الصحية</th>' +
            '<th>ملاحظات</th>' +
            '<th>تاريخ الإنشاء</th>' +
            '<th>آخر تحديث</th>' +
            '<th class="text-center" style="width:90px;">حذف</th>' +
            '</tr>' +
            '</thead>' +
            '<tbody>' + rows + '</tbody>' +
            '</table>' +
            '</div>' +
            '</div>';
    }

    function renderDupPersons(data) {
        dupPersonsGroups = data.groups || [];

        if (!data.total_groups) {
            $('#dupp-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا توجد أفراد مكررين</p>'
            );
            return;
        }

        $('#dupp-total-groups').text(data.total_groups);
        $('#dupp-total-rows').text(data.total_rows);
        $('#dupp-total-extra').text(data.total_extra_rows);
        $('#dupp-total-files').text(data.total_files);

        let html = '';
        (data.groups || []).forEach(function(group, index) {
            html += buildDupPersonGroup(group, index);
        });

        $('#dupp-container').html(html);
        $('#dupp-stats').show();
    }

    $('#btn-find-dup-persons').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#dupp-loading').show();
        $('#dupp-stats').hide();
        $('#dupp-empty').hide();
        $('#dupp-container').empty();

        $.ajax({
            url: '{{ route("attachment-audit.duplicate-persons") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    renderDupPersons(response.data);
                } else {
                    Swal.fire('خطأ', response.message || 'تعذر الفحص', 'error');
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص الأفراد المكررين', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#dupp-loading').hide();
            }
        });
    });

    function deleteDupPersonRow(rowId, personId) {
        return new Promise(function(resolve) {
            $.ajax({
                url: '{{ route("attachment-audit.duplicate-persons.delete") }}',
                method: 'POST',
                data: { row_id: rowId, person_id: String(personId) },
                success: function(response) {
                    resolve(response.success === true);
                },
                error: function() {
                    resolve(false);
                }
            });
        });
    }

    $('#dupp-container').on('click', '.dupp-delete-row', function() {
        const $btn = $(this);
        const rowId = $btn.data('row');
        const personId = String($btn.data('person'));
        const fileName = String($btn.data('file'));

        Swal.fire({
            title: 'حذف سجل فرد مكرر',
            html: 'سيتم حذف الصف <b>' + rowId + '</b> من الملف <b>' + fileName + '</b> للهوية <b>' + personId + '</b>' +
                '<br><span class="text-success">المرفقات محفوظة</span> (مرتبطة برقم الهوية لا بمعرّف الصف).',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

            deleteDupPersonRow(rowId, personId).then(function(ok) {
                if (ok) {
                    Swal.fire('تم', 'تم حذف السجل مع الحفاظ على المرفقات', 'success').then(function() {
                        $('#btn-find-dup-persons').trigger('click');
                    });
                } else {
                    Swal.fire('خطأ', 'تعذر حذف السجل', 'error');
                    $btn.prop('disabled', false).html('<i class="fas fa-trash"></i>');
                }
            });
        });
    });

    $('#dupp-container').on('click', '.dupp-delete-group', function() {
        const $btn = $(this);
        const group = dupPersonsGroups[$btn.data('group')];

        if (!group) return;

        const rows = (group.records || []).filter(function(record) {
            return record.id !== group.keep_id;
        });

        if (!rows.length) return;

        Swal.fire({
            title: 'حذف الصفوف الزائدة',
            html: 'سيتم حذف <b>' + rows.length + '</b> صف للهوية <b>' + group.person_id + '</b>' +
                ' مع الاحتفاظ بالصف الأقدم <b>' + group.keep_id + '</b>' +
                '<br><span class="text-success">المرفقات محفوظة</span>.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء'
        }).then(async function(result) {
            if (!result.isConfirmed) return;

            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

            let deleted = 0;
            for (const record of rows) {
                const ok = await deleteDupPersonRow(record.id, group.person_id);
                if (ok) {
                    deleted++;
                } else {
                    break;
                }
            }

            Swal.fire('تم', 'تم حذف ' + deleted + ' من ' + rows.length + ' صفوف مع الحفاظ على المرفقات', 'success').then(function() {
                $('#btn-find-dup-persons').trigger('click');
            });
        });
    });

    // =====================================================================
    // تبويب المتوفين المسجلين كأفراد - فحص + حذف جماعي مع الحفاظ على المرفقات
    // =====================================================================
    let deceasedMembersRows = [];
    const DM_SHOW_URL = '{{ route("admin.records.management.show", ["id" => "__DMID__"]) }}';

    function dmGenderText(value) {
        if (value === 1 || value === '1') return 'ذكر';
        if (value === 2 || value === '2') return 'أنثى';
        return '—';
    }

    function dmDeceasedCell(row) {
        return (row.deceased || []).map(function(d) {
            const fileBadge = d.same_file
                ? '<span class="badge bg-success">نفس الملف</span>'
                : '<span class="badge bg-warning text-dark">ملف آخر: ' + mgEscape(d.file) + '</span>';
            return '<div class="mb-2">' +
                '<span class="badge bg-secondary me-1">' + mgEscape(d.label) + '</span>' +
                '<span class="fw-bold">' + mgEscape(d.name || '—') + '</span>' +
                '<br><small class="text-muted">الوفاة: ' + mgEscape(d.death_date || 'غير مسجلة') + '</small> ' +
                fileBadge +
                '</div>';
        }).join('');
    }

    function dmFileCell(row) {
        const willEmpty = !row.name_mismatch && row.file_members_count <= 1;
        return '<span class="badge bg-secondary">' + mgEscape(row.registration_id) + '</span>' +
            '<br><small class="text-muted">عدد الأفراد: ' + row.file_members_count + '</small>' +
            (willEmpty ? '<br><span class="badge bg-danger mt-1">سيصبح بلا أفراد</span>' : '');
    }

    function dmOpenFileCell(row) {
        if (!row.data_id) return '<span class="text-muted">—</span>';
        return '<a href="' + DM_SHOW_URL.replace('__DMID__', row.data_id) + '" target="_blank" class="btn btn-sm btn-outline-primary">' +
            '<i class="fas fa-external-link-alt"></i> فتح الملف</a>';
    }

    function buildDeceasedMembersTable(rows, forReview) {
        if (!rows.length) {
            return '<p class="text-muted text-center py-4 mb-0">لا توجد صفوف في هذا القسم</p>';
        }

        let body = '';
        rows.forEach(function(row) {
            const firstCell = forReview
                ? '<td class="text-center"><span class="badge bg-danger">مراجعة يدوية</span></td>'
                : '<td class="text-center"><input type="checkbox" class="form-check-input dm-row-check" data-row-id="' + row.id + '" checked></td>';

            body += '<tr' + (forReview ? ' class="table-warning"' : '') + '>' +
                firstCell +
                '<td class="text-center fw-bold">' + row.id + '</td>' +
                '<td class="text-center">' + dmFileCell(row) + '</td>' +
                '<td>' + mgEscape(row.person_id) + '</td>' +
                '<td class="fw-bold">' + mgEscape(row.full_name || '—') + '</td>' +
                '<td class="text-center">' + dmGenderText(row.person_gender) + '</td>' +
                '<td class="text-center">' + mgEscape(row.person_birth_date || '—') + '</td>' +
                '<td><small>' + mgEscape(row.person_note || '—') + '</small></td>' +
                '<td>' + dmDeceasedCell(row) + '</td>' +
                '<td class="text-center">' +
                '<span class="badge bg-info">' + row.attachments_count + '</span> / ' +
                '<span class="badge bg-primary">' + row.sponsorships_count + '</span>' +
                '</td>' +
                '<td class="text-center">' + dmOpenFileCell(row) + '</td>' +
                '</tr>';
        });

        const firstHeader = forReview ? 'الحالة' : 'حذف';

        return '<table class="table table-sm table-hover mb-0 align-middle">' +
            '<thead class="table-light"><tr>' +
            '<th class="text-center" style="width:110px;">' + firstHeader + '</th>' +
            '<th class="text-center" style="width:90px;">معرّف الصف</th>' +
            '<th class="text-center" style="width:130px;">رقم الملف</th>' +
            '<th style="width:120px;">رقم الهوية</th>' +
            '<th>اسم الفرد</th>' +
            '<th class="text-center" style="width:70px;">الجنس</th>' +
            '<th class="text-center" style="width:110px;">الميلاد</th>' +
            '<th style="width:130px;">ملاحظات</th>' +
            '<th style="width:280px;">سجل المتوفى</th>' +
            '<th class="text-center" style="width:120px;">مرفقات / كفالات</th>' +
            '<th class="text-center" style="width:120px;">الملف</th>' +
            '</tr></thead><tbody>' + body + '</tbody></table>';
    }

    function dmSelectedIds() {
        return $('.dm-row-check:checked').map(function() {
            return parseInt($(this).attr('data-row-id'), 10);
        }).get();
    }

    function updateDmSelectedCount() {
        const count = dmSelectedIds().length;
        $('#dm-selected-count').text(count);
        $('#btn-delete-deceased-members').prop('disabled', count === 0);
    }

    function renderDeceasedMembers(data) {
        deceasedMembersRows = data.rows || [];

        if (!data.total_rows) {
            $('#dm-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">لا يوجد متوفون مسجلون في جدول الأفراد</p>'
            );
            $('#btn-delete-deceased-members').hide();
            return;
        }

        const deletable = deceasedMembersRows.filter(function(row) { return !row.name_mismatch; });
        const review = deceasedMembersRows.filter(function(row) { return row.name_mismatch; });

        $('#dm-total-rows').text(data.total_rows);
        $('#dm-total-deletable').text(data.total_deletable);
        $('#dm-total-review').text(data.total_review);
        $('#dm-total-files').text(data.total_files);

        let warning = 'سيبقى <b>' + data.total_attachments + '</b> مرفقاً و<b>' + data.total_sponsorships + '</b> كفالة كما هي (مرتبطة برقم الهوية).';
        if (data.total_files_emptied > 0) {
            warning += '<br><span class="text-danger fw-bold"><i class="fas fa-exclamation-circle me-1"></i>' +
                data.total_files_emptied + ' ملف سيصبح بلا أي فرد بعد الحذف الجماعي.</span>';
        }
        $('#dm-warning-text').html(warning);
        $('#dm-warning').show();

        $('#dm-container').html(buildDeceasedMembersTable(deletable, false));

        if (review.length) {
            $('#dm-review-container').html(buildDeceasedMembersTable(review, true));
            $('#dm-review-section').show();
        } else {
            $('#dm-review-container').empty();
            $('#dm-review-section').hide();
        }

        $('#dm-select-all').prop('checked', true);
        $('#dm-stats').show();
        $('#btn-delete-deceased-members').toggle(deletable.length > 0);
        updateDmSelectedCount();
    }

    $('#btn-find-deceased-members').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#dm-loading').show();
        $('#dm-stats').hide();
        $('#dm-empty').hide();
        $('#dm-container').empty();
        $('#dm-review-container').empty();
        $('#btn-delete-deceased-members').hide();

        $.ajax({
            url: '{{ route("attachment-audit.deceased-members") }}',
            method: 'GET',
            success: function(response) {
                if (response.success) {
                    renderDeceasedMembers(response.data);
                } else {
                    Swal.fire('خطأ', response.message || 'تعذر الفحص', 'error');
                }
            },
            error: function() {
                Swal.fire('خطأ', 'حدث خطأ أثناء فحص المتوفين المسجلين كأفراد', 'error');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#dm-loading').hide();
            }
        });
    });

    $('#dm-container').on('change', '.dm-row-check', updateDmSelectedCount);

    $('#dm-select-all').on('change', function() {
        $('.dm-row-check').prop('checked', $(this).is(':checked'));
        updateDmSelectedCount();
    });

    function dmSkippedText(skipped) {
        return (skipped || []).map(function(item) {
            return 'صف ' + item.id + ': ' + mgEscape(item.reason);
        }).join('<br>');
    }

    $('#btn-delete-deceased-members').on('click', function() {
        const $btn = $(this);
        const ids = dmSelectedIds();

        if (!ids.length) return;

        const originalHtml = $btn.html();
        const willEmpty = deceasedMembersRows.filter(function(row) {
            return !row.name_mismatch && row.file_members_count <= 1 && ids.indexOf(row.id) !== -1;
        }).length;

        let html = 'سيتم حذف <b>' + ids.length + '</b> صف من جدول الأفراد.' +
            '<br><span class="text-success">المرفقات والكفالات وسجلات المتوفين محفوظة كما هي.</span>' +
            '<br><span class="text-danger">بيانات الميلاد والعمر والملاحظات في هذه الصفوف ستُحذف نهائياً.</span>';

        if (willEmpty > 0) {
            html += '<br><span class="text-danger fw-bold">' + willEmpty + ' ملف سيصبح بلا أي فرد.</span>';
        }

        Swal.fire({
            title: 'حذف جماعي من الأفراد',
            html: html,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء',
            confirmButtonColor: '#f64e60'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الحذف...');

            $.ajax({
                url: '{{ route("attachment-audit.deceased-members.delete") }}',
                method: 'POST',
                data: { row_ids: ids },
                success: function(response) {
                    if (!response.success) {
                        Swal.fire('خطأ', response.message || 'تعذر الحذف', 'error');
                        return;
                    }
                    const payload = response.data || {};
                    let message = response.message || 'تم الحذف';
                    if (payload.skipped && payload.skipped.length) {
                        message += '<br><br><b>تم تخطي ' + payload.skipped.length + ' صف:</b><br>' + dmSkippedText(payload.skipped);
                    }
                    Swal.fire({ title: 'تم', html: message, icon: 'success' }).then(function() {
                        $('#btn-find-deceased-members').trigger('click');
                    });
                },
                error: function(xhr) {
                    const payload = xhr.responseJSON || {};
                    let message = payload.message || 'تعذر حذف السجلات';
                    if (payload.data && payload.data.skipped && payload.data.skipped.length) {
                        message += '<br><br>' + dmSkippedText(payload.data.skipped);
                    }
                    Swal.fire('لم يُحذف شيء', message, 'error');
                },
                complete: function() {
                    $btn.html(originalHtml);
                    updateDmSelectedCount();
                }
            });
        });
    });

    // =====================================================================
    // تبويب بيانات المعيلين - فحص الكفالات بدون معيل متطابق + إصلاح
    // =====================================================================
    let missingGuardiansItems = [];

    function mgEscape(value) {
        return $('<span>').text(value == null ? '' : String(value)).html();
    }

    function buildMissingGuardianRow(item, index) {
        const statusBadges = {
            empty_identity: '<span class="badge bg-warning text-dark">هوية فارغة</span>',
            identity_not_found: '<span class="badge bg-danger">هوية غير موجودة</span>',
            file_mismatch: '<span class="badge bg-danger">تعارض ملف المعيل</span>',
            identity_belongs_to_other_file: '<span class="badge bg-danger">هوية تخص ملفاً آخر</span>',
            guardian_file_missing: '<span class="badge bg-warning text-dark">بلا رقم ملف معيل</span>'
        };
        const statusBadge = statusBadges[item.status] || '<span class="badge bg-secondary">' + mgEscape(item.status_ar || item.status) + '</span>';

        const sourceLabels = {
            re_people: 'من سجل الأسرة (re_people)',
            identity_file: 'من ملف صاحب هوية المعيل (data)',
            file_number: 'من رقم الملف في الكفالة',
            guardian_identity: 'من هوية المعيل',
            dead_people: 'عبر هوية المكفول في جدول المتوفين'
        };

        const suggestedGuardian = item.suggested_guardian;
        const suggestedFile = suggestedGuardian && suggestedGuardian.file_id_number
            ? String(suggestedGuardian.file_id_number).trim()
            : '';

        const suggested = suggestedGuardian
            ? '<div class="small">' +
              (suggestedFile !== ''
                  ? '<span class="fw-bold text-success">' + mgEscape(suggestedFile) + '</span><br>'
                  : '') +
              '<span class="text-muted">' + mgEscape(suggestedGuardian.full_name || '—') + '</span>' +
              (suggestedGuardian.data_id_number
                  ? '<br><small class="text-muted">' + mgEscape(suggestedGuardian.data_id_number) + '</small>'
                  : '') +
              (item.suggested_source
                  ? '<br><small class="text-muted">' + mgEscape(sourceLabels[item.suggested_source] || '') + '</small>'
                  : '') +
              '</div>'
            : '<span class="text-muted small">لا يوجد مقترح - يتطلب إدخالاً يدوياً</span>';

        const linkFile = item.link_source === 'internal'
            ? (item.internal_file_number || '')
            : (item.relation_id_number || '');

        const matchCell = '<div class="small">' +
            '<div>رابط الكفالة: <span class="fw-bold">' + (mgEscape(linkFile) || '—') + '</span>' +
            (item.link_source === 'internal' ? ' <small class="text-muted">(داخلي)</small>' : '') + '</div>' +
            '<div>ملف سجل الأسرة: <span class="fw-bold">' + (mgEscape(item.orphan_re_people_guardian_file) || '—') + '</span></div>' +
            '<div>ملف صاحب الهوية: <span class="fw-bold">' + (mgEscape(item.guardian_data_file) || '—') + '</span></div>' +
            (item.orphan_in_re_people === false
                ? '<div class="text-muted"><i class="fas fa-info-circle me-1"></i>المكفول غير موجود في re_people</div>'
                : '') +
            '</div>';

        const fixBtn = '<button class="btn btn-success btn-sm mg-fix" data-index="' + index + '">' +
            '<i class="fas fa-wrench me-1"></i>إصلاح</button>';

        return '<tr id="mg-row-' + item.sponsorship_id + '">' +
            '<td class="text-center fw-bold">' + item.sponsorship_id + '</td>' +
            '<td>' + (mgEscape(item.orphan_name) || '<span class="text-muted">—</span>') +
            '<br><small class="text-muted">' + (mgEscape(item.identity_number) || '—') + '</small></td>' +
            '<td class="text-center">' + (mgEscape(item.guardian_identity_number) || '<span class="text-muted">—</span>') + '</td>' +
            '<td>' + (mgEscape(item.guardian_name) || '<span class="text-muted">—</span>') + '</td>' +
            '<td>' + matchCell + '</td>' +
            '<td class="text-center">' + statusBadge + '</td>' +
            '<td>' + suggested + '</td>' +
            '<td class="text-center">' + fixBtn + '</td>' +
            '</tr>';
    }

    function renderMissingGuardians(data) {
        missingGuardiansItems = data.items || [];

        if (!data.total) {
            $('#mg-empty').show().html(
                '<i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>' +
                '<p class="mt-3 fw-bold text-success">جميع الكفالات لديها بيانات معيل متطابقة</p>'
            );
            return;
        }

        $('#mg-total').text(data.total);
        $('#mg-empty-identity').text(data.empty_identity);
        $('#mg-not-found').text(data.identity_not_found);
        $('#mg-auto-fixable').text(data.auto_fixable);
        $('#mg-file-mismatch').text(data.file_mismatch || 0);
        $('#mg-other-file').text(data.identity_belongs_to_other_file || 0);
        $('#mg-file-missing').text(data.guardian_file_missing || 0);

        let html = '<div class="table-responsive"><table class="table table-hover table-striped align-middle">' +
            '<thead class="table-dark"><tr>' +
            '<th class="text-center" style="width:60px;">#</th>' +
            '<th>المكفول</th>' +
            '<th class="text-center">هوية المعيل</th>' +
            '<th>اسم المعيل</th>' +
            '<th style="min-width:200px;">مطابقة رقم الملف</th>' +
            '<th class="text-center">الحالة</th>' +
            '<th>المعيل المقترح</th>' +
            '<th class="text-center" style="width:110px;">الإجراء</th>' +
            '</tr></thead><tbody>';

        missingGuardiansItems.forEach(function(item, index) {
            html += buildMissingGuardianRow(item, index);
        });

        html += '</tbody></table></div>';

        $('#mg-container').html(html);
        $('#mg-stats').show();
        $('#btn-fix-all-guardians').show();
    }

    function fixMissingGuardian(sponsorshipId, newIdentity, $btn, index) {
        const original = $btn.html();

        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

        $.ajax({
            url: '{{ route("attachment-audit.missing-guardians.fix") }}',
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            data: { sponsorship_id: sponsorshipId, new_guardian_identity: newIdentity },
            success: function(response) {
                if (response.success) {
                    Swal.fire('تم', response.message || 'تم إصلاح بيانات المعيل بنجاح', 'success').then(function() {
                        $('#btn-find-missing-guardians').trigger('click');
                    });
                } else if (response.needs_manual) {
                    Swal.fire({
                        title: 'إدخال هوية المعيل',
                        html: (response.message || 'تعذر إيجاد معيل تلقائياً') + '<br><small class="text-muted">أدخل رقم هوية المعيل الصحيح من جدول المعيلين</small>',
                        input: 'text',
                        inputLabel: 'رقم هوية المعيل',
                        inputPlaceholder: 'مثال: 1234567890',
                        showCancelButton: true,
                        confirmButtonText: 'إصلاح',
                        cancelButtonText: 'إلغاء',
                        inputValidator: function(value) {
                            if (!value || !value.trim()) {
                                return 'الرجاء إدخال رقم هوية المعيل';
                            }
                        }
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            fixMissingGuardian(sponsorshipId, result.value.trim(), $btn, index);
                        } else {
                            $btn.prop('disabled', false).html(original);
                        }
                    });
                } else {
                    Swal.fire('خطأ', response.message || 'فشل الإصلاح', 'error');
                    $btn.prop('disabled', false).html(original);
                }
            },
            error: function(xhr) {
                const denied = xhr.status === 401 || xhr.status === 403;
                Swal.fire('خطأ', denied
                    ? 'لا تملك صلاحية إصلاح بيانات المعيلين (تطلب: عرض قسم إدارة الملفات أو إدارة الملفات المكررة)'
                    : ((xhr.responseJSON && xhr.responseJSON.message) || 'حدث خطأ أثناء الإصلاح'), 'error');
                $btn.prop('disabled', false).html(original);
            }
        });
    }

    $('#btn-find-missing-guardians').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الفحص...');
        $('#mg-loading-text').text('جاري فحص بيانات المعيلين...');
        $('#mg-loading').show();
        $('#mg-stats').hide();
        $('#mg-empty').hide();
        $('#btn-fix-all-guardians').hide();
        $('#mg-container').empty();

        $.ajax({
            url: '{{ route("attachment-audit.missing-guardians") }}',
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            success: function(response) {
                if (response.success) {
                    renderMissingGuardians(response.data);
                } else {
                    Swal.fire('خطأ', response.message || 'تعذر الفحص', 'error');
                }
            },
            error: function(xhr) {
                const denied = xhr.status === 401 || xhr.status === 403;
                Swal.fire('خطأ', denied
                    ? 'لا تملك صلاحية فحص بيانات المعيلين (تطلب: عرض قسم إدارة الملفات أو إدارة الملفات المكررة)'
                    : 'حدث خطأ أثناء فحص بيانات المعيلين');
            },
            complete: function() {
                resetBtnSearch($btn);
                $('#mg-loading').hide();
            }
        });
    });

    $('#mg-container').on('click', '.mg-fix', function() {
        const $btn = $(this);
        const index = $btn.data('index');
        const item = missingGuardiansItems[index];

        if (!item) return;

        fixMissingGuardian(item.sponsorship_id, '', $btn, index);
    });

    const mgFixAllHtml = '<i class="fas fa-tools me-2"></i>إصلاح الكل (كل الحالات)';

    $('#btn-fix-all-guardians').on('click', function() {
        const $btn = $(this);
        const ids = missingGuardiansItems.map(function(item) {
            return item.sponsorship_id;
        });

        if (!ids.length) {
            Swal.fire('ملاحظة', 'لا توجد صفوف في النتائج الحالية، اضغط "فحص المعيلين" أولاً', 'info');
            return;
        }

        const breakdown = {};
        missingGuardiansItems.forEach(function(item) {
            const label = item.status_ar || item.status;
            breakdown[label] = (breakdown[label] || 0) + 1;
        });

        const breakdownHtml = Object.keys(breakdown).map(function(label) {
            return mgEscape(label) + ': <b>' + breakdown[label] + '</b>';
        }).join(' | ');

        Swal.fire({
            title: 'إصلاح جميع بيانات المعيلين',
            html: 'سيتم محاولة الإصلاح التلقائي للصفوف المعروضة وعددها <b>' + ids.length +
                '</b> (وهي نفسها المرسلة للخادم):<br><small>' + breakdownHtml + '</small>' +
                '<br><small>عند تعذّر إيجاد المعيل تُترك الكفالة كما هي، وما يحتاج إدخالاً يدوياً يُصلح من زر "إصلاح" في صفّه.</small>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، أصلح الكل',
            cancelButtonText: 'إلغاء'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>جاري الإصلاح...');
            $('#mg-loading-text').text('جاري إصلاح بيانات المعيلين...');
            $('#mg-loading').show();
            $('#mg-stats').hide();

            $.ajax({
                url: '{{ route("attachment-audit.missing-guardians.fix-all") }}',
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                contentType: 'application/json',
                processData: false,
                data: JSON.stringify({ sponsorship_ids: ids }),
                success: function(response) {
                    if (response.success) {
                        let html = response.message || 'اكتمل الإصلاح';
                        if (response.data && response.data.manual_items && response.data.manual_items.length) {
                            html += '<br><small class="text-muted">كفالات تحتاج إدخالاً يدوياً: ' + mgEscape(response.data.manual_items.join('، ')) + '</small>';
                        }
                        Swal.fire('اكتمل', html, 'success').then(function() {
                            $('#btn-find-missing-guardians').trigger('click');
                        });
                    } else {
                        Swal.fire('خطأ', response.message || 'فشل الإصلاح', 'error');
                    }
                },
                error: function(xhr) {
                    const denied = xhr.status === 401 || xhr.status === 403;
                    Swal.fire('خطأ', denied
                        ? 'لا تملك صلاحية إصلاح بيانات المعيلين (تطلب: عرض قسم إدارة الملفات أو إدارة الملفات المكررة)'
                        : ((xhr.responseJSON && xhr.responseJSON.message) || 'حدث خطأ أثناء الإصلاح الجماعي'), 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(mgFixAllHtml);
                    $('#mg-loading').hide();
                }
            });
        });
    });

});
</script>
@endpush
@endsection
