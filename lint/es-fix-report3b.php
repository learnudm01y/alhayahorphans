<?php
$path = '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix3-report.md';
$src = (string) file_get_contents($path);
$src = preg_replace('/^connection-tail-rule[^\n]*$/m', 'connection-tail-rule      FAILED normalization collapses ids paths ips and sql', $src, 1);
file_put_contents($path, $src);
foreach (explode("\n", (string) file_get_contents($path)) as $line) {
    if (strpos($line, 'connection-tail-rule') !== false) {
        echo 'MEASURED ROW: '.$line."\n";
    }
}
