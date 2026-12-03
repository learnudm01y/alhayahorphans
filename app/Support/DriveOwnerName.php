<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اسم صاحب المرفق المقصود بنسخة Google Drive.
 *
 * صفحة التحديث تعرف الاسم وتمرّره مباشرة، أما التسجيل العام والموبايل وإعادة
 * التشغيل العالقة فلا تحمل سوى هوية المرفق (attachments.person_identity_number)،
 * فيُستخلَص الاسم منها. الجداول محروسة لأن مخطط الإنتاج يتأخر عن الهجرات، وأي
 * فشل هنا يجب أن يرجع null ولا يرفع استثناءً: الاسم رفاهية، الرفع ليس رفاهية.
 */
final class DriveOwnerName
{
    public static function resolve(?string $identityNumber): ?string
    {
        $identity = trim((string) preg_replace('/\s+/u', '', (string) $identityNumber));

        if ($identity === '' || $identity === '0') {
            return null;
        }

        foreach (self::sources() as [$table, $identityColumn, $nameColumns]) {
            if (!self::hasColumns($table, array_merge([$identityColumn], $nameColumns))) {
                continue;
            }

            try {
                $row = DB::table($table)
                    ->where($identityColumn, $identity)
                    ->first($nameColumns);
            } catch (\Throwable $exception) {
                continue;
            }

            if ($row === null) {
                continue;
            }

            $parts = [];

            foreach ($nameColumns as $column) {
                $part = trim((string) ($row->$column ?? ''));

                if ($part !== '') {
                    $parts[] = $part;
                }
            }

            if ($parts !== []) {
                return implode(' ', $parts);
            }
        }

        return null;
    }

    /**
     * الترتيب مقصود: دور محدد (مكفول/معيل/متوفى/فرد) قبل السجل العام في «data»،
     * لأن «data» يضم كل أسماء الملف وقد يتطابق مع هوية شخص بدور آخر.
     */
    private static function sources(): array
    {
        return [
            ['sponsorships', 'identity_number', ['orphan_name']],
            ['sponsorships', 'guardian_identity_number', ['guardian_name']],
            ['dead_people', 'father_id', ['father_first_name', 'father_second_name', 'father_third_name', 'father_last_name']],
            ['dead_people', 'mother_id', ['mother_first_name', 'mother_second_name', 'mother_third_name', 'mother_last_name']],
            ['additional_deceased', 'person_id', ['first_name', 'second_name', 'third_name', 'last_name']],
            ['re_people', 'person_id', ['first_name', 'second_name', 'third_name', 'last_name']],
            ['data', 'data_id_number', ['data_first_name', 'data_father_name', 'data_grand_father_name', 'data_family_name']],
        ];
    }

    private static function hasColumns(string $table, array $columns): bool
    {
        static $listings = [];

        if (!array_key_exists($table, $listings)) {
            try {
                $listings[$table] = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
            } catch (\Throwable $exception) {
                $listings[$table] = [];
            }
        }

        foreach ($columns as $column) {
            if (!in_array($column, $listings[$table], true)) {
                return false;
            }
        }

        return true;
    }
}
