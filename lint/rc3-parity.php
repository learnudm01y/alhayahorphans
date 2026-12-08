<?php
// Task2 plan/tree parity probe (read-only).
$plan = file_get_contents('E:/laragon/www/alhayahorphans55/docs/superpowers/plans/2026-12-07-portal-diagnostics.md');
$lines = explode("\n", $plan);
$start = null; $end = null;
foreach ($lines as $i => $l) {
    if (str_starts_with($l, '### Task 2:')) $start = $i;
    elseif ($start !== null && str_starts_with($l, '### Task 3:')) { $end = $i - 1; break; }
}
echo "section lines: ".($start + 1)." .. ".($end + 1)."\n";
$section = implode("\n", array_slice($lines, $start, $end - $start + 1));

// fence structure audit
$fences = [];
$inFence = false; $lang = null; $buf = []; $blocks = [];
foreach (array_slice($lines, $start, $end - $start + 1) as $idx => $l) {
    if (preg_match('/^```(.*)$/', $l, $m)) {
        if (!$inFence) { $inFence = true; $lang = trim($m[1]); $buf = []; $openAt = $idx; }
        else { $inFence = false; $blocks[] = ['lang' => $lang, 'start' => $start + $idx + 1, 'open' => $start + $openAt + 1, 'body' => implode("\n", $buf)]; }
    } elseif ($inFence) { $buf[] = $l; }
    else {
        // text outside fences that looks like orphaned PHP code
        if (preg_match('/^\s*(final class|namespace |\}|\$text = |\/\*\*|\* )/', $l) && !preg_match('/^[-*|>]/', $l)) {
            echo "OUTSIDE-FENCE PHP-ISH at plan line ".($start + $idx + 1).": ".$l."\n";
        }
    }
}
echo "open fences at end: ".($inFence ? 'YES-UNCLOSED' : 'no')."\n";
echo "block count: ".count($blocks)."\n";
foreach ($blocks as $b) {
    echo "  block lang=".($b['lang'] ?: '(none)')." fence@{$b['open']}..{$b['start']} bodyLines=".substr_count($b['body'], "\n")."\n";
}

$testCode = ''; $classCode = ''; $phpBlocks = [];
foreach ($blocks as $b) {
    if ($b['lang'] === 'php') { $phpBlocks[] = $b; }
}
echo "php blocks: ".count($phpBlocks)."\n";
foreach ($phpBlocks as $k => $b) {
    $head = mb_substr(strstr($b['body'], "\n", true) ?: $b['body'], 0, 60);
    echo "  php#$k fence@{$b['open']}..{$b['start']} firstline=".$head."\n";
}
// class block = the php block that begins with <?php
foreach ($phpBlocks as $b) { if (str_starts_with(ltrim($b['body']), '<?php')) $classCode = $b['body']."\n"; }
// test block(s) = php blocks containing 'public function test_'
$testBlockBody = '';
foreach ($phpBlocks as $b) { if (str_contains($b['body'], 'public function test_')) $testBlockBody .= $b['body']."\n"; }

$shipClass = file_get_contents('E:/laragon/www/alhayahorphans55/app/Support/PortalDiagnostics/ErrorSignature.php');
$shipTest = file_get_contents('E:/laragon/www/alhayahorphans55/tests/Feature/PortalDiagnosticsTest.php');
echo "\nCLASS parity: ".($classCode === $shipClass ? 'BYTE-IDENTICAL' : 'DIFFERS')."\n";
if ($classCode !== $shipClass) {
    echo "plan bytes=".strlen($classCode)." ship bytes=".strlen($shipClass)."\n";
    $cl = explode("\n", $classCode); $sl = explode("\n", $shipClass);
    for ($i = 0; $i < max(count($cl), count($sl)); $i++) {
        if (($cl[$i] ?? '<eof>') !== ($sl[$i] ?? '<eof>')) { echo "first diff line $i:\n  plan: ".$cl[$i]."\n  ship: ".$sl[$i]."\n"; break; }
    }
}
// test methods block must be a contiguous substring of the shipped file
$needle = $testBlockBody;
echo "TEST block bytes=".strlen($needle)."\n";
$pos = strpos($shipTest, rtrim($needle, "\n"));
echo "TEST block present in shipped file contiguously: ".($pos === false ? 'NO' : 'YES at byte '.$pos)."\n";
if ($pos === false) {
    // try block without trailing newline handling
    $alt = $testBlockBody;
    echo "attempting line-level diff of block vs tail of shipped test file\n";
    $bl = explode("\n", rtrim($alt, "\n"));
    $sh = explode("\n", rtrim($shipTest, "\n"));
    // shipped methods start at first '    public function test_signature_code_is_stable'
    $off = null;
    foreach ($sh as $i => $l) if (str_contains($l, 'test_signature_code_is_stable_across_days')) { $off = $i; break; }
    echo "shipped method region starts at line ".($off + 1)."\n";
    $region = implode("\n", array_slice($sh, $off, count($bl)));
    echo "region == block ? ".($region === implode("\n", $bl) ? 'YES' : 'NO')."\n";
    if ($region !== implode("\n", $bl)) {
        $a = explode("\n", implode("\n", $bl)); $b2 = explode("\n", $region);
        for ($i = 0; $i < max(count($a), count($b2)); $i++) {
            if (($a[$i] ?? '<eof>') !== ($b2[$i] ?? '<eof>')) {
                echo "first diff at method-relative line $i:\n  plan: ".($a[$i] ?? '<eof>')."\n  ship: ".($b2[$i] ?? '<eof>')."\n";
                break;
            }
        }
    }
}

// expected counters
preg_match_all('/Expected:.*$/mu', $section, $mm);
foreach ($mm[0] as $l) echo "counter line: ".trim($l)."\n";

// count actual Task2 tests
preg_match_all('/public function (test_\w+)/', $testBlockBody, $n);
echo "methods in plan Task2 test block: ".count($n[1])."\n";
preg_match_all('/public function (test_\w+)/', $shipTest, $all);
echo "methods in shipped test file: ".count($all[1])."\n";
