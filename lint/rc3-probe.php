<?php
/**
 * Recheck-3 independent probes (measurement only; tree untouched).
 * Corpus: storage/logs/laravel.log lines, plus synthetic shapes from the brief.
 */
require __DIR__.'/../vendor/autoload.php';

use App\Support\PortalDiagnostics\ErrorSignature;

$root = dirname(__DIR__);
echo 'php='.PHP_VERSION.' mb_internal='.mb_internal_encoding()." mb_sub=mbstring\n";

function show(string $label, string $in): void {
    $n = ErrorSignature::normalize($in);
    $idem = (ErrorSignature::normalize($n) === $n) ? 'idem' : 'NOT-IDEM';
    printf("%-18s %-9s len=%3d %s | %s\n", $label, ErrorSignature::code($n), mb_strlen($n), $idem, $n);
}

echo "\n== B) declared exposure 1: linux-path residue ==\n";
show('linux-x-php-12', '💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل');
show('linux-x-php-345', '💥 عطل في /var/www/html/alhayahorphans/app/X.php:345 عند التحميل');
show('linux-y-php-12', '💥 عطل في /var/www/html/alhayahorphans/app/Y.php:12 عند التحميل');
show('win-a-php-12', '💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل');
show('storage-path', 'لا يمكن الكتابة إلى /var/www/html/alhayahorphans/storage/app/tmp');
show('job-class-path', 'فشل في /var/www/html/alhayahorphans/app/Jobs/Sync2Drive.php');
show('other-job-path', 'فشل في /home/deploy/releases/app/Jobs/Sync2Drive.php');
show('vite-asset', 'فشل في /var/www/html/alhayahorphans/public/build/assets/index-dkq2vxba.js:14:');
show('stack-frame', 'app/SupportPortalDiagnosticsFoo.php(123): ->method()');
echo 'same code linux line12 vs line345 = '.var_export(ErrorSignature::code(ErrorSignature::normalize('💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل')) === ErrorSignature::code(ErrorSignature::normalize('💥 عطل في /var/www/html/alhayahorphans/app/X.php:345 عند التحميل')), true)."\n";
echo 'win vs linux same incident = '.var_export(ErrorSignature::code(ErrorSignature::normalize('💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل')) === ErrorSignature::code(ErrorSignature::normalize('💥 عطل في /var/www/html/alhayahorphans/app/A.php:12 عند التحميل')), true)."\n";

echo "\n== C) hash-rule edges (declared exposure 4) ==\n";
show('letters-only-hex', 'الحالة deadbeefcafe رفعت خطأ');
show('letters-only-2', 'الحالة deadbeefcafe11 رفعت خطأ');
show('hex-with-digit', 'الحالة cafe1234 رفعت خطأ');
show('hex-color-a', 'لون فاشل #a1b2c3 في القالب');
show('sha1-token', 'token 5f4dcc3b5aa765d61d8327deb882cf99 فشل');
show('trace-id', 'trace a1b2c3d4e5f6a7b8 فشل');
show('mixed-case', 'رمز a1B2c3D4e5 مرفوض');
echo "merge demo: 'الحالة cafe1234' vs 'الحالة 0d0d0d01' same code = ".var_export(
    ErrorSignature::code(ErrorSignature::normalize('الحالة cafe1234')) === ErrorSignature::code(ErrorSignature::normalize('الحالة 0d0d0d01')), true)."\n";

echo "\n== D) E-0000 declared bucket + vocabulary audit ==\n";
foreach (['', '⛔', '   ', '{"reference":"R-A61F9F","status":422}', '⛔ {"reference":"R-A61F9F"}'] as $edge) {
    printf("empty-probe [%s] -> '%s' code=%s\n", $edge, ErrorSignature::normalize($edge), ErrorSignature::code(ErrorSignature::normalize($edge)));
}
$glue = 'فشل {"a":1}';
printf("glued-brace-mid [%s] -> '%s'\n", $glue, ErrorSignature::normalize($glue));
printf("glued-brace-mid-b [%s] -> '%s'\n", 'نجح {"b":2}', ErrorSignature::normalize('نجح {"b":2}'));
echo 'glued merge? '.var_export(ErrorSignature::code(ErrorSignature::normalize($glue)) === ErrorSignature::code(ErrorSignature::normalize('نجح {"b":2}')), true)."\n";
printf("ellipsis-sentinel [%s] -> '%s'\n", 'خطأ (Connection: mysql, SQL: select 1)', ErrorSignature::normalize('خطأ (Connection: mysql, SQL: select 1)'));

echo "\n== E) 160-cut integrity + over-merge at the cap ==\n";
$a = ErrorSignature::normalize(str_repeat('خطأ معروف ', 60));
printf("spaced len=%d endsWithSpace=%s tail='%s'\n", mb_strlen($a), var_export(substr($a, -1) === ' ', true), mb_substr($a, -6));
$b = ErrorSignature::normalize(str_repeat('خ', 200));
printf("solid len=%d lastCharOrd=%d\n", mb_strlen($b), mb_ord(mb_substr($b, -1)));
$emoji = ErrorSignature::normalize(str_repeat('🚨', 100));
printf("emoji-only len=%d valid_utf8=%s code=%s\n", mb_strlen($emoji), var_export(mb_check_encoding($emoji, 'UTF-8'), true), ErrorSignature::code($emoji));
$shared = str_repeat('ك', 150);
$p1 = ErrorSignature::normalize($shared.' سبب-أ-long-tail-here');
$p2 = ErrorSignature::normalize($shared.' سبب-ب-long-tail-here');
echo 'cap over-merge (same 160 prefix, different reasons): '.var_export(ErrorSignature::code($p1) === ErrorSignature::code($p2), true)." len=".mb_strlen($p1)."\n";

echo "\n== F) real corpus: storage/logs/laravel.log ==\n";
$lines = file($root.'/storage/logs/laravel.log');
$msgs = [];
foreach ($lines as $l) {
    if (!preg_match('/^\[[^\]]+\]\s+\w+\.\w+:\s+(.*)$/u', rtrim($l), $m)) continue;
    $body = $m[1];
    // mimic LogTailer: strip a decodable trailing context object
    if (preg_match('/\s(\{.*\})$/s', $body, $j) && json_decode($j[1]) !== null) $body = rtrim(substr($body, 0, -strlen($j[1])));
    if (mb_strlen($body) > 4000) $body = mb_substr($body, 0, 4000).'…';
    $msgs[] = $body;
}
echo 'parsed messages: '.count($msgs)." of ".count($lines)." lines\n";
$bySig = []; $empty = 0; $badFormat = []; $notIdem = 0; $withBareHex = 0;
foreach ($msgs as $i => $m) {
    $n = ErrorSignature::normalize($m);
    if ($n === '') $empty++;
    if (ErrorSignature::normalize($n) !== $n) $notIdem++;
    if (!preg_match('/^E-[0-9A-F]{4}$/', ErrorSignature::code($n))) $badFormat[] = $n;
    if (preg_match('#\b[0-9a-f]{8,}\b#i', $n)) $withBareHex++;
    $bySig[$n][] = $i;
    $codeOf[ErrorSignature::code($n)][$n] = 1;
}
arsort($bySig);
echo 'distinct signatures: '.count($bySig).'  empty signatures: '.$empty.'  non-idempotent: '.$notIdem.'  bad code format: '.count($badFormat)."\n";
echo 'signatures still holding a bare hex token (>=8): '.$withBareHex."\n";
echo "top 8 recurring families:\n";
$k = 0;
foreach ($bySig as $sig => $idx) {
    if ($idx[0] === 0 && count($idx) === 1) continue;
    printf("  %4d x %s  [%s]\n", count($idx), ErrorSignature::code($sig), mb_substr($sig, 0, 90));
    if (++$k >= 8) break;
}
// over-split check: same first 60 raw chars (minus digits) but different codes
$groups = [];
foreach ($msgs as $i => $m) {
    $key = preg_replace('#[0-9a-f]{6,}|\d+#', '#', mb_substr(mb_strtolower($m), 0, 60));
    $groups[$key][ErrorSignature::code(ErrorSignature::normalize($m))] = true;
}
$split = 0; $worst = [];
foreach ($groups as $key => $codes) {
    if (count($codes) > 1) { $split++; if (count($codes) > count($worst)) $worst = $codes; }
}
echo 'skeleton groups that still split into >1 code: '.$split.' (max codes in one group: '.count($worst).")\n";
$n = 0;
foreach ($groups as $key => $codes) {
    if (count($codes) <= 1) continue;
    printf("  split=%d skeleton='%s' codes=%s\n", count($codes), mb_substr($key, 0, 45), implode(',', array_keys($codes)));
    if (++$n >= 6) break;
}
