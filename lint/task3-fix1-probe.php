<?php
/**
 * Task 3 fix-round 1 probe (scratch): which catalog row wins for the two pinning inputs.
 * Inputs are extracted from tests/Feature/PortalDiagnosticsTest.php so the measured string
 * is byte-identical to the shipped one (no Arabic retyping here).
 */
require 'app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$tests = file_get_contents('tests/Feature/PortalDiagnosticsTest.php');

// take the first single-quoted payload of the provider row (ASCII-only logic)
$line = '';
foreach (explode("\n", $tests) as $l) {
    if (strpos($l, "'update_chunk_alt'") !== false) {
        $line = $l;
        break;
    }
}
$sample = null;
if ($line !== '') {
    $from = strpos($line, "'");
    $to = strpos($line, "'", $from + 1);
    $sample = substr($line, $from + 1, $to - $from - 1);
}

preg_match('/\$raw = \'(.*?)\';/', $tests, $m2) || fwrite(STDERR, "raw line not found\n");
$raw = $m2[1] ?? null;

$entries = ErrorCatalog::entries();
printf("rows total: %d\n\n", count($entries));

foreach ([['provider sample', $sample, 'WARNING', 'portal'], ['raw ERROR line', $raw, 'ERROR', 'server']] as [$label, $in, $level, $fam]) {
    echo "== $label\n";
    echo '   input: '.json_encode($in, JSON_UNESCAPED_UNICODE)."\n";
    $winner = null;
    foreach ($entries as $i => $e) {
        $r = @preg_match($e['pattern'], $in);
        if ($r === 1) {
            $winner = $i + 1;
            printf(
                "   FIRST MATCH row %d pattern=%s family=%s severity=%s title=%s\n",
                $i + 1,
                json_encode($e['pattern'], JSON_UNESCAPED_UNICODE),
                $e['family'],
                $e['severity'],
                json_encode($e['title'], JSON_UNESCAPED_UNICODE)
            );
            break;
        }
    }
    if ($winner === null) {
        echo "   no catalog row matched -> fallback branch\n";
    }
    $d = ErrorCatalog::describe($in, $level, $fam);
    printf(
        "   describe(): known=%s family=%s severity=%s cause=%s\n\n",
        var_export($d['known'], true),
        $d['family'],
        $d['severity'],
        json_encode($d['cause'], JSON_UNESCAPED_UNICODE)
    );
}

// every pattern compiles and none matches the empty/random string
$bad = 0;
foreach ($entries as $i => $e) {
    $err = null;
    set_error_handler(static function (int $n, string $m) use (&$err): bool {
        $err = $m;

        return true;
    });
    $empty = @preg_match($e['pattern'], '');
    $random = @preg_match($e['pattern'], 'توقيع لم نره قط 42');
    $null = @preg_match($e['pattern'], "\n");
    restore_error_handler();
    if ($err !== null || $empty !== 0 || $random !== 0 || $null === false) {
        $bad++;
        printf("ROW %d PROBLEM warn=%s empty=%s random=%s\n", $i + 1, $err ?? '-', var_export($empty, true), var_export($random, true));
    }
}
printf("patterns ill-formed or over-greedy: %d / %d\n", $bad, count($entries));
