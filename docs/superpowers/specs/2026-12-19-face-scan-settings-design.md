# صفحة تحكم فحص تطابق الوجوه داخل «أدوات النظام» — مواصفة تصميم

- **التاريخ:** 2026-12-19
- **الحالة:** التصميم مُوافق عليه في المحادثة، بانتظار مراجعة هذا الملف
- **المالك:** mfarra2010 · **الفرع:** `adndoid-v2-edited`
- **النطاق:** إضافة مخزن إعدادات في القاعدة لطبقة `face_matching`، وشاشة إدارية تكتب فيه. لا تغيير في خوارزمة المطابقة ولا في منطق السلة نفسه.

## 1. الهدف

تمكين المشغّل من ضبط سلوك فحص تطابق الوجوه — تشغيل/إيقاف النقل التلقائي للسلة، العتبتان، مدة الاسترجاع، وعمر النتائج — **من واجهة إدارية** تحت «أدوات النظام»، وحفظها في قاعدة البيانات، دون تحرير `.env` ودون إعادة تشغيل عامل الطابور.

## 2. غير الأهداف

- تعديل `.env` أو توليده من PHP. الملف مملوك لـ root داخل عملية النشر، وقيمته محفورة في `config:cache`؛ كتابته من `www-data` تكسر النشر ولا تضمن السريان.
- تغيير منطق التجميع، أو بنية جدول السلة، أو أمر التطهير `attachments:face-trash-purge`.
- زر «إفراغ السلة» الجديد — موجود مسبقًا في صفحة السلة، وهو حذف نهائي. تُضيف هذه المواصفة تنبيهًا نصيًا فقط.
- رفع الصور أو بدء الفحص من شاشة الإعدادات: الأزرار تبقى في `attachment-audit`. شاشة الإعدادات تعرض حالة آخر فحص وتربط إليها.
- إعداد لكل مستخدم أو سجل تدقيق (audit log) لتغييرات الإعدادات — لم يُطلب (انظر §12، مُدرَج كمخاطرة معروفة).

## 3. القرارات المعتمدة

| # | القرار | ما يترتب عليه |
|---|---|---|
| 1 | **المخزن:** جدول `face_match_settings` مفتاح/قيمة، على نمط `whatsapp_settings` | موديل بنفس واجهة `WhatsAppSetting::get/set/enabled` |
| 2 | **الترتيب:** صف القاعدة ← ثم `config('face_matching.*')` (أي `.env`) | `.env` يبقى أرضية آمنة؛ جدول فارغ = السلوك الحالي حرفيًا |
| 3 | **الحقول:** الحذف التلقائي، العتبتان، مدة السلة، عمر النتائج، صور كل دورة، حجم المعايرة، ومعاملات المعالجة الست | تُستثنى `node_binary` و`model_version` و`queue` |
| 4 | **لا تعديل `.env` من الواجهة** | القرار 2 هو الجسر الوحيد بين المصدرين |
| 5 | **صلاحية جديدة** `إدارة إعدادات فحص الوجوه` للمسارين ولظهور الرابط | عنصر شريط جانبي داخل «أدوات النظام» |

**سبب استبعاد الحقول الثلاثة:** `node_binary` و`queue` اسمان خادميان يتغيرا يعني إعادة تعريف بيئة التشغيل؛ و`model_version` مفتاح الانتباهات المحفوظة في `attachment_face_embeddings` — تغييره من شاشة ويب يُبطل كل ما حُسب سابقًا صامتًا.

## 4. الطبقة والمخزن

### 4.1 الجدول

`database/migrations/2026_12_19_000001_create_face_match_settings_table.php`:

```php
Schema::create('face_match_settings', function (Blueprint $table) {
    $table->id();
    $table->string('key', 100)->unique();
    $table->text('value')->nullable();
    $table->timestamps();
});
```

### 4.2 الموديل `App\Models\FaceMatchSetting`

`$table = 'face_match_settings'`، `$fillable = ['key','value']`، وواجهتان:

- `raw(string $key): ?string` — القيمة المحفوظة أو `null` (بلا استعلام مكرّر داخل نفس الطلب: تُحمَّل كل الصفوف مرة واحدة في ساكن `static` يُفرَّغ بـ `flush()`).
- `set(string $key, ?string $value): void` — `updateOrCreate`.

### 4.3 طبقة الحل `App\Support\FaceMatchingSettings`

المرجع الوحيد لكل القراءات. لكل مفتاح دالة تُرجع القيمة النهائية بالنوع الصحيح، ومصدرها قابل للاستعلام للعرض:

```php
public static function deletionEnabled(): bool;       // bool
public static function autoThreshold(): float;        // 0.44 الآن من `.env`
public static function reviewThreshold(): float;
public static function trashRetentionDays(): int;     // floor 1
public static function resultTtlDays(): int;
public static function imagesPerRun(): int;           // clamp 1..20
public static function calibrationSampleSize(): int;
public static function process(): array;              // نفس مفاتيح config('face_matching.process')
public static function sources(): array;              // مفتاح => 'db'|'env'  (للشاشة فقط)
```

قاعدة التطبيع: القيمة الفارغة أو غير الرقمية في القاعدة **تتجاهلها الطبقة** وترجع لـ `.env`، فلا يُعطّل إدخالٌ خاطئ الفحص. الساكن داخل-طلبي لا يُخشى منه في عامل الطابور لأن كل مهمة تُنهي العملية/تُفرَّغ الحالة؛ ومع ذلك تُستدعى `flush()` في بداية `ProcessAttachmentFaceScanJob::handle()` ضمانًا بأن كل دورة تقرأ أحدث قيمة.

### 4.4 تحويل القارئين الثمانية

| الموضع الحالي | الاستبدال |
|---|---|
| `app/Services/FaceMatchingService.php:11-12` | `FaceMatchingSettings::autoThreshold()` / `reviewThreshold()` كبديل لـ `??=` |
| `app/Services/AttachmentTrashService.php:19` | `FaceMatchingSettings::deletionEnabled()` (يبقى `Schema::hasTable` شرطًا) |
| `app/Services/AttachmentTrashService.php:74` | `FaceMatchingSettings::trashRetentionDays()` |
| `app/Services/FaceScanService.php:41-43` | عتبتا الطبقة + `resultTtlDays()` (سطر 40 `model_version` يبقى من `config`) |
| `app/Services/FaceScanService.php:233` | `imagesPerRun()` |
| `app/Services/FaceEmbeddingService.php:37` | `process()` بدل `config('face_matching.process')` |
| `app/Console/Commands/ScanAttachmentFaces.php:59,145-148` | `calibrationSampleSize()` + العتبتان |
| `app/Http/Controllers/AttachmentAuditController.php:42` و`AttachmentFaceScanController.php:36` | `trashRetentionDays()` |

لا يتغيّر `node_binary` و`model_version` و`queue` — تبقى من `config`.

## 5. الحقول والحدود

| الحقل | المفتاح | النوع | الحدود | الافتراضي الحالي |
|---|---|---|---|---|
| النقل التلقائي للسلة | `deletion_enabled` | مفتاح | — | `1` في الإنتاج (فُعّل 2026-12-19) |
| عتبة المطابقة المؤكدة | `auto_threshold` | float | 0.05–0.90 | `0.44` |
| عتبة المراجعة | `review_threshold` | float | 0.05–0.95، **ولا يقل** عن المؤكدة + 0.01 | `0.55` |
| بقاء الملف في السلة | `trash_retention_days` | int | 7–365 | `30` |
| عمر نتائج الفحص | `result_ttl_days` | int | 1–90 | `7` |
| صور كل دورة عمل | `images_per_run` | int | 1–20 | `5` |
| حجم عينة المعايرة | `calibration_sample_size` | int | 10–1000 | `100` |
| أدنى درجة كشف وجه | `min_score` | float | 0.05–0.95 | `0.50` |
| أدنى عرض وجه بالبكسل | `min_face_width` | int | 20–400 | `60` |
| نسبة هيمنة الوجه | `dominance_ratio` | float | 1.00–5.00 | `1.50` |
| أقصى ضلع للصورة | `max_side` | int | 400–4000 | `1600` |
| ميزانية المعالجة (ملي ثانية) | `budget_ms` | int | 1000–120000 | `12000` |
| مهلة العملية (ثانية) | `timeout_seconds` | int | 10–600 | `60` |

تحذير غير مانع أسفل `auto_threshold < 0.40`: «قياسات الإنتاج: أطفال مختلفون وصلوا إلى 0.294، و59% من الأطفال لهم وجه آخر داخل 0.44 — خفض العتبة يرفع خطر نقل صورة طفل خاطئ». الحقل يُقبل بعد تأكيد المستخدم في نافذة Swal.

## 6. توقيت السريان

| الإعداد | يسري | التعليل |
|---|---|---|
| العتبتان | الفحص التالي فقط | `FaceScanService::start()` ينسخهما على صف الفحص، والفحص الجاري يكمل ب نسخته |
| `deletion_enabled` | فورًا (بعد إقلاع المهمة التالية) | يُقرأ لحظة `trash()` داخل الحلقة |
| `trash_retention_days` | على المُنعقَل الجديد فقط | الصفوف المنقولة سابقًا تحتفظ بـ `restore_deadline_at` المحسوب وقتها |
| `result_ttl_days` | على الفحوص المبدوءة بعد الحفظ | `expires_at` يُحسب عند `start()` |
| معاملات المعالجة و`images_per_run` | المهمة التالية | تُقرأ داخل `handle()` |

الفحوص المتوقفة **#30 و#31 و#32** تحمل `auto_threshold = 0.50` مخزّنًا؛ استئنافها يعمل بـ 0.50 مهما كانت قيمة الشاشة. هذا يُعرض تنبيهًا في بطاقة «الفحوص المعلّقة» ولا يُعدَّل تلقائيًا.

## 7. المسارات والصلاحيات والشاشة

- `GET  /admin/system-tools/face-scan-settings` → `admin.face-scan-settings.index`
- `POST /admin/system-tools/face-scan-settings` → `admin.face-scan-settings.update`

مجموعة مستقلة في `routes/admin.php` بنفس نمط `admin.sms.settings`، مع `->middleware('permission:إدارة إعدادات فحص الوجوه')` للمسارين، وعنصر الشريط الجانبي داخل «أدوات النظام» محاطًا بـ `@can('إدارة إعدادات فحص الوجوه')` ([sidebar.blade.php:786-836](../../../resources/views/admin/dashboard/layout/sidebar.blade.php)) فلا يظهر رابطٌ مكسور لمن يملك عرض القسم دون إدارة الإعدادات. الصلاحية الجديدة تُضاف إلى `$permissions` في [PermissionTableSeeder.php:124-127](../../../database/seeders/PermissionTableSeeder.php) ضمن «أزرار/عمليات أدوات النظام»؛ ومنحها للأدوار يتم من شاشة الصلاحيات الحالية (الحلف يمر عبر الأدوار).

**بلا أي تجاوز للمالك:** لا يوجد `Gate::before` في التطبيق (تحقّق: لا نتائج في `app/`)، و`rolebreeze:admin` في [RoleMiddleware.php:32](../../../app/Http/Middleware/RoleMiddleware.php) يقارن `user->role` فقط ولا يمنح صلاحيات Spatie. لذا الحلف يمر حصرًا عبر `role_has_permissions`، ومن لا مُنِح الصلاحية الجديدة يرى 403 — بما فيهم المالك حتى تُمنح لدوره (انظر §10-3).

**محتوى الشاشة** (`resources/views/admin/system-tools/face-scan-settings.blade.php`، extend `admin.dashboard.toolbars.index`، RTL، عرض 900px مثل شاشة الرسائل):

1. بطاقة **الحالة الفعّالة الآن**: جدول صغير (الإعداد · القيمة · المصدر «القاعدة»/«`.env`») + شارة خضراء «الحذف التلقائي مُشغَّل» أو رمادية «وضع تجريبي».
2. بطاقة **الفحص الجاري/الأخير**: حالة آخر `attachment_face_scans`، التقدّم `processed/total`، العتبتان المنسوخَتان، dup/review/trashed، ورابط إلى `attachment-audit`.
3. نموذج **الحذف والسلة**: مفتاح النقل التلقائي + مدة البقاء، مع فقرة تحذير من «إفراغ السلة» ومن أن النقل يتخطى التخزين الخارجي.
4. نموذج **العتبات**: المؤكدة والمراجعة.
5. نموذج **متقدم** (مطوي بـ `<details>`): صور كل دورة، عمر النتائج، حجم المعايرة، معاملات المعالجة.
6. زر **استعادة قيم `.env`**: يحذف صف القاعدة للمفاتيح المُرسَلة فيرجع كل منها لمصدره الأرضي — يُرسل كحقل `reset_keys[]` ضمن نفس POST `update` (مسار مستقل غير مطلوب).

النماذج كلها تُرسل إلى `admin.face-scan-settings.update` الذي يقبل المفاتيح الموجودة في الطلب فقط، مع رسائل خطأ عربية، و`redirect()->route('admin.face-scan-settings.index')->with('success', 'حُفظت إعدادات فحص الوجوه.')`.

## 8. معالجة الأخطاء

- قيمة غير رقمية أو خارج الحدود ⇒ رفض بالتحقق (`validate`) ورسالة عربية، ولا تُكتب القاعدة.
- جدول `face_match_settings` غير موجود (نشر جزئي) ⇒ الطبقة ترجع لـ `.env` عبر `Schema::hasTable` مشروط بمحاولة محيطة (try/catch) مرّة واحدة لكل عملية، فلا تسقط صفحات الإدارة.
- `review_threshold <= auto_threshold` ⇒ خطأ صريح بدل الصمت (خلاف ذلك تصبح كل مطابقة «مراجعة» أو «مختلفة» بلا إشارة).
- فشل الحفظ أثناء الكتابة ⇒ معاملة واحدة (`DB::transaction`) حول كل `updateOrCreate` في الطلب.

## 9. الاختبار

`tests/Feature/FaceScanSettingsTest.php` على سلسلة sqlite اليدوية نفسها في [FaceScanWordingTest.php](../../../tests/Feature/FaceScanWordingTest.php) (جداول `users/permissions/roles/model_has_*/role_has_permissions` + هجرات الوجوه الثلاث + هجرة `face_match_settings` + `Queue::fake()`). **الحزام يجب أن يمنح الصلاحية فعليًا** عبر دور (`assignRole` + `givePermissionTo`) لأن لا تجاوز للمالك؛ والحالات الإيجابية تُبنى على مستخدم مُمنَح، والحالة السلبية على مستخدم بلا منح.

1. الشاشة تعرض المصدر «`.env`» قبل أي حفظ، و«القاعدة» بعده.
2. حفظ `auto_threshold=0.38` يجعل `FaceMatchingSettings::autoThreshold()` تُرجع 0.38 وتتخطى `config()`.
3. مفتاح `deletion_enabled=0` من الشاشة يمنع `AttachmentTrashService::trash()` فعليًا (يُرجع `disabled`)، وبـ `1` ينقل الملف إلى السلة.
4. حفظ `review_threshold` أقل من `auto_threshold` يرجع 422 ولا يكتب.
5. admin بلا `إدارة إعدادات فحص الوجوه` يحصل 403 على GET وPOST.
6. صف بقيمة `'abc'` في `min_score` تتجاهله الطبقة وترجع لـ `.env`.
7. `flush()` في بداية المهمة يجعل قيمة محفوظة جديدة ظاهرة لمهمة تالية (تحرس ساكن داخل-الطلب).

اختبارات الوجوه القائمة (`FaceScanTest`, `FaceTrashTest`, `FaceReviewActionTest`, `FaceScanWordingTest`) يجب أن تبقى خضراء دون تعديل في دلالتها؛ أي تعديل فيها يقتصر على ضبط `config()` بدل الكتابة في القاعدة حيث يلزم.

## 10. النشر على الإنتاج

1. `git merge --ff-only` كـ **root** (مسار النشر المعتاد).
2. `php artisan migrate --force` ثم `db:seed --class=PermissionTableSeeder --force` كـ **`www-data`** — الانتباه: هذا Seeder **يُنشئ الصلاحيات فقط** ولا يربطها بأي دور ([PermissionTableSeeder.php:144-146](../../../database/seeders/PermissionTableSeeder.php)).
3. **منح `إدارة إعدادات فحص الوجوه` لدور الإدارة** من شاشة إدارة الصلاحيات، و**بعدها مباشرة** التحقق بفتح الشاشة. إن ظهرت 403 فالسبب هذا المنح لا الكود.
4. `config:clear && route:clear && view:clear && cache:clear` ثم `optimize` إن كان معتادًا، كـ `www-data`.
5. إعادة تشغيل عامل الوجوه (`laravel-worker-faces`) — هذه آخر مرة يلزم فيها لإعداد؛ بعدها الإعدادات تُقرأ من القاعدة.
6. تحقق: فتح الشاشة، قراءة القيم، ثم حفظ عتبة والضغط على «فحص» والتأكد من نسخها على صف الفحص الجديد.

## 11. المخاطر المعروفة

1. **حذف نهائي:** الخطأ الأكثر كلفة يبقى زر «إفراغ السلة»؛ أُفرِغت 374 ملفًا يدويًا في 2026-12-19 09:06 بعد 3 أيام من نقلها. لا تُضيف هذه المواصفة حماية آلية ضده.
2. **عتبة منخفضة:** الترخيص الفوري لـ 0.05 من الشاشة يجعل المشغّل قادرًا على نقل صور أطفال مختلفين إلى السلة. الحد الأدنى 0.05 + التحذير + تأكيد Swal هو الضبط القائم.
3. **لا تدقيق:** لا سجلّ لمن غيّر العتبة ومتى؛ يُقبل لعدم الطلب، ويُذكر صراحة هنا.
4. **قراءة القاعدة لكل مهمة:** تكلفة استعلام ضئيلة مقارنة باستدعاء `node` لكل صورة، ومبرَّرة بزوال تقادم الإعداد.

## 12. قائمة الملفات

| العملية | الملف |
|---|---|
| جديد | `database/migrations/2026_12_19_000001_create_face_match_settings_table.php` |
| جديد | `app/Models/FaceMatchSetting.php` |
| جديد | `app/Support/FaceMatchingSettings.php` |
| جديد | `app/Http/Controllers/Admin/FaceScanSettingsController.php` |
| جديد | `resources/views/admin/system-tools/face-scan-settings.blade.php` |
| جديد | `tests/Feature/FaceScanSettingsTest.php` |
| تعديل | `app/Services/FaceMatchingService.php`, `FaceScanService.php`, `FaceEmbeddingService.php`, `AttachmentTrashService.php` |
| تعديل | `app/Console/Commands/ScanAttachmentFaces.php`, `app/Jobs/ProcessAttachmentFaceScanJob.php` |
| تعديل | `app/Http/Controllers/AttachmentAuditController.php`, `app/Http/Controllers/AttachmentFaceScanController.php` |
| تعديل | `routes/admin.php`, `resources/views/admin/dashboard/layout/sidebar.blade.php`, `database/seeders/PermissionTableSeeder.php`, `.gitignore` (سطر `!` للاختبار) |
