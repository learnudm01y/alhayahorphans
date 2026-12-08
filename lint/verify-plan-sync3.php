<?php
// Proof that §Task 2 blocks in the plan are byte-identical to the shipped files.
// The tests slice is BOUNDED at the first Task 3+ marker so later appends never read as drift.

$plan = explode("\n", (string) file_get_contents('docs/superpowers/plans/2026-12-07-portal-diagnostics.md'));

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
$planTests = implode("\n", array_slice($plan, $i + 1, $j - $i - 1));

$k = $j + 1;
while (trim($plan[$k]) !== '```php') {
    $k++;
}
$m = $k + 1;
while (trim($plan[$m]) !== '```') {
    $m++;
}
$planClass = rtrim(implode("\n", array_slice($plan, $k + 1, $m - $k - 1)));

$testsFile = explode("\n", (string) file_get_contents('tests/Feature/PortalDiagnosticsTest.php'));
$s = null;
foreach ($testsFile as $x => $line) {
    if (strpos($line, 'test_signature_code_is_stable_across_days_and_numbers') !== false) {
        $s = $x;
        break;
    }
}
if ($s === null) {
    fwrite(STDERR, "TASK 2 FIRST TEST NOT FOUND\n");
    exit(1);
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
$realTests = rtrim(implode("\n", array_slice($testsFile, $s, $last - $s + 1)));

// Two verdicts: verbatim containment (append/trim safe) and strict equality (at-rest only).
$src = (string) file_get_contents('app/Support/PortalDiagnostics/ErrorSignature.php');
$hay = implode("\n", $testsFile);
$AT_REST_ES = '0b4f46b07434be8f2a8f481b72beedde';
$md5 = md5($src);
echo 'ErrorSignature md5: '.$md5.($md5 === $AT_REST_ES ? ' (at rest)' : " (MUTATION IN FLIGHT — reviewer is editing this file)\n");
echo 'class verbatim-in-plan: '.(strpos($src, $planClass) !== false ? 'YES' : 'NO')."\n";
echo 'tests verbatim-in-file: '.(strpos($hay, $planTests) !== false ? 'YES' : 'NO')."\n";
echo 'class identical: '.(rtrim($src) === $planClass ? 'YES' : 'NO')."\n";
echo 'tests identical: '.($planTests === $realTests ? 'YES' : 'NO')."\n";
echo 'tests window: real file line '.($s + 1).' .. '.($last + 1).' (cap at '.($cap + 1).")\n";

if ($planTests !== $realTests) {
    $pl = explode("\n", $planTests);
    $rl = explode("\n", $realTests);
    echo 'plan lines '.count($pl).' vs real '.count($rl)."\n";
    for ($z = 0; $z < min(count($pl), count($rl)); $z++) {
        if ($pl[$z] !== $rl[$z]) {
            echo 'first diff at '.($z + 1)."\n  plan: ".json_encode($pl[$z])."\n  real: ".json_encode($rl[$z])."\n";
            break;
        }
    }
}

echo 'plan cjk: '.(preg_match('/[\x{4e00}-\x{9fff}]/u', implode("\n", $plan)) ? 'FOUND' : 'none')."\n";
