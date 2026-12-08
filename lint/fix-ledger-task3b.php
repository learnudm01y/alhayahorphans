<?php
// Second attempt: the interpolated $level left its backticks, and the CJK heading kept its ###.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);

$pairs = [
    'يشتقّ الخطورة من `` أصلًا' => 'يشتقّ الخطورة من وسيط المستوى أصلًا',
    'عنوان `###自检` في هذا السجل صار' => 'عنوانًا يحتوي حرفين صينيين في هذا السجل صار',
];
foreach ($pairs as $a => $b) {
    $n = substr_count($s, $a);
    $s = str_replace($a, $b, $s);
    printf("hits=%d : %s\n", $n, json_encode(mb_substr($a, 0, 20), JSON_UNESCAPED_UNICODE));
}
file_put_contents($p, $s);
printf("remaining CJK: %d\n", preg_match_all('/[\x{4e00}-\x{9fff}]/u', $s));
printf("empty-code-span left: %d\n", substr_count($s, 'من `` أصلًا'));
printf("ledger md5=%s size=%d\n", md5_file($p), filesize($p));
