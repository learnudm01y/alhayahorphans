<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$pairs = [
    'upload-names' => [
        'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg عن /var/www/html/alhayahorphans/storage/app/tmp',
        'مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg عن /var/www/html/alhayahorphans/storage/app/tmp',
    ],
    'cron-dates' => [
        'فشل cron nightly 2026-12-07 03:00:01 تعطلت المهمة',
        'فشل cron nightly 2026-12-08 04:11:59 تعطلت المهمة',
    ],
    'markers' => ['⚠️ تحذير بلا معنى', '⚠ تحذير بلا معنى', 'ℹ️ معلومات إضافية', 'ℹ معلومات إضافية'],
    'merge-guard' => ['فشل الرفع uid=3f2a1b8c9d4e5f6a', 'فشل التسجيل uid=3f2a1b8c9d4e5f6a'],
    'relative-path' => ['app/SupportPortalDiagnosticsFoo.php(123): ->method()', 'app/OtherThing.php(9): ->method()'],
];

foreach ($pairs as $name => $lines) {
    echo "== $name\n";
    foreach ($lines as $line) {
        $n = ES::normalize($line);
        printf("   %s  %s%s\n", ES::code($n), json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            strpos($n, "\u{FE0F}") === false ? '' : '  VS16-LEFT');
    }
}
