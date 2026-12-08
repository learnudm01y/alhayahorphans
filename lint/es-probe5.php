<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$pairs = [
    'iso-8601' => ['انتهى الرمز في 2026-12-07T03:10:01Z', 'انتهى الرمز في 2026-12-08T04:11:59Z'],
    'iso-same-day' => ['رمز JWT منتهي 2026-12-07T03:10:01Z', 'رمز JWT منتهي 2026-12-07T03:10:02Z'],
    'iso-space' => ['فشل النسخ 2026-12-07 03:00:01 nightly', 'فشل النسخ 2026-12-08 04:11:59 nightly'],
    'mid-json' => ['خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا', 'خطأ في الإرسال {"code":422} انتهت حصة المستفيد'],
    'blade-names' => ['تعذر عرض dashboard.blade.php', 'تعذر عرض payment.blade.php'],
    'blade-full-path' => ['تعذر عرض /var/www/html/alhayahorphans/resources/views/dashboard.blade.php', 'تعذر عرض /var/www/html/alhayahorphans/resources/views/payment.blade.php'],
    'upload-names' => ['مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg عن /var/www/html/alhayahorphans/storage/app/tmp', 'مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg عن /var/www/html/alhayahorphans/storage/app/tmp'],
    'url-endpoints' => ['timeout http://api1.example.com/v1', 'refused http://api2.example.com/v1'],
    'truncated-tail' => ['⛔ فشل الرفع {"blob":"'.str_repeat('ك', 60), '⛔ فشل الرفع'],
    'complete-tail' => ['⛔ رفض {"reference":"R-A1","status":422}', '⛔ رفض {"reference":"R-B2","status":500}'],
    'unquoted' => ['فشل في المرحلة {step}: تعذر الاتصال بالخادم', 'فشل في المرحلة {step}: الترخيص منتهي الصلاحية'],
    'uuid' => ['فشل رفع 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d هنا', 'فشل رفع 1111aaaa-bbbb-cccc-dddd-eeeeffff0000 هنا'],
    'markers' => ['⚠️ تحذير بلا معنى', '⚠ تحذير بلا معنى'],
    'win-path-order' => ['عطل في E:\\laragon\\www\\x\\a.php:12', ''],
];

foreach ($pairs as $name => $lines) {
    $outs = [];
    foreach (array_filter($lines, fn ($l) => $l !== '') as $line) {
        $n = ES::normalize($line);
        $again = ES::normalize($n);
        $outs[] = ES::code($n).' '.json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            .($again === $n ? '' : '  NOT-IDEMPOTENT('.ES::code($again).')');
    }
    $codes = array_map(fn ($o) => explode(' ', $o)[0], $outs);
    $same = count(array_unique($codes)) === 1;
    echo str_pad($name, 16).($same ? 'SAME ' : 'DIFF ').implode('  |  ', $outs)."\n";
}

$cap = ES::normalize(str_repeat('خطأ معروف ', 60));
echo "\ncap len=".mb_strlen($cap).' idempotent='.(ES::normalize($cap) === $cap ? 'yes' : 'NO')."\n";
