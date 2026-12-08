<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اسم مجلد المكفول على Google Drive = الاسم الذي يراه الموظف في تطبيق الهاتف.
 *
 * التطبيق لا يعرض العمود حرفياً: نقطة المزامنة تبني الاسم من re_people ثم
 * dead_people ثم السجل المدني، ولا تكتب شيئاً من هذا في sponsorships.orphan_name
 * (SponsorshipSyncController:424-530). فلو اكتفينا بالعمود لكان لكل مكفول اسمان:
 * واحد على الشاشة وواحد على درايڤ. الترتيب هنا هو ترتيب الواجهة نفسها حرفياً.
 *
 * كل خطوة اختيارية: جدول ناقص أو اتصال سجل مدني غير مُعرَّف يرجع للخطوة
 * التالية بلا استثناء — الاسم رفاهية، المجلد ليس رفاهية.
 */
final class DriveOrphanName
{
    /** اسم المكفول حين لا يوجد اسم ولا هوية: مجلد معروف خير من مجلد فارغ. */
    public const FALLBACK_PERSON = 'بدون-اسم';

    /** اسم مجلد الجهة حين لا كافل مُلحَق ولا عمود جهة. */
    public const FALLBACK_ORG = 'غير محدد';

    /** سقف قطاع المسار، وهو نفسه سقف sanitizeDriveName في صفحة التحديث. */
    private const SEGMENT_LIMIT = 120;

    /**
     * قطاع مجلد المكفول الموحَّد: {الاسم}_{الهوية}.
     *
     * الهوية جزء من الاسم لأن الأسماء تتكرر (أخوة، أو اسم شائع)؛ وبمن دونها
     * يدمج درايڤ مجلدين لكفالتين مختلفتين أو يعيد إنشاء المجلد في كل مرة.
     * تُحذف الهوية إذا كانت غائبة أو «0» حتى لا يبقى ذيل بلا معنى.
     *
     * @param object|null $sponsorship صف كفالة (Eloquent أو stdClass من join)
     */
    public static function folderName($sponsorship): string
    {
        $identity = self::folder(self::identity($sponsorship));
        $name = self::folder(self::resolve($sponsorship));

        if ($name === '') {
            $name = self::FALLBACK_PERSON;
        }

        if ($identity === '' || $identity === '0') {
            return $name;
        }

        $suffix = '_' . $identity;
        $budget = max(1, self::SEGMENT_LIMIT - mb_strlen($suffix));

        return self::truncate($name, $budget) . $suffix;
    }

    /**
     * قطاع مجلد الجهة. المواقع تمرّر أشكلاً مختلفة للعلاقة نفسها: صفحة التحديث
     * نموذج وعلاقته محمّلة، والكنترولر المجزأ stdClass ناتج join، ودوران
     * الجدولة صف خام؛ فالترتيب يغطي الثلاثة ثم يسلّم بـ«غير محدد».
     *
     * relationLoaded عمداً: القراءة المباشرة لـ $sponsorship->sponsor تطلق
     * استعلاماً لكل مرفوع في الدوريات، والمجلد لا يستحق ذلك.
     *
     * @param object|null $sponsorship
     */
    public static function orgName($sponsorship): string
    {
        $candidates = [];

        if ($sponsorship instanceof Model && $sponsorship->relationLoaded('sponsor')) {
            $candidates[] = $sponsorship->getRelation('sponsor')?->sponsor_name;
        }

        $candidates[] = $sponsorship->sponsor_name ?? null;
        $candidates[] = $sponsorship->sponsoring_organization ?? null;

        foreach ($candidates as $candidate) {
            $org = self::folder((string) $candidate);

            if ($org !== '') {
                return $org;
            }
        }

        return self::FALLBACK_ORG;
    }
    /**
     * @param object|null $sponsorship صف كفالة (Eloquent أو stdClass)
     * @return string الاسم المنظّف، أو '' حين لا يوجد اسم ولا هوية
     */
    public static function resolve($sponsorship): string
    {
        $identity = self::identity($sponsorship);
        $personType = trim((string) ($sponsorship->person_type ?? ''));

        $candidates = [
            static fn (): ?string => $identity !== '' ? self::fromRePeople($identity, $personType) : null,
            static fn (): ?string => $identity !== '' ? self::fromDeadPeople($identity, $personType) : null,
            static fn (): ?string => $identity !== '' ? self::fromCivilRegistry($identity) : null,
            static fn (): ?string => self::text($sponsorship->orphan_name ?? null),
        ];

        foreach ($candidates as $candidate) {
            try {
                $name = self::folder((string) $candidate());
            } catch (\Throwable $exception) {
                $name = '';
            }

            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * اليتامى وأفراد الأسرة: re_people.person_id يحمل هوية المكفول.
     */
    private static function fromRePeople(string $identity, string $personType): ?string
    {
        if (!in_array($personType === '' ? 'orphan' : $personType, ['orphan', 'family_member'], true)) {
            return null;
        }

        if (!self::hasColumns('re_people', ['person_id', 'first_name', 'second_name', 'third_name', 'last_name'])) {
            return null;
        }

        $row = DB::table('re_people')->where('person_id', $identity)
            ->first(['first_name', 'second_name', 'third_name', 'last_name']);

        return $row && trim((string) $row->first_name) !== ''
            ? self::join($row->first_name, $row->second_name, $row->third_name, $row->last_name)
            : null;
    }

    /**
     * المكفول المتوفى (أب/أم): العمود المناسب للنوع، كما تفعل الواجهة.
     */
    private static function fromDeadPeople(string $identity, string $personType): ?string
    {
        if (!in_array($personType, ['deceased_father', 'deceased_mother'], true)) {
            return null;
        }

        $prefix = $personType === 'deceased_mother' ? 'mother' : 'father';
        $columns = [$prefix . '_first_name', $prefix . '_second_name', $prefix . '_third_name', $prefix . '_last_name'];

        if (!self::hasColumns('dead_people', array_merge([$prefix . '_id'], $columns))) {
            return null;
        }

        $row = DB::table('dead_people')->where($prefix . '_id', $identity)->first($columns);
        $firstColumn = $columns[0];

        if (!$row || trim((string) $row->$firstColumn) === '') {
            return null;
        }

        $parts = array_map(static fn (string $column): ?string => $row->$column ?? null, $columns);

        return self::join(...$parts);
    }

    /**
     * السجل المدني: مصدر الاسم حين لا يوجد صف محلي. الاتصال غير مُعدّ في كل
     * البيئات، فلا يجوز أن يكلّف الرفع استثناءً.
     */
    private static function fromCivilRegistry(string $identity): ?string
    {
        if (!config('database.connections.civilregistry')) {
            return null;
        }

        $row = DB::connection('civilregistry')->table('persons')
            ->where('CI_ID_NUM', $identity)
            ->first(['CI_FIRST_ARB', 'CI_FATHER_ARB', 'CI_GRAND_FATHER_ARB', 'CI_FAMILY_ARB']);

        return $row ? self::join($row->CI_FIRST_ARB, $row->CI_FATHER_ARB, $row->CI_GRAND_FATHER_ARB, $row->CI_FAMILY_ARB) : null;
    }

    private static function identity($sponsorship): string
    {
        return (string) preg_replace('/\s+/u', '', trim((string) ($sponsorship->identity_number ?? '')));
    }

    private static function join(?string ...$parts): string
    {
        $kept = [];

        foreach ($parts as $part) {
            $part = self::text($part);

            if ($part !== null) {
                $kept[] = $part;
            }
        }

        return implode(' ', $kept);
    }

    private static function text(?string $value): ?string
    {
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $collapsed !== '' ? $collapsed : null;
    }

    /**
     * قواعد أسماء المجلدات نفسها في صفحة التحديث (sanitizeDriveName): المحرّمات
     * إلى «-»، بلا نقاط أو شرطات طرفية، وسقف ١٢٠ حرفاً.
     */
    private static function folder(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $name = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $name);
        $name = trim($name, " .\t\n\r\0\x0B-");

        return $name !== '' ? (string) mb_substr($name, 0, self::SEGMENT_LIMIT) : '';
    }

    /**
     * قصّ الاسم مع بقاء ذيل الهوية كاملاً، ثم إعادة المنظّف حتى لا ينتهي
     * القطاع بشرطة أو نقطة نتجت من القصّ.
     */
    private static function truncate(string $name, int $budget): string
    {
        if (mb_strlen($name) <= $budget) {
            return $name;
        }

        return self::folder((string) mb_substr($name, 0, $budget)) ?: self::FALLBACK_PERSON;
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
