<?php

namespace App\Support\PortalDiagnostics;

/**
 * توقيع الخطأ = نصه بعد إزالة ما يتغيّر بين حدوثين. الرمز مشتق لا مخزّن،
 * فيبقى نفسه عبر الأيام وإعادة تحميل الصفحة بلا جدول ولا ترحيل.
 */
final class ErrorSignature
{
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

        // ذيل JSON السياق — كاملاً كان أو مبتورًا بحسم `LogTailer` — لا يدخل التوقيع:
        // حقوله متغيّرة. الاشتراط بمفتاح مقتبس `{"` هو الفصل عن الأقواس الدلالية مثل
        // `{step}` أو `{tmp}`، وإلا ذاب سببان مختلفان في رمز واحد.
        if (preg_match('/(?:^|\s)\{\s*"/u', $text, $json, PREG_OFFSET_CAPTURE) === 1) {
            $text = rtrim(substr($text, 0, $json[0][1]));
        }
        // ذيل الاستثناءات: "(Connection: mysql, SQL: …)"
        $text = (string) preg_replace('/\(Connection:.*$/s', '…', $text);
        // مسارات الملفات (ويندوز ولينكس): لا يُشترط ذيلٌ بشرطة مائلة، وإلا بقي اسم الملف
        // بعد الوسادة — وهو اسم مرفق متغيّر.
        $text = (string) preg_replace('#[A-Za-z]:[\\\\/][^\s"\']+|/(?:var|usr|www|home|tmp|root|proc)/[^\s"\']+/#', '<path>', $text);
        // أسماء ملفات لا تحمل جذرًا معروفًا (مسار نسبي، أو اسم مرفق وحده في وسط الجملة).
        $text = (string) preg_replace('#[^\s"\']+\.(?:'.self::FILE_EXTENSIONS.')(?![a-z0-9])#i', '<path>', $text);
        // عناوين IP قبل الأرقام حتى لا تتقطّع
        $text = (string) preg_replace('#\b\d{1,3}(?:\.\d{1,3}){3}\b#', '<ip>', $text);
        // تواريخ وأزمنة مكتوبة داخل نص الرسالة (سطور cron والنسخ الاحتياطي): تسقط ككتلة،
        // لأن مقاطع مثل `12-07` أقصر من حدّ `<n>` فتنفصل الحادثة كل يوم.
        $text = (string) preg_replace('#\b\d{4}-\d{2}-\d{2}\b|\b\d{8}-\d{6}\b#', '<date>', $text);
        $text = (string) preg_replace('#\b\d{1,2}:\d{2}(?::\d{2})?\b#', '<time>', $text);
        // UUID بصيغة الشرطات: كل مقطع منه أقصر من حدّ `<hash>` فلا تلمسه قاعدة الرموز الطويلة
        $text = (string) preg_replace('#\b[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\b#i', '<hash>', $text);
        // الرموز العشوائية الطويلة (upload_uid، لواحق الأسماء): لا تُبتلع إلا علامة حملت رقمًا
        // وحرفًا معًا، حتى لا تُدمج كلمات حقيقية تتكوّن من حروف ستّ عشرية.
        $text = (string) preg_replace('#\b(?=[a-f0-9]*[0-9])(?=[a-f0-9]*[a-f])[a-f0-9]{8,}\b#i', '<hash>', $text);
        // أرقام الصفوف والهويات والأزمنة
        $text = (string) preg_replace('#\d{3,}#', '<n>', $text);

        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return mb_strtolower(mb_substr(trim($text), 0, 160));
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
