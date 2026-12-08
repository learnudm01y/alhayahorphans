<?php
// تعزيز اختبار الدمج بشكل مقيس reachable: زوج عناوين IP يعطي <ip> <ip> ثم <ip> واحدة.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($path);

$anchor = "        \$this->assertStringNotContainsString('  ', \$spaced);";
if (substr_count($src, $anchor) !== 1) {
    exit('ANCHOR COUNT '.substr_count($src, $anchor)."\n");
}
$add = "        \$ips = ErrorSignature::normalize('رُفض من 162.158.80.178 162.158.80.179 ثلاث مرات');\n".
    "        \$this->assertStringContainsString('<ip>', \$ips);\n".
    "        \$this->assertStringNotContainsString('<ip> <ip>', \$ips);\n".
    $anchor;
$src = str_replace($anchor, $add, $src);

// وشرح محدّد: الفرع الموصول-بلا-فرغ في قاعدة الدمج لم يُبلغ شكلًا حيًا يولّده.
$noteAnchor = "        // الاسم داخل مسار كامل يصنع <path><path>";
if (strpos($src, $noteAnchor) !== false) {
    $src = str_replace(
        "        // الاسم داخل مسار كامل يصنع <path><path> (قاعدة المسار تبتلع الدليل وقاعدة الاسم تبتل\n".
        "        // الاسم الحامل رقمًا)، وإزالة JSON في الموضع تصنع مسافتين: بلا قاعدتَي الدمج يبقى\n".
        "        // الشكلان منحرفين، فينفصل الرمز بين سطر كتبه المدير بسافة زائدة وآخر بلا.",
        "        // القياس: `/var/…/Jobs/Sync2Drive.php` يعطي <path> واحدة (قاعدة الأسماء تبتلع الوسام\n".
        "        // السابق معها)، فالفرع الموصول بلا فراغ في قاعدة الدمج لم يولّده نصّ حي — المثبَّت هنا\n".
        "        // هو فرع الفراغ: زوج IP يعطي <ip> <ip>، وإزالة JSON في الموضع تصنع مسافتين.",
        $src
    );
}
file_put_contents($path, $src);
echo 'strengthened: '.(strpos(file_get_contents($path), "<ip> <ip>") !== false ? 'yes' : 'NO')."\n";
