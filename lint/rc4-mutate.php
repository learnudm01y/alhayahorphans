<?php
// rc4 mutation matrix: each row disables exactly ONE condition of the delivered rule (or one
// assertion pin) in the tree file, runs ONLY the 20 Task-2 tests by name filter, restores from
// lint/rc4-fixed.php, and attests md5. Literal per-run output saved to lint/rc4-mut/<name>.txt.
$root = 'E:/laragon/www/alhayahorphans55';
$target = $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
$fixed = $root.'/lint/rc4-fixed.php';
$pristine = file_get_contents($fixed);
$names = trim(file_get_contents($root.'/lint/rc4-task2-names.txt'));
@mkdir($root.'/lint/rc4-mut');

$cand = "'#(?<![a-z])\\d{2,}|_\\d|\\d{4,}#i'";

$cases = [
    // name => [search, replace]
    'loose-digit-back' => [$cand, "'#\\d#'"],
    'digit-cond-off' => [
        '$volatile = strpbrk($match[0], \'/\\\\\\\') !== false || preg_match(#(?<![a-z])\d{2,}|_\d|\d{4,}#i\x27, $match[0]) === 1;',
        '',
    ],
    'lookbehind-off' => [$cand, "'#\\d{2,}|_\\d|\\d{4,}#i'"],
    'under-digit-off' => [$cand, "'#(?<![a-z])\\d{2,}|\\d{4,}#i'"],
    'four-digit-off' => [$cand, "'#(?<![a-z])\\d{2,}|_\\d#i'"],
    'always-folds' => [$cand, "'#\\d#'.'] === 0 ? true : \'\'' /*unused*/"],
    'normalize-empty' => [
        'return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));',
        "return '';",
    ],
];

// digit-cond-off and always-folds need whole-line surgery
$volatileLine = "                \$volatile = strpbrk(\$match[0], '/\\\\\\\\') !== false || preg_match('(?<![a-z])\\d{2,}|_\\d|\\d{4,}#i', \$match[0]) === 1;";

$summary = [];
foreach ($cases as $label => [$search, $replace]) {
    if ($label === 'digit-cond-off') {
        $new = preg_replace('/^\s*\$volatile = strpbrk.*$/m',
            "                \$volatile = strpbrk(\$match[0], '/\\\\\\\\') !== false;", $pristine, 1, $count);
    } elseif ($label === 'always-folds') {
        $new = preg_replace('/^\s*\$volatile = strpbrk.*$/m',
            '                $volatile = true;', $pristine, 1, $count);
    } else {
        if (substr_count($pristine, $search) !== 1) {
            $summary[] = sprintf('%-16s ANCHOR-NOT-UNIQUE count=%d', $label, substr_count($pristine, $search));
            continue;
        }
        $new = str_replace($search, $replace, $pristine);
        $count = 1;
    }
    if ($count !== 1) { $summary[] = sprintf('%-16s ANCHOR-NOT-UNIQUE', $label); continue; }
    file_put_contents($target, $new);
    $lint = []; exec('php -l '.escapeshellarg($target).' 2>&1', $lint, $lc);
    if ($lc !== 0) { $summary[] = sprintf('%-16s LINT-FAIL', $label); copy($fixed, $target); continue; }
    $out = [];
    exec('cd '.escapeshellarg($root).' && php artisan test "--filter=/('.$names.')/" 2>&1', $out);
    $text = implode("\n", $out);
    file_put_contents($root.'/lint/rc4-mut/'.$label.'.txt', $text);
    $failed = [];
    foreach ($out as $l) { if (preg_match('/FAILED/', $l)) { $failed[] = trim(preg_replace('/\s{2,}/', ' ', $l)); } }
    $tests = '';
    foreach ($out as $l) { if (strpos($l, 'Tests:') !== false) { $tests = trim(preg_replace('/\s{2,}/', ' ', $l)); } }
    $summary[] = sprintf("%-16s %s%s%-16s %s", $label,
        $failed ? 'drops: '.count($failed).PHP_EOL : 'GREEN (no test drops)'.PHP_EOL,
        '', $tests,
        $failed ? PHP_EOL.'                 '.implode(PHP_EOL.'                 ', array_map(
            static fn (string $l): string => preg_replace('/.*FAILED\s*\*?\s*/', '', $l), $failed)) : '');
    copy($fixed, $target);
    $summary[] = '                 restored: '.(md5_file($target) === md5_file($fixed) ? 'IDENTICAL' : 'MISMATCH');
}
echo implode(PHP_EOL, $summary).PHP_EOL;
echo 'tree-at-end: '.(md5_file($target) === md5_file($fixed) ? 'IDENTICAL to rc4-fixed' : 'MISMATCH').PHP_EOL;
