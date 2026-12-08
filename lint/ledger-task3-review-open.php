<?php
// Ledger: close out Task 3 round 1 mechanically and open its review gate.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);
if (str_contains($s, '## Task 3 — جولة 1 مغلقة والمرجع مفتوح')) {
    echo "ALREADY PRESENT\n";
    exit(0);
}
$anchor = 'المراجع يُرسَل بعد تقرير الجولة 1.';
$pos = strpos($s, $anchor);
if ($pos === false) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}
$block = "\n\n## Task 3 — جولة 1 مغلقة والمرجع مفتوح\n"
    ."- **جولة الإصلاح 1 (`a668b243460f3c421`):** أخضر. الحزمة `Tests: 45 passed (253 assertions)`"
    ."\n  (31 اختبارًا، المزوّد 15 مجموعة) مع `ErrorSignature.php` عند الراحة قبل كل تشغيل وبعده."
    ."\n  مصفوفة الإرجاع: E1 => 13 حمرًا، E2 => 4، E3 => 1 (الاختبار الجديد وحده)، وكل دورة"
    ."\n  `restored: IDENTICAL`. md5 للصنف بعد الإصلاح `dc1e74f24c240da4af9ba945c3a8579a`."
    ."\n- **إقرار بالقرار E3:** لا اختبار قائم كان يمسك سرقة مستوى ERROR؛ القرار، لولاه لمرّ صامتًا."
    ."\n  هذا يُذكر للمراجع كي يحاكمه لا ليصدّقه."
    ."\n- **مزامنة الخطة بعد الجولة:** كتلة اختبارات §Task 3 Step 1 صارت مطابقة للملف (73 سطرًا بدل 41)"
    ."\n  عبر `lint/sync-plan-task3-tests.php`، ورقم «22 نمطًا» صحّح إلى 24، وعدّاد Step 4 ثُبّت على"
    ."\n  الأرقام المقيسة بـ`lint/fix-plan-task3-counter.php`. التحقّق: `lint/verify-task3-sync.php` =>"
    ."\n  `class identical: YES` و`tests verbatim-in-file: YES` و24/24 صفا؛ و`lint/verify-plan-sync3.php`"
    ."\n  ما زال أخضر للتاسك 2. الخطة `21fd58c0a4ac92583459eb5e7e77736b`، و`scan-cjk` نظيف."
    ."\n- **التغليف:** `task-3-package.md` أُعيد بناؤه من شجرة العمل (42,653 بايت) بعد المزامنة،"
    ."\n  فلا يراجع المراجع حزمة أقدم من الملف."
    ."\n- **Dispatch ids:** `afc4a944a786ae80d` مراجع Task 3 (أُرسل 2026-12-08؛ يُحاسب E1/E2/E3،"
    ."\n  ويمسح الصفوف العشرة غير المغطاة بسطور واقعية، ويختبر أن حارس الأنماط المجهولة يمسك فرعًا"
    ."\n  فارغًا مزروعًا جديدًا). Head ما زال `b2fec362`."
    ."\n- **Recheck 3 للتاسك 2 (`aa790e90a88aea4e5`):** ما زال يعمل؛ لا إغلاق قبل Approved صريح.";
$at = $pos + strlen($anchor);
$s = substr($s, 0, $at).$block.substr($s, $at);
file_put_contents($p, $s);
printf("ledger md5=%s size=%d\n", md5_file($p), filesize($p));
