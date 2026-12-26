@extends('admin.dashboard.toolbars.index')

@section('content')
<div class="container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1">تفاصيل الرسالة الجماعية #{{ $log->id }}</h4>
            <div class="text-muted small">
                {{ $log->type === 'excel' ? 'Excel' : 'جماعي' }}
                · {{ optional($log->created_at)->format('Y-m-d H:i') }}
                · {{ $log->sender }}
            </div>
        </div>
        <a href="{{ route('admin.sms.logs') }}" class="btn btn-outline-secondary btn-sm">العودة إلى السجل</a>
    </div>

    <div class="alert alert-info" role="status">
        الحالة المعروضة تخص طلب الإرسال الجماعي كاملًا، ولا تمثل تأكيد تسليم مستقلًا لكل رقم.
        @if($log->status === 'sent' || $log->status === 'accepted')
            <strong>نتيجة المزوّد: مقبول</strong>
        @elseif($log->status === 'failed')
            <strong>نتيجة المزوّد: فشل</strong>
        @else
            <strong>نتيجة المزوّد: {{ $log->status }}</strong>
        @endif
        @if($log->accepted !== null || $log->rejected !== null)
            <span> (مقبول: {{ $log->accepted ?? '—' }}، مرفوض: {{ $log->rejected ?? '—' }})</span>
        @endif
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead>
                <tr>
                    <th>#</th>
                    <th>رقم الجوال</th>
                    <th>نص الرسالة لهذا المستلم</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recipients as $recipient)
                    <tr>
                        <td>{{ $recipients->firstItem() + $loop->index }}</td>
                        <td dir="ltr">{{ $recipient->mobile }}</td>
                        <td style="white-space:pre-wrap; min-width:280px">{{ $recipient->message }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted">لا توجد تفاصيل مستلمين لهذا السجل</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="d-flex justify-content-center mt-3">
            {{ $recipients->links('components.simple-pagination') }}
        </div>
    </div>
</div>
@endsection