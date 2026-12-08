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
            self::row('#MISSING_REQUIRED_ATTACHMENTS#u', 'portal', 'يمنع المستخدم',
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
            self::row('#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED(?!_)#u', 'portal', 'يمنع المستخدم',
                'وصل طلب تحديث بلا أي حقل',
                'نموذج أُرسل قبل تحميل الحقول أو جلسة سقطت.',
                'اطلب إعادة تحميل الصفحة ثم الإرسال.'),
            self::row('#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE#u', 'portal', 'ضجيج',
                'طلب تحديث بلا حقول لأن الكفيل لا يدير أي حقل',
                'الجمعية لا تدير أي حقل لهذا الكفيل؛ المسار يكمل بنجاح.',
                'لا إجراء — يُطوى افتراضيًا.'),
            self::row('#NO APPROVED BANK ACCOUNT FOUND#u', 'portal', 'تنبيه أعمال',
                'لا حساب بنكي معتمد لهذا المكفول',
                'لم يُدخل الحساب أو لم يُعتمد بعد.',
                'متابعة إدارية من قسم الكفالات، لا إجراء تقني.'),
            self::row('#AUTO_LOGIN_FAILED#u', 'portal', 'يمنع المستخدم',
                'فشل الدخول التلقائي من رابط التحديث',
                'توكن/رابط منتهٍ أو هوية غير مطابقة لأي كفالة.',
                'اطلب من المستخدم رابطًا جديدًا من الواتساب.'),
            self::row('#SPONSORSHIP[ _]NOT[ _]FOUND#u', 'portal', 'يمنع المستخدم',
                'لا كفالة مقابلة لرقم الهوية عند فتح الصفحة',
                'هوية خاطئة أو كفالة محذوفة/مدموجة.',
                'ابحث بالهوية في إدارة الكفالات قبل أي إجراء.'),
            self::row('#client:cropper-callback-error.*__cancel__#u', 'browser', 'ضجيج',
                'المستخدم ألغى أداة القصّ',
                'إلغاء مقصود من المستخدم، لا عطل في النظام.',
                'لا إجراء؛ يظهر فقط مع مفتش «الضجيج».'),
            self::row('#client:cropper-callback-error#u', 'browser', 'يمنع المستخدم',
                'أداة القصّ فشلت على جهاز المستخدم',
                'قراءة صورة فشل، ذاكرة جهاز، أو صيغة لا يدعمها المتصفح.',
                'انصح بإرسال الصورة بلا قصّ؛ راجع الاسم والحجم في التفصيل.'),
            self::row('#client:image-processing-(error|timeout)#u', 'browser', 'يمنع المستخدم',
                'معالجة الصورة في المتصفح فشلت أو انتهت مهلتها',
                'ملف كبير/HEIC/AVIF أو جهاز بطيء (مهلة 300 ث).',
                'اطلب نسخة JPG أخف؛ لا تُلغِ رفعه الكامل.'),
            self::row('#client:upload-chunk#u', 'browser', 'يمنع المستخدم',
                'فشل جزء من رفع مجزّأ لدى المستخدم',
                'انقطاع شبكة أو رفض الخادم للجزء (حجم/اسم/ترتيب).',
                'راجع عمود الجزء (chunk) ورقم الرفعة؛ أعد الرفع الكامل.'),
            self::row('#client:window_error|client:promise_rejection#u', 'browser', 'حرج',
                'خطأ JavaScript غير ملتقط في صفحة المستخدم',
                'كود مكسور أو مورد ناقص بعد نشر.',
                'اربط بتاريخ النشر و`at` في التفصيل؛ أرجع التغيير المشتبه.'),
            self::row('#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#u', 'workers', 'حرج',
                'رفع المرفق إلى Google Drive فشل',
                'rclone غير موجود/متوقف، توكن منتهٍ، أو مهلة شبكة.',
                'تحقق من rclone والتوكن ثم أعد تشغيل الصفراء بالنطاق name:*.')
            ,
            self::row('#RCLONE_TIMEOUT#u', 'workers', 'حرج',
                'انتهت مهلة رفع Drive',
                'ملف كبير أو صلة أبطأ من المهلة.',
                'راقب عدد المرات؛ مدّد المهلة قرارٌ منفصل.'),
            self::row('#MaxAttemptsExceededException|has been attempted too many times#u', 'workers', 'حرج',
                'وظيفة صفّ تجاوزت حدّ المحاولات أو الزمن',
                'استثناء في المُنفِّذ، أو تجاوز حدّ المحاولات/الزمن قبل الإكمال.',
                'اقرأ exception من failed_jobs ثم queue:retry بعد الإصلاح.'),
            self::row('#TEMP_UPLOAD_SWEEP_FAILED#u', 'workers', 'تنبيه أعمال',
                'كنس مجلدات الرفع المؤقت فشل',
                'صلاحيات أو قرص؛ التنظيف غير حرج.',
                'اشرح للعمليات إن تراكم؛ الكنس مضمون بالشهرية.'),
            self::row('#PHP Deprecated#u', 'server', 'ضجيج',
                'تحذير إصدار من مكتبة خارجية (vendor)',
                'لا يؤثر على المستخدم؛ يُطوى افتراضيًا.',
                'لا إجراء حتى ترقية المكتبة.'),
            self::row('#PHP Warning|PHP Fatal#u', 'server', 'حرج',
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
            'severity' => in_array(strtoupper($level), ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) ? 'حرج' : 'تنبيه أعمال',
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
