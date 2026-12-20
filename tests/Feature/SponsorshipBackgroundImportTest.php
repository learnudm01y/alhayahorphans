<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SponsorshipController;
use App\Jobs\ImportSponsorshipsJob;
use App\Models\User;
use App\Services\ExportStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SponsorshipBackgroundImportTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/sponsorship-import-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0775, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'file',
                'cache.stores.file.path' => $this->isolatedStorage . '/framework/cache',
                'filesystems.disks.local.root' => $this->isolatedStorage . '/app',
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
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        DB::table('users')->insert(['id' => 41, 'name' => 'موظف اختبار']);
        Schema::create('server_sync_actions', function (Blueprint $table): void {
            $table->id();
            $table->string('action_type');
            $table->integer('entity_id');
            $table->text('payload');
            $table->string('status');
            $table->timestamps();
        });
        foreach (['sponsors', 'type_of_guarantee', 'sponsorship_statuses', 'bank_names'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('description')->nullable();
                $table->string('sponsor_name')->nullable();
                $table->string('sponsor_short_name')->nullable();
                $table->timestamps();
            });
        }
        foreach (['sponsors', 'type_of_guarantee', 'sponsorship_statuses'] as $name) {
            DB::table($name)->insert(['id' => 1, 'description' => 'اختبار']);
        }
        Schema::create('re_people', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('person_id');
            $table->string('registration_id')->nullable();
            $table->date('person_birth_date')->nullable();
            $table->integer('person_gender')->nullable();
            $table->integer('person_health_status')->nullable();
            foreach (['first_name', 'second_name', 'third_name', 'last_name'] as $name) {
                $table->string($name)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->id();
            $table->string('identity_number');
            $table->unsignedBigInteger('sponsor_id');
            $table->unsignedBigInteger('sponsorship_status_id')->default(1);
            foreach (['sponsored_birth_date', 'sponsorship_start_date', 'sponsorship_end_date'] as $name) {
                $table->date($name)->nullable();
            }
            foreach (['orphan_name', 'guardian_name', 'guardian_identity_number', 'internal_file_number', 'external_file_number', 'relation_id_number', 'updated_by', 'person_type', 'sponsoring_organization', 'notes'] as $name) {
                $table->text($name)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('data_id_number')->nullable();
            $table->string('file_id_number')->nullable();
        });
        Schema::create('dead_people', function (Blueprint $table): void {
            $table->id();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
        });
        DB::table('re_people')->insert([
            'person_id' => 123456789, 'registration_id' => '000001',
            'first_name' => 'قديم', 'second_name' => 'أب', 'third_name' => 'جد', 'last_name' => 'عائلة',
        ]);
        foreach ([1, 2] as $sponsorId) {
            DB::table('sponsorships')->insert([
                'identity_number' => '123456789', 'sponsor_id' => $sponsorId,
                'orphan_name' => 'الاسم القديم', 'guardian_name' => 'معيل مستقل',
                'guardian_identity_number' => '987654321', 'internal_file_number' => '000001',
            ]);
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function upload(array $rows = []): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(array_merge([
            ['نوع الشخص', 'رقم هوية المكفول', 'اسم المكفول'],
        ], $rows ?: [['فرد عائلة', '123456789', 'أحمد محمد محمود حسن']]));
        $path = $this->isolatedStorage . '/sample-' . Str::uuid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile($path, 'sample.xlsx', null, null, true);
    }

    private function request(array $params = [], ?UploadedFile $file = null, int $userId = 41): Request
    {
        $request = Request::create('/admin/sponsorships/import', 'POST', array_merge([
            'sponsor_id' => 1, 'sponsorship_type_id' => 1, 'sponsorship_status_id' => 1,
        ], $params), [], ['excel_file' => $file ?? $this->upload()]);
        $user = new User;
        $user->id = $userId;
        $user->role = 'admin';
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function runImport(Request $request): array
    {
        $this->assertTrue(method_exists(SponsorshipController::class, 'runImport'), 'Import processing must be callable by the worker without dispatching another job.');

        return app(SponsorshipController::class)->runImport($request, 41)->getData(true);
    }

    public function test_start_queues_once_without_processing_rows_even_with_sync_default(): void
    {
        Queue::fake();
        $id = (string) Str::uuid();
        $request = $this->request(['import_id' => $id, 'update_sponsored_name' => 1]);
        $response = app(SponsorshipController::class)->import($request);
        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame($id, $response->getData(true)['import_id']);
        $this->assertSame('الاسم القديم', DB::table('sponsorships')->value('orphan_name'));
        Queue::assertPushed(ImportSponsorshipsJob::class, fn ($job) => $job->connection === 'database');
        app(SponsorshipController::class)->import($request);
        Queue::assertPushed(ImportSponsorshipsJob::class, 1);
    }

    public function test_check_only_previews_names_without_writing_or_queueing(): void
    {
        Queue::fake();
        $response = app(SponsorshipController::class)->import($this->request(['check_only' => 1, 'update_sponsored_name' => 1]));
        $data = $response->getData(true);
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('name_changes', $data['validation']);
        $this->assertSame('أحمد محمد محمود حسن', $data['validation']['name_changes'][0]['new_name']);
        $this->assertSame('الاسم القديم', DB::table('sponsorships')->value('orphan_name'));
        $this->assertSame('قديم', DB::table('re_people')->value('first_name'));
        Queue::assertNothingPushed();
    }

    public function test_disabled_option_keeps_all_existing_names(): void
    {
        $result = $this->runImport($this->request(['update_sponsored_name' => 0]));
        $this->assertTrue($result['success']);
        $this->assertSame(['الاسم القديم', 'الاسم القديم'], DB::table('sponsorships')->pluck('orphan_name')->all());
        $this->assertSame('قديم', DB::table('re_people')->value('first_name'));
        $this->assertSame(0, $result['summary']['names_updated']);
    }

    public function test_enabled_option_updates_all_sponsors_and_splits_member_name(): void
    {
        $result = $this->runImport($this->request(['update_sponsored_name' => 1]));
        $this->assertTrue($result['success']);
        $this->assertSame(['أحمد محمد محمود حسن', 'أحمد محمد محمود حسن'], DB::table('sponsorships')->pluck('orphan_name')->all());
        $member = DB::table('re_people')->first();
        $this->assertSame(['أحمد', 'محمد', 'محمود', 'حسن'], [$member->first_name, $member->second_name, $member->third_name, $member->last_name]);
        $this->assertSame(['معيل مستقل', 'معيل مستقل'], DB::table('sponsorships')->pluck('guardian_name')->all());
        $this->assertSame(1, $result['summary']['names_updated']);
    }

    public function test_name_update_preserves_audit_history_and_emits_sync_actions(): void
    {
        $history = [['user_id' => 7, 'updated_at' => '2026-12-01 10:00:00', 'name' => 'موظف سابق']];
        DB::table('sponsorships')->update(['updated_by' => json_encode($history)]);
        $result = $this->runImport($this->request(['update_sponsored_name' => 1]));
        $this->assertSame(0, $result['summary']['name_errors']);
        $this->assertSame(2, DB::table('server_sync_actions')->where('action_type', 'update')->count());
        $updatedBy = json_decode(DB::table('sponsorships')->value('updated_by'), true);
        $this->assertSame($history[0], $updatedBy[0]);
        $this->assertSame(41, $updatedBy[1]['user_id']);
        $this->assertSame('موظف اختبار', $updatedBy[1]['name']);
    }

    public function test_missing_member_does_not_rename_existing_sponsorships(): void
    {
        DB::table('re_people')->delete();
        $result = $this->runImport($this->request(['update_sponsored_name' => 1], $this->upload([['غير محدد', '123456789', 'أحمد محمد محمود حسن']])));
        $this->assertTrue($result['success']);
        $this->assertSame('الاسم القديم', DB::table('sponsorships')->value('orphan_name'));
        $this->assertSame(1, $result['summary']['names_skipped']);
    }

    public function test_blank_excel_name_does_not_clear_existing_names(): void
    {
        $result = $this->runImport($this->request(['update_sponsored_name' => 1], $this->upload([['فرد عائلة', '123456789', '']])));
        $this->assertTrue($result['success']);
        $this->assertSame('الاسم القديم', DB::table('sponsorships')->value('orphan_name'));
        $this->assertSame('قديم', DB::table('re_people')->value('first_name'));
    }

    public function test_worker_runs_real_import_cleans_file_and_preserves_user(): void
    {
        Queue::fake();
        app(SponsorshipController::class)->import($this->request(['update_sponsored_name' => 1]));
        $jobs = Queue::pushed(ImportSponsorshipsJob::class);
        $this->assertCount(1, $jobs);
        $job = $jobs[0];
        $this->assertTrue(Storage::disk('local')->exists($job->path));
        $job->handle();
        $status = ExportStatus::get('sponsorship_import:' . $job->importId);
        $this->assertSame('completed', $status['stage']);
        $this->assertSame(1, $status['result']['summary']['names_updated']);
        $this->assertFalse(Storage::disk('local')->exists($job->path));
        $this->assertContains(41, array_column(json_decode(DB::table('sponsorships')->value('updated_by'), true), 'user_id'));
    }

    public function test_status_is_owned_and_latest_import_can_be_resumed(): void
    {
        Queue::fake();
        $response = app(SponsorshipController::class)->import($this->request());
        $this->assertSame(202, $response->getStatusCode());
        $this->assertTrue(method_exists(SponsorshipController::class, 'importStatus'));
        $latest = app(SponsorshipController::class)->importStatus($this->request())->getData(true);
        $this->assertSame('queued', $latest['status']['stage']);
        $this->assertArrayNotHasKey('path', $latest['status']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(SponsorshipController::class)->importStatus($this->request(['import_id' => $response->getData(true)['import_id']], userId: 42));
    }

    public function test_viewed_completed_import_disappears_after_dismiss(): void
    {
        Queue::fake();
        $response = app(SponsorshipController::class)->import($this->request());
        $importId = $response->getData(true)['import_id'];
        Queue::pushed(ImportSponsorshipsJob::class)[0]->handle();
        $this->assertSame('completed', ExportStatus::get('sponsorship_import:' . $importId)['stage']);

        $dismiss = app(SponsorshipController::class)->importStatusDismiss($this->request())->getData(true);
        $this->assertTrue($dismiss['success']);

        $this->assertNull(ExportStatus::get('sponsorship_import:' . $importId));
        $this->assertNull(app(SponsorshipController::class)->importStatus($this->request())->getData(true)['status']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(SponsorshipController::class)->importStatus($this->request(['import_id' => $importId]));
    }

    public function test_dismiss_keeps_running_imports_and_foreign_users_out(): void
    {
        Queue::fake();
        $response = app(SponsorshipController::class)->import($this->request());
        $importId = $response->getData(true)['import_id'];
        app(SponsorshipController::class)->importStatusDismiss($this->request());
        $this->assertSame('queued', app(SponsorshipController::class)->importStatus($this->request())->getData(true)['status']['stage']);

        Queue::pushed(ImportSponsorshipsJob::class)[0]->handle();
        app(SponsorshipController::class)->importStatusDismiss($this->request(['import_id' => $importId], userId: 42));
        $this->assertSame('completed', app(SponsorshipController::class)->importStatus($this->request())->getData(true)['status']['stage']);

        app(SponsorshipController::class)->importStatusDismiss($this->request());
        $this->assertNull(app(SponsorshipController::class)->importStatus($this->request())->getData(true)['status']);
    }

    public function test_import_never_writes_to_civil_registry(): void
    {
        Schema::connection('civilregistry')->create('persons', function (Blueprint $table): void {
            $table->bigInteger('CI_ID_NUM');
            foreach (['CI_FIRST_ARB', 'CI_FATHER_ARB', 'CI_GRAND_FATHER_ARB', 'CI_FAMILY_ARB'] as $name) {
                $table->string($name)->nullable();
            }
        });
        $registry = DB::connection('civilregistry')->table('persons');
        $registry->insert(['CI_ID_NUM' => 123456789, 'CI_FIRST_ARB' => 'اسم السجل المدني']);
        $before = $registry->get()->toArray();
        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if ($query->connectionName === 'civilregistry' && preg_match('/^\s*(insert|update|delete|replace|alter|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $result = $this->runImport($this->request(['update_sponsored_name' => 1]));
        $this->assertSame(1, $result['summary']['names_updated']);
        $this->assertEquals($before, $registry->get()->toArray());
        $this->assertSame([], $writes);
    }

    public function test_name_update_rolls_back_if_sponsorship_sync_fails(): void
    {
        Schema::drop('server_sync_actions');
        $result = $this->runImport($this->request(['update_sponsored_name' => 1]));
        $this->assertSame(1, $result['summary']['name_errors']);
        $this->assertSame('قديم', DB::table('re_people')->value('first_name'));
        $this->assertSame(['الاسم القديم', 'الاسم القديم'], DB::table('sponsorships')->pluck('orphan_name')->all());
    }

    public function test_completed_job_is_not_processed_twice(): void
    {
        Queue::fake();
        app(SponsorshipController::class)->import($this->request(['update_sponsored_name' => 1]));
        $job = Queue::pushed(ImportSponsorshipsJob::class)[0];
        $job->handle();
        $first = DB::table('sponsorships')->pluck('updated_by')->all();
        $job->handle();
        $this->assertSame($first, DB::table('sponsorships')->pluck('updated_by')->all());
        $this->assertSame(2, DB::table('server_sync_actions')->count());
    }

    public function test_failed_job_reports_failure_and_removes_file(): void
    {
        Queue::fake();
        app(SponsorshipController::class)->import($this->request());
        $job = Queue::pushed(ImportSponsorshipsJob::class)[0];
        $job->failed(new \RuntimeException('worker stopped'));
        $this->assertSame('failed', ExportStatus::get('sponsorship_import:' . $job->importId)['stage']);
        $this->assertFalse(Storage::disk('local')->exists($job->path));
        $this->assertSame(1, $job->tries);
        $this->assertTrue($job->failOnTimeout);
    }

    public function test_worker_helpers_do_not_depend_on_http_authentication(): void
    {
        foreach (['runImport', 'createGuardianFromCivilRegistry', 'createDeceasedFromCivilRegistry'] as $methodName) {
            $method = new \ReflectionMethod(SponsorshipController::class, $methodName);
            $lines = file($method->getFileName());
            $source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
            $this->assertStringNotContainsString('auth()', $source, $methodName);
        }
    }

    public function test_ui_exposes_disabled_default_and_resumable_polling(): void
    {
        $blade = file_get_contents(base_path('resources/views/admin/dashboard/sponsorships/sponsored.blade.php'));
        $this->assertMatchesRegularExpression('/name="update_sponsored_name"[^>]*value="0"[^>]*checked/', $blade);
        $this->assertStringContainsString('admin.sponsorships.import-status', $blade);
        $this->assertStringContainsString('name_changes', $blade);
        $this->assertStringContainsString('names_updated', $blade);
        $this->assertStringContainsString('summary.linked', $blade);
        $this->assertStringContainsString('summary.unlinked', $blade);
        $this->assertStringContainsString('admin.sponsorships.import-status.dismiss', $blade);
        $this->assertStringContainsString("$('#sponsorship_background_import').prop('hidden', true)", $blade);
        $this->assertStringContainsString("$('#importExcelForm input, #importExcelForm select').prop('disabled', true)", $blade);
    }
}
