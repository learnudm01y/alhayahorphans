@extends('admin.dashboard.toolbars.index')

@section('content')
@php($query = array_diff_key(request()->query(), array_flip(['fresh', 'view'])))
@php($technical = request()->query('view') === 'tech')
@php($actorBadge = ['المستخدم' => 'warning', 'موظف الجمعية' => 'info', 'المبرمج' => 'danger', 'لا يحتاج إجراء' => 'secondary'])
@php($statusLabels = ['حرج' => 'يوقف العمل عند مستخدمين حقيقيين', 'يمنع المستخدم' => 'مستخدم واحد لا يستطيع الإكمال', 'تنبيه أعمال' => 'لا يمنع الاستخدام لكنه يحتاج متابعة', 'ضجيج' => 'طبيعي ولا يحتاج إجراء'])

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-6 flex-wrap gap-2">
        <h1 class="h3 fw-bold mb-0"><i class="fas fa-stethoscope me-2 text-primary"></i>تشخيص أخطاء البوابة</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.portal-diagnostics.index', $query + ['view' => $technical ? 'simple' : 'tech']) }}"
               class="btn btn-light">
                <i class="fas {{ $technical ? 'fa-font' : 'fa-code' }} me-2"></i>
                {{ $technical ? 'عرض مبسّط' : 'عرض تقني' }}
            </a>
            <a href="{{ route('admin.portal-diagnostics.export', $query) }}" class="btn btn-light">
                <i class="fas fa-file-excel me-2"></i>تصدير XLSX
            </a>
            <a href="{{ route('admin.portal-diagnostics.index', $query + ['fresh' => 1, 'view' => $technical ? 'tech' : 'simple']) }}" class="btn btn-light">
                <i class="fas fa-rotate me-2"></i>تحديث
            </a>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-light"><i class="fas fa-arrow-right me-2"></i>رجوع</a>
        </div>
    </div>

    @if (!$technical)
        <div class="alert alert-light-primary d-flex flex-wrap gap-3 align-items-center py-2 fs-7">
            <span class="fw-bold">كيف تقرأ الجدول:</span>
            @foreach($statusLabels as $severity => $meaning)
                <span><span class="badge badge-light">{{ $severity }}</span> {{ $meaning }}</span>
            @endforeach
            <span class="w-100 text-muted">
                عمود «مَن يتصرّف» يخبرك إن كانت المسألة عندك أو عند المبرمج. عند الشكوى انسخ «رمز الحادثة» وأرسله فقط.
            </span>
        </div>
    @endif

    <ul class="nav nav-tabs nav-line-tabs mb-4">
        @foreach(['all' => 'الكل'] + $families as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filters['source'] === $key ? 'active' : '' }}"
                   href="{{ route('admin.portal-diagnostics.index', $query + ['source' => $key, 'view' => $technical ? 'tech' : 'simple']) }}">
                    {{ $label }}
                    @if($filters['source'] === 'all')
                        <span class="badge badge-light">{{ $key === 'all' ? $report['counts']['total'] : ($report['counts']['family'][$key] ?? 0) }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>

    <form method="get" class="row g-2 align-items-end mb-4">
        <input type="hidden" name="source" value="{{ $filters['source'] }}">
        <input type="hidden" name="view" value="{{ $technical ? 'tech' : 'simple' }}">
        <div class="col-md-2">
            <label class="form-label">من</label>
            <input type="datetime-local" name="from" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['from'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">إلى</label>
            <input type="datetime-local" name="to" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['to'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">درجة الخطورة</label>
            <select name="severity" class="form-select">
                <option value="all">الكل</option>
                @foreach(\App\Support\PortalDiagnostics\ErrorCatalog::SEVERITIES as $severity)
                    <option value="{{ $severity }}" @selected($filters['severity'] === $severity)>{{ $severity }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">بحث</label>
            <input type="search" name="q" class="form-control" value="{{ $filters['q'] }}"
                   placeholder="رقم هوية، رقم ملف، اسم، أو رمز حادثة">
        </div>
        <div class="col-md-1 d-flex gap-2 align-items-center">
            <label class="form-check m-0">
                <input type="checkbox" class="form-check-input" name="noise" value="1" @checked($filters['noise'])>
                <span class="form-check-label">أخطاء طبيعية</span>
            </label>
        </div>
        <div class="col-md-2">
            <label class="form-check">
                <input type="checkbox" class="form-check-input" name="unknown_only" value="1" @checked($filters['unknown_only'])>
                <span class="form-check-label">من لم تُعرف هويته فقط</span>
            </label>
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>تصفية</button>
        </div>
    </form>

    @if($report['truncated'])
        <div class="alert alert-warning">القراءة مقتطعة: عُرضت أحدث السطور فقط. ضيّق النافذة الزمنية (من/إلى) أو اختر عائلة واحدة لرؤية الأقدم.</div>
    @endif
    @foreach($report['notices'] as $notice)
        <div class="alert alert-secondary py-2">{{ $notice['text'] }}</div>
    @endforeach

    @if(empty($report['rows']))
        <div class="card">
            <div class="card-body text-center py-6">
                لا أخطاء في النافذة المختارة.
                <div class="fs-7 text-muted mt-2">
                    قُرئت {{ number_format($report['bytes'] / 1024, 0) }} KiB من ذيل اللوغات.
                    وسّع النافذة من/إلى أو أطفئ «من لم تُعرف هويته فقط» لعرض المزيد.
                </div>
            </div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-row-bordered align-middle">
                    <thead>
                    <tr>
                        <th>الوقت</th>
                        <th>ماذا حدث</th>
                        <th>مَن يتصرّف</th>
                        <th>ما الخطوة الآن؟</th>
                        <th>المستخدم المتأثر</th>
                        <th>رمز الحادثة</th>
                        <th class="{{ $technical ? '' : 'd-none' }}">رمز الخطأ</th>
                        <th class="{{ $technical ? '' : 'd-none' }}">أين حدث</th>
                        <th>التكرار</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($report['rows'] as $row)
                        <tr class="{{ $row['severity'] === 'حرج' ? 'table-danger' : ($row['severity'] === 'ضجيج' ? 'text-muted' : '') }}">
                            <td class="text-nowrap">{{ $row['when'] }}</td>
                            <td style="min-width:230px">
                                <span class="fw-bold">{{ $row['title'] }}</span>
                                @if($technical)
                                    <div class="fs-7 text-muted">{{ $row['detail'] }}</div>
                                @endif
                                @if($technical && $row['known'])
                                    <details class="mt-1">
                                        <summary class="fs-7 text-primary">التفصيل</summary>
                                        <div class="fs-7 mt-1"><span class="fw-bold">السبب التقني: </span>{{ $row['cause'] }}</div>
                                        <div class="fs-7"><span class="fw-bold">إجراء المبرمج: </span>{{ $row['action'] }}</div>
                                        <pre class="fs-7 text-muted mb-0 mt-1" style="white-space:pre-wrap;max-height:200px;overflow:auto">{{ $row['raw'] }}{{ $row['extra'] !== '' ? "\n".$row['extra'] : '' }}</pre>
                                        @if($row['page'] !== '')
                                            <div class="fs-7 text-muted">{{ $row['page'] }} @if($row['upload_uid'] !== '')· {{ $row['upload_uid'] }} @endif</div>
                                        @endif
                                    </details>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <span class="badge badge-light-{{ $actorBadge[$row['who']] ?? 'secondary' }}">{{ $row['who'] }}</span>
                            </td>
                            <td style="min-width:240px">
                                {{ $row['now'] }}
                                @if($technical)
                                    <div class="fs-7 text-muted mt-1">{{ $row['action'] }}</div>
                                @endif
                            </td>
                            <td>
                                <div>{{ $row['name'] ?: '—' }}</div>
                                <div class="fs-7 text-muted">هوية: {{ $row['identity'] ?: '—' }}</div>
                                <div class="fs-7 text-muted">ملف: {{ $row['file_no'] ?: '—' }}</div>
                            </td>
                            <td><code>{{ $row['incident'] ?: '—' }}</code></td>
                            <td class="{{ $technical ? '' : 'd-none' }}"><code>{{ $row['code'] }}</code></td>
                            <td class="{{ $technical ? '' : 'd-none' }}">
                                <div>{{ $row['host'] ?: '—' }}</div>
                                <div class="fs-7 text-muted">HTTP: {{ $row['status'] ?: '—' }}</div>
                            </td>
                            <td><span class="badge badge-light">{{ $row['count'] }}</span></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-light" title="نسخ رمز الحادثة للمبرمج"
                                        onclick="navigator.clipboard.writeText('{{ $row['code'] }}{{ $row['incident'] ? ' '.$row['incident'] : '' }}')">
                                    <i class="fas fa-copy"></i>
                                </button>
                                @if($row['data_id'])
                                    <a class="btn btn-sm btn-light" title="سجل المكفول" target="_blank"
                                       href="{{ route('admin.records.management.show', ['id' => $row['data_id']]) }}">
                                        <i class="fas fa-folder-open"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
