<?php
require "vendor/autoload.php";
use App\Support\PortalDiagnostics\ErrorSignature as S;

// reuse the proven parser from rc3-probe.php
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
$bySig = [];
$empty = 0; $bad = 0; $nonIdem = 0; $bareHex = 0;
foreach ($msgs as $m) {
    $n = S::normalize($m);
    $c = S::code($n);
    if ($n === '') { $empty++; }
    if (!preg_match('/^E-[0-9A-F]{4}$/', $c)) { $bad++; }
    if (S::normalize($n) !== $n) { $nonIdem++; }
    if (preg_match('#\b[0-9a-f]{8,}\b#i', $n)) { $bareHex++; }
    $bySig[$c][md5($n)] = $n;
}
printf("CORPUS lines=%d msgs=%d distinctSigs=%d empty=%d badFmt=%d nonIdem=%d bareHex=%d\n",
    count($lines), count($msgs), count($bySig), $empty, $bad, $nonIdem, $bareHex);

// two distinct RAW messages that share a signature only because both are truncated to 160
$pairs = 0; $ex = null;
foreach ($bySig as $c => $norms) {
    foreach ($norms as $n) { if (mb_strlen($n) === 160) { $pairs++; $ex = [$c, $n]; } }
}
printf("signatures_at_cap_160=%d\n", $pairs);
if ($ex) { printf("  example %s tail=%s\n", $ex[0], mb_substr($ex[1], 120)); }

echo "--- N1 digit-in-name merges ---\n";
$cases = [
    ['E:/laragon/www/alhayahorphans55/app/Http/Controllers/Api/SyncControllerV4.php', 'SyncControllerV4.php'],
];
$pairsN1 = [
    ['/var/www/html/app/Http/Controllers/Api/SyncControllerV4.php', '/var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php'],
    ['/var/www/html/app/Services/V2DonationService.php', '/var/www/html/app/Services/V3DonationService.php'],
    ['/var/www/html/public/index.php', '/var/www/html/public/index.php'],
    ['resources/views/portal/sponsorship/index-2.blade.php', 'resources/views/portal/sponsorship/index-3.blade.php'],
    ['app/Http/Controllers/Api/DonationService.php', 'app/Http/Controllers/Api/SponsorService.php'],
];
foreach ($pairsN1 as [$a, $b]) {
    $na = S::normalize($a); $nb = S::normalize($b);
    printf("  %-46s | %-46s -> %s / %s  MERGE=%s\n", basename($a), basename($b),
        S::code($na), S::code($nb), S::code($na) === S::code($nb) ? 'YES' : 'no');
    printf("      norm: %s\n", $na);
}
$probe = [];
foreach (glob("app/Http/Controllers/*V*.php") as $f) { $probe[] = $f; }
$seen = [];
foreach (glob("app/**/*[0-9]*.php") as $f) { $seen[S::code(S::normalize($f))][] = $f; }
$best = max(array_map("count", $seen ?: [[]]));
printf("  fold-all-app-digitnames biggest bucket=%d codes=%d\n", $best, count($seen));

echo "--- N2/N4 residuals ---\n";
$p = "/var/www/html/public/index.php";
foreach ([1, 12, 20, 120, 135] as $ln) {
    $n = S::normalize("Unexpected exit code: 1 {$p}:{$ln}");
    printf("  :%-4d -> %s  %s\n", $ln, S::code($n), $n);
}
foreach ([['C:\app\vendor\laravel\vite\js\dev-server.js:14:1046', 'win'], ['/var/www/html/vendor/laravel/vite/js/dev-server.js:14:1046', 'linux']] as [$t, $lbl]) {
    printf("  %s -> %s  %s\n", $lbl, S::code(S::normalize($t)), S::normalize($t));
}

echo "--- N3 stability oracle ---\n";
foreach (['A', '', '   ', '⛔'] as $edge) {
    printf("  normalize(%s) = '%s' code=%s\n", var_export($edge, true), S::normalize($edge), S::code(S::normalize($edge)));
}
