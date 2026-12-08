<?php
// Ledger: Task 3 loop state — measured defects, rulings, dispatch ids.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);
if (str_contains($s, '## Task 3 — جولة 1')) {
    echo "ALREADY PRESENT\n";
    exit(0);
}
$anchor = 'exposes no per-dispatch model). Reviewer + package to follow once `task-3-report.md` lands.';
$pos = strpos($s, $anchor);
if ($pos === false) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}
$block = "\n\n## Task 3 — جولة 1 (قرار الحاكم بعد تقرير المنفّذ)\n"
    ."- **التقرير:** `task-3-report.md` بالحالة DONE_WITH_CONCERNS، والنقل حرفي من البريف\n"
    ."\n  (`lint/task3-verbatim.php`: `equal after rtrim: YES`)، والحزمة حمراء بـ10 حمرات كلها للتاسك 3\n"
    ."\n  (`Tests: 10 failed, 32 passed (133 assertions)` مع `2a7ad48c…` عند الراحة). لم يلتزم الصمت\n"
    ."\n  عن العيوب ولا غيّر نصّ الخطة بنفسه — سلوك صحيح.\n"
    ."- **قياس الحاكم (مستقل عن التقرير):** `lint/catalog-probe.php` و`lint/catalog-winner.php` أظهرا\n"
    ."\n  `COMPILE-FAIL #8` (نفسه) و`FIRST MATCH #18` على «توقيع لم نره قط 42» و«PHP Deprecated…» —\n"
    ."\n  أي أن الصف 19 يبتلع كل شيء بعده والصفوف 20-24 ميّتة، وفرع `known => false` لا يُبلَغ عنه أبدًا.\n"
    ."- **Ruling E1** — `'#تعذر إكمال رفع الملف#u|UPDATE…'` صار `'#تعذر إكمال رفع الملف|UPDATE…#u'`:\n"
    ."\n  السور الثاني كان يُغلق النمط فيتحوّل الباقي إلى وسوم، والسطر ميّت وتحذير في كل استدعاء.\n"
    ."\n  **لو أخطأت:** لا شيء — القياس قاطع (`Unknown modifier '|'`).\n"
    ."- **Ruling E2** — حُذف الفرع الفارغ من `'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#'`.\n"
    ."\n  **لو أخطأت:** يبقى الابتلاع؛ الاختبار الجديد `test_no_catalog_pattern_is_ill_formed_or_matches_everything`\n"
    ."\n  يثبّته (فرع بديل فارغ يطابق كل شيء).\n"
    ."- **Ruling E3** — قاعدة `production\\.ERROR` حُذيت من الصف `'#QUEUE JOB FAILED|production\\.ERROR#'`:\n"
    ."\n  المستوى ليس نوع خطأ، وال fallback يشتقّ الخطورة من `$level` أصلًا. **لو أخطأت:** سطور ERROR\n"
    ."\n  العامة تصير «غير مصنّف» بدل «وظيفة صفّ فشلت» — مقصود ومرئي، ويُضاف صفّ لاحقًا إن احتيج.\n"
    ."\n  مُثبَت بـ`test_a_raw_error_line_is_not_hijacked_by_a_level_pattern`.\n"
    ."- **ملاحظة حاكم على الخطة:** عنوان Task 3 وجدول الملفات كانا يقولان «22 نمطًا» والجسم 24؛ صُحّح\n"
    ."\n  في الخطة (`lint/fix-plan-rowcount.php`). المواصفة لا تذكر عددًا أصلًا (تحقّق: صفر مطابقات)،\n"
    ."\n  فلا فرق عن القرار المعتمد من المالك.\n"
    ."- **أداة أصلحتها:** `lint/scan-cjk.php` كان يتجاهل وسائطه ويفحص قائمة ثابتة (أبلغ عنها المنفّذ)،\n"
    ."\n  وكان يرمّز «وISO-8601» خلطًا. صار يأخذ المسارات، ويضيف كشف الحروف غير العربية، ويستثني «وَ».\n"
    ."\n  وأزال آخر تسريب فعلي: عنوان `###自检` في هذا السجل صار `### المراجعة الذاتية لكل مهمة`. الآن:\n"
    ."\n  `php lint/scan-cjk.php` => ALL CLEAN (7 ملفات).\n"
    ."- **Dispatch ids (Task 3):** منفّذ الجولة 0 `a1bb891717d73a014` (DONE_WITH_CONCERNS) → جولة إصلاح 1\n"
    ."\n  `a668b243460f3c421` موفّقة الآن (لا commit، E1-E3 في الملف والخطة + 3 اختبارات مثبتة +\n"
    ."\n  مصفوفة إرجاع كل تعديل على حدة). المراجع يُرسَل بعد تقرير الجولة 1.\n"
    ."- **Recheck 3 للتاسك 2:** ما زال يعمل (`aa790e90a88aea4e5`)؛ طفراته موثّقة بتغيّر md5 للصنف أثناء\n"
    ."\n  النوافذ، وهو الآن عند الراحة.";
$at = $pos + strlen($anchor);
$s = substr($s, 0, $at).$block.substr($s, $at);
file_put_contents($p, $s);
printf("ledger md5=%s size=%d\n", md5_file($p), filesize($p));
