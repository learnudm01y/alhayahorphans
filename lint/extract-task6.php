<?php
// Task 6 extraction: derive block boundaries from the brief's fences, never from hand-typed numbers.
$brief = file('.superpowers/sdd/2026-12-07-portal-diagnostics/task-6-brief.md');

$phpBlocks = [];
$open = null;
foreach ($brief as $i => $line) {
    $trim = trim($line);
    if ($open === null && $trim === '```php') {
        $open = $i;
        continue;
    }
    if ($open !== null && $trim === '```') {
        $phpBlocks[] = [$open + 2, $i]; // code lines, 1-based inclusive
        $open = null;
    }
}
if (count($phpBlocks) !== 4) {
    fwrite(STDERR, 'expected 4 php blocks, got '.count($phpBlocks)."\n");
    exit(1);
}

$slice = static function (array $block) use ($brief): string {
    [$from, $to] = $block;

    return implode('', array_slice($brief, $from - 1, $to - $from + 1));
};

$tests = rtrim($slice($phpBlocks[0]), "\n")."\n\n".rtrim($slice($phpBlocks[1]), "\n")."\n";
$part1 = $slice($phpBlocks[2]);
$part2 = $slice($phpBlocks[3]);

if (strpos($part1, '<?php') !== 0) {
    fwrite(STDERR, "service part 1 does not start with <?php\n");
    exit(1);
}
if (strpos(ltrim($tests), 'public function test_vendor_deprecated_lines_are_noise') !== 0) {
    fwrite(STDERR, "test block 1 does not start where expected\n");
    exit(1);
}

$step = $argv[1] ?? '';
if (!in_array($step, ['tests', 'service'], true)) {
    fwrite(STDERR, "usage: php lint/extract-task6.php tests|service\n");
    exit(1);
}

// --- append the tests before the class-closing brace
$testPath = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($testPath);
if ($step === 'tests' && strpos($src, 'test_vendor_deprecated_lines_are_noise') !== false) {
    fwrite(STDERR, "tests already present — refusing to append twice\n");
    exit(1);
}
$lines = explode("\n", $src);
$close = null;
for ($i = count($lines) - 1; $i >= 0; $i--) {
    if ($lines[$i] === '}') {
        $close = $i;
        break;
    }
}
if ($close === null) {
    fwrite(STDERR, "class-closing brace not found\n");
    exit(1);
}
if ($step === 'tests') {
    $head = rtrim(implode("\n", array_slice($lines, 0, $close)), "\n");
    $out = $head."\n\n".$tests."}\n";
    file_put_contents($testPath, $out);
    printf("tests appended: md5=%s lines=%d\n", md5_file($testPath), substr_count($out, "\n") + 1);
    exit(0);
}

// --- service: part 1 minus its trailing class brace, then part 2 (which carries its own)
$part1Lines = explode("\n", rtrim($part1, "\n"));
$last = end($part1Lines);
if (trim((string) $last) !== '}') {
    fwrite(STDERR, "part 1 does not end with the class brace\n");
    exit(1);
}
array_pop($part1Lines);
$service = implode("\n", $part1Lines)."\n".rtrim($part2, "\n")."\n";
file_put_contents('app/Services/PortalDiagnosticsService.php', $service);
printf("service written: md5=%s lines=%d\n", md5_file('app/Services/PortalDiagnosticsService.php'), substr_count($service, "\n") + 1);
