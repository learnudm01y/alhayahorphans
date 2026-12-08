<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$lines = [
    'raw-day-one' => '[2026-12-06 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}',
    'raw-day-two' => '[2026-12-07 19:44:59] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-ZZZ999","status":500}',
    'iso-zulu-one' => 'انتهى الرمز في 2026-12-07T03:10:01Z',
    'iso-zulu-two' => 'انتهى الرمز في 2026-12-08T04:11:59Z',
    'iso-offset' => 'انتهى الرمز في 2026-12-07T03:10:01+03:00',
    'bare-time-one' => 'أُغلقت الجلسة 03:10:01 تمهيدًا',
    'bare-time-two' => 'أُغلقت الجلسة 04:11:59 تمهيدًا',
    'mid-json-a' => 'خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا',
    'mid-json-b' => 'خطأ في الإرسال {"code":422} انتهت حصة المستفيد',
    'blade-a' => 'تعذر عرض dashboard.blade.php',
    'blade-b' => 'تعذر عرض payment.blade.php',
    'upload-a' => 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg',
    'upload-b' => 'مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg',
    'win-path' => '💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل',
    'linux-path' => '💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل',
    'url-a' => 'timeout http://api1.example.com/v1',
    'url-b' => 'refused http://api2.example.com/v1',
    'cron-old' => 'فشل cron nightly 2026-12-07 03:00:01 تعطلت المهمة',
    'cap-spaced' => str_repeat('خطأ معروف ', 60),
    'cap-solid' => str_repeat('خ', 200),
];

foreach ($lines as $name => $line) {
    $n = ES::normalize($line);
    $again = ES::normalize($n);
    echo str_pad($name, 14).ES::code($n).' len='.mb_strlen($n)
        .($again === $n ? ' idem ' : ' NOT-IDEM('.$again.') ')
        .json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
}
