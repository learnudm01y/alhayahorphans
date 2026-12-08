<?php
// The shipped catalog measures 24 patterns; the plan still claims 22. Correct the plan only —
// the spec is the owner-approved authority and keeps its original figure (delta recorded in ledger).
$targets = [
    'docs/superpowers/plans/2026-12-07-portal-diagnostics.md',
];

$needles = [
    '22 نمطًا ← عنوان/عائلة/خطورة/سبب/إجراء' => '24 نمطًا ← عنوان/عائلة/خطورة/سبب/إجراء',
    '### Task 3: `ErrorCatalog` — 22 نمطًا بنصوص عربية واضحة' => '### Task 3: `ErrorCatalog` — 24 نمطًا بنصوص عربية واضحة',
    '22 نمطًا' => '24 نمطًا',
    '22 pattern' => '24 pattern',
];

foreach ($targets as $path) {
    if (!is_file($path)) {
        echo "skip (missing): $path\n";
        continue;
    }
    $s = file_get_contents($path);
    $before = substr_count($s, '22 نمطًا') + substr_count($s, '22 pattern');
    foreach ($needles as $a => $b) {
        $s = str_replace($a, $b, $s);
    }
    file_put_contents($path, $s);
    $after = substr_count($s, '22 نمطًا') + substr_count($s, '22 pattern');
    printf("%s: claims before=%d after=%d | 24-count now=%d\n", $path, $before, $after,
        substr_count($s, '24 نمطًا') + substr_count($s, '24 pattern'));
}
