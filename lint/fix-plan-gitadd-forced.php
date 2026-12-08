<?php
// Plan N7 fix: the shared test file is git-ignored (.gitignore:96 /tests/Feature/*),
// so every commit step must use `git add -f` for it, or the step fails at execution time.
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$s = file_get_contents($plan);

$re = '/git add ([^\n]*?tests\/Feature\/PortalDiagnosticsTest\.php)(?=\n)/';
$count = 0;
$new = preg_replace_callback($re, function (array $m) use (&$count) {
    $count++;
    $list = trim($m[1]);
    $parts = preg_split('/\s+/', $list);
    $app = array_values(array_filter($parts, fn ($p) => strpos($p, 'tests/Feature/') !== 0));
    $out = '';
    if ($app !== []) {
        $out .= 'git add '.implode(' ', $app)." &&\n";
    }

    return $out.'git add -f tests/Feature/PortalDiagnosticsTest.php';
}, $s);

file_put_contents($plan, $new);
printf("patched %d commit step(s); md5=%s size=%d\n", $count, md5_file($plan), filesize($plan));
preg_match_all('/^\s*git add.*$/m', $new, $mm);
foreach ($mm[0] as $line) {
    echo trim($line), "\n";
}
