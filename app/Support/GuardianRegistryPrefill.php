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
    ];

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
