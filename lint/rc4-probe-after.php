<?php
// rc4 AFTER-probe: measured on the delivered file (candidate rule live + test pin added).
$root = 'E:/laragon/www/alhayahorphans55';
require $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
use App\Support\PortalDiagnostics\ErrorSignature;

$show = function (string $label, string $raw): void {
    $n = ErrorSignature::normalize($raw);
    $idem = (ErrorSignature::normalize($n) === $n) ? 'idem=yes' : 'idem=NO';
    printf("%-14s %s  [%s] %s%s", $label, ErrorSignature::code($n), $n, $idem, PHP_EOL);
};

echo '== N1 pair 1: V4 class names (candidate rule) =='.PHP_EOL;
$show('v4-sync', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php');
$show('v4-device', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php');
$show('v2-don', 'تعذر تحميل /var/www/html/app/Services/V4/DonationServiceV2.php');
$show('v3-don', 'تعذر تحميل /var/www/html/app/Services/V4/DonationServiceV3.php');

echo '== N1 pair 2: display names (candidate rule) =='.PHP_EOL;
$show('index-2', 'تعذر عرض index-2.blade.php');
$show('index-3', 'تعذر عرض index-3.blade.php');
$show('index101', 'تعذر عرض index101.blade.php');
$show('index102', 'تعذر عرض index102.blade.php');

echo '== uploads must still fold (candidate rule) =='.PHP_EOL;
$show('up-prod', 'مرفق لم يُحفظ 3_029240_910356556_20261205_121744_6b1400e87dda6.jpg');
$show('up-test-a', 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg');
$show('up-test-b', 'مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg');
$show('us-digit', 'مرفق لم يُحفظ photo_7.jpg');

echo '== stable names untouched (candidate rule) =='.PHP_EOL;
$show('dash', 'تعذر عرض dashboard.blade.php');
$show('pay', 'تعذر عرض payment.blade.php');

echo '== N4 re-measurement: linux line-number residue (candidate rule) =='.PHP_EOL;
$show('x.php:12', 'عطل في /var/www/html/app/X.php:12 عند التحميل');
$show('x.php:9', 'عطل في /var/www/html/app/X.php:9 عند التحميل');
$show('x.php:120', 'عطل في /var/www/html/app/X.php:120 عند التحميل');
$show('x.php:135', 'عطل في /var/www/html/app/X.php:135 عند التحميل');
$show('win-same', '💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل');

echo '== N5: seventh token from exception-tail rule (candidate rule) =='.PHP_EOL;
$show('conn-tail', 'خطأ (Connection: mysql, SQL: select 1)');
