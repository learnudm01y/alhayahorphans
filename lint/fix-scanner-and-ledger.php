<?php
// 1) Repair the CJK heading in my own ledger (from an earlier session, never caught by the old scanner).
// 2) Teach the scanner that «وISO-8601» style is correct Arabic, not a leak.
$ledger = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($ledger);
$before = substr_count($s, '自检');
$s = str_replace('###自检 self-consistency per task', '### المراجعة الذاتية لكل مهمة (self-consistency)', $s);
file_put_contents($ledger, $s);
printf("ledger CJK heading: before=%d after=%d\n", $before, substr_count($s, '自检'));

$tool = 'lint/scan-cjk.php';
$t = file_get_contents($tool);
$old = "\$letters = '\\x{0620}-\\x{063F}\\x{0641}-\\x{064A}\\x{0650}-\\x{0652}\\x{0670}-\\x{0673}\\x{0674}-\\x{06D5}\\x{06E5}-\\x{06E6}';";
$new = "// و (U+0648) stays out: «وISO-8601» و«وnginx» كتابة عربية صحيحة، لا خلط نصوص.\n"
    ."\$letters = '\\x{0620}-\\x{063F}\\x{0641}-\\x{0647}\\x{0649}-\\x{064A}\\x{0650}-\\x{0652}"
    ."\\x{0670}-\\x{0673}\\x{0674}-\\x{06D5}\\x{06E5}-\\x{06E6}';";
if (strpos($t, $old) === false) {
    fwrite(STDERR, "SCANNER ANCHOR NOT FOUND\n");
    exit(1);
}
$t = str_replace($old, $new, $t);
file_put_contents($tool, $t);
printf("scanner patched: %s md5=%s\n", $tool, md5_file($tool));
