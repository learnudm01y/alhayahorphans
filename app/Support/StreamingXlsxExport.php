<?php

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * مصدّر xlsx يُكتب تيارًا: صفٌّ عند كل استدعاء، فلا شبكة خلايا في الذاكرة.
 *
 * PhpSpreadsheet 1.30 يخزّن كل خلية كائنًا مستقلًا (599 بايت للخلية بقياس الإنتاج)،
 * فتكلّف 2.65 مليون خلية في تصدير السجلات ~1.59 GB، ثم ينهار Writer وهو يبني جدول
 * النصوص فوقها فيتجاوز حدّ 2 GB. OpenSpout مكتّب في المشروع ويكتب على القرص صفاً صفاً
 * بنصوص مضمّنة، فلا جدول نصوص ولا ذاكرة متراكمة.
 *
 * تُمرَّر أنماط مشتركة لا null: عند null يخصّ OpenSpout كل خلية بنمط جديد، وهو الاستهلاك
 * الذي نهرب منه. التلوين يُحمَل على نمط الصف فيدمجه المحرّك مع نمط تنسيق التاريخ.
 */
final class StreamingXlsxExport
{
    private const DATE_FORMAT = 'yyyy-mm-dd hh:mm';

    private const MIN_WIDTH = 12.0;

    private const MAX_WIDTH = 45.0;

    private readonly Style $blank;

    private readonly Style $date;

    private readonly Style $tint;

    private Writer $writer;

    /** @var int[] فهارس أعمدة الهوية في الشيت الحالي */
    private array $identityIndexes = [];

    private bool $sheetOpened = false;

    public function __construct(string $path, private readonly string $tintRgb = DeceasedExportStyles::TINT)
    {
        $this->blank = new Style();
        $this->date = (new Style())->setFormat(self::DATE_FORMAT);
        $this->tint = (new Style())->setBackgroundColor($this->tintRgb);

        $this->writer = new Writer(new Options());
        $this->writer->openToFile($path);
    }

    /**
     * شيت جديد بعناوينه: العناوين صفٌ أول منمّق، وعرض كل عمود من نصّه لأن
     * autoSize في PhpSpreadsheet كان يمرّ على كل خلية.
     *
     * @param string[] $headers
     */
    public function startSheet(string $title, array $headers, string $headerRgb): void
    {
        if ($this->sheetOpened) {
            $this->writer->addNewSheetAndMakeItCurrent();
        }
        $this->sheetOpened = true;

        $sheet = $this->writer->getCurrentSheet();
        $sheet->setName($title);
        $this->identityIndexes = DeceasedExportStyles::identityIndexes($headers);

        $headerStyle = (new Style())
            ->setFontBold()
            ->setFontColor('FFFFFF')
            ->setBackgroundColor($headerRgb)
            ->setCellAlignment(CellAlignment::CENTER);

        foreach ($headers as $index => $text) {
            $sheet->setColumnWidth(
                min(self::MAX_WIDTH, max(self::MIN_WIDTH, mb_strlen((string) $text) + 4)),
                (int) $index + 1
            );
        }

        $this->writer->addRow(new Row(array_map(
            fn ($value) => $this->cell($value),
            $headers
        ), $headerStyle));
    }

    /**
     * صف بيانات واحد: يُلَوَّن متى حملت أي خلية هوية متوفى، بنفس درجة الشاشات.
     *
     * @param array<int, mixed>     $values
     * @param array<string, string> $labels
     */
    public function write(array $values, array $labels): void
    {
        $tinted = DeceasedExportStyles::rowIsDeceased($this->identityIndexes, $values, $labels);

        $cells = [];
        foreach ($values as $value) {
            $cells[] = $value instanceof DateTimeInterface
                ? Cell::fromValue($value, $this->date)
                : $this->cell($value);
        }

        $this->writer->addRow(new Row($cells, $tinted ? $this->tint : $this->blank));
    }

    public function close(): void
    {
        $this->writer->close();
    }

    private function cell($value): Cell
    {
        // «=» تفتح صيغة Excel لا نصًّا، وحقول البوابة وصفات الاحتياجات قد تبدأ بها
        if (\is_string($value) && isset($value[0]) && '=' === $value[0]) {
            return new StringCell($value, $this->blank);
        }

        return Cell::fromValue($value, $this->blank);
    }
}
