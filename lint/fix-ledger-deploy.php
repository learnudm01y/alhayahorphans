<?php
$ledger = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($ledger);
if (strpos($s, '## الإنتاج — نُشر 66b6e11c') !== false) {
    echo "ALREADY RECORDED\n";
    exit(0);
}

$block = <<<'MD'

## الإنتاج — نُشر `66b6e11c` بتاريخ 2026-12-08 (بأمر المالك)

المالك نفّذ الدمج بنفسه (`git pull --ff-only origin adndoid-v2-edited`) ثم قال «انتا كمل بعد
هيك» لبقية خطوات التشغيل. القياس قبل أي كتابة: HEAD = `66b6e11cd2ce0dffa7a4ac13e275e90094e5cadb`،
`0	0` مقابل origin، و`git status --porcelain -- app resources config routes database` فارغ،
والكلاسات الثلاث نازلة بتاريخ 07:45.

ما نُفِّذ: `view:clear` (INFO Compiled views cleared successfully)، `config:clear`،
`queue:restart`، `systemctl restart php8.4-fpm` (active وnginx active)، ثم
`supervisorctl restart "laravel-worker:*" "laravel-worker-documents:*" "laravel-worker-faces:*"`
→ الأربعة RUNNING بأرقام عمليات جديدة 1497836 / 1497837 / 1497846 / 1497851 والعمر بالثواني
(إثبات إعادة الإقلاع، لا مجرد `queue:restart`). لا `migrate` ولا `composer install` ولا
`route:clear`: لا migration ولا `composer.json`/`package.json` ولا `routes/` في دلتا الكوميت.

برهان حيّ (سكربت مؤقت بـwww-data ثم حُذف): الحارس يقبل `storage/logs/laravel.log`
و`/var/log/nginx/error.log` ويرفض `/var/log/auth.log` و`.env` بصيغتيها المباشرة
والمتسلّلة (`storage/logs/../../.env`)؛ ذيل اللوغ 244 مدخلًا صنّفها الكتالوج (24 نمطًا) إلى
«مرفق واحد لم يُحفظ» 33، «رفض النظام طلب تسجيل» 20 (يمنع المستخدم)، «مرفقات ضاعت بعد حفظ
الطلب» 12 (حرج)، «وثائق مطلوبة غير مرفوعة» 4؛ السطر الخام غير المصنّف أعطى `known=0 sev=حرج`
كما يقضي العقد. التوقيع مثبّت على الإنتاج: 20 سطر رفض في الذيل كلها تحت رمز واحد `E-2A44`.

**فجوة مقاسة ولا يجوز اعتبارها نجاحًا:** `identity_raw` و`file_id_number_raw` طلعا `-` على كل
سطور الرفض العشرين، لأن Task 5 (إضافة الحقلين إلى سطري ⛔ و💥 في `GeneralRegistrationController`)
لم يُنفَّذ بعد. الكلاسات الثلاث **خاملة** على السيرفر: لا طريق ولا متحكّم ولا view، فما ظهر شيء
جديد في اللوحة. هذا متوقّع من الخطة ولا يعني أن الميزة حيّة.

فحوص ما بعد النشر: لا سطر لوغ واحد بعد 07:51 (آخر ERROR هو 07:46:04 «The -f option does not
exist» من أمر طرفية، ليس من المسار المنثور)؛ `/` → 200 بـ754211 بايت (موطئ `SQLSTATE` الوحيد
هو نص regex داخل `errorTracker` نفسه، لا خطأ)، `/login` → 200، POST `/users/generalRegistration/store`
بلا CSRF → 419 لا 500، و39 ملف view مُصرَّف أُعيد بناؤه؛ `failed_jobs` = 325 إجمالًا و**0**
اليوم و**0** في آخر ساعتين (أحدثها 2026-12-04 على طابور documents، وهو معروف مسبقًا)، و`jobs`
default = 0 معلّق و0 محجوز؛ `client_max_body_size` = 512M عام و1G للموقع (أعلى بكثير من حد
1 MiB للشرائح). التراجع إن طُلب: `git reset --hard b2fec362` + نفس إعادة التشغيل — مدمّر
ولا يُنفَّذ إلا بأمر صريح.

## Task 2 — recheck 3 رجع `Needs fixes` → جولة 4 مفتوحة

المراجع أنهى عمله عند سقف 150 لفة فسُجّل `failed`، لكن ملفه `task-2-recheck-3.md` (30316 بايت)
مقيس فيه 25 طفرة كل منها `restored: IDENTICAL`، فأخذتُ الملاحظات كما هي. الحكم المطلوب:

- **N1 (Important):** شرط «يحمل رقمًا» في قاعدة الأسماء يدمج كلاسات مختلفة تنتهي برقم واحد
  (`SyncControllerV4.php` مقابل `DeviceRegistryControllerV4.php` → `E-8E8C`؛ `index-2` مقابل
  `index-3` → `E-1315`). **Ruling: خيار التضييق لا خيار الإعلان** — `#(?<![a-z])\d{2,}|_\d|\d{4,}#i`
  مع اختبار تثبيت بالاسم. السبب: الدمج الصامت يُبطل غرض الصفحة كله (حدثان في رمز واحد)،
  والمراجع قاس أن المرشّح يمرّق 19 اختبارًا ويفصل اسمَي V4. الثمن المقبول: اسمان بفارق رقم
  واحد فردي يبقيان توقيعين، وهذا صحيح لأنهما صفحتان مختلفتان فعلًا.
- **N2:** «24 طفرة» ادّعاء غير مثبّت والمصفوفة 23 صفًا → يُطلب عدّ حرفي لمصفوفة الجولة 4.
- **N3:** اختبار الاستقرار يمرّ تحت `normalize → ''` → يُضاف `assertNotSame('', $first)`.
- **N4:** الإعلان 1 في §4 يقول اندماجًا ولا يذكر أن عرض الرقم هو الفاصم (`x.php:12` ≠ `x.php:<n>`،
  بينما `:120` = `:135`) وأن لينكس ≠ ويندوز → يُعاد صياغته ليطابق المقيس.
- **N5:** الوسام السابع `…` من قاعدة ذيل الاستثناء غير مذكور في عقد §5 → يُضاف للمفردات.
- **N6 (عليّ لا على الموفّر):** عقد `task-2-package.md` وعبارة الخطة «19 اختبارًا (الحزمة 27)»
  صارا قديمين بعد Task 3 → أُعيد ترقيمهما بعد إغلاق الجولة 4.
- **N7 (عليّ):** 7 خطوات commit في الخطة تستخدم `git add` على ملف متجاهَل بلا `-f` → أُصلحت
  بسوّاقة `lint/fix-plan-gitadd-forced.php`؛ md5 الخطة `61d84e21288277069144d6e5514a42da`،
  والتكافؤ ظلّ أخضر (`class identical: YES`، `tests identical: YES`).

**Dispatch round 4:** موفّر جديد `adfcf7cddad646d80` بالمواصفة
`task-2-fix4-brief.md`. مهارة SDD تطلب ترقية النموذج للجولات ≥4، وأداة الوكيل هنا لا تكشف
معلّم نموذج → **الجلسة ترث نموذجها، مسجّل كبديل**.

## Task 3 — المراجع لم يكتب بعد

`task-3-review-1.md` غير موجود في مساحة العمل حتى 07:56 والموفّر `afc4a944a786ae80d` انطلق
قبل ذلك؛ لا إعادة إرسال قبل التأكد من موته فعلًا (سجل الجلسات يخبر، لا التخمين).

MD;

file_put_contents($ledger, $s.$block);
printf("ledger md5=%s size=%d\n", md5_file($ledger), filesize($ledger));
