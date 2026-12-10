{{-- ما يراه المستخدم عند أي خلل: رسالة عربية فقط، والنص التقني يُستبدل برسالة عامة. --}}
{{-- ملف مستقل لأن صفحة التحديث في لوحة المستخدم تحتاجه بدون بقية سكربتات التسجيل العام. --}}
<script>
    window.portalSafeMessage = function(error, fallback) {
        const raw = error && error.message !== undefined ? error.message : error;
        const text = String(raw === undefined || raw === null ? '' : raw).trim();
        const technical = /SQLSTATE|Stack trace|Exception|Undefined|https?:\/\/|\.php|\.js|[#{}<>]|\bat\s+\w/i;

        if (text !== '' && /[\u0600-\u06FF]/.test(text) && !technical.test(text)) {
            return text;
        }

        return fallback || 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى.';
    };
</script>
