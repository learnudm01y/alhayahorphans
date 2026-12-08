<?php
// Repair driver: §Task 2 Step 3 must hold exactly ONE fenced copy of the shipped class.
// Boundary-driven (no hardcoded offsets): Step 3 heading -> fenced block -> Step 4 heading.

$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$src = 'app/Support/PortalDiagnostics/ErrorSignature.php';

$lines = file($plan);
$class = file($src);
if ($lines === false || $class === false) {
    fwrite(STDERR, "READ FAILED\n");
    exit(1);
}

$idx = fn (array $rows, string $needle) => (static function (array $rows, string $needle) {
    foreach ($rows as $i => $line) {
        if (str_contains($line, $needle)) {
            return $i;
        }
    }
    return -1;
})($rows, $needle);

$task3 = $idx($lines, '### Task 3:');
$step3 = -1;
$step4 = -1;
foreach ($lines as $i => $line) {
    if ($step3 < 0 && $task3 > 0 && $i < $task3 && str_contains($line, '**Step 3: Write `ErrorSignature`**')) {
        $step3 = $i;
    }
    if ($step3 >= 0 && $step4 < 0 && $i > $step3 && str_contains($line, '**Step 4: Run to verify pass**')) {
        $step4 = $i;
    }
}

printf("task3 line: %s\nstep3 line: %s\nstep4 line: %s\n", $task3 + 1, $step3 + 1, $step4 + 1);
if ($task3 < 0 || $step3 < 0 || $step4 < 0) {
    fwrite(STDERR, "ANCHORS NOT FOUND\n");
    exit(1);
}

// Collect fence positions strictly inside the Step 3..Step 4 window.
$fences = [];
for ($i = $step3 + 1; $i < $step4; $i++) {
    if (rtrim($lines[$i]) === '```php' || rtrim($lines[$i]) === '```') {
        $fences[] = $i;
    }
}
echo 'fences in window: '.implode(', ', array_map(static fn ($f) => $f + 1, $fences))."\n";
if (count($fences) < 2) {
    fwrite(STDERR, "EXPECTED AT LEAST ONE PHP FENCE\n");
    exit(1);
}

$open = $fences[0];
$close = $fences[1];
$oldBlock = $close - $open - 1;
$orphan = $step4 - $close - 1;

printf("fenced block lines: %d | between close fence and step4: %d\n", $oldBlock, $orphan);

// Rebuild: heading..open fence, then real class, then close fence, then (blank) .. Step 4 onward.
$out = array_slice($lines, 0, $open + 1);
foreach ($class as $c) {
    $out[] = rtrim($c, "\r\n")."\n";
}
$out[] = "```\n";
$out[] = "\n";
$out = array_merge($out, array_slice($lines, $step4));

file_put_contents($plan, implode('', $out));

// Verify by re-reading.
$again = file($plan);
$reopen = -1;
foreach ($again as $i => $line) {
    if (str_contains($line, '**Step 3: Write `ErrorSignature`**')) {
        $reopen = $i;
        break;
    }
}
$f2 = [];
for ($i = $reopen + 1; $i < count($again); $i++) {
    if (str_contains($again[$i], '**Step 4: Run to verify pass**')) {
        break;
    }
    if (rtrim($again[$i]) === '```php' || rtrim($again[$i]) === '```') {
        $f2[] = $i;
    }
}
$extracted = [];
if (count($f2) >= 2) {
    $extracted = array_map(static fn ($l) => rtrim($l, "\r\n")."\n",
        array_slice($again, $f2[0] + 1, $f2[1] - $f2[0] - 1));
}

echo 'fences after repair: '.implode(', ', array_map(static fn ($f) => $f + 1, $f2))."\n";
echo 'extracted lines: '.count($extracted).' | source lines: '.count($class)."\n";
echo 'class identical: '.($extracted === array_map(static fn ($l) => rtrim($l, "\r\n")."\n", $class) ? 'YES' : 'NO')."\n";

// No stray php outside fences inside the window.
$stray = 0;
for ($i = $f2[count($f2) - 1] + 1; $i < count($again); $i++) {
    if (str_contains($again[$i], '**Step 4: Run to verify pass**')) {
        break;
    }
    if (trim($again[$i]) === '<?php' || str_contains($again[$i], 'final class ErrorSignature')) {
        $stray++;
    }
}
echo "stray class text after fence: $stray\n";
echo 'plan md5: '.md5_file($plan).' size='.filesize($plan)."\n";
