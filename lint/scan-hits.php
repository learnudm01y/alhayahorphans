<?php
// Print the exact matched substrings + their full lines so each hit can be judged, not guessed.
$targets = [
    '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md',
    'docs/superpowers/plans/2026-12-07-portal-diagnostics.md',
    'docs/superpowers/specs/2026-12-06-portal-diagnostics-design.md',
    'app/Support/PortalDiagnostics/ErrorSignature.php',
    'tests/Feature/PortalDiagnosticsTest.php',
];
$letters = '\x{0620}-\x{063F}\x{0641}-\x{064A}\x{0650}-\x{0652}\x{0670}-\x{0673}\x{0674}-\x{06D5}\x{06E5}-\x{06E6}';
$pats = [
    'CJK' => '/[\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]/u',
    'glue' => '/['.$letters.'][A-Za-z]{2,}|[A-Za-z]{2,}['.$letters.']/u',
];
foreach ($targets as $f) {
    $lines = file($f);
    foreach ($lines as $n => $line) {
        foreach ($pats as $name => $p) {
            if (preg_match_all($p, $line, $mm)) {
                printf("%s:%d [%s] %s\n   full: %s\n", basename($f), $n + 1, $name,
                    implode(' | ', $mm[0]), rtrim(mb_substr($line, 0, 110)));
            }
        }
    }
}
