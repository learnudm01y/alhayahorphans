<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * تلوين صفوف التصدير التي تحمل هوية متوفى، بنفس درجة الشاشات (#FDE8E8).
 *
 * أعمدة الهويات تُقرأ من نصّ العناوين لا من حرف ثابت، لأن ترتيب الأعمدة يتغيّر
 * حسب SponsorFieldSetting في بعض المُصدِّرات. الصفوف المتتابعة تُدمج في نطاق
 * تنسيق واحد لأن تنسيق PhpSpreadsheet يتكلّف حسب عدد الخلايا لا حسب عدد النطاقات.
 */
final class DeceasedExportStyles
{
    public const TINT = 'FDE8E8';

    /** عنوان العمود النصي في CSV، لأنه لا يحمل تنسيقًا فالنص هو الدليل. */
    public const STATUS_TITLE = 'حالة الوفاة';

    /** @var string[] عناوين الأعمدة التي تحمل رقم هوية شخص */
    private const IDENTITY_TITLES = [
        'رقم الهوية',
        'رقم هوية الأب',
        'رقم هوية الأم',
        'رقم هوية الأم الحية',
        'رقم هوية صاحب الحساب',
        'رقم هوية ولي الأمر',
        'هوية صاحب الحساب',
        'هوية ولي الأمر',
        'رقم هوية المعيل',
        'رقم هوية المكفول',
        'رقم هوية الكافل',
    ];

    /** @var array<int, array{0: int, 1: int}> نطاقات معلّقة [صف أول, صف آخر] */
    private array $pending = [];

    private int $painted = 0;

    /**
     * @param string[] $identityColumns أحرف أعمدة الهوية في هذا الشيت
     * @param string   $lastColumn      آخر عمود في الصف، لأن التلوين للبطاقة كلها
     */
    public function __construct(
        private Worksheet $sheet,
        private array $identityColumns,
        private string $lastColumn,
        private string $rgb = self::TINT,
    ) {
    }

    /** @param array<int, string> $headers */
    public static function forHeaders(Worksheet $sheet, array $headers, string $rgb = self::TINT): self
    {
        return new self(
            $sheet,
            self::identityColumns($headers),
            Coordinate::stringFromColumnIndex(max(1, count($headers))),
            $rgb
        );
    }

    /**
     * @param array<int, string> $headers
     * @param string[]           $titles
     * @return string[] أحرف الأعمدة بالترتيب
     */
    public static function identityColumns(array $headers, array $titles = self::IDENTITY_TITLES): array
    {
        $columns = [];
        foreach (self::identityIndexes($headers, $titles) as $index) {
            $columns[] = Coordinate::stringFromColumnIndex($index + 1);
        }

        return $columns;
    }

    /**
     * فهارس (تبدأ من صفر) للعناوين التي تحمل رقم هوية، للقوالب ذات الأعمدة الثابتة
     * حيث تُبنى الأحرف من موضع إضافي لا من ترتيب العناوين في المصفوفة.
     *
     * @param array<int, string> $headers
     * @param string[]           $titles
     * @return int[]
     */
    public static function identityIndexes(array $headers, array $titles = self::IDENTITY_TITLES): array
    {
        $indexes = [];
        foreach ($headers as $index => $header) {
            if (in_array(self::headerKey($header), $titles, true)) {
                $indexes[] = (int) $index;
            }
        }

        return $indexes;
    }

    /** @param array<int, string> $headers */
    public static function identityColumn(array $headers, array $titles = self::IDENTITY_TITLES): ?string
    {
        return self::identityColumns($headers, $titles)[0] ?? null;
    }

    /**
     * قرار صف في المصدّرات التي لا تحمل خلايا بأحرف: الفهارس من نصّ العناوين،
     * والقيمة في موضعها داخل مصفوفة الصف.
     *
     * @param int[]                 $indexes
     * @param array<int, mixed>     $rowValues
     * @param array<string, string> $labels
     */
    public static function rowIsDeceased(array $indexes, array $rowValues, array $labels): bool
    {
        foreach ($indexes as $index) {
            if (DeceasedIdentityIndex::label($rowValues[$index] ?? null, $labels) !== null) {
                return true;
            }
        }

        return false;
    }

    /** @param string[] $identityColumns @param array<int, mixed> $rowValues @param array<string, string> $labels */
    public static function valuesHaveDeceased(array $identityColumns, array $rowValues, array $labels): bool
    {
        foreach ($identityColumns as $column) {
            $value = $rowValues[Coordinate::columnIndexFromString($column) - 1] ?? null;
            if (DeceasedIdentityIndex::label($value, $labels) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * قرار صف واحد أثناء الحلقة: يُلَوَّن متى حملت أي خلية هوية متوفى.
     *
     * @param array<int, mixed>     $rowValues
     * @param array<string, string> $labels
     */
    public function decorate(array $rowValues, int $row, array $labels): bool
    {
        if (!self::valuesHaveDeceased($this->identityColumns, $rowValues, $labels)) {
            return false;
        }

        $this->mark($row);

        return true;
    }

    public function mark(int $row): void
    {
        $last = array_key_last($this->pending);
        if ($last !== null && $this->pending[$last][1] === $row - 1) {
            $this->pending[$last][1] = $row;

            return;
        }

        $this->pending[] = [$row, $row];
    }

    /** @return array<int, array{0: int, 1: int}> النطاقات التي لم تُطبَّق بعد */
    public function pendingRanges(): array
    {
        return $this->pending;
    }

    /** تطبيق ما جُمع أثناء الحلقة، ثم تجهيز الكائن لشيت/دفعة جديدة. */
    public function flush(): void
    {
        foreach ($this->pending as [$first, $last]) {
            self::fillRange($this->sheet, $first, $last, $this->lastColumn, $this->rgb);
            $this->painted += $last - $first + 1;
        }

        $this->pending = [];
    }

    public function paintedRows(): int
    {
        return $this->painted;
    }

    /**
     * نص حالة الوفاة لملف CSV: أوسمة المصادر المطابقة للهويات المعروضة في الصف، بلا تكرار.
     *
     * @param array<int, mixed>     $identities
     * @param array<string, string> $labels
     */
    public static function statusText(array $identities, array $labels): string
    {
        $statuses = [];
        foreach ($identities as $identity) {
            $label = DeceasedIdentityIndex::label($identity, $labels);
            if ($label !== null && !in_array($label, $statuses, true)) {
                $statuses[] = $label;
            }
        }

        return implode(' | ', $statuses);
    }

    public static function fillRow(Worksheet $sheet, int $row, string $lastColumn, string $rgb = self::TINT): void
    {
        self::fillRange($sheet, $row, $row, $lastColumn, $rgb);
    }

    public static function fillRange(Worksheet $sheet, int $firstRow, int $lastRow, string $lastColumn, string $rgb = self::TINT): void
    {
        $fill = $sheet->getStyle('A' . $firstRow . ':' . $lastColumn . $lastRow)->getFill();
        $fill->setFillType(Fill::FILL_SOLID);
        $fill->getStartColor()->setRGB($rgb);
        $fill->getEndColor()->setRGB($rgb);
    }

    /** مسافات وعلامات اتجاه النص قد تدخل من القوالب، فلا تُقارن العناوين نيئة. */
    private static function headerKey($header): string
    {
        return trim(preg_replace('/[\x{200B}-\x{200F}\x{2066}-\x{2069}\x{00A0}\s]+/u', ' ', (string) $header) ?? '');
    }
}
