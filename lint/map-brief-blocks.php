<?php
// Map the fenced php blocks of a task brief to their step headings and file targets.
$brief = $argv[1] ?? '.superpowers/sdd/2026-12-07-portal-diagnostics/task-6-brief.md';
$b = file($brief);
$in = false;
$n = 0;
$start = 0;
$len = 0;
$head = '';
foreach ($b as $i => $l) {
    $t = trim($l);
    if (preg_match('/^- \[ \] \*\*(Step \d+[^*]*)\*\*/', $t, $m)) {
        $head = $m[1];
    }
    if (strpos($t, 'Create:') === 0 || strpos($t, 'Modify:') === 0 || strpos($t, 'Test:') === 0) {
        echo 'FILE: '.$t."\n";
    }
    if ($t === '```php') {
        $in = true;
        $n++;
        $start = $i + 1;
        $len = 0;
        continue;
    }
    if ($in && $t === '```') {
        $in = false;
        printf("BLOCK %d: brief lines %d-%d (%d code lines) under [%s]\n    first: %s\n",
            $n, $start, $i, $len, $head, mb_substr(trim($b[$start]), 0, 80));
        continue;
    }
    if ($in) {
        $len++;
    }
}
