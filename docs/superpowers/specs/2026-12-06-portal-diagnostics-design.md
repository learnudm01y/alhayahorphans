# صفحة «تشخيص أخطاء البوابة» — مواصفة تصميم

- **التاريخ:** 2026-12-06
- **الحالة:** معتمدة من المالك شفهيًا («موافق» على التصميم ونقاطه الثلاث)، بانتظار مراجعة هذا الملف قبل خطة التنفيذ
- **المالك:** mfarra2010 · **الفرع:** `adndoid-v2-edited`
- **النطاق:** قراءة فقط. لا كتابة في البيانات، ولا وظيفة إصلاحية داخل الصفحة.

## 1. الهدف

صفحة إدارية مستقلة (`admin/portal-diagnostics`) تعرض — بأرقام خطأ ونصوص عربية واضحة، مع **اسم صاحب المشكلة ورقم هويته** — كل ما يُرى اليوم متفرقًا في ستة ملفات لووغ + جدول الوظائف الفاشلة + سجلّي nginx: إخفاقات بوابة التسجيل العامة، وإخفاقات صفحة تحديث البيانات، وأخطاء متصفحات المستخدمين (قصّ/معالجة صورة/رفع مجزّأ)، وأعطال العمال وفحص الوجوه وDrive، وأخطاء الخادم الخارجية.

## 2. غير الأهداف

- استيعاب اللوغات في جدول (تأجيل مقرر، انظر §16).
- حالة «تمت المعالجة/أُغلق» وملاحظات الأدمن (تحتاج تخزينًا).
- أي زر «إصلاح» يغيّر سجلات أو ملفات.
- المسّ بالصفّين 035042 و19172 (قرار بيانات منفصل لم يُسمح به).
- ترحيل صفحة التحديث إلى آلية رمز المتابعة `R-` (مؤجّل، §16).

## 3. القرارات الأربعة المعتمدة

| # | القرار | ما يترتب عليه |
|---|---|---|
| 1 | **قراءة حيّة للملفات** عند فتح الصفحة، بلا جدول ولا هجرة | التاريخ محدود بما تحتبه logrotate (6 دورات) وnginx (14 دورة)؛ كل فتح يكلّف قراءة ≤ 6 ميغا |
| 2 | **إضافة حقل هوية خام** إلى سطور الرفض والعطل في اللوغ | كسر مقصود لـ`maskTechnical` على **حقل واحد** لا يظهر للمستخدم؛ يبقى مطبَّقًا على `reason` و`technical` |
| 3 | **العائلات الأربع كلها**: البوابة، متصفح المستخدمين، العمال/الصفراء/فحص الوجوه، الخادم الخارجي | أربعة تبويبات + عمود مضيف |
| 4 | **صفحة إدارية مستقلة** | لا توسيع لصفحة `attachment-audit` |

بوابة الوصول الجديدة باسم: `عرض قسم التشخيص|أخطاء البوابة` (Spatie، بالاسم لا بالمعرّف).

## 4. أدلة قيسَت اليوم (الإنتاج، قراءة فقط)

- `storage/logs/` بحساب `www-data`: `laravel.log` 168K (143 WARNING / 4 ERROR)، `client_errors-2026-12-06.log` 16K (33 سطرًا)، `face_check-2026-12-06.log` 88K، `worker-documents.log` 88K، `cron.log` 32K (مملوكة root لكن `0644` → مقروءة)، `archive/*.log.gz`.
- `/var/log/nginx/access.log` 1.5M بحساب `www-data:adm` و`0640` → **تقرأها الصفحة**.
- بنية اللوغ تستوجب parser مخصصا: **1391 مدخلًا مقابل 5639 سطرًا** (75% أسطر استكمال للمكدّس)؛ أطول سطر 1521 محرفًا.
- مفاتيح السياق الموجودة فعليًا في `laravel.log`: `identity` 428 (قيم خام 9 خانات)، `name` 428 (أسماء كاملة)، `sponsorship_id` 305، `guardian_identity` 214، `existing_file_number` 214، `user_id` 120، `user_email` 100، `person_identity_masked` 11، `file_id_number` 16.
- سطور الرفض الحالية **بلا هوية**: `⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422,"reason":"…","field_keys":[…],"technical":"…"}` — لأن [`maskTechnical()`](../../../app/Support/PortalErrorMessages.php) يحذف كل رقم من 9 خانات فأكثر.
- `client_errors` فيه المفتاح `file_id_number` لكن قيمته `null` في 33/33 سطرًا: مراحل القصّ لا تمرّره.
- البوابة تخدم مضيفين: `alhayahorphans.org` و`reem.org.ps` (المرجع في `access.log` و`client_errors`) — بلا عمود مضيف تختلط مشكلات موقع بآخر.
- `error.log` مملوء بـ`PHP Deprecated` من `Yajra\DataTables` (vendor) → بلا تصنيف ضجيج تغرق الصفحة.
- **لا رمز متابعة في صفحة التحديث**: `PortalErrorMessages` مستعمل فقط في `GeneralRegistrationController` و`PortalCache`.

## 5. المكوّنات ومسؤولياتها

| ملف | مسؤولية واحدة | اعتماديات |
|---|---|---|
| `app/Support/PortalDiagnostics/LogTailer.php` | ذيل ملف مسموح + تقطيعه إلى مدخلات (سطر + أسطر استكمال) | لا شيء |
| `app/Support/PortalDiagnostics/ErrorSignature.php` | تطبيع نص المدخل → توقيع، ومن التوقيع → رمز `E-xxxx` | `LogTailer` لا يعرفها |
| `app/Support/PortalDiagnostics/ErrorCatalog.php` | خريطة توقيع/نمط → {لقب، عائلة، خطورة، نص واضح، سبب محتمل، إجراء مقترح} | ثوابت فقط |
| `app/Support/PortalDiagnostics/IdentityResolver.php` | من سياق المدخل → {اسم، هوية، رقم ملف، «كيف عُرفت»} | `Data`، `Sponsorship`، `User` |
| `app/Services/PortalDiagnosticsService.php` | يدير العائلات الأربع، يجمّع بالتوقيع، يطبّق الفلاتر، يبني صفوف العرض | الأربعة أعلاه |
| `app/Http/Controllers/Admin/PortalDiagnosticsController.php` | طلب → خدمة → واجهة/CSV | الخدمة |
| `resources/views/admin/dashboard/portal-diagnostics/index.blade.php` | التبويبات والفلاتر والجدول | extends `admin.dashboard.toolbars.index` |

القاعدة الفاصلة: لا شيء يقرأ قرصًا إلا `LogTailer`، ولا شيء يلمس القاعدة إلا `IdentityResolver`.

## 6. عقد صف الخطأ (موحّد بين العائلات)

```
code            E-1F3C        رمز التوقيع (مشتق، ثابت)
incident        R-A61F9F|null رمز المتابعة الذي يراه المستخدم
family          portal|browser|workers|server
severity        حرج|يمنع المستخدم|تنبيه أعمال|ضجيج
title           «رفض التسجيل: حقول غير مكتملة»
detail          النص العربي الواضح المفصّل (من اللوغ أو الكتالوج)
cause_hint      السبب المحتمل (من الكتالوج، لا تخمين من الصفحة)
suggested_action الإجراء المقترح
when            2026-12-06 09:30:02
count           4 (عدد مرات التوقيع في النافذة)
person_name     فاطمة أحمد محمد علي|null
identity_number 470545310|null
file_id_number  004048|null
identity_source log|user_id|sponsorship|file_id|unknown
status          422 HTTP|null
host            alhayahorphans.org|reem.org.ps|null
ip, page, file_name, upload_uid, chunk  (بقايا السياق حين تفيد)
```

## 7. خوارزمية التطبيع ورمز التوقيع

1. أزل البادئة `^[Y-m-d H:i:s] env.LEVEL: `.
2. أزل `{json}` الأخير واحتفظ به كسياق منفصل.
3. بدّل بالمثبّتات: أرقام 3+ → `<n>`، مسارات ويندوز/لينكس → `<path>`، IP → `<ip>`، سلاسل 10+ عشوائية → `<hash>`، نص SQL بعد `SQL: ` → `<sql>`.
4. اطبع أول 160 محرفًا من الحروف اللاتينية/العربية بعد إزالة الإيموجي التشغيلية (⛔💥⚠️🚫 تحتفظ بها كوسم عائلة لا كجزء من التوقيع).
5. `code = 'E-' . strtoupper(substr(dechex(crc32($normalized)), -4))`.

**الاشتقاق لا التخزين** هو ما يجعل الرمز ثابتًا بين إعادة التحميل والأيام دون جدول. اختبار التثبيت يقطّع نفس السطر بتاريخين مختلفين ويتوقع نفس الرمز.

## 8. الكتالوج الأولي (مبني على أدلة حقيقية، لا على افتراض)

| التوقيع (مختصر) | عائلة | خطورة | النص الواضح للمستخدم الداخلي | الإجراء المقترح |
|---|---|---|---|---|
| `رفض التسجيل العام` + field_keys | portal | يمنع المستخدم | رفض النظام الطلب: N حقل غير صالح (الحقول في التفصيل) | افتح السجل بتبويب الحقل واتصل بالمستخدم برمز المتابعة |
| `عطل أثناء التسجيل العام` | portal | حرج | استثناء غير متوقع أسقط الطلب 500 | اقرأ `exception` و`at`؛ إن كان SQLSTATE فراجع انحراف مخطط الإنتاج |
| `مرفق لم يُحفظ` reason=duplicate_in_db | portal | تنبيه أعمال | مرفق رُفض لتطابقه مع مرفق محفوظ | لا شيء غالبًا؛ تحقق إن كان المكفول بلا مرفق صالح |
| `مرفقات لم تُحفظ في الطلب` | portal | حرج | مرفقات ضاعت بعد الحفظ | اربط برقم الملف وأعد المرفق من نسخة المستخدم |
| `MISSING_REQUIRED_ATTACHMENTS` | portal | يمنع المستخدم | وثائق مطلوبة غير مرفوعة | فتح صفحة التحديث للمستخدم |
| `تعذر تجهيز مجلد الرفع` | portal | حرج | mkdir مرفوض (صلاحيات/قرص) | تحقق من `storage/app/public/temp_uploads` والمساحة |
| `أجزاء ناقصة، أعد المحاولة` | portal | ضجيج | تسلسل أجزاء متقطّع — إعادة المحاولة مصمّمة | لا شيء إن كان نادرًا؛ تحقق من انقطاع الشبكة إن تكررت |
| `تعذر إكمال الرفع المجزأ` | portal | حرج | استثناء داخل الرفع المجزّأ | (السباق الأصلي عولج في `290bae1`)؛ اطلب لوغًا إن ظهر جديدًا |
| `UPDATE_ATTACHMENT_CHUNK_FAILED` | portal | حرج | فشل رفع صفحة التحديث | اربط بـ`sponsorship_id` ثم بالمكفول |
| `client:cropper-callback-error` ≠ `__cancel__` | browser | يمنع المستخدم | أداة القصّ فشلت على جهاز المستخدم | اقرأ `file_name`/`file_size`؛ جرّب بلا قصّ |
| `client:cropper-callback-error` = `__cancel__` | browser | ضجيج | المستخدم ألغى القصّ بنفسه | لا شيء |
| `client:image-processing-error` | browser | يمنع المستخدم | تعذّر تحميل/معالجة الصورة | تحقق من صيغة HEIC/AVIF وحجم الملف |
| `client:*-timeout` | browser | يمنع المستخدم | انتهت مهلة المعالجة (300s/120s) | جهاز ضعيف/ملف كبير؛ انصح برفع نسخة أخف |
| `NO APPROVED BANK ACCOUNT FOUND` | portal | تنبيه أعمال | لا حساب بنكي معتمد للمكفول | متابعة إدارية لا تقنية |
| `AUTO_LOGIN_FAILED` | portal | يمنع المستخدم | فشل الدخول التلقائي برابط التحديث | اطلب من المستخدم إعادة الدخول |
| `RCLONE_*` / `RCLONE_UPLOAD_FAILED` | workers | حرج | فشل رفع المرفق إلى Google Drive | تحقق من `rclone` والتوكن؛ أعد التشغيل من الصفراء |
| صف في `failed_jobs` | workers | حرج | وظيفة فشلت وأعيدت | اقرأ `exception`؛ `queue:retry` بعد الإصلاح |
| `face_check` بـ`code` ≠ `ok` | workers | تنبيه أعمال | فحص الوجه لم يكتمل/لا نتيجة | لا شيء تلقائي؛ راجع المراجعة اليدوية |
| `access.log` ≥500 على `/user/general-registration*` | server | حرج | الخادم ردّ 5xx للمستخدم | اربط بالزمن مع `laravel.log` |
| `access.log` 401 على `/api/mobile/v4/*` | server | تنبيه أعمال | توكن تطبيق المندوب منتهٍ | تسجيل دخول من التطبيق (قضية `SM-A346E`) |
| `PHP Deprecated:` من `vendor/` | server | ضجيج | تحذير إصدار في مكتبة خارجية | مطوي افتراضيًا بشارة «ضجيج: N» |

قالب الإدخال: `['pattern' => regex, 'family' => …, 'severity' => …, 'title' => …, 'cause' => …, 'action' => …]`. أي سطر لا يطابق نموذجًا يبقى ظاهرًا بعنوان من اللوغ نفسه ورمز `E-xxxx` محسوب — **لا يُخفى خطأ لأنه غير مصنّف**.

## 9. الهوية والاسم

### 9.1 الحقل الجديد (القرار 2)

في [`rejectRegistration()`](../../../app/Http/Controllers/Users/GeneralRegistrationController.php) يُضاف إلى مصفوفة `Log::warning` حقلان خامان:

- `identity_raw`: أول هوية صالحة من `data_id_number`، ثم `guardian_identity_number`/`identity_number`، ثم هوية الوالد/الوالدة/أفراد الأسرة من المصفوفات المتكررة، ثم `trim($user->email)` للمستخدم الداخل.
- `file_id_number_raw`: من `file_id_number` أو `data_file_number`.

وفي `failUnexpected()` (يملك `file_id_number` فقط اليوم) يُضاف `identity_raw` بنفس السلّم. **لا شيء من هذين الحقلين يدخل أي استجابة**؛ `reason` و`technical` يبقيان تمرّ عبر `maskTechnical()`.

### 9.2 سلّم الترجيع لبقية الأسطر

1. هوية خام في السياق (`identity`, `guardian_identity`, `person_identity`, `identity_raw`).
2. `userId` → `users.email` (بريد بوابة التسجيل = رقم الهوية).
3. `sponsorship_id`/`existing_sponsorship_id` → `sponsorships.identity_number`.
4. `file_id_number`/`existing_file_number`/`data_id_number` → صف `data`.
5. فاشل → الاسم والهوية `null` مع `identity_source = 'unknown'` (لا تخمين، ولا إظهار `[رقم محجوب]`).

### 9.3 الاسم

من السياق (`name`, `orphan_name`, `sponsored_person_name`, `guardian_name`) وإلا تجميع `data_first_name + data_father_name + data_grand_father_name + data_family_name` من `data` (لا يوجد مساعد اسم كامل على موديل `Data`، الموجود على `AdditionalDeceased` و`CivilRegistryPerson` فقط).

### 9.4 طريقة الوصول للقاعدة

بعد التجميع: `whereIn` واحد لكل نوع مفتاح (user ids، sponsorship ids، file numbers)، لا استعلام داخل حلقة. كل قراءة عمود محروس بموجود فعلي (`Schema::hasColumn`) لأن مخطط الإنتاج متأخر عن الترحيلات، وأي فشل استعلام يرجع `unknown` ولا يرمي استثناءً.

### 9.5 تغطية صريحة

سطور الرفض **قبل** النشر ستبقى `identity_source = 'unknown'` لأن `maskTechnical` محى الهوية؛ الحقل الجديد يبدأ من لحظة النشر. لن نُظهر أسماء من `re_people`/القيود المدنية نيابة عن هوية غير معروفة.

## 10. الواجهة

- **فلاتر:** من/إلى (افتراضي 24 ساعة)، تبويب، خطورة، «الهوية غير معروفة»، بحث نصّي في (رمز، هوية، رقم ملف، اسم).
- **الأعمدة:** الوقت | رمز الحادثة | رمز الخطأ | النص الواضح | الاسم | الهوية | رقم الملف | الحالة | المضيف | إجراءات.
- **إجراءات:** نسخ رمز الخطأ، فتح سجل المكفول المعني، فتح التفصيل (سطر اللوغ الخام + المكدّس).
- **التصدير:** XLSX بنفس نمط `AttachmentAuditController` (PhpSpreadsheet موجود)، بنفس فلاتر الشاشة.
- **التجديد:** لا تلقائي؛ زر «تحديث» يكسر المخزن المؤقت. التبديل «إظهار الضجيج» مطفأ افتراضيًا.
- **الفراغ:** «لا أخطاء في النافذة المختارة» مع حجم اللوغات المقروء وسبيل توسيع النافذة.

## 11. الأداء والسلامة

- **قائمة بيضاء ثابتة** بالمسارات المسموح قراءتها؛ لا مسار من المدخل إطلاقًا (منع تجاوز المسار). ملفات الأرشيف `.gz` عبر `gzopen` بنفس القائمة.
- **ميزانية ذيل:** 6 ميغا لكل عائلة (سقف صلب 20)، قراءة من نهاية الملف بمؤشر، ولا تُحمَّل الملفات كاملة في الذاكرة.
- **حدّ الصفوف:** 500 صف بعد التجميع، وشارة «تم الاقتطاع» إن تجاوز.
- **مخزن مؤقت 25 ثانية** للمخرَج المجمّع، **مغلّف بـ`try/catch`** يسقط إلى إعادة القراءة عند تعطّل الكاش — درس عطل صلاحيات الكاش السابق: الكاش المتعطل يجب ألا يعطّل الصفحة.
- **لا 500 من التشخيص:** ملف مفقود/غير مقروء/فارغ → صف تنبيه في التبويب لا استثناء. أي استثناء داخل الخدمة يُسجَّل وتُعرض بقية العائلات.
- **الوصول:** `['auth', 'permission:عرض قسم التشخيص|أخطاء البوابة']` على المسارين (عرض وتصدير). لا CSRF مشكلة (GET).
- **الخصوصية:** الصفحة تعرض هويات خام، فهي for admins فقط؛ ونصوص اللوغ صارت تحمل هوية خامًا في `laravel.log` (مقبول بقرار 2، والمجلد `0664` بحساب `www-data` وتدور logrotate ضغطًا بعد 6 دورات).

## 12. الاختبار

وحدات بملفات لووغ ثابتة، بالعزل الموجود (`$app->useStoragePath($this->isolatedStorage)` كما في [PublicRegistrationValidationTest.php:38](../../../tests/Feature/PublicRegistrationValidationTest.php)) و`Storage::fake`:

1. `test_groups_stack_trace_continuation_lines_into_entry` (1391 مدخلًا ≠ 5639 سطرًا).
2. `test_signature_code_is_stable_across_dates_and_hosts`.
3. `test_normalization_collapses_ids_paths_and_ips`.
4. `test_identity_ladder_prefers_log_identity_then_user_then_sponsorship_then_file`.
5. `test_unknown_when_no_key_resolves` + لا `[رقم محجوب]` في المخرَج.
6. `test_rejection_log_line_carries_raw_identity_but_user_message_stays_masked` (منع انزلاق الحقل الخام إلى JSON/`registration_error`).
7. `test_vendor_deprecated_lines_are_classified_as_noise_and_hidden_by_default`.
8. `test_unreadable_or_missing_log_file_yields_notice_not_exception`.
9. `test_broken_cache_store_falls_back_to_live_parse` (مخزن مكسور كما في اختبار المتحكّم).
10. `test_nginx_status_filter_keeps_only_4xx_5xx_on_portal_and_mobile_routes`.
11. `test_tail_budget_never_reads_more_than_configured_bytes`.
12. `test_page_requires_permission` (403 بلا صلاحية) + `test_export_matches_filters`.
13. `test_real_prod_samples_map_to_catalog` (سطر الرفض، سطر القصّ، `مرفق لم يُحفظ`، `أجزاء ناقصة`) — بخطوط من الإنتاج الحقيقي حرفيًا.

ثم مشغّل HTTP حقيقي في `storage/app/_check` يفتح الصفحة بمستخدم لديه الصلاحية ويثبت أن الجدول فيه اسم وهوية، وأخيرًا التحقق الحيّ على الإنتاج بعد النشر.

## 13. النشر والتحقق (كل خطوة تحتاج نعم منفصلة)

1. تنفيذ محلي + `php artisan test` كامل أخضر (الحالي 165 اختبارًا).
2. commit + push على `origin/adndoid-v2-edited` — **بطلب صريح**.
3. على السيرفر: `git fetch` → `git merge --ff-only FETCH_HEAD` → `view:clear` → `systemctl restart php8.4-fpm` (بموافقة على كتابة الإنتاج).
4. منح الصلاحية للأدوار بالاسم (`php artisan` أو `assignRole` بالاسم)، لا بالمعرّف الرقمي.
5. تحقق حيّ: فتح الصفحة، مقارنة عدّد صف بحساب grep على اللوغ، وتصدير ملف والتحقق منه.

## 14. المخاطر والتنازلات

| خطر | تخفيف |
|---|---|
| اللوغ قد يحمل هويات خامًا أكثر من السابق | حقلان محصوران، لا يظهران للمستخدم، وبوابة إدارية بالاسم |
| قراءة 6 ميغا لكل فتح على موقع منخفض الموارد | سقف صلب 20 ميغا، مخزن 25 ثانية، حدّ 500 صف |
| تصنيف ناقص → أخطاء بلا عنوان عربي | سطر غير مصنّف يبقى ظاهرًا بعنوان خام + رمز مشتق |
| تغطية هوية ناقصة للماضي | `identity_source = 'unknown'` صريح لا تخمين |
| تغيّر صيغة اللوغ بعد ترقية Laravel | اختبار العينة الحقيقية يفشل بصوت عالٍ بدل الصمت |

## 15. التسلسل المقترح للتنفيذ

الخدمة والقارئ والتوقيع → الكتالوج → سلّم الهوية → حقلا اللوغ الخام → المتحكّم والواجهة → البوابة/الصلاحية → التصدير → الاختبارات (تُكتب مع كل طبقة، لا في النهاية).

## 16. مؤجّلات بحاجة لقرار لاحق

1. جدول `portal_error_events` + مهمة استيعاب كل 5 دقائق (تاريخ + حالة معالجة + ملاحظات).
2. ترميم `client_errors` بتمرير `file_id_number` من مراحل القصّ (صفر تغطية اليوم).
3. نقل صفحة التحديث إلى `PortalErrorMessages` ورمز `R-` (لا رمز لها الآن).
4. جدولة `sanctum:prune-expired` وإعادة توثيق تطبيق الأندرويد عند 401.
