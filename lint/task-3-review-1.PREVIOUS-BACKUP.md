Needs fixes

# مراجعة Task 3 — `ErrorCatalog` (جولة 1)

المراجع لم يُعدّل أيًا من الملفين المسلَّمين ولم يلمس البريف:

```
dc1e74f24c240da4af9ba945c3a8579a *app/Support/PortalDiagnostics/ErrorCatalog.php   (قبل وبعد)
05e9ee4da8b4d923b7ee81244133f78b *tests/Feature/PortalDiagnosticsTest.php
2a7ad48caa6166d14ebaa79eb06ad608 *app/Support/PortalDiagnostics/ErrorSignature.php  (ساكن طوال المراجعة)
```

الحزمة الكاملة، مرّتان (قبل تحوّل HEAD وبعده)، و`ErrorSignature.php` ساكن قبل كل تشغيل وبعده:

```
$ php artisan test --filter=PortalDiagnosticsTest
  Tests:    45 passed (253 assertions)
  Duration: 13.87s        (التشغيل الثاني: 45 passed (253 assertions), 10.44s)
```

الرقم المرجعي المعتمد في هذه المراجعة هو **45 passed (253 assertions)** مع `ErrorSignature.php` على قيمة السكون `2a7ad48caa6166d14ebaa79eb06ad608` (فحصتُ md5 قبل كل تشغيل كامل وبعده).

طفرة المُراجِع الآخر حدثت بعد قياساتي: تشغيل أخير أجريتُه وقيمة الملف `0b4f46b07434be8f2a8f481b72beedde` (لا `2a7ad48…`) أعطى

```
$ md5sum app/Support/PortalDiagnostics/ErrorSignature.php
0b4f46b07434be8f2a8f481b72beedde *app/Support/PortalDiagnostics/ErrorSignature.php
$ php artisan test --filter=PortalDiagnosticsTest | grep Tests:
  Tests:    45 passed (254 assertions)      <- توكيد واحد إضافي، ولا حمراء
$ md5sum app/Support/PortalDiagnostics/ErrorCatalog.php
dc1e74f24c240da4af9ba945c3a8579a *app/Support/PortalDiagnostics/ErrorCatalog.php   (لم يتغيّر)
```

أي أن طفرة Task 2 المسجَّلة عندي ليست حمراء ولا أثر لها على أي ملاحظة في هذه الجولة؛ أُبلغ بها كما طُلب، وأعيد القياس عند السكون عند الحاجة.

**وأثناء كتابة هذا التقرير** تحرّك ملف الاختبار نفسه بيد المُراجِع الآخر (لم أمسّه): `ace64d4d7b63f34c04400a11dade722c` بدل `05e9ee4da8b4d923b7ee81244133f78b`. الفرق مقابل نسخة `task-3-package.md` (التي كانت مطابقة قبلها بايت-ببايت) كله في ممتلكات Task 2 — توكيد `assertNotSame('', $first)` عند السطر 185 ودالة `test_a_class_name_ending_in_one_digit_is_not_folded_into_another_class`:

```
$ diff lint/t3rev1-pkg-test-copy.php tests/Feature/PortalDiagnosticsTest.php
184a185
>         $this->assertNotSame('', $first);
382a384,397
>     public function test_a_class_name_ending_in_one_digit_is_not_folded_into_another_class(): void
$ grep -c "    public function test_" tests/Feature/PortalDiagnosticsTest.php   -> 32   (كانت 31)
$ php artisan test --filter=PortalDiagnosticsTest
  Tests:    46 passed (256 assertions)
```

قطع Task 3 الخمسة لم تُمَسّ موضعًا ولا محتوى (`prodSamples` سطر 465، والدوال عند 487 و497 و507 و527)، وبقيت خضراء في كل تشغيل. فأرقام الاعتماد المعتمدة لقياسي الأصلي: **45 passed / 253 assertions / 31 دالة**؛ وما فوقها من Task 2 لا مني.

عدد دوال الاختبار `grep -c "    public function test_" tests/Feature/PortalDiagnosticsTest.php` => `31`، والملف `522` سطرًا. لا حمراء من Task 2 في أي تشغيل، فلم تحتَج إلى إعادة قياس للطفرة المزعومة.

المقارنة بالمسلَّمات: نسخة ملف الاختبار داخل `task-3-package.md` مطابقة بايت-ببايت للملف الحيّ:

```
package copy bytes=30781 real bytes=30781
package test copy identical to file: YES
```

ومقارنة الملف بمرجع جولة الإصلاح `cmp lint/task3-fix1-after.php app/Support/PortalDiagnostics/ErrorCatalog.php` => `IDENTICAL`، أي أن إعادة مزامنة البريف لم تُدخل أي سطر إلى الصنف ولم تُخرج منه.

### طوارئ الشجرة (ملاحظة، ليست عيبًا في التاسك)
`HEAD` كان `b2fec362` عند أول فحص لي، وصار `66b6e11cd2ce0dffa7a4ac13e275e90094e5cadb` عند فحصي الأخير:

```
$ git reflog -5
66b6e11c HEAD@{0}: commit: fix bugs 8-12-2026
b2fec362 HEAD@{1}: commit: fix bugs 6-12-2026-2
$ git log -1 --format='%an %ad'  -> mfarra2010 Tue Dec 8 09:42:20 2026 +0200
```

أنا لم أشغّل أي أمر كتابة على git (لا commit، لا `git add`، لا stash، لا reset): `git diff --cached --name-only | wc -l` => `0`. صاحب المستودع أودم بنفسه حزمة `fix bugs 8-12-2026` وتشمل `app/Support/PortalDiagnostics/ErrorCatalog.php`؛ والمحتوى المودَع يطابق الشجرة حرفيًا (`git show HEAD:...ErrorCatalog.php | md5sum` => `dc1e74f24c240da4af9ba945c3a8579a`)، فقياساتي لا تتأثر، لكن شرط «HEAD يبقى b2fec362» لم يعد قائمًا ولا بيدي. ملف الاختبار ما زال خارج التعقّب: `git check-ignore -v` => `.gitignore:96:/tests/Feature/*`، وهو ما يفسّر سطر `git add -f` المضاف حديثًا في §Task 5 من البريف (وهو الفرق الوحيد بين نسخة البريف المودَعة ونسخة الشجرة داخل §Task 3).

---

## 1) جدول الملاحظات

| # | الوصف | الحكم |
|---|---|---|
| N1 | صفّ 13 لا يُطابق السطر الذي يكتبه النظام فعلًا (`SPONSORSHIP NOT FOUND` بمسافات، لا `_`) | Important |
| N2 | صفّ 21 (`QUEUE JOB FAILED`) بلا أي مُصدِر في المستودع، وبعد E3 صار زينة | Important |
| N3 | العائلة المُدخلة تُتجاهل عند المطابقة، وTask 6 يبني عمود العائلة والعدّ على العائلة المُعادة بينما يُصفّي بمصدر الملف | Important |
| N4 | الاختبارات لا تكتشف ابتلاعًا غير شامل: طفر `#client:#` في صفّ 17 أبقى 18/18 أخضر وابتلعت صفوف 18-24 | Important |
| N5 | مفردات `SEVERITIES` و`portal|browser|workers|server` غير مثبّتة باختبار (طفرتا severity/family خضراوان) | Minor |
| N6 | صفّ 10 يبتلع `UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE` (فرع سليم مقصود) ويصنفه «يمنع المستخدم» | Minor |
| N7 | محدّد `u` مختلط (صفوف 1-9 ضد 10-24): سطر بخاطئ بايت غير UTF-8 يُصنَّف تارة ولا يُصنَّف تارة | Minor |
| N8 | فرع عدم التصنيف حسّاس لحالة `$level` (`'error'` => تنبيه أعمال) | Minor |
| N9 | عشرة صفوف بلا عيّنة في المزوّد — وهو السبب الجذري لـ N1/N2/N5 | Minor |
| N10 | تنسيق صفّ 19: `)` ثم سطر ثم `,` (نقل حرفي من البريف، لا أثر سلوكي) | Minor |

### N1 (Important) — صفّ 13 ميت أمام السطر الحقيقي

الدليل من الكود: `app/Http/Controllers/Users/ShowGeneralRegisrationController.php:743`

```
Log::error('SPONSORSHIP NOT FOUND', ['identity' => $userIdNumber]);
```

وبحث الحرف في بقية المستودع لا يعيد أي `SPONSORSHIP_NOT_FOUND` خارج الكتالوج والمسودّات:

```
$ grep -rn "SPONSORSHIP_NOT_FOUND" app resources routes database config tests | grep -v ErrorCatalog
(none = no emitter)
```

القياس على `describe()` — `php lint/t3rev1-emitters.php`:

```
SPONSORSHIP NOT FOUND  (actual emitter, ShowGeneralRegisrationController:743)        input-fam=portal  => known=false row-fam=portal  sev=حرج        title=[2026-12-07 04:00:01] production.ERROR: SPONSO
SPONSORSHIP_NOT_FOUND  (catalog literal, row 13)                                     input-fam=portal  => known=true  row-fam=portal  sev=يمنع المستخدم title=لا كفالة مقابلة لرقم الهوية عند فتح الصفحة
```

النمط `#SPONSORSHIP_NOT_FOUND#` حرفيّ (شرطة سفلية) فلا يمس النص المكتوب بالمسافات: الصفّ لا يفوز أبدًا، والسطر الحيّ يسقط في `known => false` بخطورة `حرج` بدل `يمنع المستخدم` وبلا سبب ولا إجراء. الإصلاح المقترح سطر واحد في النمط (فرع مضاف أو استبدال الحرفين).

### N2 (Important) — صفّ 21 بلا مُصدِر بعد E3

```
$ grep -rn "QUEUE JOB FAILED" app resources routes tests        -> لا شيء خارج الكتالوج
$ grep -rn "QUEUE JOB FAILED" vendor/laravel/framework/src       -> (none above = no emitter)
```

وسطري المسح الذي بنيتُه أنا (لا الكود) هو الوحيد الذي يوقظه من `php lint/t3rev1-audit.php`:

```
OK   want=21  winner=21  known=true  fam=workers sev=حرج        title=وظيفة صفّ فشلت
  line: [2026-12-07 03:21:01] production.ERROR: QUEUE JOB FAILED {"job":"App\Jobs\Sync2Drive","attempts":3}
```

وبالمقابل، الشكل الذي يبلّغ به لارافيل عن صفّ مكسور فعلًا لا يقع عليه:

```
Queue failure as Laravel actually reports it (no "QUEUE JOB FAILED" text)            input-fam=workers => known=false row-fam=workers sev=حرج
failed_jobs first exception line (Task 6 feeds this to describe)                     input-fam=workers => known=false row-fam=workers sev=حرج
```

صفّ 21 إذاً وعدٌ معروض («وظيفة صفّ فشلت» + إجراء `queue:retry`) لا يفي به أي سطر لوغ في هذا المستودع. لا أطلب إحياءه بقاعدة مستوى (انظر E3)، بل إمّا حذفه أو ربطه بالمُصدِر الحقيقي، مع العلم أن Task 6 يأتي بحوادث الصفّ من جدول `failed_jobs` لا من اللوغ (`docs/superpowers/plans/2026-12-07-portal-diagnostics.md:2379-2407`).

### N3 (Important) — العائلة المُعادة تتعارض مع تصفية التبويب في Task 6

`ErrorCatalog.php:127` يعيد `$entry + ['known' => true]` أي عائلة **الصفّ**، ويُهمل `$family` المُدخلة. القياس (`php lint/t3rev1-emitters.php`):

```
RCLONE_TIMEOUT logged from a portal request (laravel.log, portal tab)                input-fam=portal  => known=true  row-fam=workers sev=حرج        title=انتهت مهلة رفع Drive
client:upload-chunk carrying the server response text (browser tab)                  input-fam=browser => known=true  row-fam=portal  sev=حرج        title=تعذّر إنشاء مجلد الرفع المؤقت
TEMP_UPLOAD_SWEEP_FAILED logged by AttachmentIngest during a portal request          input-fam=portal  => known=true  row-fam=workers sev=تنبيه أعمال title=كنس مجلدات الرفع المؤقت فشل
```

وسلسلة الاستهلاك في البريف مضبوطة على نفس القيم: `newRow()` تأخذ `'family' => (string) $described['family']` (سطر 2121)، بينما التصفية بمصدر الملف `if ($filters['source'] !== 'all' && $filters['source'] !== $family)` (سطر 1956)، والعدّ على العمود المُعاد `$counts['family'][$row['family']]` (سطر 2470). النتيجة المقيسة: صفّ يظهر تحت تبويب وهو معدود في تبويب آخر. ولا يوجد أي اختبار يثبّت العائلة عند المطابقة: المزوّد يمرّر `$source` ولا يعاود المطالبة بها (assertions على `known` و`severity` و`title` و`action` فقط). سطر واحد في المزوّد (`$this->assertSame($source, $described['family'])`) يكشف القرار أمامك بدل أن يُتخذ ضمنيًا في Task 6.

### N4 (Important) — حارس الأنماط لا يرى الابتلاع غير الشامل

طفر `#client:upload-chunk#` => `#client:#` في صفّ 17 (سطر لا يطابق النص الفارغ ولا العيّنة العشوائية، فلا يراه الحارس):

```
$ T3REV1_VARIANT=mutGreedyClient php artisan test lint/T3Rev1RevertTest.php
  Tests:    18 passed (140 assertions)
```

أي أن الاختبارات الأربعة كلها خضراء، بينما الأثر الحقيقي مقيس (`php lint/t3rev1-edge.php`):

```
M2 client:window_error {"message":"Cannot read x"}      real=>حرج|خطأ JavaScript غير  mutant=>يمنع المستخدم|فشل جزء من رفع مجز
M2 client:promise_rejection {"message":"fetch failed"   real=>حرج|خطأ JavaScript غير  mutant=>يمنع المستخدم|فشل جزء من رفع مجز
M2 RCLONE_TIMEOUT after a client tag: client:whatever   real=>حرج|انتهت مهلة رفع Dri  mutant=>يمنع المستخدم|فشل جزء من رفع مجز
```

هذا هو صنف العطل الذي أخفاه E2 بالضبط، والحارس الحالي لا يمنعه. الاختبار الذي يوقفه موجود عمليًا عندي: `lint/t3rev1-audit.php` يثبت لكل صفّ عيّنته الخاصة، فيصبح `MISS` فورًا عند أي ابتلاع.

### N5 (Minor) — مفردات الخطورة والعائلة بلا تثبيت

```
$ T3REV1_VARIANT=mutNewSeverity  php artisan test lint/T3Rev1RevertTest.php  ->  Tests:    18 passed (140 assertions)
$ T3REV1_VARIANT=mutNewFamily    php artisan test lint/T3Rev1RevertTest.php  ->  Tests:    18 passed (140 assertions)
```

الأولى جعلت خطورة صفّ 21 `تحذير` (تسمية خامسة خارج `ErrorCatalog::SEVERITIES`)، والثانية عائلة `queue` خارج `portal|browser|workers|server`؛ لم يفشل شيء. الحالة المسلَّمة نظيفة قياسيًا — `php lint/t3rev1-audit.php`:

```
SUMMARY compile-bad=0 family-bad=0 severity-bad=0 distinct-titles=24
```

لكن عقد الشرائح والتبويبات غير محروس من الجولة 4 فصاعدًا؛ إعاءان داخل حلقة الحارس القائمة يكفيان.

### N6 (Minor) — صفّ 10 يعمّم فرعًا مقصودًا أنه سليم

المُصدِر يفرّق صراحة بين الحالتين (`ShowGeneralRegisrationController.php:2226-2244`: تعليق «لا نجعل غياب الحقول خطأً عالميًا إذا كانت الجمعية لا تدير أي حقل»)، ومع ذلك النمط غير مثبّت الطرف فيبتلع الثاني:

```
UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE (real emitter, benign branch) input-fam=portal  => known=true  row-fam=portal  sev=يمنع المستخدم title=وصل طلب تحديث بلا أي حقل
```

الحالة الثانية تُسجَّل `Log::warning` والمسار **يستمر ناجحًا**، فتصنيفها «يمنع المستخدم» مع سبب «جلسة سقطت» يضلل الأدمن. `#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED(?!_)#` يفصلهما دون مساس بصفّ آخر.

### N7 (Minor) — `u` على نصف الكتالوج

الصفوف 1-9 تحمل `u` و10-24 لا تحمل. قياس سطر لوغ فيه بايت غير سليم (`php lint/t3rev1-edge.php`):

```
utf8 row1 with u  result=false warn=NULL
utf8 row5 no u    result=0 warn=NULL
utf8 describe() known=false sev=حرج warn=NULL
row9(u) with latin token + bad byte: false
```

لا تحذير إذن، فلا خطر `ErrorException` ولا تعطيل للصفحة (مهمّ: تحققتُ من هذا تحديدًا لأن `describe()` لا يكبت شيئًا). الأثر التصنيفي: سطر يحمل `⛔ رفض التسجيل العام` مع بايت فاسد يعود `known=false` بينما مقابللات لاتينية تصنَّف. الإنتاج يقرأ أحيانًا أسطرًا خامًا من `error.log` عبر `readRaw`، فالخلط له أثر. E1 اختار نقل `u` إلى آخر النمط فامتدّ على الفرع اللاتيني أيضًا (السطر الأخير في المقتبس أعلاه)؛ صيغة بلا `u` أو صفّان مستقلّان يجنّبان ذلك.

### N8 (Minor) — حالة `$level`

```
level 'ERROR'   => sev=حرج
level 'error'   => sev=تنبيه أعمال
level 'critical' => sev=تنبيه أعمال
level 'CRITICAL' => sev=حرج
```

آمن اليوم لأن `LogTailer.php:228` يمرّر `strtoupper($matches[2])`، لكن `describe(string $level)` لا يُطبِّع بنفسه، ومن يستدعيه من مسار آخر (nginx في Task 6 مثلًا) يُهدّر الخطورة بصمت.

### N9 (Minor) — الصفوف العشرة بلا عيّنة

وهي بعينها التي ذكرتْها جولة الإصلاح: 6، 7، 8، 10، 13، 18، 20، 21، 22، 24. لا شيء يثبت أنها تفوز بأنفسها، ومن هنا وُلدت N1 وN2 وN5. عيّنات الممرّ الثمانية عشر كلها وصلت إلى صفّها المقصود (جدول المسح في §3)، فإضافتها إلى `prodSamples()` cheap ومباشرة.

### N10 (Minor) — تجميل

`ErrorCatalog.php:92-93` إغلق القوس في سطر ثم الفاصلة في الذي يليه (نقل حرفي عن البريف، وقد أثبّتُّ أن الملف يطابق `lint/task3-fix1-after.php`)؛ `php -l` => `No syntax errors detected`، فلا أثر سلوكي. أُبقيتها للقراءة لا للإصلاح.

### نظافة النص العربي

```
$ php lint/scan-cjk.php app/Support/PortalDiagnostics/ErrorCatalog.php tests/Feature/PortalDiagnosticsTest.php docs/superpowers/plans/2026-12-07-portal-diagnostics.md
  ErrorCatalog.php                   clean
  PortalDiagnosticsTest.php          clean
  2026-12-07-portal-diagnostics.md   clean
  ALL CLEAN           (exit=0)
```

### تكافؤ البريف والشجرة

```
$ php lint/verify-task3-sync.php
  task3 window: 902..1170 | fences: 924, 998, 1007, 1153, 1167
  class identical: YES
  class verbatim-in-file: YES
  tests verbatim-in-file: YES
  rows in file: 24
  rows in plan block: 24
```

والسؤال المطروح («هل ابتلعت المزامنة تغييرًا كان يجب أن يدخل الملف؟») مقيس بمقارنة §Task 3 بين نسخة البريف قبل جولة الإصلاح وبعدها — الخرج كاملًا هو فقط: سطر المزوّد الجديد، الدالتان الجديدتان، التصحيحات الثلاثة، وسطر التوقّع في Step 4؛ لا سطر نثر حُذف ولا صفّ تغيّر ترتيبه:

```
>             ['⚠️ تعذر إكمال رفع الملف — انقطع الاتصال', 'portal', 'حرج', 'update_chunk_alt'],
>     public function test_no_catalog_pattern_is_ill_formed_or_matches_everything(): void
>     public function test_a_raw_error_line_is_not_hijacked_by_a_level_pattern(): void
< self::row('#تعذر إكمال رفع الملف#u|UPDATE_ATTACHMENT_CHUNK_FAILED'   > self::row('#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u'
< self::row('#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#'           > self::row('#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#'
< self::row('#QUEUE JOB FAILED|production\.ERROR#'                     > self::row('#QUEUE JOB FAILED#'
< Expected: PASS — صفوف الـ data provider + اختبار واحد في هذا Task   > Expected: PASS — 15 مجموعة مزوّد + 4 اختبارات لهذا Task (...)
```

وعنوان التاسك صار `### Task 3: ErrorCatalog — 24 نمطًا` في النسختين (المودَعة والشجرية)، مطابقًا للعدد المقيس 24.

---

## 2) الأحكام الثلاثة — موقفي مع الدليل

منهجية دورات الـ revert: لم أكتب ولا بايت واحدًا إلى `ErrorCatalog.php`. بنيتُ نسخًا معزولة تحت `lint/t3rev1-var/` (namespace `T3Rev1\Var`) بنسخة سائق `lint/t3rev1-build.php` التي تتوقّف لو لم يكن لكل مرسٍ وقوع وحيد، ونسختُ أجسام الاختبارات الأربعة **بايت-ببايت** من ملف الاختبار المسلَّم إلى `lint/T3Rev1RevertTest.php` (المقاطع تُقتطع من `/** عيّنات حرفية` إلى قوس الصنف)، وشغّلتُها بالعدّاء الحقيقي بعد تهيئة التطبيق (`Tests\TestCase` + `createApplication`) فآلية `ErrorException` هي نفسها في الحزمة. الشاهد:

```
$ T3REV1_VARIANT=real php artisan test lint/T3Rev1RevertTest.php
  Tests:    18 passed (140 assertions)
```

### E1 — أوافق. `'#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u'`

البرهان على أن النص الأصلي كان ميتًا ومُصدرًا للتحذير (`php lint/t3rev1-edge.php`):

```
E1 form brief-as-written  ar=false token=false random=false warn='preg_match(): Unknown modifier \'|\''
E1 form applied-by-E1     ar=1 token=1 random=0 warn=NULL
E1 form grouped-u         ar=1 token=1 random=0 warn=NULL
E1 form no-u              ar=1 token=1 random=0 warn=NULL
```

الفرع الأول يغلق المحدّد فتُقرأ `u|UPDATE_...` كوسوم: `preg_match` يعيد `false` (لا 0) للنصين معًا، أي صفّ لا يفوز أبدًا + تحذير في كل عملية تصنيف تتجاوز الصفوف 1-8. تحت معالج لارافيل يتحوّل التحذير إلى `ErrorException` — مقيس بدورة revert كاملة:

```
$ T3REV1_VARIANT=revE1 php artisan test lint/T3Rev1RevertTest.php
  FAILED … real prod lines map to catalog with data set #5 … #14   ErrorException  preg_match(): Unknown modifier '|'
  FAILED … uncatalogued error still surfaces with own code         ErrorException
  FAILED … no catalog pattern is ill formed or matches everything
  FAILED … a raw error line is not hijacked by a level pattern     ErrorException
  Tests:    13 failed, 5 passed (45 assertions)
```

13 حمراء بأسمائها تطابق ما أبلغته جولة الإصلاح. الصيغة المطبَّقة هي أحد شكلين مكافئين (والثالث `no-u` يخلع `u` تمامًا — انظر N7). لا ملاحظة على الحكم.

### E2 — أوافق، والحارس المُلحَق يمسكه فعلًا

الفرع البديل الفارغ يطابق أي نص، فصفّ 19 يبتلع كل ما بعده. دورة revert:

```
$ T3REV1_VARIANT=revE2 php artisan test lint/T3Rev1RevertTest.php
  FAILED  real prod lines map to catalog with data set #13
  FAILED  uncatalogued error still surfaces with own code
  FAILED  no catalog pattern is ill formed or matches everything
          نمط بفرع بديل فارغ يطابق كل شيء: #RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#
  FAILED  a raw error line is not hijacked by a level pattern
  Tests:    4 failed, 14 passed (116 assertions)
```

وعلى سؤال «هل يمسك الحارس فرعًا فارغًا **مُحدثًا** في صفّ ليس فيه واحد؟» — نعم، مقيس بطفرة على صفّ 5:

```
$ T3REV1_VARIANT=mutEmptyAlt php artisan test lint/T3Rev1RevertTest.php
  FAILED  real prod lines map to catalog with data set #5 #9 #10 #12 #13 #14
  FAILED  uncatalogued error still surfaces with own code
  FAILED  no catalog pattern is ill formed or matches everything
          نمط بفرع بديل فارغ يطابق كل شيء: #MISSING_REQUIRED_ATTACHMENTS|#
  FAILED  a raw error line is not hijacked by a level pattern
  Tests:    9 failed, 9 passed (64 assertions)
```

وأثرها على الفرع الاحتياطي مقيس أيضًا (`php lint/t3rev1-edge.php`):

```
M1 uncatalogued line => known=true row-winner=5 title=وثائق مطلوبة غير مرفوعة عند الطلب
```

لكن نطاق مسكه محصور في «يطابق النص الفارغ/العيّنة العشوائية» — وهو ما لا يعمّ كل ابتلاع، وهذا هو N4.

### E3 — أوافق، مع تصحيح نطاق الخطر الذي ذُكر في التقريرين

الحكم سليم، والأثر المباشر محسوس على سطر خام (`php lint/t3rev1-edge.php`):

```
E3 real(E3 applied)   known=false fam=server  sev=حرج        title=[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف
E3 revE3 (brief text) known=true  fam=workers sev=حرج        title=وظيفة صفّ فشلت
E3 revE3 portal-ish ERROR line => known=true fam=workers sev=حرج title=وظيفة صفّ فشلت
```

والمصفوفة التي أبلغتها جولة الإصلاح مؤكَّدة: revert E3 يُحمرّ اختبارًا واحدًا مسمًّى فقط (`Tests: 1 failed, 17 passed`) — `test_a_raw_error_line_is_not_hijacked_by_a_level_pattern`. لا اختبار سابق كان يمسكه.

ما لم يقله التقرير، وأضفته قياسًا: في مسار Task 6 الحيّ لم يكن `production\.ERROR` ليطابق أبدًا، لأن `haystack()` يبني من `$entry['message']` لا من السطر الكامل (`plan:2150-2155`)، و`LogTailer::ENTRY = '/^\[(...)\] \w+\.([A-Z]+): (.*)$/s'` يقذف البادئة إلى المجموعة الثالثة (`LogTailer.php:12, 210-214`). فالفرع كان قنبلتين معًا: ميّت في الإنتاج، ومختبئ في الاختبارات. حذفه يوحّد السلوك ولا يسلب شيئًا.

**ماذا يلزم ليكون الحكم خاطئًا:** (1) أن يقرّر Task 6 تمرير السطر الخام كاملًا إلى `describe()` بدل `message`، عندها يصبح كل ERROR بلا تصنيف صفّ 21 — وهو ما يمنعه الاختبار المثبّت، فيبقى الحكم صحيحًا على أيّ من القراءتين؛ أو (2) أن يكون مقصود §109 من المواصفة («صفّ في failed_jobs | workers | حرج») أن يُغطّى من **اللوغ** لا من الجدول: لا أظنّه كذلك، لأن البريف نفسه يجلب حوادث الصفّ من `failed_jobs` عبر `DB`/`Schema` (plan:2379-2407) ويكتب عنوانها `'مهمة فاشلة في طابور …'` متجاهلًا عنوان الكتالوج. عندئذٍ يكون الفقد الوحيد هو N2، ولا يُردّ بجعل علامة مستوى نوعَ خطأ.

---

## 3) مسح الصفوف غير المغطّاة (الصفوف العشرة + أفرع بدائل)

كل سطر بنيته بنفسي من صيغة لارافيل الحقيقي (`[تاريخ] production.مستوى: رسالة {سياق}`)، والنتيجة مقيسة بـ `php lint/t3rev1-audit.php` (الفائز = أول صفّ يطابق، لا الصفّ المطلوب):

| صفّ | العيّنة المركّبة | الفائز | عائلة | خطورة | العنوان |
|---|---|---|---|---|---|
| 6 | `production.ERROR: تعذر تجهيز مجلد الرفع {"path":"storage/app/public/temp_uploads"}` | 6 | portal | حرج | تعذّر إنشاء مجلد الرفع المؤقت |
| 7 | `production.WARNING: أجزاء ناقصة، أعد المحاولة {"chunk":"3/10","upload_uid":"u-77"}` | 7 | portal | ضجيج | أجزاء من الملف لم تصل بالترتيب — إعادة المحاولة مصمّمة |
| 8 | `production.ERROR: تعذر إكمال الرفع المجزأ {"exception":"mkdir(): File exists"}` | 8 | portal | حرج | استثناء داخل الرفع المجزّأ لبوابة التسجيل |
| 10 | `production.ERROR: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED {"user_id":9,…}` | 10 | portal | يمنع المستخدم | وصل طلب تحديث بلا أي حقل |
| 13 | `production.WARNING: SPONSORSHIP_NOT_FOUND {"id_number":"4567890123"}` | 13 | portal | يمنع المستخدم | لا كفالة مقابلة لرقم الهوية… — **لكن انظر N1** |
| 18 | `production.WARNING: client:window_error {"message":"Cannot read properties of undefined"}` | 18 | browser | حرج | خطأ JavaScript غير ملتقط في صفحة المستخدم |
| 18 | `production.WARNING: client:promise_rejection {"message":"fetch failed"}` | 18 | browser | حرج | (فرع البديل الثاني يعمل) |
| 20 | `production.ERROR: RCLONE_TIMEOUT {"file":"id.jpg","secs":300}` | 20 | workers | حرج | انتهت مهلة رفع Drive |
| 21 | `production.ERROR: QUEUE JOB FAILED {"job":"App\Jobs\Sync2Drive","attempts":3}` | 21 | workers | حرج | وظيفة صفّ فشلت — **لكن انظر N2** |
| 22 | `production.WARNING: TEMP_UPLOAD_SWEEP_FAILED {"exception":"UnexpectedValueException"}` | 22 | workers | تنبيه أعمال | كنس مجلدات الرفع المؤقت فشل |
| 24 | `[07-Dec-2026 03:23:01 Europe/Amsterdam] PHP Warning: fopen(...) … public/index.php on line 21` | 24 | server | حرج | تحذير/فتك PHP خارج Laravel |
| 24 | `PHP Fatal error: Uncaught Error: Call to a member function get() on null …` | 24 | server | حرج | (فرع الفتك يعمل) |
| 9 | `production.ERROR: ⚠️ تعذر إكمال رفع الملف — انقطع الاتصال {"file":"hviya.pdf"}` | 9 | portal | حرج | فرع E1 العربي يعمل |
| 16 | `production.WARNING: client:image-processing-error {"message":"Invalid image data"}` | 16 | browser | يمنع المستخدم | فرع `(error|timeout)` الأول |
| 19 | `production.ERROR: RCLONE_EXECUTION_ERROR {"stderr":"token expired"}` | 19 | workers | حرج | فرع البديل الثاني |

**لا صفّ ميت بنيويًا**: الثلاثة والعشرون كلها وصلت إلى صفّها المقصود، والفائز لا يسبق أحدًا على حسد. والمخرج الكامل للتدقيق:

```
rows: 24
SUMMARY compile-bad=0 family-bad=0 severity-bad=0 distinct-titles=24
…
OK   want=24 winner=24 known=true fam=server sev=حرج title=تحذير/فتك PHP خارج Laravel
OK   want=-1 winner=-1 known=false fam=portal sev=تنبيه أعمال title=توقيع لم نره قط 42
OK   want=-1 winner=-1 known=false fam=portal sev=حرج title=[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف
```

الفرعان الاحتياطيان يعملان، ومستوى `ERROR` يشتقّ `حرج` و`WARNING` يشتقّ `تنبيه أعمال` كما صُمّم.

### الترتيب (contract أول مطابقة)

```
OK   want=14 winner=14 … title=المستخدم ألغى أداة القصّ      line: [2026-12-07 03:18:10] production.WARNING: client:cropper-callback-error {"message":"__cancel__","file_name":"i
OK   want=15 winner=15 … title=أداة القصّ فشلت على جهاز المستخدم  line: client:cropper-callback-error
OK   want=3 winner=3  sev=تنبيه أعمال  line: ⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings
OK   want=4 winner=4  sev=حرج          line: ⚠️ مرفقات لم تُحفظ في الطلب
```

والزوج الأول له سند في المُصدِر، لا في العيّنة المخلّقة وحدها: `resources/views/user/generalRegistration/javascript/documentUpload.blade.php:1101` ينادي `ErrorTracker.log('error','cropper-callback-error', error, …)` **قبل** السطر 1104 `const cancelled = error === '__cancel__';`، فـ `__cancel__` يصل نصًا إلى `context.message` (و`ClientLogController.php:40` يبني `'client:'.$payload['stage']` ويضع `message` أول مفاتيح السياق)، فالنمط `.*__cancel__` يفوز على العنوان المجرّد كما قُصد.

الفرع المفرد لا يلمس الجمع مقيسًا (صفّ 3 لا يطابق سطر الجمع وبالعكس)، والفروع اللاتينية الطويلة غير متقاطعة (`UPDATE_ATTACHMENT_CHUNK_FAILED` لا يمس `UPDATE_SPONSORSHIP_…`، و`RCLONE_*` لا يمس `QUEUE…`). السطران المقيسان في N6 وN3 هما الاستثناءان السلوكيان الوحيدان في الترتيب.

### جودة الفرع الاحتياطي

```
empty-haystack keys=title,family,severity,cause,action,known title-len=0 known=false
fallback has 'pattern' key? false | matched has it? true
long-line title-len=120
```

العنوان مشتقّ من الخام (`mb_substr(trim($haystack),0,120)`) ومقيس على 500 حرف => 120؛ العائلة المُدخلة تمرّ كما هي عند عدم المطابقة؛ ومفاتيح الفرع لا تحمل `pattern` كما وصفته جولة 0 (يستلزم `??` في Task 6، وهو موثّق هناك). أمّا `assertSame` على نصّ `cause` في اختبار التثبيت فصادق لا هشّ: النصّ يقع مرّة واحدة في الصنف، وأي تغيير فيه تغيير متعمَّد للّفظ المعروض. السطر الفارغ يعيد عنوانًا فارغًا — وهذه حالة معلنة في قيود Task 2 تسمّيها طبقة العرض «بلا نص رسالة»، فلا تُحسب عيبًا هنا.

---

## 4) ما لم أتحقق منه

- **لا عينات إنتاج حيّة** (ممنوع SSH/شبكة): عبارة «عيّنات حرفية من لوغ الإنتاج بتاريخ 2026-12-06/07» مأخوذة كما هي، وكل أدلّتي استنباطية من نصوص المُصدِرات في الشجرة. N1 وN2 وN6 مستندة إلى الكود، لا إلى لوغ مُقاس.
- **هل صفّا `PHP Deprecated` / `PHP Warning|PHP Fatal` يقعان على ملفات التبويب المسموحة؟** لم أتحقق: يعتمد على `/var/log/nginx/error.log` الحقيقي وعلى ما يحوّله php-fpm هناك.
- **Task 4-7 غير مكتوبة بعد**، فأثر N3 وN4 عليها محاجَج من نصّ البريف (الأسطر 1956 / 2121 / 2150 / 2379 / 2470) لا من شيفرة عاملة.
- **دورات revert شُغّلت على نسخة مرآة لا على ملف الاختبار المسلَّم** (حرّام على المراجع تعديله): الأجسام منسوخة بايت-ببايت والعدّاء حقيقي، لكن مجاميع التأكيدات تختلف عن الحزمة الكاملة (18 اختبارًا في المرآة مقابل 45)، والأسماء الحمراء وحدها قابلة للمقارنة — وهي مطابقة لما أبلغته جولة الإصلاح (13 / 4 / 1).
- **الطفرة لم تُعمَّم**: جرّبتُ ثلاث طفرات (فرع فارغ، ابتلاع غير شامل، تسمية خارج المفردات) + صفّ عائلة خارج المفردات. لم أستنفد أصناف العطل (مثلاً نمط جائر بـ `.*` في وسط صفّ، أو تكرار عنوان بين صفّين — والأخير مقيس بأنه غير موجود: `distinct-titles=24`).
- **لم أقيس زمن التنفيذ ولا استهلاك الذاكرة**: `describe()` يعيد بناء `entries()` في كل نداء (24 `preg_match` لكل سطر، حتى 400 سطر)؛ لا كاش ولاقيس، ولم أتثبت من أنه مقبول على الصفحة.
- **لم أشغّل الحزمة الكاملة خارج `--filter=PortalDiagnosticsTest`**، فلا ضمانة عندي أن N-series لا تلمس اختبارًا في ملف آخر.
- **لم أتحقق من نيّة صاحب المستودع في الإيداع**: `HEAD` تحرّك أثناء المراجعة بأمره هو (لا مني)، وتركتُ الشجرة كما وجدتها، بلا `add` ولا `stash` ولا `reset`.
