### Task 3: `ErrorCatalog` — 24 نمطًا بنصوص عربية واضحة

**Files:**
- Create: `app/Support/PortalDiagnostics/ErrorCatalog.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: نص اللوغ (مع رسالة المتصفح من السياق) + مستوى السطر + عائلة التبويب (`portal|browser|workers|server`).
- Produces: `ErrorCatalog::entries(): array` · `ErrorCatalog::SEVERITIES: list<string>` · `ErrorCatalog::describe(string $haystack, string $level, string $family): array{pattern?:string,title:string,family:string,severity:string,cause:string,action:string,known:bool}`

**قيود مأخوذة من التاسك 2 (جولة 3) — مُثبَتة بطفرة، لا رأي:**
- `$haystack` هو **سطر اللوغ الخام** مضافًا إليه `context.message` لسطور المتصفح. **ممنوع** تمرير
  مخرج `ErrorSignature::normalize()` إلى `describe()`: نواشره (`<path>` `<date>` `<time>` `<hash>`
  `<n>` `<ip>`) تُلغي مطابقة أي نمط حرفي مثل `#رفض التسجيل العام#` أو اسم جدول/عمق استثناء.
- الرمز `E-xxxx` أداة تجميع وعرض فقط؛ التفريق بين عائلتَي خطأ متشابهتين مسؤوليّة **الكتالوج** الطبقة
  الأولى، فلا يُبنى قرار على الرمز وحده.
- الأرقام من خانة وخانتين تبقى كما هي عمدًا في التوقيع (`404` ≠ `422`)، لذلك لا تفترض أن الأنماط
  ستُطابق أرقامًا مطويّة؛ اكتب النمط على النص كما يظهر في اللوغ.
- السطر الذي توقيعُه فارغ (`E-0000`) يُسمّى «بلا نص رسالة» في طبقة العرض (التاسك 6)، لا في الكتالوج.

- [ ] **Step 1: Write the failing tests**

```php
    /** عيّنات حرفية من لوغ الإنتاج بتاريخ 2026-12-06/07. */
    public static function prodSamples(): array
    {
        return [
            ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'portal', 'يمنع المستخدم', 'refusal'],
            ['💥 عطل أثناء التسجيل العام {"reference":"R-11AABB"}', 'portal', 'حرج', 'crash'],
            ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال', 'attachment_skipped'],
            ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج', 'attachments_lost'],
            ['MISSING_REQUIRED_ATTACHMENTS', 'portal', 'يمنع المستخدم', 'missing_docs'],
            ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج', 'cropper_cancel'],
            ['client:cropper-callback-error', 'browser', 'يمنع المستخدم', 'cropper_failed'],
            ['client:image-processing-timeout', 'browser', 'يمنع المستخدم', 'image_timeout'],
            ['client:upload-chunk', 'browser', 'يمنع المستخدم', 'upload_chunk'],
            ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج', 'update_chunk'],
            ['NO APPROVED BANK ACCOUNT FOUND', 'portal', 'تنبيه أعمال', 'no_bank'],
            ['AUTO_LOGIN_FAILED', 'portal', 'يمنع المستخدم', 'auto_login'],
            ['RCLONE_UPLOAD_FAILED', 'workers', 'حرج', 'drive_upload'],
            ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج', 'deprecated'],
            ['⚠️ تعذر إكمال رفع الملف — انقطع الاتصال', 'portal', 'حرج', 'update_chunk_alt'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prodSamples')]
    public function test_real_prod_lines_map_to_catalog(string $message, string $source, string $severity, string $needle): void
    {
        $described = ErrorCatalog::describe($message, 'WARNING', $source);

        $this->assertTrue($described['known'], $needle.' غير مصنّف');
        $this->assertSame($severity, $described['severity'], $needle);
        $this->assertNotSame('', $described['title'], $needle);
        $this->assertNotSame('', $described['action'], $needle);
    }

    public function test_uncatalogued_error_still_surfaces_with_own_code(): void
    {
        $described = ErrorCatalog::describe('توقيع لم نره قط 42', 'ERROR', 'portal');

        $this->assertFalse($described['known']);
        $this->assertSame('حرج', $described['severity'], 'مستوى ERROR يجب أن يبقى ظاهرًا');
        $this->assertSame('portal', $described['family']);
        $this->assertStringContainsString('توقيع لم نره قط', $described['title']);
    }

    public function test_no_catalog_pattern_is_ill_formed_or_matches_everything(): void
    {
        foreach (ErrorCatalog::entries() as $row) {
            $pattern = $row['pattern'];
            $warning = null;
            set_error_handler(static function (int $no, string $msg) use (&$warning): bool {
                $warning = $msg;

                return true;
            });
            $empty = @preg_match($pattern, '');
            $random = @preg_match($pattern, 'توقيع لم نره قط 42');
            restore_error_handler();

            $this->assertNull($warning, 'تحذير أثناء تصريف النمط: '.$pattern);
            $this->assertSame(0, $empty, 'نمط بفرع بديل فارغ يطابق كل شيء: '.$pattern);
            $this->assertSame(0, $random, 'نمط يبتلع سطرًا عشوائيًا: '.$pattern);
        }
    }

    public function test_a_raw_error_line_is_not_hijacked_by_a_level_pattern(): void
    {
        $raw = '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف';
        $described = ErrorCatalog::describe($raw, 'ERROR', 'server');

        $this->assertFalse($described['known'], 'قاعدة مستوى ابتلعت سطرًا غير مصنّف');
        $this->assertSame('حرج', $described['severity']);
        $this->assertSame('server', $described['family']);
        $this->assertSame('غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.', $described['cause']);
    }
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_real_prod_lines_map_to_catalog`
Expected: FAIL — «Class "App\Support\PortalDiagnostics\ErrorCatalog" not found»

- [ ] **Step 3: Write `ErrorCatalog`**

```php
<?php

namespace App\Support\PortalDiagnostics;

/**
 * قاموس ما تعنيه سطور اللوغ لمستخدم الصفحة: نص عربي، خطورة، وإجراء.
 * نمط واحد لكل عائلة خطأ فعلي مقيس في الإنتاج، لا تخمين.
 */
final class ErrorCatalog
{
    public const SEVERITIES = ['حرج', 'يمنع المستخدم', 'تنبيه أعمال', 'ضجيج'];

    /** @return list<array{pattern:string,family:string,severity:string,title:string,cause:string,action:string}> */
    public static function entries(): array
    {
        return [
            self::row('#رفض التسجيل العام#u', 'portal', 'يمنع المستخدم',
                'رفض النظام طلب تسجيل: حقول غير صالحة',
                'المُدخَل لا يطابق قواعد التحقق (هوية، تواريخ، تلفونات، وثائق مطلوبة).',
                'ابحث برمز المتابعة، ثم اتصل بالمستخدم واذكر له الحقول من عمود التفصيل.'),
            self::row('#عطل أثناء التسجيل العام#u', 'portal', 'حرج',
                'عطل غير متوقع أثناء حفظ طلب التسجيل',
                'استثناء داخل مسار الحفظ: قد يكون انحراف مخطط أو ملف مفقود أو خطأ تجميع أجزاء.',
                'افتح الاستثناء وسطره من التفصيل؛ إن كان SQLSTATE فراجع الفرق بين migrations ومخطط الإنتاج.'),
            self::row('#مرفق لم يُحفظ#u', 'portal', 'تنبيه أعمال',
                'مرفق واحد لم يُحفظ وأُبلغ المستخدم به',
                'غالبًا تكرار مع مرفق محفوظ (duplicate_in_db) أو نوع محتوى مرفوض.',
                'لا إجراء تقني غالبًا؛ تأكد أن المكفول بقي بمرفق صالح واحد على الأقل.'),
            self::row('#مرفقات لم تُحفظ في الطلب#u', 'portal', 'حرج',
                'مرفقات ضاعت بعد حفظ الطلب',
                'المُرسِل لم يستقبل تحذيرًا كافيًا أو فشل ما بعد Commit.',
                'اربط برقم الملف وأعد المرفق من نسخة المستخدم قبل أن يُغلق الملف.'),
            self::row('#MISSING_REQUIRED_ATTACHMENTS#', 'portal', 'يمنع المستخدم',
                'وثائق مطلوبة غير مرفوعة عند الطلب',
                'المستخدم أرسل بلا الوثائق الإلزامية أو القصّ لم يكتمل.',
                'أربط بالمكفول واطلب الوثائق الناقصة من صفحة تحديث البيانات.'),
            self::row('#تعذر تجهيز مجلد الرفع#u', 'portal', 'حرج',
                'تعذّر إنشاء مجلد الرفع المؤقت',
                'صلاحيات storage/app/public/temp_uploads أو امتلاء القرص.',
                'تحقق من المالك والمقاس: env HOME=/tmp sudo -u www-data df -h && ls -ld storage/app/public/temp_uploads'),
            self::row('#أجزاء ناقصة، أعد المحاولة#u', 'portal', 'ضجيج',
                'أجزاء من الملف لم تصل بالترتيب — إعادة المحاولة مصمّمة',
                'شبكة متقطعة على جهاز المستخدم، لا عطل في الخادم.',
                'لا إجراء إن كان نادرًا؛ راجع الرفع الكامل لنفس رفعة المستخدم إن تكرر.'),
            self::row('#تعذر إكمال الرفع المجزأ#u', 'portal', 'حرج',
                'استثناء داخل الرفع المجزّأ لبوابة التسجيل',
                'سباق mkdir عولج في 290bae1؛ أي ظهور جديد سبب آخر.',
                'اقرأ سطر الاستثناء؛ لا تُعد المحاولة عشوائيًا إن ظهر أكثر من مرة.'),
            self::row('#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u', 'portal', 'حرج',
                'فشل رفع مرفق من صفحة تحديث البيانات',
                'انقطاع جزء، صلاحيات كتابة، أو صورة فاشدة في التحويل.',
                'اربط بـ sponsorship_id ثم بالمكفول، وأعد الرفع من الجهاز نفسه.'),
            self::row('#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED#', 'portal', 'يمنع المستخدم',
                'وصل طلب تحديث بلا أي حقل',
                'نموذج أُرسل قبل تحميل الحقول أو جلسة سقطت.',
                'اطلب إعادة تحميل الصفحة ثم الإرسال.'),
            self::row('#NO APPROVED BANK ACCOUNT FOUND#', 'portal', 'تنبيه أعمال',
                'لا حساب بنكي معتمد لهذا المكفول',
                'لم يُدخل الحساب أو لم يُعتمد بعد.',
                'متابعة إدارية من قسم الكفالات، لا إجراء تقني.'),
            self::row('#AUTO_LOGIN_FAILED#', 'portal', 'يمنع المستخدم',
                'فشل الدخول التلقائي من رابط التحديث',
                'توكن/رابط منتهٍ أو هوية غير مطابقة لأي كفالة.',
                'اطلب من المستخدم رابطًا جديدًا من الواتساب.'),
            self::row('#SPONSORSHIP_NOT_FOUND#', 'portal', 'يمنع المستخدم',
                'لا كفالة مقابلة لرقم الهوية عند فتح الصفحة',
                'هوية خاطئة أو كفالة محذوفة/مدموجة.',
                'ابحث بالهوية في إدارة الكفالات قبل أي إجراء.'),
            self::row('#client:cropper-callback-error.*__cancel__#', 'browser', 'ضجيج',
                'المستخدم ألغى أداة القصّ',
                'إلغاء مقصود من المستخدم، لا عطل في النظام.',
                'لا إجراء؛ يظهر فقط مع مفتش «الضجيج».'),
            self::row('#client:cropper-callback-error#', 'browser', 'يمنع المستخدم',
                'أداة القصّ فشلت على جهاز المستخدم',
                'قراءة صورة فشل، ذاكرة جهاز، أو صيغة لا يدعمها المتصفح.',
                'انصح بإرسال الصورة بلا قصّ؛ راجع الاسم والحجم في التفصيل.'),
            self::row('#client:image-processing-(error|timeout)#', 'browser', 'يمنع المستخدم',
                'معالجة الصورة في المتصفح فشلت أو انتهت مهلتها',
                'ملف كبير/HEIC/AVIF أو جهاز بطيء (مهلة 300 ث).',
                'اطلب نسخة JPG أخف؛ لا تُلغِ رفعه الكامل.'),
            self::row('#client:upload-chunk#', 'browser', 'يمنع المستخدم',
                'فشل جزء من رفع مجزّأ لدى المستخدم',
                'انقطاع شبكة أو رفض الخادم للجزء (حجم/اسم/ترتيب).',
                'راجع عمود الجزء (chunk) ورقم الرفعة؛ أعد الرفع الكامل.'),
            self::row('#client:window_error|client:promise_rejection#', 'browser', 'حرج',
                'خطأ JavaScript غير ملتقط في صفحة المستخدم',
                'كود مكسور أو مورد ناقص بعد نشر.',
                'اربط بتاريخ النشر و`at` في التفصيل؛ أرجع التغيير المشتبه.'),
            self::row('#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#', 'workers', 'حرج',
                'رفع المرفق إلى Google Drive فشل',
                'rclone غير موجود/متوقف، توكن منتهٍ، أو مهلة شبكة.',
                'تحقق من rclone والتوكن ثم أعد تشغيل الصفراء بالنطاق name:*.')
            ,
            self::row('#RCLONE_TIMEOUT#', 'workers', 'حرج',
                'انتهت مهلة رفع Drive',
                'ملف كبير أو صلة أبطأ من المهلة.',
                'راقب عدد المرات؛ مدّد المهلة قرارٌ منفصل.'),
            self::row('#QUEUE JOB FAILED#', 'workers', 'حرج',
                'وظيفة صفّ فشلت',
                'ملف مفقود، صلاحيات، أو استثناء في المُنفِّذ.',
                'اقرأ exception من failed_jobs ثم queue:retry بعد الإصلاح.'),
            self::row('#TEMP_UPLOAD_SWEEP_FAILED#', 'workers', 'تنبيه أعمال',
                'كنس مجلدات الرفع المؤقت فشل',
                'صلاحيات أو قرص؛ التنظيف غير حرج.',
                'اشرح للعمليات إن تراكم؛ الكنس مضمون بالشهرية.'),
            self::row('#PHP Deprecated#', 'server', 'ضجيج',
                'تحذير إصدار من مكتبة خارجية (vendor)',
                'لا يؤثر على المستخدم؛ يُطوى افتراضيًا.',
                'لا إجراء حتى ترقية المكتبة.'),
            self::row('#PHP Warning|PHP Fatal#', 'server', 'حرج',
                'تحذير/فتك PHP خارج Laravel',
                'قد يسقط الرد 5xx.',
                'اربط بالزمن مع تبويب البوابة.'),
        ];
    }

    /**
     * $haystack = نص اللوغ + رسالة المتصفح من السياق: سطور client: تحمل
     * عنوانًا ثابتًا ومعنى متغيّرًا، فلا تُصنَّف بالعنوان وحده.
     *
     * @return array{title:string,family:string,severity:string,cause:string,action:string,known:bool}
     */
    public static function describe(string $haystack, string $level, string $family): array
    {
        foreach (self::entries() as $entry) {
            if (preg_match($entry['pattern'], $haystack) === 1) {
                return $entry + ['known' => true];
            }
        }

        return [
            'title' => mb_substr(trim($haystack), 0, 120),
            'family' => $family,
            'severity' => in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) ? 'حرج' : 'تنبيه أعمال',
            'cause' => 'غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.',
            'action' => 'اقرأ سطر اللوغ الخام في التفصيل.',
            'known' => false,
        ];
    }

    private static function row(string $pattern, string $family, string $severity, string $title, string $cause, string $action): array
    {
        return compact('pattern', 'family', 'severity', 'title', 'cause', 'action');
    }
}
```

ملاحظة تنفيذ إلزامية: الأسطر المولّدة أعلاه تُكتب بحروفها العربية كما هي؛ **ممنوع** ترجمة العنوان إلى نص اللوغ الخام أو العكس — العنوان هو ما يراه الأدمن، والنص الخام يبقى في عمود `raw`.

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 15 مجموعة مزوّد + 4 اختبارات لهذا Task (الحزمة 31 اختبارًا / 45 نجيبًا / 253 توكيدًا، مقيس 2026-12-08)

- [ ] **Step 5: Commit (معلّقة)**

```bash
git add app/Support/PortalDiagnostics/ErrorCatalog.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "add arabic error catalog built from measured production log samples"
```

---

