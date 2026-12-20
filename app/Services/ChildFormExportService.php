<?php

namespace App\Services;

use App\Models\Data;
use App\Models\DeadPepole;
use App\Models\GuardianBankAccount;
use App\Models\RePeople;
use App\Support\DeceasedExportStyles;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ChildFormExportService
{
    private const TEMPLATE_RELATIVE_PATH = 'templates/child_form_template.xlsx';
    private const TEMPLATE_NUMBERED_ROWS = 50;
    private const NOTES_BLOCK_ROW = 53;
    private const DATA_START_ROW = 3;
    private const EXTRA_BANNER_TITLE = 'بيانات الكفالة';
    private const FIRST_EXTRA_COLUMN = 26; // Z

    private const PORTAL_FIELD_KEYS = [
        'field_mother_status',
        'field_living_mother_first_name',
        'field_living_mother_second_name',
        'field_living_mother_third_name',
        'field_living_mother_last_name',
        'field_living_mother_id',
        'field_mother_first_name',
        'field_mother_second_name',
        'field_mother_third_name',
        'field_mother_last_name',
        'field_mother_id',
        'field_data_phone_number',
        'field_health_status',
    ];

    private const MOTHER_STATUS_ALIVE = 'alive';
    private const MOTHER_STATUS_DECEASED = 'deceased';

    private array $rePeople = [];
    private array $fileRecords = [];
    private array $guardianById = [];
    private array $deadPeopleByFile = [];
    private array $deadPeopleByMotherId = [];
    private array $knownMotherIdCandidates = [];
    private array $bankAccounts = [];
    private array $portalBySponsorship = [];
    private array $portalByFile = [];
    private array $portalByIdentity = [];
    private array $relations = [];
    private array $bankNames = [];
    private array $healthStatuses = [];
    private array $deathReasons = [];

    /**
     * بناء ملف Excel بصيغة استمارة الطفل (القالب A–Y) مع أعمدة إضافية بعد Y.
     *
     * @param iterable $sponsorships مجموعة نماذج Sponsorship
     * @param array $extraColumns تعريف الأعمدة الإضافية ['key' => ['title' => ..., 'callback' => fn($s)]]
     */
    public function generate($sponsorships, array $extraColumns = []): Spreadsheet
    {
        $templatePath = public_path(self::TEMPLATE_RELATIVE_PATH);
        if (!is_file($templatePath)) {
            throw new \RuntimeException('ملف القالب غير موجود: ' . $templatePath);
        }

        $rows = $sponsorships instanceof Collection ? $sponsorships : collect($sponsorships);

        $this->loadContext($rows);

        $spreadsheet = IOFactory::load($templatePath);
        $sheet = $spreadsheet->getActiveSheet();

        $count = $rows->count();

        if ($count > self::TEMPLATE_NUMBERED_ROWS) {
            $extraRows = $count - self::TEMPLATE_NUMBERED_ROWS;
            $sheet->insertNewRowBefore(self::NOTES_BLOCK_ROW, $extraRows);
            $lastInsertedRow = self::NOTES_BLOCK_ROW + $extraRows - 1;
            $sheet->duplicateStyle($sheet->getStyle('A52:Y52'), 'A' . self::NOTES_BLOCK_ROW . ':Y' . $lastInsertedRow);
        }

        $lastDataRow = self::DATA_START_ROW + $count - 1;

        $this->writeExtraHeaders($sheet, $extraColumns);

        // كل صف مكفول واحد، فحالة الوفاة تُقرأ من هويته في عمود B فقط؛
        // تلوين بأم أو معيل أو صاحب حساب متوفى يجعل حيّاً يبدو متوفى.
        $labels = DeceasedIdentityIndex::fullLabels();
        $tinter = new DeceasedExportStyles(
            $sheet,
            ['B'],
            Coordinate::stringFromColumnIndex(25 + count($extraColumns))
        );

        $rowNumber = self::DATA_START_ROW;
        $index = 1;
        foreach ($rows as $sponsorship) {
            $values = array_merge(
                [$index],
                $this->templateValues($sponsorship),
                $this->extraValues($sponsorship, $extraColumns)
            );
            $sheet->fromArray($values, null, 'A' . $rowNumber, true);
            $tinter->decorate($values, $rowNumber, $labels);
            $rowNumber++;
            $index++;
        }

        $tinter->flush();

        $this->forceTextCells($sheet, $lastDataRow, $extraColumns);

        foreach (['B', 'J', 'M', 'U', 'X', 'Y'] as $column) {
            if ($lastDataRow >= self::DATA_START_ROW) {
                $sheet->getStyle($column . self::DATA_START_ROW . ':' . $column . $lastDataRow)
                    ->getNumberFormat()->setFormatCode('@');
            }
        }

        return $spreadsheet;
    }

    /**
     * اسم البنك النصي للحساب المفعّل (check_account=1) الخاص بالكفالة.
     */
    public function bankNameFor($sponsorship): ?string
    {
        $account = $this->bankAccountFor($sponsorship);
        if (!$account) {
            return null;
        }

        $bankName = $account->bank_name;
        if ($bankName === null || $bankName === '') {
            return null;
        }

        if (is_numeric($bankName) && isset($this->bankNames[(int) $bankName])) {
            return $this->bankNames[(int) $bankName];
        }

        return (string) $bankName;
    }

    /**
     * الحالة الصحية للمكفول: re_people أولاً ثم قيمة النموذج المحفوظة في portal.
     */
    public function healthStatusFor($sponsorship): ?string
    {
        $record = $this->orphanRecord($sponsorship);

        return $this->healthStatusText($record->person_health_status ?? null)
            ?? $this->healthStatusText($this->portalValue($sponsorship, 'field_health_status'));
    }

    /**
     * وصف الحالة الصحية للمكفول، وملاحظات الفرد بديلاً عنه عند فراغه.
     */
    public function healthDescriptionFor($sponsorship): ?string
    {
        $record = $this->orphanRecord($sponsorship);
        if (!$record) {
            return null;
        }

        return $this->stringOrNull($record->person_health_note)
            ?? $this->stringOrNull($record->person_note);
    }

    /**
     * معرّف الكتالوج يُترجم إلى وصفه، أما النص الحر فيُترك كما هو.
     */
    private function healthStatusText($value): ?string
    {
        $value = $this->stringOrNull($value);
        if ($value === null) {
            return null;
        }

        if (!is_numeric($value)) {
            return $value;
        }

        return $this->stringOrNull($this->healthStatuses[(int) $value] ?? null);
    }

    /**
     * اسم الأب المتوفى الرباعي من سجل الوفيات.
     */
    public function deceasedFatherNameFor($sponsorship): ?string
    {
        $dead = $this->deadPeopleFor($sponsorship);

        return $this->formatFullName(
            $dead->father_first_name ?? null,
            $dead->father_second_name ?? null,
            $dead->father_third_name ?? null,
            $dead->father_last_name ?? null
        );
    }

    /**
     * هوية الأب المتوفى؛ الصفر قيمته الافتراضية في القاعدة وليس هوية.
     */
    public function deceasedFatherIdFor($sponsorship): ?string
    {
        return $this->nonZeroIdentityOrNull($this->deadPeopleFor($sponsorship)?->father_id ?? null);
    }

    public function deceasedFatherDeathDateFor($sponsorship): ?string
    {
        return $this->deathDateText($this->deadPeopleFor($sponsorship)?->father_death_date ?? null);
    }

    public function deceasedFatherDeathReasonFor($sponsorship): ?string
    {
        return $this->deathReasonText($this->deadPeopleFor($sponsorship)?->father_death_reason ?? null);
    }

    public function deceasedMotherDeathDateFor($sponsorship): ?string
    {
        return $this->deathDateText($this->deadPeopleFor($sponsorship)?->mother_death_date ?? null);
    }

    public function deceasedMotherDeathReasonFor($sponsorship): ?string
    {
        return $this->deathReasonText($this->deadPeopleFor($sponsorship)?->mother_death_reason ?? null);
    }

    private function deathDateText($value): ?string
    {
        $value = $this->stringOrNull($value);
        if ($value === null) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * معرّف سبب الوفاة يُترجم إلى وصفه، أما النص الحر فيُترك كما هو.
     */
    private function deathReasonText($value): ?string
    {
        $value = $this->stringOrNull($value);
        if ($value === null) {
            return null;
        }

        if (!is_numeric($value)) {
            return $value;
        }

        return $this->stringOrNull($this->deathReasons[(int) $value] ?? null);
    }

    /**
     * منع تحويل أرقام الهوية/الآيبان إلى أرقام علمية: خلايا نصية صريحة.
     */
    private function forceTextCells($sheet, int $lastDataRow, array $extraColumns): void
    {
        if ($lastDataRow < self::DATA_START_ROW) {
            return;
        }

        $columns = ['B', 'J', 'M', 'U', 'X', 'Y'];
        $extraCount = count($extraColumns);
        for ($i = 0; $i < $extraCount; $i++) {
            $columns[] = Coordinate::stringFromColumnIndex(self::FIRST_EXTRA_COLUMN + $i);
        }

        for ($row = self::DATA_START_ROW; $row <= $lastDataRow; $row++) {
            foreach ($columns as $column) {
                $cell = $sheet->getCell($column . $row);
                $value = $cell->getValue();
                if ($value !== null) {
                    $cell->setValueExplicit((string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
        }
    }

    private function writeExtraHeaders($sheet, array $extraColumns): void
    {
        if (empty($extraColumns)) {
            return;
        }

        $firstExtra = self::FIRST_EXTRA_COLUMN;
        $lastExtra = $firstExtra + count($extraColumns) - 1;
        $from = Coordinate::stringFromColumnIndex($firstExtra);
        $to = Coordinate::stringFromColumnIndex($lastExtra);

        $sheet->mergeCells($from . '1:' . $to . '1');
        $sheet->setCellValue($from . '1', self::EXTRA_BANNER_TITLE);

        $columnIndex = $firstExtra;
        foreach ($extraColumns as $definition) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($columnIndex) . '2', $definition['title']);
            $columnIndex++;
        }

        $headerStyle = [
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '009EF7'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];

        $sheet->getStyle($from . '1:' . $to . '1')->applyFromArray($headerStyle);
        $sheet->getStyle($from . '2:' . $to . '2')->applyFromArray($headerStyle);

        for ($i = $firstExtra; $i <= $lastExtra; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
    }

    private function loadContext($rows): void
    {
        $this->rePeople = [];
        $this->fileRecords = [];
        $this->guardianById = [];
        $this->deadPeopleByFile = [];
        $this->deadPeopleByMotherId = [];
        $this->knownMotherIdCandidates = [];
        $this->bankAccounts = [];
        $this->portalBySponsorship = [];
        $this->portalByFile = [];
        $this->portalByIdentity = [];
        $this->relations = [];
        $this->bankNames = [];
        $this->healthStatuses = [];
        $this->deathReasons = [];

        foreach ($rows->chunk(500) as $chunk) {
            $identities = $chunk->pluck('identity_number')->filter()->unique()->values()->all();
            $guardianIdentities = $chunk->pluck('guardian_identity_number')->filter()->unique()->values()->all();
            $fileIds = collect($chunk->pluck('relation_id_number'))
                ->merge($chunk->pluck('internal_file_number'))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $sponsorshipIds = $chunk->pluck('id')->all();
            $knownIdentities = collect($identities)->merge($guardianIdentities)->filter()->unique()->values()->all();

            if ($identities) {
                RePeople::whereIn('person_id', $identities)->get()->each(function ($record) {
                    $this->rePeople[(string) $record->person_id] = $record;
                });
            }

            if ($fileIds) {
                Data::whereIn('file_id_number', $fileIds)->get()->each(function ($record) {
                    $this->fileRecords[(string) $record->file_id_number] = $record;
                });
            }

            if ($guardianIdentities) {
                Data::whereIn('data_id_number', $guardianIdentities)->get()->each(function ($record) {
                    $this->guardianById[(string) $record->data_id_number] = $record;
                });
            }

            $deceasedMotherIdentities = $chunk
                ->filter(fn ($sponsorship) => $this->isDeceasedMotherSponsorship($sponsorship))
                ->pluck('identity_number')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $this->loadDeadPeople(
                array_values(array_unique(array_merge($fileIds, $deceasedMotherIdentities))),
                []
            );
            $this->loadPortalRows($sponsorshipIds, $fileIds, $knownIdentities);

            $motherIdCandidates = $this->knownMotherLookupKeys();
            if ($motherIdCandidates) {
                $this->loadPortalRows([], [], $motherIdCandidates);
                $this->loadDeadPeople([], $motherIdCandidates);
            }

            if ($fileIds && Schema::hasTable('guardian_bank_accounts')) {
                GuardianBankAccount::whereIn('guardian_registration', $fileIds)
                    ->where('check_account', 1)
                    ->orderBy('id')
                    ->get()
                    ->each(function ($record) {
                        $key = (string) $record->guardian_registration;
                        if (!isset($this->bankAccounts[$key])) {
                            $this->bankAccounts[$key] = $record;
                        }
                    });
            }

            $relationshipIds = collect($this->fileRecords)
                ->pluck('data_relationship')
                ->merge(collect($this->guardianById)->pluck('data_relationship'))
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($relationshipIds && Schema::hasTable('category_of_relations')) {
                DB::table('category_of_relations')
                    ->whereIn('id', $relationshipIds)
                    ->get()
                    ->each(function ($record) {
                        $this->relations[(int) $record->id] = $record->attribute;
                    });
            }

            if (Schema::hasTable('bank_names')) {
                DB::table('bank_names')->get()->each(function ($record) {
                    $this->bankNames[(int) $record->id] = $record->description;
                });
            }

            if (Schema::hasTable('health_statuses')) {
                DB::table('health_statuses')->get()->each(function ($record) {
                    $this->healthStatuses[(int) $record->id] = $record->description;
                });
            }

            if (Schema::hasTable('death_reasons')) {
                DB::table('death_reasons')->get()->each(function ($record) {
                    $this->deathReasons[(int) $record->id] = $record->description;
                });
            }
        }

        Log::info('ChildFormExportService: context loaded', [
            'rows' => $rows->count(),
            're_people' => count($this->rePeople),
            'data_records' => count($this->fileRecords) + count($this->guardianById),
            'dead_people' => count($this->deadPeopleByFile) + count($this->deadPeopleByMotherId),
            'bank_accounts' => count($this->bankAccounts),
            'portal_rows' => count($this->portalBySponsorship) + count($this->portalByFile) + count($this->portalByIdentity),
        ]);
    }

    private function loadPortalRows(array $sponsorshipIds, array $fileIds, array $identities): void
    {
        $table = 'portal_general_registration_field_values';
        if (!Schema::hasTable($table)) {
            return;
        }

        $hasSponsorship = $sponsorshipIds && Schema::hasColumn($table, 'sponsorship_id');
        $hasFile = $fileIds && Schema::hasColumn($table, 'file_id_number');
        $hasIdentity = $identities && Schema::hasColumn($table, 'identity_number');

        if (!$hasSponsorship && !$hasFile && !$hasIdentity) {
            return;
        }

        $columns = ['id', 'field_key', 'field_value'];
        if ($hasSponsorship) {
            $columns[] = 'sponsorship_id';
        }
        if ($hasFile) {
            $columns[] = 'file_id_number';
        }
        if ($hasIdentity) {
            $columns[] = 'identity_number';
        }

        $sponsorshipLookup = array_values(array_unique(array_map('strval', $sponsorshipIds)));
        $fileLookup = $this->lookupKeys($fileIds);
        $identityLookup = $this->lookupKeys($identities);

        $query = DB::table($table)
            ->whereIn('field_key', self::PORTAL_FIELD_KEYS)
            ->where(function ($query) use (
                $hasSponsorship,
                $hasFile,
                $hasIdentity,
                $sponsorshipLookup,
                $fileLookup,
                $identityLookup
            ): void {
                if ($hasSponsorship) {
                    $query->orWhereIn('sponsorship_id', $sponsorshipLookup);
                }
                if ($hasFile) {
                    $query->orWhereIn('file_id_number', $fileLookup);
                }
                if ($hasIdentity) {
                    $query->orWhereIn('identity_number', $identityLookup);
                }
            });

        if (Schema::hasColumn($table, 'updated_at')) {
            $query->orderBy('updated_at');
        }
        $query->orderBy('id');

        $query->get($columns)->each(function ($record): void {
            $this->rememberPortalRecord($record);
        });
    }

    private function rememberPortalRecord(object $record): void
    {
        $fieldKey = $this->stringOrNull($record->field_key ?? null);
        if ($fieldKey === null) {
            return;
        }

        $value = $record->field_value ?? null;
        $sponsorshipId = $record->sponsorship_id ?? null;

        if ($sponsorshipId !== null && $sponsorshipId !== '') {
            $this->portalBySponsorship[(string) $sponsorshipId][$fieldKey] = $value;
        }

        $fileKey = $this->normalizeKey($record->file_id_number ?? null);
        if ($fileKey !== '') {
            $this->portalByFile[$fileKey][$fieldKey] = $value;
        }

        $identityKey = $this->normalizeKey($record->identity_number ?? null);
        if ($identityKey !== '') {
            $this->portalByIdentity[$identityKey][$fieldKey] = $value;
        }

        if (in_array($fieldKey, ['field_mother_id', 'field_living_mother_id'], true)) {
            $rawValue = $this->stringOrNull($value);
            if ($rawValue !== null) {
                $this->knownMotherIdCandidates[$rawValue] = $rawValue;
                $normalized = $this->normalizeKey($rawValue);
                if ($normalized !== '') {
                    $this->knownMotherIdCandidates[$normalized] = $normalized;
                }
            }
        }
    }

    private function loadDeadPeople(array $fileIds, array $motherIds): void
    {
        if (!Schema::hasTable('dead_people')) {
            return;
        }

        $hasFile = $fileIds && Schema::hasColumn('dead_people', 're_file_id');
        $hasMotherId = $motherIds && Schema::hasColumn('dead_people', 'mother_id');

        if (!$hasFile && !$hasMotherId) {
            return;
        }

        $fileLookup = $this->lookupKeys($fileIds);
        $motherLookup = $this->lookupKeys($motherIds);

        $query = DeadPepole::query()
            ->where(function ($query) use ($hasFile, $hasMotherId, $fileLookup, $motherLookup): void {
                if ($hasFile) {
                    $query->orWhereIn('re_file_id', $fileLookup);
                }
                if ($hasMotherId) {
                    $query->orWhereIn('mother_id', $motherLookup);
                }
            });

        if (Schema::hasColumn('dead_people', 'updated_at')) {
            $query->orderByDesc('updated_at');
        }
        if (Schema::hasColumn('dead_people', 'id')) {
            $query->orderByDesc('id');
        }

        $query->get()->each(function ($record): void {
            $this->rememberDeadPeopleRecord($record);
        });
    }

    private function rememberDeadPeopleRecord(DeadPepole $record): void
    {
        $fileKey = $this->normalizeKey($record->re_file_id ?? null);
        $motherKey = $this->normalizeKey($record->mother_id ?? null);
        $hasData = $this->deadRecordHasMotherData($record);

        if ($motherKey !== '') {
            $this->knownMotherIdCandidates[$motherKey] = $motherKey;
            $existing = $this->deadPeopleByMotherId[$motherKey] ?? null;
            if ($existing === null || (!$this->deadRecordHasMotherData($existing) && $hasData)) {
                $this->deadPeopleByMotherId[$motherKey] = $record;
            }
        }

        if ($fileKey !== '') {
            $existing = $this->deadPeopleByFile[$fileKey] ?? null;
            if ($existing === null || (!$this->deadRecordHasMotherData($existing) && $hasData)) {
                $this->deadPeopleByFile[$fileKey] = $record;
            }
        }
    }

    private function knownMotherLookupKeys(): array
    {
        return array_values(array_unique(array_filter(
            $this->knownMotherIdCandidates,
            fn ($value) => $this->stringOrNull($value) !== null
        )));
    }

    private function lookupKeys(array $values): array
    {
        $keys = [];
        foreach ($values as $value) {
            $raw = $this->stringOrNull($value);
            if ($raw === null) {
                continue;
            }

            $keys[$raw] = $raw;
            $normalized = $this->normalizeKey($raw);
            if ($normalized !== '') {
                $keys[$normalized] = $normalized;
            }
        }

        return array_values($keys);
    }

    private function normalizeKey($value): string
    {
        $value = $this->stringOrNull($value) ?? '';
        if ($value === '') {
            return '';
        }

        if (ctype_digit($value)) {
            $value = ltrim($value, '0');
            if ($value === '') {
                $value = '0';
            }
        }

        return $value;
    }

    private function normalizedUniqueKeys(array $values): array
    {
        $keys = [];
        foreach ($values as $value) {
            $normalized = $this->normalizeKey($value);
            if ($normalized !== '') {
                $keys[$normalized] = $normalized;
            }
        }

        return array_values($keys);
    }

    /**
     * قيم الأعمدة B–Y بالترتيب (بعد عمود الترقيم A).
     */
    private function templateValues($sponsorship): array
    {
        return [
            $this->stringOrNull($sponsorship->identity_number),                                // B رقم الهوية
            $this->orphanNamePart($sponsorship, 1),                                            // C الاسم الأول
            $this->orphanNamePart($sponsorship, 2),                                            // D اسم الأب
            $this->orphanNamePart($sponsorship, 3),                                            // E اسم الجد
            $this->orphanNamePart($sponsorship, 4),                                            // F اسم العائلة
            $this->birthDate($sponsorship),                                                    // G تاريخ الميلاد
            $this->genderText($sponsorship),                                                   // H الجنس
            $this->motherQuartName($sponsorship),                                              // I الاسم الرباعي (أم)
            $this->motherId($sponsorship),                                                     // J رقم هوية الأم
            $this->motherAlive($sponsorship),                                                  // K على قيد الحياة؟
            $this->guardianQuartName($sponsorship),                                            // L الاسم الرباعي (معيل)
            $this->stringOrNull($sponsorship->guardian_identity_number),                       // M رقم الهوية (معيل)
            $this->guardianRelation($sponsorship),                                             // N صلة القرابة
            $this->dependentsCount($sponsorship),                                              // O عدد من يعيلهم
            $this->guardianField($sponsorship, 'data_phone_number')                            // P رقم الهاتف
                ?: $this->portalValue($sponsorship, 'field_data_phone_number')
                ?: null,
            $this->guardianField($sponsorship, 'data_alt_phone_number'),                       // Q رقم الهاتف احتياط
            $this->guardianField($sponsorship, 'data_address_before_displacement'),            // R العنوان السابق
            $this->guardianField($sponsorship, 'data_current_address'),                        // S العنوان الحالي مفصلاً
            $this->bankField($sponsorship, 're_guardian_name'),                                // T اسم صاحب الحساب
            $this->bankField($sponsorship, 'person_owner_identity_number'),                    // U هوية صاحب الحساب
            null,                                                                              // V رقم الحساب (لا مصدر له)
            $this->bankField($sponsorship, 're_phone_number'),                                 // W رقم الجوال
            $this->bankField($sponsorship, 'iban_shekel'),                                     // X الايبان شيكل
            $this->bankField($sponsorship, 'iban_usd'),                                        // Y الايبان دولار
        ];
    }

    private function extraValues($sponsorship, array $extraColumns): array
    {
        $values = [];
        foreach ($extraColumns as $definition) {
            $values[] = $definition['callback']($sponsorship);
        }

        return $values;
    }

    private function orphanRecord($sponsorship): ?RePeople
    {
        $identity = $sponsorship->identity_number;
        if ($identity === null || $identity === '') {
            return null;
        }

        return $this->rePeople[(string) $identity] ?? null;
    }

    private function orphanNamePart($sponsorship, int $position)
    {
        $record = $this->orphanRecord($sponsorship);
        if ($record) {
            $map = [1 => 'first_name', 2 => 'second_name', 3 => 'third_name', 4 => 'last_name'];
            $value = trim((string) ($record->{$map[$position]} ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        $orphanName = trim((string) ($sponsorship->orphan_name ?? ''));
        if ($orphanName === '') {
            return null;
        }

        $parts = preg_split('/\s+/u', $orphanName) ?: [];

        return $parts[$position - 1] ?? null;
    }

    private function birthDate($sponsorship)
    {
        if ($sponsorship->sponsored_birth_date) {
            return $sponsorship->sponsored_birth_date->format('Y-m-d');
        }

        $record = $this->orphanRecord($sponsorship);
        if ($record && $record->person_birth_date) {
            try {
                return \Illuminate\Support\Carbon::parse((string) $record->person_birth_date)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function genderText($sponsorship)
    {
        $record = $this->orphanRecord($sponsorship);
        if (!$record) {
            return null;
        }

        return match ((int) $record->person_gender) {
            1 => 'ذكر',
            2 => 'أنثى',
            default => null,
        };
    }

    private function motherQuartName($sponsorship)
    {
        $portal = $this->portalFor($sponsorship);
        $status = $this->resolveMotherStatus($sponsorship, $portal);
        $motherIsGuardian = $this->guardianIsMother($sponsorship);

        if ($status === self::MOTHER_STATUS_ALIVE) {
            $name = $this->formatFullName(
                $portal['field_living_mother_first_name'] ?? null,
                $portal['field_living_mother_second_name'] ?? null,
                $portal['field_living_mother_third_name'] ?? null,
                $portal['field_living_mother_last_name'] ?? null
            );

            if ($name !== null) {
                return $name;
            }

            return $motherIsGuardian ? $this->guardianQuartName($sponsorship) : null;
        }

        if ($status === self::MOTHER_STATUS_DECEASED) {
            $dead = $this->deadPeopleFor($sponsorship, $portal);
            if ($dead) {
                $name = $this->formatFullName(
                    $dead->mother_first_name ?? null,
                    $dead->mother_second_name ?? null,
                    $dead->mother_third_name ?? null,
                    $dead->mother_last_name ?? null
                );

                if ($name !== null) {
                    return $name;
                }
            }

            return $this->formatFullName(
                $portal['field_mother_first_name'] ?? null,
                $portal['field_mother_second_name'] ?? null,
                $portal['field_mother_third_name'] ?? null,
                $portal['field_mother_last_name'] ?? null
            );
        }

        return null;
    }

    private function motherId($sponsorship)
    {
        $portal = $this->portalFor($sponsorship);
        $status = $this->resolveMotherStatus($sponsorship, $portal);
        $motherIsGuardian = $this->guardianIsMother($sponsorship);
        $guardianIdentity = $motherIsGuardian ? $this->guardianIdentityNumber($sponsorship) : null;

        if ($status === self::MOTHER_STATUS_ALIVE) {
            return $this->stringOrNull($portal['field_living_mother_id'] ?? null)
                ?: $this->stringOrNull($portal['field_mother_id'] ?? null)
                ?: $guardianIdentity;
        }

        if ($status === self::MOTHER_STATUS_DECEASED) {
            $dead = $this->deadPeopleFor($sponsorship, $portal);
            $identity = $this->stringOrNull($dead->mother_id ?? null)
                ?: $this->stringOrNull($portal['field_mother_id'] ?? null)
                ?: $guardianIdentity;

            if ($identity === null && $this->isDeceasedMotherSponsorship($sponsorship)) {
                $identity = $this->stringOrNull($sponsorship->identity_number);
            }

            return $identity;
        }

        return null;
    }

    private function motherAlive($sponsorship)
    {
        return match ($this->resolveMotherStatus($sponsorship, $this->portalFor($sponsorship))) {
            self::MOTHER_STATUS_ALIVE => 'نعم',
            self::MOTHER_STATUS_DECEASED => 'لا',
            default => null,
        };
    }

    private function resolveMotherStatus($sponsorship, array $portal): ?string
    {
        $status = $this->normalizeMotherStatus($portal['field_mother_status'] ?? null);
        if ($status !== null) {
            return $status;
        }

        // كون المعيل هو الأم دليل على حياتها يسبق استنتاج سجل الوفيات، ما لم تكن الكفالة مسجّلة بأم متوفاة.
        if ($this->guardianIsMother($sponsorship) && !$this->isDeceasedMotherSponsorship($sponsorship)) {
            return self::MOTHER_STATUS_ALIVE;
        }

        $dead = $this->deadPeopleFor($sponsorship, $portal);
        if ($dead && $this->deadRecordHasMotherData($dead)) {
            return self::MOTHER_STATUS_DECEASED;
        }

        if ($this->hasPortalValue($portal, [
            'field_living_mother_first_name',
            'field_living_mother_second_name',
            'field_living_mother_third_name',
            'field_living_mother_last_name',
            'field_living_mother_id',
        ])) {
            return self::MOTHER_STATUS_ALIVE;
        }

        if ($this->hasPortalValue($portal, [
            'field_mother_first_name',
            'field_mother_second_name',
            'field_mother_third_name',
            'field_mother_last_name',
            'field_mother_id',
        ])) {
            return self::MOTHER_STATUS_DECEASED;
        }

        return null;
    }

    private function normalizeMotherStatus($value): ?string
    {
        $value = $this->stringOrNull($value);
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower($value, 'UTF-8');
        $normalized = str_replace(['آ', 'أ', 'إ', 'ٱ'], 'ا', $normalized);
        $normalized = str_replace('ى', 'ي', $normalized);
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $normalized));

        if (in_array($normalized, ['حية', 'حى', 'حي', 'على قيد الحياة', 'alive', '1'], true)) {
            return self::MOTHER_STATUS_ALIVE;
        }

        if (in_array($normalized, ['متوفية', 'متوفاه', 'متوفى', 'متوفيه', 'dead', 'deceased', '0'], true)) {
            return self::MOTHER_STATUS_DECEASED;
        }

        return null;
    }

    private function hasPortalValue(array $portal, array $keys): bool
    {
        foreach ($keys as $key) {
            if ($this->stringOrNull($portal[$key] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    private function deadRecordHasMotherData(?DeadPepole $record): bool
    {
        if (!$record) {
            return false;
        }

        return $this->hasPortalValue([
            'first' => $record->mother_first_name ?? null,
            'second' => $record->mother_second_name ?? null,
            'third' => $record->mother_third_name ?? null,
            'last' => $record->mother_last_name ?? null,
            // صفر هو القيمة الافتراضية للعمود في القاعدة، وليس هوية حقيقية.
            'id' => $this->nonZeroIdentityOrNull($record->mother_id ?? null),
        ], ['first', 'second', 'third', 'last', 'id']);
    }

    private function nonZeroIdentityOrNull($value): ?string
    {
        $value = $this->stringOrNull($value);

        return $value === null || (bool) preg_match('/^0+$/u', $value) ? null : $value;
    }

    private function guardianIsMother($sponsorship): bool
    {
        $record = $this->guardianRecord($sponsorship);
        if (!$record) {
            return false;
        }

        $relationshipId = $record->data_relationship;
        if ($relationshipId !== null && $relationshipId !== '' && (string) (int) $relationshipId === '1') {
            return true;
        }

        $relationshipText = $this->relations[(int) $relationshipId] ?? null;

        return in_array($this->stringOrNull($relationshipText), ['أم', 'الأم', 'والدة'], true);
    }

    private function guardianIdentityNumber($sponsorship): ?string
    {
        $record = $this->guardianRecord($sponsorship);

        return $this->stringOrNull($sponsorship->guardian_identity_number)
            ?: $this->stringOrNull($record?->data_id_number);
    }

    private function isDeceasedMotherSponsorship($sponsorship): bool
    {
        return mb_strtolower(trim((string) ($sponsorship->person_type ?? '')), 'UTF-8') === 'deceased_mother';
    }

    private function guardianRecord($sponsorship): ?Data
    {
        $relationId = $sponsorship->relation_id_number;
        if ($relationId !== null && $relationId !== '' && isset($this->fileRecords[(string) $relationId])) {
            return $this->fileRecords[(string) $relationId];
        }

        $internalId = $sponsorship->internal_file_number;
        if ($internalId !== null && $internalId !== '' && isset($this->fileRecords[(string) $internalId])) {
            return $this->fileRecords[(string) $internalId];
        }

        $guardianIdentity = $sponsorship->guardian_identity_number;
        if ($guardianIdentity !== null && $guardianIdentity !== '' && isset($this->guardianById[(string) $guardianIdentity])) {
            return $this->guardianById[(string) $guardianIdentity];
        }

        return null;
    }

    private function guardianQuartName($sponsorship)
    {
        $record = $this->guardianRecord($sponsorship);
        $quart = null;

        if ($record) {
            $quart = $this->formatFullName(
                $record->data_first_name,
                $record->data_father_name,
                $record->data_grand_father_name,
                $record->data_family_name
            );
        }

        return $quart ?: $this->stringOrNull($sponsorship->guardian_name);
    }

    private function guardianRelation($sponsorship)
    {
        $record = $this->guardianRecord($sponsorship);
        if (!$record || $record->data_relationship === null || $record->data_relationship === '') {
            return null;
        }

        return $this->relations[(int) $record->data_relationship] ?? null;
    }

    private function dependentsCount($sponsorship)
    {
        $record = $this->guardianRecord($sponsorship);
        if (!$record) {
            return null;
        }

        $individuals = (int) ($record->data_number_of_individuals ?? 0);
        $childrenSum = (int) ($record->data_number_female ?? 0) + (int) ($record->data_number_mail ?? 0);

        if ($individuals - $childrenSum === 1 && $childrenSum > 0) {
            return $childrenSum;
        }

        if ($individuals > 0) {
            return $individuals;
        }

        if ($childrenSum > 0) {
            return $childrenSum;
        }

        return null;
    }

    private function guardianField($sponsorship, string $field)
    {
        $record = $this->guardianRecord($sponsorship);
        if (!$record) {
            return null;
        }

        return $this->stringOrNull($record->{$field} ?? null);
    }

    private function bankAccountFor($sponsorship): ?GuardianBankAccount
    {
        $fileId = $sponsorship->relation_id_number ?: $sponsorship->internal_file_number;
        if ($fileId === null || $fileId === '') {
            return null;
        }

        return $this->bankAccounts[(string) $fileId] ?? null;
    }

    private function bankField($sponsorship, string $field)
    {
        $account = $this->bankAccountFor($sponsorship);
        if (!$account) {
            return null;
        }

        return $this->stringOrNull($account->{$field} ?? null);
    }

    private function portalFor($sponsorship): array
    {
        $portal = [];

        $merge = function (array $incoming) use (&$portal): void {
            $portal = $this->mergeMissingPortalValues($portal, $incoming);
        };

        $merge($this->portalBySponsorship[(string) $sponsorship->id] ?? []);

        $fileKeys = $this->normalizedUniqueKeys([
            $sponsorship->relation_id_number,
            $sponsorship->internal_file_number,
        ]);
        foreach ($fileKeys as $fileKey) {
            $merge($this->portalByFile[$fileKey] ?? []);
        }

        $initialMotherKeys = $this->portalMotherIdentityKeys($portal);

        $guardianIdentityKey = '';
        if ($this->guardianIsMother($sponsorship)) {
            $guardianIdentityKey = $this->normalizeKey($this->guardianIdentityNumber($sponsorship));
            if ($guardianIdentityKey !== '') {
                $initialMotherKeys = array_merge(
                    $initialMotherKeys,
                    $this->portalMotherIdentityKeys($this->portalByIdentity[$guardianIdentityKey] ?? [])
                );
            }
        }

        $childIdentityKey = $this->normalizeKey($sponsorship->identity_number);
        if ($childIdentityKey !== '') {
            $initialMotherKeys = array_merge(
                $initialMotherKeys,
                $this->portalMotherIdentityKeys($this->portalByIdentity[$childIdentityKey] ?? [])
            );
        }

        foreach ($this->normalizedUniqueKeys($initialMotherKeys) as $motherKey) {
            $merge($this->portalByIdentity[$motherKey] ?? []);
        }

        if ($guardianIdentityKey !== '') {
            $merge($this->portalByIdentity[$guardianIdentityKey] ?? []);
        }

        if ($childIdentityKey !== '') {
            $merge($this->portalByIdentity[$childIdentityKey] ?? []);
        }

        foreach ($this->portalMotherIdentityKeys($portal) as $motherKey) {
            $merge($this->portalByIdentity[$motherKey] ?? []);
        }

        return $portal;
    }

    private function mergeMissingPortalValues(array $base, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if (!isset($base[$key]) || $this->stringOrNull($base[$key]) === null) {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private function portalMotherIdentityKeys(array $portal): array
    {
        return $this->normalizedUniqueKeys([
            $portal['field_mother_id'] ?? null,
            $portal['field_living_mother_id'] ?? null,
        ]);
    }

    private function portalValue($sponsorship, string $key)
    {
        return $this->stringOrNull($this->portalFor($sponsorship)[$key] ?? null);
    }

    private function deadPeopleFor($sponsorship, ?array $portal = null): ?DeadPepole
    {
        $portal ??= $this->portalFor($sponsorship);

        $lookup = function (string $key) use ($portal): ?DeadPepole {
            return $this->deadPeopleByMotherId[$key]
                ?? $this->deadPeopleByFile[$key]
                ?? null;
        };

        $motherKeys = $this->normalizedUniqueKeys([
            $portal['field_mother_id'] ?? null,
            $portal['field_living_mother_id'] ?? null,
        ]);
        foreach ($motherKeys as $motherKey) {
            $record = $lookup($motherKey);
            if ($record && $this->deadRecordHasMotherData($record)) {
                return $record;
            }
        }

        $fileKeys = $this->normalizedUniqueKeys([
            $sponsorship->relation_id_number,
            $sponsorship->internal_file_number,
        ]);
        foreach ($fileKeys as $fileKey) {
            $record = $this->deadPeopleByFile[$fileKey] ?? null;
            if ($record && $this->deadRecordHasMotherData($record)) {
                return $record;
            }
        }

        if ($this->isDeceasedMotherSponsorship($sponsorship)) {
            $childIdentityKey = $this->normalizeKey($sponsorship->identity_number);
            if ($childIdentityKey !== '') {
                $record = $lookup($childIdentityKey);
                if ($record) {
                    return $record;
                }
            }
        }

        foreach ($motherKeys as $motherKey) {
            $record = $lookup($motherKey);
            if ($record) {
                return $record;
            }
        }

        foreach ($fileKeys as $fileKey) {
            $record = $this->deadPeopleByFile[$fileKey] ?? null;
            if ($record) {
                return $record;
            }
        }

        return null;
    }

    private function formatFullName(...$parts): ?string
    {
        $name = trim(implode(' ', array_filter(array_map(
            fn ($part) => trim((string) ($part ?? '')),
            $parts
        ), fn ($part) => $part !== '')));

        return $name !== '' ? $name : null;
    }

    private function stringOrNull($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
