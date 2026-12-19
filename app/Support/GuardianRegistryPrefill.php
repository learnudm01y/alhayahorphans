<?php

namespace App\Support;

/**
 * الحقول التي يسمح بنقلها من رابط التوجيه إلى نموذجي السجل المدني. القائمة بيضاء مقصودة:
 * أرقام المدن والحالات الاجتماعية في التطبيق لا تطابق قائمتي النموذج، فتمريرها يكتب خطأً صامتًا.
 */
class GuardianRegistryPrefill
{
    public const FIELDS = [
        'CI_ID_NUM',
        'CI_FIRST_ARB',
        'CI_FATHER_ARB',
        'CI_GRAND_FATHER_ARB',
        'CI_FAMILY_ARB',
        'CI_BIRTH_DT',
        'CI_SEX_CD',
        'CI_PERSONAL_CD',
    ];

    /**
     * الحالة الاجتماعية تُنقل بالتسمية لا بالرقم: ترقيم جدول التطبيق يخالف ترقيم النموذج
     * (1 أرمل هناك مقابل 1 أعزب هنا)، ولا مقابل لغير معرف ومتروك ومتعدد الزوجات.
     */
    private const MARITAL_CODES = [
        'ارمل' => 4,
        'متزوج' => 2,
        'مطلق' => 3,
        'اعزب' => 1,
    ];

    public static function maritalCode($label): ?int
    {
        $normalized = self::normalizeArabic($label);

        return self::MARITAL_CODES[$normalized] ?? null;
    }

    private static function normalizeArabic($value): string
    {
        $value = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', (string) $value);
        $value = strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ء' => '']);
        $value = (string) preg_replace('/\s+/u', '', $value);

        return mb_strtolower(trim($value));
    }

    /** @return array<string, string> قيم نصّية فقط، بلا مفاتيح فارغة */
    public static function fromRequest(): array
    {
        $query = request()->query();
        $values = [];

        foreach (self::FIELDS as $field) {
            if (!isset($query[$field]) || !is_scalar($query[$field])) {
                continue;
            }

            $value = trim((string) $query[$field]);
            if ($value !== '') {
                $values[$field] = $value;
            }
        }

        return $values;
    }
}
