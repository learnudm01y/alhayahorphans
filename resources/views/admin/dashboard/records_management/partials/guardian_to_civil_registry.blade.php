{{-- زر بيانات المعيل إلى السجل المدني: يوجّه للنموذج فقط، فلا يكتب في السجل المدني من هنا --}}
@php
    // تُفحص الهوية هنا لا في الجافاسكربت: لا زرٌ يعيد طلباً يرفضه المتحكم
    $registryIdentity = trim((string) ($personIdentity ?? ''));
@endphp
@if(preg_match('/^\d{1,20}$/', $registryIdentity))
    @can('إضافة مواطن')
        @if(!empty($dropdownItem))
            <li class="{{ trim($liExtraClass ?? '') }}">
                <a href="{{ route('admin.records-management.guardian-to-civil-registry', $recordId ?? 0) }}"
                   class="dropdown-item"
                   title="يفتح نموذج السجل المدني معبّأًا ببيانات المعيل، ويكتب بعد مراجعتك">
                    <i class="bi bi-building-check me-2"></i>بيانات المعيل إلى السجل المدني
                </a>
            </li>
        @else
            <a href="{{ route('admin.records-management.guardian-to-civil-registry', $recordId ?? 0) }}"
               class="btn btn-sm btn-outline-primary" style="white-space: nowrap;"
               title="يفتح نموذج السجل المدني معبّأًا ببيانات المعيل، ويكتب بعد مراجعتك">
                <i class="bi bi-building-check"></i> بيانات المعيل إلى السجل المدني
            </a>
        @endif
    @endcan
@endif
