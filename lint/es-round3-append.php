<?php
// إلحاق اختبار تثبيت واحد (قاعدتا الدمج والتفريغ) قبل قوس إغلاق الصنف، ثم إعادة قياس الترتيب.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($path);

$method = <<<'PHP'

    public function test_collapsing_leaves_no_adjacent_placeholders_or_double_spaces(): void
    {
        // الاسم داخل مسار كامل يصنع <path><path> (قاعدة المسار تبتلع الدليل وقاعدة الاسم تبتل
        // الاسم الحامل رقمًا)، وإزالة JSON في الموضع تصنع مسافتين: بلا قاعدتَي الدمج يبقى
        // الشكلان منحرفين، فينفصل الرمز بين سطر كتبه المدير بسافة زائدة وآخر بلا.
        $job = ErrorSignature::normalize('فشل في /var/www/html/alhayahorphans/app/Jobs/Sync2Drive.php');
        $other = ErrorSignature::normalize('فشل في /home/deploy/releases/app/Jobs/Sync2Drive.php');
        $spaced = ErrorSignature::normalize('خطأ في الإرسال {"code":422} حاول المستخدم');

        $this->assertStringNotContainsString('<path><path>', $job);
        $this->assertStringNotContainsString('<path> <path>', $job);
        $this->assertStringContainsString('<path>', $job);
        $this->assertSame(ErrorSignature::code($job), ErrorSignature::code($other));
        $this->assertStringNotContainsString('  ', $spaced);
    }
PHP;

$last = strrpos($src, "\n}");
if ($last === false) {
    exit("CLASS CLOSE NOT FOUND\n");
}
if (strpos($src, 'test_collapsing_leaves_no_adjacent_placeholders') !== false) {
    exit("ALREADY APPENDED\n");
}
$src = substr($src, 0, $last).$method.substr($src, $last);
file_put_contents($path, $src);
echo "appended\n";
