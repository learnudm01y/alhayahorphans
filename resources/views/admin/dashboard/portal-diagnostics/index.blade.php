@extends('admin.dashboard.toolbars.index')

@section('content')
@php($query = array_diff_key(request()->query(), array_flip(['fresh'])))

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-6">
        <h1 class="h3 fw-bold"><i class="fas fa-stethoscope me-2 text-primary"></i>تشخيص أخطاء البوابة</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.portal-diagnostics.export', $query) }}" class="btn btn-light">
                <i class="fas fa-file-excel me-2"></i>تصدير XLSX
            </a>
            <a href="{{ route('admin.portal-diagnostics.index', $query + ['fresh' => 1]) }}" class="btn btn-light">
                <i class="fas fa-rotate me-2"></i>تحديث
            </a>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-light"><i class="fas fa-arrow-right me-2"></i>رجوع</a>
        </div>
    </div>

    <ul class="nav nav-tabs nav-line-tabs mb-4">
        @foreach(['all' => 'الكل'] + $families as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filters['source'] === $key ? 'active' : '' }}"
                   href="{{ route('admin.portal-diagnostics.index', $query + ['source' => $key]) }}">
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
        <div class="col-md-2">
            <label class="form-label">من</label>
            <input type="datetime-local" name="from" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['from'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">إلى</label>
            <input type="datetime-local" name="to" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['to'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">الخطورة</label>
            <select name="severity" class="form-select">
                <option value="all">الكل</option>
                @foreach(\App\Support\PortalDiagnostics\ErrorCatalog::SEVERITIES as $severity)
                    <option value="{{ $severity }}" @selected($filters['severity'] === $severity)>{{ $severity }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">بحث برمز / هوية / رقم ملف / اسم</label>
            <input type="search" name="q" class="form-control" value="{{ $filters['q'] }}">
        </div>
        <div class="col-md-1 d-flex gap-2 align-items-center">
            <label class="form-check m-0">
                <input type="checkbox" class="form-check-input" name="noise" value="1" @checked($filters['noise'])>
                <span class="form-check-label">الضجيج</span>
            </label>
        </div>
        <div class="col-md-2">
            <label class="form-check">
                <input type="checkbox" class="form-check-input" name="unknown_only" value="1" @checked($filters['unknown_only'])>
                <span class="form-check-label">الهوية غير معروفة فقط</span>
            </label>
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>تصفية</button>
        </div>
    </form>

    @if($report['truncated'])
        <div class="alert alert-warning">اقتُطعت النتائج عند {{ \App\Services\PortalDiagnosticsService::ROW_LIMIT }} صفًا — ضيّق النافذة أو العائلة.</div>
    @endif
    @foreach($report['notices'] as $notice)
        <div class="alert alert-secondary py-2">{{ $notice['text'] }}</div>
    @endforeach

    <div class="card">
        <div class="table-responsive">
            <table class="table table-row-bordered align-middle">
                <thead>
                <tr>
                    <th>الوقت</th><th>رمز الحادثة</th><th>رمز الخطأ</th><th>الخطأ</th>
                    <th>الاسم</th><th>الهوية</th><th>رقم الملف</th><th>الحالة</th><th>المضيف</th><th>العدد</th><th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($report['rows'] as $row)
                    <tr class="{{ $row['severity'] === 'حرج' ? 'table-danger' : ($row['severity'] === 'ضجيج' ? 'text-muted' : '') }}">
                        <td class="text-nowrap">{{ $row['when'] }}</td>
                        <td><code>{{ $row['incident'] ?: '—' }}</code></td>
                        <td><code>{{ $row['code'] }}</code></td>
                        <td>
                            {{ $row['title'] }}
                            <div class="fs-7 text-muted">{{ $row['detail'] }}</div>
                            <details class="mt-1">
                                <summary class="fs-7 text-primary">التفصيل (سطر اللوغ الخام)</summary>
                                <pre class="fs-7 text-muted mb-0 mt-1" style="white-space:pre-wrap;max-height:200px;overflow:auto">{{ $row['raw'] }}{{ $row['extra'] !== '' ? "\n".$row['extra'] : '' }}</pre>
                                @if($row['page'] !== '')
                                    <div class="fs-7 text-muted">{{ $row['page'] }} @if($row['upload_uid'] !== '')· {{ $row['upload_uid'] }} @endif</div>
                                @endif
                            </details>
                        </td>
                        <td>{{ $row['name'] ?: '—' }}</td>
                        <td>{{ $row['identity'] ?: '—' }}</td>
                        <td>{{ $row['file_no'] ?: '—' }}</td>
                        <td>{{ $row['status'] ?: '—' }}</td>
                        <td>{{ $row['host'] ?: '—' }}</td>
                        <td><span class="badge badge-light">{{ $row['count'] }}</span></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-light" onclick="navigator.clipboard.writeText('{{ $row['code'] }}{{ $row['incident'] ? ' '.$row['incident'] : '' }}')">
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
                @empty
                    <tr>
                        <td colspan="11" class="text-center py-6">
                            لا أخطاء في النافذة المختارة.
                            <div class="fs-7 text-muted mt-2">
                                قُرئت {{ number_format($report['bytes'] / 1024, 0) }} KiB من ذيل اللوغات.
                                وسّع النافذة من/إلى أو أطفئ «الهوية غير معروفة فقط» لعرض المزيد.
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
