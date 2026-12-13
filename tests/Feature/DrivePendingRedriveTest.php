<?php

namespace Tests\Feature;

use App\Console\Kernel as ConsoleKernel;
use App\Jobs\ProcessRcloneUploadJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * صف pending بلا مهمة حيّة يبقى للأبد: الحفظ نجح محلياً، وتوزيع المهمة فشل
 * بعد الـ commit. الكنس كان يلتقط uploading فقط، فيضيع مرفق درايڤ بصمت.
 */
class DrivePendingRedriveTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/drive-redrive-test-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage.'/'.$directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array', 'logging.default' => 'null',
                'queue.default' => 'sync', 'services.rclone.enabled' => false,
                'filesystems.disks.public.root' => $this->isolatedStorage.'/app/public',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Queue::fake();

        Schema::create('google_drive_uploads', function (Blueprint $table): void {
            $table->id();
            $table->string('local_file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('upload_status')->default('pending');
            $table->unsignedInteger('retry_count')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->unsignedBigInteger('server_attachment_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        Schema::create('offline_upload_statuses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('file_name')->nullable();
            $table->string('status')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function localFile(): string
    {
        $path = $this->isolatedStorage.'/app/public/orphaned.pdf';
        if (!is_file($path)) {
            file_put_contents($path, "%PDF-1.4\n%%EOF");
        }

        return $path;
    }

    private function pendingUpload(array $attributes = []): int
    {
        return DB::table('google_drive_uploads')->insertGetId(array_merge([
            'local_file_path' => $this->localFile(),
            'file_name' => 'orphaned.pdf',
            'upload_status' => 'pending',
            'retry_count' => 0,
            'entity_type' => 'orphan',
            'entity_id' => '900123450',
            'server_attachment_id' => 77001,
            'created_at' => now()->subHours(5),
            'updated_at' => now()->subHours(5),
        ], $attributes));
    }

    private function redrive(): void
    {
        (new ReflectionMethod(ConsoleKernel::class, 'redriveStuckDriveUploads'))
            ->invoke(app(ConsoleKernel::class));
    }

    private function statusOf(int $id): string
    {
        return (string) DB::table('google_drive_uploads')->where('id', $id)->value('upload_status');
    }

    public function test_orphaned_pending_record_is_dispatched_again(): void
    {
        $id = $this->pendingUpload();

        $this->redrive();

        Queue::assertPushed(ProcessRcloneUploadJob::class, 1);
        $this->assertSame(1, (int) DB::table('google_drive_uploads')->where('id', $id)->value('retry_count'));
        $this->assertNotSame('pending', $this->statusOf($id));
    }

    public function test_fresh_pending_record_is_left_to_its_queued_job(): void
    {
        $id = $this->pendingUpload(['created_at' => now(), 'updated_at' => now()]);

        $this->redrive();

        Queue::assertNothingPushed();
        $this->assertSame('pending', $this->statusOf($id));
    }

    public function test_orphaned_pending_record_with_a_lost_local_file_is_marked_failed(): void
    {
        $id = $this->pendingUpload(['local_file_path' => $this->isolatedStorage.'/app/public/lost.pdf']);

        $this->redrive();

        Queue::assertNothingPushed();
        $this->assertSame('failed', $this->statusOf($id));
        $this->assertSame(1, DB::table('offline_upload_statuses')->count());
    }

    public function test_a_second_sweep_does_not_dispatch_the_same_record_twice(): void
    {
        $this->pendingUpload();

        $this->redrive();
        $this->redrive();

        Queue::assertPushed(ProcessRcloneUploadJob::class, 1);
    }

    public function test_legacy_pending_row_without_a_server_attachment_is_left_alone(): void
    {
        $id = $this->pendingUpload(['server_attachment_id' => null]);

        $this->redrive();

        Queue::assertNothingPushed();
        $this->assertSame('pending', $this->statusOf($id));
        $this->assertSame(0, (int) DB::table('google_drive_uploads')->where('id', $id)->value('retry_count'));
    }

    public function test_stuck_uploading_row_is_redriven_without_a_server_attachment(): void
    {
        $id = $this->pendingUpload([
            'upload_status' => 'uploading',
            'server_attachment_id' => null,
        ]);

        $this->redrive();

        Queue::assertPushed(ProcessRcloneUploadJob::class, 1);
    }
}
