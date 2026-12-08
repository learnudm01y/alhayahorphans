<?php
// تثبيت قاعدة التاريخ الجزئي (تاريخ بلا وقت، وطابع Ymd-His) داخل اختبار التواريخ القائم.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($path);
$anchor = "        \$this->assertStringNotContainsString('03:00:01', \$nightOne);";
if (substr_count($src, $anchor) !== 1) {
    exit('ANCHOR '.substr_count($src, $anchor)."\n");
}
$add = $anchor."\n\n".
    "        // تاريخٌ بلا وقت، وطابع `Ymd-His` داخل اسم أرشيف: هذان من فرع القاعدة الجزئية وحدها،\n".
    "        // فبدونها يبقى `2026-12-07` خامًا أو ينطوي تحت `<n>` لا `<date>`.\n".
    "        \$dayOne = ErrorSignature::normalize('فشل النسخ 2026-12-07 قبل الفجر');\n".
    "        \$dayTwo = ErrorSignature::normalize('فشل النسخ 2026-12-08 قبل الفجر');\n".
    "        \$this->assertSame(\$dayOne, \$dayTwo);\n".
    "        \$this->assertStringContainsString('<date>', \$dayOne);\n\n".
    "        \$stamp = ErrorSignature::normalize('أرشيف 20261207-031001 اكتمل جزئيًا');\n".
    "        \$stampTwo = ErrorSignature::normalize('أرشيف 20261208-041159 اكتمل جزئيًا');\n".
    "        \$this->assertSame(\$stamp, \$stampTwo);\n".
    "        \$this->assertStringContainsString('<date>', \$stamp);";
$src = str_replace($anchor, $add, $src);
file_put_contents($path, $src);
echo 'pinned partial-date rule: '.(strpos(file_get_contents($path), '20261207-031001 اكتمل') !== false ? 'yes' : 'NO')."\n";
