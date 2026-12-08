<?php
$plan = explode("\n", (string) file_get_contents('docs/superpowers/plans/2026-12-07-portal-diagnostics.md'));
$i = null;
foreach ($plan as $x => $l) {
    if (strpos($l, '### Task 2:') !== false) {
        $i = $x;
        break;
    }
}
$fences = array();
for ($x = $i; $x < count($plan) && count($fences) < 4; $x++) {
    if (trim($plan[$x]) === '```php' || trim($plan[$x]) === '```') {
        $fences[] = $x;
    }
}
echo 'fence lines: '.json_encode(array_map(fn ($f) => $f + 1, $fences))."\n";
$planClass = implode("\n", array_slice($plan, $fences[2] + 1, $fences[3] - $fences[2] - 1));
$real = rtrim((string) file_get_contents('app/Support/PortalDiagnostics/ErrorSignature.php'), "\n");
echo 'class identical: '.($planClass === $real ? 'YES' : 'NO')."\n";
$pl = explode("\n", $planClass);
$rl = explode("\n", $real);
echo 'plan lines '.count($pl).' real '.count($rl)."\n";
$shown = 0;
for ($z = 0; $z < max(count($pl), count($rl)) && $shown < 5; $z++) {
    $a = $pl[$z] ?? '<none>';
    $b = $rl[$z] ?? '<none>';
    if ($a !== $b) {
        echo 'diff at '.($z + 1)."\n  plan: ".json_encode($a)."\n  real: ".json_encode($b)."\n";
        $shown++;
    }
}
