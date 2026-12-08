<?php
// مزامنة §Task 2 في الخطة مع الشيفرة والاختبارات الفعلية بعد جولة 3، وتصحيح العدّادات.
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$tests = 'tests/Feature/PortalDiagnosticsTest.php';
$class = 'app/Support/PortalDiagnostics/ErrorSignature.php';

$planLines = file($plan);
$testLines = file($tests);
$classText = (string) file_get_contents($class);

function indexOf(array $lines, string $needle): int
{
    foreach ($lines as $i => $line) {
        if (strpos($line, $needle) !== false) {
            return $i;
        }
    }
    exit("NOT FOUND: $needle\n");
}

// (1) كتلة اختبارات Task 2 من الملف الحقيقي: من أول اختبار التوقيع إلى آخر سطر قبل قوس الصنف
$start = indexOf($testLines, 'public function test_signature_code_is_stable_across_days_and_numbers');
$end = indexOf($testLines, 'public function test_continuation_lines_join_their_entry');
$lastBrace = count($testLines) - 1;
while ($lastBrace >= 0 && trim($testLines[$lastBrace]) === '') {
    $lastBrace--;
}
$newTests = array_slice($testLines, $start, $lastBrace - $start); // بلا قوس إغلاق الصنف
echo 'extracted test lines: '.count($newTests)." (from file line ".($start + 1).")\n";

// (2) مواضع الكتل داخل §Task 2 فقط (أول ```php في الملف يعود لـ Task 1)
$taskStart = indexOf($planLines, '### Task 2:');
$tOpen = $taskStart;
while (trim($planLines[$tOpen]) !== '```php') {
    $tOpen++;
}
$tClose = $tOpen + 1;
while (trim($planLines[$tClose]) !== '```') {
    $tClose++;
}
$cOpen = $tClose + 1;
while (trim($planLines[$cOpen]) !== '```php') {
    $cOpen++;
}
$cClose = $cOpen + 1;
while (trim($planLines[$cClose]) !== '```') {
    $cClose++;
}
echo 'task2 heading at line '.($taskStart + 1)."\n";
$taskEnd = indexOf($planLines, '### Task 3:');
if ($cClose >= $taskEnd) {
    exit("BLOCKS LEAKED OUT OF TASK 2 (§Task 3 at ".($taskEnd + 1).", class close at ".($cClose + 1).")\n");
}
echo "test block ".($tOpen + 1).'-'.($tClose + 1)." | class block ".($cOpen + 1).'-'.($cClose + 1)."\n";
if (strpos($planLines[$tOpen + 1], 'test_signature_code_is_stable') === false) {
    exit("TEST BLOCK ANCHOR MOVED\n");
}
if (strpos($planLines[$cOpen + 1], '<?php') === false) {
    exit("CLASS BLOCK ANCHOR MOVED\n");
}

$classBlock = array_map(fn ($l) => $l."\n", explode("\n", rtrim($classText)));
$planLines = array_merge(
    array_slice($planLines, 0, $tOpen + 1),
    $newTests,
    array_slice($planLines, $tClose, $cClose - $tClose + 1),
    $classBlock,
    array_slice($planLines, $cClose + 1)
);

$text = implode('', $planLines);
$pairs = [
    'Expected: PASS — 11 اختبارات هذا Task' => 'Expected: PASS — 19 اختبارًا هذا Task (الحزمة 27)',
    '2 (11 — أربعة من §12 زائد: صيغة الرمز، ثبات UUID والذيل المبتور، اسم-الملف والمسار، التاريخ داخل النص، ترتيب الوسوم، حدّ الدمج، حدّ 160، وسلامة القصّ عند قوس غير JSON)'
        => '2 (19 — أربعة من §12 زائد: صيغة الرمز، ثبات UUID والذيل المبتور، اسم-الملف والمسار، التاريخ داخل النص، ترتيب الوسوم، حدّ الدمج، حدّ 160، وسلامة القصّ عند قوس غير JSON، ISO-8601، الوقت المجرد، JSON المتوسّط، ثبات الاسم مقابل المرفق، ترتيب المسار قبل الأسماء، مخطط URL، عوائدية التطبيع)',
];
foreach ($pairs as $from => $to) {
    if (substr_count($text, $from) !== 1) {
        echo 'COUNTER ANCHOR hits='.substr_count($text, $from).' for: '.mb_substr($from, 0, 40)."\n";
        continue;
    }
    $text = str_replace($from, $to, $text);
    echo "counter fixed: ".mb_substr($from, 0, 34)."…\n";
}
file_put_contents($plan, $text);

$check = (string) file_get_contents($plan);
echo 'plan has 19-count: '.(strpos($check, 'Expected: PASS — 19 اختبارًا هذا Task') !== false ? 'yes' : 'NO')."\n";
echo 'plan test-method lines (كل كتل المهام): '.preg_match_all('/public function test_/', $check)."\n";
echo 'plan md5: '.md5($check)." size=".strlen($check)."\n";
