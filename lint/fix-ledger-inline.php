<?php
$ledger = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($ledger);
if (strpos($s, '## التنفيذ الذاتي') !== false) {
    echo "ALREADY RECORDED\n";
    exit(0);
}

$block = <<<'MD'

## التنفيذ الذاتي — رصيد الوكلاء انتهى (403) والمالك أمر بإكمال البناء

**Ruling R-EXEC:** `inference.remoteChat.stream failed (403): Daily allowance exhausted` قتل
مراجع Task 3 الذي أرسلته، وقبله مات المدقّق `a14eed7ebb2b7235d` بلا ملف. المهارة تسمح
بالتنفيذ المتسلسل عند تعذّر الوكلاء بشرط التصريح: **لا مراجعة مستقلة من وكيل بعد الآن**؛
كل ما دونه مكتوب ومُقاس بيدي. إن أكّد المالك الاستمرار بـ0.8x من الرصيد عادت المراجعة
المستقلة وأُعيد فحص ما كُتب هنا.

ما أُنجز بيدي (كل سطر نتيجة أدناه حرفي من جهازي):

- **Task 2 جولة 4 (موفّر، قبل نفاد الرصيد):** `DONE` — 20 اختبارًا معزولًا (89 توكيدًا)،
  والحزمة 46/256. انفصل `SyncControllerV4.php` (`E-8E8C`→`E-394E`) عن
  `DeviceRegistryControllerV4.php` (`E-4F17`)، و`index-2/3` (`E-9433`/`E-4BF3`). الملف عند
  `0b4f46b07434be8f2a8f481b72beedde`، وأُعيدت مزامنة كتلتي §Task 2 في الخطة بسوّاقة
  `lint/sync-plan-task2-round4.php` (md5 الخطة `d351d827…`) فعاد التكافؤ
  `class identical: YES` / `tests identical: YES`. **متبقٍّ معلن:** فرع `\d{4,}` فائض
  رياضيًا، و`_\d` حيّ بلا اختبار، وأسماء العرض ذات رقمين فأكثر (`index101/102`,
  `error-404/500`) ما زالت تندمج عند `E-1315` — يُحمل إلى Task 6 كعائلة اندماج معروفة.
- **Task 4 — `IdentityResolver`:** كُتب الملف (R-T4a مطبَّق: `orphan_name`) وأُضيفت
  اختباراته الثلاثة، والنتيجة **49 passed (269 assertions)**.
- **Task 5 — حقلا الهوية الخام:** `GeneralRegistrationController.php` صار يمرّر
  `identity_raw` و`file_id_number_raw` في سطري ⛔ (568) و💥 (601→606)، وأُضيفت
  `rawIdentityFor()` و`rawFileNumberFor()`. **Ruling R-T5a:** نصّ البريف التقني
  (`Unknown column data_id_number`) لا يحمل 9 أرقام، فـ`maskTechnical()` لا يُنتج
  `[رقم محجوب]` أصلًا وكان التوكيد سيسقط لسبب خاطئ؛ صار النص التقني يحمل الهوية نفسها
  (`… for 470545310`) فصار التوكيد يقيس التغطية فعلًا. النتيجة **51 passed (275)**.
- **Task 3 جولة الإصلاح 2 (N1+N2+N4+N5+N6+N7+N8):** الصفّ 13 صار
  `#SPONSORSHIP[ _]NOT[ _]FOUND#u` (المُصدِر يكتب مسافات: `ShowGeneralRegisrationController.php:743`)؛
  الصفّ 21 الميت صار `#MaxAttemptsExceededException|has been attempted too many times#u`
  (لا مُصدِر في `app/` ولا في `vendor/laravel/framework/src` يكتب `QUEUE JOB FAILED`)؛
  الصفّ 10 tighten بـ`(?!_)` وأُضيف الصفّ 25 للفرع benign
  (`…_SPONSOR_HAS_NONE` → `ضجيج`، لأن المسار يكمل ناجحًا)؛ أُضيف `u` لثلاثة عشر نمطًا؛
  و`describe()` تُطبّع `$level` بـ`strtoupper`. **الشبكة الجديدة:** مزوّد `catalogRowSamples`
  يعطي كل صفّ من الـ25 عيّنة يجب أن يفوز بها — وهي التي لا يراها حارس «لا يطابق كل شيء»
  (طفرة `#client:#` كانت تمرّ خضراء). النتيجة **80 passed (411 assertions)**، والكتالوج عند
  `41a6000d608733071af503857fb6a586` (نسخة احتياط `lint/t3fix2-backup.php`).
  **Ruling R-T3fam (لـTask 6):** عائلة الصفّ هي مصدر التبويب والعدّ معًا؛ التصفية بمصدر
  الملف هي التي كانت ستُظهر صفًا في تبويب وتعدّه في آخر، فتُحذف من Task 6.

MD;

file_put_contents($ledger, $s.$block);
printf("ledger md5=%s size=%d\n", md5_file($ledger), filesize($ledger));
