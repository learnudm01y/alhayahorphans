{{-- زر إضافة شخص إلى قائمة الوفيات: يمرّ بنفس مسار الإضافة الفردية (DeathsController::store) --}}
@php
    // تُفحص الهوية هنا لا في الجافاسكربت، فلا زرٌ يعيد طلباً يُرفض في التحقّق
    $deathsIdentity = trim((string) ($personIdentity ?? ''));
    $deathsName = trim((string) ($personName ?? ''));
@endphp
@if(preg_match('/^\d{1,20}$/', $deathsIdentity))
    @canany(['عرض قسم إدارة السجل المدني', 'إضافة مواطن'])
        @if(!empty($dropdownItem))
            <li class="{{ trim($liExtraClass ?? '') }}">
                <button type="button" class="dropdown-item add-to-deaths-btn text-danger"
                        data-identity="{{ $deathsIdentity }}"
                        data-name="{{ $deathsName }}">
                    <i class="bi bi-plus-circle me-2"></i>إضافة إلى قائمة الوفيات
                </button>
            </li>
        @else
            <button type="button" class="btn btn-sm btn-outline-danger add-to-deaths-btn"
                    data-identity="{{ $deathsIdentity }}"
                    data-name="{{ $deathsName }}">
                <i class="bi bi-plus-circle"></i> إضافة إلى قائمة الوفيات
            </button>
        @endif
    @endcanany
@endif
