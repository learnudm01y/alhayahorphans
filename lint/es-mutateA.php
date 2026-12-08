<?php
// القياس النهائي: سطر قاعدة التاريخ الجزئي، وسطر قاعدة الدمج، وتبديل ترتيب المسار/الأسماء.
// الفهرسة هذه المرة بـ trim() لا rtrim(): الأسطر محفوفة بمسافات بادئة، وrtrim لا يحذفها.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutateA-backup.php';
copy($target, $backup);

function suite(): string
{
    $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s$//; s/^ +//"'));

    return $out === '' ? 'no matching output' : $out;
}

function deleteLine(string $backup, string $target, string $label, string $needle): array
{
    $lines = explode("\n", (string) file_get_contents($backup));
    $kept = array();
    $hit = 0;
    foreach ($lines as $line) {
        if (strpos($line, $needle) !== false) {
                $hit++;
                continue;
            }
        $kept[] = $line;
    }
    $note = $label.': matched '.$hit;
    if ($hit !== 1) {
        return [$note.' (skipped)'];
    }
    file_put_contents($target, implode("\n", $kept));
    $note .= "\n  ".str_replace("\n", "\n  ", suite());
    copy($backup, $target);

    return [$note];
}

$report = array();
$b = "\x5c";
$report = array_merge($report, deleteLine($backup, $target, 'partial-date-rule', "(?<!{$b}d){$b}d{4}"));
$report = array_merge($report, deleteLine($backup, $target, 'merge-rule', 'path|ip|date|time|hash|n'));
$report = array_merge($report, deleteLine($backup, $target, 'iso-rule', "[T ]{$b}d{2}:{$b}d{2}"));

// تبديل الترتيب: نقل سطر قاعدة المسار إلى بعد إغلاق preg_replace_callback
$lines = explode("\n", (string) file_get_contents($backup));
$pathIdx = null;
$cbIdx = null;
foreach ($lines as $i => $line) {
    if ($pathIdx === null && strpos($line, "preg_replace('#[a-z]:") !== false) {
        $pathIdx = $i;
    }
    if ($cbIdx === null && strpos($line, 'preg_replace_callback') !== false) {
        $cbIdx = $i;
    }
}
$close = null;
for ($j = $cbIdx; $j < count($lines); $j++) {
    if (trim($lines[$j]) === ');') {
        $close = $j;
        break;
    }
}
$report[] = 'order-swap: path@'.var_export($pathIdx, true).' cb@'.var_export($cbIdx, true).' close@'.var_export($close, true);
if ($pathIdx !== null && $close !== null) {
    $pathLine = array_splice($lines, $pathIdx, 1)[0];
    $insert = $close; // بعد حذف السطر انزاح إغلاق الكتلة إلى close-1، فالإدراج هنا بعده مباشرة
    array_splice($lines, $insert, 0, [$pathLine]);
    file_put_contents($target, implode("\n", $lines));
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    $report[] = strpos($lint, 'No syntax errors') !== false
        ? "  order-swap result:\n  ".str_replace("\n", "\n  ", suite())
        : '  order-swap LINT BROKEN: '.mb_substr($lint, 0, 90);
    copy($backup, $target);
}

$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutateA-result.txt', $text);
echo $text;
