<?php
// Does the brief and the package carry the same bytes as the tree for both deliverables?
$root = dirname(__DIR__);
$brief = file_get_contents($root.'/.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-brief.md');
$pkg = file_get_contents($root.'/.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-package.md');
$shipC = file_get_contents($root.'/app/Support/PortalDiagnostics/ErrorSignature.php');
$shipT = file_get_contents($root.'/tests/Feature/PortalDiagnosticsTest.php');

function fences(string $md, string $lang): array {
    $out = []; $in = false; $buf = [];
    foreach (explode("\n", $md) as $l) {
        if (preg_match('/^```(.*)$/', $l, $m)) {
            if (!$in) { $in = true; $cur = trim($m[1]); if ($cur !== $lang) { $in = 'skip'; continue; } $buf = []; }
            elseif ($in === true) { $in = false; $out[] = implode("\n", $buf)."\n"; }
            else { $in = false; }
        } elseif ($in === true) { $buf[] = $l; }
    }
    return $out;
}
foreach (['brief' => $brief, 'package' => $pkg] as $src => $md) {
    $php = fences($md, 'php');
    $classBlock = null; $testBlock = null;
    foreach ($php as $b) {
        if (str_starts_with($b, "<?php\n\nnamespace App\\Support\\PortalDiagnostics;")) $classBlock = $b;
        if (str_contains($b, 'public function test_signature_code_is_stable')) $testBlock = $b;
    }
    printf("%-8s php-blocks=%d class-vs-tree=%s testblock-in-tree=%s\n", $src, count($php),
        $classBlock === null ? 'ABSENT' : ($classBlock === $shipC ? 'BYTE-IDENTICAL' : 'DIFFERS'),
        $testBlock === null ? 'ABSENT' : (strpos($shipT, rtrim($testBlock, "\n")) !== false ? 'YES' : 'NO'));
    if ($classBlock !== null && $classBlock !== $shipC) {
        $a = explode("\n", $classBlock); $b = explode("\n", $shipC);
        foreach ($a as $i => $l) if (($b[$i] ?? '<eof>') !== $l) { echo "   first class diff line $i\n"; break; }
    }
}
echo 'tree class bytes='.strlen($shipC)." tree test bytes=".strlen($shipT)."\n";
