<?php
// مصفوفة طفرات Task 2 (جولة 3). القاعدة: السطر المطبوع هو اسم الاختبار الساقط حرفيًا كما
// أعاده PHPUnit، أو "no failure lines" إن مرّت الحزمة كاملة. لا إسناد يُستنتج من قراءة الكود.
$target = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = 'lint/es-mutate4-backup.php';
copy($target, $backup);

$b = "\x5c"; // شرطة مائلة خلفية واحدة، بلا التباس الاقتباس
$guard = "(?!{$b}{$b}{$b}{$b}/|/)";

// kind: line = احذف كل سطر يحمل الإبرة (تعطيل قاعدة كاملة) | text = استبدال نصّي | order = نقل
$mutations = [
    ['line', 'path-root-rule', '(?:var|usr|www|home|tmp|root|proc)'],
    ['line', 'url-and-root-path-line', "preg_replace('#[a-z]:"],
    ['line', 'json-object-removal', '[^{}]'],
    ['text', 'json-tail-cut', 'PREG_OFFSET_CAPTURE) === 1', 'PREG_OFFSET_CAPTURE) === 0'],
    ['line', 'iso-8601-rule', "[T ]{$b}d{2}:{$b}d{2}"],
    ['line', 'partial-date-rule', "(?<!{$b}d)"],
    ['line', 'time-rule', "(?<![{$b}d:])"],
    ['line', 'ip-rule', "(?:{$b}.d{1,3}){3}"],
    ['line', 'uuid-rule', '{8}-(?:[0-9a-f]{4}-){3}'],
    ['line', 'hash-rule', '(?=[a-f0-9]*[0-9])'],
    ['line', 'digits-rule', '{3,}'],
    ['line', 'placeholder-merge', '(?: +<'],
    ['line', 'connection-tail-rule', 'Connection:'],
    ['text', 'url-guard-removed', $guard, ''],
    ['text', 'filename-always-folds', "\$volatile ? '<path>' : \$match[0]", "'<path>'"],
    ['text', 'filename-never-folds', "\$volatile ? '<path>' : \$match[0]", '$match[0]'],
    ['text', 'marker-order', "'⚠️', '⚠'", "'⚠', '⚠️'"],
    ['text', 'code-padding-removed', "str_pad(dechex(crc32(\$normalized)), 4, '0', STR_PAD_LEFT)", 'dechex(crc32($normalized))'],
    ['text', 'cap-rtrim-removed', 'return rtrim(mb_strtolower', 'return mb_strtolower'],
    ['text', 'signature-cap-raised', '0, 160', '0, 100000'],
    ['order', 'path-rule-after-filename', 'a-z]', 'preg_replace_callback'],
];

$report = array();
foreach ($mutations as $mutation) {
    $kind = $mutation[0];
    $label = $mutation[1];
    $orderNote = '';
    $src = (string) file_get_contents($backup);
    $lines = explode("\n", $src);

    if ($kind === 'line') {
        $kept = array();
        foreach ($lines as $line) {
            if (strpos($line, $mutation[2]) === false) {
                $kept[] = $line;
            }
        }
        $mutated = implode("\n", $kept);
    } elseif ($kind === 'text') {
        $mutated = str_replace($mutation[2], $mutation[3], $src);
    } else {
        $pathIdx = null;
        $callbackIdx = null;
        foreach ($lines as $i => $line) {
            if ($pathIdx === null && strpos($line, $mutation[2]) !== false) {
                $pathIdx = $i;
            }
            if ($callbackIdx === null && strpos($line, $mutation[3]) !== false) {
                $callbackIdx = $i;
            }
        }
        if ($pathIdx === null || $callbackIdx === null) {
            $report[] = $label.': ANCHORS NOT FOUND';
            continue;
        }
        $pathLine = array_splice($lines, $pathIdx, 1)[0];
        $insertAt = $callbackIdx;
        for ($j = $callbackIdx; $j < count($lines); $j++) {
            if (rtrim($lines[$j]) === ');') {
                $insertAt = $j;
                break;
            }
        }
        if ($pathIdx < $insertAt) {
            $insertAt--;
        }
        array_splice($lines, $insertAt + 1, 0, [$pathLine]);
        $mutated = implode("\n", $lines);
        $newIdx = 0;
        foreach ($lines as $i => $line) {
            if (strpos($line, 'a-z]') !== false) {
                $newIdx = $i + 1;
            }
        }
        $orderNote = ' [path-rule line now at '.$newIdx.', callback ended near '.($insertAt + 2).']';
    }

    if ($mutated === $src) {
        $report[] = $label.': NO-OP (needle not found)';
        continue;
    }
    file_put_contents($target, $mutated);
    $lint = trim((string) shell_exec('php -l '.$target.' 2>&1'));
    if (strpos($lint, 'No syntax errors') === false) {
        $report[] = $label.": LINT BROKEN (".mb_substr($lint, 0, 70).')';
        copy($backup, $target);
        continue;
    }
    $out = (string) shell_exec('php artisan test --filter=PortalDiagnosticsTest 2>&1 | grep -E "FAILED|^Tests:" | sed -E "s/ +[0-9.]+s\$//" | head -8');
    $report[] = $label.':'.($orderNote !== '' ? $orderNote."\n" : '').(trim($out) === '' ? ' no failure lines' : "\n".$out);
    copy($backup, $target);
}

copy($backup, $target);
$report[] = 'restored: '.(file_get_contents($target) === file_get_contents($backup) ? 'IDENTICAL' : 'DIRTY');
$text = implode("\n", $report)."\n";
file_put_contents('lint/es-mutate4-result.txt', $text);
echo $text;
