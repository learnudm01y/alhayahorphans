<?php
// هل كتلة الاختبار في الملف المُلحَق مطابقة حرفيًا لكتلة Step 1 في البريف؟
$brief = explode("\n", (string) file_get_contents(__DIR__.'/../.superpowers/sdd/2026-12-07-portal-diagnostics/task-3-brief.md'));
$block = implode("\n", array_slice($brief, 23, 41)); // الأسطر 24..64
$file = (string) file_get_contents(__DIR__.'/../tests/Feature/PortalDiagnosticsTest.php');
$pos = strpos($file, '    /** عيّنات حرفية');
$tail = substr($file, $pos, -2); // حتى ما قبل القوس المغلق للصنف
echo 'block bytes: ', strlen($block), " | tail bytes: ", strlen(rtrim($tail)), "\n";
echo 'verbatim   : ', (rtrim($tail) === $block ? 'YES' : 'NO'), "\n";
if (rtrim($tail) !== $block) {
    $a = explode("\n", $block);
    $b = explode("\n", rtrim($tail));
    foreach ($a as $i => $line) {
        if (($b[$i] ?? null) !== $line) {
            echo 'diff line ', $i + 1, "\n brief: ", $line, "\n file : ", $b[$i] ?? '-', "\n";
        }
    }
}
echo 'appended methods present: ',
    (substr_count($file, 'function test_real_prod_lines_map_to_catalog') === 1
    && substr_count($file, 'function test_uncatalogued_error_still_surfaces_with_own_code') === 1
    && substr_count($file, 'public static function prodSamples') === 1) ? '1 each' : 'COUNT OFF', "\n";
echo 'total lines now: ', substr_count($file, "\n") + 1, "\n";
echo 'use ErrorCatalog imports: ', substr_count($file, 'use App\Support\PortalDiagnostics\ErrorCatalog;'), "\n";
echo 'pre-existing test methods intact: ', preg_match_all('/public function test_/', $file), " (كانت 27، +2 الآن = 29)\n";
