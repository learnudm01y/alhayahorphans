<?php
// scan-cjk.php بقائمة ملفات التاسك 2 الثابتة، فلا يمسّ ملفاتي. نفس النطاقات على الملفين هنا.
$files = [
    'app/Support/PortalDiagnostics/ErrorCatalog.php',
    'tests/Feature/PortalDiagnosticsTest.php',
];
$ranges = '\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}\x{0E00}-\x{0E7F}\x{1000}-\x{109F}';
$pat = '/['.$ranges.']|['.$ranges.']{2,}/u';
foreach ($files as $f) {
    $s = (string) file_get_contents(__DIR__.'/../'.$f);
    if (preg_match_all($pat, $s, $m) === 0) {
        echo str_pad(basename($f), 34)." clean (CJK count = 0)\n";
        continue;
    }
    echo str_pad(basename($f), 34)." hits = ", count($m[0]), "\n";
}
// إلصاق لاتيني داخل عربي كما طلب الوصف، على الملفين.
foreach ($files as $f) {
    $s = (string) file_get_contents(__DIR__.'/../'.$f);
    preg_match_all('/[\x{0600}-\x{06FF}][A-Za-z]{2,}|[A-Za-z]{2,}[\x{0600}-\x{06FF}]/u', $s, $m);
    echo 'join-check ', basename($f), ' => ', json_encode(array_values(array_unique($m[0])), JSON_UNESCAPED_UNICODE), "\n";
}
// وسوم التمييز: VS16 موجود حيث يجب، وعدد الأنماط الحاملة ⚠️/⛔/💥.
$cat = (string) file_get_contents(__DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php');
echo 'VS16 (U+FE0F) count in ErrorCatalog = ', substr_count($cat, "\u{FE0F}"), "\n";
echo 'test-file VS16 count = ', substr_count((string) file_get_contents(__DIR__.'/../tests/Feature/PortalDiagnosticsTest.php'), "\u{FE0F}"), "\n";
