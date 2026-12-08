<?php
// Task 3 parity: plan §Task 2-shape blocks (tests, then class) vs the shipped files.
// Generic fence-pair extraction bounded by the task headings, append-safe.

$planPath = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$plan = explode("\n", (string) file_get_contents($planPath));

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
if ($head < 0) {
    fwrite(STDERR, "TASK 3 HEADING NOT FOUND\n");
    exit(1);
}

$fences = [];
for ($i = $head; $i < $next; $i++) {
    $t = trim($plan[$i]);
    if ($t === '```php' || $t === '```') {
        $fences[] = $i;
    }
}
echo 'task3 window: '.($head + 1).'..'.$next.' | fences: '
    .implode(', ', array_map(static fn ($f) => $f + 1, $fences))."\n";
if (count($fences) < 4) {
    fwrite(STDERR, "EXPECTED >= 2 PHP FENCE PAIRS (tests, class)\n");
    exit(1);
}

$block = static function (int $open, int $close) use ($plan): string {
    return rtrim(implode("\n", array_slice($plan, $open + 1, $close - $open - 1)));
};
$planTests = $block($fences[0], $fences[1]);
$planClass = $block($fences[2], $fences[3]);

$src = rtrim((string) file_get_contents('app/Support/PortalDiagnostics/ErrorCatalog.php'));
$testsFile = (string) file_get_contents('tests/Feature/PortalDiagnosticsTest.php');

echo 'class identical: '.($planClass === $src ? 'YES' : 'NO')."\n";
echo 'class verbatim-in-file: '.(strpos($src, $planClass) !== false ? 'YES' : 'NO')."\n";
echo 'tests verbatim-in-file: '.(strpos($testsFile, $planTests) !== false ? 'YES' : 'NO')."\n";

if ($planClass !== $src) {
    $pl = explode("\n", $planClass);
    $rl = explode("\n", $src);
    echo 'plan class lines '.count($pl).' | file lines '.count($rl)."\n";
    for ($z = 0; $z < min(count($pl), count($rl)); $z++) {
        if ($pl[$z] !== $rl[$z]) {
            echo 'first diff at '.($z + 1)."\n  plan: ".json_encode($pl[$z])."\n  file: ".json_encode($rl[$z])."\n";
            break;
        }
    }
}

printf("rows in file: %d\n", substr_count($src, 'self::row('));
printf("rows in plan block: %d\n", substr_count($planClass, 'self::row('));
echo 'ErrorSignature md5: '.md5_file('app/Support/PortalDiagnostics/ErrorSignature.php')
    .(md5_file('app/Support/PortalDiagnostics/ErrorSignature.php') === '2a7ad48caa6166d14ebaa79eb06ad608'
        ? " (at rest)\n" : " (MUTATION IN FLIGHT)\n");
echo 'ErrorCatalog md5: '.md5_file('app/Support/PortalDiagnostics/ErrorCatalog.php')."\n";
