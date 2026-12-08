<?php
// جولة قياس ثانية للمطفرات التي خرجت بلا نتيجة في es-mutate4: إبرة خاطئة، أو طفرة تكسر الصياغة.
// الفرق عن Driver 4: الإبر هنا مأخوذة حرفيًا من الملف، والطفرة تُتحقق بصياغة سليمة قبل التشغيل.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate5-backup.php';
copy($target, $backup);

$b = "\x5c"; // شرطة مائلة خلفية واحدة

// kind: lines = احذف النطاق [من، إلى] بالمطابقة النصية للسطر | block = احذف السطور المحتوية
// على البداية حتى أول سطر ينتهي بـ $end | text = استبدال نصّي | order = نقل سطر بعد كتلة
$mutations = [
    ['text', 'ip-rule-corrected', "(?:{$b}.{$b}d{1,3}){3}", '(?:QQ)'],
    ['lines', 'partial-date-rule', "(?<!{$b}d){$b}d{4}"],
    ['lines', 'time-rule', "(?<![{$b}d:])"],
    ['lines', 'placeholder-merge', '<{$1}>'],
    ['lines', 'space-collapse', "'/{$b}s+/u'"],
    ['block', 'json-cut-clean', 'if (preg_match(', 'unused'],
    ['text', 'cap-rtrim-removed', 'return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));', 'return mb_strtolower(mb_substr(trim($text), 0, 160));'],
    ['order', 'path-rule-after-filename', 'a-z]', 'preg_replace_callback'],
];

function runSuite(): string
{
    $out = (string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -E "FAILED|Error|Tests:" | sed -E "s/ +[0-9.]+s\$//"');
    $out = trim(preg_replace('/[ \t]+$/m', '', $out));

    return $out === '' ? 'NO OUTPUT (command produced nothing)' : $out;
}

$report = array();
foreach ($mutations as $mutation) {
    $kind = $mutation[0];
    $label = $mutation[1];
    $src = (string) file_get_contents($backup);
    $lines = explode("\n", $src);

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
            $report[] = $label.": NEEDLE MATCHED $hit LINES (expected 1)";
            continue;
        }
        $mutated = implode("\n", $kept);
    } elseif ($kind === 'text') {
        if (substr_count($src, $mutation[2]) !== 1) {
            $report[] = $label.': NEEDLE MATCHED '.substr_count($src, $mutation[2]).' TIMES';
            continue;
        }
        $mutated = str_replace($mutation[2], $mutation[3], $src);
    } elseif ($kind === 'block') {
        $start = null;
        foreach ($lines as $i => $line) {
            if (strpos($line, $mutation[2]) !== false) {
                $start = $i;
                break;
            }
        }
        if ($start === null) {
            $report[] = $label.': BLOCK START NOT FOUND';
            continue;
        }
        $end = null;
        for ($j = $start + 1; $j < count($lines); $j++) {
            if (rtrim($lines[$j]) === '}') {
                $end = $j;
                break;
            }
        }
        if ($end === null) {
            $report[] = $label.': BLOCK END NOT FOUND';
            continue;
        }
        $mutated = implode("\n", array_merge(array_slice($lines, 0, $start), array_slice($lines, $end + 1)));
        $report[] = $label.': (deleted lines '.($start + 1).'-'.($end + 1).')';
    } else {
        $pathIdx = null;
        $cbIdx = null;
        foreach ($lines as $i => $line) {
            if ($pathIdx === null && strpos($line, $mutation[2]) !== false) {
                $pathIdx = $i;
            }
            if ($cbIdx === null && strpos($line, $mutation[3]) !== false) {
                $cbIdx = $i;
            }
        }
        $closeIdx = null;
        for ($j = $cbIdx + 1; $j < count($lines); $j++) {
            if (rtrim($lines[$j]) === ');') {
                $closeIdx = $j;
                break;
            }
        }
        if ($pathIdx === null || $closeIdx === null) {
            $report[] = $label.': ANCHORS NOT FOUND';
            continue;
        }
        $pathLine = array_splice($lines, $pathIdx, 1)[0];
        if ($pathIdx < $closeIdx) {
            $closeIdx--;
        }
        array_splice($lines, $closeIdx + 1, 0, [$pathLine]);
        $mutated = implode("\n", $lines);
        $report[] = $label.": (path rule moved to line ".($closeIdx + 2).', after the callback)';
    }

    if ($mutated === $src) {
        $report[] = $label.': NO-OP';
        continue;
    }
    file_put_contents($target, $mutated);
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    if (strpos($lint, 'No syntax errors') === false) {
        $report[] = '  LINT BROKEN: '.mb_substr($lint, 0, 90);
        copy($backup, $target);
        continue;
    }
    $report[] = '  '.str_replace("\n", "\n  ", runSuite());
    copy($backup, $target);
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate5-result.txt', $text);
echo $text;
