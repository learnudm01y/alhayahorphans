<?php
// تكملة قياس المطفرات: صفّ كل نتيجة تحت عنوانها، والإبر المصححة، وطفرة القصّ بلا كسر صياغة.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate6-backup.php';
copy($target, $backup);

$b = "\x5c";
$mutations = [
    ['lines', 'placeholder-merge', '<$1>'],
    ['lines', 'space-collapse', "/{$b}s+/u"],
    ['text', 'json-cut-never-fires', 'PREG_OFFSET_CAPTURE) === 1', 'PREG_OFFSET_CAPTURE) === 2'],
    ['text', 'cap-rtrim-removed', 'return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));', 'return mb_strtolower(mb_substr(trim($text), 0, 160));'],
    ['text', 'marker-removed', "trim(str_replace(self::MARKERS, '', \$message))", 'trim($message)'],
    ['lines', 'lowercase-removed', 'mb_strtolower'],
];

$report = array();
foreach ($mutations as $mutation) {
    $kind = $mutation[0];
    $label = $mutation[1];
    $src = (string) file_get_contents($backup);
    $lines = explode("\n", $src);
    $report[] = '=== '.$label;

    if ($kind === 'lines') {
        $kept = array();
        $hit = 0;
        foreach ($lines as $line) {
            if (strpos($line, $mutation[2]) !== false) {
                $hit++;
                continue;
            }
            $kept[] = $line;
        }
        if ($hit !== 1) {
            $report[] = "  needle matched $hit lines";
            continue;
        }
        $mutated = implode("\n", $kept);
    } else {
        $count = substr_count($src, $mutation[2]);
        if ($count !== 1) {
            $report[] = "  needle matched $count times";
            continue;
        }
        $mutated = str_replace($mutation[2], $mutation[3], $src);
    }

    file_put_contents($target, $mutated);
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    if (strpos($lint, 'No syntax errors') === false) {
        $report[] = '  LINT BROKEN: '.mb_substr($lint, 0, 90);
        copy($backup, $target);
        continue;
    }
    $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s\$//; s/^ +//"'));
    $report[] = $out === '' ? '  no matching output lines' : '  '.str_replace("\n", "\n  ", $out);
    copy($backup, $target);
}

// نقل قاعدة المسار بعد قاعدة الأسماء (تثبيت الترتيب): نفّله يدويًا واطبع الفهارس.
$lines = explode("\n", (string) file_get_contents($backup));
$found = array();
foreach ($lines as $i => $line) {
    if (strpos($line, 'preg_replace('.$b."'#[a-z]:") !== false) {
        $found['path'] = $i;
    }
    if (strpos($line, 'preg_replace_callback') !== false) {
        $found['cb'] = $i;
        break;
    }
}
$report[] = '=== path-rule-after-filename indices: '.json_encode($found);
if (isset($found['path'], $found['cb'])) {
    $close = null;
    for ($j = $found['cb']; $j < count($lines); $j++) {
        if (rtrim($lines[$j]) === ');') {
            $close = $j;
            break;
        }
    }
    $report[] = '  callback closing line: '.($close === null ? 'none' : $close + 1);
    if ($close !== null) {
        $pathLine = array_splice($lines, $found['path'], 1)[0];
        if ($found['path'] < $close) {
            $close--;
        }
        array_splice($lines, $close + 1, 0, [$pathLine]);
        file_put_contents($target, implode("\n", $lines));
        $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
        if (strpos($lint, 'No syntax errors') === false) {
            $report[] = '  LINT BROKEN: '.mb_substr($lint, 0, 90);
        } else {
            $out = trim((string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -aE "FAILED|Tests:" | sed -E "s/ +[0-9.]+s\$//; s/^ +//"'));
            $report[] = $out === '' ? '  no matching output lines' : '  '.str_replace("\n", "\n  ", $out);
        }
        copy($backup, $target);
    }
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate6-result.txt', $text);
echo $text;
