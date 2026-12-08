<?php
// مصفوفة طفرات Task 2 (جولة 3): كل صف يعطّل قاعدة واحدة، والمتوقع أن يفشل اختبار مسمّى.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate3-backup.php';
copy($target, $backup);

// الصيغة الموحّدة: [kind, label, from, to] — وkind='line' يعني احذف السطر المحتوي.
$mutations = [
    ['line', 'path-rule', '/(?:var|usr|www|home|tmp|root|proc)/', ''],
    ['line', 'filename-rule', 'self::FILE_EXTENSIONS.', ''],
    ['line', 'ip-rule', '\d{1,3}(?:\.\d{1,3}){3}', ''],
    ['line', 'date-rule', '\b\d{4}-\d{2}-\d{2}\b', ''],
    ['line', 'time-rule', '\b\d{1,2}:\d{2}', ''],
    ['line', 'uuid-rule', '{8}-(?:[0-9a-f]{4}-){3}', ''],
    ['line', 'hash-rule', '(?=[a-f0-9]*[0-9])', ''],
    ['line', 'digits-rule', '#\d{3,}#', ''],
    ['text', 'json-cut', 'PREG_OFFSET_CAPTURE) === 1', 'PREG_OFFSET_CAPTURE) === 0'],
    ['text', 'connection-tail', '/\(Connection:.*$/s', '/\(ConnectionQQ:.*$/s'],
    ['text', 'marker-order', "'⚠️', '⚠'", "'⚠', '⚠️'"],
    ['text', 'code-padding', "str_pad(dechex(crc32(\$normalized)), 4, '0', STR_PAD_LEFT)", 'dechex(crc32($normalized))'],
    ['text', 'signature-cap', '0, 160', '0, 100000'],
];

$report = array();
foreach ($mutations as $mutation) {
    $kind = $mutation[0];
    $label = $mutation[1];
    $from = $mutation[2];
    $to = $mutation[3];
    $src = (string) file_get_contents($backup);
    if ($kind === 'line') {
        $kept = array();
        foreach (explode("\n", $src) as $line) {
            if (strpos($line, $from) === false) {
                $kept[] = $line;
            }
        }
        $mutated = implode("\n", $kept);
    } else {
        $mutated = str_replace($from, $to, $src);
    }
    if ($mutated === $src) {
        $report[] = $label.': NO-OP (needle not found)';
        continue;
    }
    file_put_contents($target, $mutated);
    $out = (string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -E "^Tests:|FAILED" | head -3');
    $report[] = $label.': '.trim((string) preg_replace('/\s+/', ' ', $out));
    copy($backup, $target);
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate3-result.txt', $text);
echo $text;
