<?php

namespace Tests\Feature;

use App\Jobs\GenerateFamilyReportPdfJob;
use App\Models\User;
use App\Services\ExportStatus;
use App\Support\FamilyReportExport;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * بناء «تقرير العائلة» في الخلفية: مفتاح حالة لكل شخص، مهمة تكتب الملف،
 * ونقاط بدء/حالة/تنزيل تحرس ملكية الملف.
 */
class FamilyReportBackgroundExportTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/family-report-export-test-' . bin2hex(random_bytes(8));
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
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        foreach (['permissions', 'roles'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->id();
                $blueprint->string('name');
                $blueprint->string('guard_name');
                $blueprint->timestamps();
                $blueprint->unique(['name', 'guard_name']);
            });
        }
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_type', 'model_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_type', 'model_id']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->timestamps();
        });
        DB::table('data')->insert([
            ['id' => 14805, 'file_id_number' => '023304', 'data_id_number' => '801867805'],
        ]);
    }

    private function admin(): User
    {
        $user = User::create([
            'name' => 'موظف',
            'email' => 'staff-' . uniqid() . '@example.test',
            'password' => 'secret',
            'role' => 'admin',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** مهمة لا تشغّل كروم: تعيد بايتات ثابتة، أو ترمي استثناءً عند الطلب. */
    private function fakeJob(string $statusKey, int $userId, string $bytes = '%PDF-fake', ?string $throw = null): GenerateFamilyReportPdfJob
    {
        return new class (14805, ['person_type' => 'guardian'], $statusKey, $userId, $bytes, $throw) extends GenerateFamilyReportPdfJob {
            public function __construct(int $recordId, array $params, string $statusKey, int $userId, private string $pdfBytes, private ?string $failure)
            {
                parent::__construct($recordId, $params, $statusKey, $userId);
            }

            protected function renderPdf(): array
            {
                if ($this->failure !== null) {
                    throw new \RuntimeException($this->failure);
                }

                return ['pdf' => $this->pdfBytes, 'name' => 'family_report_438166027.pdf'];
            }
        };
    }

    // ── مفتاح الحالة ────────────────────────────────────────────────────────

    public function test_status_key_is_stable_for_the_same_person_and_sponsor(): void
    {
        $a = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);
        $b = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);

        $this->assertSame($a, $b, 'النقر الثاني على نفس الشخص يجب أن يجد نفس المفتاح');
        $this->assertTrue(FamilyReportExport::isValidStatusKey($a));
    }

    public function test_status_key_differs_for_every_person_and_every_sponsor(): void
    {
        $keys = [
            FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']),
            FamilyReportExport::statusKey(14805, ['member_id' => '46060']),
            FamilyReportExport::statusKey(14805, ['member_id' => '46061']),
            FamilyReportExport::statusKey(14805, ['person_type' => 'father']),
            FamilyReportExport::statusKey(14805, ['person_type' => 'additional_deceased', 'additional_id' => '9']),
            FamilyReportExport::statusKey(14805, ['member_id' => '46060', 'sponsor_id' => '24']),
            FamilyReportExport::statusKey(3655, ['person_type' => 'guardian']),
        ];

        $this->assertCount(count($keys), array_unique($keys), 'كل شخص/جمعية/ملف له بناء مستقل');
    }

    public function test_status_key_ignores_the_engine_and_unrelated_query_params(): void
    {
        $plain = FamilyReportExport::statusKey(14805, ['member_id' => '46060']);
        $noisy = FamilyReportExport::statusKey(14805, [
            'member_id' => '46060',
            'engine' => 'chromium',
            'utm_source' => 'whatever',
        ]);

        $this->assertSame($plain, $noisy);
    }

    public function test_malformed_status_key_is_rejected(): void
    {
        foreach (['', 'export_status:records:0:0:0:0', 'export_status:family_report:../evil'] as $bad) {
            $this->assertFalse(FamilyReportExport::isValidStatusKey($bad), "يجب رفض: {$bad}");
        }
    }

    // ── نقطة البدء ─────────────────────────────────────────────────────────

    public function test_start_returns_immediately_and_queues_exactly_one_job(): void
    {
        Queue::fake();
        $user = $this->admin();

        $response = $this->actingAs($user)
            ->postJson('/admin/records-management/14805/export-family-report', ['person_type' => 'guardian']);

        $response->assertOk()->assertJsonPath('success', true);
        $key = $response->json('status_key');
        $this->assertTrue(FamilyReportExport::isValidStatusKey($key));
        $this->assertSame(ExportStatus::STAGE_QUEUED, ExportStatus::get($key)['stage']);
        Queue::assertPushed(GenerateFamilyReportPdfJob::class, 1);
    }

    public function test_second_click_joins_the_running_build_instead_of_dispatching_again(): void
    {
        Queue::fake();
        $user = $this->admin();
        $key = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);
        ExportStatus::running($key, ['label' => 'تقرير']);

        $response = $this->actingAs($user)
            ->postJson('/admin/records-management/14805/export-family-report', ['person_type' => 'guardian']);

        $response->assertStatus(409)->assertJsonPath('status', ExportStatus::STAGE_RUNNING);
        Queue::assertNothingPushed();
    }

    public function test_start_rejects_a_record_that_does_not_exist(): void
    {
        Queue::fake();

        $this->actingAs($this->admin())
            ->postJson('/admin/records-management/999999/export-family-report', ['person_type' => 'guardian'])
            ->assertNotFound();

        Queue::assertNothingPushed();
    }

    // ── نقطة الحالة ────────────────────────────────────────────────────────

    public function test_status_endpoint_reports_missing_and_completed_builds(): void
    {
        $user = $this->admin();
        $missing = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);
        $this->actingAs($user)->getJson('/admin/records-management/export-family-report-status?key=' . urlencode($missing))
            ->assertNotFound();

        $done = FamilyReportExport::statusKey(14805, ['member_id' => '46060']);
        ExportStatus::finish($done, ['stage' => ExportStatus::STAGE_COMPLETED]);

        $response = $this->actingAs($user)->getJson('/admin/records-management/export-family-report-status?key=' . urlencode($done));
        $response->assertOk()->assertJsonPath('status.stage', ExportStatus::STAGE_COMPLETED);
        $this->assertStringContainsString('export-family-report-download', $response->json('download_url'));
    }

    // ── نقطة التنزيل ───────────────────────────────────────────────────────

    public function test_download_refuses_malformed_keys_and_unknown_builds(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->get('/admin/records-management/export-family-report-download?key=records')
            ->assertStatus(400);

        $unknown = FamilyReportExport::statusKey(14805, ['person_type' => 'father']);
        $this->actingAs($user)->get('/admin/records-management/export-family-report-download?key=' . urlencode($unknown))
            ->assertNotFound();
    }

    public function test_download_refuses_a_build_owned_by_another_employee(): void
    {
        $key = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);
        $this->fakeJob($key, 777)->handle();

        $this->actingAs($this->admin())
            ->get('/admin/records-management/export-family-report-download?key=' . urlencode($key))
            ->assertForbidden();
    }

    public function test_download_serves_the_built_pdf_then_removes_it(): void
    {
        $user = $this->admin();
        $key = FamilyReportExport::statusKey(14805, ['member_id' => '46060']);
        $this->fakeJob($key, $user->id, '%PDF-owner-check')->handle();

        $path = FamilyReportExport::pathFor($key);
        $this->assertFileExists($path);

        $response = $this->actingAs($user)
            ->get('/admin/records-management/export-family-report-download?key=' . urlencode($key));

        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));

        // استجابة التنزيل من نوع BinaryFileResponse: الجسم يُكتب عند الإرسال فقط.
        ob_start();
        $response->baseResponse->sendContent();
        $body = (string) ob_get_clean();

        $this->assertSame('%PDF-owner-check', $body);
        $this->assertFileDoesNotExist($path, 'الملف يُحذف بعد الإرسال');
    }

    public function test_download_keeps_the_person_based_file_name_of_the_old_export(): void
    {
        $user = $this->admin();
        $key = FamilyReportExport::statusKey(14805, ['member_id' => '46060']);
        $this->fakeJob($key, $user->id)->handle();

        $disposition = (string) $this->actingAs($user)
            ->get('/admin/records-management/export-family-report-download?key=' . urlencode($key))
            ->headers->get('Content-Disposition');

        $this->assertStringContainsString('family_report_438166027.pdf', $disposition);
    }

    public function test_failed_build_is_reported_with_its_arabic_message(): void
    {
        $key = FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']);
        $this->fakeJob($key, 1, throw: 'الفرد المحدد غير موجود')->handle();

        $status = ExportStatus::get($key);
        $this->assertSame(ExportStatus::STAGE_FAILED, $status['stage']);
        $this->assertSame('الفرد المحدد غير موجود', $status['message']);
    }

    // ── تنظيف الملفات القديمة ──────────────────────────────────────────────

    public function test_prune_removes_only_files_older_than_the_limit(): void
    {
        $stale = FamilyReportExport::pathFor(FamilyReportExport::statusKey(14805, ['person_type' => 'guardian']));
        $fresh = FamilyReportExport::pathFor(FamilyReportExport::statusKey(14805, ['member_id' => '46060']));
        (new Filesystem)->ensureDirectoryExists(FamilyReportExport::directory());
        file_put_contents($stale, '%PDF-stale');
        file_put_contents($fresh, '%PDF-fresh');
        touch($stale, time() - 8 * 3600);

        $this->assertSame(1, FamilyReportExport::prune(6 * 3600));
        $this->assertFileDoesNotExist($stale);
        $this->assertFileExists($fresh);
    }

    // ── لا يبقى أي رابط متزامن في الواجهة ──────────────────────────────────

    // ── قراءة بايتات الـ PDF من استجابة المتحكم ─────────────────────────────

    public function test_pdf_bytes_are_read_from_direct_and_streamed_responses(): void
    {
        // محرك Chromium يعيد Response عادية، ومسار Snappy الاحتياطي يعيد StreamedResponse
        // التي ترجع getContent() = false (وليست ''), فلا بد من التقاطها أثناء الإرسال.
        $direct = new \Illuminate\Http\Response('%PDF-direct', 200);
        $streamed = new \Symfony\Component\HttpFoundation\StreamedResponse(function () {
            echo '%PDF-';
            echo 'streamed';
        });

        $this->assertSame('%PDF-direct', FamilyReportExport::bytesFrom($direct));
        $this->assertSame('%PDF-streamed', FamilyReportExport::bytesFrom($streamed));
    }

    public function test_status_builds_the_download_link_for_the_domain_of_the_current_request(): void
    {
        // المهمة تعمل في العامل وتخزن رابطاً بصلاحية APP_URL؛ الموظف قد يستخدم النطاق الآخر
        // (reem.org.ps) وجلسته على هذا النطاق، فيجب أن يُبنى الرابط من الطلب الحالي.
        $user = $this->admin();
        $key = FamilyReportExport::statusKey(14805, ['person_type' => 'mother']);
        $this->fakeJob($key, $user->id)->handle();

        config(['app.url' => 'https://other-domain.example']);

        $response = $this->actingAs($user)->get(
            'https://reem.org.ps/admin/records-management/export-family-report-status?key=' . urlencode($key)
        );

        $response->assertOk();
        $this->assertStringStartsWith('https://reem.org.ps/', (string) $response->json('download_url'));
    }

    public function test_show_page_views_no_longer_link_the_synchronous_export_route(): void
    {
        foreach ([
            'resources/views/admin/dashboard/records_management/show.blade.php',
            'resources/views/admin/dashboard/records_management/partials/sponsor_actions.blade.php',
        ] as $relative) {
            $blade = file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
            $this->assertStringNotContainsString(
                "route('admin.records.management.export-family-report'",
                $blade,
                "{$relative} ما زال يبني رابط تنزيل متزامن"
            );
            $this->assertStringNotContainsString('data-original-url', $blade, "{$relative} ما زال يستعمل رابط href للتصدير");
        }

        $show = file_get_contents(dirname(__DIR__, 2) . '/resources/views/admin/dashboard/records_management/show.blade.php');
        $partial = file_get_contents(dirname(__DIR__, 2) . '/resources/views/admin/dashboard/records_management/partials/sponsor_actions.blade.php');

        // كل زر تصدير يجب أن يحمل السجل والبارامترات ليبدأ البناء من الخلفية.
        // ملاحظة: أنماط [^>] لا تصلح هنا لأن تعبيرات Blade تحتوي «->» داخل الوسوم.
        foreach (['show' => $show, 'sponsor_actions' => $partial] as $name => $blade) {
            $this->assertStringContainsString('button.export-report-btn', $show, 'المعالج يستمع لأزرار من نوع button');
            $this->assertMatchesRegularExpression('/<button[^>]*class="btn btn-sm btn-success export-report-btn"/s', $blade, "{$name}: الزر ليس وسم button");
            $this->assertMatchesRegularExpression('/export-report-btn"[\s\S]{0,600}?data-record-id="/', $blade, "{$name}: الزر بلا data-record-id");
            $this->assertMatchesRegularExpression('/export-report-btn"[\s\S]{0,600}?data-params=\'@json\(/', $blade, "{$name}: الزر بلا data-params");
            $this->assertStringNotContainsString('export-family-report" target="_blank"', $blade, "{$name}: ما زال يفتح تبويباً جديداً");
        }

        $this->assertStringContainsString("route('admin.records.management.familyReportExportStatus')", $show);
        $this->assertStringContainsString("route('admin.records.management.exportFamilyReport'", $show);
        // رابط التنزيل يصل من الخادم، فلا تبنيه الواجهة.
        $this->assertStringNotContainsString("route('admin.records.management.familyReportExportDownload'", $show);
    }
}
