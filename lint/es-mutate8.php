<?php
// تثبيت ترتيب القاعدتين: نقل سطر قاعدة المسار إلى ما بعد إغلاق preg_replace_callback بالكامل،
// ثم نقل سطر قاعدة الأسماء (أول سطر من كتلتها) إلى قبل سطر قاعدة المسار.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate8-backup.php';
copy($target, $backup);

$report = array();
$lines = explode("\n", (string) file_get_contents($backup));
$found = array();
foreach ($lines as $i => $line) {
    if (!isset($found['path']) && strpos($line, "preg_replace('#[a-z]:") !== false) {
        $found['path'] = $i;
    }
    if (!isset($found['cb']) && strpos($line, 'preg_replace_callback') !== false) {
        $found['cb'] = $i;
    }
    if (!isset($found['digits']) && strpos($line, "preg_replace('#\\d{3,}#'") !== false) {
        $found['digits'] = $i;
    }
}
$report[] = 'anchors: '.json_encode($found);

$close = null;
for ($j = $found['cb']; $j < count($lines); $j++) {
    if (rtrim($lines[$j]) === ');') {
        $close = $j;
        break;
    }
}
$report[] = 'callback close line: '.($close === null ? 'none' : $close + 1);

if ($close !== null) {
    $pathLine = array_splice($lines, $found['path'], 1)[0];
    $insert = $close - 1; // close انخفض بمقدار واحد بعد الحذف
    array_splice($lines, $insert + 1, 0, [$pathLine]);
    file_put_contents($target, implode("\n", $lines));
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    if (strpos($lint, 'No syntax errors') === false) {
        $report[] = 'LINT BROKEN: '.mb_substr($lint, 0, 90);
    } else {
        $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s$//; s/^ +//"'));
        $report[] = 'path-rule-after-filename:'.($out === '' ? ' no output' : "\n  ".str_replace("\n", "\n  ", $out));
    }
    copy($backup, $target);
}

// الاتجاه المعاكس: قاعدة الأسماء قبل قاعدة المسار — بحذف سطر المسار ثم إعادة إدراجه بعد الكتلة.
$lines = explode("\n", (string) file_get_contents($backup));
$found2 = array();
foreach ($lines as $i => $line) {
    if (!isset($found2['path']) && strpos($line, "preg_replace('#[a-z]:") !== false) {
        $found2['path'] = $i;
    }
    if (!isset($found2['cb']) && strpos($line, 'preg_replace_callback') !== false) {
        $found2['cb'] = $i;
    }
    if (!isset($found2['digits']) && strpos($line, "preg_replace('#\\d{3,}#'") !== false) {
        $found2['digits'] = $i;
    }
}
if (isset($found2['path'], $found2['digits'])) {
    $pathLine = array_splice($lines, $found2['path'], 1)[0];
    $digitsIdx = $found2['digits'] - 1;
    array_splice($lines, $digitsIdx, 0, [$pathLine]);
    file_put_contents($target, implode("\n", $lines));
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    if (strpos($lint, 'No syntax errors') === false) {
        $report[] = 'filename-before-path: LINT BROKEN: '.mb_substr($lint, 0, 90);
    } else {
        $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s$//; s/^ +//"'));
        $report[] = 'filename-before-path:'.($out === '' ? ' no output' : "\n  ".str_replace("\n", "\n  ", $out));
    }
    copy($backup, $target);
}

// تثبيت قاعدة الدمج بزوج عناوين IP متتابعة (الفرع الموصول بفرغ وحده قابل للحدوث).
copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate8-result.txt', $text);
echo $text;
