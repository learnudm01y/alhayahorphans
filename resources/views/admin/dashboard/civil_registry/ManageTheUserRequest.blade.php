@extends('admin.dashboard.toolbars.index')

@section('content')
    <div class="w-100 px-3 py-4">
        @php($registrationClosed = $registrationClosed ?? false)
        <div class="card shadow border-0 rounded-lg mb-4">
            <div class="card-body bg-white p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h6 class="fw-bold mb-1 d-flex align-items-center gap-2">
                        <i class="fas fa-toggle-on text-primary"></i>
                        حالة التسجيل على الصفحة الرئيسية
                        <span id="reg-state-badge" class="badge {{ $registrationClosed ? 'bg-danger' : 'bg-success' }}">
                            {{ $registrationClosed ? 'مغلق للصيانة' : 'مفتوح الآن' }}
                        </span>
                    </h6>
                    <small class="text-muted">
                        عند الإغلاق يرى الزوار رسالة «عذرا مغلق للصيانة» ويُمنع حفظ أي تسجيل جديد.
                        <a href="/" target="_blank" class="ms-1 text-primary">معاينة الصفحة الرئيسية ↗</a>
                    </small>
                </div>
                <div class="reg-toggle-box" role="radiogroup" aria-label="حالة التسجيل على الصفحة الرئيسية">
                    <label class="reg-toggle-option option-open {{ !$registrationClosed ? 'active-open' : '' }}">
                        <input type="radio" name="registration_closed_radio" value="0" {{ !$registrationClosed ? 'checked' : '' }}>
                        <i class="fas fa-unlock"></i>
                        <span>التسجيل مفتوح</span>
                    </label>
                    <label class="reg-toggle-option option-closed {{ $registrationClosed ? 'active-closed' : '' }}">
                        <input type="radio" name="registration_closed_radio" value="1" {{ $registrationClosed ? 'checked' : '' }}>
                        <i class="fas fa-lock"></i>
                        <span>مغلق للصيانة</span>
                    </label>
                </div>
            </div>
        </div>
        <div class="card shadow border-0 rounded-lg animate__animated animate__fadeIn">
            <div class="card-header bg-primary text-white d-flex align-items-center justify-content-between" style="border-top-right-radius: .5rem; border-top-left-radius: .5rem;">
                <h5 class="mb-0 text-white"><i class="fas fa-users-cog me-2 text-white"></i> إدارة طلبات المستخدمين</h5>
            </div>

            <!-- قسم الفلاتر -->
            <div class="card-body bg-white border-bottom p-3">
                <div class="row align-items-end">
                    <div class="col-md-4">
                        <label for="status-filter" class="form-label fw-bold">
                            <i class="fas fa-filter text-primary"></i> فلترة حسب الحالة
                        </label>
                        <select id="status-filter" class="form-select form-select-lg">
                            <option value="">الكل</option>
                            @foreach(\App\Models\RequestStatus::all() as $status)
                                <option value="{{ $status->id }}">{{ $status->description }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end gap-2 flex-wrap">
                        <button type="button" id="reset-filter" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> إعادة تعيين
                        </button>
                        <button type="button" id="auto-accept-bulk" class="btn btn-success"
                                title="يفحص الطلبات غير المقبولة ويعتمد فقط التي تجتاز كل الشروط">
                            <i class="fas fa-magic"></i> قبول تلقائي للمؤهلين
                        </button>
                    </div>
                </div>
            </div>

            <div class="card-body bg-light p-4">
                {!! $dataTable->table([
                    'class' => 'table table-bordered table-hover table-striped align-middle mb-0 text-right',
                    'id' => 'managetheuserrequest-table',
                    'style' => 'width:100%',
                    'dir' => 'rtl',
                ]) !!}
            </div>
        </div>
    </div>
@endSection

@push('scriptsCode')
    {!! $dataTable->scripts() !!}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" />
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <style>
        .card {
            border-radius: .75rem;
        }
        .reg-toggle-box {
            display: inline-flex;
            background: #f1f4f9;
            border-radius: 14px;
            padding: 5px;
            gap: 5px;
        }
        .reg-toggle-option {
            position: relative;
            cursor: pointer;
            margin: 0;
            padding: .55rem 1.2rem;
            border-radius: 10px;
            font-weight: 700;
            font-size: .95rem;
            color: #5e6278;
            border: 1.5px solid transparent;
            transition: all .2s ease;
            display: inline-flex;
            align-items: center;
            gap: .45rem;
        }
        .reg-toggle-option.option-open input { accent-color: #18a957; }
        .reg-toggle-option.option-closed input { accent-color: #f1416c; }
        .reg-toggle-option.active-open {
            background: #fff;
            color: #18a957;
            border-color: rgba(24, 169, 87, .4);
            box-shadow: 0 4px 12px rgba(24, 169, 87, .14);
        }
        .reg-toggle-option.active-closed {
            background: #fff;
            color: #e0395d;
            border-color: rgba(241, 65, 108, .4);
            box-shadow: 0 4px 12px rgba(241, 65, 108, .14);
        }
        .reg-toggle-option:hover { opacity: .9; }
        .card-header {
            border-top-right-radius: .75rem;
            border-top-left-radius: .75rem;
        }
        .card-body {
            border-bottom-right-radius: .75rem;
            border-bottom-left-radius: .75rem;
        }
        .table thead th {
            background: #f8fafc;
            color: #1a237e;
            font-weight: 600;
            border-bottom: 2px solid #e3e6f0;
            text-align: right !important;
            direction: rtl;
        }
        .table {
            direction: rtl;
        }
        .table-striped > tbody > tr:nth-of-type(odd) {
            background-color: #f4f7fa;
        }
        .table-hover tbody tr:hover {
            background-color: #e3eafc;
        }
        .badge {
            font-size: 1em;
            padding: .5em 1em;
            border-radius: .5em;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            border-radius: .5em;
            margin: 0 2px;
        }
        .dataTables_wrapper .dataTables_filter input {
            border-radius: .5em;
            border: 1px solid #bdbdbd;
            padding: .25em .75em;
        }
        .dataTables_wrapper .dataTables_length select {
            border-radius: .5em;
            border: 1px solid #bdbdbd;
            padding: .25em .75em;
        }
    </style>
    <script>
        // ضبط اتجاه ظهور toastr إلى اليسار
        toastr.options = {
            "positionClass": "toast-top-left",
            "closeButton": true,
            "progressBar": true
        };

        // الفلترة حسب الحالة
        $(document).ready(function() {
            var table = $('#managetheuserrequest-table').DataTable();

            $('#status-filter').on('change', function() {
                var statusId = $(this).val();

                // إعادة تحميل الجدول مع معامل الفلتر
                table.ajax.url('{{ route('admin.manage.user.requests.index') }}?status_id=' + statusId).load();
            });

            $('#reset-filter').on('click', function() {
                $('#status-filter').val('').trigger('change');
            });
        });

        $(document).on('change', '.change-status', function() {
            var id = $(this).data('id');
            var status_id = $(this).val();
            var select = $(this);
            $.ajax({
                url: '{{ route('admin.manage.user.requests.changeStatus') }}',
                type: 'POST',
                data: {
                    id: id,
                    status_id: status_id,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    if(response.success) {
                        toastr.success(response.message);
                        var table = $('#managetheuserrequest-table').DataTable();
                        var row = select.closest('tr');
                        // تحديث شارة الحالة في DataTable مباشرة
                        var badgeCellIndex = table.column('request_status_badge:name').index();
                        var rowIndex = table.row(row).index();
                        if(badgeCellIndex !== undefined && rowIndex !== undefined && response.status_html) {
                            table.cell(rowIndex, badgeCellIndex).data(response.status_html).draw(false);
                        }
                        // تحديث قائمة الحالة في action من السيرفر إذا أرسلت الخيارات الجديدة
                        if(response.status_options_html) {
                            select.html(response.status_options_html);
                        } else {
                            select.find('option').each(function() {
                                if($(this).text() === response.status) {
                                    $(this).prop('selected', true);
                                } else {
                                    $(this).prop('selected', false);
                                }
                            });
                        }
                        if(response.status === 'مقبول') {
                            row.fadeOut(400, function() {
                                $(this).remove();
                                // إعادة تحميل الجدول بالفلتر الحالي
                                var currentFilter = $('#status-filter').val();
                                if(currentFilter) {
                                    table.ajax.url('{{ route('admin.manage.user.requests.index') }}?status_id=' + currentFilter).load();
                                }
                            });
                        }
                    } else {
                        toastr.error('حدث خطأ أثناء تغيير الحالة');
                    }
                },
                error: function(xhr) {
                    // رفض الخادم (مثل وجود أفراد معلّقين): أعيد القائمة للحالة السابقة وبيّن السبب
                    var message = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'حدث خطأ أثناء تغيير الحالة';
                    toastr.error(message);
                    select.val(select.data('current-status'));
                }
            });
        });

        // ===== الفحص والقبول التلقائي =====
        function escapeHtml(value) {
            return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
        }

        function renderCheckReport(report) {
            var html = '<div class="text-right" dir="rtl">';

            (report.checks || []).forEach(function(check) {
                var icon = check.passed ? '✅' : '⛔';
                html += '<div class="mb-2">'
                    + '<div class="fw-bold">' + icon + ' ' + escapeHtml(check.label) + '</div>'
                    + '<div class="small text-muted">' + escapeHtml(check.detail) + '</div>'
                    + '</div>';
            });

            var missing = report.missing_documents || [];
            if (missing.length) {
                html += '<hr><div class="fw-bold mb-1">الوثائق الناقصة (' + missing.length + '):</div><ul class="mb-0 ps-3">';
                missing.forEach(function(item) {
                    html += '<li class="small">' + escapeHtml(item.person) + ' — ' + escapeHtml(item.document) + '</li>';
                });
                html += '</ul>';
            }

            return html + '</div>';
        }

        // تحديث شارة الحالة ثم إخراج السطر من الطابور، كما يفعل قائمة الحالة المنسدلة
        function markRowAccepted(row, statusHtml) {
            var table = $('#managetheuserrequest-table').DataTable();
            var badgeCellIndex = table.column('request_status_badge:name').index();
            var rowIndex = table.row(row).index();

            if (badgeCellIndex !== undefined && rowIndex !== undefined && statusHtml) {
                table.cell(rowIndex, badgeCellIndex).data(statusHtml).draw(false);
                row = table.row(rowIndex).node();
            }

            $(row).fadeOut(400, function() {
                table.row($(row)).remove().draw(false);
            });
        }

        function applyAutoAccept(id, button) {
            $.ajax({
                url: '{{ route('admin.manage.user.requests.autoAcceptApply') }}',
                type: 'POST',
                data: { id: id, _token: '{{ csrf_token() }}' },
                success: function(response) {
                    button.removeData('busy').prop('disabled', false);
                    toastr.success(response.message);
                    markRowAccepted(button.closest('tr'), response.status_html);
                },
                error: function(xhr) {
                    button.removeData('busy').prop('disabled', false);
                    var report = (xhr.responseJSON && xhr.responseJSON.report) || {};
                    var message = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'حدث خطأ أثناء اعتماد الطلب';
                    Swal.fire({
                        icon: 'error',
                        title: 'لم يُعتمد الطلب',
                        html: '<div class="mb-2">' + escapeHtml(message) + '</div>' + renderCheckReport(report),
                        confirmButtonText: 'حسنًا'
                    });
                }
            });
        }

        function manualAccept(id, button) {
            $.ajax({
                url: '{{ route('admin.manage.user.requests.manualAccept') }}',
                type: 'POST',
                data: { id: id, _token: '{{ csrf_token() }}' },
                success: function(response) {
                    button.removeData('busy').prop('disabled', false);
                    toastr.success(response.message);
                    markRowAccepted(button.closest('tr'), response.status_html);
                },
                error: function(xhr) {
                    button.removeData('busy').prop('disabled', false);
                    toastr.error((xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'حدث خطأ أثناء الاعتماد اليدوي');
                }
            });
        }

        $(document).on('click', '.auto-accept-check', function() {
            var button = $(this);

            if (button.data('busy')) {
                return;
            }

            button.data('busy', true).prop('disabled', true);

            var id = button.data('id');
            var head = '<div class="small text-muted mb-2">الملف ' + escapeHtml(button.data('file') || '—')
                + (button.data('name') ? ' — ' + escapeHtml(button.data('name')) : '') + '</div>';
            var stop = function() {
                button.removeData('busy').prop('disabled', false);
            };

            $.ajax({
                url: '{{ route('admin.manage.user.requests.autoAcceptCheck') }}',
                type: 'POST',
                data: { id: id, _token: '{{ csrf_token() }}' },
                success: function(response) {
                    var report = response.report || {};

                    if (report.already_accepted) {
                        stop();
                        Swal.fire({ icon: 'info', title: 'الطلب معتمد بالفعل', html: head + renderCheckReport(report) });
                        return;
                    }

                    if (!report.can_accept) {
                        Swal.fire({
                            icon: 'error',
                            title: 'لا يمكن الاعتماد التلقائي',
                            html: head + renderCheckReport(report)
                                + '<div class="mt-3 fw-bold">يمكن اعتماد الطلب يدويًا رغم النواقص أعلاه.</div>',
                            showCancelButton: true,
                            confirmButtonText: 'اعتماد رغم النواقص',
                            cancelButtonText: 'حسنًا'
                        }).then(function(result) {
                            if (!result.isConfirmed) {
                                stop();
                                return;
                            }
                            manualAccept(id, button);
                        });
                        return;
                    }

                    // الفحص نجح: لا كتابة قبل تأكيد الموظف صراحةً
                    Swal.fire({
                        icon: 'question',
                        title: 'كل الفحوصات ناجحة',
                        html: head + renderCheckReport(report)
                            + '<div class="mt-3 fw-bold">هل تُعيَّن الحالة إلى «مقبول» الآن؟</div>',
                        showCancelButton: true,
                        confirmButtonText: 'اعتماد الطلب',
                        cancelButtonText: 'إلغاء'
                    }).then(function(result) {
                        if (!result.isConfirmed) {
                            stop();
                            return;
                        }
                        applyAutoAccept(id, button);
                    });
                },
                error: function(xhr) {
                    stop();
                    toastr.error((xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'تعذّر تنفيذ الفحص على الخادم');
                }
            });
        });

        // ===== القبول التلقائي الجماعي (زر أعلى الصفحة) =====
        var bulkAutoAcceptRunning = false;

        function bulkSummaryHtml(result) {
            var html = '<div class="text-right" dir="rtl">';
            html += '<div class="mb-1">تم فحص: <b>' + (result.processed || 0) + '</b></div>';
            html += '<div class="mb-1 text-success">تم اعتماد: <b>' + (result.accepted || 0) + '</b></div>';
            html += '<div class="mb-1 text-warning">لم يجتز الشروط: <b>' + (result.skipped || 0) + '</b></div>';
            if (result.failed > 0) {
                html += '<div class="mb-1 text-danger">أخطاء: <b>' + result.failed + '</b></div>';
            }

            var reasons = result.skip_reasons || {};
            var keys = Object.keys(reasons);
            if (keys.length) {
                html += '<hr><div class="fw-bold mb-1">أسباب عدم الاعتماد:</div><ul class="mb-0 ps-3">';
                keys.forEach(function(key) {
                    html += '<li class="small">' + escapeHtml(key) + ' — ' + reasons[key] + '</li>';
                });
                html += '</ul>';
            }

            return html + '</div>';
        }

        function runBulkAutoAccept(button, statusId) {
            bulkAutoAcceptRunning = true;
            button.prop('disabled', true);
            var originalHtml = button.html();
            button.html('<i class="fas fa-spinner fa-spin"></i> جاري الفحص...');

            var totals = { processed: 0, accepted: 0, skipped: 0, failed: 0, skip_reasons: {} };
            var afterId = 0;

            function finish(xhr) {
                bulkAutoAcceptRunning = false;
                button.prop('disabled', false).html(originalHtml);

                var table = $('#managetheuserrequest-table').DataTable();
                table.ajax.reload(null, false);

                if (xhr) {
                    var message = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'توقف الفحص قبل اكتمال كل الطلبات.';
                    Swal.fire({
                        icon: 'error',
                        title: 'توقّف القبول التلقائي',
                        html: bulkSummaryHtml(totals) + '<div class="mt-2">' + escapeHtml(message) + '</div>',
                        confirmButtonText: 'حسنًا'
                    });
                    return;
                }

                if (totals.processed === 0) {
                    Swal.fire({
                        icon: 'info',
                        title: 'لا توجد طلبات للمعالجة',
                        text: 'لا توجد طلبات غير مقبولة مطابقة للفلتر الحالي.',
                        confirmButtonText: 'حسنًا'
                    });
                    return;
                }

                Swal.fire({
                    icon: 'success',
                    title: 'انتهى الفحص',
                    html: bulkSummaryHtml(totals),
                    confirmButtonText: 'حسنًا'
                });
            }

            function nextBatch() {
                $.ajax({
                    url: '{{ route('admin.manage.user.requests.autoAcceptBulk') }}',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        _token: '{{ csrf_token() }}',
                        status_id: statusId,
                        after_id: afterId,
                        limit: 25
                    },
                    success: function(response) {
                        totals.processed += response.processed || 0;
                        totals.accepted += response.accepted || 0;
                        totals.skipped += response.skipped || 0;
                        totals.failed += response.failed || 0;

                        var reasons = response.skip_reasons || {};
                        Object.keys(reasons).forEach(function(key) {
                            totals.skip_reasons[key] = (totals.skip_reasons[key] || 0) + reasons[key];
                        });

                        var previousAfterId = afterId;
                        afterId = response.next_after_id || afterId;
                        button.html('<i class="fas fa-spinner fa-spin"></i> تم فحص ' + totals.processed + '...');

                        // حماية من أي حلقة لا نهائية إذا لم يتقدم المؤشر
                        if (response.has_more && (response.processed || 0) > 0 && afterId > previousAfterId) {
                            nextBatch();
                            return;
                        }

                        finish();
                    },
                    error: function(xhr) {
                        finish(xhr);
                    }
                });
            }

            nextBatch();
        }

        $('#auto-accept-bulk').on('click', function() {
            if (bulkAutoAcceptRunning) {
                return;
            }

            var button = $(this);
            var statusId = $('#status-filter').val() || '';
            var scope = statusId
                ? 'الطلبات المطابقة للفلتر الحالي'
                : 'جميع الطلبات غير المقبولة الظاهرة في الجدول';

            Swal.fire({
                icon: 'question',
                title: 'القبول التلقائي للمؤهلين',
                html: '<div class="text-right" dir="rtl">سيتم فحص <b>' + scope + '</b> واعتماد الطلبات التي تجتاز كل الشروط فقط.<br>'
                    + 'الطلبات التي لا تجتاز الفحوصات تبقى دون أي تغيير.</div>',
                showCancelButton: true,
                confirmButtonText: 'بدء الفحص والاعتماد',
                cancelButtonText: 'إلغاء'
            }).then(function(result) {
                if (!result.isConfirmed) {
                    return;
                }
                runBulkAutoAccept(button, statusId);
            });
        });

        (function() {
            var radios = $('input[name="registration_closed_radio"]');
            var lastValue = radios.filter(':checked').val() || '0';
            var saving = false;

            function paintRegToggle(closed) {
                $('.reg-toggle-option.option-open').toggleClass('active-open', !closed);
                $('.reg-toggle-option.option-closed').toggleClass('active-closed', closed);
                $('#reg-state-badge')
                    .toggleClass('bg-success', !closed)
                    .toggleClass('bg-danger', closed)
                    .text(closed ? 'مغلق للصيانة' : 'مفتوح الآن');
            }

            radios.on('change', function() {
                if (saving) {
                    return;
                }
                var chosen = $(this).val();
                saving = true;
                radios.prop('disabled', true);

                $.ajax({
                    type: 'POST',
                    url: '{{ route('admin.manage.user.requests.registrationToggle') }}',
                    data: { _token: '{{ csrf_token() }}', closed: chosen },
                    success: function(response) {
                        lastValue = response.closed ? '1' : '0';
                        radios.filter('[value="' + lastValue + '"]').prop('checked', true);
                        paintRegToggle(!!response.closed);
                        if (typeof toastr !== 'undefined') {
                            toastr.success(response.message);
                        }
                    },
                    error: function(xhr) {
                        radios.filter('[value="' + lastValue + '"]').prop('checked', true);
                        paintRegToggle(lastValue === '1');
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'تعذّر تحديث حالة التسجيل، يرجى المحاولة مرة أخرى.';
                        if (typeof toastr !== 'undefined') {
                            toastr.error(msg);
                        } else {
                            alert(msg);
                        }
                    },
                    complete: function() {
                        saving = false;
                        radios.prop('disabled', false);
                    }
                });
            });
        })();
    </script>
@endpush
