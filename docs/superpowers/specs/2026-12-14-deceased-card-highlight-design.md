# تمييز بطاقات «هوية متوفى» بلون خلفية — مواصفة تصميم

- **التاريخ:** 2026-12-14
- **الحالة:** معتمدة من المالك بالبطاقات («موافق — كل المراحل» + «نعم: spec + خطة»)، بانتظار مراجعة هذا الملف
- **المالك:** mfarra2010 · **الفرع:** `adndoid-v2-edited`
- **النطاق:** طبقة عرض وتصدير فقط. لا كتابة في قاعدة بيانات، ولا تغيير في بوابات التحقّق أو الحفظ.

## 1. الهدف

حيثما ظهر **رقم هوية شخص متوفى** — في شاشة عرض الكفالات، شاشة عرض التسجيل، بطاقات المعيلين والأفراد والمتوفين داخل طلب التسجيل، بقية شاشات الموقع، وملفات Excel المُصدَّرة — تُلوَّن **خلفية البطاقة/الصف** بأحمر ناعم `#FDE8E8` مع شارة عربية صغيرة تشرح السبب، فلا يحتاج الموظف لفتح قائمة الوفيات ليعرف أن هذه الهوية متوفاة.

## 2. غير الأهداف

- تلوين ملفات Excel/PDF المولَّدة **في المتصفح** من أزرار DataTables — مستحيل تقنيًا، وقد اختار المالك إبقاءها كما هي.
- أي «مفتاح إطفاء» (config toggle) أو إعداد per-user — لم يُطلب.
- تعديل منطق الحفظ/التحقّق في بوابة الراعي أو نموذج التسجيل العام (تمييز بصري فقط).
- دمج أو تنظيف سجلات الوفيات؛ ووظيفة «إصلاح» داخل أي شاشة.
- المساس بدلالة `#FDE8E8` الحالية في `attachment-audit` (انظر §11-5).

## 3. القرارات المعتمدة (من بطاقات الأسئلة)

| # | القرار | ما يترتب عليه |
|---|---|---|
| 1 | **المصدر:** `deaths_list` (بحالة «متوفى») **+** سجلات المتوفين داخل الطلب | استعلامان: واحد على قاعدة التطبيق، واحد على اتصال `civilregistry` |
| 2 | **النطاق:** كل الأسطح — الإدارة (الشاشتان + بطاقة الطلب)، بقية جداول DataTables، بوابة الراعي + التسجيل العام، حزمة `mobile-app-v4` | خمس دفعات مستقلة B1→B5 |
| 3 | **التصدير:** تلوين في ملفات xlsx + **عمود نصي** في مُصدِّرات CSV | لا تلوين CSV؛ النص يحمل الدلالة نفسها |
| 4 | **الشكل:** خلفية البطاقة/الصف كاملة `#FDE8E8` + شارة «متوفى» | لا يعتمد على اللون وحده (إتاحة) |

## 4. مصدر الحقيقة والتطبيع

### 4.1 المصادر الثلاثة للهوية المتوفاة

| المصدر | الجدول/العمود | الاتصال | ملاحظة |
|---|---|---|---|
| متوفيو الأسرة داخل الطلب | `dead_people.father_id` → «الأب»، `dead_people.mother_id` → «الأم» | قاعدة التطبيق | النموذج `DeadPepole` (تهجئة موجودة)، جدول `dead_people` |
| المتوفون الإضافيون | `additional_deceased.person_id` → «متوفى إضافي» | قاعدة التطبيق | النموذج `AdditionalDeceased` |
| قائمة الوفيات المستورَدة | `deaths_list.identity_number` بشرط `status = 'متوفى'` | **`civilregistry`** (env `CIVIL_DB_DATABASE`) | `DeathRecord::STATUS_DEAD`، والثابت `deaths_list` في [DeathRecord.php:47](../../../app/Models/DeathRecord.php) |

**لم يُستعمل `persons.CI_DEAD_DT`** بقرار المالك (الخيار الأول، لا «اتحاد الثلاثة»)، وهو قرار موثّق هنا لأنه يستثني المرجع الرسمي بعد الدمج: هوية مُدمَجة في السجل المدني دون أن تصل إلى `deaths_list` **لن تتلوّن**.

### 4.2 قواعد التطبيع (إلزامية، وإلا سقطت المطابقة صامتًا)

1. تحويل الأرقام العربية `٠-٩` والفارسية `۰-۹` إلى لاتينية.
2. حذف المسافات والشرطات والشرطة المائلة وتاتويل وصفوف صفرية العرض (zero-width).
3. **القيمة الصالحة أرقام فقط**؛ أي حرف ⇒ لا تطابق. وأقل من 3 أرقام ⇒ لا تطابق (حماية من أرقام عمر/هاتف).
4. القيم الفارغة و`'0'` تُتجاهَل — نفس ما يفعله [`collectDeceasedIdentities()`](../../../app/Services/AttachmentAuditService.php) في سطر 517 و538.
5. **المقارنة نصّية دائمًا**: `data.data_id_number` من نوع bigint بينما `deaths_list.identity_number` و`sponsorships.identity_number` varchar(50). **ولا مطابقة برقم الملف** (`data.file_id_number` مصفّر إلى 6 خانات مثل `027691`) لأن المفتاح المطلوب هو الهوية.
6. أول مصدر يفوز بالوسم، بهذا الترتيب: الأب ← الأم ← متوفى إضافي ← قائمة الوفيات.
7. **المطابقة في SQL حرفية** (`whereIn`)، فتُجرَّب صيغ الكتابة للمعروض: نيء/لاتيني/عربي. قيمة *مخزَّنة* بشرطات لا تُطابق، والمقبول كذلك لأن الاستيراد يرفضها (`DeathsController:170` يطلب `^\d+$`) ولأن الدمج يرفضها (`DeathRegistryMergeService:296`)، و`dead_people.father_id/mother_id` عمودا `integer`. توحيد تخزين تاريخي يحتاج هجرة كتابة، وهي خارج نطاق هذه الميزة (§2).

### 4.3 التدهور الآمن

قائمة الوفيات على قاعدة منفصلة، و**محليًا غير مضمونة الاتصال**. لذا استعلام `deaths_list` داخل `try/catch`: عند الفشل تُستعمل مصادر قاعدة التطبيق وحدها، ويُكتَب **سطر تحذير واحد في الطلب** (لا سطر لكل بطاقة) — لا 500، ولا شاشة بيضاء. هذا يمنع تكرار انقطاع التسجيل الإنتاجي.

## 5. المكوّنات

| ملف | مسؤولية واحدة | اعتماديات |
|---|---|---|
| `app/Support/DeceasedIdentityIndex.php` (جديد) | بناء خريطة `هوية مطبّعة ⇒ وسم عربي` لمجموعة هويات معطاة + قواعد التطبيع + التدهور الآمن | `DB`, `Schema`, `DeathRecord`, `Log` |
| `public/css/deceased-highlight.css` (جديد) | `--deceased-tint:#FDE8E8`، `.is-deceased`، `tr.is-deceased>td`، `.deceased-badge`، `.deceased-id` (على `span` في القالب و`td` في نتائج البحث بالـ JS) | لا شيء |
| `public/js/deceased-highlight.js` (جديد) | `window.deceasedRowMarker(row)` تضيف `is-deceased` على الصف الذي يحوي `.deceased-id` | لا شيء |
| `tagRows(iterable $rows, array $columns)` في نفس الملف (أُضيفت في B5) | تُضيف `deceased_label` إلى كائنات صفوف JSON من أول عمود هوية يطابق، حزمةً حزمة (250) | `DeceasedIdentityIndex::index/label` |
| `AdminOfflineExportControllerV4::deceasedLabels()` (أُضيف في B6) | `POST /api/mobile/v4/admin/deceased-labels`: وسوم ≤1000 هوية يطلبها الجهاز، مفاتيحها بكتابتهم | `index()`, `label()`, `api.admin` |

**لا طبقة وسيطة للـ view ولا خدمة DI**: المكوّن دوال ساكنة مثل بقية `app/Support` (`FamilyReportExport`, `DriveOwnerName`, `PortalDiagnostics/IdentityResolver`)، فيستعمله الـ Blade والـ DataTable والـ Job دون تغيير توقيع.

**التكديس على مستويين (معدَّل بعد مراجعة الخطة):** لكل صفحة بطاقات (`index()`) تُبنى الخريطة بـ`whereIn` بهويات الصفحة فقط وتُmemoized داخل الطلب. أما جداول DataTables والمُصدِّرات فلا تعرف هويات الصفحة مسبقًا (Yajra v10 لا يخطاف عام لتحويل الصفوف — `transform()` معرّف `protected` في [DataTableAbstract.php:880](../../../vendor/yajra/laravel-datatables-oracle/src/DataTableAbstract.php))، فتستعمل `fullLabels()` التي تحمّل المجموعة كاملة **مرة كل 10 دقائق** عبر `Cache` وتلغيها (`invalidate()`) بعد استيراد وفيات أو دمجها. البديل — استعلام مصغّر لكل صف — يعني 100 استعلام لصفحة واحدة، وهو أسوأ أداءً ولا يُختبر بصدق.

## 6. آلية التلوين لكل سطح (حقائق تحقّق منها اليوم)

| السطح | الآلية | السبب التقني |
|---|---|---|
| جداول DataTables | `editColumn('identity_number', …)` يلفّ القيمة بـ`<span class="deceased-id">` + خيار `createdRow` في `->table([...])` | **مؤكد** من [Helper.php:383-420](../../../vendor/yajra/laravel-datatables-oracle/src/Utilities/Helper.php): النص يمرّر خامًا فقط إذا بدأ بـ`function` أو `$` أو `$.`، فاسم دالة مجرّد مثل `markDeceasedRow` **لن يعمل**. الصيغة المعتمدة: `'createdRow' => 'function (row) { window.deceasedRowMarker && window.deceasedRowMarker(row); }'` |
| بطاقات طلب التسجيل | كلاس `is-deceased` على جذر البطاقة في الـ Blade | لا مكوّن بطاقة مشترك في المستودع (لا `@component`) — 4 بطاقات في ملف واحد |
| بوابة الراعي / التسجيل العام | نفس الكلاس على `.family-member-card` وبطاقات المتوفين | تعديل بصري فقط؛ لا لمس لسلسلة المرفقات |
| تصدير xlsx | `getStyle("A{r}:{last}{r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FDE8E8')` | سابقته العاملة في [AttachmentAuditController.php:382-386](../../../app/Http/Controllers/AttachmentAuditController.php)؛ والإصدار المثبّت phpoffice/phpspreadsheet `^1.29` يدعمه |
| تصدير CSV | عمود «الحالة» نصي بقيمة الوسم | CSV لا يحمل تنسيقًا إطلاقًا |

`maatwebsite/excel` (`3.1.70`) **مستعمل للاستيراد فقط** في هذا المشروع — فلا `WithStyles` ولا `Conditional`؛ لا جدوى من دراستهما.

## 7. مواضع التعديل بالاسم والمرجع

### B1 — الطبقة الأساسية + بطاقة طلب التسجيل (الإدارة)

| ملف | الموضع | التغيير |
|---|---|---|
| `app/Support/DeceasedIdentityIndex.php` | جديد | `normalize()`, `index(iterable)`, `label(?string, array)` |
| `public/css/deceased-highlight.css` · `public/js/deceased-highlight.js` | جديد | المتغيرات والكلاس والدالة |
| [toolbars/index.blade.php:47](../../../resources/views/admin/dashboard/toolbars/index.blade.php) | بعد سطر 47 | `<link>`/`<script>` بنفس نمط `profile-search-suggestions.css?v={{ filemtime(...) }}` |
| `app/Http/Controllers/Admin/RecordsManagementEditController.php` | `:306` (مكان `return view(...show...)` — **الموضع الوحيد** للـ view) | تجميع هويات الصفحة → `$deceasedLabels` → `compact` |
| [records_management/show.blade.php:614](../../../resources/views/admin/dashboard/records_management/show.blade.php) | بطاقة فرد (`$member->person_id` في سطر 619) | كلاس + وسم |
| نفس الملف `:733` (الأب المتوفى، `father_id` سطر 737)، `:791` (الأم المتوفاة، `mother_first_name` سطر 794)، `:855` (متوفون إضافيون، بالفعل `border border-danger-subtle`)، و`:225/259` (رأس المعيل `data_id_number`) | كلاس + شارة | بطاقات المتوفين ستتلوّن من مصدرها الذاتي حتى لو غابت عن `deaths_list` |
| نفس الملف `:1226-1233` | قالب JS للبطاقة (`roleColor`) | إضافة `is-deceased` عند وسم الهوية |
| `tests/Feature/DeceasedCardHighlightTest.php` | جديد | انظر §9 |

### B2 — جداول DataTables

`app/DataTables/RecordsManagementeDataTable.php` (`:176` عمود `data_id_number`) · `SponsorshipsDataTable.php` (هوية المكفول + هوية المعيل + `account_holder_id` = هوية صاحب الحساب من `guardian_bank_accounts`) · `UnifiedPeopleDataTable.php` · `DeathsDataTable.php` · `PersonsDataTable.php` (`CI_ID_NUM`) · `ManageTheUserRequestDataTable.php` (`guardian_id`) — وخيار `createdRow` يُمرَّر في `html()->parameters([...])` داخل كل صنف جدول بدل قوالب الواجهات، لأن الأصناف تملك إعداد الجدول والقوالب أربعة إلى ستة. **مستثنى:** جدول الشجرة العائلية في `civil_registry/index.blade.php` (~1121) وعمود `CI_DEAD_DT` في `PersonsDataTable` — مصدرهما `persons.CI_DEAD_DT` المستثنى في §3، وحالتهما تُعرض هناك بشارة «متوفي/حي» صريحة. نتائج البحث الشامل تُوسم في `SearchOnRecordsController::search()` بهويات صفحة النتائج فقط ويرسمها `public/js/search-results.js`؛ اقتراحات البحث لا تُوسم لأن `SearchService::getSearchSuggestions` ترجع نصوصًا مجرّدة لا سجلات. **تحذير:** شاشة التسجيل تستخدم `table-striped` فتحتاج قاعدة `!important` على `td`.

### B3 — بوابة الراعي + التسجيل العام + التقارير

ما نُفِّذ في B3: **بوابة الراعي** — `ShowGeneralRegisrationController::deceasedLabelsFor()` يبني الخريطة من هويات السجل نفسه (`identity_number` + `guardian_identity_number` + خمسة مفاتيح هوية في `fieldValues` + `familyMembers[*].person_id` + `old('family_members')` + هوية صاحب الحساب البنكي) وتمرّها إلى `generalRegisrationIndex.blade.php`، الذي يلوّن خمس حاويات (`data-deceased-card`) ويراقب سبعة حقول (`data-deceased-check`): أب/أم متوفيان (موضعان)، عمود الحقل في حلقة `SponsorFieldSetting`، بطاقة الفرد، وقالب `addFamilyMember()`. **التسجيل العام** — `create.blade.php` يبني `$deceasedLabels` من `old()` وحده (لا `fullLabels()`، فالصفحة عامة) ويرسلها إلى `window.DECEASED_LABELS`؛ تُلوَّن خلايا `data_id_number` و`mother_id` و`father_id` و`deceased_mother_id` في `baseTap`/`deceased` وقالب `additional_deceased` وبطاقة الفرد في `familyMemberFields`. **الأسطح الطباعية** — `orphan-report.blade.php` و`admin/dashboard/reports/family_report.blade.php` لا يحمّلان أصول الإدارة، فالكلاسات لا تنفع: تُكتب `style="background-color:#FDE8E8"` على خلية الهوية في `orphan-report` (عبر `$deceasedCellStyle` داخل `$makeRows`) وعلى صف الفرد في جدول الإخوة، وسبع خلايا في استمارة الأيتام؛ ويُنصّ «متوفى» بجانب الرقم لأن الطباعة قد تكون أحادية. **التلوين الحيّ** — `deceased-highlight.js` يضيف `deceasedNormalize` (نفس حدّ PHP: ثلاثة أرقام فأكثر) و`deceasedLiveMark` مع مستمع `input` مفوَّض؛ تعمل في البوابة لأن `setInputValueWithHighlight()` تناديها صراحة (تعيين `.value` لا يطلق حدثًا)، وتعمل في التسجيل العام لأن `restoreRows.blade.php` يطلق `input`/`change`. **توحيد اللون** — كل `#fff3f3` و`#fff8f8` + حدود `2px dashed #dc3545` في `showInsertedData` و`sections/deceased` و`javascript_create` و`editSectionJavascript/viewFinalInformation` صارت `var(--deceased-tint, …)` بقيمة احتياطية. **لم يُمَسّ:** `partials/old-data-view.blade.php` (يُستدعى فقط من `generalRegisrationIndex_new.blade.php` غير المرتبط بأي مسار)، و`prepareUpdateAttachmentUploads`/`validateRequiredAttachments`. **حدّ معروف:** هوية جديدة يكتبها الزائر ولا تظهر في `old()` لا تُلوَّن قبل إعادة التحميل، لأن الشحن الحيّ لهرم الوفيات الكامل إلى صفحة عامة تسريب بيانات.

### B4 — التصدير

xlsx: `RecordsExportCSVService.php` (Data عمود D، DeadPepole G/N، RePeople H، Attachment B) · `ExportAllRecordsJob.php` (نسخة مؤجَّلة مطابقة) · `ChildFormExportService.php` (B/J/M/U) · `BulkExportUpdateDataExcel.php` (فهرس ديناميكي) · `BulkExportSponsorshipForms.php` (B) · `AttachmentAuditController::exportWithoutAttachments` (B) · `DuplicateRecordsController` (A). CSV: `RecordsStreamingExportService` + `app/Exports/*StreamingExport.php` (D/G/N/H/B) · `PersonSearchController` (A) · `AttachmentAuditService::exportReport`. **الحسم:** عمود الهوية يُعرَّف **بالبحث عن نصّ العنوان وقت التشغيل** (`array_search('رقم الهوية', $headers)` + `Coordinate::stringFromColumnIndex`) لا بحرف مثبّت، لأن `BulkExportUpdateDataExcel` يرتّب أعمدته حسب `SponsorFieldSetting`. الاستثناء المُثبَت: `ChildFormExportService` — رؤوس قالب `public/templates/child_form_template.xlsx` ثابتة الأحرف، ورأس `U` مكتوب «عوية صاحب الحساب» (خطأ مطبعي) فلا يُطابق بالنص، فيُمرَّر `['B','J','M','U']` صراحة مع `identityIndexes()` للأعمدة الإضافية.

ما نُفِّذ في B4: الطبقة `app/Support/DeceasedExportStyles.php` — `forHeaders()` تحلّ أعمدة الهوية من نص العناوين، و`decorate()` توسم الصف عند تطابق **أي** عمود هوية (لا عمود واحد)، و`mark()`/`flush()` تدمج الصفوف المتصلة في نطاق تنسيق واحد لأن كلفة PhpSpreadsheet على عدد الخلايا: صفًّا بصف 27.5s و258MB عند 20k صف مع نفاد ذاكرة القارئ، وبكتل 4.0s/192MB عند 5k. `fullLabels()` تُنادى مرة لكل شيت/حلقة — مُذكَرة على مستوى العملية، والتصدير سطح إداري. CSV لا يحمل تنسيقًا، فأُضيف عمود `حالة الوفاة` النصي في كل مُصدِّر، ومنهم `BulkExportFamilyReportsJob` (رؤوسه من `array_keys`)؛ عمود `حالة_الشخص` القديم (قيمة `'حي` ثابتة) تُرك كما هو. `AttachmentAuditController` لم يعد يكتب `FDE8E8` يدويًا: شرط «بدون مرفقات» وشرط الوفاة فرع `fillRow` واحد. **لم يُلْمس:** `AdminCrudControllerV4::civilImportTemplate` — قالب استيراد فارغ لا تصدير بيانات.

### B5 — حزمة `mobile-app-v4`

`mobile-app-v4/src/admin/{sponsorships,records,record-show}.html` — كان يفترض أن الـ API يعيد `is_deceased` أصلًا ([MobileRegistrationController.php:1181](../../../app/Http/Controllers/Api/MobileRegistrationController.php))، والتحقّق نقض ذلك: `is_deceased` مصدره `persons.CI_DEAD_DT` المستثنى بقرار المالك، ومسارات v4 الإدارية (`AdminCrudControllerV4`) لا تُرجع أي إشارة وفاة أصلًا.

ما نُفِّذ في B5: طبقة عقد جديدة `DeceasedIdentityIndex::tagRows($rows, $identityColumns)` تضيف `deceased_label` إلى صفوف JSON من **أول عمود هوية يطابق**، وتبني الخريطة بـ`index()` على هويات الصفحة فقط (حُزَم 250 صَفًّا لاحترام حدّ `whereIn`) فلا تُرسَل قائمة الوفيات إلى الجهاز. استُعملت في: `recordsIndex` (`data_id_number`)، `recordsShow` (السجل + `family_members.person_id`)، ثلاثية الكفالات (`identity_number` + `guardian_identity_number`)، و`AdminOfflineExportControllerV4::reportsSource` (`sponsorships` و`files`) لأن الجهاز يخزّن صف JSON كاملًا في `admin_reports_source_v4.row_data_json`، فالوسم المسبق هو ما يُبقي البطاقة ملوّنة بعد انقطاع الاتصال. في الحزمة: متغيرات وقواعد التلوين نُسخت إلى `mobile-app-v4/src/css/admin.css` (وليس `public/css/style.css` — الحزمة لا تخدمه)، و`crud-helper.js` صار يقبل `options.rowClass` ويصدّر `esc`/`deceasedCell`/`deceasedBadge`/`deceasedRowClass`، وتُلوَّن منها الشاشات الثلاث. نسخة `android-v4/app/src/main/assets/public/` تُحدَّث يدويًا (لا بناء يولّدها؛ `capacitor.config.json` webDir هو `mobile-app/dist`)، ويحميها اختبار md5 يفشل عند الانحراف. **لم يُلْمس:** تبويب «الوفيات» في `record-show.html` (يقرأ `dead_*` أعمدة لا تُنشئها هجرة) وشاشات الحزمة الأخرى التي تعرض هوية (`files`, `search-records`, `civil-registry`, `duplicates`, `user-requests`, `attachment-audit`, `sponsors`) — خارج الدفعة المعتمدة، وأُنجزت في B6 أدناه عدا `sponsors`.

### B6 — بقية شاشات `mobile-app-v4` (موافقة 15-12-2026)

الوسم من نفس طبقة `tagRows`، بعمود هوية كل شاشة: `searchRecords` (`data_id_number`/`person_id`/`identity_number` لأن نتيجتها مصادر مختلطة) · `filesIndex` و`duplicatesIndex` (`identity_number`؛ المكررات تجمع على `person_identity_number as identity_number`) · `filesAudit` (`identity_number` + `data_id_number` لأن views الأربعة تنتقي أعمدة مختلفة) · `userRequestsIndex` (`data_id_number`).

`files.html` حالة خاصة: مصادره `SyncClientV4.queryFileIndex` أي جدول `file_index_v4` المحلي الذي تبنيه الشيفرة الأصلية (Java) — فلا عمود `deceased_label` فيه بلا إعادة بناء APK. الحِلّ صلة مقيدة `POST /api/mobile/v4/admin/deceased-labels` (حتى 1000 هوية، `index()` فقط، مفاتيح الرد بنفس كتابة الجهاز) تُستدعى عند الاتصال وتُتَجَاوَز offline. `civil-registry.html` لا تحتاج شيئًا لأنها تقرأ `admin_reports_source_v4.row_data_json` الموسوم في B5. **`sponsors` لم تُلَوَّن عمداً:** جدول `sponsors` لا يملك أي عمود رقم هوية (`2025_05_01_124442_create_sponsors_table.php`)، والشاشة تعرض `file_id/sponsor_*` — ويثبت هذا اختباران (لا حقل، ولا هوية في HTML). أخيرًا `Route::post('search-records', …)` أُضيف لأن الحزمة ترسل البحث POST، فبقيت الشاشة قبله بلا نتائج ولا وسوم.

### B7 — تنظيف ما رُصد (موافقة 15-12-2026)

حُذفت بقايا الكتلة بعد قوس `RecordsManagementeDataTable` (208-210، سابقة للنطاق من HEAD)، وصُحّح رأس `U` في `public/templates/child_form_template.xlsx` نفسه (`عوية…` → `هوية…`، sharedString 24 وحده) فأصبح `B J M U` يُحلّ بالنص — وتُركت الأحرف في `ChildFormExportService` مرجعًا لأن أعمدة القالب ثابتة التصميم. و`BulkExportFamilyReportsJob::buildExcelRow` لم يعد يكتب `'حي'` ثابتًا: القيمة `DeathRecord::STATUS_DEAD/ALIVE` من `label($person->person_id, fullLabels())` (المصادر المعتمدة وحدها)، وتُبنى الخريطة مرة واحدة للصف فتُشاركها عمود `حالة الوفاة` الجامع لهوية الفرد والمعيل.

## 8. الأخطاء التي يجب عدم تكرارها

1. **افتراض أن `createdRow` تقبل اسم دالة** — مثبت أنها تُقتبس كنص (§6).
2. **تلوين بدون `!important`** فوق `table-striped` — يبقى الصف أبيض وتظنّ أن المنطق فاشل.
3. **تحميل `deaths_list` كاملة** في الذاكرة أو داخل حلقة صفوف — الاستعلام دائمًا `whereIn` بهويات الصفحة/الدفعة فقط.
4. **مقارنة رقمية** (`(int)$id`) أو مطابقة برقم الملف المصفَّر — صفر نتائج صامت.
5. **قراءة `CI_DEAD_DT`** ظنًّا أنه «المرجع الرسمي» — خرج من النطاق بقرار المالك.
6. **عمود مثبّت في تصدير ديناميكي** — انظر §7-B4.
7. **تلوين بلا نصّ** — الشارة مطلوبة؛ اللون وحده لا يكفي لمن لا يميّزه.
8. **`view:cache` قديم بعد النشر** — يحتاج `php artisan view:clear`.
9. **تنسيق الصّف صَفًّا في PhpSpreadsheet** — الكلفة على عدد الخلايا لا عدد النطاقات: 20k صف انتهت بـ27.5s ونفاد ذاكرة القارئ عند 512MB. الصفوف المتصلة تُجمَّع في نطاق واحد (`mark()`/`flush()`).
10. **`chunkById` على جدول بلا عمود `id`** — sqlite لا يخطئ في `select("id")` بل يُرجع النص نفسه قيمةً، فيفشل التكرار بـ`RuntimeException` ويقتل التصدير كلّه؛ يُحمَّل المصدر بمؤشر عند غياب `id` (ظهر في `ChildFormExportTest`).
11. **تلوين شاشة على حقل «يُرجعه السيرفر أصلًا»** — في B5 تبيّن أن `is_deceased` غير موجود في استجابات v4 وأنه من `CI_DEAD_DT` المستثنى؛ يُقرأ المتحكّم نفسه قبل كتابة أي كلاس، وإلا كان التلوين كلاسًا فارغًا بلا خطأ.
12. **تلوين جدول محلي على الجهاز بحقل سيرفر** — `files.html` يقرأ `file_index_v4` الذي تبنيه الشيفرة الأصلية، فحقل `deceased_label` لا يصل إليه مهما وُسِمَت الاستجابة؛ إمّا صلة صريحة (ما نُفِّذ) أو إعادة بناء APK. وبنفس المعنى: `sponsors` بلا عمود هوية أصلًا، فمحاولة تلوينها تعني اختراع حقل غير موجود.
13. **مسار GET لشيفة ترسل POST** — `search-records` كان مسجّلًا GET فقط بينما `AdminAPI.search` يرسل POST، فالنتيجة صفحة صامتة بلا خطأ واضح؛ يُقرأ ملف الـ API قبل افتراض تطابق الطريقة.
14. **شيفرة ميتة بعد قوس الصنف تمرّ على `php -l`** — بقايا `RecordsManagementeDataTable` (كتلة `{ return ...; }` بعد `}`) صحيحة صياغية لأن PHP يقبل كتلة عليا و`return` في ملف مُحمَّل بالمجلّد التلقائي؛ فلا خطأ ولا fatal. حذفها يُحمى بعدّاد السطر ناظرًا، لا بفحص الصياغة.
15. **تصحيح رأس قالب بالنص في الشيفرة** — «عوية صاحب الحساب» كان في `xl/sharedStrings.xml` لا في PHP؛ تعديل التعليقات يُبقي الأصل خاطئًا. الاستبدال داخل الـ zip (مدخل واحد، 12 مدخلًا بأحجامها باقية) يحفظ الأنماط و`printerSettings1.bin` — وإعادة توليد القالب بـPhpSpreadsheet تُلغيها.
16. **قيمة ثابتة في عمود تصدير** — `'حالة_الشخص' => 'حي'` لم تُخطئ قط فلم يشتكِ أحد؛ القيم المشتقة تُثبت باستدعاء الدالة الخاصة عبر Reflection على صف حقيقي (متوفى/حي معًا) لا بتفقّد النص.

## 9. الاختبارات ومعیار الإنجاز

نمط الاختبار المعتمد في المستودع (مثلاً [DeathRegistryMergeTest.php:35-45](../../../tests/Feature/DeathRegistryMergeTest.php)): `createApplication()` يعزل `storage` ويحوّل **كل** الاتصالات إلى sqlite `:memory:` — وهذا يسمح ببناء `deaths_list` على اتصال `civilregistry` وصفوف التطبيق على الاتصال الافتراضي.

| اختبار | يثبت |
|---|---|
| `normalizes_arabic_digits_and_separators` | `١٢٣٤٥٦٧٨٩` و`123-456789` يطابقان `123456789` |
| `ignores_empty_zero_short_and_non_numeric` | لا وسم لهوية فارغة/`0`/`12`/`x123456` |
| `labels_father_mother_additional_sources` | الأوسمة العربية الثلاثة من جداول التطبيق |
| `uses_deaths_list_when_civil_available` | الوسم «قائمة الوفيات» + فلتر `status='متوفى'` (صف «حي» لا يوسم) |
| `degrades_when_civil_connection_fails` | استثناء على `civilregistry` ⇒ النتيجة من التطبيق + تحذير واحد ولا استثناء للخارج |
| `memorizes_within_request` | استدعاءان لنفس المجموعة ⇒ استعلام واحد لكل مصدر |
| `renders_deceased_class_on_member_and_deceased_cards` | `GET` لصفحة الطلب يعرض `is-deceased` على بطاقة الفرد المتوفى وبطاقة الأب، ولا يعرضه على السليم |
| `export_fills_identity_row` | توليد ملف ثم `IOFactory::load` ⇒ `getStartColor()->getRGB() === 'FDE8E8'` على صف الهوية المتوفاة (نمط [ChildFormExportTest.php](../../../tests/Feature/ChildFormExportTest.php)) |
| `csv_export_has_status_column` | عمود الحالة النصي في مُصدِّر CSV |
| `full_labels_read_a_source_table_that_has_no_id_column` | مصدر وفاة بمفتاح غير `id` يُقرأ ولا يوقف التصدير |
| `consecutive_marked_rows_merge_into_one_style_range` | التنسيق يُطبَّق كتلًا لا صفًّا بصف |
| `records_index_tags_deceased_and_leaves_living_blank` | `GET /api/mobile/v4/records` يعيد `deceased_label` للميت و`''` للحي |
| `record_detail_tags_the_breadwinner_and_each_family_member` | تفاصيل السجل: السجل من `data_id_number` وكل فرد من `person_id` |
| `sponsorship_screens_tag_the_orphan_or_the_guardian` | الشاشات الثلاث (الكل/المكفول/غير المكفول) توسم هوية اليتيم أو الوصي |
| `reports_source_tags_rows_and_persists_them_for_offline` | صف `admin_reports_source_v4.row_data_json` محفوظ موسومًا ⇒ التلوين يبقى offline |
| `response_carries_nothing_but_the_page_identities` | هويات وفيات غير معروضة لا تظهر في جسم الاستجابة (لا تسريب) |
| `bundle_assets_mirror_is_byte_identical` | `mobile-app-v4/src` و`android-v4/.../assets/public` متطابقان بايت ببايت (12 ملفًا بعد B6) |
| `search_screen_tags_mixed_identity_columns` | نتيجة البحث الواحدة تُوسم من `data_id_number` أو `person_id` بحسب مصدر الصف |
| `user_requests_screen_tags_the_applicant_identity` · `files_screen_response_tags_the_file_owner_identity` · `duplicates_screen_tags_the_grouped_person_identity` | كل شاشة تأخذ وسمها من عمود هويتها فعلًا |
| `audit_views_tag_whichever_identity_column_they_select` | views التدقيق الثلاثة (`dupes`/`broken`/`noattach`) موسومة رغم اختلاف أعمدتها |
| `labels_endpoint_answers_only_the_identities_it_was_given` | `deceased-labels` لا يعيد إلا ما طابق، وبمفاتيح كتابة الجهاز (عربي/لاتيني) |
| `labels_endpoint_caps_the_batch_and_stays_admin_only` | 1200 هوية ⇒ `asked: 1000`، وطلب غير admin ⇒ 403 |
| `sponsors_screen_has_no_identity_column_to_tag` · `sponsors_screen_is_intentionally_not_tinted` | استثناء `sponsors` مُثبَت في الاستجابة وHTML معًا، لا مُفترَض |
| `bundle_api_exposes_the_labels_lookup_for_offline_device_tables` | صلة الوسوم موصولة في `admin-api.js` بالشجرتين |
| `bundle_screens_wire_the_helpers_to_identity_cells` | الشاشات الست موصولة بالمُوسِّم في الشجرتين |
| `child_form_template_headers_resolve_the_four_identity_letters` | رأس `U` المصحّح في القالب نفسه ⇒ `identityIndexes` تُخرج B J M U بالنص وحده |
| `family_report_row_derives_the_person_status_from_the_approved_sources` | صف التقرير الحقيقي: «متوفى» للميت و«حي» للحي، وعمود الحالة يجمع الهويتين |
| `records_datatable_wires_the_identity_column_and_row_marker` (سطران أُضيفا) | لا شيفرة بعد قوس الصنف، و`filename` لا يُعرَّف مرتين |

**حدود التحقق (تُصرَّح كما هي):** `aso_testing` في `phpunit.xml:30` نقطة mysql غير متاحة محليًا، فالدليل sqlite فقط؛ أي أن **منطق المطابقة والتلوين** يُثبت، و**سلوك `deaths_list` الإنتاجي وحجمه** لا يُثبتان قبل النشر. أما التلوين على الشاشة فمعيار قبوله تشغيل التطبيق الحقيقي وتفحصه المالك (عادته في التحقق)، لا فحص الكود.

## 10. النشر

- لا بناء أصول: Vite يخدم `layouts/app.blade.php` وحده، وشاشة الإدارة CSSها inline/Bootstrap — فيكفي `view:clear` ورفع الملفات الثابتة: الجديد `public/css/deceased-highlight.css` و`public/js/deceased-highlight.js`، والمعدَّل `public/js/search-results.js` (يُقرأ `deceased_label`) و`resources/views/admin/dashboard/toolbars/index.blade.php`.
- B3 لا يضيف أصولًا جديدة: نفس الملفين يُحمَّلان الآن في ثلاثة layouts (`admin/dashboard/toolbars/index`، `user/dashboard/toolbars/index`، `user/generalRegistration/index`)، فـ`view:clear` إلزامي بعد الرفع لأن القوالب تُصرَّف. الأسطح الطباعية (`orphan-report`، `family_report`) لا تعتمد على الورقة إطلاقًا.
- B5 (الحزمة) يحتاج إعادة بناء Capacitor — **لم تُنفَّذ محليًا ولا تُدَّعى**. ما نُفِّذ: تعديل `mobile-app-v4/src/{css/admin.css,js/crud-helper.js,admin/records.html,admin/sponsorships.html,admin/record-show.html}` ونسخها يدويًا إلى `android-v4/app/src/main/assets/public/` (المسار محمي باختبار md5). لا Vite ولا `view:clear` للـ HTML؛ لكن تعديل PHP في `app/Support` و`app/Http/Controllers/Api/V4` يرفع مع بقية الشيفرة. **غير مُثبَت:** ظهور اللون على الجهاز، وحجم APK الناتج، وسلامة `cap sync` (webDir في `capacitor.config.json` هو `mobile-app/dist` لا هذه الشجرة، فالنسخة الأندرويد يدوية أصلًا).
- B6 (بقية الحزمة) لا تضيف أصولًا جديدة ولا بناء: الملفّات المعدَّلة `app/Http/Controllers/Api/V4/{AdminCrudControllerV4,AdminOfflineExportControllerV4}.php` و`routes/api_v4.php` و`mobile-app-v4/src/{css/admin.css,js/admin-api.js,admin/{files,search-records,civil-registry,duplicates,user-requests,attachment-audit}.html}`، وكلها منسوخة بايت ببايت إلى `android-v4/app/src/main/assets/public/` (الماسح الكامل لـ `admin/*.html css/*.css js/*.js` نظيف عدا `src/config.js` الجذري — لا نسخة له في المرآة ولا صفحة تستدعيه؛ قرار للمالك). **غير مُثبَت:** ظهور اللون على الجهاز، بناء APK، وإنتاجية `file_index_v4.identity_number`.
- B7 (التنظيف) لا بناء فيه: التعديل PHP في `app/DataTables/RecordsManagementeDataTable.php` و`app/Services/ChildFormExportService.php` و`app/Jobs/BulkExportFamilyReportsJob.php`، وأصل ثنائي واحد `public/templates/child_form_template.xlsx` (رأس `U` في sharedStrings) **يُرفع مع الشيفرة** لأنه قالب جاهز لا مُولَّد؛ القالب المحلّي مُثبَت بفتحه بـPhpSpreadsheet و12 مدخلًا بأحجامها. **غير مُثبَت:** فتح الملف المصحّح في Excel/Calc بشريًا، وهل في الاستضافة نسخة معدّلة يدويًا من القالب تتجاوز المودِع (تُرفَع النسخة الجديدة حتمًا).
- B4 لا يضيف أصولًا ولا بناء: التعديل في شيفرة PHP فقط (`app/Support/DeceasedExportStyles.php` جديد + مُصدِّرات xlsx/CSV)، فلا `view:clear` مطلوب للتصدير. المُثبَت محليًا: تعبئة تبقى بعد حفظ Xlsx وقراءته، وعمود `حالة الوفاة` النصي في CSV مع بقاء `UTF-8 BOM` وتساوي عدد العناوين والقيم. **غير مُثبَت:** فتح ملف في Excel/LibreOffice البشري، وزمن تصدير بحجم الإنتاج الكامل.
- المالك يجري خطوات git والنشر بنفسه ما لم يأمر بخلاف ذلك.

## 11. المخاطر

1. **اتصال `civilregistry`** — إن كان معطوبًا في بيئة ما، تتلوّن بطاقات متوفين الأسرة فقط. مخفَّف بـ§4.3 + اختبار التدهور.
2. **الأداء في الجداول** — عمود زائد و`whereIn` بحجم الصفحة؛ مقبول. لكن `exportAllCSV` يمرّ على 15k صف، فيجب بناء الخريطة **لكل chunk** لا لكل صف.
3. **تعارضات النطاق في B3** — صفحة تحديث الراعي حساسة (منطق بطاقات المرفقات وحالة الأم)؛ الالتزام بأن يكون التغيير تنسيقياً خالصاً.
4. **B5** قد يتطلّب إعادة بناء غير متاحة محليًا — تُعلَن ولا تُدَّعى.
5. **تصادم اللون** — `#FDE8E8` مستعمل في `attachment-audit` بمعنى «بدون مرفقات». مقبول لأن السياق مختلف (تقرير آخر) ولأن الشارة تحمل المعنى؛ يُعاد النظر إن اشتكى المستخدم.
6. **سجلّات بلا هوية** — بطاقة برقم هوية ناقص/خاطئ لن تتلوّن؛ لا يُشتق تعويض من الأسماء (خرافة مطابقة).
7. **حجم خريطة `fullLabels()` على الإنتاج** — تُبنى من كل صفوف `dead_people` (عمودين) و`additional_deceased` و`deaths_list` الميتة، وتُخزَّن نسخة واحدة في `Cache` كل 10 دقائق. إن كانت قائمة الوفيات بعشرات الآلاف فالحِمل ملفُ كاش متعدّد الميغابايت يُقرأ عند كل طلب جدول. القياس على الإنتاج شرط قبل النشر؛ عند الحاجة تُستبدل الخريطة المجمّعة بفحص `whereIn` لكل صفحة أو بتمثيل مضغوط (هويات مقسّمة حسب المصدر).
8. **ملكيات ملف الكاش** — أول قراءة لجدول تكتب ملف الكاش باسم مستخدم الويب (`www-data`)، والإبطال قد يجري من عامل طابور/CLI بصلاحيات مختلفة. هذا مقصور على `storage/framework/cache` ولا يمنع العمل (الفشل في الكتابة يعني إعادة البناء لا خطأ)، لكنه يُذكر لأن ملكيات هذا المسار كانت سبب حادث سابق.
