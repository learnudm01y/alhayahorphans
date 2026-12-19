@extends('admin.dashboard.toolbars.index')

@php
    $fmt = fn ($row) => $row['type'] === 'bool'
        ? ($row['value'] ? 'مفعّل' : 'معطّل')
        : (string) $row['value'];
    $envFmt = fn ($row) => $row['type'] === 'bool'
        ? (filter_var($row['env'], FILTER_VALIDATE_BOOL) ? 'مفعّل' : 'معطّل')
        : (string) $row['env'];
    $input = fn (string $key) => old($key, $rows[$key]['value']);
    $step = fn (string $key) => $rows[$key]['type'] === 'int' ? '1' : '0.01';
    $deletionOn = $rows['deletion_enabled']['value'] && $trashAvailable;
    $scanStatusLabels = [
        'queued' => 'في الانتظار', 'running' => 'يعمل', 'stopping' => 'يتوقف',
        'paused' => 'متوقف', 'failed' => 'متعذر', 'completed' => 'مكتمل',
    ];
@endphp

@section('content')
<div class="container-fluid" dir="rtl" style="max-width: 900px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">إعدادات فحص تطابق الوجوه</h4>
        <div class="d-flex gap-2">
            <a href="{{ route('attachment-audit.index') }}" class="btn btn-outline-primary btn-sm">فحص المرفقات</a>
            <a href="{{ route('attachment-audit.face-trash.index') }}" class="btn btn-outline-secondary btn-sm">سلة فحص الوجوه</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>القيم الفعّالة الآن</span>
            @if($deletionOn)
                <span class="badge bg-success">الحذف التلقائي إلى السلة مُشغَّل</span>
            @else
                <span class="badge bg-secondary">وضع تجريبي — لا نقل ولا حذف</span>
            @endif
        </div>
        <div class="card-body p-0">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>الإعداد</th><th>القيمة</th><th>المصدر</th><th>قيمة .env</th><th></th></tr>
                </thead>
                <tbody>
                @foreach($rows as $key => $row)
                    <tr data-setting="{{ $key }}" data-source="{{ $row['source'] }}">
                        <td>{{ $row['label'] }}</td>
                        <td dir="ltr" class="text-end">{{ $fmt($row) }}</td>
                        <td>
                            @if($row['source'] === 'db')
                                <span class="badge bg-light-primary text-primary">من هذه الشاشة</span>
                            @else
                                <span class="badge bg-light text-muted">.env</span>
                            @endif
                        </td>
                        <td dir="ltr" class="text-end text-muted">{{ $envFmt($row) }}</td>
                        <td>
                            @if($row['source'] === 'db')
                                <form method="post" action="{{ route('admin.face-scan-settings.update') }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="reset_keys[]" value="{{ $key }}">
                                    <button type="submit" class="btn btn-link btn-sm p-0">استعادة .env</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">آخر فحص</div>
        <div class="card-body">
            @if($latestScan)
                <div class="row g-2 small">
                    <div class="col-6 col-md-3">رقم الفحص: <strong>#{{ $latestScan->id }}</strong></div>
                    <div class="col-6 col-md-3">الحالة: <strong>{{ $scanStatusLabels[$latestScan->status] ?? $latestScan->status }}</strong></div>
                    <div class="col-6 col-md-3">الصور: <strong>{{ number_format((int) $latestScan->processed_images) }} / {{ number_format((int) $latestScan->total_images) }}</strong></div>
                    <div class="col-6 col-md-3">العتبتان: <strong dir="ltr">{{ $latestScan->auto_threshold }} / {{ $latestScan->review_threshold }}</strong></div>
                    <div class="col-6 col-md-3">مكرر مؤكد: <strong>{{ number_format((int) $latestScan->duplicate_count) }}</strong></div>
                    <div class="col-6 col-md-3">للمراجعة: <strong>{{ number_format((int) $latestScan->review_count) }}</strong></div>
                    <div class="col-6 col-md-3">نُقل للسلة: <strong>{{ number_format((int) $latestScan->trashed_count) }}</strong></div>
                </div>
            @else
                <p class="text-muted mb-0">لم يُشغَّل أي فحص بعد.</p>
            @endif
            <p class="text-muted small mt-2 mb-0">العتبتان تُنسخان على الفحص عند بدئه؛ تغييرهما هنا يسري على الفحص التالي لا على الفحص الجاري.</p>
            @if($pausedScans->isNotEmpty())
                <div class="alert alert-warning small mt-2 mb-0">
                    فحوص متوقفة تحمل عتباتها القديمة، واستئنافها يعمل بها لا بقيم هذه الشاشة:
                    @foreach($pausedScans as $paused)
                        <span class="badge bg-light-warning text-warning" dir="ltr">#{{ $paused->id }} ({{ $paused->auto_threshold }})</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">الحذف والسلة</div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.face-scan-settings.update') }}" id="face-deletion-form"
                  data-currently-on="{{ $rows['deletion_enabled']['value'] ? '1' : '0' }}">
                @csrf
                <input type="hidden" name="deletion_enabled" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="deletion_enabled" value="1" id="sw-face-deletion"
                           @checked((string) old('deletion_enabled', $rows['deletion_enabled']['value'] ? '1' : '0') === '1')>
                    <label class="form-check-label" for="sw-face-deletion">
                        نقل المطابقات المؤكدة تلقائياً إلى سلة فحص الوجوه (ويُفعّل أيضاً زر «تأكيد» في المراجعة اليدوية)
                    </label>
                </div>
                @unless($trashAvailable)
                    <div class="alert alert-danger small">جدول السلة غير موجود؛ لن يُنقل أي ملف حتى تُشغَّل الهجرات.</div>
                @endunless
                <div class="mb-3">
                    <label class="form-label" for="face-trash-days">{{ $rows['trash_retention_days']['label'] }}</label>
                    <input type="number" class="form-control" id="face-trash-days" name="trash_retention_days" dir="ltr"
                           min="{{ $rows['trash_retention_days']['min'] }}" max="{{ $rows['trash_retention_days']['max'] }}" step="1"
                           value="{{ $input('trash_retention_days') }}">
                    <div class="form-text">تسري على ما يُنقل للسلة بعد الحفظ؛ الملفات الموجودة تحتفظ بموعدها.</div>
                </div>
                <div class="alert alert-warning small">
                    النقل للسلة قابل للاسترجاع حتى انتهاء المدة، أما زر «إفراغ السلة» في صفحة السلة فيحذف الملفات <strong>نهائياً</strong> فوراً.
                    الصور على Google Drive أو التخزين الخارجي لا تُنقل.
                </div>
                <button type="submit" class="btn btn-primary">حفظ</button>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">عتبات المطابقة</div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.face-scan-settings.update') }}" id="face-threshold-form">
                @csrf
                <div class="row g-3">
                    @foreach(['auto_threshold', 'review_threshold'] as $key)
                        <div class="col-md-6">
                            <label class="form-label" for="face-{{ $key }}">{{ $rows[$key]['label'] }}</label>
                            <input type="number" class="form-control" id="face-{{ $key }}" name="{{ $key }}" dir="ltr"
                                   min="{{ $rows[$key]['min'] }}" max="{{ $rows[$key]['max'] }}" step="0.01"
                                   value="{{ $input($key) }}">
                        </div>
                    @endforeach
                </div>
                <div class="form-text mb-3">
                    المسافة الأقل تعني تشابهاً أكبر. ما دون عتبة المطابقة المؤكدة يُعدّ مكرراً ويُنقل للسلة إن كان النقل مُشغَّلاً،
                    وما بينها وبين عتبة المراجعة يُعرض للمراجعة اليدوية. قياسات الإنتاج: أطفال مختلفون وصلوا إلى 0.294، فالخفض تحت 0.40 يرفع خطر نقل صورة طفل آخر.
                </div>
                <button type="submit" class="btn btn-primary">حفظ</button>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <details>
                <summary class="fw-semibold">إعدادات متقدمة للمعالجة</summary>
                <form method="post" action="{{ route('admin.face-scan-settings.update') }}" class="mt-3">
                    @csrf
                    <div class="row g-3">
                        @foreach(['images_per_run', 'result_ttl_days', 'calibration_sample_size', 'min_score', 'min_face_width', 'dominance_ratio', 'max_side', 'budget_ms', 'timeout_seconds'] as $key)
                            <div class="col-md-4">
                                <label class="form-label" for="face-{{ $key }}">{{ $rows[$key]['label'] }}</label>
                                <input type="number" class="form-control" id="face-{{ $key }}" name="{{ $key }}" dir="ltr"
                                       min="{{ $rows[$key]['min'] }}" max="{{ $rows[$key]['max'] }}" step="{{ $step($key) }}"
                                       value="{{ $input($key) }}">
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text mb-3">تسري على دورة العمل التالية للطابور دون إعادة تشغيل العامل.</div>
                    <button type="submit" class="btn btn-primary">حفظ</button>
                </form>
            </details>
        </div>
    </div>
</div>
@endsection

@push('scriptsCode')
<script>
(function () {
    function ask(text, form) {
        if (window.Swal) {
            Swal.fire({ icon: 'warning', text: text, showCancelButton: true, confirmButtonText: 'نعم، احفظ', cancelButtonText: 'إلغاء' })
                .then(function (r) { if (r.isConfirmed) { form.dataset.confirmed = '1'; form.submit(); } });
        } else if (window.confirm(text)) {
            form.dataset.confirmed = '1';
            form.submit();
        }
    }

    var deletion = document.getElementById('face-deletion-form');
    deletion && deletion.addEventListener('submit', function (e) {
        var turningOn = document.getElementById('sw-face-deletion').checked && deletion.dataset.currentlyOn !== '1';
        if (turningOn && deletion.dataset.confirmed !== '1') {
            e.preventDefault();
            ask('سيُنقل كل تطابق مؤكد في الفحوص القادمة إلى السلة تلقائياً. متابعة؟', deletion);
        }
    });

    var thresholds = document.getElementById('face-threshold-form');
    thresholds && thresholds.addEventListener('submit', function (e) {
        var auto = parseFloat(document.getElementById('face-auto_threshold').value);
        if (auto < 0.40 && thresholds.dataset.confirmed !== '1') {
            e.preventDefault();
            ask('عتبة أقل من 0.40 تزيد احتمال اعتبار طفلين مختلفين صورة مكررة. متابعة؟', thresholds);
        }
    });
})();
</script>
@endpush
