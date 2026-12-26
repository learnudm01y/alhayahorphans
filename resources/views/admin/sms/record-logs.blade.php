@extends('admin.dashboard.toolbars.index')

@section('content')
<div class="container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1">سجل الرسائل المرسلة</h4>
            <div class="text-muted small">{{ $record->data_first_name }} {{ $record->data_family_name }} · رقم الملف {{ $record->file_id_number }}</div>
        </div>
        <a href="{{ route('admin.records.management.show', $record->id) }}" class="btn btn-outline-secondary btn-sm">العودة إلى السجل</a>
    </div>

    <div class="mb-4">
        <span class="fw-semibold">أرقام الجوال في السجل:</span>
        @forelse($phoneNumbers as $phone)
            <span class="badge bg-light text-dark border mx-1" dir="ltr">{{ $phone }}</span>
        @empty
            <span class="text-muted">لا توجد أرقام جوال مسجلة.</span>
        @endforelse
    </div>

    <h5 class="mb-3">الرسائل الفردية</h5>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-hover align-middle">
            <thead>
                <tr>
                    <th>الوقت</th>
                    <th>رقم الجوال</th>
                    <th>المرسل</th>
                    <th>نص الرسالة</th>
                    <th>نتيجة الإرسال</th>
                </tr>
            </thead>
            <tbody>
                @forelse($singleLogs as $log)
                    <tr>
                        <td>{{ optional($log->created_at)->format('Y-m-d H:i') }}</td>
                        <td dir="ltr">{{ $log->mobile }}</td>
                        <td>{{ $log->sender }}</td>
                        <td style="white-space:pre-wrap; min-width:260px">{{ $log->message }}</td>
                        <td>
                            @if($log->status === 'sent' || $log->status === 'accepted')
                                <span class="badge bg-success">مقبول</span>
                            @elseif($log->status === 'failed')
                                <span class="badge bg-danger">فشل</span>
                            @else
                                <span class="badge bg-secondary">{{ $log->status }}</span>
                            @endif
                            @if($log->error)<div class="small text-danger">{{ $log->error }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted">لا توجد رسائل فردية مطابقة</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="d-flex justify-content-center">{{ $singleLogs->links('components.simple-pagination') }}</div>
    </div>

    <h5 class="mb-3">تفاصيل الرسائل الجماعية</h5>
    <div class="alert alert-info py-2" role="status">
        حالة الإرسال هنا هي نتيجة المزوّد للدفعة كاملة، وليست تأكيد تسليم مستقلًا لهذا الرقم.
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead>
                <tr>
                    <th>الوقت</th>
                    <th>رقم الجوال</th>
                    <th>النوع</th>
                    <th>المرسل</th>
                    <th>نص الرسالة لهذا المستلم</th>
                    <th>نتيجة الدفعة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recipientDetails as $detail)
                    <tr>
                        <td>{{ optional($detail->created_at)->format('Y-m-d H:i') }}</td>
                        <td dir="ltr">{{ $detail->mobile }}</td>
                        <td>{{ $detail->smsLog?->type === 'excel' ? 'Excel' : 'جماعي' }}</td>
                        <td>{{ $detail->smsLog?->sender ?? '—' }}</td>
                        <td style="white-space:pre-wrap; min-width:260px">{{ $detail->message }}</td>
                        <td>
                            @if($detail->smsLog?->status === 'sent' || $detail->smsLog?->status === 'accepted')
                                <span class="badge bg-success">مقبول</span>
                            @elseif($detail->smsLog?->status === 'failed')
                                <span class="badge bg-danger">فشل</span>
                            @else
                                <span class="badge bg-secondary">{{ $detail->smsLog?->status ?? '—' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">لا توجد تفاصيل جماعية مطابقة</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="d-flex justify-content-center">{{ $recipientDetails->links('components.simple-pagination') }}</div>
    </div>
</div>
@endsection