<?php
require "vendor/autoload.php";
use App\Support\PortalDiagnostics\ErrorSignature as S;

$lines = preg_split("/\r\n|\n/", file_get_contents("storage/logs/laravel.log"));
$msgs = [];
foreach ($lines as $l) {
    if (preg_match('/^\[[^\]]+\]\w+\.\w+: (.*)$/u', $l, $m)) {
        $t = trim($m[1]);
        if ($t !== '') { $msgs[] = $t; }
    }
}
$bySig = [];
foreach ($msgs as $m) {
    $s = S::normalize($m);
    $bySig[S::code($s)][$s][] = $m;
}
$capMerge = 0; $capExamples = [];
foreach ($bySig as $code => $norms) {
    foreach ($norms as $norm => $raws) {
        $distinctRaw = count(array_unique($raws));
        if ($distinctRaw > 1 && mb_strlen($norm) === 160) {
            $capMerge++;
            if (count($capExamples) < 2) { $capExamples[] = [$code, $raws]; }
        }
    }
}
echo "parsed=", count($msgs), " distinctSigs=", count($bySig), "\n";
echo "capLen160_mergePairs=", $capMerge, "\n";
foreach ($capExamples as $e) {
    echo "  {$e[0]}: ", substr(preg_replace('/\s+/', ' ', $e[1][0]), 0, 90), " ||| ",
         substr(preg_replace('/\s+/', ' ', $e[1][1]), 0, 90), "\n";
}
// distinct raw messages overall vs distinct signatures
echo "distinctRaw=", count(array_unique($msgs)), "\n";
// digit-named .php tokens in the corpus (N1 relevance)
$digitNamed = 0;
foreach (array_unique($msgs) as $m) {
    if (preg_match('#[A-Za-z0-9_-]*\d[A-Za-z0-9_-]*\.php#u', $m, $mm)) { $digitNamed++; echo "  digitphp: {$mm[0]}\n"; }
}
echo "digitNamedPhpTokens=", $digitNamed, "\n";
