<?php

namespace App\Support;

use App\Models\AdditionalDeceased;
use App\Models\Data;
use App\Models\DeadPepole;
use App\Models\RePeople;
use Illuminate\Support\Facades\Schema;

/**
 * قرار واحد لحذف المرفقات: هل ما زالت هوية الشخص تلعب دوراً في ملف — في ملفه نفسه أو في
 * ملف آخر؟ تُستعمل هذه الوحدة في حذف فرد الأسرة وفي حذف الملف الكامل معاً، فلا يتفرّع
 * منطق الحفظ إلى مصدرين مختلفين. الكفالات والسجل المدني خارج الحساب عمداً.
 */
class PersonReferenceGuard
{
    public const ROLE_BREADWINNER_SAME_FILE = 'breadwinner_same_file';

    public const ROLE_DECEASED_PARENT_SAME_FILE = 'deceased_parent_same_file';

    public const ROLE_ADDITIONAL_DECEASED_SAME_FILE = 'additional_deceased_same_file';

    public const ROLE_MEMBER_SAME_FILE_DUPLICATE = 'member_same_file_duplicate';

    public const ROLE_BREADWINNER_OTHER_FILE = 'breadwinner_other_file';

    public const ROLE_MEMBER_OTHER_FILE = 'member_other_file';

    public const ROLE_DECEASED_PARENT_OTHER_FILE = 'deceased_parent_other_file';

    public const ROLE_ADDITIONAL_DECEASED_OTHER_FILE = 'additional_deceased_other_file';

    /**
     * @return list<array{role:string,file:string,reason:string}> أسباب تجعل المرفقات محفوظة
     */
    public static function protectReasons(
        string $identity,
        ?string $fileIdNumber,
        bool $sameFileRoles = true,
        ?int $ignoreMemberRowId = null
    ): array {
        $identity = self::digits($identity);
        if ($identity === '' || $identity === '0') {
            return [];
        }

        $currentFile = self::fileLabel((string) $fileIdNumber);
        $reasons = [];

        if ($sameFileRoles && $currentFile !== '') {
            $ownGuardian = Data::where('file_id_number', $fileIdNumber)->first(['data_id_number']);
            if ($ownGuardian && self::digits($ownGuardian->data_id_number) === $identity) {
                $reasons[] = self::reason(self::ROLE_BREADWINNER_SAME_FILE, '', 'معيل هذا الملف');
            }

            if (DeadPepole::where('re_file_id', $fileIdNumber)
                ->where(fn ($query) => $query->where('father_id', $identity)->orWhere('mother_id', $identity))
                ->exists()) {
                $reasons[] = self::reason(self::ROLE_DECEASED_PARENT_SAME_FILE, '', 'متوفى هذا الملف (أب/أم)');
            }

            if (self::additionalDeceasedAvailable()
                && AdditionalDeceased::where('re_file_id', $fileIdNumber)->where('person_id', $identity)->exists()) {
                $reasons[] = self::reason(self::ROLE_ADDITIONAL_DECEASED_SAME_FILE, '', 'متوفى إضافي في هذا الملف');
            }
        }

        foreach (Data::where('data_id_number', $identity)->pluck('file_id_number') as $other) {
            if (self::fileLabel((string) $other) !== '' && self::fileLabel((string) $other) !== $currentFile) {
                $reasons[] = self::reason(self::ROLE_BREADWINNER_OTHER_FILE, self::fileLabel((string) $other),
                    'معيل في الملف '.self::fileLabel((string) $other));
                break;
            }
        }

        $otherMemberships = RePeople::where('person_id', $identity)
            ->when($ignoreMemberRowId, fn ($query) => $query->whereKeyNot($ignoreMemberRowId))
            ->get(['id', 'registration_id']);

        if ($sameFileRoles && $currentFile !== ''
            && $otherMemberships->contains(fn ($row) => self::fileLabel((string) $row->registration_id) === $currentFile)) {
            $reasons[] = self::reason(self::ROLE_MEMBER_SAME_FILE_DUPLICATE, $currentFile,
                'لا يزال فرداً مسجّلاً في هذا الملف');
        }

        foreach ($otherMemberships as $row) {
            $label = self::fileLabel((string) $row->registration_id);
            if ($label !== '' && $label !== $currentFile) {
                $reasons[] = self::reason(self::ROLE_MEMBER_OTHER_FILE, $label, 'فرد في الملف '.$label);
                break;
            }
        }

        $deceasedRows = DeadPepole::where(fn ($query) => $query
            ->where('father_id', $identity)->orWhere('mother_id', $identity))->get(['re_file_id']);
        foreach ($deceasedRows as $row) {
            $label = self::fileLabel((string) $row->re_file_id);
            if ($label !== '' && $label !== $currentFile) {
                $reasons[] = self::reason(self::ROLE_DECEASED_PARENT_OTHER_FILE, $label, 'متوفى (أب/أم) في الملف '.$label);
                break;
            }
        }

        if (self::additionalDeceasedAvailable()) {
            foreach (AdditionalDeceased::where('person_id', $identity)->get(['re_file_id']) as $row) {
                $label = self::fileLabel((string) $row->re_file_id);
                if ($label !== '' && $label !== $currentFile) {
                    $reasons[] = self::reason(self::ROLE_ADDITIONAL_DECEASED_OTHER_FILE, $label, 'متوفى إضافي في الملف '.$label);
                    break;
                }
            }
        }

        return $reasons;
    }

    /**
     * كل المسارات التي قد يوجد عليها الملف الفيزيائي لصف مرفق، بنفس ترتيب المحاولة القديم.
     *
     * @param  list<string>  $extraFolders  مجلدات إضافية (رقم الملف عند حذف الملف الكامل)
     * @return list<string>
     */
    public static function candidatePaths(object $attachment, array $extraFolders = []): array
    {
        $name = trim((string) $attachment->stored_file_name);
        $paths = [];

        foreach ($extraFolders as $folder) {
            if ($folder !== '' && $name !== '') {
                $paths[] = self::normalizePath($folder).'/'.$name;
            }
        }

        $paths[] = self::normalizePath($attachment->file_path ?? '');
        $identity = self::digits($attachment->person_identity_number ?? '');
        if ($identity !== '' && $name !== '') {
            $paths[] = 'uploads/'.$identity.'/'.$name;
        }

        return collect($paths)->map(fn ($path) => self::normalizePath($path))->filter()->unique()->values()->all();
    }

    /**
     * المسارات التي يجب إبقاؤها لأن صفاً آخر باقياً يشير إليها.
     *
     * @param  list<int>  $dropAttachmentIds
     * @param  list<string>  $candidatePaths
     * @return list<string>
     */
    public static function keptPaths(array $dropAttachmentIds, array $candidatePaths): array
    {
        $candidates = collect($candidatePaths)->map(fn ($path) => self::normalizePath($path))->filter()->unique()->values()->all();
        if ($candidates === []) {
            return [];
        }

        $names = [];
        $lookups = [];
        foreach ($candidates as $path) {
            // العمود قد يخزّن المسار ببادئة storage/ أو بشرطة مائلة، والمقارنة تتم بعد التطبيع
            $lookups[] = $path;
            $lookups[] = 'storage/'.$path;
            $lookups[] = '/'.$path;
            $base = basename($path);
            if ($base !== '') {
                $names[] = $base;
            }
        }

        $remaining = \App\Models\Attachment::whereNotIn('id', $dropAttachmentIds ?: [0])
            ->where(function ($query) use ($lookups, $names) {
                $query->whereIn('file_path', array_values(array_unique($lookups)));
                if ($names !== []) {
                    $query->orWhereIn('stored_file_name', array_values(array_unique($names)));
                }
            })
            ->get(['file_path', 'stored_file_name', 'person_identity_number']);

        $referenced = [];
        foreach ($remaining as $row) {
            foreach (self::candidatePaths($row) as $path) {
                $referenced[$path] = true;
            }
        }

        return array_values(array_filter($candidates, fn ($path) => isset($referenced[$path])));
    }

    public static function reasonSummary(array $reasons): string
    {
        return implode('، ', array_values(array_unique(array_column($reasons, 'reason'))));
    }

    public static function referencedFiles(array $reasons): array
    {
        return array_values(array_unique(array_filter(array_column($reasons, 'file'))));
    }

    private static function reason(string $role, string $file, string $reason): array
    {
        return ['role' => $role, 'file' => $file, 'reason' => $reason];
    }

    private static function additionalDeceasedAvailable(): bool
    {
        return Schema::hasTable('additional_deceased');
    }

    public static function normalizePath($path): string
    {
        $path = str_replace('\\', '/', trim((string) $path));
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return trim($path, '/');
    }

    private static function digits($value): string
    {
        return (string) preg_replace('/\D+/', '', (string) $value);
    }

    public static function fileLabel($value): string
    {
        $digits = self::digits($value);

        return $digits === '' ? '' : str_pad($digits, 6, '0', STR_PAD_LEFT);
    }
}
