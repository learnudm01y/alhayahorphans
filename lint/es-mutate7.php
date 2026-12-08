<?php
// إعادة قياس الثلاث التي بقيت بلا نتيجة صحيحة: قاعدتا الدمج/التفريغ بعد إضافة التثبيت،
// ونقل قاعدة المسار بعد قاعدة الأسماء (إبرة مصححة بلا شرطة زائدة).
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate7-backup.php';
copy($target, $backup);

$b = "\x5c";
$report = array();

function suite(): string
{
    $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s\$//; s/^ +//"'));

    return $out === '' ? 'no matching output lines' : $out;
}

foreach ([
    ['lines', 'placeholder-merge', '<$1>'],
    ['lines', 'space-collapse', "/{$b}s+/u"],
] as $m) {
    $src = (string) file_get_contents($backup);
    $lines = explode("\n", $src);
    $kept = array();
    $hit = 0;
    foreach ($lines as $line) {
        if (strpos($line, $m[2]) !== false) {
            $hit++;
            continue;
        }
        $kept[] = $line;
    }
    $report[] = '=== '.$m[1]." (matched $hit line)";
    if ($hit !== 1) {
        continue;
    }
    file_put_contents($target, implode("\n", $kept));
    $report[] = '  '.str_replace("\n", "\n  ", suite());
    copy($backup, $target);
}

// نقل سطر قاعدة المسار إلى ما بعد إغلاق كتلة preg_replace_callback
$src = (string) file_get_contents($backup);
$lines = explode("\n", $src);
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
if (isset($found['cb'])) {
    for ($j = $found['cb']; $j < count($lines); $j++) {
        if (rtrim($lines[$j]) === ');') {
            $close = $j;
            break;
        }
    }
}
$report[] = '=== path-rule-after-filename indices '.json_encode($found).' close '.($close === null ? 'none' : $close + 1);
if (isset($found['path']) && $close !== null) {
    $pathLine = array_splice($lines, $found['path'], 1)[0];
    if ($found['path'] < $close) {
        $close--;
    }
    array_splice($lines, $close + 1, 0, [$pathLine]);
    file_put_contents($target, implode("\n", $lines));
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    $report[] = strpos($lint, 'No syntax errors') !== false ? '  '.str_replace("\n", "\n  ", suite()) : '  LINT BROKEN: '.mb_substr($lint, 0, 90);
    copy($backup, $target);
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate7-result.txt', $text);
echo $text;
