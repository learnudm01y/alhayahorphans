<?php
$f = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = (string) file_get_contents($f);
$s = preg_replace('/\x{6837}\x{4f8b} /u', '', $s, 1, $c1);                 // CJK slip
$s = str_replace('blocke by', 'blocked by', $s, $c2);
$s = preg_replace('/\x{0645}\x{0648}\x{062C}\x{0628}\x{0629}/u', 'موجبات', $s, 1, $c3);
$s = preg_replace('/\x{4e00}-\x{9fff}/u', '', $s, -1, $c4);               // any residual CJK
file_put_contents($f, $s);
echo "c1=$c1 c2=$c2 c3=$c3 c4=$c4 cjk-left=".(preg_match_all('/[\x{4e00}-\x{9fff}]/u', $s))."\n";
