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
{{--
    رسالة الفشل يجب أن تصل حتى إذا لم تُحمَّل SweetAlert2: حزمة الثيمات المحلية 3.6MB
    ووسوم الـCDN لا تكتمل دائمًا على شبكات الجوال المتقطّعة، وكان غياب Swal يجعل سطر
    عرض الخطأ نفسه يرمي ReferenceError فلا يعرف المستخدم أن عملية الرفع فشلت.
--}}
<script>
    window.portalAlert = function(options) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            return Swal.fire(options || {});
        }

        const opts = options || {};
        let box = document.getElementById('portal-alert-fallback');
        if (!box) {
            box = document.createElement('div');
            box.id = 'portal-alert-fallback';
            box.setAttribute('role', 'alert');
            box.dir = 'rtl';
            box.style.cssText = 'position:fixed;right:16px;left:16px;bottom:16px;z-index:99999;background:#fff;'
                + 'border:2px solid #d63638;border-radius:10px;padding:14px 16px;box-shadow:0 6px 24px rgba(0,0,0,.25);text-align:right;';
            document.body.appendChild(box);
        }

        const title = document.createElement('strong');
        title.textContent = opts.title || 'تنبيه';

        const body = document.createElement('div');
        let message = opts.text;
        if (typeof message !== 'string' || message === '') {
            message = typeof opts.html === 'string' ? opts.html.replace(/<[^>]*>/g, ' ') : '';
        }
        body.textContent = message || 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى.';

        while (box.firstChild) box.removeChild(box.firstChild);
        box.appendChild(title);
        box.appendChild(body);
        setTimeout(function() { if (box.parentNode) box.parentNode.removeChild(box); }, 9000);

        return Promise.resolve({ isConfirmed: false });
    };
</script>
