<?php
// تثبيت الدمج + ترتيب القاعدتين (الفهرسة بـ trim لا rtrim: السطر محفوف بمسافات بادئة).
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate9-backup.php';
copy($target, $backup);

function suite(): string
{
    $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s$//; s/^ +//"'));

    return $out === '' ? 'no matching output' : $out;
}

$report = array();

// (أ) حذف سطر قاعدة الدمج
$lines = explode("\n", (string) file_get_contents($backup));
$kept = array();
$hit = 0;
foreach ($lines as $line) {
    if (strpos($line, 'path|ip|date|time|hash|n') !== false) {
        $hit++;
        continue;
    }
    $kept[] = $line;
}
$report[] = '=== merge-rule-deleted (matched '.$hit.' line)';
if ($hit === 1) {
    file_put_contents($target, implode("\n", $kept));
    $report[] = '  '.str_replace("\n", "\n  ", suite());
    copy($backup, $target);
}

// (ب) قاعدة المسار بعد قاعدة الأسماء
$lines = explode("\n", (string) file_get_contents($backup));
$found = array();
foreach ($lines as $i => $line) {
    if (!isset($found['path']) && strpos($line, "preg_replace('#[a-z]:") !== false) {
        $found['path'] = $i;
    }
    if (!isset($found['cb']) && strpos($line, 'preg_replace_callback') !== false) {
        $found['cb'] = $i;
    }
}
$close = null;
for ($j = $found['cb']; $j < count($lines); $j++) {
    if (trim($lines[$j]) === ');') {
        $close = $j;
        break;
    }
}
$report[] = '=== path-rule-moved-after-callback (close line '.($close === null ? 'none' : $close + 1).')';
if ($close !== null) {
    $pathLine = array_splice($lines, $found['path'], 1)[0];
    array_splice($lines, $close, 0, [$pathLine]);
    file_put_contents($target, implode("\n", $lines));
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    $report[] = strpos($lint, 'No syntax errors') !== false
        ? '  '.str_replace("\n", "\n  ", suite())
        : '  LINT BROKEN: '.mb_substr($lint, 0, 90);
    copy($backup, $target);
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate9-result.txt', $text);
echo $text;
