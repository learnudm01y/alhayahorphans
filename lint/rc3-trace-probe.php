<?php
/**
 * Recheck-3: reachability probe for the zero-space placeholder-merge branch.
 * Builds an instrumented COPY of ErrorSignature in lint/ (the tree file is never modified).
 */
$root = dirname(__DIR__);
$src = file_get_contents($root.'/lint/rc3-backup.php');

$mergeLine = "        \$text = (string) preg_replace('#<(path|ip|date|time|hash|n)>+(?: +<\\1>)*#i', '<\$1>', \$text);";
if (strpos($src, $mergeLine) === false) { fwrite(STDERR, "merge anchor not found\n"); exit(1); }

$detect = <<<'PHP'
        foreach (['path', 'ip', 'date', 'time', 'hash', 'n'] as $__t) {
            if (strpos($text, '<'.$__t.'><'.$__t.'>') !== false) self::$adjNoSpace[$__t] = (self::$adjNoSpace[$__t] ?? 0) + 1;
            if (preg_match('#<'.$__t.'>(?: +<'.$__t.'>)+#i', $text)) self::$adjSpaced[$__t] = (self::$adjSpaced[$__t] ?? 0) + 1;
            if (strpos($text, '<'.$__t.'><'.$__t.'>') !== false || preg_match('#<'.$__t.'>(?: +<'.$__t.'>)+#i', $text)) self::$samples[] = $text;
        }
PHP;

$trace = str_replace($mergeLine, $detect."\n".$mergeLine, $src);
$trace = str_replace('namespace App\Support\PortalDiagnostics;', '', $trace);
$trace = str_replace('final class ErrorSignature', 'final class Rc3Trace', $trace);
$trace = preg_replace('/final class Rc3Trace\s*\{/', "final class Rc3Trace\n{\n    public static array \$adjNoSpace = [];\n    public static array \$adjSpaced = [];\n    public static array \$samples = [];\n", $trace, 1);
file_put_contents($root.'/lint/rc3-trace.php', $trace);
require $root.'/lint/rc3-trace.php';

$shapes = [
    'stack-frame-double' => 'in /var/www/html/app/A.php in /var/www/html/app/B.php',
    'ip-pair-spaced' => 'من 162.158.80.178 162.158.80.179 مرتين',
    'ip-pair-glued' => 'من 162.158.80.178.162.158.80.179',
    'date-pair-glued' => 'بين 2026-12-072026-12-08 فقط',
    'win-glued' => 'E:\\laragon\\www\\a.php:12E:\\laragon\\www\\b.php:13',
    'linux-name-then-path' => 'في /var/www/html/x/Sync2Drive.php ثم /var/www/html/y/Other.php',
    'uuid-then-hex' => 'id 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d tail a1b2c3d4e5f6a7b8',
    'digits-adjacent' => 'الصف 470545310/470545311',
    'time-date-glued' => '2026-12-07 03:10:01 03:10:02',
    'path-placeholder-inside' => 'لا يمكن الكتابة إلى /var/www/html/alhayahorphans/storage/app/tmp',
    'json-object-middle' => 'خطأ في الإرسال {"code":422} حاول المستخدم',
    'blade-name' => 'تعذر عرض dashboard.blade.php',
    'upload-name' => 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg',
    'vite-asset' => 'في /build/assets/index-dkq2vxba.js:14:',
];
foreach ($shapes as $k => $v) {
    Rc3Trace::$samples = [];
    $out = Rc3Trace::normalize($v);
    printf("%-22s -> %s\n", $k, $out);
}

echo "\n== corpus pass over storage/logs/laravel.log ==\n";
$lines = file($root.'/storage/logs/laravel.log');
$n = 0;
foreach ($lines as $l) {
    if (!preg_match('/^\[[^\]]+\]\s+\w+\.\w+:\s+(.*)$/u', rtrim($l), $m)) continue;
    $body = $m[1];
    if (preg_match('/\s(\{.*\})$/s', $body, $j) && json_decode($j[1]) !== null) $body = rtrim(substr($body, 0, -strlen($j[1])));
    Rc3Trace::normalize($body);
    $n++;
}
echo "messages normalized: $n\n";
echo 'adjacent NO-space occurrences: '.json_encode(Rc3Trace::$adjNoSpace)."\n";
echo 'adjacent WITH-space occurrences: '.json_encode(Rc3Trace::$adjSpaced)."\n";
$samples = array_slice(array_unique(Rc3Trace::$samples), 0, 6);
foreach ($samples as $s) echo '  sample: '.mb_substr($s, 0, 120)."\n";
