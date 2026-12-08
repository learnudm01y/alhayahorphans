<?php
// Cite audit: the round-3 report listed six evidence files but its own prose used seven.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix3-report.md';
$s = file_get_contents($p);

$before = substr_count($s, 'es-mutate8-result.txt');

$s = str_replace('`-7` و`-9`', '`-7` و`-8` و`-9`', $s, $prose);
$s = str_replace('`lint/es-mutate7-result.txt`, `lint/es-mutate9-result.txt`',
    '`lint/es-mutate7-result.txt`, `lint/es-mutate8-result.txt`, `lint/es-mutate9-result.txt`', $s, $list);

file_put_contents($p, $s);
printf("replacements: prose=%d list=%d | mutate8 citations before=%d after=%d\n",
    $prose, $list, $before, substr_count($s, 'es-mutate8-result.txt'));
printf("report md5: %s size=%d\n", md5_file($p), filesize($p));
