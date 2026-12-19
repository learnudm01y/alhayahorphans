{{--
    شبكة أمان لأصول البوابة الحرجة. صفحة التسجيل العام تطلب حزمة الثيمات
    plugins.bundle.js (3.6MB) وفيها jQuery وBootstrap، وSweetAlert2 من jsdelivr.
    على شبكات الجوال المتقطّعة لا يكتمل التنزيل أحيانًا (≈1.4% من الزيارات في لوغ
    الإنتاج، وHTTP 499 في nginx)، فيسقط المستمع باسم «ReferenceError: $ is not defined»
    ويضيع تتبع التبويبات ورسائل الفشل معًا.

    document.write هنا عمدًا: النص يُقرأ أثناء تحليل الصفحة فيُنفَّذ البديل قبل أي
    وسم سكربت بعده، بخلاف appendChild الذي يصل متأخرًا. ولا يُطلب أي ملف ما دامت
    الحِزمة الأصلية قد وصلت، فالتكلفة صفر على الزيارات السليمة.
--}}
@php
    $portalVendorFallbacks = [
        'jQuery' => asset('js/vendor/jquery-3.7.1.min.js'),
        'bootstrap' => asset('js/vendor/bootstrap.bundle-5.3.3.min.js'),
        'Swal' => asset('js/vendor/sweetalert2.all.min.js'),
        'Cropper' => asset('js/cropper.min.js'),
    ];
@endphp
<script>
    (function () {
        var fallbacks = @json($portalVendorFallbacks);
        for (var name in fallbacks) {
            if (Object.prototype.hasOwnProperty.call(fallbacks, name) && typeof window[name] === 'undefined') {
                document.write('<scr' + 'ipt src="' + fallbacks[name] + '"></scr' + 'ipt>');
            }
        }
    })();
</script>
