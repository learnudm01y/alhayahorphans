<?php
// يطبع كل محرف خارج العربية والإنجليزية مع سياقه، لاصطياد اللغات المخلوطة.
$files = [
    '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md',
    '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix2-report.md',
    '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix1-report.md',
    'docs/superpowers/plans/2026-12-07-portal-diagnostics.md',
    'app/Support/PortalDiagnostics/ErrorSignature.php',
    'tests/Feature/PortalDiagnosticsTest.php',
];
$allowed = '/[\p{Arabic}\p{Latin}\p{N}\p{P}\p{Zs}\n]/u';
foreach ($files as $f) {
    $s = (string) file_get_contents($f);
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    $hits = [];
    foreach ($chars as $i => $ch) {
        if (preg_match($allowed, $ch) === 1) {
            continue;
        }
        $around = implode('', array_slice($chars, max(0, $i - 14), 28));
        $hits['U+'.strtoupper(dechex(mb_ord($ch))).'  '.preg_replace('/\s+/u', ' ', $around)] =
            ($hits['U+'.strtoupper(dechex(mb_ord($ch))).'  '.preg_replace('/\s+/u', ' ', $around)] ?? 0) + 1;
    }
    echo $f.' => '.array_sum($hits)." odd chars, ".count($hits)." kinds\n";
    $n = 0;
    foreach ($hits as $k => $c) {
        if (++$n > 10) {
            echo "   ...\n";
            break;
        }
        echo '   x'.$c.'  '.$k."\n";
    }
}
