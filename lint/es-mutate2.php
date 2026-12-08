<?php
// الجولة 2 من مصفوفة الطفرات: القواعد التي يضيفها نصّها (قصّ القوس، ترتيب الوسوم، حشو الرمز).
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate-backup2.php';
copy($target, $backup);

$mutations = [
    ['brace-cut', "strpos(\$text, ' {')", "strpos(\$text, ' {{')"],
    ['marker-order', "'⚠️', '⚠'", "'⚠', '⚠️'"],
    ['code-padding', "str_pad(dechex(crc32(\$normalized)), 4, '0', STR_PAD_LEFT)", 'dechex(crc32($normalized))'],
];

foreach ($mutations as [$label, $from, $to]) {
    $src = (string) file_get_contents($backup);
    if (strpos($src, $from) === false) {
        echo str_pad($label, 14)." NO-OP (needle not found)\n";
        continue;
    }
    file_put_contents($target, str_replace($from, $to, $src));
    $out = (string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -E "^Tests:|FAILED|Failed asserting" | head -4');
    echo str_pad($label, 14).' '.trim(preg_replace('/\s+/', ' ', $out))."\n";
    copy($backup, $target);
}

echo 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY')."\n";
