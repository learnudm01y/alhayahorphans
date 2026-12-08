<?php
// إضافة التثبيت المقيس لقاعدة الدمج: زوج IP متتابع يعطي <ip> <ip> قبل الدمج.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($path);
$anchor = "\$this->assertStringContainsString('<path>', \$job);";
if (substr_count($src, $anchor) !== 1) {
    exit('ANCHOR '.substr_count($src, $anchor)."\n");
}
$add = $anchor."\n".
    "        // الشكل المقيس القابل للحدوث: عنوانا IP متتابعان يعطيان <ip> <ip>، والدمج يوحّدهما.\n".
    "        \$ips = ErrorSignature::normalize('رُفض من 162.158.80.178 162.158.80.179 ثلاث مرات');\n".
    "        \$this->assertStringContainsString('<ip>', \$ips);\n".
    "        \$this->assertStringNotContainsString('<ip> <ip>', \$ips);";
$src = str_replace($anchor, $add, $src);
file_put_contents($path, $src);
echo 'ip-pair pin added: '.(strpos(file_get_contents($path), "<ip> <ip>") !== false ? 'yes' : 'NO')."\n";
