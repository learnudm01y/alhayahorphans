<?php
// Re-sync §Task 2 fenced blocks in the plan to the tree after fix round 4,
// and update the at-rest md5 constant + the Step 4 counter.
$planPath = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$plan = explode("\n", (string) file_get_contents($planPath));

$tOpen = null;
foreach ($plan as $i => $l) {
    if (strpos($l, '### Task 2:') !== false) {
        $tOpen = $i;
        break;
    }
}
if ($tOpen === null) {
    fwrite(STDERR, "TASK 2 HEADING NOT FOUND\n");
    exit(1);
}

$i = $tOpen;
while (trim($plan[$i]) !== '```php') {
    $i++;
}
$j = $i + 1;
while (trim($plan[$j]) !== '```') {
    $j++;
}
$k = $j + 1;
while (trim($plan[$k]) !== '```php') {
    $k++;
}
$m = $k + 1;
while (trim($plan[$m]) !== '```') {
    $m++;
}

$testsFile = explode("\n", (string) file_get_contents('tests/Feature/PortalDiagnosticsTest.php'));
$s = null;
foreach ($testsFile as $x => $line) {
    if (strpos($line, 'test_signature_code_is_stable_across_days_and_numbers') !== false) {
        $s = $x;
        break;
    }
}
$cap = count($testsFile);
foreach ($testsFile as $x => $line) {
    if ($x > $s && (strpos($line, 'prodSamples') !== false || strpos($line, 'ErrorCatalog') !== false
        || strpos($line, 'test_catalog') !== false || strpos($line, 'test_describe') !== false)) {
        $cap = $x;
        break;
    }
}
$last = min(count($testsFile) - 1, $cap - 1);
while ($last >= 0) {
    $t = trim($testsFile[$last]);
    if ($t === '' || str_starts_with($t, '/**') || str_starts_with($t, '*') || str_starts_with($t, '//')) {
        $last--;
        continue;
    }
    break;
}
$realTests = array_slice($testsFile, $s, $last - $s + 1);
$realClass = explode("\n", rtrim((string) file_get_contents('app/Support/PortalDiagnostics/ErrorSignature.php')));

$new = array_merge(
    array_slice($plan, 0, $i + 1),
    $realTests,
    array_slice($plan, $j, $k - $j + 1),
    $realClass,
    array_slice($plan, $m)
);
$out = implode("\n", $new);

$oldCounter = 'Expected: PASS — 19 اختبارًا هذا Task (الحزمة 27)';
$newCounter = 'Expected: PASS — 20 اختبارًا هذا Task (الحزمة 46 اختبارًا / 256 توكيدًا، مقيس 2026-12-08)';
$counterHits = substr_count($out, $oldCounter);
$out = str_replace($oldCounter, $newCounter, $out);

file_put_contents($planPath, $out);

$verifier = 'lint/verify-plan-sync3.php';
$v = (string) file_get_contents($verifier);
$v = str_replace('2a7ad48caa6166d14ebaa79eb06ad608', md5_file('app/Support/PortalDiagnostics/ErrorSignature.php'), $v);
file_put_contents($verifier, $v);

printf("tests window: %d..%d (%d lines) | class lines: %d | counter replaced: %d\n",
    $s + 1, $last + 1, count($realTests), count($realClass), $counterHits);
printf("plan md5=%s size=%d\n", md5_file($planPath), filesize($planPath));
printf("verifier constant -> %s\n", md5_file('app/Support/PortalDiagnostics/ErrorSignature.php'));
