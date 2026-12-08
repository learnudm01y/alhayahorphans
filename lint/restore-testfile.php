<?php
// Restore the shared test file to its pre-Task-6 state: drop everything from the stray
// opening fence to EOF, then re-close the class.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$lines = file($path);

$cut = null;
foreach ($lines as $i => $l) {
    if (strpos($l, '```') === 0) {
        $cut = $i;
        break;
    }
}
if ($cut === null) {
    echo "NO FENCE LINE — nothing to repair\n";
    exit(0);
}

$kept = array_slice($lines, 0, $cut);
while ($kept !== [] && trim((string) end($kept)) === '') {
    array_pop($kept);
}

$out = implode('', $kept)."\n}\n";
file_put_contents($path, $out);
printf("restored: md5=%s lines=%d\n", md5_file($path), substr_count($out, "\n") + 1);
