<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RecordsManagementEditController;
use App\Models\Data;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\After;
use Tests\TestCase;

/**
 * صفحة admin/records-management/{id}/show تعرض تواريخ السجل للقراءة فقط:
 * تاريخ التسجيل، تاريخ آخر تعديل للسجل، وتاريخ آخر نشاط على الملف.
 */
class RecordTimestampsTest extends TestCase
{
    private string $compiledViewsPath;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->compiledViewsPath = sys_get_temp_dir().'/record-timestamps-views-'.bin2hex(random_bytes(8));
        (new Filesystem)->ensureDirectoryExists($this->compiledViewsPath);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'array',
                'session.driver' => 'array',
                'logging.default' => 'null',
                'queue.default' => 'sync',
                'view.compiled' => $this->compiledViewsPath,
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->migrateRecordSchema();
    }

    #[After]
    protected function removeCompiledViews(): void
    {
        (new Filesystem)->deleteDirectory($this->compiledViewsPath);
    }

    private function migrateRecordSchema(): void
    {
        (new class extends Migration
        {
            public function up(): void
            {
                \Schema::create('data', function (Blueprint $table): void {
                    $table->id();
                    $table->string('file_id_number', 50)->nullable();
                    $table->unsignedBigInteger('data_id_number')->nullable();
                    $table->timestamps();
                });
                \Schema::create('re_people', function (Blueprint $table): void {
                    $table->id();
                    $table->string('registration_id', 50)->nullable();
                    $table->unsignedBigInteger('person_id')->nullable();
                    $table->timestamps();
                });
                \Schema::create('dead_people', function (Blueprint $table): void {
                    $table->id();
                    $table->string('re_file_id', 50)->nullable();
                    $table->integer('father_id')->nullable();
                    $table->integer('mother_id')->nullable();
                    $table->timestamps();
                });
                \Schema::create('attachments', function (Blueprint $table): void {
                    $table->id();
                    $table->string('person_identity_number')->nullable();
                    $table->timestamps();
                });
                \Schema::create('additional_deceased', function (Blueprint $table): void {
                    $table->id();
                    $table->string('re_file_id', 50)->nullable();
                    $table->string('person_id', 20)->nullable();
                    $table->timestamps();
                });
                \Schema::create('portal_general_registration_field_values', function (Blueprint $table): void {
                    $table->id();
                    $table->string('file_id_number', 50)->nullable();
                    $table->timestamps();
                });
            }
        })->up();
    }

    private function timestamps(Data $data): array
    {
        $controller = app(RecordsManagementEditController::class);

        return (new \ReflectionMethod($controller, 'buildRecordTimestamps'))->invoke($controller, $data);
    }

    private function record(array $attributes = []): Data
    {
        $id = DB::table('data')->insertGetId(array_merge([
            'file_id_number' => '055001',
            'data_id_number' => 900123450,
            'created_at' => '2025-05-06 10:00:00',
            'updated_at' => '2025-09-01 12:30:00',
        ], $attributes));

        return Data::findOrFail($id);
    }

    public function test_registration_and_record_update_dates_come_from_the_data_row(): void
    {
        $result = $this->timestamps($this->record());

        $this->assertSame([
            'تاريخ التسجيل',
            'تاريخ آخر تعديل للسجل',
            'تاريخ آخر نشاط على الملف',
        ], array_keys($result));
        $this->assertSame('2025-05-06 10:00', $result['تاريخ التسجيل']);
        $this->assertSame('2025-09-01 12:30', $result['تاريخ آخر تعديل للسجل']);
        $this->assertSame('2025-09-01 12:30', $result['تاريخ آخر نشاط على الملف']);
    }

    public function test_family_member_edit_is_last_activity_but_not_a_record_edit(): void
    {
        DB::table('re_people')->insert([
            'registration_id' => '055001', 'person_id' => 900123451,
            'created_at' => '2025-06-01 08:00:00', 'updated_at' => '2026-02-03 08:15:00',
        ]);

        $result = $this->timestamps($this->record());

        $this->assertSame('2025-09-01 12:30', $result['تاريخ آخر تعديل للسجل']);
        $this->assertSame('2026-02-03 08:15', $result['تاريخ آخر نشاط على الملف']);
    }

    public function test_attachment_of_deceased_parent_counts_as_file_activity(): void
    {
        DB::table('dead_people')->insert([
            're_file_id' => '055001', 'father_id' => 700000001, 'mother_id' => 700000002,
            'created_at' => '2025-04-01 07:00:00', 'updated_at' => '2025-04-01 07:00:00',
        ]);
        DB::table('attachments')->insert([
            'person_identity_number' => '700000001',
            'created_at' => '2026-03-04 09:20:00', 'updated_at' => '2026-03-04 09:20:00',
        ]);

        $result = $this->timestamps($this->record());

        $this->assertSame('2026-03-04 09:20', $result['تاريخ آخر نشاط على الملف']);
    }

    public function test_attachment_of_an_unrelated_identity_is_ignored(): void
    {
        DB::table('attachments')->insert([
            'person_identity_number' => '999888777',
            'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00',
        ]);

        $this->assertSame('2025-09-01 12:30', $this->timestamps($this->record())['تاريخ آخر نشاط على الملف']);
    }

    public function test_attachment_of_additional_deceased_counts_as_file_activity(): void
    {
        DB::table('additional_deceased')->insert([
            're_file_id' => '055001', 'person_id' => '700000009',
            'created_at' => '2025-07-07 07:00:00', 'updated_at' => '2025-07-07 07:00:00',
        ]);
        DB::table('attachments')->insert([
            'person_identity_number' => '700000009',
            'created_at' => '2026-04-05 11:45:00', 'updated_at' => '2026-04-05 11:45:00',
        ]);

        $this->assertSame('2026-04-05 11:45', $this->timestamps($this->record())['تاريخ آخر نشاط على الملف']);
    }

    public function test_portal_field_edit_counts_as_file_activity(): void
    {
        DB::table('portal_general_registration_field_values')->insert([
            'file_id_number' => '055001',
            'created_at' => '2025-08-08 08:08:00', 'updated_at' => '2026-05-09 16:40:00',
        ]);

        $result = $this->timestamps($this->record());

        $this->assertSame('2025-09-01 12:30', $result['تاريخ آخر تعديل للسجل']);
        $this->assertSame('2026-05-09 16:40', $result['تاريخ آخر نشاط على الملف']);
    }

    public function test_missing_related_tables_degrade_instead_of_breaking_the_page(): void
    {
        foreach (['re_people', 'dead_people', 'attachments', 'additional_deceased', 'portal_general_registration_field_values'] as $table) {
            \Schema::drop($table);
        }

        $result = $this->timestamps($this->record());

        $this->assertSame('2025-05-06 10:00', $result['تاريخ التسجيل']);
        $this->assertSame('2025-09-01 12:30', $result['تاريخ آخر نشاط على الملف']);
    }

    public function test_missing_timestamp_column_is_shown_as_placeholder(): void
    {
        $data = $this->record(['created_at' => null]);

        $this->assertSame('-', $this->timestamps($data)['تاريخ التسجيل']);
    }

    public function test_rendered_blocks_are_read_only_and_carry_the_three_dates(): void
    {
        $source = File::get(dirname(__DIR__, 2).'/resources/views/admin/dashboard/records_management/show.blade.php');
        $this->assertSame(1, preg_match('/@foreach\(\$recordTimestamps.*?@endforeach/s', $source, $match));

        $html = Blade::render($match[0], ['recordTimestamps' => $this->timestamps($this->record())]);

        $this->assertSame(3, substr_count($html, 'col-md-4 col-6 mb-2'));
        $this->assertStringContainsString('تاريخ التسجيل</div>', $html);
        $this->assertStringContainsString('تاريخ آخر تعديل للسجل</div>', $html);
        $this->assertStringContainsString('تاريخ آخر نشاط على الملف</div>', $html);
        $this->assertStringContainsString('2025-05-06 10:00', $html);
        $this->assertStringContainsString('2025-09-01 12:30', $html);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString('<button', $html);
    }

    public function test_show_view_binds_the_read_only_dates_and_compiles_cleanly(): void
    {
        $view = dirname(__DIR__, 2).'/resources/views/admin/dashboard/records_management/show.blade.php';
        $source = File::get($view);
        $this->assertStringContainsString('$recordTimestamps as $dateLabel => $dateValue', $source);

        $controller = File::get(dirname(__DIR__, 2).'/app/Http/Controllers/Admin/RecordsManagementEditController.php');
        $this->assertMatchesRegularExpression('/compact\([^)]*\'recordTimestamps\'[^)]*\)/', $controller);

        $compiled = app('blade.compiler')->compileString($source);
        $compiledFile = $this->compiledViewsPath.'/show-compiled.php';
        File::put($compiledFile, $compiled);
        $lint = shell_exec('php -l '.escapeshellarg($compiledFile).' 2>&1');
        $this->assertStringContainsString('No syntax errors detected', (string) $lint);
    }
}
