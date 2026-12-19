<?php

namespace Tests\Feature;

use App\Models\Data;
use App\Services\RegistrationAutoAcceptService;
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
 * شرط حياة المعيل في القبول التلقائي: الوفاة من اتحاد المصادر الثلاثة،
 * وأي مصدر لا يُقرأ يعني الشك، والشك يعني لا اعتماد (سياسة الفشل المغلق).
 */
class RegistrationAutoAcceptGuardianAliveTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/auto-accept-alive-' . bin2hex(random_bytes(8));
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
        $this->createSchema();
        DeceasedIdentityIndex::invalidate();
    }

    protected function tearDown(): void
    {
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
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->date('data_birth_date')->nullable();
            $table->unsignedBigInteger('data_request_status')->nullable();
            $table->string('data_user_insert_data')->nullable();
            $table->timestamps();
        });

        Schema::create('request_status', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });
        DB::table('request_status')->insert([
            ['id' => 1, 'description' => 'مقبول'],
            ['id' => 2, 'description' => 'بانتظار المراجعة'],
        ]);

        Schema::create('dead_people', function (Blueprint $table): void {
            $table->string('re_file_id')->primary();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
            $table->timestamps();
        });

        Schema::create('additional_deceased', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('person_id')->nullable();
            $table->string('person_name')->nullable();
            $table->timestamps();
        });

        Schema::connection('civilregistry')->create('persons', function (Blueprint $table): void {
            $table->string('CI_ID_NUM')->primary();
            $table->string('CI_BIRTH_DT')->nullable();
            $table->integer('CI_DEAD_DT')->nullable();
        });

        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('identity_number')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
            $table->integer('civil_matched')->default(0);
            $table->string('source_file')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();
        });
    }

    private function pendingGuardian(string $identity = '300000001'): Data
    {
        DB::table('data')->insert([
            'file_id_number' => '7001',
            'data_id_number' => $identity,
            'data_first_name' => 'سامي',
            'data_family_name' => 'العلي',
            'data_birth_date' => '1980-04-04',
            'data_request_status' => 2,
            'data_user_insert_data' => 'N_user',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection('civilregistry')->table('persons')->insert([
            'CI_ID_NUM' => '300000001',
            'CI_BIRTH_DT' => '1980-04-04',
            'CI_DEAD_DT' => 0,
        ]);

        return Data::query()->orderByDesc('id')->firstOrFail();
    }

    /** @return array<string, array> الفحوصات مفهرسة بمفتاحها */
    private function checksFor(Data $data): array
    {
        $report = app(RegistrationAutoAcceptService::class)->evaluate($data);

        return collect($report['checks'])->keyBy('key')->all();
    }

    public function test_report_contains_a_guardian_life_check(): void
    {
        $checks = $this->checksFor($this->pendingGuardian());

        $this->assertArrayHasKey('guardian_alive', $checks);
        $this->assertSame('المعيل على قيد الحياة', $checks['guardian_alive']['label']);
    }

    public function test_life_check_passes_when_no_death_source_mentions_the_guardian(): void
    {
        $checks = $this->checksFor($this->pendingGuardian());

        $this->assertTrue($checks['guardian_alive']['passed'], $checks['guardian_alive']['detail']);
    }

    public function test_deceased_guardian_in_the_civil_deaths_list_blocks_auto_accept(): void
    {
        DB::connection('civilregistry')->table('deaths_list')->insert([
            'identity_number' => '300000001',
            'name' => 'سامي العلي',
            'status' => 'متوفى',
        ]);

        $check = $this->checksFor($this->pendingGuardian())['guardian_alive'];

        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('قائمة الوفيات', $check['detail']);
    }

    public function test_deceased_guardian_in_dead_people_blocks_auto_accept(): void
    {
        DB::table('dead_people')->insert(['re_file_id' => '7001', 'father_id' => '300000001']);

        $check = $this->checksFor($this->pendingGuardian())['guardian_alive'];

        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('الأب المتوفى', $check['detail']);
    }

    public function test_deceased_guardian_in_additional_deaths_blocks_auto_accept(): void
    {
        DB::table('additional_deceased')->insert(['person_id' => '300000001', 'person_name' => 'سامي']);

        $this->assertFalse($this->checksFor($this->pendingGuardian())['guardian_alive']['passed']);
    }

    public function test_life_check_blocks_identities_written_with_leading_zeros(): void
    {
        DB::connection('civilregistry')->table('deaths_list')->insert([
            'identity_number' => '300000001',
            'status' => 'متوفى',
        ]);

        // الطلب خزّن الهوية بصفر بادئ، والوفاة مسجّلة بلا صفر
        $check = $this->checksFor($this->pendingGuardian('0300000001'))['guardian_alive'];

        $this->assertFalse($check['passed']);
    }

    public function test_life_check_blocks_when_the_guardian_has_no_identity_number(): void
    {
        $data = $this->pendingGuardian();
        $data->data_id_number = '   ';
        $data->save();

        $check = $this->checksFor($data->fresh())['guardian_alive'];

        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('هوية', $check['detail']);
    }

    public function test_life_check_fails_closed_when_a_death_source_cannot_be_read(): void
    {
        Schema::dropIfExists('additional_deceased');

        $check = $this->checksFor($this->pendingGuardian())['guardian_alive'];

        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('additional_deceased', $check['detail']);
    }
}
