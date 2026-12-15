// يناديها Yajra من خيار createdRow. الاسم لا يمرّر خامًا إلا كنص يبدأ بـ function
// (Yajra\DataTables\Utilities\Helper::isJavascript)، لذلك تُكتب دالة مجهولة في كل جدول.
window.deceasedRowMarker = function (row) {
    if (row && row.querySelector && row.querySelector('.deceased-id')) {
        row.classList.add('is-deceased');
    }
};

// نفس قواعد App\Support\DeceasedIdentityIndex::normalize، بالعربية-side فقط:
// الأرقام العربية والفارسية إلى لاتينية ثم حذف كل غير رقم. تُستخدم للمطابقة بصفاتي
// الخريطة التي يرسلها الخادم (مفاتيحها مطبّعة)، لا للنص المخزّن.
window.deceasedNormalize = function (identity) {
    const digits = String(identity ?? '')
        .replace(/[٠-٩]/g, function (digit) { return digit.charCodeAt(0) - 0x0660; })
        .replace(/[۰-۹]/g, function (digit) { return digit.charCodeAt(0) - 0x06F0; })
        .replace(/\D/g, '');

    // نفس حدّ App\Support\DeceasedIdentityIndex::normalize (٣ أرقام فأكثر)
    return digits.length >= 3 ? digits : '';
};

// بوابة الراعي والتسجيل العام: الحقول تحمل data-deceased-check والحاوية data-deceased-card.
// الخريطة من الخادم لصفحة الراعي نفسها فقط، فلا تُكشف هويات خارج سجلّ المستخدم.
window.deceasedLiveMark = function (input) {
    const card = input.closest('[data-deceased-card]');
    if (!card) {
        return;
    }
    const labels = window.DECEASED_LABELS || {};
    const key = window.deceasedNormalize(input.value);
    const label = key && labels[key] ? labels[key] : '';

    card.classList.toggle('is-deceased', label !== '');

    const badge = card.querySelector('[data-deceased-badge]');
    if (badge) {
        badge.textContent = label;
        badge.hidden = label === '';
    }
};

document.addEventListener('input', function (event) {
    const input = event.target;
    if (input && input.matches && input.matches('[data-deceased-check]')) {
        window.deceasedLiveMark(input);
    }
});
