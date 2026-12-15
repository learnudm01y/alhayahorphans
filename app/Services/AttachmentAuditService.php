<?php

namespace App\Services;

use App\Models\Attachment;
use App\Support\DeceasedExportStyles;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

class AttachmentAuditService
{
    /**
     * جلب أسماء الأشخاص من جداول الموقع (بدون السجل المدني)
     */
    private function lookupNamesByIdentities(array $identities): array
    {
        if (empty($identities)) return [];

        $cleanIds = array_filter(array_map('trim', $identities), fn($id) => $id !== '');
        if (empty($cleanIds)) return [];

        $names = [];

        $breadwinners = DB::table('data')
            ->whereIn('data_id_number', $cleanIds)
            ->select('data_id_number', DB::raw("CONCAT(data_first_name, ' ', data_father_name, ' ', data_grand_father_name, ' ', data_family_name) as full_name"))
            ->get();
        foreach ($breadwinners as $b) {
            $names[(string) $b->data_id_number] = trim($b->full_name);
        }

        $familyMembers = DB::table('re_people')
            ->whereIn('person_id', $cleanIds)
            ->select('person_id', DB::raw("CONCAT(first_name, ' ', second_name, ' ', third_name, ' ', last_name) as full_name"))
            ->get();
        foreach ($familyMembers as $f) {
            $names[(string) $f->person_id] = trim($f->full_name);
        }

        $deceasedFathers = DB::table('dead_people')
            ->whereIn('father_id', $cleanIds)
            ->select('father_id', DB::raw("CONCAT(father_first_name, ' ', father_second_name, ' ', father_third_name, ' ', father_last_name) as full_name"))
            ->get();
        foreach ($deceasedFathers as $df) {
            $names[(string) $df->father_id] = trim($df->full_name);
        }

        $deceasedMothers = DB::table('dead_people')
            ->whereIn('mother_id', $cleanIds)
            ->select('mother_id', DB::raw("CONCAT(mother_first_name, ' ', mother_second_name, ' ', mother_third_name, ' ', mother_last_name) as full_name"))
            ->get();
        foreach ($deceasedMothers as $dm) {
            $names[(string) $dm->mother_id] = trim($dm->full_name);
        }

        $additionalDeceased = DB::table('additional_deceased')
            ->whereIn('person_id', $cleanIds)
            ->select('person_id', DB::raw("CONCAT(first_name, ' ', second_name, ' ', third_name, ' ', last_name) as full_name"))
            ->get();
        foreach ($additionalDeceased as $ad) {
            $names[(string) $ad->person_id] = trim($ad->full_name);
        }

        return $names;
    }

    /**
     * فحص المكررات حسب رقم الهوية + نوع الوثيقة
     */
    public function findDuplicates(): array
    {
        $duplicates = DB::table('attachments')
            ->select('person_identity_number', 'file_type', DB::raw('COUNT(*) as count'), DB::raw('MIN(id) as keep_id'), DB::raw('MAX(id) as max_id'))
            ->whereNotNull('person_identity_number')
            ->where('person_identity_number', '!=', '')
            ->whereNotNull('file_type')
            ->where('file_type', '!=', '')
            ->groupBy('person_identity_number', 'file_type')
            ->having('count', '>', 1)
            ->orderByDesc('count')
            ->get();

        $results = [];

        foreach ($duplicates as $dup) {
            $records = DB::table('attachments')
                ->where('person_identity_number', $dup->person_identity_number)
                ->where('file_type', $dup->file_type)
                ->orderBy('id', 'asc')
                ->get()
                ->map(function ($record) {
                    return [
                        'id' => $record->id,
                        'stored_file_name' => $record->stored_file_name,
                        'file_path' => $record->file_path,
                        'file_size' => $record->file_size,
                        'file_type' => $record->file_type,
                        'created_at' => $record->created_at,
                    ];
                });

            $results[] = [
                'person_identity_number' => $dup->person_identity_number,
                'file_type' => $dup->file_type,
                'count' => (int) $dup->count,
                'keep_id' => (int) $dup->keep_id,
                'records' => $records->toArray(),
            ];
        }

        $totalDuplicates = collect($results)->sum('count');
        $totalToDelete = $totalDuplicates - count($results);

        // جلب الأسماء
        $allIds = array_column($results, 'person_identity_number');
        $names = $this->lookupNamesByIdentities($allIds);
        foreach ($results as &$item) {
            $item['full_name'] = $names[$item['person_identity_number']] ?? null;
        }
        unset($item);

        // جلب طبيعة كل نوع وثيقة (file_type → document/image) لتصفية المجموعات
        // ملاحظة: attachments.file_type يخزّن document_types.id، ونطابق طبيعته (document = وثيقة)
        $fileTypeIds = array_values(array_unique(array_map(
            fn ($r) => $r['file_type'],
            $results
        )));
        $fileTypeNatures = [];
        if (!empty($fileTypeIds)) {
            $fileTypeNatures = DB::table('document_types')
                ->whereIn('id', $fileTypeIds)
                ->pluck('file_type', 'id')
                ->toArray();
        }
        foreach ($results as &$item) {
            $item['file_type_nature'] = $fileTypeNatures[$item['file_type']] ?? null;
        }
        unset($item);

        return [
            'total_groups' => count($results),
            'total_duplicates' => $totalDuplicates,
            'total_to_delete' => $totalToDelete,
            'groups' => $results,
        ];
    }

    /**
     * فحص الأفراد المكررين في جدول re_people
     * التجميع على رقم الهوية person_id فقط، ويعرض جميع الملفات التي يظهر فيها هذا الهوية
     * فحص للقراءة فقط: يعرض المجموعات والصفوف دون أي تعديل
     */
    public function findDuplicatePersons(): array
    {
        $duplicates = DB::table('re_people')
            ->select(
                'person_id',
                DB::raw('COUNT(*) as count'),
                DB::raw('MIN(id) as keep_id')
            )
            ->whereNotNull('person_id')
            ->where('person_id', '!=', '')
            ->groupBy('person_id')
            ->having('count', '>', 1)
            ->orderByDesc('count')
            ->get();

        $results = [];
        $allFiles = [];

        foreach ($duplicates as $dup) {
            $rows = DB::table('re_people')
                ->where('person_id', $dup->person_id)
                ->orderBy('id', 'asc')
                ->get();

            $records = [];
            $files = [];

            foreach ($rows as $record) {
                $records[] = [
                    'id' => (int) $record->id,
                    'registration_id' => (string) $record->registration_id,
                    'full_name' => trim(implode(' ', array_filter([
                        $record->first_name,
                        $record->second_name,
                        $record->third_name,
                        $record->last_name,
                    ]))),
                    'person_birth_date' => $record->person_birth_date,
                    'person_gender' => $record->person_gender,
                    'person_health_status' => $record->person_health_status,
                    'sponsorship_status' => $record->sponsorship_status,
                    'person_note' => $record->person_note,
                    'created_at' => $record->created_at,
                    'updated_at' => $record->updated_at,
                ];

                $fileNumber = (string) $record->registration_id;

                if (!isset($files[$fileNumber])) {
                    $files[$fileNumber] = [
                        'registration_id' => $fileNumber,
                        'count' => 0,
                        'row_ids' => [],
                    ];
                }

                $files[$fileNumber]['count']++;
                $files[$fileNumber]['row_ids'][] = (int) $record->id;
                $allFiles[$fileNumber] = true;
            }

            $results[] = [
                'person_id' => $dup->person_id,
                'full_name' => $records[0]['full_name'] ?? null,
                'count' => (int) $dup->count,
                'keep_id' => (int) $dup->keep_id,
                'files' => array_values($files),
                'records' => $records,
            ];
        }

        $totalRows = collect($results)->sum('count');

        return [
            'total_groups' => count($results),
            'total_rows' => (int) $totalRows,
            'total_extra_rows' => (int) ($totalRows - count($results)),
            'total_files' => count($allFiles),
            'groups' => $results,
        ];
    }

    /**
     * حذف صف فرد مكرر من re_people مع الحفاظ على المرفقات
     * المرفقات والكفالات مرتبطة برقم الهوية person_id (وليس بمعرّف الصف)،
     * لذا يُحذف صف re_people فقط دون أي مساس بجداول المرفقات أو الملفات.
     */
    public function deleteDuplicatePersonRow(int $rowId, ?string $expectedPersonId = null): array
    {
        $row = DB::table('re_people')->where('id', $rowId)->first();

        if (!$row) {
            return ['deleted' => false, 'message' => 'السجل غير موجود'];
        }

        $personId = trim((string) $row->person_id);

        if ($personId === '') {
            return ['deleted' => false, 'message' => 'لا يمكن حذف سجل بدون رقم هوية'];
        }

        if ($expectedPersonId !== null && trim($expectedPersonId) !== '' && trim($expectedPersonId) !== $personId) {
            return ['deleted' => false, 'message' => 'رقم الهوية لا يطابق السجل المطلوب حذفه'];
        }

        $group = DB::table('re_people')
            ->where('person_id', $personId)
            ->orderBy('id', 'asc')
            ->get();

        if ($group->count() < 2) {
            return ['deleted' => false, 'message' => 'لا يمكن الحذف: هذا الهوية له سجل واحد فقط'];
        }

        $deletedRows = DB::table('re_people')->where('id', $rowId)->delete();

        if (!$deletedRows) {
            return ['deleted' => false, 'message' => 'تعذر حذف السجل'];
        }

        $remaining = DB::table('re_people')
            ->where('person_id', $personId)
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($record) => [
                'id' => (int) $record->id,
                'registration_id' => (string) $record->registration_id,
                'created_at' => (string) $record->created_at,
            ])
            ->values()
            ->toArray();

        return [
            'deleted' => true,
            'message' => 'تم حذف السجل (رقم الملف ' . (string) $row->registration_id . ') مع الحفاظ على المرفقات',
            'person_id' => $personId,
            'deleted_row_id' => $rowId,
            'deleted_file' => (string) $row->registration_id,
            'remaining_count' => count($remaining),
            'remaining' => $remaining,
        ];
    }

    /**
     * فحص المتوفين المسجلين أيضاً كأفراد في re_people (قراءة فقط)
     * المطابقة على رقم الهوية في أي ملف، مع تمييز الصفوف التي لا يطابق اسمها اسم المتوفى
     */
    public function findDeceasedMembers(): array
    {
        $result = [
            'total_rows' => 0,
            'total_deletable' => 0,
            'total_review' => 0,
            'total_files' => 0,
            'total_files_emptied' => 0,
            'total_attachments' => 0,
            'total_sponsorships' => 0,
            'rows' => [],
        ];

        if (!Schema::hasTable('re_people') || !Schema::hasTable('dead_people')) {
            return $result;
        }

        $deceased = $this->collectDeceasedIdentities();

        if (empty($deceased)) {
            return $result;
        }

        $members = collect();

        foreach (array_chunk(array_keys($deceased), 500) as $chunk) {
            $members = $members->merge(
                DB::table('re_people')->whereIn('person_id', $chunk)->orderBy('id')->get()
            );
        }

        if ($members->isEmpty()) {
            return $result;
        }

        $identities = $members->pluck('person_id')->map(fn ($value) => trim((string) $value))->unique()->values()->all();
        $files = $members->pluck('registration_id')->map(fn ($value) => (string) $value)->unique()->values()->all();

        $attachmentCounts = $this->countRowsByIdentity('attachments', 'person_identity_number', $identities);
        $sponsorshipCounts = $this->countRowsByIdentity('sponsorships', 'identity_number', $identities);
        $dataIdsByFile = $this->mapDataIdsByFile($files);
        $memberCountsByFile = $this->countMembersByFile($files);

        $rows = [];
        $deletableByFile = [];
        $reviewCount = 0;

        foreach ($members as $member) {
            $identity = trim((string) $member->person_id);
            $sources = array_values($deceased[$identity] ?? []);

            if (empty($sources)) {
                continue;
            }

            $file = (string) $member->registration_id;
            $fullName = $this->personFullName($member);
            $nameMismatch = !$this->deceasedNameMatches($fullName, $sources);

            foreach ($sources as $index => $source) {
                $sources[$index]['same_file'] = $source['file'] === $file;
            }

            if ($nameMismatch) {
                $reviewCount++;
            } else {
                $deletableByFile[$file] = ($deletableByFile[$file] ?? 0) + 1;
            }

            $rows[] = [
                'id' => (int) $member->id,
                'registration_id' => $file,
                'person_id' => $identity,
                'full_name' => $fullName,
                'person_birth_date' => $member->person_birth_date,
                'person_gender' => $member->person_gender,
                'person_note' => $member->person_note,
                'attachments_count' => $attachmentCounts[$identity] ?? 0,
                'sponsorships_count' => $sponsorshipCounts[$identity] ?? 0,
                'name_mismatch' => $nameMismatch,
                'data_id' => $dataIdsByFile[$file] ?? null,
                'file_members_count' => $memberCountsByFile[$file] ?? 0,
                'deceased' => $sources,
            ];
        }

        $filesEmptied = 0;

        foreach ($deletableByFile as $file => $count) {
            if (($memberCountsByFile[$file] ?? 0) - $count <= 0) {
                $filesEmptied++;
            }
        }

        $identityKeys = array_flip($identities);

        $result['total_rows'] = count($rows);
        $result['total_deletable'] = count($rows) - $reviewCount;
        $result['total_review'] = $reviewCount;
        $result['total_files'] = count($files);
        $result['total_files_emptied'] = $filesEmptied;
        $result['total_attachments'] = array_sum(array_intersect_key($attachmentCounts, $identityKeys));
        $result['total_sponsorships'] = array_sum(array_intersect_key($sponsorshipCounts, $identityKeys));
        $result['rows'] = $rows;

        return $result;
    }

    /**
     * حذف صفوف المتوفين من re_people فقط
     * المرفقات والكفالات وسجلات المتوفين مرتبطة برقم الهوية لا بمعرّف الصف، فلا يمسها الحذف
     * الصفوف التي لا يطابق اسمها اسم المتوفى تُرفض حتى لو طُلبت صراحةً
     */
    public function deleteDeceasedMemberRows(array $rowIds): array
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $rowIds)), fn ($id) => $id > 0));

        if (empty($ids)) {
            return ['deleted' => 0, 'requested' => 0, 'skipped' => [], 'message' => 'لا توجد صفوف صالحة للحذف'];
        }

        if (count($ids) > 500) {
            return ['deleted' => 0, 'requested' => count($ids), 'skipped' => [], 'message' => 'الحد الأقصى 500 صف في الدفعة الواحدة'];
        }

        if (!Schema::hasTable('re_people') || !Schema::hasTable('dead_people')) {
            return ['deleted' => 0, 'requested' => count($ids), 'skipped' => [], 'message' => 'الجداول المطلوبة غير موجودة'];
        }

        $deceased = $this->collectDeceasedIdentities();

        $rowsById = [];

        foreach (DB::table('re_people')->whereIn('id', $ids)->get() as $row) {
            $rowsById[(int) $row->id] = $row;
        }

        $deleteIds = [];
        $skipped = [];

        foreach ($ids as $id) {
            if (!isset($rowsById[$id])) {
                $skipped[] = ['id' => $id, 'reason' => 'السجل غير موجود'];
                continue;
            }

            $row = $rowsById[$id];
            $identity = trim((string) $row->person_id);

            if ($identity === '' || !isset($deceased[$identity])) {
                $skipped[] = ['id' => $id, 'reason' => 'لم يعد هذا الصف مطابقاً لسجل متوفى'];
                continue;
            }

            if (!$this->deceasedNameMatches($this->personFullName($row), array_values($deceased[$identity]))) {
                $skipped[] = ['id' => $id, 'reason' => 'اسم الفرد لا يطابق اسم المتوفى — يتطلب مراجعة يدوية'];
                continue;
            }

            $deleteIds[] = $id;
        }

        if (empty($deleteIds)) {
            return [
                'deleted' => 0,
                'requested' => count($ids),
                'skipped' => $skipped,
                'message' => 'لم يُحذف أي صف: كل الصفوف المطلوبة غير مؤهلة للحذف',
            ];
        }

        DB::transaction(function () use ($deleteIds) {
            DB::table('re_people')->whereIn('id', $deleteIds)->delete();
        });

        Log::info('AttachmentAudit: deceased member rows deleted', [
            'user_id' => auth()->id(),
            'requested' => count($ids),
            'deleted' => count($deleteIds),
            'row_ids' => $deleteIds,
            'skipped' => $skipped,
        ]);

        return [
            'deleted' => count($deleteIds),
            'requested' => count($ids),
            'deleted_row_ids' => $deleteIds,
            'skipped' => $skipped,
            'message' => 'تم حذف ' . count($deleteIds) . ' صف من الأفراد مع الحفاظ على المرفقات وسجلات المتوفين',
        ];
    }

    /**
     * خريطة هوية => مصادر الوفاة، منزوعة التكرار لأن dead_people يحمل صفوفاً مكررة لكل ملف
     */
    private function collectDeceasedIdentities(): array
    {
        $map = [];
        $roles = [];
        $deathColumns = [];

        foreach (['father', 'mother'] as $role) {
            if (Schema::hasColumn('dead_people', $role . '_id')) {
                $roles[] = $role;
                $deathColumns[$role] = Schema::hasColumn('dead_people', $role . '_death_date');
            }
        }

        if (!empty($roles)) {
            foreach (DB::table('dead_people')->get() as $row) {
                foreach ($roles as $role) {
                    $column = $role . '_id';
                    $identity = trim((string) ($row->$column ?? ''));

                    if ($identity === '' || $identity === '0') {
                        continue;
                    }

                    $deathColumn = $role . '_death_date';
                    $this->pushDeceasedSource(
                        $map,
                        $identity,
                        $role,
                        (string) ($row->re_file_id ?? ''),
                        $this->personFullName($row, $role . '_'),
                        $deathColumns[$role] ? ($row->$deathColumn ?? null) : null
                    );
                }
            }
        }

        if (Schema::hasTable('additional_deceased') && Schema::hasColumn('additional_deceased', 'person_id')) {
            foreach (DB::table('additional_deceased')->get() as $row) {
                $identity = trim((string) ($row->person_id ?? ''));

                if ($identity === '' || $identity === '0') {
                    continue;
                }

                $this->pushDeceasedSource(
                    $map,
                    $identity,
                    'additional',
                    (string) ($row->re_file_id ?? ''),
                    $this->personFullName($row),
                    $row->death_date ?? null
                );
            }
        }

        return $map;
    }

    private function pushDeceasedSource(array &$map, string $identity, string $source, string $file, string $name, $deathDate): void
    {
        $labels = ['father' => 'الأب', 'mother' => 'الأم', 'additional' => 'متوفى إضافي'];
        $key = $source . '|' . $file . '|' . $name . '|' . (string) $deathDate;

        if (isset($map[$identity][$key])) {
            return;
        }

        $map[$identity][$key] = [
            'source' => $source,
            'label' => $labels[$source] ?? $source,
            'file' => $file,
            'name' => $name,
            'death_date' => $deathDate,
        ];
    }

    private function personFullName($row, string $prefix = ''): string
    {
        $parts = [];

        foreach (['first_name', 'second_name', 'third_name', 'last_name'] as $part) {
            $column = $prefix . $part;
            $value = trim((string) ($row->$column ?? ''));

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * توحيد الهمزات والتاء المربوطة والألف المقصورة وإزالة التشكيل والتطويل
     * حتى لا يُعتبر اختلاف الرسم الإملائي شخصاً مختلفاً
     */
    private function normalizeArabicName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $name = str_replace(
            ['أ', 'إ', 'آ', 'ٱ', 'ى', 'ة', 'ؤ', 'ئ'],
            ['ا', 'ا', 'ا', 'ا', 'ي', 'ه', 'و', 'ي'],
            $name
        );

        return preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name);
    }

    private function deceasedNameMatches(string $memberName, array $sources): bool
    {
        $member = $this->normalizeArabicName($memberName);

        if ($member === '') {
            return false;
        }

        $memberParts = explode(' ', $member);
        $memberLast = end($memberParts);

        foreach ($sources as $source) {
            $deceased = $this->normalizeArabicName((string) ($source['name'] ?? ''));

            if ($deceased === '') {
                continue;
            }

            if ($deceased === $member) {
                return true;
            }

            $deceasedParts = explode(' ', $deceased);

            if ($memberParts[0] === $deceasedParts[0] && $memberLast === end($deceasedParts)) {
                return true;
            }
        }

        return false;
    }

    private function countRowsByIdentity(string $table, string $column, array $identities): array
    {
        if (empty($identities) || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return [];
        }

        $counts = [];

        foreach (array_chunk($identities, 500) as $chunk) {
            $rows = DB::table($table)
                ->selectRaw($column . ' AS identity_value, COUNT(*) AS total')
                ->whereIn($column, $chunk)
                ->groupBy($column)
                ->get();

            foreach ($rows as $row) {
                $counts[trim((string) $row->identity_value)] = (int) $row->total;
            }
        }

        return $counts;
    }

    private function mapDataIdsByFile(array $files): array
    {
        if (empty($files) || !Schema::hasTable('data')) {
            return [];
        }

        $map = [];

        foreach (array_chunk($files, 500) as $chunk) {
            foreach (DB::table('data')->whereIn('file_id_number', $chunk)->get(['id', 'file_id_number']) as $row) {
                $map[(string) $row->file_id_number] = (int) $row->id;
            }
        }

        return $map;
    }

    private function countMembersByFile(array $files): array
    {
        if (empty($files)) {
            return [];
        }

        $counts = [];

        foreach (array_chunk($files, 500) as $chunk) {
            $rows = DB::table('re_people')
                ->selectRaw('registration_id, COUNT(*) AS total')
                ->whereIn('registration_id', $chunk)
                ->groupBy('registration_id')
                ->get();

            foreach ($rows as $row) {
                $counts[(string) $row->registration_id] = (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * فحص المكررات حسب المسار (نفس الملف مسجل أكثر من مرة)
     * يستخدم REPLACE للتوافق مع storage/attachments/ و attachments/
     */
    public function findDuplicatePaths(): array
    {
        $normalizedExpr = "REPLACE(file_path, 'storage/', '')";

        // 1. استعلام واحد — يلاقي المسارات المكررة
        $duplicates = DB::table('attachments')
            ->select(
                DB::raw("{$normalizedExpr} as normalized_path"),
                DB::raw('COUNT(*) as count'),
                DB::raw('MIN(id) as keep_id')
            )
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->groupBy(DB::raw("{$normalizedExpr}"))
            ->having('count', '>', 1)
            ->orderByDesc('count')
            ->get();

        if ($duplicates->isEmpty()) {
            return [
                'total_groups' => 0,
                'total_duplicates' => 0,
                'total_to_delete' => 0,
                'groups' => [],
            ];
        }

        // 2. استعلام واحد — يجيب كل السجلات المكررة دفعة وحدة
        $normalizedPaths = $duplicates->pluck('normalized_path')->toArray();
        $placeholders = implode(',', array_fill(0, count($normalizedPaths), '?'));

        $allRecords = DB::table('attachments')
            ->whereRaw("{$normalizedExpr} IN ({$placeholders})", $normalizedPaths)
            ->orderBy('id', 'asc')
            ->get();

        // 3. يربط كل سجل بمجموعته في الذاكرة
        $recordsByPath = [];
        foreach ($allRecords as $record) {
            $np = str_replace('storage/', '', $record->file_path);
            $recordsByPath[$np][] = [
                'id' => $record->id,
                'person_identity_number' => $record->person_identity_number,
                'stored_file_name' => $record->stored_file_name,
                'file_path' => $record->file_path,
                'file_type' => $record->file_type,
                'file_size' => $record->file_size,
                'created_at' => $record->created_at,
            ];
        }

        // 4. يبني النتيجة النهائية
        $results = [];
        foreach ($duplicates as $dup) {
            $results[] = [
                'file_path' => $dup->normalized_path,
                'count' => (int) $dup->count,
                'keep_id' => (int) $dup->keep_id,
                'records' => $recordsByPath[$dup->normalized_path] ?? [],
            ];
        }

        // جلب الأسماء
        $allIds = [];
        foreach ($results as $group) {
            foreach ($group['records'] as $r) {
                if (!empty($r['person_identity_number'])) {
                    $allIds[] = $r['person_identity_number'];
                }
            }
        }
        $names = $this->lookupNamesByIdentities(array_unique($allIds));
        foreach ($results as &$group) {
            foreach ($group['records'] as &$r) {
                $r['full_name'] = $names[$r['person_identity_number']] ?? null;
            }
            unset($r);
        }
        unset($group);

        $totalDuplicates = collect($results)->sum('count');
        $totalToDelete = $totalDuplicates - count($results);

        return [
            'total_groups' => count($results),
            'total_duplicates' => $totalDuplicates,
            'total_to_delete' => $totalToDelete,
            'groups' => $results,
        ];
    }

    /**
     * حذف المكررات مع الاحتفاظ بالأقدم (أقل ID)
     */
    public function deleteDuplicatesKeepOldest(): array
    {
        $duplicates = DB::table('attachments')
            ->select('person_identity_number', 'file_type', DB::raw('MIN(id) as keep_id'))
            ->whereNotNull('person_identity_number')
            ->where('person_identity_number', '!=', '')
            ->whereNotNull('file_type')
            ->where('file_type', '!=', '')
            ->groupBy('person_identity_number', 'file_type')
            ->having(DB::raw('COUNT(*)'), '>', 1)
            ->get();

        $deletedCount = 0;
        $deletedFiles = 0;
        $errors = [];

        foreach ($duplicates as $dup) {
            $idsToDelete = DB::table('attachments')
                ->where('person_identity_number', $dup->person_identity_number)
                ->where('file_type', $dup->file_type)
                ->where('id', '!=', $dup->keep_id)
                ->pluck('id');

            foreach ($idsToDelete as $id) {
                try {
                    $record = DB::table('attachments')->where('id', $id)->first();
                    if ($record) {
                        $this->deleteFileFromDiskIfNeeded($record->file_path, $id);
                        DB::table('attachments')->where('id', $id)->delete();
                        $deletedCount++;
                    }
                } catch (\Exception $e) {
                    $errors[] = ['id' => $id, 'error' => $e->getMessage()];
                }
            }
        }

        return [
            'deleted_count' => $deletedCount,
            'errors' => $errors,
        ];
    }

    /**
     * حذف المكررات حسب اسم الملف المخزن مع الاحتفاظ بالأقدم (أقل ID).
     *
     * مختلف عن deleteDuplicatesKeepOldest(): تلك تجمّع حسب (الشخص + النوع) فقط،
     * فتحذف وثائق مشروعة مختلفة لنفس النوع. هذه تلتزم بالمطابقة التامة:
     * شخص + نوع + اسم ملف مخزن — أي نسخ فعلي من نفس الملف فقط.
     *
     * @param bool $dryRun عرض ما سيتم حذفه دون تنفيذ أي حذف
     */
    public function deleteDuplicateFilenamesKeepOldest(bool $dryRun = false): array
    {
        $groups = DB::table('attachments')
            ->select(
                'person_identity_number',
                'file_type',
                'stored_file_name',
                DB::raw('MIN(id) as keep_id'),
                DB::raw('COUNT(*) as total')
            )
            ->whereNotNull('stored_file_name')
            ->where('stored_file_name', '!=', '')
            ->whereNotNull('person_identity_number')
            ->where('person_identity_number', '!=', '')
            ->groupBy('person_identity_number', 'file_type', 'stored_file_name')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $deletedCount = 0;
        $errors = [];

        foreach ($groups as $group) {
            $keepRecord = DB::table('attachments')->where('id', $group->keep_id)->first();
            $keepPath = $keepRecord ? $this->normalizeFilePath((string) $keepRecord->file_path) : null;

            $idsToDelete = DB::table('attachments')
                ->where('person_identity_number', $group->person_identity_number)
                ->where('file_type', $group->file_type)
                ->where('stored_file_name', $group->stored_file_name)
                ->where('id', '!=', $group->keep_id)
                ->pluck('id');

            foreach ($idsToDelete as $id) {
                if ($dryRun) {
                    $deletedCount++;
                    continue;
                }

                try {
                    $record = DB::table('attachments')->where('id', $id)->first();
                    if ($record) {
                        // السجل المكرر يشير لنفس ملف السجل المحفوظ → لا نلمس الملف من الأصل
                        $sameFileAsKept = $keepPath !== null
                            && $this->normalizeFilePath((string) $record->file_path) === $keepPath;
                        if (!$sameFileAsKept) {
                            $this->deleteFileFromDiskIfNeeded($record->file_path, $id);
                        }
                        DB::table('attachments')->where('id', $id)->delete();
                        $deletedCount++;
                    }
                } catch (\Exception $e) {
                    $errors[] = ['id' => $id, 'error' => $e->getMessage()];
                }
            }
        }

        return [
            'groups' => count($groups),
            'deleted_count' => $deletedCount,
            'dry_run' => $dryRun,
            'errors' => $errors,
        ];
    }

    /**
     * حذف مرفق واحد — يحذف السجل من DB + الملف من القرص إذا ما في سجل تاني يشير إليه
     */
    public function deleteSingleDuplicate(int $id): bool
    {
        $record = DB::table('attachments')->where('id', $id)->first();
        if (!$record) return false;

        $this->deleteFileFromDiskIfNeeded($record->file_path, $id);

        return DB::table('attachments')->where('id', $id)->delete() > 0;
    }

    /**
     * حذف ملف من القرص بشرط أمان:
     * يتأكد إنو ما في أي سجل تاني في DB يشير لنفس الملف الفعلي
     */
    /**
     * حذف الملف من القرص إذا لم يعد أي سجل آخر يشير إليه.
     *
     * @param int|null $excludeId معرّف السجل الذي سيُحذف — يُستثنى من عدّ الإشارات
     *                            حتى لا يُحذف ملف لا يزال السجل المحفوظ يشير إليه
     */
    private function deleteFileFromDiskIfNeeded(?string $filePath, ?int $excludeId = null): void
    {
        if (empty($filePath)) return;

        $normalized = $this->normalizeFilePath($filePath);

        $query = DB::table('attachments')
            ->whereRaw("REPLACE(file_path, 'storage/', '') = ?", [$normalized]);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        } else {
            $query->where('file_path', '!=', $filePath);
        }

        if ($query->count() > 0) return;

        $fullPath = storage_path('app/public/' . $normalized);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }

    /**
     * تطبيع المسار — يشيل storage/ من البداية
     */
    private function normalizeFilePath(string $filePath): string
    {
        $path = ltrim($filePath, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, 8);
        }
        return $path;
    }

    /**
     * حذف رابط مكسور واحد — يحذف السجل من DB + الملف من القرص إذا ما في سجل تاني
     */
    public function deleteBrokenLink(int $id): bool
    {
        $record = DB::table('attachments')->where('id', $id)->first();
        if (!$record) return false;

        $this->deleteFileFromDiskIfNeeded($record->file_path, $id);

        return DB::table('attachments')->where('id', $id)->delete() > 0;
    }

    /**
     * فحص صحة جميع الروابط
     */
    public function checkBrokenLinks(): array
    {
        $allAttachments = DB::table('attachments')
            ->select('id', 'person_identity_number', 'stored_file_name', 'file_path', 'file_type', 'file_size')
            ->orderBy('person_identity_number', 'asc')
            ->get();

        $total = $allAttachments->count();
        $valid = 0;
        $broken = [];
        $skipped = 0;

        foreach ($allAttachments as $attachment) {
            $filePath = $attachment->file_path;

            if (empty($filePath)) {
                $skipped++;
                continue;
            }

            $exists = false;

            if (str_starts_with($filePath, 'storage/')) {
                $publicPath = str_replace('storage/', '', $filePath);
                $exists = Storage::disk('public')->exists($publicPath);
            } elseif (preg_match('/^[a-z0-9_-]+:/', $filePath)) {
                $exists = false;
            } elseif (str_starts_with($filePath, '/')) {
                $exists = file_exists($filePath);
            } elseif (preg_match('/^(uploads|documents|images|files)\//', $filePath)) {
                $exists = Storage::disk('public')->exists($filePath);
            } else {
                $exists = Storage::disk('public')->exists($filePath);
            }

            if ($exists) {
                $valid++;
            } else {
                $broken[] = [
                    'id' => $attachment->id,
                    'person_identity_number' => $attachment->person_identity_number,
                    'stored_file_name' => $attachment->stored_file_name,
                    'file_path' => $attachment->file_path,
                    'file_type' => $attachment->file_type,
                    'file_size' => $attachment->file_size,
                ];
            }
        }

        // جلب الأسماء
        $allBrokenIds = array_column($broken, 'person_identity_number');
        $names = $this->lookupNamesByIdentities(array_filter($allBrokenIds));
        foreach ($broken as &$item) {
            $item['full_name'] = $names[$item['person_identity_number']] ?? null;
        }
        unset($item);

        return [
            'total' => $total,
            'valid' => $valid,
            'broken_count' => count($broken),
            'skipped' => $skipped,
            'broken' => $broken,
        ];
    }

    /**
     * حذف كل الروابط المكسورة
     */
    public function deleteAllBrokenLinks(array $brokenIds): array
    {
        $deletedCount = 0;
        $errors = [];

        foreach ($brokenIds as $id) {
            try {
                $record = DB::table('attachments')->where('id', $id)->first();
                if ($record) {
                    $this->deleteFileFromDiskIfNeeded($record->file_path, $id);
                    DB::table('attachments')->where('id', $id)->delete();
                    $deletedCount++;
                }
            } catch (\Exception $e) {
                $errors[] = ['id' => $id, 'error' => $e->getMessage()];
            }
        }

        return [
            'deleted_count' => $deletedCount,
            'errors' => $errors,
        ];
    }

    /**
     * فحص جميع الأشخاص من جميع الجداول ومعرفة من لديه مرفقات ومن يوجد في الكفالات
     */
    public function findAllPersonsWithAttachmentStatus(): array
    {
        // 1. جمع كل الهويات من الجداول الأربعة
        $allPersons = [];

        // المعيلين (data table)
        $breadwinners = DB::table('data')
            ->select('data_id_number as person_id', DB::raw("CONCAT(data_first_name, ' ', data_father_name, ' ', data_grand_father_name, ' ', data_family_name) as full_name"))
            ->whereNotNull('data_id_number')
            ->where('data_id_number', '!=', '')
            ->get();
        foreach ($breadwinners as $b) {
            $allPersons[] = [
                'person_id' => (string) $b->person_id,
                'full_name' => trim($b->full_name),
                'person_type' => 'breadwinner',
                'person_type_ar' => 'معيل',
            ];
        }

        // الأفراد (re_people table)
        $familyMembers = DB::table('re_people')
            ->select('person_id', DB::raw("CONCAT(first_name, ' ', second_name, ' ', third_name, ' ', last_name) as full_name"))
            ->whereNotNull('person_id')
            ->where('person_id', '!=', '')
            ->get();
        foreach ($familyMembers as $f) {
            $allPersons[] = [
                'person_id' => (string) $f->person_id,
                'full_name' => trim($f->full_name),
                'person_type' => 'family_member',
                'person_type_ar' => 'فرد أسرة',
            ];
        }

        // المتوفين (dead_people table - father)
        $deceasedFathers = DB::table('dead_people')
            ->select('father_id as person_id', DB::raw("CONCAT(father_first_name, ' ', father_second_name, ' ', father_third_name, ' ', father_last_name) as full_name"))
            ->whereNotNull('father_id')
            ->where('father_id', '!=', '')
            ->get();
        foreach ($deceasedFathers as $df) {
            $allPersons[] = [
                'person_id' => (string) $df->person_id,
                'full_name' => trim($df->full_name),
                'person_type' => 'deceased_father',
                'person_type_ar' => 'متوفى (أب)',
            ];
        }

        // المتوفين (dead_people table - mother)
        $deceasedMothers = DB::table('dead_people')
            ->select('mother_id as person_id', DB::raw("CONCAT(mother_first_name, ' ', mother_second_name, ' ', mother_third_name, ' ', mother_last_name) as full_name"))
            ->whereNotNull('mother_id')
            ->where('mother_id', '!=', '')
            ->get();
        foreach ($deceasedMothers as $dm) {
            $allPersons[] = [
                'person_id' => (string) $dm->person_id,
                'full_name' => trim($dm->full_name),
                'person_type' => 'deceased_mother',
                'person_type_ar' => 'متوفى (أم)',
            ];
        }

        // المتوفين الإضافيين (additional_deceased table)
        $additionalDeceased = DB::table('additional_deceased')
            ->select('person_id', DB::raw("CONCAT(first_name, ' ', second_name, ' ', third_name, ' ', last_name) as full_name"))
            ->whereNotNull('person_id')
            ->where('person_id', '!=', '')
            ->get();
        foreach ($additionalDeceased as $ad) {
            $allPersons[] = [
                'person_id' => (string) $ad->person_id,
                'full_name' => trim($ad->full_name),
                'person_type' => 'deceased_other',
                'person_type_ar' => 'متوفى (إضافي)',
            ];
        }

        if (empty($allPersons)) {
            return [
                'total' => 0,
                'with_attachments' => 0,
                'without_attachments' => 0,
                'in_sponsorships' => 0,
                'persons' => [],
            ];
        }

        // 2. جلب كل الهويات التي لها مرفقات
        $identitysWithAttachments = DB::table('attachments')
            ->whereNotNull('person_identity_number')
            ->where('person_identity_number', '!=', '')
            ->distinct()
            ->pluck('person_identity_number')
            ->map(fn($id) => (string) $id)
            ->flip();

        // 3. جلب كل الهويات الموجودة في الكفالات
        $identityInSponsorships = DB::table('sponsorships')
            ->whereNotNull('identity_number')
            ->where('identity_number', '!=', '')
            ->distinct()
            ->pluck('identity_number')
            ->map(fn($id) => (string) $id)
            ->flip();

        // 4. حساب عدد المرفقات لكل هوية
        $attachmentCounts = DB::table('attachments')
            ->whereNotNull('person_identity_number')
            ->where('person_identity_number', '!=', '')
            ->select('person_identity_number', DB::raw('COUNT(*) as attach_count'))
            ->groupBy('person_identity_number')
            ->pluck('attach_count', 'person_identity_number')
            ->mapWithKeys(fn($count, $id) => [(string) $id => (int) $count]);

        // 5. تجهيز النتيجة النهائية
        $result = [];
        foreach ($allPersons as $person) {
            $pid = $person['person_id'];
            $hasAttachment = $identitysWithAttachments->has($pid);
            $inSponsorship = $identityInSponsorships->has($pid);

            $result[] = [
                'person_id' => $pid,
                'full_name' => $person['full_name'],
                'person_type' => $person['person_type'],
                'person_type_ar' => $person['person_type_ar'],
                'has_attachments' => $hasAttachment,
                'attachment_count' => $attachmentCounts->get($pid, 0),
                'in_sponsorships' => $inSponsorship,
            ];
        }

        // ترتيب: بدون مرفقات أولاً، ثم حسب نوع الشخص
        usort($result, function ($a, $b) {
            if ($a['has_attachments'] !== $b['has_attachments']) {
                return $a['has_attachments'] ? 1 : -1;
            }
            return strcmp($a['person_type_ar'], $b['person_type_ar']);
        });

        $withAttachments = collect($result)->where('has_attachments', true)->count();
        $withoutAttachments = collect($result)->where('has_attachments', false)->count();
        $inSponsorships = collect($result)->where('in_sponsorships', true)->count();

        return [
            'total' => count($result),
            'with_attachments' => $withAttachments,
            'without_attachments' => $withoutAttachments,
            'in_sponsorships' => $inSponsorships,
            'persons' => $result,
        ];
    }

    /**
     * تصدير التقرير
     */
    public function exportReport(array $data, string $type): string
    {
        $csv = "ID,رقم الهوية,اسم الملف,المسار,نوع الوثيقة,الحجم,ملاحظات," . DeceasedExportStyles::STATUS_TITLE . "\n";
        $labels = DeceasedIdentityIndex::fullLabels();

        foreach ($data as $item) {
            $csv .= implode(',', [
                $item['id'] ?? '',
                '"' . ($item['person_identity_number'] ?? '') . '"',
                '"' . ($item['stored_file_name'] ?? '') . '"',
                '"' . ($item['file_path'] ?? '') . '"',
                $item['file_type'] ?? '',
                $item['file_size'] ?? '',
                $type === 'broken' ? 'رابط مكسور' : 'مكرر',
                // CSV لا يحمل تنسيقًا، فحالة الوفاة تُكتب نصًّا
                '"' . DeceasedExportStyles::statusText([$item['person_identity_number'] ?? ''], $labels) . '"',
            ]) . "\n";
        }

        return $csv;
    }

    /**
     * فحص الملفات الموجودة فعلياً على القرص ومقارنتها مع جدول attachments
     * يخزن النتائج في Cache ويُرجع إحصائيات أولية فقط
     */
    public function initOrphanScan(): array
    {
        $basePath = storage_path('app/public');
        $scanFolders = ['attachments', 'uploads'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'heif', 'svg', 'tiff', 'tif', 'mp4', 'avi', 'mov', 'mkv', 'wmv', 'flv', 'doc', 'docx', 'ppt', 'pptx', 'txt'];

        $allFiles = [];
        foreach ($scanFolders as $folder) {
            $folderPath = $basePath . '/' . $folder;
            if (!is_dir($folderPath)) continue;
            $this->scanDirectoryRecursive($folderPath, $basePath, $folder, $allowedExtensions, $allFiles);
        }

        $existingPaths = [];
        $rows = DB::table('attachments')
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->select('file_path')
            ->cursor();
        foreach ($rows as $row) {
            $path = ltrim($row->file_path, '/');
            if (str_starts_with($path, 'storage/')) {
                $path = substr($path, 8);
            }
            $existingPaths[$path] = true;
        }
        unset($rows);

        $orphanFiles = [];
        foreach ($allFiles as $file) {
            $relativePath = $file['relative_path'];
            if (isset($existingPaths[$relativePath])) continue;

            $parsed = $this->parseOrphanFileName($file['file_name'], $file['folder']);
            $orphanFiles[] = [
                'file_path' => $relativePath,
                'full_path' => $file['full_path'],
                'file_name' => $file['file_name'],
                'file_size' => $file['file_size'],
                'extension' => $file['extension'],
                'folder' => $file['folder'],
                'identity_number' => $parsed['identity_number'],
                'doc_type_id' => $parsed['doc_type_id'],
                'file_id_number' => $parsed['file_id_number'],
            ];
        }
        $totalOnDisk = count($allFiles);
        unset($allFiles, $existingPaths, $rows);

        usort($orphanFiles, fn($a, $b) => strcmp($a['file_path'], $b['file_path']));

        $cacheKey = 'orphan_scan_results';
        Cache::put($cacheKey, $orphanFiles, 3600);

        return [
            'total_files_on_disk' => $totalOnDisk,
            'total_in_db' => DB::table('attachments')->count(),
            'orphan_count' => count($orphanFiles),
            'total_pages' => (int) ceil(count($orphanFiles) / 50),
        ];
    }

    /**
     * جلب صفحة من نتائج الفحص المخزنة في Cache
     */
    public function getOrphanFilesPage(int $page = 1, int $perPage = 50): array
    {
        $cacheKey = 'orphan_scan_results';
        $allOrphans = Cache::get($cacheKey, []);

        $total = count($allOrphans);
        $totalPages = (int) ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;
        $pageFiles = array_slice($allOrphans, $offset, $perPage);

        // جلب الأسماء
        $allIds = array_column($pageFiles, 'identity_number');
        $names = $this->lookupNamesByIdentities(array_filter($allIds));
        foreach ($pageFiles as &$file) {
            $file['full_name'] = $names[$file['identity_number']] ?? null;
        }
        unset($file);

        return [
            'orphan_files' => $pageFiles,
            'orphan_count' => $total,
            'total_pages' => $totalPages,
            'current_page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * مسح مجلد بشكل تكراري
     */
    private function scanDirectoryRecursive(string $dirPath, string $basePath, string $relativeFolder, array $allowedExtensions, array &$results): void
    {
        $items = File::allFiles($dirPath);
        foreach ($items as $item) {
            $ext = strtolower($item->getExtension());
            if (!in_array($ext, $allowedExtensions)) continue;
            if ($ext === 'pdf') continue;

            $fullPath = $item->getPathname();
            $relativePath = str_replace($basePath . '/', '', $fullPath);
            $relativePath = str_replace('\\', '/', $relativePath);

            $results[] = [
                'full_path' => $fullPath,
                'relative_path' => $relativePath,
                'file_name' => $item->getFilename(),
                'file_size' => $item->getSize(),
                'extension' => $ext,
                'folder' => $relativeFolder,
            ];
        }
    }

    /**
     * تحليل اسم الملف واستخراج البيانات
     * التنسيق: {docTypeId}_{fileIdNumber}_{identityNumber}.{ext}
     */
    private function parseOrphanFileName(string $fileName, string $folder): array
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $parts = explode('_', $name);

        $result = [
            'doc_type_id' => null,
            'identity_number' => null,
            'file_id_number' => null,
        ];

        if (count($parts) >= 3) {
            $result['doc_type_id'] = is_numeric($parts[0]) ? (int) $parts[0] : $parts[0];
            $result['file_id_number'] = $parts[1];
            $result['identity_number'] = $parts[2];
        } elseif (count($parts) === 2) {
            $result['file_id_number'] = $parts[0];
            $result['identity_number'] = $parts[1];
        }

        return $result;
    }

    /**
     * إضافة جميع الملفات المفقودة — يفحص ويضيف دفعة 1000 بدون cache
     */
    public function addAllOrphanFilesFromCache(int $batchSize = 1000): array
    {
        $basePath = storage_path('app/public');
        $scanFolders = ['attachments', 'uploads'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'heif', 'svg', 'tiff', 'tif', 'mp4', 'avi', 'mov', 'mkv', 'wmv', 'flv', 'doc', 'docx', 'ppt', 'pptx', 'txt'];

        $allFiles = [];
        foreach ($scanFolders as $folder) {
            $folderPath = $basePath . '/' . $folder;
            if (!is_dir($folderPath)) continue;
            $this->scanDirectoryRecursive($folderPath, $basePath, $folder, $allowedExtensions, $allFiles);
        }

        $existingPaths = [];
        $rows = DB::table('attachments')->whereNotNull('file_path')->where('file_path', '!=', '')->select('file_path')->cursor();
        foreach ($rows as $row) {
            $path = ltrim($row->file_path, '/');
            if (str_starts_with($path, 'storage/')) {
                $path = substr($path, 8);
            }
            $existingPaths[$path] = true;
        }
        unset($rows);

        $added = 0;
        $errors = [];
        $batch = [];
        $now = now();

        foreach ($allFiles as $file) {
            $relativePath = $file['relative_path'];
            if (isset($existingPaths[$relativePath])) continue;

            $parsed = $this->parseOrphanFileName($file['file_name'], $file['folder']);

            $batch[] = [
                'person_identity_number' => $parsed['identity_number'],
                'file_type' => $parsed['doc_type_id'],
                'file_path' => $relativePath,
                'stored_file_name' => $file['file_name'],
                'file_size' => $file['file_size'],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= $batchSize) {
                try {
                    DB::table('attachments')->insert($batch);
                    $added += count($batch);
                } catch (\Exception $e) {
                    $errors[] = ['file' => 'batch', 'error' => $e->getMessage()];
                }
                $batch = [];
                break;
            }
        }

        if (!empty($batch)) {
            try {
                DB::table('attachments')->insert($batch);
                $added += count($batch);
            } catch (\Exception $e) {
                $errors[] = ['file' => 'batch', 'error' => $e->getMessage()];
            }
        }

        $hasMore = ($added >= $batchSize);

        return [
            'added_count' => $added,
            'remaining' => $hasMore ? 'more' : 0,
            'errors' => $errors,
        ];
    }

    /**
     * إضافة ملفات محددة إلى جدول attachments (بإدخالات جماعية)
     */
    public function addOrphanFiles(array $files): array
    {
        $added = 0;
        $errors = [];
        $now = now();

        foreach ($files as $file) {
            try {
                $identity = $file['identity_number'] ?? null;
                $docType = $file['doc_type_id'] ?? null;
                $filePath = $file['file_path'] ?? null;

                if (!$filePath) {
                    $errors[] = ['file' => 'unknown', 'error' => 'مسار الملف فارغ'];
                    continue;
                }

                $fileSize = (isset($file['full_path']) && file_exists($file['full_path'])) ? filesize($file['full_path']) : ($file['file_size'] ?? 0);

                DB::table('attachments')->insert([
                    'person_identity_number' => $identity,
                    'file_type' => $docType,
                    'file_path' => $filePath,
                    'stored_file_name' => $file['file_name'] ?? basename($filePath),
                    'file_size' => $fileSize,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $added++;
            } catch (\Exception $e) {
                $errors[] = ['file' => $file['file_path'] ?? 'unknown', 'error' => $e->getMessage()];
            }
        }

        return [
            'added_count' => $added,
            'errors' => $errors,
        ];
    }

    /**
     * الكشف عن كفالات لا يملك فيها المعيل هوية متطابقة في جدول data:
     * - هوية المعيل فارغة (empty_identity)
     * - هوية المعيل غير موجودة في جدول data (identity_not_found)
     *
     * يحاول إيجاد معيل مقترح عبر رقم الملف (relation_id_number ثم internal_file_number)
     * للسماح بالإصلاح التلقائي (إعادة الربط).
     */
    public function findMissingGuardians(): array
    {
        // 1) خريطة: هوية المعيل → أحدث سجل في جدول data (لجلب رقم الملف والاسم)
        $latestDataIds = DB::table('data')
            ->select('data_id_number', DB::raw('MAX(id) as max_id'))
            ->whereNotNull('data_id_number')
            ->where('data_id_number', '!=', '')
            ->groupBy('data_id_number')
            ->pluck('max_id');

        $dataByIdentity = [];
        foreach (array_chunk($latestDataIds->all(), 1000) as $chunk) {
            $rows = DB::table('data')
                ->select(
                    'id',
                    'data_id_number',
                    'file_id_number',
                    'data_first_name',
                    'data_father_name',
                    'data_grand_father_name',
                    'data_family_name'
                )
                ->whereIn('id', $chunk)
                ->get();

            foreach ($rows as $row) {
                $key = trim((string) $row->data_id_number);
                if ($key !== '') {
                    $dataByIdentity[$key] = $row;
                }
            }
        }

        $sponsorships = DB::table('sponsorships')
            ->select(
                'id',
                'orphan_name',
                'identity_number',
                'guardian_name',
                'guardian_identity_number',
                'internal_file_number',
                'relation_id_number',
                'person_type'
            )
            ->orderBy('id')
            ->get();

        // 2) خريطة: هوية المكفول → ملف المعيل المسجّل في re_people
        $orphanIdentities = $sponsorships
            ->map(fn($s) => trim((string) ($s->identity_number ?? '')))
            ->filter(fn($identity) => $identity !== '' && ctype_digit($identity))
            ->unique()
            ->values();

        $rePeopleLinks = [];
        foreach (array_chunk($orphanIdentities->all(), 1000) as $chunk) {
            $rows = DB::table('re_people')
                ->select('id', 'person_id', 'registration_id')
                ->whereIn('person_id', $chunk)
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $personKey = trim((string) $row->person_id);
                $guardianFile = trim((string) $row->registration_id);
                $isLinked = $guardianFile !== '' && $guardianFile !== '0';

                if ($personKey === '') {
                    continue;
                }

                if (!isset($rePeopleLinks[$personKey]) || ($isLinked && !$rePeopleLinks[$personKey]['linked'])) {
                    $rePeopleLinks[$personKey] = [
                        'registration_id' => $guardianFile,
                        'linked' => $isLinked,
                    ];
                }
            }
        }

        $items = [];
        $counters = [
            'empty_identity' => 0,
            'identity_not_found' => 0,
            'file_mismatch' => 0,
            'identity_belongs_to_other_file' => 0,
            'guardian_file_missing' => 0,
        ];
        $autoFixable = 0;
        $suggestionCache = [];
        $deadSuggestionCache = [];
        $guardianFileService = app(GuardianFileService::class);

        $lookupGuardianFile = function (string $file) use (&$suggestionCache): ?array {
            $cacheKey = $this->fileKey($file);

            if ($cacheKey === '') {
                return null;
            }

            if (!array_key_exists($cacheKey, $suggestionCache)) {
                $suggestionCache[$cacheKey] = $this->findGuardianDataByFile($file);
            }

            return $suggestionCache[$cacheKey];
        };

        foreach ($sponsorships as $s) {
            $guardianIdentity = trim((string) ($s->guardian_identity_number ?? ''));
            $orphanIdentity = trim((string) ($s->identity_number ?? ''));
            $relationFile = trim((string) ($s->relation_id_number ?? ''));
            $internalFile = trim((string) ($s->internal_file_number ?? ''));

            $relationKey = $this->fileKey($relationFile);
            $internalKey = $this->fileKey($internalFile);

            $dataGuardian = $guardianIdentity !== '' ? ($dataByIdentity[$guardianIdentity] ?? null) : null;
            $dataGuardianFile = $dataGuardian ? trim((string) $dataGuardian->file_id_number) : '';

            $rePeopleEntry = $orphanIdentity !== '' ? ($rePeopleLinks[$orphanIdentity] ?? null) : null;
            $rePeopleGuardianFile = !empty($rePeopleEntry['linked'])
                ? trim((string) $rePeopleEntry['registration_id'])
                : '';
            $rePeopleKey = $this->fileKey($rePeopleGuardianFile);

            $status = null;
            $statusAr = '';

            if ($guardianIdentity === '') {
                $status = 'empty_identity';
                $statusAr = 'هوية المعيل فارغة';
            } elseif ($dataGuardian === null) {
                $status = 'identity_not_found';
                $statusAr = 'هوية المعيل غير موجودة في جدول المعيلين';
            } else {
                $currentKeys = array_values(array_filter(
                    array_unique([$relationKey, $internalKey]),
                    fn($key) => $key !== '' && $key !== '0'
                ));

                $dataGuardianKey = $this->fileKey($dataGuardianFile);

                if (empty($currentKeys)) {
                    $status = 'guardian_file_missing';
                    $statusAr = 'لا يوجد رقم ملف معيل في الكفالة';
                } elseif ($rePeopleKey !== '' && !in_array($rePeopleKey, $currentKeys, true)) {
                    $status = 'file_mismatch';
                    $statusAr = 'ملف المعيل في سجل الأسرة يخالف رابط الكفالة';
                } elseif ($dataGuardianKey !== '' && $dataGuardianKey !== '0' && !in_array($dataGuardianKey, $currentKeys, true)) {
                    $status = 'identity_belongs_to_other_file';
                    $statusAr = 'هوية المعيل تخص ملفاً آخر في جدول data';
                }
            }

            if ($status === null) {
                // لا مشكلة في بيانات المعيل
                continue;
            }

            $counters[$status]++;

            // مصدر بديل: البحث عن الفرد المكفول في جدول المتوفين بهويته،
            // ثم مطابقة رقم ملف المتوفى (re_file_id) مع جدول المعيلين (data).
            $deadSuggestion = null;
            if ($dataGuardian === null && $orphanIdentity !== '') {
                if (!array_key_exists($orphanIdentity, $deadSuggestionCache)) {
                    $deadSuggestionCache[$orphanIdentity] = $guardianFileService->findGuardianViaDeceasedIdentity($orphanIdentity);
                }

                $deadGuardian = $deadSuggestionCache[$orphanIdentity];

                if ($deadGuardian !== null && trim((string) $deadGuardian['data_id_number']) !== '') {
                    $deadSuggestion = [
                        'file_id_number' => trim((string) $deadGuardian['file_id_number']),
                        'data_id_number' => trim((string) $deadGuardian['data_id_number']),
                        'full_name' => trim((string) $deadGuardian['full_name']),
                    ];
                }
            }

            // المعيل المقترح حسب مصدر المطابقة (re_people ثم ملف هوية المعيل)
            $preferredCandidates = [];
            if ($rePeopleGuardianFile !== '') {
                $preferredCandidates[] = ['file' => $rePeopleGuardianFile, 'source' => 're_people'];
            }
            if ($dataGuardianFile !== '') {
                $preferredCandidates[] = ['file' => $dataGuardianFile, 'source' => 'identity_file'];
            }
            if ($status === 'identity_belongs_to_other_file') {
                // ملف صاحب الهوية هو الأدق في هذه الحالة
                $preferredCandidates = array_reverse($preferredCandidates);
            }

            $suggested = null;
            $suggestedSource = null;
            foreach ($preferredCandidates as $candidate) {
                $row = $lookupGuardianFile($candidate['file']);
                if ($row !== null) {
                    $suggested = $row;
                    $suggestedSource = $candidate['source'];
                    break;
                }
            }

            // الاقتراح القديم عبر رقم الملف (relation ثم internal)
            $fileSuggestion = $this->findGuardianByFile($s);
            if ($suggested === null && $fileSuggestion !== null) {
                $suggested = $fileSuggestion;
                $suggestedSource = 'file_number';
            }

            if ($suggested === null && $dataGuardian !== null) {
                $suggested = $this->formatGuardianSuggestion($dataGuardian);
                $suggestedSource = 'guardian_identity';
            }

            if ($suggested === null && $deadSuggestion !== null) {
                $suggested = $deadSuggestion;
                $suggestedSource = 'dead_people';
            }

            // قابلية الإصلاح التلقائي تُحسب بمنطق الإصلاح الحالي فقط
            $isAutoFixable = $dataGuardian !== null || $fileSuggestion !== null || $deadSuggestion !== null;
            if ($isAutoFixable) {
                $autoFixable++;
            }

            $items[] = [
                'sponsorship_id' => (int) $s->id,
                'orphan_name' => trim((string) $s->orphan_name),
                'identity_number' => $orphanIdentity,
                'guardian_name' => trim((string) $s->guardian_name),
                'guardian_identity_number' => $guardianIdentity,
                'internal_file_number' => $internalFile,
                'relation_id_number' => $relationFile,
                'person_type' => trim((string) $s->person_type),
                'status' => $status,
                'status_ar' => $statusAr,
                'link_source' => $relationKey !== '' ? 'relation' : ($internalKey !== '' ? 'internal' : 'none'),
                'guardian_data_file' => $dataGuardianFile,
                'orphan_re_people_guardian_file' => $rePeopleGuardianFile,
                'orphan_in_re_people' => $rePeopleEntry !== null,
                'orphan_re_people_linked' => $rePeopleGuardianFile !== '',
                'auto_fixable' => $isAutoFixable,
                'suggested_source' => $suggestedSource,
                'suggested_guardian' => $suggested,
            ];
        }

        return [
            'total' => count($items),
            'empty_identity' => $counters['empty_identity'],
            'identity_not_found' => $counters['identity_not_found'],
            'file_mismatch' => $counters['file_mismatch'],
            'identity_belongs_to_other_file' => $counters['identity_belongs_to_other_file'],
            'guardian_file_missing' => $counters['guardian_file_missing'],
            'auto_fixable' => $autoFixable,
            'needs_manual' => count($items) - $autoFixable,
            'items' => $items,
        ];
    }

    /**
     * توحيد رقم الملف للمقارنة (إزالة الأصفار البادئة مع الحفاظ على الصفر المفرد).
     */
    private function fileKey(string $file): string
    {
        $file = trim($file);

        if ($file === '') {
            return '';
        }

        if (ctype_digit($file)) {
            $unpadded = ltrim($file, '0');

            return $unpadded === '' ? '0' : $unpadded;
        }

        return $file;
    }

    /**
     * إيجاد أحدث سجل معيل في جدول data عبر رقم الملف (مع صيغ الأصفار).
     */
    private function findGuardianDataByFile(string $file): ?array
    {
        $file = trim($file);

        if ($file === '') {
            return null;
        }

        $candidates = [$file];

        if (ctype_digit($file)) {
            $unpadded = ltrim($file, '0');
            $unpadded = $unpadded === '' ? '0' : $unpadded;
            $candidates = array_values(array_unique([
                $file,
                $unpadded,
                str_pad($unpadded, 6, '0', STR_PAD_LEFT),
            ]));
        }

        $row = DB::table('data')
            ->whereIn('file_id_number', $candidates)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $row ? $this->formatGuardianSuggestion($row) : null;
    }

    /**
     * تجهيز بيانات المعيل المقترح للعرض.
     */
    private function formatGuardianSuggestion(object $row): array
    {
        return [
            'file_id_number' => trim((string) ($row->file_id_number ?? '')),
            'data_id_number' => trim((string) ($row->data_id_number ?? '')),
            'full_name' => trim(implode(' ', array_filter([
                $row->data_first_name ?? '',
                $row->data_father_name ?? '',
                $row->data_grand_father_name ?? '',
                $row->data_family_name ?? '',
            ]))),
        ];
    }

    /**
     * إيجاد معيل مقترح من جدول data عبر رقم الملف (relation ثم internal).
     */
    private function findGuardianByFile(object $sponsorship): ?array
    {
        foreach ([(string) $sponsorship->relation_id_number, (string) $sponsorship->internal_file_number] as $fileCandidate) {
            $fileCandidate = trim($fileCandidate);

            if ($fileCandidate === '') {
                continue;
            }

            $row = DB::table('data')
                ->where('file_id_number', $fileCandidate)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            if ($row) {
                return $this->formatGuardianSuggestion($row);
            }
        }

        return null;
    }
}
