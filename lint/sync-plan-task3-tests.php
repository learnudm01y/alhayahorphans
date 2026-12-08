<?php
/**
 * Sync §Task 3 Step 1 test block in the plan to the shipped test file.
 * The fix round added one provider row and two methods to the file only; the plan must match.
 */
$planPath = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$testsPath = 'tests/Feature/PortalDiagnosticsTest.php';

$plan = file($planPath);
$tests = file($testsPath);
if ($plan === false || $tests === false) {
    fwrite(STDERR, "READ FAILED\n");
    exit(1);
}

// 1) Locate the plan's Task 3 first php fence pair.
$head = -1;
$next = count($plan);
foreach ($plan as $i => $l) {
    if ($head < 0 && strpos($l, '### Task 3:') !== false) {
        $head = $i;
    } elseif ($head >= 0 && strpos($l, '### Task 4:') !== false) {
        $next = $i;
        break;
    }
}
$fences = [];
for ($i = $head; $i < $next; $i++) {
    $t = rtrim($plan[$i]);
    if ($t === '```php' || $t === '```') {
        $fences[] = $i;
    }
}
if (count($fences) < 2) {
    fwrite(STDERR, "TASK 3 TEST FENCE NOT FOUND\n");
    exit(1);
}
$pOpen = $fences[0];
$pClose = $fences[1];
$planLines = $pClose - $pOpen - 1;

// 2) Locate the shipped region: prodSamples doc-comment .. last new method close.
$start = -1;
foreach ($tests as $i => $l) {
    if (strpos($l, 'public static function prodSamples') !== false) {
        // step back over its doc comment
        $j = $i - 1;
        while ($j >= 0 && strpos(trim($tests[$j]), '/**') === false) {
            $j--;
        }
        $start = $j >= 0 ? $j : $i;
        break;
    }
}
$end = -1;
foreach ($tests as $i => $l) {
    if (strpos($l, 'test_a_raw_error_line_is_not_hijacked_by_a_level_pattern') !== false) {
        $end = $i;
    }
}
if ($start < 0 || $end < 0) {
    fwrite(STDERR, "SHIPPED REGION NOT FOUND (start=$start end=$end)\n");
    exit(1);
}
// Walk to that method's closing brace (4-space indented '}').
$close = -1;
for ($i = $end; $i < count($tests); $i++) {
    if (rtrim($tests[$i]) === '    }') {
        $close = $i;
        break;
    }
}
if ($close < 0) {
    fwrite(STDERR, "METHOD CLOSE NOT FOUND\n");
    exit(1);
}

$region = array_map(static fn ($l) => rtrim($l, "\r\n")."\n", array_slice($tests, $start, $close - $start + 1));
while ($region !== [] && trim($region[count($region) - 1]) === '') {
    array_pop($region);
}

printf("plan block: lines %d..%d (%d lines)\n", $pOpen + 1, $pClose + 1, $planLines);
printf("shipped region: lines %d..%d (%d lines)\n", $start + 1, $close + 1, count($region));

$out = array_slice($plan, 0, $pOpen + 1);
$out = array_merge($out, $region);
$out = array_merge($out, ["```\n"], array_slice($plan, $pClose + 1));
file_put_contents($planPath, implode('', $out));
printf("plan md5=%s size=%d\n", md5_file($planPath), filesize($planPath));
