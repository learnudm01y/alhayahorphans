<?php
// Cross-check the literal codes claimed in task-2-fix3-report.md §3.
require __DIR__.'/../vendor/autoload.php';

use App\Support\PortalDiagnostics\ErrorSignature as E;

$claimed = [
    'raw-day-one' => ['[2026-12-06 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'E-0B13'],
    'raw-day-two' => ['[2026-12-07 19:44:59] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-ZZZ999","status":500}', 'E-0B13'],
    'iso-zulu-one' => ['انتهى الرمز في 2026-12-07T03:10:01Z', 'E-AA83'],
    'iso-zulu-two' => ['انتهى الرمز في 2026-12-08T04:11:59Z', 'E-AA83'],
    'iso-offset' => ['انتهى الرمز في 2026-12-07T03:10:01+03:00', 'E-AA83'],
    'bare-time-one' => ['أُغلقت الجلسة 03:10:01 تمهيدًا', 'E-C11A'],
    'mid-json-a' => ['خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا', 'E-30EB'],
    'mid-json-b' => ['خطأ في الإرسال {"code":422} انتهت حصة المستفيد', 'E-B1D3'],
    'blade-a' => ['تعذر عرض dashboard.blade.php', 'E-917C'],
    'blade-b' => ['تعذر عرض payment.blade.php', 'E-6DD4'],
    'upload-a' => ['مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg', 'E-5FB4'],
    'upload-b' => ['مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg', 'E-5FB4'],
    'win-path' => ['💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل', 'E-8B90'],
    'linux-path' => ['💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل', 'E-6888'],
    'url-a' => ['timeout http://api1.example.com/v1', 'E-0B31'],
    'url-b' => ['refused http://api2.example.com/v1', 'E-D86F'],
    'cron-old' => ['فشل cron nightly 2026-12-07 03:00:01 تعطلت المهمة', 'E-6896'],
];
$bad = 0;
foreach ($claimed as $k => [$input, $want]) {
    $got = E::code(E::normalize($input));
    $ok = $got === $want;
    if (!$ok) $bad++;
    printf("%-14s claimed=%s measured=%s %s\n", $k, $want, $got, $ok ? 'OK' : 'MISMATCH');
}
echo "mismatches: $bad / ".count($claimed)."\n";
echo 'spaced len claim (159): '.mb_strlen(E::normalize(str_repeat('خطأ معروف ', 60)))."\n";
echo 'solid len claim (160): '.mb_strlen(E::normalize(str_repeat('خ', 200)))."\n";
echo 'crc32 seed claim E-04D6: '.E::code('seed-2718108')."\n";
