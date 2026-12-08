<?php
/**
 * Mixed-script scanner: CJK/kana/hangul/thai/latin glue inside Arabic words.
 * usage: php lint/scan-cjk.php [PATH ...]   (no args -> the portal-diagnostics file set)
 */
$default = [
    '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md',
    'docs/superpowers/plans/2026-12-07-portal-diagnostics.md',
    'docs/superpowers/specs/2026-12-06-portal-diagnostics-design.md',
    'app/Support/PortalDiagnostics/ErrorSignature.php',
    'app/Support/PortalDiagnostics/ErrorCatalog.php',
    'app/Support/PortalDiagnostics/LogTailer.php',
    'tests/Feature/PortalDiagnosticsTest.php',
];
$paths = array_slice($argv, 1);
$targets = $paths !== [] ? $paths : $default;

$ranges = '\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}\x{0E00}-\x{0E7F}\x{1000}-\x{109F}';
$cjk = '/['.$ranges.']/u';
// Latin run touching an Arabic LETTER (punctuation like ، ؛ ؟ is excluded on purpose).
// و (U+0648) stays out: «وISO-8601» و«وnginx» كتابة عربية صحيحة، لا خلط نصوص.
$letters = '\x{0620}-\x{063F}\x{0641}-\x{0647}\x{0649}-\x{064A}\x{0650}-\x{0652}\x{0670}-\x{0673}\x{0674}-\x{06D5}\x{06E5}-\x{06E6}';
$glue = '/['.$letters.'][A-Za-z]{2,}|[A-Za-z]{2,}['.$letters.']/u';
// Letters that are not Arabic at all but sit inside Arabic words (Persian/Urdu forms).
$foreign = '/[\x{06CC}\x{06AF}\x{06BA}\x{06BE}\x{06D2}\x{0686}]/u';

$problems = 0;
foreach ($targets as $f) {
    if (!is_file($f)) {
        echo str_pad(basename($f), 34)." MISSING\n";
        $problems++;
        continue;
    }
    $s = (string) file_get_contents($f);
    $hits = [];
    if (preg_match_all($cjk, $s, $m) > 0) {
        foreach ($m[0] as $h) {
            $hits[] = 'CJK '.$h;
        }
    }
    if (preg_match_all($foreign, $s, $mf, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($mf[0] as $h) {
            $line = substr_count(substr($s, 0, $h[1]), "\n") + 1;
            $hits[] = 'non-Arabic letter '.json_encode(mb_substr($s, $h[1], 1)).'@'.$line;
        }
    }
    if (preg_match_all($glue, $s, $m2, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($m2[0] as $h) {
            $line = substr_count(substr($s, 0, $h[1]), "\n") + 1;
            $hits[] = 'glue@'.$line.':'.mb_substr($s, max(0, $h[1] - 12), 34);
        }
    }
    if ($hits === []) {
        echo str_pad(basename($f), 34)." clean\n";
        continue;
    }
    $problems += count($hits);
    echo str_pad(basename($f), 34).' '.count($hits)." issue(s)\n";
    foreach (array_slice(array_count_values($hits), 0, 12, true) as $hit => $n) {
        echo '   x'.$n.' '.$hit."\n";
    }
}
echo $problems === 0 ? "ALL CLEAN\n" : "total issues: $problems\n";
exit($problems === 0 ? 0 : 1);
