<?php
// Scratch: compare the shipped name rule against a narrower candidate on real file-name shapes.
$src = file_get_contents(__DIR__.'/rc3-backup.php');
$old = '                $volatile = strpbrk($match[0], \'/\\\\\') !== false || preg_match(\'#\\d#\', $match[0]) === 1;';
$new = '                $volatile = strpbrk($match[0], \'/\\\\\') !== false || preg_match(\'#(?<![a-z])\\d{2,}|_\\d|\\d{4,}#i\', $match[0]) === 1;';
if (strpos($src, $old) === false) { fwrite(STDERR, "volatile line not found\n"); exit(1); }
$cand = str_replace($old, $new, $src, $c);
if ($c !== 1) { fwrite(STDERR, "anchor count $c\n"); exit(1); }
foreach ([['namespace App\\Support\\PortalDiagnostics;', ''], ['final class ErrorSignature', 'final class Rc3Cand']] as [$a, $b]) {
    $cand = str_replace($a, $b, $cand);
}
file_put_contents(__DIR__.'/rc3-cand.php', $cand);
require __DIR__.'/rc3-cand.php';
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature;

$cases = [
    'upload-jpg' => 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg',
    'img-name' => 'IMG_9931.jpg فشل حفظه',
    'vite-asset' => '/var/www/html/alhayahorphans/public/build/assets/index-dkq2vxba.js',
    'bare-vite' => 'failed to load index-dkq2vxba.js in browser',
    'V4-a' => 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php',
    'V4-b' => 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php',
    'blade-101' => 'تعذر عرض /var/www/html/resources/views/index101.blade.php',
    'blade-102' => 'تعذر عرض /var/www/html/resources/views/index102.blade.php',
    'blade-a' => 'تعذر عرض dashboard.blade.php',
    'blade-b' => 'تعذر عرض payment.blade.php',
    'sync2drive-a' => 'فشل في /var/www/html/alhayahorphans/app/Jobs/Sync2Drive.php',
    'sync2drive-b' => 'فشل في /home/deploy/releases/app/Jobs/Sync2Drive.php',
    'targz' => 'أرشيف backup-20261207-031001.tar.gz تعطل',
    'hashed-zip' => 'نُقل ملف-2f8a9b0c1d.zip إلى remote',
];
printf("%-14s %-46s %s\n", 'case', 'shipped', 'candidate');
foreach ($cases as $k => $v) {
    printf("%-14s %-46s %s\n", $k, ErrorSignature::normalize($v), Rc3Cand::normalize($v));
}
echo "\ncode equality under candidate:\n";
$eq = fn($a, $b) => var_export(Rc3Cand::code(Rc3Cand::normalize($a)) === Rc3Cand::code(Rc3Cand::normalize($b)), true);
echo '  upload-jpg vs another upload-jpg merges: '.$eq('مرفق 400792495_20261207-031001_ab12cd34.jpg فشل', 'مرفق 511122334_20261208-191500_9f8e7d6c.jpg فشل')."\n";
echo '  V4-a vs V4-b merges: '.$eq($cases['V4-a'], $cases['V4-b'])."  (shipped: ".var_export(ErrorSignature::code(ErrorSignature::normalize($cases['V4-a'])) === ErrorSignature::code(ErrorSignature::normalize($cases['V4-b'])), true).")\n";
echo '  blade-101 vs blade-102 merges: '.$eq($cases['blade-101'], $cases['blade-102'])."  (shipped: ".var_export(ErrorSignature::code(ErrorSignature::normalize($cases['blade-101'])) === ErrorSignature::code(ErrorSignature::normalize($cases['blade-102'])), true).")\n";
echo '  sync2drive A vs B merges: '.$eq($cases['sync2drive-a'], $cases['sync2drive-b'])."  (shipped: ".var_export(ErrorSignature::code(ErrorSignature::normalize($cases['sync2drive-a'])) === ErrorSignature::code(ErrorSignature::normalize($cases['sync2drive-b'])), true).")\n";
