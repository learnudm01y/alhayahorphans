<?php
$f = '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix2-report.md';
$s = (string) file_get_contents($f);
$s = preg_replace('/\x{6837}\x{4f8b}/u', 'مثال', $s, 1, $c1);
$s = str_replace('Global Constraints', 'قيود الخطة العامّة', $s, $c2);
$s = preg_replace('/\x{0645}\x{0648}\x{062C}\x{0628}\x{0629}/u', 'موجبات', $s, 1, $c3);
file_put_contents($f, $s);
echo "c1=$c1 c2=$c2 c3=$c3\n";
echo 'cjk-left: '.(preg_match('/\x{4e00}-\x{9fff}/u', $s) ? 'YES' : 'no')."\n";
