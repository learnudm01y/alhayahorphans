<?php
// Recheck-3 follow-up probe: digit-in-name merging + real-corpus over-split detail.
require __DIR__.'/../vendor/autoload.php';

use App\Support\PortalDiagnostics\ErrorSignature;

function pair(string $label, string $a, string $b): void {
    $na = ErrorSignature::normalize($a); $nb = ErrorSignature::normalize($b);
    printf("%-26s merge=%-5s  A=[%s] %s | B=[%s] %s\n", $label,
        var_export(ErrorSignature::code($na) === ErrorSignature::code($nb), true),
        ErrorSignature::code($na), $na, ErrorSignature::code($nb), $nb);
}

echo "== stable class names that contain a digit ==\n";
pair('V2 vs V3 service', 'تعذر تحميل /var/www/html/app/Services/V2DonationService.php', 'تعذر تحميل /var/www/html/app/Services/V3DonationService.php');
pair('sha256 vs sha512', 'failed sha256 digest for file', 'failed sha512 digest for file');
pair('no-digit control', 'تعذر تحميل /var/www/html/app/Services/DonationService.php', 'تعذر تحميل /var/www/html/app/Services/SponsorService.php');
pair('blade digit', 'تعذر عرض index-2.blade.php', 'تعذر عرض index-3.blade.php');
pair('frame with line', 'app/Http/Controllers/Users/GeneralRegistrationController.php(123): ->store()', 'app/Http/Controllers/Users/GeneralRegistrationController.php(456): ->store()');
pair('notice 2 vs 3 digit', 'Undefined offset in /var/www/html/app/X.php:12', 'Undefined offset in /var/www/html/app/X.php:120');
pair('notice same digits', 'Undefined offset in /var/www/html/app/X.php:120', 'Undefined offset in /var/www/html/app/X.php:135');
pair('status 404 vs 422', 'refused 404 on save', 'refused 422 on save');
pair('single digit id', 'رقم 7 مرفوض', 'رقم 42 مرفوض');
pair('long id', 'الصف 470545310 تعطل', 'الصف 123456789 تعطل');
pair('uuid vs hex tail', 'رفع 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d فشل', 'رفع 1111aaaa-bbbb-cccc-dddd-eeeeffff0000 فشل');

echo "\n== repo file names carrying digits (live merge candidates) ==\n";
$hits = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) if (preg_match('#\d#', $f->getFilename()) && preg_match('#\.(php|blade\.php)$#i', $f->getFilename())) $hits[] = $f->getFilename();
$views = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../resources/views', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) if (preg_match('#\d#', $f->getFilename())) $views[] = $f->getFilename();
echo 'app/ php files with a digit in the name: '.count($hits).'  sample: '.implode(', ', array_slice(array_unique($hits), 0, 10))."\n";
echo 'resources/views files with a digit: '.count($views).'  sample: '.implode(', ', array_slice(array_unique($views), 0, 10))."\n";

echo "\n== corpus detail: the splitting skeleton groups ==\n";
$lines = file(__DIR__.'/../storage/logs/laravel.log');
$msgs = [];
foreach ($lines as $l) {
    if (!preg_match('/^\[[^\]]+\]\s+\w+\.\w+:\s+(.*)$/u', rtrim($l), $m)) continue;
    $body = $m[1];
    if (preg_match('/\s(\{.*\})$/s', $body, $j) && json_decode($j[1]) !== null) $body = rtrim(substr($body, 0, -strlen($j[1])));
    $msgs[] = $body;
}
$groups = [];
foreach ($msgs as $m) {
    $key = preg_replace('#[0-9a-f]{6,}|\d+#', '#', mb_substr(mb_strtolower($m), 0, 60));
    $groups[$key][] = $m;
}
foreach ($groups as $key => $items) {
    $codes = [];
    foreach ($items as $raw) $codes[ErrorSignature::code(ErrorSignature::normalize($raw))][] = $raw;
    if (count($codes) < 2) continue;
    echo "--- skeleton: $key (".count($items)." lines -> ".count($codes)." codes)\n";
    foreach ($codes as $c => $rows) {
        echo '    '.$c.' x'.count($rows).'  raw: '.mb_substr(preg_replace('/\s+/', ' ', $rows[0]), 0, 130)."\n";
        echo '                        norm: '.ErrorSignature::normalize($rows[0])."\n";
    }
}

echo "\n== corpus: cap-driven merges (identical first 160 normalized chars, longer raw) ==\n";
$byCode = [];
foreach ($msgs as $m) $byCode[ErrorSignature::code(ErrorSignature::normalize($m))][] = $m;
$capMerge = 0; $example = null;
foreach ($byCode as $code => $rows) {
    $norms = [];
    foreach ($rows as $r) $norms[ErrorSignature::normalize($r)] = true;
    if (count($norms) > 1) { $capMerge++; if ($example === null) $example = [$code, array_keys($norms)]; }
}
echo 'codes whose group holds >1 distinct normalized text (should be impossible): '.$capMerge."\n";
// now: distinct raw messages that share one code only because both were cut at 160
$cutPairs = 0; $cutExample = [];
foreach ($byCode as $code => $rows) {
    $uniq = array_unique(array_map(fn($r) => mb_strtolower(trim($r)), $rows));
    if (count($uniq) < 2) continue;
    foreach ($uniq as $a) foreach ($uniq as $b) {
        if ($a >= $b) continue;
        if (mb_strlen($a) > 160 && mb_substr($a, 0, 160) === mb_substr($b, 0, 160)) { $cutPairs++; if (count($cutExample) < 2) $cutExample = [$a, $b]; }
    }
}
echo 'raw-message pairs identical in their first 160 chars sharing one code: '.$cutPairs."\n";
if ($cutExample) {
    echo '  A: '.mb_substr(preg_replace('/\s+/', ' ', $cutExample[0]), 150, 90)."\n";
    echo '  B: '.mb_substr(preg_replace('/\s+/', ' ', $cutExample[1]), 150, 90)."\n";
}
