<?php

namespace Tests\Feature;

use App\Jobs\BulkExportFamilyReportsJob;
use App\Models\Data;
use App\Support\DeceasedExportStyles;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ReflectionMethod;
use Tests\TestCase;

/**
 * تصدير Excel/CSV: صفوف الهويات التي تخصّ متوفى تخرج مُلوّنة بالخلفية المعتمدة (#FDE8E8)
 * في ملفات xlsx، وعمود «حالة الوفاة» النصي في ملفات CSV التي لا تحمل تنسيقًا أصلًا.
 *
 * الحدود: PHPUnit يثبت قرار التلوين على ملف xlsx حقيقي (كتابة ثم إعادة تحميل بنفس المحرّك
 * الذي يفتح المستخدم به الملف)، ويثبت بتفقد النص أن كل مُصدِّر يبني قائمة المتوفين مرة واحدة
 * قبل الحلقة ويستدعي المُلوِّن لكل صف. لا يثبت شكل الملف في Excel ولا أداء تصدير الإنتاج
 * الكامل؛ ذلك يُرى عند التسليم على الاستضافة.
 */
class DeceasedExportHighlightTest extends TestCase
{
    /** @var string[] رؤوس شيت Data كما في RecordsExportCSVService */
    private const DATA_HEADERS = [
        'ID', 'رقم الملف', 'القسم', 'رقم الهوية', 'الاسم الأول', 'اسم الأب',
        'اسم الجد', 'اسم العائلة', 'صلة القرابة', 'تاريخ الميلاد', 'الجنس',
        'رقم الهاتف', 'رقم هاتف بديل', 'عدد الأفراد', 'الحالة الاجتماعية',
        'المؤهل الأكاديمي', 'حالة النزوح', 'العنوان قبل النزوح', 'العنوان الحالي',
        'المدينة', 'المحافظة', 'الحالة الصحية', 'وصف الاحتياجات',
        'حالة التوظيف', 'حالة السكن', 'نوع السكن', 'المستخدم', 'حالة الطلب',
        'تاريخ الإنشاء', 'تاريخ التحديث',
    ];

    /** @var string[] رؤوس شيت DeadPepole (هويتان في الصف الواحد) */
    private const DEAD_HEADERS = [
        'ID', 'رقم الملف', 'اسم الأب الأول', 'اسم الأب الثاني', 'اسم الأب الثالث',
        'لقب الأب', 'رقم هوية الأب', 'تاريخ وفاة الأب', 'سبب وفاة الأب',
        'اسم الأم الأول', 'اسم الأم الثاني', 'اسم الأم الثالث', 'لقب الأم',
        'رقم هوية الأم', 'تاريخ وفاة الأم', 'سبب وفاة الأم',
        'تاريخ الإنشاء', 'تاريخ التحديث',
    ];

    /** @var string[] رؤوس شيت الحسابات البنكية (صاحب الحساب + ولي الأمر) */
    private const BANK_HEADERS = [
        'ID', 'رقم تسجيل المعيل', 'اسم البنك', 'IBAN USD', 'IBAN Shekel',
        'رقم الحساب', 'رقم هوية صاحب الحساب', 'رقم هوية ولي الأمر',
        'اسم ولي الأمر', 'رقم هاتف ولي الأمر', 'تاريخ الإنشاء', 'تاريخ التحديث',
    ];

    /** @var array<string, string> */
    private const LABELS = [
        '4048001' => 'الأب المتوفى',
        '4048002' => 'الأم المتوفاة',
        '4048004' => 'قائمة الوفيات',
    ];

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/deceased-export-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app'] as $directory) {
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

    private function tempWorkbook(Spreadsheet $spreadsheet): string
    {
        $path = $this->isolatedStorage . '/export-' . bin2hex(random_bytes(6)) . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    public function test_identity_columns_are_resolved_from_header_text_not_fixed_letters(): void
    {
        $this->assertSame(['D'], DeceasedExportStyles::identityColumns(self::DATA_HEADERS));
        $this->assertSame(['G', 'N'], DeceasedExportStyles::identityColumns(self::DEAD_HEADERS));
        $this->assertSame(['G', 'H'], DeceasedExportStyles::identityColumns(self::BANK_HEADERS));
        $this->assertSame([], DeceasedExportStyles::identityColumns(['ID', 'الاسم', 'العنوان']));
        $this->assertSame('D', DeceasedExportStyles::identityColumn(self::DATA_HEADERS));
        $this->assertNull(DeceasedExportStyles::identityColumn(['ID', 'الاسم']));
    }

    public function test_title_list_covers_the_identity_headers_used_by_site_exports(): void
    {
        // كل عنوان هوية يظهر في رؤوس المُصدِّرات يجب أن يُعرف، وإلا خرج الصف بلا تلوين
        $titles = [
            'رقم الهوية', 'رقم هوية الأب', 'رقم هوية الأم', 'رقم هوية الأم الحية',
            'رقم هوية صاحب الحساب', 'رقم هوية ولي الأمر', 'هوية صاحب الحساب', 'هوية ولي الأمر',
            'رقم هوية المعيل', 'رقم هوية المكفول', 'رقم هوية الكافل',
        ];

        foreach ($titles as $title) {
            $this->assertNotEmpty(
                DeceasedExportStyles::identityColumns(['ID', $title, 'الاسم']),
                "العنوان «{$title}» غير معروف كمُعرِّف شخص"
            );
        }
    }

    public function test_fill_row_paints_the_whole_row_with_the_approved_tint(): void
    {
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->fromArray(['ID', 'رقم الهوية'], null, 'A1');
        $sheet->fromArray([1, '4048001'], null, 'A2');
        DeceasedExportStyles::fillRow($sheet, 2, 'B');

        $fill = $sheet->getStyle('A2:B2')->getFill();
        $this->assertSame(Fill::FILL_SOLID, $fill->getFillType());
        $this->assertSame('FDE8E8', strtoupper($fill->getStartColor()->getRGB()));
        $this->assertSame('FDE8E8', strtoupper($fill->getEndColor()->getRGB()));
    }

    public function test_the_tint_matches_the_css_variable_used_on_screen(): void
    {
        $css = file_get_contents(public_path('css/deceased-highlight.css'));
        $this->assertMatchesRegularExpression('/--deceased-tint:\s*#' . DeceasedExportStyles::TINT . '/i', $css);
    }

    public function test_decorate_marks_a_row_when_any_identity_column_holds_a_deceased_id(): void
    {
        $sheet = (new Spreadsheet)->getActiveSheet();
        $tinter = DeceasedExportStyles::forHeaders($sheet, self::DEAD_HEADERS);

        $alive = array_fill(0, count(self::DEAD_HEADERS), '-');
        $alive[0] = 1;
        $alive[6] = '4048005';
        $alive[13] = '4048006';

        $motherDeceased = $alive;
        $motherDeceased[13] = '٤٠٤٨٠٠٢';   // أرقام عربية هندية: التطبيع نفسه المستخدم في الشاشات

        $tinter->decorate($alive, 2, self::LABELS);
        $tinter->decorate($motherDeceased, 3, self::LABELS);
        $tinter->flush();

        $this->assertSame(Fill::FILL_NONE, $sheet->getStyle('A2:R2')->getFill()->getFillType());
        $this->assertSame('FDE8E8', strtoupper($sheet->getStyle('A3:R3')->getFill()->getStartColor()->getRGB()));
    }

    public function test_saved_workbook_keeps_the_tint_only_on_deceased_rows(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(self::DATA_HEADERS, null, 'A1');

        $row = static function (int $id, string $identity): array {
            $values = array_fill(0, count(self::DATA_HEADERS), '-');
            $values[0] = $id;
            $values[3] = $identity;

            return $values;
        };

        $tinter = DeceasedExportStyles::forHeaders($sheet, self::DATA_HEADERS);
        foreach ([2 => '4048005', 3 => '4048001', 4 => '4048004', 5 => '-'] as $line => $identity) {
            $values = $row($line, $identity);
            $sheet->fromArray($values, null, 'A' . $line);
            $tinter->decorate($values, $line, self::LABELS);
        }
        $tinter->flush();

        $loaded = IOFactory::load($this->tempWorkbook($spreadsheet));
        $reloaded = $loaded->getActiveSheet();

        $this->assertSame('FDE8E8', strtoupper($reloaded->getStyle('A3:AD3')->getFill()->getStartColor()->getRGB()));
        $this->assertSame('FDE8E8', strtoupper($reloaded->getStyle('A4:AD4')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(Fill::FILL_NONE, $reloaded->getStyle('A2:AD2')->getFill()->getFillType());
        $this->assertSame(Fill::FILL_NONE, $reloaded->getStyle('A5:AD5')->getFill()->getFillType());
        $this->assertSame(Fill::FILL_NONE, $reloaded->getStyle('A1:AD1')->getFill()->getFillType(), 'صف العناوين لا يلوَّن');
        $this->assertSame(2, $tinter->paintedRows());
    }

    public function test_consecutive_marked_rows_merge_into_one_style_range(): void
    {
        // الدمج يقلّل عدد نطاقات التنسيق: شيت المتوفين كلّه مُلوّن، وصفّف كل صف مكلف
        $sheet = (new Spreadsheet)->getActiveSheet();
        $tinter = DeceasedExportStyles::forHeaders($sheet, ['ID', 'رقم الهوية', 'الاسم']);

        foreach ([2 => '4048001', 3 => '4048002', 4 => '000', 5 => '4048004'] as $line => $identity) {
            $tinter->decorate([1, $identity, 'x'], $line, self::LABELS);
        }

        $this->assertSame([[2, 3], [5, 5]], $tinter->pendingRanges());
        $tinter->flush();
        $this->assertSame([], $tinter->pendingRanges(), 'التفريغ يُسجّل ما لُوّن فقط');
        $this->assertSame('FDE8E8', strtoupper($sheet->getStyle('A2:C3')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(Fill::FILL_NONE, $sheet->getStyle('A4:C4')->getFill()->getFillType());
    }

    public function test_labels_are_read_from_the_deceased_sources_of_the_export(): void
    {
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->integer('father_id')->nullable();
            $table->integer('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('person_id', 20)->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('status')->nullable();
        });

        $labels = DeceasedIdentityIndex::fullLabels();
        $this->assertSame([], $labels, 'لا متوفين بعد، فلا ألوان في التصدير');

        \Illuminate\Support\Facades\DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048001']);
        \Illuminate\Support\Facades\DB::connection('civilregistry')->table('deaths_list')
            ->insert(['identity_number' => '4048004', 'status' => 'متوفى']);
        DeceasedIdentityIndex::invalidate();

        $labels = DeceasedIdentityIndex::fullLabels();
        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048001', $labels));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048004', $labels));
    }

    /** @param string[] $needles */
    private function assertEachContains(string $file, array $needles, string $message = ''): void
    {
        $source = file_get_contents($file);
        foreach ($needles as $needle) {
            $this->assertStringContainsString($needle, $source, $message ?: $needle);
        }
    }

    public function test_main_registration_export_paints_deceased_rows_in_every_sheet(): void
    {
        $file = app_path('Services/RecordsExportCSVService.php');
        $this->assertEachContains($file, [
            'use App\Support\StreamingXlsxExport;',
            'use App\Support\DeceasedIdentityIndex;',
            'DeceasedIdentityIndex::fullLabels()',
            '$export->write($data, $labels)',
        ], basename($file) . ' غير موصول بالتلوين');

        $source = file_get_contents($file);
        $this->assertSame(6, substr_count($source, '->startSheet('), basename($file) . ' شيت لكل مصدر');
        $this->assertSame(6, substr_count($source, '$export->write($data, $labels)'), basename($file) . ' تلوين أثناء البث');

        // المهمة الخلفية لم تعد تبني شبكة خلايا: يُلَوَّن الصف أثناء البث، وحارسه في
        // RecordsExportStreamingTest::test_the_job_streams_and_watches_for_fatal_exits
        $job = file_get_contents(app_path('Jobs/ExportAllRecordsJob.php'));
        $this->assertStringContainsString('use App\Support\DeceasedIdentityIndex;', $job);
        $this->assertStringNotContainsString('$tinter->decorate(', $job, 'لا مُلوِّن خلايا في المصدّرات المباشرة');
    }

    public function test_fixed_template_columns_are_tinted_by_letter_not_header_text(): void
    {
        // أحرف القالب هي المرجع لأن أعمدته ثابتة التصميم (B المكفول، J الأم، M المعيل، U صاحب الحساب)
        $sheet = (new Spreadsheet)->getActiveSheet();
        $tinter = new DeceasedExportStyles($sheet, ['B', 'J', 'M', 'U'], 'Y');

        $guardianDeceased = array_fill(0, 25, '-');
        $guardianDeceased[12] = '4048004';
        $clean = array_fill(0, 25, '-');
        $clean[2] = 'سالم';

        $tinter->decorate($guardianDeceased, 3, self::LABELS);
        $tinter->decorate($clean, 4, self::LABELS);
        $tinter->flush();

        $this->assertSame('FDE8E8', strtoupper($sheet->getStyle('A3:Y3')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(Fill::FILL_NONE, $sheet->getStyle('A4:Y4')->getFill()->getFillType());
    }

    /**
     * القالب أصل لا شيفرة: رأس U كان «عوية صاحب الحساب» فلا يُطابق بالنص. بعد التصحيح
     * يجب أن تُحلّ الأعمدة الأربعة من نص العناوين وحدها، وإلا كان التصحيح في الملف ناقصًا.
     */
    public function test_child_form_template_headers_resolve_the_four_identity_letters(): void
    {
        $sheet = IOFactory::load(public_path('templates/child_form_template.xlsx'))->getActiveSheet();
        $headers = $sheet->rangeToArray('A2:Y2')[0];

        $letters = array_map(
            fn (int $index) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1),
            DeceasedExportStyles::identityIndexes($headers)
        );

        $this->assertSame(['B', 'J', 'M', 'U'], $letters);
        $this->assertSame('هوية صاحب الحساب', $sheet->getCell('U2')->getValue());
    }

    /**
     * «حالة_الشخص» كان يُكتب «حي» دائمًا: القيمة الآن من المصادر المعتمدة، فتخرج صفحة
     * واحدة «متوفى» وأخرى «حي» حسب هوية فرد العائلة لا حسب ثابت في الشيفرة.
     */
    public function test_family_report_row_derives_the_person_status_from_the_approved_sources(): void
    {
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->integer('father_id')->nullable();
            $table->integer('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('person_id', 20)->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('status')->nullable();
        });
        \Illuminate\Support\Facades\DB::table('dead_people')->insert(['re_file_id' => '027500', 'father_id' => '4048501']);
        DeceasedIdentityIndex::invalidate();

        $data = new Data();
        $data->file_id_number = '027500';
        $data->data_id_number = '4048501';
        $data->data_first_name = 'معيل';

        $job = new BulkExportFamilyReportsJob(7);
        $build = new ReflectionMethod($job, 'buildExcelRow');
        $build->setAccessible(true);
        $rowOf = fn (string $personId) => $build->invoke($job, $data, (object) ['person_id' => $personId], collect());

        $deceased = $rowOf('4048501');
        $this->assertSame('متوفى', $deceased['حالة_الشخص']);
        $this->assertSame('الأب المتوفى', $deceased[DeceasedExportStyles::STATUS_TITLE]);

        $living = $rowOf('4048502');
        $this->assertSame('حي', $living['حالة_الشخص'], 'العمود يخصّ فرد العائلة وحده');
        $this->assertSame('الأب المتوفى', $living[DeceasedExportStyles::STATUS_TITLE], 'عمود الحالة يجمع هوية الفرد والمعيل معًا');

        $this->assertStringNotContainsString("'حي'", file_get_contents(app_path('Jobs/BulkExportFamilyReportsJob.php')));
    }

    public function test_remaining_xlsx_exporters_wire_the_tinter(): void
    {
        foreach ([
            app_path('Services/ChildFormExportService.php'),
            app_path('Jobs/BulkExportUpdateDataExcel.php'),
            app_path('Jobs/BulkExportSponsorshipForms.php'),
        ] as $file) {
            $source = file_get_contents($file);
            $this->assertStringContainsString('use App\Support\DeceasedExportStyles;', $source, basename($file));
            $this->assertStringContainsString('use App\Support\DeceasedIdentityIndex;', $source, basename($file));
            $this->assertStringContainsString('DeceasedIdentityIndex::fullLabels()', $source, basename($file));
            $this->assertSame(1, substr_count($source, 'DeceasedExportStyles::forHeaders($sheet') + substr_count($source, 'new DeceasedExportStyles('), basename($file) . ' ملوّن واحد');
            $this->assertSame(1, substr_count($source, '->decorate('), basename($file) . ' استدعاء واحد لكل صف');
            $this->assertSame(1, substr_count($source, '->flush();'), basename($file) . ' تفريغ بعد الحلقة');
        }
    }

    public function test_small_xlsx_exporters_tint_without_double_paint(): void
    {
        $audit = file_get_contents(app_path('Http/Controllers/AttachmentAuditController.php'));
        $this->assertStringContainsString('use App\Support\DeceasedExportStyles;', $audit);
        $this->assertStringContainsString('use App\Support\DeceasedIdentityIndex;', $audit);
        $this->assertStringContainsString('DeceasedIdentityIndex::fullLabels()', $audit);
        $this->assertStringContainsString('DeceasedExportStyles::fillRow($sheet, $row, ', $audit);
        // الصف لا يُلَوَّن مرتين: لم يعد هناك تنسيق FDE8E8 مكتوب يدويًا في هذا الملف
        $this->assertSame(0, substr_count($audit, "setRGB('FDE8E8')"), 'الدرجة تُقرأ من الصنف وحده');

        $duplicates = file_get_contents(app_path('Http/Controllers/Admin/DuplicateRecordsController.php'));
        $this->assertStringContainsString('use App\Support\DeceasedExportStyles;', $duplicates);
        $this->assertStringContainsString('new DeceasedExportStyles($sheet, [', $duplicates);
        $this->assertStringContainsString('$tinter->decorate([$id], $rowNum, $labels);', $duplicates);
        $this->assertStringContainsString('$tinter->flush();', $duplicates);
    }

    public function test_status_text_lists_each_matched_source_once(): void
    {
        $this->assertSame('', DeceasedExportStyles::statusText(['4048005', ''], self::LABELS));
        $this->assertSame('الأب المتوفى', DeceasedExportStyles::statusText(['4048001', '٤٠٤٨٠٠١'], self::LABELS));
        $this->assertSame(
            'الأب المتوفى | قائمة الوفيات',
            DeceasedExportStyles::statusText(['4048001', '4048004', '4048001'], self::LABELS)
        );
        $this->assertSame('حالة الوفاة', DeceasedExportStyles::STATUS_TITLE);
    }

    public function test_attachments_streaming_csv_carries_the_status_column(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('person_identity_number')->nullable();
            $table->string('stored_file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_type')->nullable();
            $table->timestamps();
        });
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->integer('father_id')->nullable();
            $table->integer('mother_id')->nullable();
        });
        \Illuminate\Support\Facades\DB::table('dead_people')->insert(['father_id' => '4048001']);
        \Illuminate\Support\Facades\DB::table('attachments')->insert([
            ['person_identity_number' => '4048001', 'stored_file_name' => 'a.jpg', 'file_path' => 'x/a.jpg', 'file_type' => 'jpg'],
            ['person_identity_number' => '4048009', 'stored_file_name' => 'b.jpg', 'file_path' => 'x/b.jpg', 'file_type' => 'jpg'],
        ]);

        $export = new \App\Exports\AttachmentsStreamingExport();
        $path = $this->isolatedStorage . '/attachments.csv';
        $handle = fopen($path, 'w');
        $export->writeHeaders($handle);
        $export->writeRecords($handle);
        fclose($handle);

        $lines = array_values(array_filter(explode("\n", file_get_contents($path)), fn ($line) => trim($line) !== ''));
        $this->assertStringContainsString(DeceasedExportStyles::STATUS_TITLE, $lines[0]);
        $this->assertMatchesRegularExpression('/متوفى/', $lines[1], 'صف المرفق لهوية متوفى يحمل الوسم');
        $this->assertStringNotContainsString('متوفى', $lines[2], 'هوية حيّة تخرج بعمود فارغ');
        // عدد الأعمدة ثابت بين العناوين والصفوف، وإلا انزلق CSV في Excel
        $this->assertCount(count(str_getcsv($lines[0])), str_getcsv($lines[1]));
    }

    public function test_audit_report_csv_marks_deceased_identities(): void
    {
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->integer('father_id')->nullable();
            $table->integer('mother_id')->nullable();
        });
        \Illuminate\Support\Facades\DB::table('dead_people')->insert(['mother_id' => '4048002']);

        $csv = (new \App\Services\AttachmentAuditService)->exportReport([
            ['id' => 7, 'person_identity_number' => '4048002', 'stored_file_name' => 'm.pdf', 'file_path' => 'p/m.pdf', 'file_type' => 'pdf', 'file_size' => 12],
            ['id' => 8, 'person_identity_number' => '4048009', 'stored_file_name' => 'k.pdf', 'file_path' => 'p/k.pdf', 'file_type' => 'pdf', 'file_size' => 9],
        ], 'broken');
        $lines = explode("\n", trim($csv));

        $this->assertStringEndsWith(',حالة الوفاة', $lines[0]);
        $this->assertStringContainsString('"الأم المتوفاة"', $lines[1]);
        $this->assertStringContainsString('""', $lines[2], 'البقية تُخرج بعمود فارغ لا بخلية ناقصة');
        $this->assertCount(8, str_getcsv($lines[1]));
        $this->assertCount(8, str_getcsv($lines[2]));
    }

    public function test_every_csv_producer_appends_the_status_column(): void
    {
        $files = [
            app_path('Exports/DataStreamingExport.php'),
            app_path('Exports/DeadPeopleStreamingExport.php'),
            app_path('Exports/RePeopleStreamingExport.php'),
            app_path('Exports/AttachmentsStreamingExport.php'),
            app_path('Http/Controllers/Admin/PersonSearchController.php'),
            app_path('Services/AttachmentAuditService.php'),
            app_path('Jobs/BulkExportFamilyReportsJob.php'),
        ];

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertStringContainsString('use App\Support\DeceasedExportStyles;', $source, basename($file));
            $this->assertStringContainsString('use App\Support\DeceasedIdentityIndex;', $source, basename($file));
            $this->assertStringContainsString('DeceasedExportStyles::STATUS_TITLE', $source, basename($file) . ' بلا عمود حالة');
            $this->assertStringContainsString('DeceasedExportStyles::statusText(', $source, basename($file) . ' بلا قيمة حالة');
        }

        // الرؤوس تُبنى من مفاتيح الصف، فالتلوين النصي يخرج تلقائيًا في الملف الموحّد
        $streaming = file_get_contents(app_path('Services/RecordsStreamingExportService.php'));
        $this->assertStringContainsString('writeHeadersToHandle', $streaming);
        // القالب الفارغ للاستيراد ليس تصدير بيانات، فلا يُلمس
        $this->assertStringNotContainsString(
            DeceasedExportStyles::STATUS_TITLE,
            file_get_contents(app_path('Http/Controllers/Api/V4/AdminCrudControllerV4.php'))
        );
    }
}
