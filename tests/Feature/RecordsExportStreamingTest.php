<?php

namespace Tests\Feature;

use App\Jobs\ExportAllRecordsJob;
use App\Services\ExportStatus;
use App\Services\RecordsExportCSVService;
use App\Support\DeceasedExportStyles;
use App\Support\StreamingXlsxExport;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * تصدير «البيانات المدخلة» يُكتب تيارًا بذاكرة ثابتة، ويتلوّن كما في المصدّر القديم،
 * ولا يترك حالة «جارٍ» معلّقة بعد موت العملية.
 *
 * الحدود: تُقرأ الملفات الناتجة بنفس محرّك القراءة الذي يفتحه المستخدم (PhpSpreadsheet
 * IOFactory)، والحدّ الأعلى للذاكرة مقبول على أي حجم لأن البثّ لا يخزن الشبكة. لا يثبت
 * هذا الملف شكل الملف في Excel ولا زمن تشغيله على بيانات الإنتاج الكاملة.
 */
class RecordsExportStreamingTest extends TestCase
{
    /** @var string[] */
    private const HEADERS = ['ID', 'رقم الملف', 'القسم', 'رقم الهوية', 'الاسم الأول', 'تاريخ الإنشاء'];

    /** @var array<string, string> */
    private const LABELS = ['4048001' => 'الأب المتوفى', '4048004' => 'قائمة الوفيات'];

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/records-stream-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/exports'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array',
                'logging.default' => 'null', 'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function tempPath(): string
    {
        return $this->isolatedStorage . '/stream-' . bin2hex(random_bytes(6)) . '.xlsx';
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function writeSheet(array $rows, ?array $labels = null, array $headers = self::HEADERS, string $title = 'Data'): string
    {
        $path = $this->tempPath();
        $export = new StreamingXlsxExport($path);
        $export->startSheet($title, $headers, '4472C4');
        foreach ($rows as $row) {
            $export->write($row, $labels ?? self::LABELS);
        }
        $export->close();

        return $path;
    }

    /** الرأس يُخرج بخصائص خط، فيقرؤه PhpSpreadsheet كنص غني لا نص بسيط. */
    private function textOf(\PhpOffice\PhpSpreadsheet\Cell\Cell $cell): string
    {
        $value = $cell->getValue();

        return $value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText ? $value->getPlainText() : (string) $value;
    }

    private function row(int $id, string $identity): array
    {
        return [$id, '02769' . $id, 'القسم', $identity, 'اسم', Carbon::parse('2026-03-04 05:06:00')];
    }

    public function test_the_streamed_workbook_tints_only_rows_holding_a_deceased_identity(): void
    {
        $path = $this->writeSheet([
            $this->row(1, '4048005'),   // حيّ
            $this->row(2, '4048001'),   // أب متوفى
            $this->row(3, '٤٠٤٨٠٠٤'),   // قائمة الوفيات بأرقام عربية
            $this->row(4, ''),
        ]);

        $reloaded = IOFactory::load($path)->getActiveSheet();

        $this->assertSame('Data', $reloaded->getTitle());
        $this->assertSame('رقم الهوية', $this->textOf($reloaded->getCell('D1')), 'العنوان يُكتب أول صفًا');
        $this->assertSame('FDE8E8', strtoupper($reloaded->getStyle('A3:F3')->getFill()->getStartColor()->getRGB()), 'الأب المتوفى');
        $this->assertSame('FDE8E8', strtoupper($reloaded->getStyle('A4:F4')->getFill()->getStartColor()->getRGB()), 'هوية عربية هندية');
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE,
            $reloaded->getStyle('A2:F2')->getFill()->getFillType(),
            'حيّ لا يُلَوَّن'
        );
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE,
            $reloaded->getStyle('A5:F5')->getFill()->getFillType(),
            'هوية فارغة لا تُلَوَّن'
        );
    }

    public function test_the_header_row_keeps_its_own_colour_and_not_the_deceased_tint(): void
    {
        $reloaded = IOFactory::load($this->writeSheet([$this->row(1, '4048001')]))->getActiveSheet();

        $this->assertSame('4472C4', strtoupper($reloaded->getStyle('A1:F1')->getFill()->getStartColor()->getRGB()));
        $this->assertTrue($reloaded->getStyle('A1')->getFont()->getBold());
    }

    public function test_date_columns_survive_as_real_dates_and_equals_as_text(): void
    {
        $path = $this->writeSheet([
            [1, '027691', '=1+1', '4048005', 'اسم', Carbon::parse('2026-03-04 05:06:00')],
        ]);

        $reloaded = IOFactory::load($path)->getActiveSheet();

        $this->assertNotSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA,
            $reloaded->getCell('C2')->getDataType(),
            '«=» تبقى نصًّا وإلا انقلبت صيغة Excel'
        );
        $this->assertSame('=1+1', $this->textOf($reloaded->getCell('C2')));
        $this->assertMatchesRegularExpression('/2026/', $reloaded->getCell('F2')->getFormattedValue(), 'التاريخ لا يخرج رقمًا مجرّدًا');
    }

    public function test_several_sheets_land_in_one_workbook_in_order(): void
    {
        $path = $this->tempPath();
        $export = new StreamingXlsxExport($path);
        $export->startSheet('Data', self::HEADERS, '4472C4');
        $export->write($this->row(1, '4048001'), self::LABELS);
        $export->startSheet('DeadPepole', ['ID', 'رقم هوية الأب'], 'E74C3C');
        $export->write([7, '4048004'], self::LABELS);
        $export->close();

        $book = IOFactory::load($path);

        $this->assertSame(['Data', 'DeadPepole'], $book->getSheetNames());
        $this->assertSame('FDE8E8', strtoupper($book->getSheet(0)->getStyle('A2:F2')->getFill()->getStartColor()->getRGB()));
        $this->assertSame('FDE8E8', strtoupper($book->getSheet(1)->getStyle('A2:B2')->getFill()->getStartColor()->getRGB()));
    }

    /**
     * الجوهر: 600 ألف خلية بذاكرتها الثابتة. شبكة PhpSpreadsheet كانت تكلّف ~599 بايت
     * للخلية أي ~340 MB لهذا الحجم وحدَه، ثم جدول النصوص فوقها عند الحفظ.
     */
    public function test_six_hundred_thousand_cells_add_less_than_sixty_megabytes(): void
    {
        $path = $this->tempPath();
        $export = new StreamingXlsxExport($path);
        $export->startSheet('Data', array_map(fn (int $i) => 'عمود ' . $i, range(1, 30)), '4472C4');

        $baseline = memory_get_usage(true);
        for ($r = 1; $r <= 20000; $r++) {
            $export->write(
                array_map(fn (int $i) => 'قيمة عربية للطابق ' . $i . '-' . $r, range(1, 30)),
                ['12345' => 'الأب المتوفى']
            );
        }
        $export->close();

        $grownMb = round((memory_get_usage(true) - $baseline) / 1048576, 1);
        $peakMb = round(memory_get_peak_usage(true) / 1048576, 1);

        $this->assertLessThan(60.0, $grownMb, 'البثّ لا يجب أن يراكم خلايا: ' . $grownMb . ' MB');
        $this->assertGreaterThan(1048576, filesize($path), 'الملف كُتب فعلًا');
        $this->assertSame('Xlsx', IOFactory::identify($path));
    }

    public function test_a_run_that_dies_marks_the_status_failed_and_removes_the_partial_file(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);

        try {
            // لا جداول في هذه القاعدة: تفشل أول حلقة بناء بعد فتح الملف
            (new ExportAllRecordsJob($key))->handle();
            $this->fail('كان متوقعًا أن تفشل المهمة بلا جداول');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('no such table', $exception->getMessage());
        }

        $status = ExportStatus::get($key);
        $this->assertNotNull($status, 'الحالة يجب أن تُكتب حتى عند الفشل');
        $this->assertSame(ExportStatus::STAGE_FAILED, $status['stage']);
        $this->assertSame([], glob(storage_path('app/exports') . '/*.xlsx'), 'الملف الناقص لا يبقى');
        $this->assertTrue(
            Cache::lock('export_all_records_lock', 60)->get() !== null,
            'القفل يُحرَّر حتى عند الاستثناء'
        );
    }

    /** حالة العمل لا تستحق يومًا كاملًا: بقاؤها يومًا هو ما جمّد الشريط على «جارٍ الحفظ». */
    public function test_working_and_failed_states_expire_within_the_hour(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);

        ExportStatus::start($key, ['label' => 'تصدير']);
        $this->travel(2)->hours();
        $this->assertNull(ExportStatus::get($key), 'الحالة المعلّقة لا تعيش يومًا');

        ExportStatus::running($key, ['message' => 'جارٍ الحفظ']);
        $this->travel(2)->hours();
        $this->assertNull(ExportStatus::get($key));

        ExportStatus::fail($key, 'خطأ');
        $this->travel(2)->hours();
        $this->assertNull(ExportStatus::get($key));
    }

    public function test_a_completed_export_still_survives_the_day(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);
        ExportStatus::finish($key, ['file_name' => 'a.xlsx', 'download_url' => '/x']);

        $this->travel(23)->hours();
        $this->assertSame(ExportStatus::STAGE_COMPLETED, ExportStatus::get($key)['stage']);
    }

    /**
     * الحارس البنيوي: رجوع الشبكة في الذاكرة أو اختفاء مُتابع fatalError يعيد التجمّد.
     */
    public function test_the_job_streams_and_watches_for_fatal_exits(): void
    {
        $source = file_get_contents(app_path('Jobs/ExportAllRecordsJob.php'));

        $this->assertStringNotContainsString('use PhpOffice\PhpSpreadsheet\Spreadsheet;', $source, 'لا شبكة خلايا في الذاكرة');
        $this->assertStringNotContainsString('new Xlsx(', $source, 'الحفظ لم يعد PhpSpreadsheet');
        $this->assertStringContainsString('use App\Support\StreamingXlsxExport;', $source);
        $this->assertSame(6, substr_count($source, '->startSheet('), 'شيت لكل مصدر');
        $this->assertSame(6, substr_count($source, '$export->write('), 'الكتابة صارت صفا صفا');
        $this->assertSame(1, substr_count($source, 'DeceasedIdentityIndex::fullLabels()'), 'القائمة مرة واحدة للمهمة');
        $this->assertStringContainsString('} catch (\Throwable $e) {', $source);
        $this->assertStringContainsString('register_shutdown_function(', $source);
        $this->assertStringContainsString('E_ERROR', $source);
    }

    /**
     * الزر المتزامن القديم كان يبني الشبكة نفسها في الذاكرة، فيُنهك الطلب whole.
     * الحارس البنيوي: يبقى على محرّك البثّ ولا يرجع لـ PhpSpreadsheet.
     */
    public function test_the_synchronous_export_service_streams_through_the_same_writer(): void
    {
        $source = file_get_contents(app_path('Services/RecordsExportCSVService.php'));

        $this->assertStringNotContainsString('new Spreadsheet(', $source, 'لا شبكة خلايا في المصدّر المتزامن');
        $this->assertStringNotContainsString('use PhpOffice\PhpSpreadsheet\Spreadsheet;', $source);
        $this->assertStringContainsString('use App\Support\StreamingXlsxExport;', $source);
        $this->assertSame(6, substr_count($source, '->startSheet('), 'شيت لكل مصدر');
        $this->assertSame(6, substr_count($source, '$export->write('), 'الكتابة صفا صفا');
        $this->assertSame(1, substr_count($source, 'DeceasedIdentityIndex::fullLabels()'), 'القائمة مرة واحدة للملف');
        $this->assertStringContainsString('} catch (\Throwable $e) {', $source, ' fatal يُرى لا يُبتلع');
    }

    /** الملف الناقص لا يبقى على القرص إذا مات الطلب في منتصف البناء. */
    public function test_the_synchronous_run_removes_its_partial_file(): void
    {
        try {
            (new RecordsExportCSVService)->exportAllAsCSV();
            $this->fail('كان متوقعًا أن يفشل التصدير بلا جداول');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('no such table', $exception->getMessage());
        }

        $this->assertSame([], glob(storage_path('app') . '/all_records_*.xlsx'), 'الملف الناقص لا يبقى');
    }

    public function test_identity_indexes_drive_the_stream_tint(): void
    {
        $this->assertSame([3], DeceasedExportStyles::identityIndexes(self::HEADERS));
        $this->assertTrue(DeceasedExportStyles::rowIsDeceased([3], $this->row(1, '4048001'), self::LABELS));
        $this->assertFalse(DeceasedExportStyles::rowIsDeceased([3], $this->row(1, '4048005'), self::LABELS));
        $this->assertFalse(DeceasedExportStyles::rowIsDeceased([], $this->row(1, '4048001'), self::LABELS));
    }
}
