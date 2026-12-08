<?php
// يزامن قسم Task 2 في الخطة مع الشجرة: جسم normalize + كتلة الاختبارات + العدّادات.
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$src = 'app/Support/PortalDiagnostics/ErrorSignature.php';
$test = 'tests/Feature/PortalDiagnosticsTest.php';

$full = (string) file_get_contents($plan);
$start = strpos($full, '### Task 2:');
$end = strpos($full, '### Task 3:');
if ($start === false || $end === false || $end <= $start) {
    fwrite(STDERR, "task 2 slice not found\n");
    exit(1);
}
$section = substr($full, $start, $end - $start);

// 1) جسم normalize (من وسوم MARKERS حتى سطر الأرقام، غير متضمَّن).
$bodyStart = strpos($section, '    /** وسوم تشغيلية');
$bodyEnd = strpos($section, '        // أرقام الصفوف والهويات والأزمنة');
$srcText = (string) file_get_contents($src);
$newBody = substr($srcText, (int) strpos($srcText, '    /** وسوم تشغيلية'),
    (int) strpos($srcText, '        // أرقام الصفوف والهويات والأزمنة') - (int) strpos($srcText, '    /** وسوم تشغيلية'));
if ($bodyStart === false || $bodyEnd === false || strpos($srcText, '    /** وسوم تشغيلية') === false) {
    fwrite(STDERR, "body anchors missing\n");
    exit(1);
}
$section = substr_replace($section, $newBody, $bodyStart, $bodyEnd - $bodyStart);

// 2) كتلة اختبارات Task 2: من أول `public function test_signature_code_is_stable` حتى السياج اللاحق.
$tStart = strpos($section, '    public function test_signature_code_is_stable');
$tFence = strpos($section, "\n```", (int) $tStart);
$testText = (string) file_get_contents($test);
$mStart = strpos($testText, '    public function test_signature_code_is_stable');
$mEnd = strrpos($testText, "\n}\n");
if ($tStart === false || $tFence === false || $mStart === false || $mEnd === false) {
    fwrite(STDERR, "test anchors missing\n");
    exit(1);
}
$newTests = substr($testText, $mStart, $mEnd - $mStart);
$section = substr_replace($section, $newTests, $tStart, $tFence - $tStart);

// 3) عدّادات هذه المهمة: اختبارات Task 2 وحدها.
$count = substr_count($newTests, '    public function test_');
$section = str_replace('Expected: PASS — 4 اختبارات هذا Task', 'Expected: PASS — '.$count.' اختبارات هذا Task', $section, $c3);

$full = substr_replace($full, $section, $start, $end - $start);
if (preg_match_all('/2 \(4 — [^)]*\)/u', $full, $mm) !== 1) {
    fwrite(STDERR, "row anchor not unique: ".(isset($mm[0]) ? count($mm[0]) : 0)."\n");
    exit(1);
}
$full = preg_replace('/2 \(4 — [^)]*\)/u',
    '2 ('.$count.' — أربعة من §12 زائد: صيغة الرمز، ثبات UUID والذيل المبتور، اسم-الملف والمسار، التاريخ داخل النص، ترتيب الوسوم، حدّ الدمج، حدّ 160، وسلامة القصّ عند قوس غير JSON)',
    $full, 1, $c4);

file_put_contents($plan, $full);
echo "task2 tests=$count countsSection=$c3 row=$c4 bytes=".strlen($full)."\n";
