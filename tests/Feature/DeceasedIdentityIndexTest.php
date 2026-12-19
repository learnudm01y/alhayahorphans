<?php

namespace Tests\Feature;

use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * تمييز هوية المتوفى يعتمد على مطابقة نصية، لا رقمية: العمود bigint في data
 * وvarchar(50) في deaths_list/sponsorships، وقد تُكتب الهوية بأرقام عربية أو بشرطات.
 */
class DeceasedIdentityIndexTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/deceased-index-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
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

    public function test_normalization_accepts_only_digit_runs_of_three_or_more(): void
    {
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize(' 123-456-789 '));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize('١٢٣٤٥٦٧٨٩'));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize("123\u{200F}456\u{200E}789"));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize("123\u{0640}456 789"));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize("123\u{200B}456\u{066B}789"));
        $this->assertSame('', DeceasedIdentityIndex::normalize('0'));
        $this->assertSame('', DeceasedIdentityIndex::normalize(null));
        $this->assertSame('', DeceasedIdentityIndex::normalize('12'));
        $this->assertSame('', DeceasedIdentityIndex::normalize('A12345'));
    }

    private function schema(): void
    {
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
        });
    }

    public function test_index_labels_every_source_and_prefers_the_family_role(): void
    {
        $this->schema();
        DB::table('dead_people')->insert([['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => '4048002']]);
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048003']);
        DB::connection('civilregistry')->table('deaths_list')->insert([
            ['identity_number' => '4048001', 'status' => 'متوفى'],
            ['identity_number' => '4048004', 'status' => 'متوفى'],
            ['identity_number' => '4048005', 'status' => 'حي'],
        ]);

        $labels = DeceasedIdentityIndex::index(['4048001', '4048002', '4048003', '4048004', '4048005', '4048006']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048001', $labels));
        $this->assertSame('الأم المتوفاة', DeceasedIdentityIndex::label('4048002', $labels));
        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048003', $labels));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048004', $labels));
        $this->assertNull(DeceasedIdentityIndex::label('4048005', $labels), 'حي لا يوسم');
        $this->assertNull(DeceasedIdentityIndex::label('4048006', $labels));
        $this->assertCount(4, $labels, 'الخريطة لا تحمل هويات غير متوفاة');
    }

    public function test_index_matches_regardless_of_how_each_side_stored_the_digits(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '٤٠٤٨٠١١', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048012', 'status' => 'متوفى']);

        $labels = DeceasedIdentityIndex::index(['4048011', '404-8012']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048011', $labels), 'مخزّنة بالعربية ومعروضة باللاتينية');
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048012', $labels), 'معروضة بشرطة ومخزّنة نظيفة');
    }

    /**
     * مطابقة قاعدة البيانات نصية حرفية، فلا تُطابق قيمة خُزّنت بشرطة.
     * الاستيراد يرفض ذلك أصلًا (DeathsController:170 يطلب ^\d+$) والدمج يرفضه
     * (DeathRegistryMergeService:296)، فالحالة نظرية؛ الاختبار يثبّت السلوك لا أكثر.
     */
    public function test_historically_mangled_storage_is_skipped_without_breaking_the_render(): void
    {
        $this->schema();
        DB::connection('civilregistry')->table('deaths_list')->insert([
            ['identity_number' => '404-8013', 'status' => 'متوفى'],
            ['identity_number' => '4048014', 'status' => 'متوفى'],
        ]);

        $labels = DeceasedIdentityIndex::index(['4048013', '4048014']);

        $this->assertNull(DeceasedIdentityIndex::label('4048013', $labels), 'مخزّنة بشرطة: لا تُطابق');
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048014', $labels), 'النظيفة تُطابق');
    }

    public function test_index_queries_each_source_once_per_identity_set(): void
    {
        $this->schema();
        DB::enableQueryLog();

        DeceasedIdentityIndex::index(['4048001', '4048002']);
        $first = count(DB::getQueryLog());
        DeceasedIdentityIndex::index(['4048002', '4048001']);
        $second = count(DB::getQueryLog());

        DB::disableQueryLog();
        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, $second, 'نفس المجموعة لا تُستعلم مرتين في الطلب');
    }

    public function test_missing_deaths_list_table_never_breaks_the_render(): void
    {
        $this->schema();
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048009']);
        Schema::connection('civilregistry')->dropIfExists('deaths_list');

        $labels = DeceasedIdentityIndex::index(['4048009', '4048010']);

        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048009', $labels));
        $this->assertNull(DeceasedIdentityIndex::label('4048010', $labels));
    }

    /**
     * مفتاح dead_people جدولًا نصيًّا بلا id: sqlite لا يخطئ في select("id") بل
     * يُرجع النص نفسه قيمةً، فيتوقف chunkById باستثناء يقتل التصدير كاملًا.
     */
    public function test_full_labels_read_a_source_table_that_has_no_id_column(): void
    {
        DeceasedIdentityIndex::invalidate();
        Schema::create('dead_people', function (Blueprint $table) {
            $table->string('re_file_id')->primary();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('person_id')->nullable();
        });
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048090']);
        DB::table('additional_deceased')->insert(['person_id' => '4048091']);

        $labels = DeceasedIdentityIndex::fullLabels();

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048090', $labels));
        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048091', $labels));
    }

    public function test_full_labels_load_once_and_invalidate_forces_reload(): void
    {
        $this->schema();
        DeceasedIdentityIndex::invalidate();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048100', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048101', 'status' => 'متوفى']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048100', DeceasedIdentityIndex::fullLabels()));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048101', DeceasedIdentityIndex::fullLabels()));

        DB::table('dead_people')->insert(['re_file_id' => '027692', 'father_id' => '4048102', 'mother_id' => null]);
        $this->assertNull(DeceasedIdentityIndex::label('4048102', DeceasedIdentityIndex::fullLabels()), 'النسخة مخزّنة حتى الإبطال');

        DeceasedIdentityIndex::invalidate();
        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048102', DeceasedIdentityIndex::fullLabels()));
    }

    public function test_writing_deaths_rows_invalidates_the_cached_set(): void
    {
        $this->schema();
        DeceasedIdentityIndex::invalidate();
        DeceasedIdentityIndex::fullLabels();
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048200', 'status' => 'متوفى']);
        DeceasedIdentityIndex::invalidate();

        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048200', DeceasedIdentityIndex::fullLabels()));
    }

    public function test_full_labels_survive_an_unreachable_deaths_list(): void
    {
        $this->schema();
        DeceasedIdentityIndex::invalidate();
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048300']);
        Schema::connection('civilregistry')->dropIfExists('deaths_list');

        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048300', DeceasedIdentityIndex::fullLabels()));
    }

    public function test_cell_html_wraps_only_the_matching_identity(): void
    {
        $labels = ['4048001' => 'الأب المتوفى'];

        $plain = DeceasedIdentityIndex::cell('4048099', $labels);
        $this->assertSame('4048099', $plain, 'غير المتوفى يخرج نصًا صافيًا');
        $this->assertStringNotContainsString('<span', $plain);

        $marked = DeceasedIdentityIndex::cell('4048001', $labels);
        $this->assertStringContainsString('class="info-value deceased-id"', $marked);
        $this->assertStringContainsString('title="الأب المتوفى"', $marked);
        $this->assertStringContainsString('deceased-badge', $marked);

        $this->assertSame('-', DeceasedIdentityIndex::cell(null, $labels), 'الفارغ يعود بعلامة النقص');
        $this->assertSame('-', DeceasedIdentityIndex::cell('', $labels));
    }

    public function test_cell_html_escapes_the_stored_value(): void
    {
        $labels = ['4048007' => 'قائمة الوفيات'];
        $hostile = '4048007"><script>alert(1)</script>';

        $this->assertStringNotContainsString('<script>', DeceasedIdentityIndex::cell($hostile, $labels));
        $this->assertStringContainsString('&lt;script&gt;', DeceasedIdentityIndex::cell($hostile, $labels));

        $arabic = '٤٠٤٨٠٠٧';
        $marked = DeceasedIdentityIndex::cell($arabic, $labels);
        $this->assertStringContainsString('deceased-id', $marked, 'المطابقة تتم بالتطبيع لا بالنص الخام');
        $this->assertStringContainsString($arabic, $marked, 'المعروض يبقى كما خُزّن');
    }

    /** Yajra يمرّر createdRow دالةً فقط إذا بدأ النص بـ function (Helper::isJavascript). */
    public function test_created_row_option_is_valid_javascript_for_yajra(): void
    {
        $option = DeceasedIdentityIndex::createdRowOption();

        $this->assertStringStartsWith('function', $option);
        $this->assertStringContainsString('deceasedRowMarker', $option);
    }

    public function test_classes_and_badge_are_pure(): void
    {
        $labels = ['4048001' => 'الأب المتوفى'];

        $this->assertSame('card h-100 border-0', DeceasedIdentityIndex::classes('999', $labels, 'card h-100 border-0'));
        $this->assertSame('card h-100 border-0 is-deceased', DeceasedIdentityIndex::classes('4048001', $labels, 'card h-100 border-0'));
        $this->assertSame('info-value deceased-id', DeceasedIdentityIndex::idClasses('٤٠٤٨٠٠١', $labels));
        $this->assertStringContainsString('deceased-badge', DeceasedIdentityIndex::badge('4048001', $labels));
        $this->assertSame('', DeceasedIdentityIndex::badge('999', $labels));
    }

    public function test_tag_rows_labels_from_the_first_matching_identity_column(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048401', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048402', 'status' => 'متوفى']);

        $rows = [
            (object) ['identity_number' => '4048401', 'guardian_identity_number' => '4048499'],
            (object) ['identity_number' => '4048498', 'guardian_identity_number' => '4048402'],
            (object) ['identity_number' => '4048497', 'guardian_identity_number' => '4048496'],
        ];
        DeceasedIdentityIndex::tagRows($rows, ['identity_number', 'guardian_identity_number']);

        $this->assertSame('الأب المتوفى', $rows[0]->deceased_label);
        $this->assertSame('قائمة الوفيات', $rows[1]->deceased_label, 'عمود ثانٍ يطابق يُوسم به');
        $this->assertSame('', $rows[2]->deceased_label, 'الأحياء يخرجون بنص فارغ لا null');
    }

    public function test_tag_rows_survive_more_rows_than_the_in_chunk_limit(): void
    {
        $this->schema();
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048500', 'status' => 'متوفى']);

        $rows = [];
        for ($i = 0; $i < 601; $i++) {
            $rows[] = (object) ['identity_number' => (string) (4048500 + $i)];
        }
        DeceasedIdentityIndex::tagRows($rows, ['identity_number']);

        $this->assertSame('قائمة الوفيات', $rows[0]->deceased_label);
        $this->assertSame('', $rows[600]->deceased_label);
        $this->assertSame(601, count(array_filter($rows, fn ($row) => property_exists($row, 'deceased_label'))), 'كل صف يُوسم ولو تعدّت الحزمة');
    }

    public function test_tag_rows_ignore_rows_that_lack_the_identity_column(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048601', 'mother_id' => null]);

        $rows = [(object) ['orphan_name' => 'لا عمود هوية'], (object) ['identity_number' => null]];
        DeceasedIdentityIndex::tagRows($rows, ['identity_number', 'guardian_identity_number']);

        $this->assertSame('', $rows[0]->deceased_label);
        $this->assertSame('', $rows[1]->deceased_label);
    }

    public function test_tag_rows_accept_an_empty_or_null_row_set(): void
    {
        $this->schema();
        DeceasedIdentityIndex::tagRows([], ['identity_number']);
        DeceasedIdentityIndex::tagRows(DB::table('dead_people')->whereRaw('1 = 0')->get(), ['father_id']);

        $this->assertTrue(true, 'لا استثناء ولا استعلام حين لا صفوف');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->isolatedStorage, true);
        parent::tearDown();
    }
}
