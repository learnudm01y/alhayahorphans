@extends('admin.dashboard.toolbars.index')

@section('content')
    <div class="w-100 px-3 py-4">
        <div class="card shadow border-0 rounded-lg animate__animated animate__fadeIn">
            <div class="card-header bg-primary text-white d-flex align-items-center justify-content-between" style="border-top-right-radius: .5rem; border-top-left-radius: .5rem;">
                <h5 class="mb-0 text-white"><i class="fas fa-exchange-alt me-2 text-white"></i> طلبات نقل الأفراد والتحويل إلى معيل</h5>
                <a href="{{ route('admin.manage.user.requests.index') }}" class="btn btn-light btn-sm">
                    <i class="fas fa-list"></i> إدارة التسجيلات
                </a>
            </div>

            <div class="card-body bg-white border-bottom p-3">
                <form method="GET" action="{{ route('admin.member-transfer-requests.index') }}" class="row align-items-end g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">الحالة</label>
                        <select name="status" class="form-select">
                            <option value="pending" @selected($status === 'pending')>معلّقة</option>
                            <option value="approved" @selected($status === 'approved')>موافَق عليها</option>
                            <option value="rejected" @selected($status === 'rejected')>مرفوضة</option>
                            <option value="failed" @selected($status === 'failed')>تعذّر تنفيذها</option>
                            <option value="cancelled" @selected($status === 'cancelled')>ملغاة</option>
                            <option value="all" @selected($status === 'all')>الكل</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">بحث برقم الهوية أو رقم الملف</label>
                        <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="مثال: 1023456789 أو 500123">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> تطبيق</button>
                        <a href="{{ route('admin.member-transfer-requests.index') }}" class="btn btn-secondary"><i class="fas fa-redo"></i> إعادة تعيين</a>
                    </div>
                </form>
            </div>

            <div class="card-body bg-light p-4">
                @if(!empty($tableMissing))
                    <div class="alert alert-warning mb-0">
                        <i class="fas fa-exclamation-triangle"></i>
                        جدول طلبات النقل غير موجود في هذه الاستضافة بعد. نفّذ أمر الترحيل على السيرفر:
                        <code>php artisan migrate --path=database/migrations/2026_11_05_000000_create_member_transfer_requests_table.php</code>
                    </div>
                @elseif($requests->isEmpty())
                    <div class="alert alert-info mb-0">
                        <i class="fas fa-info-circle"></i> لا توجد طلبات في هذا الوضع.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover table-striped align-middle mb-3 text-right" dir="rtl">
                            <thead>
                            <tr>
                                <th>تاريخ الطلب</th>
                                <th>فرد الأسرة</th>
                                <th>من ملف (المصدر)</th>
                                <th>إلى ملف (الهدف)</th>
                                <th>حالة الطلب</th>
                                <th>ملاحظة</th>
                                <th style="width: 190px;">إجراء</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($requests as $row)
                                @php
                                    $snapshot = is_array($row->member_snapshot) ? $row->member_snapshot : [];
                                    $isPromotion = $row->isGuardianPromotion();
                                    $isGuardianAsMember = $row->isGuardianAsMember();
                                    $registration = $isPromotion ? ($snapshot['registration'] ?? []) : [];
                                    $memberName = trim(collect([
                                        $snapshot['first_name'] ?? null,
                                        $snapshot['second_name'] ?? null,
                                        $snapshot['third_name'] ?? null,
                                        $snapshot['last_name'] ?? null,
                                    ])->filter()->implode(' '));
                                    $target = $guardians->get((int) $row->file_id_number);
                                    $source = $row->source_file_id_number ? $guardians->get((int) $row->source_file_id_number) : null;
                                    $memberStillInSource = $isGuardianAsMember
                                        ? $source !== null
                                        : $liveMembers->has(ltrim(trim((string) $row->source_file_id_number), '0') . '|' . ltrim(trim((string) $row->identity_number), '0'));
                                    $requestTypeLabel = $isPromotion
                                        ? 'تحويل فرد إلى معيل مستقل'
                                        : ($isGuardianAsMember ? 'تحويل معيل إلى فرد أسرة' : 'نقل فرد بين معيلين');
                                    $canAct = $row->status === \App\Models\MemberTransferRequest::STATUS_PENDING;
                                @endphp
                                <tr>
                                    <td>{{ $row->created_at ? $row->created_at->format('Y-m-d') : '—' }}</td>
                                    <td>
                                        <div class="fw-bold">{{ $memberName !== '' ? $memberName : 'بدون اسم مُرسل' }}</div>
                                        <small class="text-muted">الهوية: {{ $row->identity_number }}</small>
                                        <div><span class="badge {{ $isPromotion ? 'badge-primary' : ($isGuardianAsMember ? 'badge-warning' : 'badge-info') }}">{{ $requestTypeLabel }}</span></div>
                                        @if($isPromotion)
                                            <details class="mt-2">
                                                <summary>بيانات طلب التسجيل</summary>
                                                <div class="small mt-2">
                                                    <div>الجوال: <bdi>{{ $registration['data_phone_number'] ?? '—' }}</bdi></div>
                                                    <div>الجوال البديل: <bdi>{{ $registration['data_alt_phone_number'] ?? '—' }}</bdi></div>
                                                    <div>تاريخ الميلاد: {{ $registration['data_birth_date'] ?? '—' }}</div>
                                                    <div>العنوان: {{ $registration['data_current_address'] ?? '—' }}</div>
                                                    <div>الاحتياجات: {{ $registration['data_description_needs'] ?? '—' }}</div>
                                                    <div class="fw-bold mt-2">أفراد الأسرة في الطلب</div>
                                                    @foreach($registration['family_members'] ?? [] as $member)
                                                        <div>{{ trim(implode(' ', [$member['first_name'] ?? '', $member['second_name'] ?? '', $member['third_name'] ?? '', $member['last_name'] ?? ''])) }} — {{ $member['person_id'] ?? 'بلا هوية' }}</div>
                                                    @endforeach
                                                    <div class="mt-2">الحسابات البنكية: {{ is_array($registration['bank_accounts'] ?? null) ? count($registration['bank_accounts']) : 0 }}</div>
                                                    @foreach($snapshot['files'] ?? [] as $index => $file)
                                                        <div><a href="{{ route('admin.member-transfer-requests.attachment', [$row->id, $index]) }}" target="_blank" rel="noopener">عرض المرفق {{ (int) $index + 1 }} — {{ $registration['attachments'][$index]['file_type'] ?? '' }}</a></div>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif
                                    </td>
                                    <td>
                                        <div>{{ $source ? $source->display_name : '—' }}</div>
                                        <small class="text-muted">ملف {{ str_pad((string) $row->source_file_id_number, 6, '0', STR_PAD_LEFT) }}</small>
                                        @if($source && $source->record_id)
                                            <div class="mt-1">
                                                <a href="{{ route('admin.records.management.show', $source->record_id) }}"
                                                   class="btn btn-outline-info btn-sm" target="_blank" rel="noopener" title="عرض سجل ملف المصدر">
                                                    <i class="fas fa-eye"></i> عرض السجل
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @php $targetRecordId = $row->data_id ?: ($target ? $target->record_id : null); @endphp
                                        <div>{{ $target ? $target->display_name : ($isPromotion ? $memberName : '—') }}</div>
                                        @if($isPromotion && !$row->data_id)
                                            <small class="text-muted d-block">لم يُنشأ ملف المعيل بعد؛ الإنشاء عند الموافقة فقط.</small>
                                        @endif
                                        <small class="text-muted">ملف {{ str_pad((string) $row->file_id_number, 6, '0', STR_PAD_LEFT) }}</small>
                                        @if($targetRecordId)
                                            <div class="mt-1">
                                                <a href="{{ route('admin.records.management.show', $targetRecordId) }}"
                                                   class="btn btn-outline-info btn-sm" target="_blank" rel="noopener" title="عرض سجل ملف الهدف">
                                                    <i class="fas fa-eye"></i> عرض السجل
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @switch($row->status)
                                            @case('pending')
                                                <span class="badge badge-warning">معلّق</span>
                                                @break
                                            @case('approved')
                                                <span class="badge badge-success">{{ $isPromotion ? 'تم التحويل إلى معيل' : ($isGuardianAsMember ? 'تمت الإضافة ونقل الأسرة' : 'منقول') }}</span>
                                                @break
                                            @case('rejected')
                                                <span class="badge badge-danger">مرفوض</span>
                                                @break
                                            @case('failed')
                                                <span class="badge badge-dark">تعذّر التنفيذ</span>
                                                @break
                                            @case('cancelled')
                                                <span class="badge badge-secondary">ملغى</span>
                                                @break
                                            @default
                                                <span class="badge badge-secondary">{{ $row->status }}</span>
                                        @endswitch
                                        @if($canAct && !$memberStillInSource)
                                            <div><small class="text-danger">الفرد لم يعد في ملف المصدر</small></div>
                                        @endif
                                    </td>
                                    <td><small>{{ $row->reason ?? '—' }}</small></td>
                                    <td>
                                        @if($canAct)
                                            @can('تعديل سجل')
                                            <button type="button" class="btn btn-sm btn-success approve-transfer"
                                                    data-promotion="{{ $isPromotion ? '1' : '0' }}"
                                                    data-guardian-as-member="{{ $isGuardianAsMember ? '1' : '0' }}"
                                                    data-id="{{ $row->id }}"
                                                    data-member="{{ $memberName !== '' ? $memberName : $row->identity_number }}"
                                                    data-from="{{ str_pad((string) $row->source_file_id_number, 6, '0', STR_PAD_LEFT) }}"
                                                    data-to="{{ str_pad((string) $row->file_id_number, 6, '0', STR_PAD_LEFT) }}">
                                                <i class="fas fa-check"></i> {{ $isPromotion ? 'موافقة وتحويل إلى معيل' : ($isGuardianAsMember ? 'موافقة ونقل الأسرة' : 'موافقة ونقل') }}
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger reject-transfer"
                                                    data-guardian-as-member="{{ $isGuardianAsMember ? '1' : '0' }}"
                                                    data-id="{{ $row->id }}"
                                                    data-member="{{ $memberName !== '' ? $memberName : $row->identity_number }}">
                                                <i class="fas fa-times"></i> رفض
                                            </button>
                                            @endcan
                                        @else
                                            <span class="text-muted small">لا إجراء</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{ $requests->links('pagination::bootstrap-4') }}
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scriptsCode')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" />
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <style>
        .card { border-radius: .75rem; }
        .table { direction: rtl; }
        .table thead th {
            background: #f8fafc;
            color: #1a237e;
            font-weight: 600;
            border-bottom: 2px solid #e3e6f0;
            text-align: right !important;
        }
    </style>
    <script>
        toastr.options = { "positionClass": "toast-top-left", "closeButton": true, "progressBar": true, "escapeHtml": true };

        var csrfToken = '{{ csrf_token() }}';
        var approveUrl = '{{ route("admin.member-transfer-requests.approve", ":id") }}';
        var rejectUrl = '{{ route("admin.member-transfer-requests.reject", ":id") }}';

        function postJson(url, payload) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload || {})
            }).then(function (response) {
                return response.json().then(function (body) {
                    return { ok: response.ok, status: response.status, body: body };
                });
            });
        }

        $(document).on('click', '.approve-transfer', function () {
            var button = $(this);
            var id = button.data('id');

            var promotion = String(button.data('promotion')) === '1';
            var guardianAsMember = String(button.data('guardian-as-member')) === '1';
            Swal.fire({
                title: guardianAsMember ? 'تأكيد تحويل المعيل إلى فرد أسرة' : (promotion ? 'تأكيد التحويل إلى معيل مستقل' : 'تأكيد النقل'),
                text: guardianAsMember
                    ? 'سيُنقل المعيل «' + button.data('member') + '» وأسرته ووفياته إلى ملف ' + button.data('to') + '، ثم يُحذف ملف المعيل الأصلي ' + button.data('from') + ' مع حفظ جميع المرفقات.'
                    : (promotion
                        ? 'سيُفك ارتباط «' + button.data('member') + '» كفرد من ملف ' + button.data('from') + ' ويُنشأ له ملف معيل مستقل ببيانات التسجيل ومرفقاته. نقل أفراد أسرته المرتبطين بملفات أخرى يحتاج موافقات منفصلة.'
                        : 'سيُنقل الرابط فقط: الفرد «' + button.data('member') + '» من ملف ' + button.data('from') + ' إلى ملف ' + button.data('to') + '. لا تُعدَّل أي بيانات أخرى.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: guardianAsMember ? 'نعم، انقل الأسرة واحذف المصدر' : (promotion ? 'نعم، حوّل إلى معيل' : 'نعم، انقل'),
                cancelButtonText: 'إلغاء'
            }).then(function (result) {
                if (!result.isConfirmed) return;

                button.prop('disabled', true);
                postJson(approveUrl.replace(':id', id), {}).then(function (res) {
                    if (res.ok && res.body.success) {
                        toastr.success(res.body.message);
                        setTimeout(function () { window.location.reload(); }, 900);
                        return;
                    }
                    button.prop('disabled', false);
                    var errors = Object.values(res.body.errors || {}).flat().join(' ');
                    toastr.error(errors || res.body.message || 'تعذّر تنفيذ النقل.');
                }).catch(function () {
                    button.prop('disabled', false);
                    toastr.error('تعذّر الاتصال بالخادم.');
                });
            });
        });

        $(document).on('click', '.reject-transfer', function () {
            var button = $(this);
            var id = button.data('id');
            var guardianAsMember = String(button.data('guardian-as-member')) === '1';

            Swal.fire({
                title: guardianAsMember ? 'رفض طلب تحويل المعيل' : 'رفض طلب النقل',
                input: 'text',
                inputPlaceholder: 'سبب الرفض (اختياري)',
                text: guardianAsMember
                    ? 'لن يُضاف «' + button.data('member') + '» إلى الأسرة الجديدة، وسيبقى ملف معيله الأصلي كما هو.'
                    : 'سيبقى الفرد «' + button.data('member') + '» في ملف معيله الحالي.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'رفض',
                cancelButtonText: 'إلغاء'
            }).then(function (result) {
                if (!result.isConfirmed) return;

                button.prop('disabled', true);
                postJson(rejectUrl.replace(':id', id), { reason: result.value || null }).then(function (res) {
                    if (res.ok && res.body.success) {
                        toastr.success(res.body.message);
                        setTimeout(function () { window.location.reload(); }, 900);
                        return;
                    }
                    button.prop('disabled', false);
                    toastr.error(res.body.message || 'تعذّر رفض الطلب.');
                }).catch(function () {
                    button.prop('disabled', false);
                    toastr.error('تعذّر الاتصال بالخادم.');
                });
            });
        });
    </script>
@endpush
