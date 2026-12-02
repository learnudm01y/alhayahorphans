<?php

namespace App\Support;

/**
 * الصيغة الموحّدة لأسماء مرفقات جوجل درايف:
 * {اسم صاحب الملف}_{رقم الملف}_{رقم الهوية}_{وصف الوثيقة}_{YYYYMMDD-HHMMSS}_{8 عشوائي}[.ext]
 * المكوّنات الفارغة تُحذف، والوقت والهاش لا يُمسّان أبداً: عند ضيق المساحة
 * يُقتطع اسم صاحب الملف ثم اسمه الكامل يُبقي على الحد الأدنى المقروء.
 */
final class DriveAttachmentName
{
    private const MAX_TOTAL_BYTES = 180;
    private const OWNER_MIN_BYTES = 24;

    public static function make(
        ?string $ownerName,
        ?string $fileNumber,
        ?string $identityNumber,
        ?string $typeLabel,
        string $extension = ''
    ): string {
        $stamp = date('Ymd-His');
        $tail = '_' . $stamp . '_' . bin2hex(random_bytes(4));

        $owner = self::token($ownerName, 60) ?: 'بدون-اسم';
        $type = self::token($typeLabel, 40) ?: 'وثيقة';
        $number = self::token($fileNumber, 12);
        $identity = self::token($identityNumber, 20);

        // نصيب الاسم = السقف الكلي - الذيل - بقية المكوّنات، بحدّ أدنى مقروء.
        $reserved = strlen($type) + strlen($tail) + 3
            + ($number === null ? 0 : strlen($number) + 1)
            + ($identity === null ? 0 : strlen($identity) + 1);
        $owner = mb_strcut($owner, 0, max(self::OWNER_MIN_BYTES, self::MAX_TOTAL_BYTES - $reserved), 'UTF-8');
        $owner = rtrim($owner, ' .-_');

        $name = implode('_', array_values(array_filter(
            [$owner, $number, $identity, $type],
            static function (?string $part): bool {
                return $part !== null && $part !== '';
            },
        ))) . $tail;

        $extension = strtolower(trim((string) self::token($extension, 10), '.'));

        return $extension === '' ? $name : $name . '.' . $extension;
    }

    private static function token(?string $value, int $maxBytes): ?string
    {
        $value = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F\x7F]+/u', '-', (string) $value);
        $value = preg_replace('/\s+/u', ' ', (string) $value);
        $value = trim((string) $value, " .-_");
        if ($value === '') {
            return null;
        }

        return rtrim(mb_strcut($value, 0, $maxBytes, 'UTF-8'), ' .-_');
    }
}
