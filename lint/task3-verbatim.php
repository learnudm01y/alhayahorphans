<?php
// مقارنة حرفية: كتلة الكود في التاسك-بريف مقابل الملف المكتوب، + براهين PCRE للعيوب.
$brief = file_get_contents(__DIR__.'/../.superpowers/sdd/2026-12-07-portal-diagnostics/task-3-brief.md');
$lines = explode("\n", $brief);
$code = implode("\n", array_slice($lines, 74, 145)); // الأسطر 75..219 = جسم الصنف
$actual = file_get_contents(__DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php');

echo "brief block md5   : ", md5($code), "\n";
echo "ErrorCatalog md5  : ", md5($actual), "\n";
echo "identical         : ", ($code === $actual ? 'YES' : 'NO'), "\n";
if ($code !== $actual) {
    $a = explode("\n", $code);
    $b = explode("\n", $actual);
    for ($i = 0; $i < max(count($a), count($b)); $i++) {
        if (($a[$i] ?? "\xFF") !== ($b[$i] ?? "\xFF")) {
            echo 'first diff at line ', $i + 1, "\n  brief : ", $a[$i] ?? '-', "\n  file  : ", $b[$i] ?? '-', "\n";
            break;
        }
    }
}

echo "\n-- PCRE proofs --\n";
$trailing = '#A_FAILED|B_ERROR|#';
var_dump(preg_match($trailing, 'توقيع لم نره قط 42'));
$fixed = '#A_FAILED|B_ERROR#';
var_dump(preg_match($fixed, 'توقيع لم نره قط 42'));
$badmod = '#نص عربي#u|RAW_TOKEN';
var_dump(@preg_match($badmod, 'RAW_TOKEN'));
echo 'last error: ', error_get_last()['message'] ?? 'none', "\n";
$goodmod = '#نص عربي|RAW_TOKEN#u';
var_dump(preg_match($goodmod, 'RAW_TOKEN'));
