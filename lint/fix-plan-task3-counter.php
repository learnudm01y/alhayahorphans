<?php
// Pin §Task 3 Step 4's expectation to the measured counts instead of a vague phrase.
$planPath = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$s = file_get_contents($planPath);

$old = 'Expected: PASS — صفوف الـ data provider + اختبار واحد في هذا Task';
$new = 'Expected: PASS — 15 مجموعة مزوّد + 4 اختبارات لهذا Task (الحزمة 31 اختبارًا / 45 نجيبًا / 253 توكيدًا، مقيس 2026-12-08)';

$n = substr_count($s, $old);
if ($n !== 1) {
    fwrite(STDERR, "ANCHOR COUNT = $n (expected 1)\n");
    exit(1);
}
$s = str_replace($old, $new, $s);
file_put_contents($planPath, $s);
printf("counter pinned: %d | plan md5=%s size=%d\n", $n, md5_file($planPath), filesize($planPath));
