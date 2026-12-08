<?php
require "vendor/autoload.php";
use App\Support\PortalDiagnostics\ErrorSignature as S;

$lines = file("storage/logs/laravel.log", FILE_IGNORE_NEW_LINES);
$msgs = [];
foreach ($lines as $l) {
    if (!preg_match('/^\[[^\]]+\]\s+\w+\.\w+:\s+(.*)$/u', rtrim($l), $m)) { continue; }
    $body = trim($m[1]);
    if ($body === '') { continue; }
    if (preg_match('/\s(\{.*\})$/s', $body, $j) && json_decode($j[1]) !== null) {
        $body = rtrim(substr($body, 0, -strlen($j[1])));
    }
    if ($body !== '') { $msgs[] = $body; }
}
$normByCode = [];   // code => set of distinct normalized texts
$rawByNorm = [];    // normalized => set of distinct raw texts
$empty = $bad = $nonIdem = $bareHex = 0;
foreach ($msgs as $m) {
    $n = S::normalize($m);
    $c = S::code($n);
    if ($n === '') { $empty++; }
    if (!preg_match('/^E-[0-9A-F]{4}$/', $c)) { $bad++; }
    if (S::normalize($n) !== $n) { $nonIdem++; }
    if (preg_match('#\b[0-9a-f]{8,}\b#i', $n)) { $bareHex++; }
    $normByCode[$c][$n] = 1;
    $rawByNorm[$n][$m] = 1;
}
$collide = 0; $collideExamples = [];
foreach ($normByCode as $c => $set) {
    if (count($set) > 1) {
        $collide++;
        if (count($collideExamples) < 3) { $collideExamples[] = [$c, array_keys($set)]; }
    }
}
printf("lines=%d msgs=%d distinctNorm=%d distinctCodes=%d empty=%d bad=%d nonIdem=%d bareHex=%d crc32collisions=%d\n",
    count($lines), count($msgs), count($rawByNorm), count($normByCode), $empty, $bad, $nonIdem, $bareHex, $collide);
foreach ($collideExamples as $e) {
    echo "  COLLIDE {$e[0]}:\n";
    foreach ($e[1] as $n) { echo "     " . mb_substr($n, 0, 70) . "\n"; }
}
// merges: distinct raw messages that share one signature
$mergePairs = 0;
foreach ($rawByNorm as $n => $raws) { if (count($raws) > 1) { $mergePairs++; } }
printf("normsWith>1raw=%d (expected volatile merges)\n", $mergePairs);
// how many of those merges are at the 160 cap
$atCap = 0;
foreach ($rawByNorm as $n => $raws) { if (count($raws) > 1 && mb_strlen($n) === 160) { $atCap++; } }
printf("merges_whose_norm_is_exactly_160=%d\n", $atCap);
