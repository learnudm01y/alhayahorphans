<?php

namespace Tests\Feature;

use App\Http\Controllers\UnifiedFileManagementController;
use App\Models\User;
use App\Services\ExcelValidationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExcelFamilyMemberUpdateTest extends TestCase
{
    private string $isolatedStorage;

    private array $workbooks = [];

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/excel-family-update-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'array',
                'session.driver' => 'array',
                'logging.default' => 'null',
                'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        foreach ($this->workbooks as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        try {
            parent::tearDown();
        } finally {
            if (isset($this->isolatedStorage)) {
                (new Filesystem)->deleteDirectory($this->isolatedStorage);
            }
        }
    }

    private function createSchema(): void
    {
        Schema::create('data', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('data_id_number')->nullable();
            $table->string('file_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_family_name')->nullable();
        });

        Schema::create('re_people', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->bigInteger('person_id')->nullable();
            $table->date('person_birth_date')->nullable();
            $table->integer('person_age')->nullable();
            $table->integer('person_gender')->nullable();
            $table->unsignedBigInteger('person_health_status')->nullable();
            $table->unsignedBigInteger('person_type_of_guarantee')->nullable();
            $table->string('person_note')->nullable();
            $table->timestamps();
        });

        Schema::create('health_statuses', function (Blueprint $table): void {
            $table->bigIncrements('id');
        });
        DB::table('health_statuses')->insert([['id' => 0], ['id' => 1], ['id' => 2]]);
    }

    private function guardColumn(string $identity, string $fileId): void
    {
        DB::table('data')->insert([
            'data_id_number' => $identity,
            'file_id_number' => $fileId,
            'data_first_name' => 'محمد',
            'data_family_name' => 'علي',
        ]);
    }

    private function workbook(array $rows, array $headers = null): string
    {
        $headers ??= [
            'registration_id', 'person_id', 'first_name', 'second_name', 'third_name',
            'last_name', 'person_birth_date', 'person_age', 'person_gender',
            'person_health_status', 'person_note',
        ];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $rowNumber = 2;
        foreach ($rows as $row) {
            $sheet->fromArray(array_map(fn ($value) => $value ?? '', $row), null, 'A' . $rowNumber);
            $rowNumber++;
        }

        $path = tempnam(sys_get_temp_dir(), 'enet_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $this->workbooks[] = $path;

        return $path;
    }

    private function validate(string $path): array
    {
        return (new TestableFamilyUpdateValidationService)->validateExcelFile($path, 're_people');
    }

    private function rowOf(array $result, int $rowNumber): ?array
    {
        foreach ($result['valid_rows'] as $row) {
            if ($row['row_number'] === $rowNumber) {
                return $row;
            }
        }

        return null;
    }

    public function test_existing_person_of_same_guardian_is_classified_as_update(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 71,
            'registration_id' => '123456',
            'person_id' => '408766194',
            'first_name' => 'احمد',
            'second_name' => 'علي',
            'third_name' => 'حسن',
            'last_name' => 'سالم',
            'person_age' => 10,
            'person_note' => 'سليم',
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '408766194', 'احمد', '', '', 'سالم', '', '12', '1', '1', 'مريض'],
        ]));

        $this->assertTrue($result['can_proceed']);
        $row = $this->rowOf($result, 2);
        $this->assertNotNull($row);
        $this->assertSame('update', $row['action']);
        $this->assertSame(71, $row['existing_id']);
        $this->assertSame(1, $result['statistics']['update_rows']);
    }

    public function test_update_payload_never_contains_blank_cells(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 71,
            'registration_id' => '123456',
            'person_id' => '408766194',
            'second_name' => 'علي',
            'third_name' => 'حسن',
            'person_age' => 10,
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '408766194', 'احمد', '', '   ', 'سالم', '', '12', '1', '1', 'مريض'],
        ]));

        $row = $this->rowOf($result, 2);
        $this->assertSame('update', $row['action']);
        $this->assertArrayHasKey('first_name', $row['update_data']);
        $this->assertArrayNotHasKey('second_name', $row['update_data']);
        $this->assertArrayNotHasKey('third_name', $row['update_data']);
    }

    public function test_unlinked_existing_person_is_classified_as_link_and_update(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 88,
            'registration_id' => null,
            'person_id' => '414606715',
            'first_name' => 'خالد',
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '414606715', 'خالد', 'سالم', '', 'فلاح', '', '9', '1', '1', 'سليم'],
        ]));

        $row = $this->rowOf($result, 2);
        $this->assertSame('link_and_update', $row['action']);
        $this->assertSame(88, $row['existing_id']);
        $this->assertSame('123456', $row['guardian_file_id']);
        $this->assertSame(1, $result['statistics']['link_rows']);
    }

    public function test_unknown_person_is_classified_as_insert(): void
    {
        $this->guardColumn('9900000001', '123456');

        $result = $this->validate($this->workbook([
            ['9900000001', '500000001', 'ياسر', 'سالم', '', 'فلاح', '2015-01-01', '10', '1', '1', 'سليم'],
        ]));

        $row = $this->rowOf($result, 2);
        $this->assertSame('insert', $row['action']);
        $this->assertNull($row['existing_id']);
        $this->assertSame(1, $result['statistics']['insert_rows']);
    }

    public function test_person_linked_to_another_guardian_is_a_conflict(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 91,
            'registration_id' => '654321',
            'person_id' => '414606723',
            'first_name' => 'سعيد',
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '414606723', 'سعيد', 'سالم', '', 'فلاح', '', '8', '1', '1', 'سليم'],
        ]));

        $this->assertSame(1, $result['statistics']['conflict_rows']);
        $this->assertSame(0, $result['statistics']['valid_rows']);
        $this->assertSame('linked_to_other_guardian', $result['invalid_rows'][0]['errors'][0]['reason'] ?? null);
    }

    public function test_ambiguous_person_id_in_database_is_a_conflict(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            ['id' => 101, 'registration_id' => null, 'person_id' => '424443224'],
            ['id' => 102, 'registration_id' => null, 'person_id' => '424443224'],
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '424443224', 'عمر', 'سالم', '', 'فلاح', '', '7', '1', '1', 'سليم'],
        ]));

        $this->assertSame(1, $result['statistics']['conflict_rows']);
        $this->assertSame('duplicate_person_id_in_database', $result['invalid_rows'][0]['errors'][0]['reason'] ?? null);
    }

    public function test_identical_duplicate_rows_in_workbook_collapse_to_one_update(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 111,
            'registration_id' => '123456',
            'person_id' => '408766194',
        ]);

        $duplicate = ['9900000001', '408766194', 'احمد', 'علي', '', 'سالم', '', '12', '1', '1', 'سليم'];
        $result = $this->validate($this->workbook([$duplicate, $duplicate, $duplicate]));

        $this->assertCount(1, $result['valid_rows']);
        $this->assertSame('update', $result['valid_rows'][0]['action']);
        $this->assertSame(2, $result['statistics']['skipped_rows']);
    }

    public function test_conflicting_duplicate_rows_in_workbook_are_rejected(): void
    {
        $this->guardColumn('9900000001', '123456');

        $result = $this->validate($this->workbook([
            ['9900000001', '500000002', 'ياسر', 'سالم', '', 'فلاح', '', '10', '1', '1', 'سليم'],
            ['9900000001', '500000002', 'ياسر', 'سالم', '', 'فلاح', '', '11', '1', '1', 'مريض'],
        ]));

        $this->assertSame(0, $result['statistics']['valid_rows']);
        $this->assertSame(2, $result['statistics']['conflict_rows']);
        $this->assertSame('conflicting_duplicate_in_file', $result['invalid_rows'][0]['errors'][0]['reason'] ?? null);
    }

    public function test_controller_updates_existing_person_without_blanking_columns(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 121,
            'registration_id' => '123456',
            'person_id' => '408766194',
            'first_name' => 'قديم',
            'second_name' => 'علي',
            'third_name' => 'حسن',
            'last_name' => 'سالم',
            'person_note' => 'سليم',
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '408766194', 'جديد', '', '', 'سالم', '', '12', '1', '1', 'مريض'],
        ]));

        $this->assertSame('update', $result['valid_rows'][0]['action']);

        [$response, $validRows] = $this->runImport($result);

        $payload = $response->getData(true);
        $this->assertTrue($payload['success']);
        $this->assertSame(1, $payload['import_result']['updated_rows']);
        $this->assertSame(0, $payload['import_result']['imported_rows']);

        $person = DB::table('re_people')->where('id', 121)->first();
        $this->assertSame('جديد', $person->first_name);
        $this->assertSame('علي', $person->second_name);
        $this->assertSame('حسن', $person->third_name);
        $this->assertSame(12, (int) $person->person_age);
        $this->assertSame('مريض', $person->person_note);
    }

    public function test_controller_links_and_inserts_in_same_run(): void
    {
        $this->guardColumn('9900000001', '123456');
        DB::table('re_people')->insert([
            'id' => 131,
            'registration_id' => null,
            'person_id' => '414606715',
            'first_name' => 'خالد',
        ]);

        $result = $this->validate($this->workbook([
            ['9900000001', '414606715', 'خالد', 'سالم', '', 'فلاح', '', '9', '1', '1', 'سليم'],
            ['9900000001', '500000003', 'منى', 'سالم', '', 'فلاح', '2016-02-02', '8', '2', '1', 'سليم'],
        ]));

        [$response] = $this->runImport($result);
        $payload = $response->getData(true);

        $this->assertTrue($payload['success']);
        $this->assertSame(1, $payload['import_result']['linked_rows']);
        $this->assertSame(1, $payload['import_result']['imported_rows']);

        $linked = DB::table('re_people')->where('id', 131)->first();
        $this->assertSame('123456', (string) $linked->registration_id);
        $this->assertSame('سالم', $linked->second_name);

        $this->assertSame(1, DB::table('re_people')->where('person_id', '500000003')->count());
    }

    private function runImport(array $result): array
    {
        $user = new User(['name' => 'Excel Update Test', 'email' => 'excel-update@example.test']);
        $user->id = 5;
        $this->actingAs($user);

        $relativePath = 'temp/excel_validation/workbook.xlsx';
        Storage::disk('public')->put($relativePath, 'xlsx');

        $validationId = 'excel-family-update-validation';
        session([$validationId => [
            'validation_result' => $result,
            'full_path' => Storage::disk('public')->path($relativePath),
            'target_table' => 're_people',
            'temp_file_path' => $relativePath,
            'file_name' => 'workbook.xlsx',
            'user_id' => $user->id,
        ]]);

        $controller = new UnifiedFileManagementController;
        $request = Request::create('/admin/file/import-validated-excel', 'POST', [
            'validation_id' => $validationId,
        ]);

        return [$controller->importValidatedExcel($request), $result['valid_rows']];
    }
}

class TestableFamilyUpdateValidationService extends ExcelValidationService
{
    protected function getTableStructure($tableName)
    {
        $nullable = ['type' => 'varchar(255)', 'null' => true, 'key' => '', 'default' => null, 'extra' => ''];

        return [
            'registration_id' => $nullable,
            'sponsorship_status' => $nullable,
            'first_name' => $nullable,
            'second_name' => $nullable,
            'third_name' => $nullable,
            'last_name' => $nullable,
            'person_id' => ['type' => 'bigint(20)', 'null' => true, 'key' => '', 'default' => null, 'extra' => ''],
            'person_birth_date' => ['type' => 'date', 'null' => true, 'key' => '', 'default' => null, 'extra' => ''],
            'person_age' => ['type' => 'int(11)', 'null' => true, 'key' => '', 'default' => null, 'extra' => ''],
            'person_gender' => ['type' => 'int(11)', 'null' => true, 'key' => '', 'default' => null, 'extra' => ''],
            'person_health_status' => $nullable,
            'person_type_of_guarantee' => $nullable,
            'person_note' => $nullable,
        ];
    }
}
