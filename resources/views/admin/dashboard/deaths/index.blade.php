@extends('admin.dashboard.toolbars.index')

@section('content')
    <div class="container-fluid py-4">
        <div class="row justify-content-center">
            <div class="col-lg-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header p-4" style="background: #dc3545; border-radius: .5rem .5rem 0 0;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span style="color: #fff; font-weight: bold; font-size: 1.5rem; letter-spacing: 1px;">
                                <i class="bi bi-list-check me-2" style="color: #fff;"></i>
                                قائمة الوفيات
                            </span>
                            <a href="{{ route('civil-registry.index') }}" class="btn btn-light btn-sm">
                                <i class="bi bi-arrow-right me-1"></i> العودة للسجل المدني
                            </a>
                        </div>

                        <div class="d-flex flex-wrap justify-content-start gap-2">
                            <button type="button" class="btn btn-light btn-sm d-flex align-items-center"
                                    data-bs-toggle="modal" data-bs-target="#deathsAddModal">
                                <i class="bi bi-person-plus me-1"></i> إضافة وفاة فردية
                            </button>
                            <button type="button" class="btn btn-light btn-sm d-flex align-items-center"
                                    data-bs-toggle="modal" data-bs-target="#deathsImportModal">
                                <i class="bi bi-upload me-1"></i> رفع قائمة الوفيات
                            </button>
                            <a href="{{ route('civil-registry.deaths.template') }}" class="btn btn-outline-light btn-sm d-flex align-items-center">
                                <i class="bi bi-file-earmark-excel me-1"></i> تنزيل القالب
                            </a>
                            <form method="POST" action="{{ route('civil-registry.deaths.merge') }}" id="deathsMergeForm">
                                @csrf
                                @if($mergeGate['blocked'])
                                    <input type="hidden" name="confirmed" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm d-flex align-items-center">
                                        <i class="bi bi-exclamation-triangle me-1"></i>
                                        تأكيد الدمج ({{ $mergeGate['pending'] }} سجل)
                                    </button>
                                @else
                                    <button type="submit" class="btn btn-warning btn-sm d-flex align-items-center">
                                        <i class="bi bi-arrow-repeat me-1"></i> إعادة الدمج مع السجل المدني
                                    </button>
                                @endif
                            </form>
                        </div>

                        <form method="GET" action="{{ route('civil-registry.deaths.index') }}"
                              class="d-flex flex-wrap align-items-center gap-2 mt-3">
                            <input type="hidden" name="status" value="{{ $statusKey === 'all' ? '' : $statusKey }}">
                            <label for="deathsIdentitySearch" class="text-white small mb-0">بحث برقم الهوية</label>
                            <input type="text" id="deathsIdentitySearch" name="identity" value="{{ $identity }}"
                                   class="form-control form-control-sm" style="max-width: 220px;" inputmode="numeric"
                                   maxlength="20" autocomplete="off" placeholder="مثال: 423826767">
                            <button type="submit" class="btn btn-light btn-sm">
                                <i class="bi bi-search me-1"></i> بحث
                            </button>
                            @if($identity !== '')
                                <a href="{{ route('civil-registry.deaths.index', $statusKey === 'all' ? [] : ['status' => $statusKey]) }}"
                                   class="btn btn-outline-light btn-sm"><i class="bi bi-x-lg me-1"></i> مسح البحث</a>
                                <span class="badge bg-light text-dark">مطابقة تامّة لـ {{ $identity }}</span>
                            @endif
                        </form>

                        <div class="mt-3">
                            @php
                                $chips = [
                                    'all'     => ['الكل', 'bg-light text-dark'],
                                    'dead'    => ['متوفى', 'bg-danger text-white'],
                                    'alive'   => ['حي', 'bg-success text-white'],
                                    'unknown' => ['غير محدد', 'bg-warning text-dark'],
                                ];
                            @endphp
                            @foreach($chips as $key => [$label, $class])
                                <a href="{{ route('civil-registry.deaths.index', array_filter(['status' => $key === 'all' ? '' : $key, 'identity' => $identity])) }}"
                                   class="badge {{ $class }} text-decoration-none me-1 {{ $statusKey === $key ? 'border border-dark shadow-sm' : 'opacity-75' }}">
                                    {{ $label }}: {{ $counts[$key] }}
                                </a>
                            @endforeach

                            <span class="badge bg-primary me-1">في هذا العرض: {{ $total }}</span>
                            <span class="badge bg-success me-1">متوفى مدموج: <span id="deathsChipMatched">{{ $matched }}</span></span>
                            <span class="badge bg-info me-1">سُجِّل في السجل المدني: <span id="deathsChipCreated">{{ $created }}</span></span>
                            <span class="badge bg-secondary me-1">متوفى بانتظار الدمج: <span id="deathsChipPending">{{ $unmatched }}</span></span>

                            @if($mergeGate['blocked'])
                                <span class="badge bg-dark">
                                    الدمج التلقائي متوقّف: {{ $mergeGate['pending'] }} &gt; الحد الآمن {{ $mergeGate['limit'] }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="card-body">
                        @if(session('success'))
                            <div class="alert alert-success">{{ session('success') }}</div>
                        @endif
                        @if(session('error'))
                            <div class="alert alert-danger">{{ session('error') }}</div>
                        @endif

                        <!-- عدّاد تقدّم الدمج في الطابور -->
                        <div id="deathsMergeProgress"
                             class="alert alert-light border py-3 {{ $mergeRunning || (($mergeProgress['processed'] ?? 0) > 0) ? '' : 'd-none' }}">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong class="small">
                                    <i class="bi bi-hdd-network me-1"></i> دمج الوفيات مع السجل المدني
                                </strong>
                                <span class="badge bg-secondary" id="deathsMergePhase">—</span>
                            </div>
                            <div class="progress mb-2" style="height: 8px;">
                                <div class="progress-bar progress-bar-striped bg-danger" id="deathsMergeBar" style="width: 0%"></div>
                            </div>
                            <div class="small text-muted" id="deathsMergeCounters">—</div>
                        </div>

                        {!! $dataTable->table(['class' => 'table table-bordered table-striped text-center align-middle w-100'], true) !!}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal رفع قائمة الوفيات -->
    <div class="modal fade" id="deathsImportModal" tabindex="-1" aria-labelledby="deathsImportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deathsImportModalLabel">
                        <i class="bi bi-upload me-2"></i> رفع قائمة الوفيات
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('civil-registry.deaths.import') }}" enctype="multipart/form-data" id="deathsImportForm">
                    @csrf
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>طريقة الاستخدام:</strong>
                            <ol class="mb-0 mt-2">
                                <li>حمّل <a href="{{ route('civil-registry.deaths.template') }}" target="_blank" class="alert-link">قالب قائمة الوفيات</a> واملأه (رقم الهوية، الاسم، الحالة).</li>
                                <li>اختر ملفاً واحداً أو أكثر ثم اضغط "رفع".</li>
                                <li>تُدمج مع السجل المدني صفّات «متوفى» فقط، وبحدّ آمن — الدفعة الكبيرة تحتاج تأكيداً.</li>
                                <li>الحالة الفارغة أو غير المفهومة تُسجَّل «غير محدد» وتبقى ظاهرة في القائمة، ولا تُعلَّم كوفاة.</li>
                            </ol>
                        </div>

                        <div class="mb-3">
                            <label for="deaths_excel_files" class="form-label">ملفات Excel <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" id="deaths_excel_files" name="excel_files[]"
                                   accept=".xlsx,.xls,.csv" multiple required>
                            <div class="form-text">الصيغ المدعومة: XLSX / XLS / CSV (الحد الأقصى 10MB لكل ملف)</div>
                        </div>

                        <div class="alert alert-light border">
                            <strong>الأعمدة المتوقعة:</strong>
                            <span class="text-muted">رقم الهوية (مطلوب)، الاسم، الحالة — يقبل أيضاً أعمدة السجل المدني: الحالة الحيوية / حالة الوفاة / CI_DEAD_DT (0 = حي، أي قيمة أخرى = متوفى)</span>
                        </div>

                        <div id="deathsImportProgress" class="d-none">
                            <div class="card border-0 mb-2">
                                <div class="card-header bg-danger text-white py-2 small">
                                    <i class="bi bi-bar-chart-steps me-2"></i> تقدّم رفع الملفات
                                </div>
                                <div class="card-body py-3">
                                    <div id="deathsImportFileRows"></div>
                                </div>
                            </div>
                            <div id="deathsImportSummary" class="alert d-none mb-0 small"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg"></i> إلغاء
                        </button>
                        <button type="submit" class="btn btn-danger" id="deathsImportSubmitBtn">
                            <i class="bi bi-upload"></i> رفع البيانات
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal إضافة وفاة فردية -->
    <div class="modal fade" id="deathsAddModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i> إضافة وفاة فردية</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="deathsAddForm">
                    @csrf
                    <div class="modal-body">
                        <div id="deathsAddAlert" class="alert d-none small py-2"></div>

                        {{-- بحث السجل المدني: تعبئة الخانتين التاليتين من السجل، ثم يحفظ الموظف كما كان --}}
                        <div class="mb-3 pb-3 border-bottom">
                            <label for="deaths_civil_query" class="form-label">بحث في السجل المدني</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="deaths_civil_query"
                                       autocomplete="off" maxlength="100"
                                       placeholder="رقم هوية كامل، أو اسم / جزء من اسم">
                                <button type="button" class="btn btn-outline-primary" id="deathsCivilSearchBtn">
                                    <i class="bi bi-search"></i> بحث
                                </button>
                            </div>
                            <div class="form-text" id="deathsCivilHint">
                                الأرقام تُبحث بالمطابقة التامة لرقم الهوية، والنص ببادئة الاسم في
                                (الاسم، الأب، الجدّ، العائلة) بلا حساسية الهمزة. البحث يدوي: زر «بحث» أو Enter،
                                ولا يُرسل شيء أثناء الكتابة.
                            </div>
                            <div class="text-danger small mt-1 d-none" id="deathsCivilError"></div>
                            <div class="text-muted small mt-1 d-none" id="deathsCivilNote"></div>
                            <div id="deathsCivilResults" class="mt-2 d-none">
                                <div class="table-responsive" style="max-height:260px;overflow:auto;">
                                    <table class="table table-sm table-hover align-middle mb-1" style="font-size:13px;">
                                        <thead>
                                            <tr>
                                                <th>الهوية</th>
                                                <th>الاسم في السجل</th>
                                                <th>الميلاد</th>
                                                <th>الجنس</th>
                                                <th>الحالة</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="deathsCivilResultsBody"></tbody>
                                    </table>
                                </div>
                                <div class="small text-muted" id="deathsCivilMeta"></div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="deaths_add_identity" class="form-label">رقم الهوية <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="deaths_add_identity" name="identity_number"
                                   dir="ltr" inputmode="numeric" autocomplete="off" maxlength="20" required>
                            <div class="text-danger small mt-1" id="deaths_add_identity_error"></div>
                        </div>

                        <div class="mb-3">
                            <label for="deaths_add_name" class="form-label">الاسم</label>
                            <input type="text" class="form-control" id="deaths_add_name" name="name" maxlength="255">
                            <div class="form-text">
                                إن لم يكن للهوية سجل في السجل المدني يُنشأ لها سجل بهذا الاسم بعد تقسيمه على
                                (الاسم، الأب، الجدّ، العائلة). وأما الموجودة في السجل المدني فاسمها لا يتغيّر.
                            </div>
                        </div>

                        <div class="mb-1">
                            <label for="deaths_add_status" class="form-label">الحالة <span class="text-danger">*</span></label>
                            <select class="form-select" id="deaths_add_status" name="status">
                                <option value="متوفى" selected>متوفى</option>
                                <option value="حي">حي</option>
                                <option value="غير محدد">غير محدد</option>
                            </select>
                            <div class="form-text">
                                «متوفى» تُوسِم صاحبها في السجل المدني فوراً، أو تُنشئ له سجلاً متوفى إن لم يكن مسجّلاً.
                                أما «حي» و«غير محدد» فتُضافان إلى القائمة بلا أثر على السجل المدني.
                                وإذا كانت الهوية مسجّلة بحالة أرفع من المختارة فلا تُخفَّض، وتظهر رسالة بالتعارض.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                        <button type="submit" class="btn btn-danger" id="deathsAddSubmitBtn">
                            <i class="bi bi-check-lg"></i> حفظ
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal تقرير أخطاء الرفع -->
    <div class="modal fade" id="deathsImportErrorsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i> تقرير أخطاء الرفع</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <button type="button" id="deathsErrorsDownloadBtn" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-download me-1"></i> تحميل التقرير (TXT)
                        </button>
                    </div>
                    <div id="deathsErrorsList" class="border rounded p-2 bg-light" style="max-height:400px;overflow:auto;white-space:pre-wrap;font-size:12px;"></div>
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

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var lastErrors = [];

            function showErrorsReport(err) {
                var lines = err.map(function (s) { return '• ' + s; }).join('\n') || 'لا توجد أخطاء مسجلة.';
                $('#deathsErrorsList').text(lines);
                var modal = $('#deathsImportErrorsModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modal[0]).show();
                } else {
                    modal.modal('show');
                }
            }

            $('#deathsErrorsDownloadBtn').on('click', function () {
                var text = 'تقرير أخطاء رفع قائمة الوفيات\n' +
                    'عدد الأخطاء: ' + lastErrors.length + '\n' +
                    '=============================================\n' +
                    lastErrors.map(function (s) { return '- ' + s; }).join('\n');
                var blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'تقرير_أخطاء_الوفيات.txt';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(a.href);
            });

            /* ===== الإضافة الفردية: صف واحد يُطبَّق فوراً ثم تُفرَّغ الحقول للتالية ===== */
            $('#deathsAddForm').on('submit', function (e) {
                e.preventDefault();

                var $btn = $('#deathsAddSubmitBtn').prop('disabled', true);
                var $alert = $('#deathsAddAlert')
                    .removeClass('d-none alert-success alert-danger alert-warning')
                    .addClass('alert-secondary')
                    .text('جارٍ الحفظ…');
                $('#deaths_add_identity_error').text('');

                function renderAdd(resp) {
                    $btn.prop('disabled', false);
                    var ok = !!(resp && resp.success);
                    $alert.removeClass('alert-secondary alert-success alert-danger')
                        .addClass(ok ? 'alert-success' : 'alert-danger')
                        .text((resp && resp.message) ? resp.message : 'تعذّر حفظ السجل');

                    if (resp && resp.errors && resp.errors.identity_number) {
                        $('#deaths_add_identity_error').text(resp.errors.identity_number);
                    }
                    if (!ok) return;

                    if (resp.chips) {
                        $('#deathsChipMatched').text(resp.chips.matched);
                        $('#deathsChipCreated').text(resp.chips.created);
                        $('#deathsChipPending').text(resp.chips.pending);
                    }
                    if (typeof $.fn.DataTable !== 'undefined' && $.fn.DataTable.isDataTable('#deaths-table')) {
                        $('#deaths-table').DataTable().ajax.reload(null, false);
                    }

                    $('#deaths_add_name').val('');
                    $('#deaths_add_identity').val('').focus();
                    civilReset();
                }

                $.ajax({
                    url: @json(route('civil-registry.deaths.store')),
                    type: 'POST',
                    dataType: 'json',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    data: {
                        identity_number: String($('#deaths_add_identity').val() || '').trim(),
                        name: String($('#deaths_add_name').val() || '').trim(),
                        status: $('#deaths_add_status').val()
                    }
                })
                    .done(renderAdd)
                    .fail(function (jq) { renderAdd(jq.responseJSON); });
            });

            /* ===== بحث السجل المدني: مساران إداريان موجودان، وطلب واحد لكل ضغطة زر ===== */
            const CIVIL_ID_URL = @json(route('api.civil.registry.search.id'));
            const CIVIL_NAME_URL = @json(route('api.civil.registry.search'));
            const CIVIL_LIMIT = 20;
            const CIVIL_BTN_HTML = '<i class="bi bi-search"></i> بحث';
            let civilCall = null;

            function civilError(text) {
                $('#deathsCivilError').toggleClass('d-none', !text).text(text || '');
            }

            function civilNote(text) {
                $('#deathsCivilNote').toggleClass('d-none', !text).text(text || '');
            }

            function civilClear() {
                $('#deathsCivilResultsBody').empty();
                $('#deathsCivilResults').addClass('d-none');
                $('#deathsCivilMeta').text('');
            }

            function civilReset() {
                civilError('');
                civilNote('');
                civilClear();
            }

            /* المساران يختلفان في اسم عمود الهوية، فالكشف يُوحَّد هنا */
            function civilIdentity(row) {
                return String(row.CI_ID_NUM ?? row.id_number ?? '').trim();
            }

            function civilFullName(row) {
                // خانات السجل تحمل أحياناً «0» أو «غير معروف» بدل الاسم، فلا تُنقل إلى سجل الوفاة
                return [row.CI_FIRST_ARB, row.CI_FATHER_ARB, row.CI_GRAND_FATHER_ARB, row.CI_FAMILY_ARB]
                    .map(function (part) { return String(part || '').trim(); })
                    .filter(function (part) { return part && part !== '0' && part !== 'غير معروف'; })
                    .join(' ');
            }

            function civilBirth(row) {
                const raw = String(row.CI_BIRTH_DT || '').trim();
                const stamped = /^(\d{4})-\d{1,2}-\d{1,2}/.exec(raw);
                if (stamped) return stamped[1];
                return /^\d{4}$/.test(raw) ? raw : '—';
            }

            function civilSex(row) {
                const raw = String(row.CI_SEX_CD ?? '').trim();
                return raw === '1' ? 'ذكر' : (raw === '2' ? 'أنثى' : '—');
            }

            function civilState(row) {
                return Number(row.CI_DEAD_DT || 0) > 0 ? 'موسوم متوفى' : 'حي';
            }

            // الصفوف تُبنى بالعُقد لا بالـ HTML: لا اسمٌ في السجل يدخل كوسم
            function civilRowNode(row) {
                const tr = document.createElement('tr');
                tr.className = 'civil-result-row';
                tr.style.cursor = 'pointer';
                tr.dataset.identity = civilIdentity(row);
                tr.dataset.name = civilFullName(row);

                [tr.dataset.identity, civilFullName(row), civilBirth(row), civilSex(row), civilState(row)]
                    .forEach(function (text) {
                        const td = document.createElement('td');
                        td.textContent = text || '—';
                        tr.appendChild(td);
                    });

                const actionCell = document.createElement('td');
                const pickBtn = document.createElement('button');
                pickBtn.type = 'button';
                pickBtn.className = 'btn btn-sm btn-outline-secondary';
                pickBtn.textContent = 'اختيار';
                actionCell.appendChild(pickBtn);
                tr.appendChild(actionCell);

                return tr;
            }

            function civilPick(identity, name) {
                if (!/^\d{1,20}$/.test(identity)) {
                    civilError('الهوية المسترجعة لا تصلح للحفظ: ' + identity);
                    return;
                }
                $('#deaths_add_identity').val(identity);
                if (name) { $('#deaths_add_name').val(name); }
                civilClear();
                civilNote('عُبّئت الهوية والاسم من السجل المدني، والخانتان قابلتان للتعديل قبل الحفظ.');
                $('#deaths_add_identity').trigger('focus');
            }

            async function civilSearch() {
                const term = String($('#deaths_civil_query').val() || '').trim();
                civilError('');
                civilNote('');
                civilClear();

                if (term.length < 2) {
                    civilError('اكتب رقم هوية كاملاً أو حرفين من الاسم على الأقل.');
                    return;
                }

                // الأرقام تذهب دائماً للمسار المطابق تماماً: البحث الجزئي يلغي فهرس رقم الهوية
                const digitsOnly = /^\d+$/.test(term);
                if (digitsOnly && term.length > 20) {
                    civilError('رقم الهوية لا يتجاوز العشرين خانة.');
                    return;
                }

                const target = new URL(digitsOnly ? CIVIL_ID_URL : CIVIL_NAME_URL, window.location.origin);
                target.searchParams.set('search_text', term);
                target.searchParams.set('limit', String(CIVIL_LIMIT));

                if (civilCall) { civilCall.abort(); }
                const ctrl = new AbortController();
                civilCall = ctrl;
                $('#deathsCivilSearchBtn').prop('disabled', true)
                    .html('<span class="spinner-border spinner-border-sm"></span> جارٍ البحث…');

                try {
                    const res = await fetch(target.toString(), {
                        method: 'GET',
                        credentials: 'same-origin',
                        signal: ctrl.signal,
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (res.redirected) {
                        civilError('انتهت الجلسة — أعد تسجيل الدخول ثم ابحث مجدداً.');
                        return;
                    }
                    if (!String(res.headers.get('Content-Type') || '').includes('application/json')) {
                        civilError('استجابة غير متوقعة من الخادم، لم تُعرض نتائج.');
                        return;
                    }
                    if (res.status === 401) {
                        civilError('انتهت الجلسة — أعد تسجيل الدخول ثم ابحث مجدداً.');
                        return;
                    }

                    const body = await res.json();
                    const rows = Array.isArray(body && body.data) ? body.data : [];

                    if (!body || body.success !== true) {
                        civilError((body && body.message) ? body.message : 'تعذّر إتمام البحث.');
                        return;
                    }
                    if (!rows.length) {
                        civilNote(digitsOnly
                            ? 'لا سجل بهذا الرقم في السجل المدني — الحفظ ينشئ له سجلاً متوفى جديداً.'
                            : 'لا نتائج تبدأ بهذا النص في خانات الاسم الأربعة.');
                        return;
                    }

                    const tbody = $('#deathsCivilResultsBody')[0];
                    rows.slice(0, CIVIL_LIMIT).forEach(function (row) { tbody.appendChild(civilRowNode(row)); });
                    $('#deathsCivilMeta').text(
                        rows.length + ' سجل · ' + (body.execution_time || '—') + ' · ' + (body.engine || '')
                    );
                    $('#deathsCivilResults').removeClass('d-none');
                } catch (err) {
                    if (err && err.name === 'AbortError') { return; }
                    if (err instanceof SyntaxError) {
                        civilError('استجابة غير متوقعة من الخادم، لم تُعرض نتائج.');
                        return;
                    }
                    if (err instanceof TypeError) {
                        civilError('تعذّر التواصل مع الخادم، لم تُعرض نتائج.');
                        return;
                    }
                    civilError(err && err.message ? err.message : 'تعذّر التواصل مع الخادم.');
                } finally {
                    if (civilCall === ctrl) {
                        civilCall = null;
                        $('#deathsCivilSearchBtn').prop('disabled', false).html(CIVIL_BTN_HTML);
                    }
                }
            }

            $('#deathsCivilSearchBtn').on('click', civilSearch);

            // Enter يبحث، ولا يُرسل النموذج بخانة هوية فارغة
            $('#deaths_civil_query').on('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    civilSearch();
                }
            });

            $('#deathsCivilResultsBody').on('click', 'tr.civil-result-row', function () {
                civilPick(this.dataset.identity || '', this.dataset.name || '');
            });

            $('#deathsAddModal').on('hidden.bs.modal', function () {
                $('#deathsAddAlert').addClass('d-none').text('');
                $('#deaths_add_identity_error').text('');
                $('#deathsAddSubmitBtn').prop('disabled', false);
                $('#deaths_civil_query').val('');
                civilReset();
                if (civilCall) { civilCall.abort(); }
            });

            // تأكيد الدمج: صار مهمة طابور، فلا تعليق للطلب ولا 524 في المنتصف
            $('#deathsMergeForm').on('submit', function (e) {
                $('#deathsMergeForm').data('buttonLabel', $(this).find('button[type=submit]').html());
                var words = 'سيبدأ الدمج في الخلفية: الموجود في السجل المدني يُوسَم بعلامة وفاة، '
                    + 'ومن لا سجل له يُنشَأ له سجل بالاسم المقسّم. هل تريد المتابعة؟';
                if (!confirm(words)) {
                    e.preventDefault();
                    return;
                }
                $(this).find('button[type=submit]').prop('disabled', true).text('جارٍ بدء الدمج…');
                startMergePolling();
            });

            /* ===== عدّاد تقدّم الدمج: يُقرأ من الطابور كل ثانيتين ===== */
            var mergeTimer = null;
            var mergePhases = {
                'running': 'جارٍ الدمج',
                'yielded': 'انتهت مهلة الجولة، تستأنف بعد لحظات',
                'limit-reached': 'بلغ حدّ الصفوف المحدّد',
                'done': 'اكتمل الدمج',
                'idle': 'لا توجد جولة',
                'dry-run': 'معاينة بلا كتابة'
            };

            function renderMergeProgress(data) {
                var p = data.progress || {};
                var processed = p.processed || 0;
                var started = p.pending || 0;
                var pct = started > 0 ? Math.min(100, Math.round((processed / started) * 100)) : (data.running ? 5 : 100);

                $('#deathsMergeProgress').removeClass('d-none');
                $('#deathsMergeBar').css('width', pct + '%')
                    .toggleClass('progress-bar-animated', !!data.running)
                    .toggleClass('bg-danger', !!data.running)
                    .toggleClass('bg-success', !data.running);
                $('#deathsMergePhase').text(data.running ? 'قيد التنفيذ' : (mergePhases[p.phase] || 'متوقّف'));
                $('#deathsMergeCounters').text(
                    'معالَج ' + processed + ' — موسومة ' + (p.flagged || 0) + ' — مُنشأة ' + (p.created || 0) +
                    ' — خانة اسم ناقصة ' + (p.placeholder || 0) + ' — غير صالحة ' + (p.invalid || 0) +
                    ' — بقي ' + (data.pending || 0) + (p.cursor ? ' — المؤشّر ' + p.cursor : '')
                );
                $('#deathsChipMatched').text(data.flagged || 0);
                $('#deathsChipCreated').text(data.created || 0);
                $('#deathsChipPending').text(data.pending || 0);
            }

            function pollMergeStatus() {
                $.get(@json(route('civil-registry.deaths.merge-status')))
                    .done(function (data) {
                        renderMergeProgress(data);
                        if (data.running || !mergeTimer) return;
                        clearInterval(mergeTimer);
                        mergeTimer = null;
                        $('#deathsMergeForm').find('button[type=submit]').prop('disabled', false)
                            .html($('#deathsMergeForm').data('buttonLabel') || 'إعادة الدمج مع السجل المدني');
                        if (typeof $.fn.DataTable !== 'undefined' && $.fn.DataTable.isDataTable('#deaths-table')) {
                            $('#deaths-table').DataTable().ajax.reload(null, false);
                        }
                    })
                    .fail(function () { /* انقطاع شبكة عابر: تُعاد المحاولة في الدورة التالية */ });
            }

            function startMergePolling() {
                if (mergeTimer) return;
                pollMergeStatus();
                mergeTimer = setInterval(pollMergeStatus, 2000);
            }

            @if($mergeRunning)
            startMergePolling();
            @elseif(($mergeProgress['processed'] ?? 0) > 0)
            @php
                // سطر واحد: @json متعدد الأسطر يبتُر الوسائط عند ترجمة Blade في هذا التطبيق
                $mergeInitialState = ['running' => false, 'pending' => $unmatched, 'flagged' => $matched, 'created' => $created, 'progress' => $mergeProgress];
            @endphp
            renderMergeProgress(@json($mergeInitialState));
            @endif

            // رفع عدة ملفات واحداً تلو الآخر
            $('#deathsImportForm').on('submit', function (e) {
                e.preventDefault();
                var files = $('#deaths_excel_files')[0] ? $('#deaths_excel_files')[0].files : [];
                if (!files.length) return;

                var total = files.length;
                var summary = { imported: 0, updated: 0, conflicts: 0, duplicates: 0, errors: 0 };
                var mergeSkipped = '';
                var mergeStarted = false;
                var allErrors = [];
                var token = $('meta[name="csrf-token"]').attr('content');
                var url = @json(route('civil-registry.deaths.import'));

                $('#deathsImportSummary').addClass('d-none').empty();
                $('#deathsImportFileRows').empty();
                $('#deathsImportProgress').removeClass('d-none');
                $('#deathsImportSubmitBtn').prop('disabled', true);

                $.each(files, function (i, file) {
                    var rowId = 'file-row-' + i;
                    var nameSafe = $('<div>').text(file.name).html();
                    $('<div class="row-imp mb-2" id="' + rowId + '">' +
                        '<div class="d-flex justify-content-between small mb-1">' +
                        '<span class="text-truncate me-2">' + nameSafe + '</span>' +
                        '<span class="file-status text-muted text-nowrap">بانتظار الرفع</span>' +
                        '</div>' +
                        '<div class="progress" style="height:14px;">' +
                        '<div class="progress-bar progress-bar-striped progress-bar-animated bg-danger" style="width:0%"></div>' +
                        '</div>' +
                        '</div>').appendTo('#deathsImportFileRows');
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
                        if (xhr.status >= 200 && xhr.status < 300 && resp && (resp.success || resp.imported > 0 || resp.merge_started)) {
                            $bar.css('width', '100%').removeClass('bg-danger').addClass('bg-success');
                            $status.text('تم: رفع ' + resp.imported + '، تحديث ' + (resp.updated || 0) + '، مكرر ' + (resp.duplicates || 0))
                                   .removeClass('text-muted text-primary text-danger').addClass('text-success');
                            summary.imported += resp.imported || 0;
                            summary.updated += resp.updated || 0;
                            summary.conflicts += resp.conflicts || 0;
                            summary.duplicates += resp.duplicates || 0;
                            summary.errors += resp.errors_count || 0;
                            if (resp.merge_started) mergeStarted = true;
                            if (resp.merge_skipped) mergeSkipped = resp.merge_skipped;
                            if (resp.errors && resp.errors.length) allErrors = allErrors.concat(resp.errors);
                        } else {
                            $bar.css('width', '100%').removeClass('bg-success').addClass('bg-danger');
                            var msg = (resp && (resp.message || (resp.errors || []).join('، '))) || 'فشل معالجة الملف';
                            var short = msg.length > 90 ? msg.substr(0, 90) + '…' : msg;
                            $status.text(short).removeClass('text-muted text-primary').addClass('text-danger');
                            summary.errors += 1;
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
                    $('#deathsImportSubmitBtn').prop('disabled', false).html('<i class="bi bi-upload"></i> رفع البيانات');
                    $('#deaths_excel_files').val('');

                    if (allErrors.length) showErrorsReport(allErrors);

                    var warnClass = summary.errors && !summary.imported ? 'alert-danger' : 'alert-success';
                    var $sum = $('#deathsImportSummary').removeClass('alert-danger alert-success alert-warning').addClass(warnClass);
                    var html = '<strong>اكتمل الرفع:</strong> إجمالي مستورد ' + summary.imported +
                        '، مُحدَّث الحالة ' + summary.updated +
                        '، تعارض حالة ' + summary.conflicts +
                        '، مكرر ' + summary.duplicates +
                        '، أخطاء ' + summary.errors + ' — من أصل ' + total + ' ملف.';
                    if (mergeStarted) {
                        html += '<hr class="my-2"><div class="small mb-0">بدأ دمج المتوفين في الخلفية؛ تابع العدّاد في الأسفل.</div>';
                        startMergePolling();
                    }
                    if (mergeSkipped) {
                        $sum.removeClass('alert-success').addClass('alert-warning');
                        html += '<hr class="my-2"><div class="small mb-0">' + $('<div>').text(mergeSkipped).html() + '</div>';
                    }
                    $sum.html(html);

                    // تحديث الجدول بعد الرفع
                    if (typeof $.fn.DataTable !== 'undefined') {
                        $('#deaths-table').DataTable().ajax.reload(null, false);
                    }
                }

                nextFile(0);
            });
        });
    </script>
@endpush
