<?php



/**
 * توقيع الخطأ = نصه بعد إزالة ما يتغيّر بين حدوثين. الرمز مشتق لا مخزّن،
 * فيبقى نفسه عبر الأيام وإعادة تحميل الصفحة بلا جدول ولا ترحيل.
 */
final class Rc3Trace
{
    public static array $adjNoSpace = [];
    public static array $adjSpaced = [];
    public static array $samples = [];

    /** وسوم تشغيلية لا تميّز الخطأ، فتُزال لأن دلالتها ثباتٌ لا تمييز. */
    private const MARKERS = ['⛔', '💥', '⚠️', '⚠', '🚫', '❌', '✅', '🔐', '🆕', '🚨', 'ℹ️', 'ℹ', '📎'];

    /**
     * ممتدات يعرف الحارس بها اسم ملف لا كلامًا: رسائل الاستثناء تحمل اسم المرفق الخام
     * بصيغة `{fileNo}_{Ymd-His}_{8hex}.jpg`، وهو يتغيّر في كل رفع فينفصل الرمز حدثًا حدثًا.
     */
    private const FILE_EXTENSIONS = 'php|module|inc|js|mjs|json|lock|log|html|xml|ya?ml|csv|txt|md|'
        .'jpe?g|png|gif|webp|svg|pdf|zip|tar|gz|7z|rar';

    public static function normalize(string $message): string
    {
        $text = trim(str_replace(self::MARKERS, '', $message));

        // سياق JSON كامل داخل الجملة يُطوى وحده، لا كل ما بعده: لو كان بعد الذيل نصٌّ دلالي
        // («حاول المستخدم لاحقًا» مقابل «انتهت حصة المستفيد») لذاب السببان في رمز واحد.
        $text = (string) preg_replace('/\{\s*"[^{}]*\}/u', ' ', $text);
        // أما الذيل المبتور بحسم `LogTailer` (يسقط القوس الأخير) فيُقطع من فتحته: الابتدار
        // بمفتاح مقتبس `{"` هو الفصل عن الأقواس الدلالية مثل `{step}` و`{tmp}`.
        if (preg_match('/(?:^|\s)\{\s*"/u', $text, $json, PREG_OFFSET_CAPTURE) === 1) {
            $text = rtrim(substr($text, 0, $json[0][1]));
        }
        // ذيل الاستثناءات: "(Connection: mysql, SQL: …)"
        $text = (string) preg_replace('/\(Connection:.*$/s', '…', $text);
        // مسارات الملفات: جذر ويندوز (لا يطابق `p://` لأن بعده شرطةً واحدة لا شرطةين)، وجذر
        // لينكس يُطوى دليلًا فقط فيبقى اسم الملف ميزانًا إن كان ثابتًا.
        $text = (string) preg_replace('#[a-z]:[\\\\/](?!\\\\/|/)[^\s"\']+|/(?:var|usr|www|home|tmp|root|proc)/[^\s"\']+/#i', '<path>', $text);
        // أسماء الملفات: تُطوى إن كانت مسارًا أو حملت رقمًا (اسم مرفق متغيّر)، وتُترك إن كان
        // اسمًا ثابتًا بلا رقم — فـ`dashboard.blade.php` و`payment.blade.php` علتان مختلفتان.
        $text = (string) preg_replace_callback(
            '#[^\s"\']+\.(?:'.self::FILE_EXTENSIONS.')(?![a-z0-9])#i',
            static function (array $match): string {
                $volatile = strpbrk($match[0], '/\\') !== false || preg_match('#\d#', $match[0]) === 1;

                return $volatile ? '<path>' : $match[0];
            },
            $text
        );
        // عناوين IP قبل الأرقام حتى لا تتقطّع
        $text = (string) preg_replace('#\b\d{1,3}(?:\.\d{1,3}){3}\b#', '<ip>', $text);
        // تواريخ داخل نص الرسالة (سطور cron والنسخ الاحتياطي)، وISO-8601 كاملة أولًا:
        // حدّ `\b` لا ينطبق قبل `T` الحرفية، فبلا هذه الوسادة تنفصل الحادثة كل ثانية.
        $text = (string) preg_replace('#\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?#', '<date>', $text);
        $text = (string) preg_replace('#(?<!\d)\d{4}-\d{2}-\d{2}(?!\d)|(?<!\d)\d{8}-\d{6}(?!\d)#', '<date>', $text);
        $text = (string) preg_replace('#(?<![\d:])\d{1,2}:\d{2}(?::\d{2})?(?![\d:])#', '<time>', $text);
        // UUID بصيغة الشرطات: كل مقطع منه أقصر من حدّ `<hash>` فلا تلمسه قاعدة الرموز الطويلة
        $text = (string) preg_replace('#\b[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\b#i', '<hash>', $text);
        // الرموز العشوائية الطويلة (upload_uid، لواحق الأسماء): لا تُبتلع إلا علامة حملت رقمًا
        // وحرفًا معًا، حتى لا تُدمج كلمات حقيقية تتكوّن من حروف ستّ عشرية.
        $text = (string) preg_replace('#\b(?=[a-f0-9]*[0-9])(?=[a-f0-9]*[a-f])[a-f0-9]{8,}\b#i', '<hash>', $text);
        // أرقام الصفوف والهويات والأزمنة
        $text = (string) preg_replace('#\d{3,}#', '<n>', $text);

        // وسائد متجاورة من قاعدة تلو أخرى (`<path><path>`): تُدمج كي لا يتغيّر الرمز بتتابعها.
        foreach (['path', 'ip', 'date', 'time', 'hash', 'n'] as $__t) {
            if (strpos($text, '<'.$__t.'><'.$__t.'>') !== false) self::$adjNoSpace[$__t] = (self::$adjNoSpace[$__t] ?? 0) + 1;
            if (preg_match('#<'.$__t.'>(?: +<'.$__t.'>)+#i', $text)) self::$adjSpaced[$__t] = (self::$adjSpaced[$__t] ?? 0) + 1;
            if (strpos($text, '<'.$__t.'><'.$__t.'>') !== false || preg_match('#<'.$__t.'>(?: +<'.$__t.'>)+#i', $text)) self::$samples[] = $text;
        }
        $text = (string) preg_replace('#<(path|ip|date|time|hash|n)>+(?: +<\1>)*#i', '<$1>', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        // Trim بعد القصّ: مخرَج القصّ عند السقف قد ينتهي بمسافة، وإعادة تمريره لو иначе
        // لقصّ حرفًا وغيّر الرمز — التوقيع يجب أن يكون نقطة تثبيت.
        return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));
    }

    /**
     * آخر أربع خانات من `crc32`. التوسيع إلزامي: عندما يكون المجموع أصغر من 0x1000
     * يعيد `dechex` ثلاث خانات أو أقل، فيكسر حدّ الصيغة الذي تعرض به الصفحة الرمز.
     */
    public static function code(string $normalized): string
    {
        $hex = str_pad(dechex(crc32($normalized)), 4, '0', STR_PAD_LEFT);

        return 'E-'.strtoupper(substr($hex, -4));
    }
}
