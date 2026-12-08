<?php
// مزامنة نص Task 2 في الخطة مع الكود المُسلَّم (لا commit، فالخطة هي المرجع للوكلاء اللاحقين).
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$src = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$test = 'tests/Feature/PortalDiagnosticsTest.php';

$planText = (string) file_get_contents($plan);
$srcText = (string) file_get_contents($src);
$testText = (string) file_get_contents($test);

/** يقطع من `$text` الشريحة بين أوّل موضعين، مع الحفاظ على التسلسل. */
function slice(string $text, string $fromNeedle, string $toNeedle, string $what): string
{
    $a = strpos($text, $fromNeedle);
    $b = strpos($text, $toNeedle, $a === false ? 0 : $a);
    if ($a === false || $b === false || $b <= $a) {
        fwrite(STDERR, "FAILED to slice $what\n");
        exit(1);
    }

    return substr($text, $a, $b - $a);
}

// 1) جسم normalize: من وسوم MARKERS حتى سطر «أرقام الصفوف» (غير متضمَّن).
$from = "/** وسوم تشغيلية";
$to = '        // أرقام الصفوف والهويات والأزمنة';
$newBody = slice($srcText, $from, $to, 'ErrorSignature body');
$oldBody = slice($planText, $from, $to, 'plan Task 2 body');
$planText = str_replace($oldBody, $newBody, $planText, $c1);

// 2) الاختبارات الأربعة الجديدة تُلحَق بنهاية كتلة اختبارات Step 1.
$newTests = slice($testText, '    public function test_paths_and_file_names_leave_no_volatile_fragment', "\n}\n", 'new tests');
$anchor = "\n```". "\n\n- [ ] **Step 2: Run to verify the tests fail**";
if (substr_count($planText, $anchor) !== 1) {
    fwrite(STDERR, "anchor for Step 2 not unique: ".substr_count($planText, $anchor)."\n");
    exit(1);
}
$planText = str_replace($anchor, "\n".$newTests.$anchor, $planText, $c2);

// 3) العدّادات.
$counts = [
    "Expected: PASS — 4 اختبارات هذا Task" => "Expected: PASS — 8 اختبارات هذا Task",
    '2 (4 — اثنان من §12 زائد حدّ صيغة الرمز وبقاء التوقيع ثابتًا مع UUID والذيل المبتور)'
        => '2 (8 — أربعة من §12 زائد حدّ صيغة الرمز، وثبات التوقيع مع UUID والذيل المبتور، وقواعد اسم-الملف والتاريخ داخل النص وترتيب الوسوم وحدّ الدمج)',
];
$c3 = 0;
foreach ($counts as $old => $new) {
    $planText = str_replace($old, $new, $planText, $n);
    $c3 += $n;
}

file_put_contents($plan, $planText);
echo "body=$c1 tests=$c2 counts=$c3\n";
echo 'plan bytes: '.strlen($planText)."\n";
