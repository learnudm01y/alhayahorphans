@extends('admin.dashboard.toolbars.index')

@section('content')
    <div class="container-fluid py-4">
        <div class="row justify-content-center">
            <div class="col-lg-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header p-4" style="background: #0d6efd; border-radius: .5rem .5rem 0 0;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span style="color: #fff; font-weight: bold; font-size: 1.5rem; letter-spacing: 1px;">
                                <i class="bi bi-people-fill me-2" style="color: #fff;"></i>
                                إدارة المواطنين
                            </span>
                        </div>
                        <div class="d-flex justify-content-start gap-2">
                            <a href="{{ route('civil-registry.create') }}" class="btn btn-light btn-sm d-flex align-items-center justify-content-center">
                                <i class="bi bi-plus-circle me-1"></i>
                                إضافة مواطن
                            </a>
                            <button type="button" class="btn btn-warning btn-sm d-flex align-items-center justify-content-center"
                                    data-bs-toggle="modal" data-bs-target="#civilRegistrySearchModal">
                                <i class="fas fa-search-plus me-1"></i>
                                البحث في السجل المدني الجديد
                            </button>
                            <button type="button" class="btn btn-success btn-sm d-flex align-items-center justify-content-center"
                                    data-bs-toggle="modal" data-bs-target="#civilRegistryImportModal">
                                <i class="bi bi-upload me-1"></i>
                                رفع بيانات المواطنين
                            </button>
                        </div>
                    </div>

                    <div class="card-body">
                        {!! $dataTable->table(['class' => 'table table-bordered table-striped text-center align-middle w-100'], true) !!}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- تضمين Modal البحث المتقدم -->
    @include('admin.dashboard.civil_registry.search_modal', [
        'cities' => \App\Models\City::all(),
        'socialStatuses' => \App\Models\CI_PERSONAL_CD::all()
    ])

    <!-- Modal البحث في السجل المدني الجديد -->
    <div class="modal fade" id="civilRegistrySearchModal" tabindex="-1" aria-labelledby="civilRegistrySearchModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="civilRegistrySearchModalLabel">
                        <i class="fas fa-search-plus"></i> البحث في السجل المدني الجديد
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <!-- شاشة التحميل -->
                    <div id="civilRegistryLoadingOverlay" class="civil-loading-overlay position-absolute w-100 h-100 align-items-center justify-content-center d-none" style="background: rgba(255,255,255,0.9); z-index: 9999; display: none;">
                        <div class="text-center">
                            <div class="spinner-border text-warning" style="width: 3rem; height: 3rem;" role="status">
                                <span class="visually-hidden">جاري البحث...</span>
                            </div>
                            <p class="mt-3 text-muted fw-bold">جاري البحث في السجل المدني الجديد...</p>
                        </div>
                    </div>

                    <!-- محتوى النموذج -->
                    <div class="container-fluid p-4">
                        <!-- إحصائيات قاعدة البيانات -->
                        <div id="civilRegistryStats" class="row mb-4">
                            <div class="col-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i>
                                    جاري تحميل إحصائيات قاعدة البيانات الجديدة...
                                </div>
                            </div>
                        </div>

                        <!-- نموذج البحث -->
                        <form id="civilRegistrySearchForm">
                            <div class="row">
                                <!-- البحث النصي -->
                                <div class="col-md-6 mb-3">
                                    <label for="civil_search_text" class="form-label">نص البحث</label>
                                    <input type="text" class="form-control" id="civil_search_text" name="search_text" placeholder="ادخل الاسم أو رقم الهوية...">
                                    <small class="form-text text-muted">يمكنك البحث بالاسم الكامل أو جزء منه أو رقم الهوية</small>
                                </div>

                                <!-- نوع البحث -->
                                <div class="col-md-6 mb-3">
                                    <label for="civil_search_type" class="form-label">نوع البحث</label>
                                    <select class="form-select" id="civil_search_type" name="search_type">
                                        <option value="quick">البحث السريع</option>
                                        <option value="advanced">البحث المتقدم</option>
                                        <option value="comprehensive">البحث الشامل</option>
                                        <option value="id_only">البحث برقم الهوية فقط</option>
                                        <option value="name_only">البحث بالاسم فقط</option>
                                        <option value="family_relations" style="background-color: #d4edda; font-weight: bold;">🌳 البحث العائلي (عرض العائلة كاملة)</option>
                                    </select>
                                    <small class="form-text text-success" id="familySearchHint" style="display: none;">
                                        <i class="fas fa-info-circle"></i> البحث العائلي: سيتم عرض جميع أفراد العائلة المرتبطين بالشخص
                                    </small>
                                </div>

                                <!-- الجنس -->
                                <div class="col-md-4 mb-3">
                                    <label for="civil_gender" class="form-label">الجنس</label>
                                    <select class="form-select" id="civil_gender" name="gender">
                                        <option value="">الكل</option>
                                        <option value="1">ذكر</option>
                                        <option value="2">أنثى</option>
                                    </select>
                                </div>

                                <!-- سنة الميلاد -->
                                <div class="col-md-4 mb-3">
                                    <label for="civil_birth_year" class="form-label">سنة الميلاد</label>
                                    <input type="number" class="form-control" id="civil_birth_year" name="birth_year" min="1900" max="{{ date('Y') }}" placeholder="مثال: 1990">
                                </div>

                                <!-- حالة الحياة -->
                                <div class="col-md-4 mb-3">
                                    <label for="civil_is_alive" class="form-label">حالة الحياة</label>
                                    <select class="form-select" id="civil_is_alive" name="is_alive">
                                        <option value="">الكل</option>
                                        <option value="1">حي</option>
                                        <option value="0">متوفي</option>
                                    </select>
                                </div>

                                <!-- عدد النتائج -->
                                <div class="col-md-6 mb-3">
                                    <label for="civil_limit" class="form-label">عدد النتائج</label>
                                    <select class="form-select" id="civil_limit" name="limit">
                                        <option value="20">20 نتيجة</option>
                                        <option value="50" selected>50 نتيجة</option>
                                        <option value="100">100 نتيجة</option>
                                        <option value="200">200 نتيجة</option>
                                    </select>
                                </div>

                                <!-- أزرار التحكم -->
                                <div class="col-md-6 mb-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-warning me-2">
                                        <i class="fas fa-search"></i> بحث
                                    </button>
                                    <button type="button" class="btn btn-secondary me-2" id="civilClearForm">
                                        <i class="fas fa-eraser"></i> مسح
                                    </button>
                                    <button type="button" class="btn btn-info" id="civilTestConnection">
                                        <i class="fas fa-plug"></i> اختبار الاتصال
                                    </button>
                                </div>
                            </div>
                        </form>

                        <!-- النتائج -->
                        <div id="civilRegistryResults" class="mt-4" style="display: none;">
                            <hr>
                            <h5><i class="fas fa-list"></i> نتائج البحث في السجل المدني الجديد</h5>
                            <div id="civilRegistryResultsContent"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="row w-100">
                        <div class="col-md-6 text-start">
                            <small class="text-muted" id="civilSearchInfo">جاهز للبحث في السجل المدني الجديد</small>
                        </div>
                        <div class="col-md-6 text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times"></i> إغلاق
                            </button>
                            <button type="button" class="btn btn-danger" id="civilClearCache">
                                <i class="fas fa-trash"></i> مسح الكاش
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal عرض تفاصيل الشخص مع الحسابات البنكية -->
    <div class="modal fade" id="personDetailsModal" tabindex="-1" aria-labelledby="personDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="personDetailsModalLabel">
                        <i class="fas fa-user-circle"></i> تفاصيل الشخص
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="personDetailsContent">
                    <!-- Loading Spinner -->
                    <div class="text-center py-5" id="personDetailsLoading">
                        <div class="spinner-border text-info" style="width: 3rem; height: 3rem;" role="status">
                            <span class="visually-hidden">جاري التحميل...</span>
                        </div>
                        <p class="mt-3 text-muted">جاري تحميل البيانات...</p>
                    </div>
                    <!-- محتوى التفاصيل -->
                    <div id="personDetailsData" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> إغلاق
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal إضافة حساب بنكي -->
    <div class="modal fade" id="addBankAccountModal" tabindex="-1" aria-labelledby="addBankAccountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="addBankAccountModalLabel">
                        <i class="fas fa-university"></i> إضافة حساب بنكي جديد
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="addBankAccountForm">
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>معلومات الشخص:</strong>
                            <div id="personInfoDisplay" class="mt-2"></div>
                        </div>

                        <input type="hidden" id="bank_file_id_number" name="file_id_number">
                        <input type="hidden" id="bank_re_id_number" name="re_id_number">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">اسم البنك <span class="text-danger">*</span></label>
                                <select name="bank_name" class="form-select" required>
                                    <option value="">اختر البنك</option>
                                    @foreach($bank_name ?? [] as $bank)
                                        <option value="{{ $bank->id }}">{{ $bank->description }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">اسم صاحب الحساب <span class="text-danger">*</span></label>
                                <input type="text" name="re_guardian_name" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">رقم هوية صاحب الحساب</label>
                                <input type="text" name="person_owner_identity_number" class="form-control"
                                       inputmode="numeric" pattern="[0-9]*" maxlength="9"
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">رقم الهاتف</label>
                                <input type="text" name="re_phone_number" class="form-control"
                                       inputmode="numeric" pattern="[0-9]*" maxlength="10"
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">IBAN (دولار)</label>
                                <input type="text" name="iban_usd" class="form-control" maxlength="34"
                                       placeholder="PS00XXXX0000000000000000000">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">IBAN (شيكل)</label>
                                <input type="text" name="iban_shekel" class="form-control" maxlength="34"
                                       placeholder="PS00XXXX0000000000000000000">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times"></i> إلغاء
                        </button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save"></i> حفظ الحساب البنكي
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <!-- Modal رفع بيانات المواطنين إلى السجل المدني -->
    <div class="modal fade" id="civilRegistryImportModal" tabindex="-1" aria-labelledby="civilRegistryImportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="civilRegistryImportModalLabel">
                        <i class="bi bi-upload me-2"></i> رفع بيانات المواطنين إلى السجل المدني
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('civil-registry.import') }}" enctype="multipart/form-data" id="civilRegistryImportForm">
                    @csrf
                    <div class="modal-body">
                        @if($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>طريقة الاستخدام:</strong>
                            <ol class="mb-0 mt-2">
                                <li>حمّل <a href="{{ route('civil-registry.import-template') }}" target="_blank" class="alert-link">قالب رفع المواطنين</a> وعبّئه بالبيانات.</li>
                                <li>اختر ملفاً واحداً أو أكثر ثم اضغط زر "رفع".</li>
                                <li>تُعالَج الملفات واحداً تلو الآخر، وسيتم تجاهل أرقام الهوية المكررة (الموجودة مسبقاً أو المتكررة بين الملفات).</li>
                            </ol>
                        </div>

                        <div class="mb-3">
                            <label for="excel_files" class="form-label">ملفات Excel <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" id="excel_files" name="excel_files[]"
                                   accept=".xlsx,.xls,.csv" multiple required>
                            <div class="form-text">يمكنك اختيار أكثر من ملف وسيتم معالجتها واحداً تلو الآخر. الصيغ المدعومة: XLSX / XLS / CSV (الحد الأقصى 10MB لكل ملف)</div>
                        </div>

                        <div class="alert alert-light border">
                            <strong>الأعمدة المتوقعة في القالب:</strong>
                            <span class="text-muted">رقم الهوية / CI_ID_NUM (مطلوب)، الاسم الأول، اسم الأب، اسم الجد، اسم العائلة، اسم الأم، تاريخ الميلاد (YYYY-MM-DD أو DD/MM/YYYY)، الجنس، الحالة الاجتماعية، حالة/تاريخ الوفاة، المدينة، الشارع، رقم المنزل — يدعم الرؤوس العربية أو الإنجليزية</span>
                        </div>

                        <div id="civilImportProgress" class="d-none">
                            <div class="card border-0 mb-2">
                                <div class="card-header bg-success text-white py-2 small">
                                    <i class="bi bi-bar-chart-steps me-2"></i> تقدّم رفع ومعالجة الملفات
                                </div>
                                <div class="card-body py-3">
                                    <div id="civilImportFileRows"></div>
                                </div>
                            </div>
                            <div id="civilImportSummary" class="alert d-none mb-0 small"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg"></i> إلغاء
                        </button>
                        <button type="submit" class="btn btn-success" id="civilImportSubmitBtn">
                            <i class="bi bi-upload"></i> رفع البيانات
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <!-- Modal تقرير أخطاء الرفع -->
    <div class="modal fade" id="civilImportErrorsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i> تقرير أخطاء الرفع</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <button type="button" id="civilErrorsDownloadBtn" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-download me-1"></i> تحميل التقرير (TXT)
                        </button>
                    </div>
                    <div id="civilErrorsList" class="border rounded p-2 bg-light" style="max-height:400px;overflow:auto;white-space:pre-wrap;font-size:12px;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scriptsCode')
    {!! $dataTable->scripts() !!}

    <!-- ملفات CSS و JavaScript للبحث المتقدم -->
    <link href="{{ asset('css/person-search.css') }}" rel="stylesheet">
    <script src="{{ asset('js/person-search.js') }}"></script>

    <script>
        // لا تغييرات هنا لأن التسريع يجب أن يتم في الاستعلامات وقاعدة البيانات وليس في الواجهة
        document.addEventListener('DOMContentLoaded', function () {
            var lastErrors = [];

            // عرض تقرير أخطاء الرفع في نافذة منبثقة
            function showErrorsReport(err) {
                var lines = err.map(function (s) { return '• ' + s; }).join('\n') || 'لا توجد أخطاء مسجلة.';
                $('#civilErrorsList').text(lines);
                var modal = $('#civilImportErrorsModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modal[0]).show();
                } else {
                    modal.modal('show');
                }
            }

            // تحميل التقرير كملف نصي
            $('#civilErrorsDownloadBtn').on('click', function () {
                var text = 'تقرير أخطاء رفع المواطنين إلى السجل المدني\n' +
                    'عدد الأخطاء: ' + lastErrors.length + '\n' +
                    '=============================================\n' +
                    lastErrors.map(function (s) { return '- ' + s; }).join('\n');
                var blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'تقرير_أخطاء_الرفع.txt';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(a.href);
            });
            // رفع عدة ملفات واحداً تلو الآخر مع شريط تقدّم لكل ملف
            $('#civilRegistryImportForm').on('submit', function (e) {
                e.preventDefault();
                var files = $('#excel_files')[0] ? $('#excel_files')[0].files : [];
                if (!files.length) return;

                var total = files.length;
                var summary = { imported: 0, duplicates: 0, errors: 0 };
                var allErrors = [];
                var token = $('meta[name="csrf-token"]').attr('content');
                var url = @json(route('civil-registry.import'));

                $('#civilImportSummary').addClass('d-none').empty();
                $('#civilImportFileRows').empty();
                $('#civilImportProgress').removeClass('d-none');
                $('#civilImportSubmitBtn').prop('disabled', true);

                // بناء صف تقدّم لكل ملف
                $.each(files, function (i, file) {
                    var rowId = 'file-row-' + i;
                    var nameSafe = $('<div>').text(file.name).html();
                    $('<div class="row-imp mb-2" id="' + rowId + '">' +
                        '<div class="d-flex justify-content-between small mb-1">' +
                        '<span class="text-truncate me-2">' + nameSafe + '</span>' +
                        '<span class="file-status text-muted text-nowrap">بانتظار الرفع</span>' +
                        '</div>' +
                        '<div class="progress" style="height:14px;">' +
                        '<div class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width:0%"></div>' +
                        '</div>' +
                        '</div>').appendTo('#civilImportFileRows');
                });

                function nextFile(i) {
                    if (i >= total) { finish(); return; }
                    var file = files[i];
                    var $row = $('#file-row-' + i);
                    var $bar = $row.find('.progress-bar');
                    var $status = $row.find('.file-status');

                    var fd = new FormData();
                    fd.append('excel_files[]', file);

                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', url, true);
                    xhr.setRequestHeader('X-CSRF-TOKEN', token);
                    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                    xhr.setRequestHeader('Accept', 'application/json');
                    xhr.upload.onprogress = function (ev) {
                        if (ev.lengthComputable) {
                            var pct = Math.round((ev.loaded / ev.total) * 100);
                            if (pct > 90) pct = 90;
                            $bar.css('width', pct + '%');
                            $status.text('جاري الرفع ' + pct + '%').removeClass('text-muted text-success text-danger').addClass('text-primary');
                        }
                    };
                    xhr.onload = function () {
                        var resp = null;
                        try { resp = JSON.parse(xhr.responseText); } catch (err) {}
                        if (xhr.status >= 200 && xhr.status < 300 && resp && (resp.success || resp.duplicates > 0 || resp.imported > 0)) {
                            $bar.css('width', '100%').removeClass('bg-danger').addClass('bg-success');
                            $status.text('تم: رفع ' + resp.imported + '، مكرر ' + resp.duplicates + '، أخطاء ' + (resp.errors_count || 0))
                                   .removeClass('text-muted text-primary text-danger').addClass('text-success');
                            summary.imported += resp.imported || 0;
                            summary.duplicates += resp.duplicates || 0;
                            summary.errors += resp.errors_count || 0;
                            if (resp.errors && resp.errors.length) allErrors = allErrors.concat(resp.errors);
                        } else {
                            $bar.css('width', '100%').removeClass('bg-success').addClass('bg-danger');
                            var msg = (resp && (resp.message || (resp.errors || []).join('، '))) || 'فشل معالجة الملف';
                            var short = msg.length > 90 ? msg.substr(0, 90) + '…' : msg;
                            $status.text(short).removeClass('text-muted text-primary').addClass('text-danger');
                            if (resp && (typeof resp.errors_count !== 'undefined' || (resp.errors && resp.errors.length))) {
                                summary.errors += resp.errors_count || resp.errors.length;
                                if (resp.errors && resp.errors.length) allErrors = allErrors.concat(resp.errors);
                            } else {
                                summary.errors += 1;
                                if (resp && resp.message) allErrors.push(resp.message);
                            }
                        }
                        nextFile(i + 1);
                    };
                    xhr.onerror = function () {
                        $bar.css('width', '100%').removeClass('bg-success').addClass('bg-danger');
                        $status.text('تعذر الاتصال بالخادم').removeClass('text-muted').addClass('text-danger');
                        summary.errors += 1;
                        nextFile(i + 1);
                    };
                    xhr.send(fd);
                }

                function finish() {
                    lastErrors = allErrors;
                    $('#civilImportSubmitBtn').prop('disabled', false).html('<i class="bi bi-upload"></i> رفع البيانات');
                    $('#excel_files').val('');

                    // عرض تقرير الأخطاء عند وجودها
                    if (allErrors.length) showErrorsReport(allErrors);

                    var warnClass = summary.errors && !summary.imported ? 'alert-danger' : 'alert-success';
                    var $sum = $('#civilImportSummary').removeClass('alert-danger alert-success').addClass(warnClass);
                    var html = '<strong>اكتمل الرفع:</strong> إجمالي مستورد ' + summary.imported +
                        '، مكرر ' + summary.duplicates + '، أخطاء ' + summary.errors + ' — من أصل ' + total + ' ملف.';
                    if (allErrors.length) {
                        html += ' <button type="button" class="btn btn-sm btn-outline-danger ms-2" id="civilViewErrorsBtn"><i class="bi bi-list-check me-1"></i>عرض تقرير الأخطاء</button>';
                    }
                    $sum.html(html);
                    $('#civilViewErrorsBtn').off('click').on('click', function () { showErrorsReport(allErrors); });

                    if (summary.imported > 0) {
                        try {
                            if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable('#persons-table')) {
                                jQuery('#persons-table').DataTable().ajax.reload(null, false);
                            }
                        } catch (e) {
                            console.warn('تعذر تحديث جدول السجل المدني بعد الاستيراد', e);
                        }
                    }
                }

                nextFile(0);
            });
            $(document).on('preInit.dt', '#persons-table', function () {
                var table = $('#persons-table').DataTable();
                $('#search-ci-id-num').on('keyup change', function () {
                    table.column(0).search(this.value).draw();
                });
                $('#search-ci-first-arb').on('keyup change', function () {
                    table.column(1).search(this.value).draw();
                });
                $('#search-ci-father-arb').on('keyup change', function () {
                    table.column(2).search(this.value).draw();
                });
                $('#search-ci-grand-father-arb').on('keyup change', function () {
                    table.column(3).search(this.value).draw();
                });
                $('#search-ci-family-arb').on('keyup change', function () {
                    table.column(4).search(this.value).draw();
                });
            });
            $('#persons-table').on('click', '.delete-btn', function (event) {
                event.preventDefault();
                var form = $(this).closest('form');
                var deleteUrl = form.attr('action');

                Swal.fire({
                    title: 'هل أنت متأكد؟',
                    text: 'لن تتمكن من التراجع عن هذا الإجراء!',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'نعم، احذف!',
                    cancelButtonText: 'إلغاء'
                }).then((result) => {
                    if (result.isConfirmed) {
                        form.off('submit').submit();
                    }
                });
            });
        });
    </script>

    <!-- Scout Search Modal -->
    @include('admin.dashboard.civil_registry.scout_search_modal')

    <!-- Scout Search CSS المعزول -->
    <link rel="stylesheet" href="{{ asset('css/scout-search-isolated.css') }}">

    <!-- Scout Search JavaScript المحسن -->
    <script src="{{ asset('js/scout-search-fixed.js') }}"></script>

    <!-- JavaScript للتحكم في البحث في السجل المدني -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // إظهار/إخفاء تلميح البحث العائلي
        $('#civil_search_type').on('change', function() {
            if ($(this).val() === 'family_relations') {
                $('#familySearchHint').show();
            } else {
                $('#familySearchHint').hide();
            }
        });

        // تحميل إحصائيات قاعدة البيانات عند فتح المودال
        $('#civilRegistrySearchModal').on('shown.bs.modal', function () {
            loadCivilRegistryStats();
        });

        // إخفاء الـ spinner عند إغلاق المودال أيضاً
        $('#civilRegistrySearchModal').on('hidden.bs.modal', function () {
            showCivilRegistryLoading(false);
        });

        // تحميل إحصائيات قاعدة البيانات
        function loadCivilRegistryStats() {
            fetch('/api/civil-registry/database-stats')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const stats = data.data;
                        $('#civilRegistryStats').html(`
                            <div class="col-12">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="card bg-info text-white">
                                            <div class="card-body text-center">
                                                <h4>${stats.total_records.toLocaleString()}</h4>
                                                <small>إجمالي السجلات</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-success text-white">
                                            <div class="card-body text-center">
                                                <h4>${stats.alive_records.toLocaleString()}</h4>
                                                <small>الأحياء</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-warning text-dark">
                                            <div class="card-body text-center">
                                                <h4>${stats.male_records.toLocaleString()}</h4>
                                                <small>الذكور</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-primary text-white">
                                            <div class="card-body text-center">
                                                <h4>${stats.female_records.toLocaleString()}</h4>
                                                <small>الإناث</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `);
                    }
                })
                .catch(error => {
                    console.error('خطأ في تحميل الإحصائيات:', error);
                    $('#civilRegistryStats').html(`
                        <div class="col-12">
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                خطأ في تحميل إحصائيات قاعدة البيانات
                            </div>
                        </div>
                    `);
                });
        }

        // نموذج البحث
        $('#civilRegistrySearchForm').on('submit', function(e) {
            e.preventDefault();

            const searchText = $('#civil_search_text').val().trim();
            const searchType = $('#civil_search_type').val();

            if (!searchText) {
                alert('يرجى إدخال نص للبحث');
                return;
            }

            performCivilRegistrySearch();
        });

        // تنفيذ البحث
        window._lastCivilSearchIds = [];
        function performCivilRegistrySearch() {
            window._lastCivilSearchIds = [];
            showCivilRegistryLoading(true);

            const formData = new FormData($('#civilRegistrySearchForm')[0]);
            const searchParams = new URLSearchParams();

            for (let [key, value] of formData.entries()) {
                if (value) {
                    searchParams.append(key, value);
                }
            }

            const searchType = $('#civil_search_type').val();
            let endpoint = '/api/civil-registry/search';

            // التحقق من نوع البحث العائلي
            if (searchType === 'family_relations') {
                performFamilyRelationsSearchInModal();
                return;
            }

            switch(searchType) {
                case 'quick':
                    endpoint = '/api/civil-registry/quick-search';
                    break;
                case 'advanced':
                    endpoint = '/api/civil-registry/advanced-search';
                    break;
                case 'comprehensive':
                    endpoint = '/api/civil-registry/comprehensive-search';
                    break;
                case 'id_only':
                    endpoint = '/api/civil-registry/search-by-id';
                    break;
                case 'name_only':
                    endpoint = '/api/civil-registry/search-by-name';
                    break;
            }

            const startTime = Date.now();

            fetch(`${endpoint}?${searchParams.toString()}`)
                .then(response => response.json())
                .then(data => {
                    const endTime = Date.now();
                    const searchDuration = ((endTime - startTime) / 1000).toFixed(2);

                    // إخفاء شاشة التحميل فوراً عند استلام النتائج
                    showCivilRegistryLoading(false);

                    if (data.success) {
                        displayCivilRegistryResults(data.data, searchDuration);
                        updateSearchInfo(`تم العثور على ${data.data.length} نتيجة في ${searchDuration} ثانية`);
                    } else {
                        $('#civilRegistryResults').hide();
                        updateSearchInfo(`خطأ في البحث: ${data.message}`);
                        alert(`خطأ في البحث: ${data.message}`);
                    }
                })
                .catch(error => {
                    // إخفاء شاشة التحميل في حالة الخطأ أيضاً
                    showCivilRegistryLoading(false);
                    console.error('خطأ في البحث:', error);
                    $('#civilRegistryResults').hide();
                    updateSearchInfo('خطأ في الاتصال بالخادم');
                    alert('حدث خطأ في البحث. يرجى المحاولة مرة أخرى.');
                });
        }

        // عرض النتائج
        function displayCivilRegistryResults(results, searchDuration) {
            // إخفاء شاشة التحميل أولاً
            showCivilRegistryLoading(false);

            // توحيد بنية النتائج (البحث الشامل يعيد كائن مجموعات بدلاً من مصفوفة واحدة)
            if (results && !Array.isArray(results) && typeof results === 'object') {
                const merged = [];
                const seen = new Set();
                const groups = [results.main_records, results.by_id_results, results.by_name_results];
                groups.forEach(group => {
                    const list = Array.isArray(group) ? group : (group ? [group] : []);
                    list.forEach(p => {
                        if (!p) return;
                        const key = p.CI_ID_NUM || p.id_number || p.ID;
                        if (!seen.has(key)) {
                            seen.add(key);
                            merged.push(p);
                        }
                    });
                });
                results = merged;
            } else if (!Array.isArray(results)) {
                results = results ? [results] : [];
            }

            const seenSearchIds = new Set();
            window._lastCivilSearchIds = [];
            results.forEach(p => {
                const cleanId = String((p && (p.CI_ID_NUM || p.id_number)) || '').replace(/[^0-9]/g, '');
                if (cleanId && !seenSearchIds.has(cleanId)) {
                    seenSearchIds.add(cleanId);
                    window._lastCivilSearchIds.push(cleanId);
                }
            });

            if (results.length === 0) {
                $('#civilRegistryResultsContent').html(`
                    <div class="alert alert-warning text-center">
                        <i class="fas fa-search"></i>
                        <h5>لم يتم العثور على نتائج</h5>
                        <p>لم يتم العثور على أي سجلات تطابق معايير البحث.</p>
                    </div>
                `);
            } else {
                let html = `
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h6 class="mb-0">عدد النتائج: ${results.length}</h6>
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <small class="text-muted">وقت البحث: ${searchDuration} ثانية</small>
                            ${window._lastCivilSearchIds.length ? `<button type="button" class="btn btn-sm btn-success civil-copy-all-results-btn" onclick="copyAllCivilSearchResults(this)">
                                <i class="fas fa-copy"></i> نسخ جميع النتائج مع العنوان والهاتف
                            </button>` : ''}
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-warning">
                                <tr>
                                    <th>رقم الهوية</th>
                                    <th>الاسم الكامل</th>
                                    <th>الجنس</th>
                                    <th>تاريخ الميلاد</th>
                                    <th>العمر</th>
                                    <th>الحالة</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                `;

                results.forEach(person => {
                    // بناء الاسم الكامل من الأعمدة المنفصلة
                    const fullName = [
                        person.CI_FIRST_ARB || '',
                        person.CI_FATHER_ARB || '',
                        person.CI_GRAND_FATHER_ARB || '',
                        person.CI_FAMILY_ARB || ''
                    ].filter(name => name.trim()).join(' ');

                    const age = person.CI_BIRTH_DT ? calculateAge(person.CI_BIRTH_DT) : 'غير محدد';
                    const gender = person.CI_SEX_CD == 1 ? 'ذكر' : (person.CI_SEX_CD == 2 ? 'أنثى' : 'غير محدد');
                    const isAlive = !person.CI_DEAD_DT || Number(person.CI_DEAD_DT) === 0;
                    const status = isAlive ? '<span class="badge bg-success">حي</span>' : '<span class="badge bg-danger">متوفي</span>';
                    const rowId = String(person.ID || person.id || '').replace(/[^0-9]/g, '');
                    const idNumber = String(person.CI_ID_NUM || person.id_number || '').replace(/[^0-9]/g, '');
                    const editUrl = rowId ? (@json(url('/admin/civil-registry')) + '/' + rowId + '/edit') : '';

                    html += `
                        <tr>
                            <td><strong>${person.id_number || person.CI_ID_NUM || 'غير محدد'}</strong></td>
                            <td>${fullName || 'غير محدد'}</td>
                            <td>${gender}</td>
                            <td>${person.CI_BIRTH_DT ? new Date(person.CI_BIRTH_DT).toLocaleDateString('ar-EG') : 'غير محدد'}</td>
                            <td>${age}</td>
                            <td>${status}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 justify-content-center">
                                    ${rowId ? `<button type="button" class="btn btn-sm btn-outline-info" onclick="showPersonDetails('${rowId}')">
                                        <i class="fas fa-eye"></i> عرض
                                    </button>` : ''}
                                    ${editUrl ? `<a href="${editUrl}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-edit"></i> تعديل
                                    </a>` : ''}
                                    ${idNumber ? `<button type="button" class="btn btn-sm btn-outline-success" onclick="selectPersonAndSearch('${idNumber}')">
                                        <i class="fas fa-users"></i> أفراد الأسرة
                                    </button>` : ''}
                                    ${rowId ? `<button type="button" class="btn btn-sm btn-outline-secondary civil-copy-row-btn" onclick="copyCivilPersonDetailsByPk('${rowId}')">
                                        <i class="fas fa-copy"></i> نسخ
                                    </button>` : ''}
                                    ${rowId ? `<button type="button" class="btn btn-sm btn-outline-success civil-excel-copy-row-btn" title="نسخ صف بأعمدة قابل للصق في إكسل" onclick="copyCivilExcelByPk('${rowId}')">
                                        <i class="fas fa-file-excel"></i> نسخ لإكسل
                                    </button>` : ''}
                                </div>
                            </td>
                        </tr>
                    `;
                });

                html += `
                            </tbody>
                        </table>
                    </div>
                `;

                $('#civilRegistryResultsContent').html(html);
            }

            $('#civilRegistryResults').show();
        }

        // حساب العمر
        function calculateAge(birthDate) {
            if (!birthDate) return 'غير محدد';
            const today = new Date();
            const birth = new Date(birthDate);
            let age = today.getFullYear() - birth.getFullYear();
            const monthDiff = today.getMonth() - birth.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
                age--;
            }
            return age + ' سنة';
        }

        // ==================== دالة البحث العائلي داخل Modal السجل المدني ====================
        function performFamilyRelationsSearchInModal() {
            const searchText = $('#civil_search_text').val().trim();

            if (!searchText) {
                alert('يرجى إدخال رقم الهوية أو الاسم للبحث العائلي');
                showCivilRegistryLoading(false);
                return;
            }

            updateSearchInfo('جاري البحث عن العلاقات العائلية...');

            const startTime = Date.now();

            // تحديد نوع البحث: رقم أم اسم
            const isIdNumber = /^\d+$/.test(searchText);
            const endpoint = isIdNumber
                ? '/admin/family-relations/search'
                : '/admin/family-relations/search-by-name';
            const requestBody = isIdNumber
                ? { id_number: searchText }
                : { name: searchText };

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(requestBody)
            })
            .then(response => response.json())
            .then(data => {
                const endTime = Date.now();
                const searchDuration = ((endTime - startTime) / 1000).toFixed(2);

                showCivilRegistryLoading(false);

                if (data.success) {
                    // التحقق من وجود نتائج متعددة
                    if (data.data.multiple_results) {
                        displayMultiplePersonsSelection(data.data.persons, searchDuration);
                    } else {
                        displayFamilyRelationsInModal(data.data, searchDuration);
                        updateSearchInfo(`تم العثور على ${data.data.family_members.length} فرد من العائلة في ${searchDuration} ثانية`);
                    }
                } else {
                    $('#civilRegistryResults').hide();
                    updateSearchInfo(`خطأ: ${data.message}`);
                    alert(`خطأ: ${data.message}`);
                }
            })
            .catch(error => {
                showCivilRegistryLoading(false);
                console.error('خطأ في البحث العائلي:', error);
                $('#civilRegistryResults').hide();
                updateSearchInfo('خطأ في الاتصال بالخادم');
                alert('حدث خطأ في البحث العائلي. يرجى المحاولة مرة أخرى.');
            });
        }

        // عرض قائمة الأشخاص المتعددين للاختيار
        function displayMultiplePersonsSelection(persons, searchDuration) {
            window._lastCivilSearchIds = [];
            let html = `
                <div class="alert alert-warning">
                    <h5><i class="fas fa-exclamation-triangle"></i> تم العثور على ${persons.length} شخص مطابق!</h5>
                    <p>يرجى اختيار الشخص المناسب من القائمة أدناه:</p>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover table-bordered">
                        <thead class="table-warning">
                            <tr>
                                <th>اختيار</th>
                                <th>رقم الهوية</th>
                                <th>الاسم الكامل</th>
                                <th>الجنس</th>
                                <th>العمر</th>
                                <th>الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            persons.forEach(person => {
                const statusBadge = person.is_alive
                    ? '<span class="badge bg-success">حي</span>'
                    : '<span class="badge bg-danger">متوفي</span>';

                html += `
                    <tr style="cursor: pointer;" onclick="selectPersonAndSearch('${person.id_number}')">
                        <td class="text-center">
                            <button class="btn btn-sm btn-primary" onclick="selectPersonAndSearch('${person.id_number}'); event.stopPropagation();">
                                <i class="fas fa-hand-pointer"></i> اختيار
                            </button>
                        </td>
                        <td><strong>${person.id_number}</strong></td>
                        <td>${person.full_name}</td>
                        <td>${person.gender}</td>
                        <td>${person.age}</td>
                        <td>${statusBadge}</td>
                    </tr>
                `;
            });

            html += `
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-info mt-3">
                    <small>
                        <i class="fas fa-info-circle"></i>
                        <strong>ملاحظة:</strong> اضغط على أي صف أو زر "اختيار" لعرض العائلة الكاملة للشخص المختار.
                    </small>
                </div>
            `;

            $('#civilRegistryResultsContent').html(html);
            $('#civilRegistryResults').show();
            updateSearchInfo(`تم العثور على ${persons.length} شخص مطابق في ${searchDuration} ثانية`);
        }

        // اختيار شخص من القائمة والبحث عن عائلته
        window.selectPersonAndSearch = function(idNumber) {
            showCivilRegistryLoading(true);
            updateSearchInfo('جاري تحميل بيانات العائلة...');

            const startTime = Date.now();

            fetch('/admin/family-relations/search', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ id_number: idNumber })
            })
            .then(response => response.json())
            .then(data => {
                const endTime = Date.now();
                const searchDuration = ((endTime - startTime) / 1000).toFixed(2);

                showCivilRegistryLoading(false);

                if (data.success) {
                    displayFamilyRelationsInModal(data.data, searchDuration);
                    updateSearchInfo(`تم العثور على ${data.data.family_members.length} فرد من العائلة في ${searchDuration} ثانية`);
                } else {
                    alert(`خطأ: ${data.message}`);
                }
            })
            .catch(error => {
                showCivilRegistryLoading(false);
                console.error('خطأ:', error);
                alert('حدث خطأ في تحميل بيانات العائلة');
            });
        }

        // عرض نتائج البحث العائلي في Modal السجل المدني
        function displayFamilyRelationsInModal(data, searchDuration) {
            window._lastCivilSearchIds = [];
            showCivilRegistryLoading(false);

            const person = data.person;
            const familyMembers = data.family_members;
            const stats = data.statistics;
            const searchedIdNumber = String(person.id_number || '').replace(/[^0-9]/g, '');
            const familyExcelIds = [];
            const seenExcelIds = new Set();
            const pushExcelId = (raw) => {
                const clean = String(raw || '').replace(/[^0-9]/g, '');
                if (clean && !seenExcelIds.has(clean)) { seenExcelIds.add(clean); familyExcelIds.push(clean); }
            };
            (Array.isArray(familyMembers) ? familyMembers : []).forEach(m => {
                pushExcelId(m.id_number);
                (Array.isArray(m.children) ? m.children : []).forEach(c => pushExcelId(c.id_number));
            });
            window._lastFamilyExcelIds = familyExcelIds;

            let html = `
                <div class="alert alert-success">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0"><i class="fas fa-user-circle"></i> معلومات الشخص المبحوث عنه:</h5>
                        <div class="d-flex gap-2 flex-wrap">
                            ${searchedIdNumber ? `<button type="button" class="btn btn-sm btn-primary family-copy-main-btn" onclick="copyCivilPersonDetailsByIdNumber('${searchedIdNumber}')">
                                <i class="fas fa-copy"></i> نسخ البيانات المتوفرة
                            </button>` : ''}
                            ${searchedIdNumber ? `<button type="button" class="btn btn-sm btn-success family-excel-main-btn" onclick="copyCivilExcelByIdNumber('${searchedIdNumber}')">
                                <i class="fas fa-file-excel"></i> نسخ لإكسل
                            </button>` : ''}
                            ${window._lastFamilyExcelIds.length ? `<button type="button" class="btn btn-sm btn-outline-success family-excel-all-btn" onclick="copyAllCivilFamilyExcel()">
                                <i class="fas fa-file-excel"></i> نسخ جميع الأفراد لإكسل
                            </button>` : ''}
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <p><strong>رقم الهوية:</strong> <span class="badge bg-primary fs-6">${person.id_number}</span></p>
                            <p><strong>الاسم الكامل:</strong> ${person.full_name}</p>
                            <p><strong>تاريخ الميلاد:</strong> ${person.birth_date ? new Date(person.birth_date).toLocaleDateString('ar-EG') : 'غير محدد'}</p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>العمر:</strong> ${person.age}</p>
                            <p><strong>الجنس:</strong> ${person.gender}</p>
                            <p><strong>الحالة:</strong> <span class="badge ${person.is_alive ? 'bg-success' : 'bg-danger'}">${person.status}</span></p>
                        </div>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-4">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center py-2">
                                <h4 class="mb-0">${stats.total_relations}</h4>
                                <small>إجمالي العلاقات</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center py-2">
                                <h4 class="mb-0">${Object.keys(stats.relation_types).length}</h4>
                                <small>أنواع العلاقات</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-warning text-dark">
                            <div class="card-body text-center py-2">
                                <h4 class="mb-0">${searchDuration} ثانية</h4>
                                <small>وقت البحث</small>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            if (familyMembers.length === 0) {
                html += `
                    <div class="alert alert-warning text-center">
                        <i class="fas fa-info-circle"></i>
                        <h5>لا توجد علاقات عائلية</h5>
                        <p>لم يتم العثور على أي أفراد عائلة مرتبطين بهذا الشخص.</p>
                    </div>
                `;
            } else {
                // جمع كل الأفراد في جدول واحد مع إزالة التكرار
                let allMembers = [];
                let addedIds = new Set(); // لتتبع الأرقام المضافة وتجنب التكرار

                // إضافة الأشخاص الرئيسيين (الأب، الأم، إلخ)
                familyMembers.forEach(member => {
                    if (!addedIds.has(member.id_number)) {
                        allMembers.push({
                            id_number: member.id_number,
                            full_name: member.full_name,
                            relation_type: member.relation_type,
                            gender: member.gender,
                            age: member.age,
                            is_alive: member.is_alive,
                            status: member.status,
                            level: 0 // المستوى الأول (الأب، الأم)
                        });
                        addedIds.add(member.id_number);
                    }

                    // إضافة الأبناء
                    if (member.children && member.children.length > 0) {
                        member.children.forEach(child => {
                            // تجنب إضافة نفس الشخص الرئيسي كابن
                            if (!addedIds.has(child.id_number)) {
                                allMembers.push({
                                    id_number: child.id_number,
                                    full_name: child.full_name,
                                    relation_type: child.relation_type,
                                    gender: child.gender,
                                    age: child.age,
                                    is_alive: child.is_alive,
                                    status: child.status,
                                    level: 1, // المستوى الثاني (الأبناء)
                                    parent_name: member.full_name // اسم الوالد
                                });
                                addedIds.add(child.id_number);
                            }
                        });
                    }
                });

                html += `
                    <h5 class="mb-3">
                        <i class="fas fa-users"></i> الشجرة العائلية (${allMembers.length} فرد):
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered table-striped">
                            <thead class="table-primary">
                                <tr>
                                    <th>#</th>
                                    <th>رقم الهوية</th>
                                    <th>الاسم الكامل</th>
                                    <th>العلاقة</th>
                                    <th>الجنس</th>
                                    <th>العمر</th>
                                    <th>الحالة</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                `;

                allMembers.forEach((member, index) => {
                    const statusBadge = member.is_alive
                        ? '<span class="badge bg-success">حي</span>'
                        : '<span class="badge bg-danger">متوفي</span>';

                    // تنسيق خاص للمستوى الأول (الأب، الأم)
                    const rowClass = member.level === 0 ? 'table-info fw-bold' : '';
                    const namePrefix = member.level === 1 ? '&nbsp;&nbsp;&nbsp;↳ ' : '';
                    const memberIdNumber = String(member.id_number || '').replace(/[^0-9]/g, '');

                    html += `
                        <tr class="${rowClass}">
                            <td>${index + 1}</td>
                            <td><strong>${member.id_number}</strong></td>
                            <td>${namePrefix}${member.full_name}</td>
                            <td><span class="badge ${member.level === 0 ? 'bg-primary' : 'bg-secondary'}">${member.relation_type}</span></td>
                            <td>${member.gender}</td>
                            <td>${member.age}</td>
                            <td>${statusBadge}</td>
                            <td>
                                ${memberIdNumber ? `<button type="button" class="btn btn-sm btn-outline-secondary family-copy-member-btn" onclick="copyCivilPersonDetailsByIdNumber('${memberIdNumber}')">
                                    <i class="fas fa-copy"></i> نسخ
                                </button>` : ''}
                                ${memberIdNumber ? `<button type="button" class="btn btn-sm btn-outline-success family-excel-member-btn" onclick="copyCivilExcelByIdNumber('${memberIdNumber}')">
                                    <i class="fas fa-file-excel"></i> نسخ لإكسل
                                </button>` : ''}
                            </td>
                        </tr>
                    `;
                });

                html += `
                            </tbody>
                        </table>
                    </div>
                    <div class="alert alert-info mt-3">
                        <small>
                            <i class="fas fa-info-circle"></i>
                            <strong>ملاحظة:</strong>
                            الصفوف الملونة بالأزرق تمثل الأشخاص الرئيسيين (الأب، الأم)،
                            والصفوف التي تحتوي على (↳) تمثل الأبناء والمرتبطين.
                        </small>
                    </div>
                `;
            }

            $('#civilRegistryResultsContent').html(html);
            $('#civilRegistryResults').show();
        }

        // إظهار/إخفاء شاشة التحميل
        function showCivilRegistryLoading(show) {
            const overlay = $('#civilRegistryLoadingOverlay');

            if (show) {
                overlay.removeClass('d-none').addClass('d-flex').css({
                    'display': 'flex',
                    'visibility': 'visible',
                    'opacity': '1'
                });
            } else {
                overlay.removeClass('d-flex').addClass('d-none').css({
                    'display': 'none',
                    'visibility': 'hidden',
                    'opacity': '0'
                });
            }
        }

        // التأكد من إخفاء الـ spinner عند تحميل الصفحة
        $(document).ready(function() {
            showCivilRegistryLoading(false);
        });

        // تحديث معلومات البحث
        function updateSearchInfo(message) {
            $('#civilSearchInfo').text(message);
        }

        // مسح النموذج
        $('#civilClearForm').on('click', function() {
            window._lastCivilSearchIds = [];
            $('#civilRegistrySearchForm')[0].reset();
            $('#familySearchHint').hide();
            $('#civilRegistryResults').hide();
            showCivilRegistryLoading(false); // إخفاء الـ spinner عند مسح النموذج
            updateSearchInfo('جاهز للبحث في السجل المدني الجديد');
        });

        // اختبار الاتصال
        $('#civilTestConnection').on('click', function() {
            showCivilRegistryLoading(true);
            updateSearchInfo('جاري اختبار الاتصال...');

            fetch('/api/civil-registry/test-connection')
                .then(response => response.json())
                .then(data => {
                    showCivilRegistryLoading(false);
                    if (data.success) {
                        updateSearchInfo(`✅ الاتصال ناجح - ${data.message}`);
                        alert(`✅ نجح الاتصال بقاعدة البيانات\n${data.message}`);
                    } else {
                        updateSearchInfo(`❌ فشل الاتصال - ${data.message}`);
                        alert(`❌ فشل الاتصال بقاعدة البيانات\n${data.message}`);
                    }
                })
                .catch(error => {
                    showCivilRegistryLoading(false);
                    console.error('خطأ في اختبار الاتصال:', error);
                    updateSearchInfo('❌ خطأ في اختبار الاتصال');
                    alert('حدث خطأ في اختبار الاتصال');
                });
        });

        // مسح الكاش
        $('#civilClearCache').on('click', function() {
            if (confirm('هل أنت متأكد من مسح جميع بيانات الكاش؟')) {
                showCivilRegistryLoading(true);
                updateSearchInfo('جاري مسح الكاش...');

                fetch('/api/civil-registry/clear-cache', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    }
                })
                    .then(response => response.json())
                    .then(data => {
                        showCivilRegistryLoading(false);
                        if (data.success) {
                            updateSearchInfo('✅ تم مسح الكاش بنجاح');
                            alert('✅ تم مسح الكاش بنجاح');
                        } else {
                            updateSearchInfo(`❌ فشل مسح الكاش - ${data.message}`);
                            alert(`❌ فشل مسح الكاش: ${data.message}`);
                        }
                    })
                    .catch(error => {
                        showCivilRegistryLoading(false);
                        console.error('خطأ في مسح الكاش:', error);
                        updateSearchInfo('❌ خطأ في مسح الكاش');
                        alert('حدث خطأ في مسح الكاش');
                    });
            }
        });

        // دالة عرض تفاصيل الشخص (يمكن تطويرها لاحقاً)
        let currentPersonDetailsId = null;

        // دالة عرض تفاصيل الشخص مع الحسابات البنكية
        window.showPersonDetails = function(personId) {
            currentPersonDetailsId = personId;
            // إظهار الـ Modal
            const modal = new bootstrap.Modal(document.getElementById('personDetailsModal'));
            modal.show();

            // إظهار الـ Loading وإخفاء المحتوى
            $('#personDetailsLoading').show();
            $('#personDetailsData').hide();

            // جلب البيانات من الـ API
            fetch(`/api/civil-registry/person-details/${personId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayPersonDetails(data.data);
                    } else {
                        $('#personDetailsData').html(`
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                ${data.message}
                            </div>
                        `);
                    }
                    $('#personDetailsLoading').hide();
                    $('#personDetailsData').show();
                })
                .catch(error => {
                    console.error('خطأ في جلب البيانات:', error);
                    $('#personDetailsData').html(`
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            حدث خطأ في جلب البيانات. يرجى المحاولة مرة أخرى.
                        </div>
                    `);
                    $('#personDetailsLoading').hide();
                    $('#personDetailsData').show();
                });
        };

        // دالة عرض تفاصيل الشخص
        function displayPersonDetails(data) {
            window._lastPersonDetailsData = data;
            const person = data.person;
            const guardian = data.guardian || null;
            const contact = data.contact || {};
            const address = data.address || {};
            const showVal = (v, fallback = 'غير محدد') => (v !== null && v !== undefined && String(v).trim() !== '') ? v : fallback;
            const sourceLabels = {
                owner: 'صاحب الملف في النظام',
                re_people: 'مرتبط عبر أفراد الأسرة (re_people)',
                dead_people: 'مرتبط عبر جدول المتوفين (dead_people)',
                additional_deceased: 'مرتبط عبر المتوفين الإضافيين (additional_deceased)'
            };
            const isGuardianView = guardian && guardian.link_source !== 'owner';

            // بناء HTML للبيانات الأساسية وبيانات التواصل والعنوان
            let html = `
                <div class="container-fluid">
                    <div class="d-flex justify-content-end gap-2 mb-3">
                        <button type="button" class="btn btn-primary btn-sm details-copy-btn" onclick="copyCurrentPersonDetails()">
                            <i class="fas fa-copy me-1"></i> نسخ البيانات إلى الحافظة
                        </button>
                        <button type="button" class="btn btn-success btn-sm details-excel-copy-btn" onclick="copyCurrentPersonDetailsExcel()">
                            <i class="fas fa-file-excel me-1"></i> نسخ لإكسل
                        </button>
                    </div>
                    <!-- معلومات الشخص الأساسية -->
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0"><i class="fas fa-id-card me-2"></i>البيانات الشخصية</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-user text-primary me-2"></i>الاسم الكامل:</strong>
                                    <p class="mb-0">${showVal(person.full_name)}</p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-id-badge text-info me-2"></i>رقم الهوية:</strong>
                                    <p class="mb-0">${showVal(person.id_number)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-venus-mars text-secondary me-2"></i>الجنس:</strong>
                                    <p class="mb-0">${showVal(person.sex)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-calendar text-warning me-2"></i>تاريخ الميلاد:</strong>
                                    <p class="mb-0">${person.birth_date ? new Date(person.birth_date).toLocaleDateString('ar-EG') : 'غير محدد'}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-heartbeat text-danger me-2"></i>الحالة:</strong>
                                    <p class="mb-0">
                                        ${person.is_alive
                                            ? '<span class="badge bg-success">على قيد الحياة</span>'
                                            : '<span class="badge bg-danger">متوفى</span>'}
                                    </p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-female text-pink me-2"></i>اسم الأم:</strong>
                                    <p class="mb-0">${showVal(person.mother_name)}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- بيانات التواصل -->
                    <div class="card mb-3">
                        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h6 class="mb-0"><i class="fas fa-phone-alt me-2"></i>${isGuardianView ? 'بيانات تواصل المعيل' : 'بيانات التواصل'}</h6>
                            ${guardian ? `<span class="badge bg-light text-dark">${sourceLabels[guardian.link_source] || ''}</span>` : ''}
                        </div>
                        <div class="card-body">
                            <div class="row">
                                ${guardian ? `
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-user-shield text-primary me-2"></i>اسم المعيل (صاحب الملف):</strong>
                                    <p class="mb-0">${showVal(guardian.full_name)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-id-badge text-info me-2"></i>رقم هوية المعيل:</strong>
                                    <p class="mb-0">${showVal(guardian.id_number)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-folder text-warning me-2"></i>رقم الملف:</strong>
                                    <p class="mb-0">${showVal(guardian.file_id_number)}</p>
                                </div>
                                ` : ''}
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-phone text-success me-2"></i>رقم الهاتف:</strong>
                                    <p class="mb-0">${showVal(contact.phone, 'غير مسجل')}</p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-phone-volume text-primary me-2"></i>الهاتف البديل:</strong>
                                    <p class="mb-0">${showVal(contact.alt_phone, 'غير مسجل')}</p>
                                </div>
                                ${!guardian ? `
                                <div class="col-12">
                                    <small class="text-muted"><i class="fas fa-info-circle me-1"></i>الشخص غير موجود كصاحب ملف، ولم يُطابق ضمن أفراد الأسرة (re_people) أو جدول المتوفين أو المتوفين الإضافيين في قاعدة البيانات الرئيسية.</small>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                    </div>

                    <!-- العنوان -->
                    <div class="card">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fas fa-map-marked-alt me-2"></i>العنوان</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-map-marker-alt text-success me-2"></i>المدينة (السجل المدني):</strong>
                                    <p class="mb-0">${showVal(address.city)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-road text-muted me-2"></i>الشارع:</strong>
                                    <p class="mb-0">${showVal(address.street)}</p>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <strong><i class="fas fa-home text-muted me-2"></i>رقم المنزل:</strong>
                                    <p class="mb-0">${showVal(address.house_no)}</p>
                                </div>
                            </div>
                            ${data.data_record ? `
                            <hr>
                            <h6 class="text-muted fw-bold mb-3"><i class="fas fa-folder-open me-2"></i>${isGuardianView ? 'عنوان ملف المعيل في النظام' : 'العنوان المسجل في ملف النظام'} (رقم الملف: ${data.data_record.file_id_number})</h6>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-globe text-info me-2"></i>المحافظة:</strong>
                                    <p class="mb-0">${showVal(address.province)}</p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-city text-primary me-2"></i>المدينة (ملف النظام):</strong>
                                    <p class="mb-0">${showVal(address.system_city)}</p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-location-arrow text-success me-2"></i>العنوان الحالي:</strong>
                                    <p class="mb-0">${showVal(address.current_address)}</p>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <strong><i class="fas fa-history text-secondary me-2"></i>العنوان قبل النزوح:</strong>
                                    <p class="mb-0">${showVal(address.address_before_displacement)}</p>
                                </div>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                </div>
            `;

            $('#personDetailsData').html(html);
        }

        // تجهيز النص المنسوخ من البيانات المتوفرة فقط
        window.formatPersonDetailsForCopy = function(data) {
            const person = data.person || {};
            const guardian = data.guardian || null;
            const contact = data.contact || {};
            const address = data.address || {};
            const hasVal = v => v !== null && v !== undefined && String(v).trim() !== '';
            const lines = [];
            const push = (label, val) => { if (hasVal(val)) lines.push(label + ': ' + val); };

            push('الاسم الكامل', person.full_name);
            push('رقم الهوية', person.id_number);
            push('الجنس', person.sex);
            push('تاريخ الميلاد', person.birth_date);
            push('الحالة', person.is_alive ? 'على قيد الحياة' : 'متوفى');
            push('اسم الأم', person.mother_name);

            if (guardian || hasVal(contact.phone) || hasVal(contact.alt_phone)) {
                lines.push('', guardian && guardian.link_source !== 'owner' ? '— بيانات المعيل (صاحب الملف) —' : '— بيانات التواصل —');
                if (guardian) {
                    push('اسم المعيل', guardian.full_name);
                    push('رقم هوية المعيل', guardian.id_number);
                    push('رقم الملف', guardian.file_id_number);
                }
                push('رقم الهاتف', contact.phone);
                push('الهاتف البديل', contact.alt_phone);
            }

            const addrLines = [];
            const pushAddr = (label, val) => { if (hasVal(val)) addrLines.push(label + ': ' + val); };
            pushAddr('المدينة (السجل المدني)', address.city);
            pushAddr('الشارع', address.street);
            pushAddr('رقم المنزل', address.house_no);
            pushAddr('المحافظة', address.province);
            pushAddr('المدينة (ملف النظام)', address.system_city);
            pushAddr('العنوان الحالي', address.current_address);
            pushAddr('العنوان قبل النزوح', address.address_before_displacement);
            if (addrLines.length) {
                lines.push('', guardian && guardian.link_source !== 'owner' ? '— العنوان وعنوان ملف المعيل —' : '— العنوان —');
                lines.push(...addrLines);
            }

            return lines.join('\n');
        };

        window.copyTextToClipboard = async function(text) {
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                    return true;
                }
            } catch (e) { /* fallback below */ }
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(ta);
            return ok;
        };

        window.showCopyResult = function(ok, message) {
            if (window.Swal) {
                Swal.fire({
                    icon: ok ? 'success' : 'warning',
                    title: ok ? 'تم النسخ إلى الحافظة' : 'تعذّر النسخ',
                    text: ok ? undefined : (message || 'يرجى المحاولة مرة أخرى'),
                    timer: ok ? 1500 : undefined,
                    showConfirmButton: !ok
                });
            }
        };

        window.copyCurrentPersonDetails = async function() {
            if (!window._lastPersonDetailsData) {
                window.showCopyResult(false, 'لا توجد بيانات محمّلة للنسخ');
                return;
            }
            const ok = await window.copyTextToClipboard(window.formatPersonDetailsForCopy(window._lastPersonDetailsData));
            window.showCopyResult(ok);
        };

        window.copyCivilPersonDetailsByPk = async function(rowId) {
            try {
                const resp = await fetch(`/api/civil-registry/person-details/${rowId}`, { headers: { 'Accept': 'application/json' } });
                const json = await resp.json();
                if (!resp.ok || !json.success) {
                    window.showCopyResult(false, json.message || 'تعذّر جلب بيانات الشخص');
                    return;
                }
                const ok = await window.copyTextToClipboard(window.formatPersonDetailsForCopy(json.data));
                window.showCopyResult(ok);
            } catch (e) {
                window.showCopyResult(false, 'حدث خطأ أثناء النسخ');
            }
        };

        window.copyCivilPersonDetailsByIdNumber = async function(idNumber) {
            try {
                const resp = await fetch(`/api/civil-registry/person-details-by-id/${encodeURIComponent(idNumber)}`, { headers: { 'Accept': 'application/json' } });
                const json = await resp.json();
                if (!resp.ok || !json.success) {
                    window.showCopyResult(false, json.message || 'تعذّر جلب بيانات الشخص');
                    return;
                }
                const ok = await window.copyTextToClipboard(window.formatPersonDetailsForCopy(json.data));
                window.showCopyResult(ok);
            } catch (e) {
                window.showCopyResult(false, 'حدث خطأ أثناء النسخ');
            }
        };

        window.buildCivilExcelTsvRow = function(data) {
            const cleanCell = (v) => String(v ?? '').replace(/[\t\r\n]+/g, ' ').trim();
            const p = (data && data.person) || {};
            const g = (data && data.guardian) || null;
            const c = (data && data.contact) || {};
            const a = (data && data.address) || {};
            const civilStreet = a.street || p.street;
            const civilHouse = a.house_no || p.house_no;
            const civilLine = [civilStreet, civilHouse].filter(v => v !== null && v !== undefined && String(v).trim() !== '').join(' ');
            return [
                p.full_name || '',
                p.id_number || '',
                g ? (g.full_name || '') : '',
                g ? (g.id_number || '') : '',
                c.phone || '',
                c.alt_phone || '',
                a.system_city || a.city || '',
                a.current_address || civilLine || a.address_before_displacement || ''
            ].map(cleanCell).join('\t');
        };

        window.fetchCivilPersonDetailsByIdNumber = async function(idNumber) {
            const resp = await fetch(`/api/civil-registry/person-details-by-id/${encodeURIComponent(idNumber)}`, { headers: { 'Accept': 'application/json' } });
            const json = await resp.json();
            if (!resp.ok || !json.success || !json.data) {
                throw new Error(json.message || 'تعذّر جلب بيانات الشخص');
            }
            return json.data;
        };

        window.copyCurrentPersonDetailsExcel = async function() {
            if (!window._lastPersonDetailsData) {
                window.showCopyResult(false, 'لا توجد بيانات محمّلة للنسخ');
                return;
            }
            const ok = await window.copyTextToClipboard(window.buildCivilExcelTsvRow(window._lastPersonDetailsData));
            window.showCopyResult(ok);
        };

        window.copyCivilExcelByPk = async function(rowId) {
            try {
                const resp = await fetch(`/api/civil-registry/person-details/${rowId}`, { headers: { 'Accept': 'application/json' } });
                const json = await resp.json();
                if (!resp.ok || !json.success || !json.data) {
                    window.showCopyResult(false, json.message || 'تعذّر جلب بيانات الشخص');
                    return;
                }
                const ok = await window.copyTextToClipboard(window.buildCivilExcelTsvRow(json.data));
                window.showCopyResult(ok);
            } catch (e) {
                window.showCopyResult(false, 'حدث خطأ أثناء النسخ');
            }
        };

        window.copyCivilExcelByIdNumber = async function(idNumber) {
            try {
                const data = await window.fetchCivilPersonDetailsByIdNumber(idNumber);
                const ok = await window.copyTextToClipboard(window.buildCivilExcelTsvRow(data));
                window.showCopyResult(ok);
            } catch (e) {
                window.showCopyResult(false, 'حدث خطأ أثناء النسخ');
            }
        };

        window.copyAllCivilFamilyExcel = async function() {
            const ids = window._lastFamilyExcelIds || [];
            if (!ids.length) {
                window.showCopyResult(false, 'لا يوجد أفراد لنسخهم');
                return;
            }
            try {
                const details = await Promise.all(ids.map(id => window.fetchCivilPersonDetailsByIdNumber(id)));
                const tsv = details.map(d => window.buildCivilExcelTsvRow(d)).join('\n');
                const ok = await window.copyTextToClipboard(tsv);
                window.showCopyResult(ok);
            } catch (e) {
                window.showCopyResult(false, 'تعذّر جلب بيانات كل الأفراد — لم يُنسخ أي صف');
            }
        };

        window.buildCivilSearchResultCopyLine = function(data) {
            const p = (data && data.person) || {};
            const c = (data && data.contact) || {};
            const a = (data && data.address) || {};
            const clean = v => String(v ?? '').replace(/\s+/g, ' ').trim();
            const phone = clean(c.phone);
            const civilAddress = [a.city, a.street, a.house_no].map(clean).filter(Boolean).join(' - ');
            const address = clean(a.current_address) || civilAddress;

            const parts = ['الاسم: ' + clean(p.full_name), 'الهوية: ' + clean(p.id_number)];
            if (phone && phone !== '0') parts.push('الهاتف: ' + phone);
            if (address) parts.push('العنوان: ' + address);
            return parts.join(' | ');
        };

        window.copyAllCivilSearchResults = async function(btn) {
            if (window._civilCopyAllInFlight) return;
            const ids = window._lastCivilSearchIds || [];
            if (!ids.length) {
                window.showCopyResult(false, 'لا توجد نتائج ظاهرة لنسخها');
                return;
            }

            window._civilCopyAllInFlight = true;
            const originalHtml = btn ? btn.innerHTML : '';
            if (btn) btn.disabled = true;

            try {
                const details = new Array(ids.length);
                let nextIndex = 0;
                let completed = 0;
                let failedCount = 0;

                const worker = async () => {
                    while (nextIndex < ids.length) {
                        const idx = nextIndex++;
                        try {
                            details[idx] = await window.fetchCivilPersonDetailsByIdNumber(ids[idx]);
                        } catch (e) {
                            details[idx] = null;
                            failedCount++;
                        }
                        completed++;
                        if (btn) {
                            btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> جاري التجهيز... ${completed}/${ids.length}`;
                        }
                    }
                };

                const workers = [];
                for (let i = 0; i < Math.min(8, ids.length); i++) workers.push(worker());
                await Promise.all(workers);

                if (failedCount > 0) {
                    window.showCopyResult(false, 'تعذّر جلب بيانات ' + failedCount + ' من الأشخاص — لم يُنسخ أي صف');
                    return;
                }

                const text = details.map(d => window.buildCivilSearchResultCopyLine(d)).join('\n');
                const ok = await window.copyTextToClipboard(text);
                window.showCopyResult(ok);
            } finally {
                window._civilCopyAllInFlight = false;
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }
        };

        // دالة لإظهار نموذج إضافة حساب بنكي
        window.showAddBankAccountForm = function(fileIdNumber, idNumber, fullName) {
            // تعبئة الحقول المخفية
            $('#bank_file_id_number').val(fileIdNumber);
            $('#bank_re_id_number').val(idNumber);

            // عرض معلومات الشخص
            $('#personInfoDisplay').html(`
                <strong>الاسم:</strong> ${fullName}<br>
                <strong>رقم الهوية:</strong> ${idNumber}<br>
                <strong>رقم الملف:</strong> ${fileIdNumber}
            `);

            // مسح النموذج
            $('#addBankAccountForm')[0].reset();
            $('#bank_file_id_number').val(fileIdNumber);
            $('#bank_re_id_number').val(idNumber);

            // فتح المودال
            $('#addBankAccountModal').modal('show');
        }

        // معالجة إرسال النموذج
        $('#addBankAccountForm').on('submit', function(e) {
            e.preventDefault();

            const submitButton = $(this).find('button[type="submit"]');
            const originalText = submitButton.html();

            // تعطيل الزر أثناء الإرسال
            submitButton.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...');

            // جمع البيانات
            const formData = {
                file_id_number: $('#bank_file_id_number').val(),
                re_id_number: $('#bank_re_id_number').val(),
                bank_name: $('select[name="bank_name"]').val(),
                re_guardian_name: $('input[name="re_guardian_name"]').val(),
                person_owner_identity_number: $('input[name="person_owner_identity_number"]').val(),
                re_phone_number: $('input[name="re_phone_number"]').val(),
                iban_usd: $('input[name="iban_usd"]').val(),
                iban_shekel: $('input[name="iban_shekel"]').val()
            };

            $.ajax({
                url: '/api/civil-registry/save-bank-account',
                method: 'POST',
                data: formData,
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    // إغلاق المودال
                    $('#addBankAccountModal').modal('hide');

                    // عرض رسالة نجاح
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الحفظ بنجاح',
                        text: 'تم إضافة الحساب البنكي بنجاح',
                        confirmButtonText: 'موافق'
                    });

                    // إعادة تحميل تفاصيل الشخص لعرض الحساب الجديد
                    if (currentPersonDetailsId) {
                        $.ajax({
                            url: `/api/civil-registry/person-details/${currentPersonDetailsId}`,
                            method: 'GET',
                            success: function(data) {
                                if (data && data.success && data.data) {
                                    displayPersonDetails(data.data);
                                }
                            }
                        });
                    }
                },
                error: function(xhr) {
                    let errorMessage = 'حدث خطأ أثناء حفظ البيانات';

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }

                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: errorMessage,
                        confirmButtonText: 'موافق'
                    });
                },
                complete: function() {
                    // إعادة تفعيل الزر
                    submitButton.prop('disabled', false).html(originalText);
                }
            });
        });

        // معالجة اعتماد الحساب البنكي
        $(document).on('click', '.approve-civil-bank-account', function() {
            const accountId = $(this).data('account-id');
            const button = $(this);

            Swal.fire({
                title: 'تأكيد الاعتماد',
                text: 'هل تريد اعتماد هذا الحساب البنكي؟',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#50cd89',
                cancelButtonColor: '#f1416c',
                confirmButtonText: 'نعم، اعتماد',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    // تعطيل الزر أثناء المعالجة
                    button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> جاري الاعتماد...');

                    $.ajax({
                        url: '/admin/records-management/approve-bank-account',
                        method: 'POST',
                        data: {
                            account_id: accountId,
                            _token: $('meta[name="csrf-token"]').attr('content')
                        },
                        success: function(response) {
                            Swal.fire({
                                icon: 'success',
                                title: 'تم الاعتماد',
                                text: 'تم اعتماد الحساب البنكي بنجاح',
                                confirmButtonText: 'موافق'
                            });

                            // إعادة تحميل التفاصيل
                            if (currentPersonDetailsId) {
                                $.ajax({
                                    url: `/api/civil-registry/person-details/${currentPersonDetailsId}`,
                                    method: 'GET',
                                    success: function(data) {
                                        if (data && data.success && data.data) {
                                            displayPersonDetails(data.data);
                                        }
                                    }
                                });
                            }
                        },
                        error: function(xhr) {
                            button.prop('disabled', false).html('<i class="fas fa-check me-1"></i>اعتماد الحساب');

                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ',
                                text: xhr.responseJSON?.message || 'حدث خطأ أثناء اعتماد الحساب',
                                confirmButtonText: 'موافق'
                            });
                        }
                    });
                }
            });
        });
    });

    </script>
@endpush
