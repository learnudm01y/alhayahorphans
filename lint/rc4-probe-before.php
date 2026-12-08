<?php
// rc4 BEFORE-probe: measured on the pristine tree file (md5 2a7ad48caa6166d14ebaa79eb06ad608).
// Also independently re-measures the reviewer's candidate regex branch-by-branch — no trust, only preg_match output.
$root = 'E:/laragon/www/alhayahorphans55';
require $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
use App\Support\PortalDiagnostics\ErrorSignature;

$show = function (string $label, string $raw): void {
    $n = ErrorSignature::normalize($raw);
    printf("%-14s %s  [%s]%s", $label, ErrorSignature::code($n), $n, PHP_EOL);
};

echo '== N1 pair 1: V4 class names (pristine rule) =='.PHP_EOL;
$show('v4-sync', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php');
$show('v4-device', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php');
$show('v2-don', 'تعذر تحميل /var/www/html/app/Services/V2DonationService.php');
$show('v3-don', 'تعذر تحميل /var/www/html/app/Services/V3DonationService.php');

echo '== N1 pair 2: display names (pristine rule) =='.PHP_EOL;
$show('index-2', 'تعذر عرض index-2.blade.php');
$show('index-3', 'تعذر عرض index-3.blade.php');

echo '== control: no digits (pristine rule) =='.PHP_EOL;
$show('donation', 'تعذر تحميل /var/www/html/app/Services/DonationService.php');
$show('sponsor', 'تعذر تحميل /var/www/html/app/Services/SponsorService.php');

echo '== uploads that MUST keep folding (pristine rule) =='.PHP_EOL;
$show('up-prod', 'مرفق لم يُحفظ 3_029240_910356556_20261205_121744_6b1400e87dda6.jpg');
$show('up-test-a', 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg');
$show('up-test-b', 'مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg');
$show('dash', 'تعذر عرض dashboard.blade.php');
$show('pay', 'تعذر عرض payment.blade.php');

echo '== candidate regex branch-by-branch (independent measurement, no tree change) =='.PHP_EOL;
$cand = '#(?<![a-z])\d{2,}|_\d|\d{4,}#i';
$branches = [
    'lookbehind2+' => '#(?<![a-z])\d{2,}#i',
    'under-digit' => '#_\d#',
    'four+' => '#\d{4,}#',
    'loose-any-digit' => '#\d#',
];
$names = [
    'SyncControllerV4.php', 'DeviceRegistryControllerV4.php', 'AuditLoggerV4.php',
    'V2DonationService.php', 'index-2.blade.php', 'index-3.blade.php',
    'dashboard.blade.php', 'payment.blade.php', 'index101.blade.php',
    '3_029240_910356556_20261205_121744_6b1400e87dda6.jpg',
    '400792495_20261207-031001_ab12cd34.jpg',
    'Sync2Drive.php', 'backup_3.sql', 'logo-42.png', 'app.2.js',
];
foreach ($names as $name) {
    $hits = [];
    foreach ($branches as $label => $re) {
        if (preg_match($re, $name) === 1) $hits[] = $label;
    }
    printf("%-58s candidate=%-3s branches=[%s]%s", $name,
        preg_match($cand, $name) === 1 ? 'YES' : 'no', implode(', ', $hits), PHP_EOL);
}
