<?php
// Repair the two self-inflicted defects inside the ledger block I just appended.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);

$pairs = [
    // The $level variable was interpolated away by the double-quoted builder string.
    'يشتقّ الخطورة من  أصلًا' => 'يشتقّ الخطورة من وسيط المستوى أصلًا',
    // Quoting the raw CJK heading re-introduced exactly what the scanner flags.
    'عنوان `自检` في هذا السجل صار' => 'عنوانًا فيه حرفان صينيان في هذا السجل صرتُ',
];
foreach ($pairs as $a => $b) {
    $n = substr_count($s, $a);
    $s = str_replace($a, $b, $s);
    printf("replace hits=%d : %s\n", $n, json_encode(mb_substr($a, 0, 24)));
}
file_put_contents($p, $s);
printf("remaining CJK in ledger: %d\n", preg_match_all('/[\x{4e00}-\x{9fff}]/u', $s));
printf("ledger md5=%s size=%d\n", md5_file($p), filesize($p));
