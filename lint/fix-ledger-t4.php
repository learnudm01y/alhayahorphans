<?php
$ledger = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($ledger);
if (strpos($s, '## Task 4 — تدقيق قبل الإرسال') !== false) {
    echo "ALREADY RECORDED\n";
    exit(0);
}

$block = <<<'MD'

## Task 4 — تدقيق قبل الإرسال: عيب مخطط في الخطة (R-T4a)

قرأت مواصفة Task 4 مقابل الشجرة قبل أي dispatch. الشجرة صحّحت شكّي الأول: ملف الاختبار
المشترك **كلاس PHPUnit** (`class PortalDiagnosticsTest extends TestCase`) فيه
`createApplication()` يعزل `storage/` ويحوّل كل الاتصالات إلى `sqlite :memory:`، فأسلوب
`public function test_...` في كتل الخطة صحيح وليس Pest.

العمود المسلّم به من `data` موجود حرفيًا (`data_first_name`/`data_father_name`/
`data_grand_father_name`/`data_family_name` من `database/migrations/2025_05_06_115550_create_data_table.php`)
وتجميع الاسم الرباعي هو النمط الموجود أصلًا في `app/DataTables/UnifiedPeopleDataTable.php:117`
و`RecordsManagementeDataTable.php:81`، فالتكرار هنا التزام بالمعمول لا استنساخ عشوائي.
وعقد «بريد المستعمل هو الهوية» مؤكّد بسطر حيّ: `GeneralRegistrationController.php:2335`
يفتّش `['email' => $request->input('data_id_number')]`.

**لكن** فرع الـ`sponsorship` كان يقرأ `sponsor_name`، و`sponsor_name` ليس عمودًا في
`sponsorships` إطلاقًا: هو في `sponsors` (`2025_05_01_124442_create_sponsors_table.php:22`)،
أما `sponsorships` فعموداه `orphan_name` و`guardian_name`
(`2025_12_04_000001_create_sponsorships_table.php`). لو نُفّذ كما هو لكان الاختبار **أخضر**
(الكلاس يصنع الجدول بنفسه في sqlite) والسلوك على الإنتاج يعيد اسمًا فارغًا دائمًا.

**Ruling R-T4a:** `sponsor_name` ← `orphan_name` في الأربعة مواضع (الـschema، الـinsert،
قائمة `fill()`، فرع `resolve()`). السبب: صاحب السطر هو المكفول لا الكفيل، والعمود موجود.
الثمن إن خطئت: الاسم المعروض تحت عائلة sponsorship قد يكون اسم اليتيم بينما يقصده اسم الكفيل
— تُراجع في Task 7 عند صياغة العمود. نُفِّذ بسوّاقة `lint/fix-plan-t4-orphan-name.php`؛
md5 الخطة `76f81d08c0ac458cbeb28ec3eef42507`، وولا mention متبقٍ لـ`sponsor_name` في §Task 4.

**التسلسل (لا توازي على ملف مشترك):** موفّر جولة 4 (`adfcf7cddad646d80`) يعمل الآن على
`ErrorSignature.php` + `tests/Feature/PortalDiagnosticsTest.php`. مهارة SDD تمنع موفّري تنفيذ
متوازيين، وTask 4 و5 و6 كلها تضيف دوالًا في نفس ملف الاختبار، فإرسال Task 4 مؤجّل حتى تُغلق
جولة 4 أو تُرفض. ريثما ينتهي، أُرسل تدقيقًا **قراءة فقط** للمهام 5–7 على نفس صنف العيب
(أسماء أعمدة/مثبّتات أسطر/أوامر وجود) إلى `plan-audit-t5-t7.md` بالموفّر `a14eed7ebb2b7235d`.
المواصفة أُعيد توليدها من الخطة المصحّحة: `task-4-brief.md` الآن 336 سطرًا وفيه 5 مواضع
`orphan_name`.

MD;

file_put_contents($ledger, $s.$block);
printf("ledger md5=%s size=%d\n", md5_file($ledger), filesize($ledger));
