<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AttachmentFaceEmbedding;
use App\Models\AttachmentFaceResult;
use App\Models\AttachmentTrash;
use App\Models\User;
use App\Services\AttachmentTrashService;
use App\Services\FaceEmbeddingService;
use App\Services\FaceScanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class FaceTrashTest extends TestCase
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'face_matching.images_per_run' => 2,
            'face_matching.deletion_enabled' => false,
        ]);
        DB::purge('sqlite');
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->timestamps();
        });
        Schema::create('document_types', function ($table) {
            $table->id();
            $table->string('description');
            $table->string('pref')->nullable();
            $table->string('file_type', 20);
        });
        Schema::create('attachments', function ($table) {
            $table->id();
            $table->string('person_identity_number');
            $table->string('stored_file_name');
            $table->string('file_path');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_hash', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function ($table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });
        Schema::create('model_has_roles', function ($table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function ($table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        (require database_path('migrations/2026_11_14_000001_create_attachment_face_embeddings_table.php'))->up();
        (require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php'))->up();
        (require database_path('migrations/2026_11_14_000003_create_attachment_trash_table.php'))->up();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('attachment_trash')) {
            foreach (AttachmentTrash::all() as $trash) {
                $file = $this->trashService()->resolveTrashedPath($trash->trashed_path);
                if ($file !== null) {
                    @unlink($file);
                }
            }
        }
        parent::tearDown();
    }

    public function test_deletion_is_disabled_by_default_and_trash_is_a_noop(): void
    {
        $attachment = $this->attachment(10, '100000001', 1);
        $service = $this->trashService();

        $this->assertFalse($service->deletionEnabled());
        $outcome = $service->trash($attachment, null);

        $this->assertSame('disabled', $outcome['status']);
        $this->assertNotNull(Attachment::find(10));
        $this->assertSame(0, AttachmentTrash::count());
    }

    public function test_trash_moves_file_records_snapshot_and_deletes_row(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $file = '.face-trash-feature-10.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(10, '100000001', 1, $file);

        try {
            $outcome = $this->trashService()->trash($attachment, 7, 'face-auto-duplicate', 3, 9);

            $this->assertSame('trashed', $outcome['status']);
            $this->assertNotNull($outcome['trash_id']);
            $this->assertNull(Attachment::find(10));
            $this->assertFileDoesNotExist(storage_path('app/public/' . $file));

            $trash = AttachmentTrash::find($outcome['trash_id']);
            $this->assertSame('trashed', $trash->status);
            $this->assertSame(10, $trash->snapshot['id']);
            $this->assertSame('100000001', $trash->snapshot['person_identity_number']);
            $this->assertSame(7, $trash->deleted_by);
            $this->assertSame(3, $trash->scan_id);
            $this->assertSame(9, $trash->result_id);
            $this->assertSame('face-auto-duplicate', $trash->reason);
            $this->assertNotNull($trash->restore_deadline_at);
            $this->assertTrue($trash->restore_deadline_at->gt(now()->addDays(29)));
            $moved = $this->trashService()->resolveTrashedPath($trash->trashed_path);
            $this->assertNotNull($moved);
            $this->assertFileExists($moved);
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_trash_skips_non_local_or_missing_files(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $remote = $this->attachment(11, '100000001', 1, 'https://drive.google.com/uc?id=abc');
        $missing = $this->attachment(12, '100000001', 1, 'file-that-does-not-exist.jpg');

        $this->assertSame('remote-skipped', $this->trashService()->trash($remote, null)['status']);
        $this->assertSame('remote-skipped', $this->trashService()->trash($missing, null)['status']);
        $this->assertNotNull(Attachment::find(11));
        $this->assertNotNull(Attachment::find(12));
        $this->assertSame(0, AttachmentTrash::count());
    }

    public function test_trashing_an_already_trashed_attachment_is_idempotent(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $file = '.face-trash-feature-13.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(13, '100000001', 1, $file);

        try {
            $first = $this->trashService()->trash($attachment, null);
            $this->assertSame('trashed', $first['status']);
            $this->assertNull(Attachment::find(13));

            $second = $this->trashService()->trash($attachment, null);
            $this->assertSame('already-trashed', $second['status']);
            $this->assertSame($first['trash_id'], $second['trash_id']);
            $this->assertSame(1, AttachmentTrash::count());
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_restore_returns_file_and_row_to_their_places(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $file = '.face-trash-feature-20.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(20, '100000001', 1, $file);

        try {
            $outcome = $this->trashService()->trash($attachment, null);
            $trash = AttachmentTrash::find($outcome['trash_id']);

            $restored = $this->trashService()->restore($trash, null);
            $this->assertSame('restored', $restored['status']);
            $this->assertSame(20, $restored['attachment_id']);

            $back = Attachment::find(20);
            $this->assertNotNull($back);
            $this->assertSame('100000001', $back->person_identity_number);
            $this->assertSame($file, $back->file_path);
            $this->assertFileExists(storage_path('app/public/' . $file));

            $trash->refresh();
            $this->assertSame('restored', $trash->status);
            $this->assertNotNull($trash->restored_at);
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_restore_refuses_expired_or_non_trashed_items(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $file = '.face-trash-feature-21.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(21, '100000001', 1, $file);

        try {
            $trash = AttachmentTrash::find($this->trashService()->trash($attachment, null)['trash_id']);
            $trash->update(['restore_deadline_at' => now()->subMinute()]);

            $this->assertSame('expired', $this->trashService()->restore($trash, null)['status']);
            $this->assertNull(Attachment::find(21));

            $trash->update(['restore_deadline_at' => now()->addDay(), 'status' => 'restored']);
            $this->assertSame('not-trashed', $this->trashService()->restore($trash, null)['status']);
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_restore_route_restores_and_rejects_second_attempt(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $admin = $this->user('admin');
        $file = '.face-trash-feature-22.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(22, '100000001', 1, $file);

        try {
            $trash = AttachmentTrash::find($this->trashService()->trash($attachment, $admin->id)['trash_id']);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-trash.restore', $trash))
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.attachment_id', 22);

            $this->assertNotNull(Attachment::find(22));
            $this->assertSame('restored', $trash->fresh()->status);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-trash.restore', $trash))
                ->assertStatus(422)
                ->assertJsonPath('success', false);
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_purge_expired_dry_run_reports_then_real_run_removes(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $file = '.face-trash-feature-30.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));
        $attachment = $this->attachment(30, '100000001', 1, $file);

        try {
            $service = $this->trashService();
            $trash = AttachmentTrash::find($service->trash($attachment, null)['trash_id']);
            $trash->update(['restore_deadline_at' => now()->subDay()]);
            $moved = $service->resolveTrashedPath($trash->trashed_path);

            $report = $service->purgeExpired(true);
            $this->assertSame(1, $report['purged']);
            $this->assertSame('trashed', $trash->fresh()->status);
            $this->assertFileExists($moved);

            $report = $service->purgeExpired(false);
            $this->assertSame(1, $report['purged']);
            $this->assertSame(1, $report['files_removed']);
            $this->assertSame('purged', $trash->fresh()->status);
            $this->assertNotNull($trash->fresh()->purged_at);
            $this->assertFileDoesNotExist($moved);
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_scan_trashes_oldest_duplicates_and_keeps_newest(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        DB::table('document_types')->insert([
            ['id' => 1, 'description' => 'صورة شخصية', 'file_type' => 'image'],
            ['id' => 2, 'description' => 'وثيقة', 'file_type' => 'document'],
        ]);
        foreach ([1, 2, 3] as $id) {
            file_put_contents(storage_path('app/public/.face-trash-scan-' . $id . '.png'), base64_decode(self::PIXEL));
            $this->attachment($id, '100000001', 1, ".face-trash-scan-{$id}.png", "2026-0{$id}-01 00:00:00");
        }
        $this->attachment(4, '100000002', 1, '.face-trash-scan-4.png', '2026-01-01 00:00:00');
        $this->attachment(5, '100000001', 2, '.face-trash-scan-5.png', '2026-01-01 00:00:00');

        try {
            $service = $this->serviceWithFakeEmbeddings();
            $scan = $service->start('', $this->user('admin')->id);
            $service->run($scan->id);
            $service->run($scan->id);
            $service->run($scan->id);

            $scan->refresh();
            $this->assertSame('completed', $scan->status);
            $this->assertSame(3, $scan->processed_images);
            $this->assertSame(2, $scan->duplicate_count);
            $this->assertSame(2, $scan->trashed_count);

            $this->assertSame(3, Attachment::count());
            $this->assertNotNull(Attachment::find(3));
            $this->assertNotNull(Attachment::find(4));
            $this->assertNotNull(Attachment::find(5));
            $this->assertFileExists(storage_path('app/public/.face-trash-scan-3.png'));

            $trashed = AttachmentTrash::orderBy('attachment_id')->get();
            $this->assertSame([1, 2], $trashed->pluck('attachment_id')->all());
            foreach ($trashed as $row) {
                $this->assertSame('trashed', $row->status);
                $this->assertSame($scan->id, $row->scan_id);
                $this->assertNotNull($row->result_id);
                $moved = $this->trashService()->resolveTrashedPath($row->trashed_path);
                $this->assertNotNull($moved);
                $this->assertFileExists($moved);
            }

            $this->assertSame(2, AttachmentFaceResult::where('decision', 'auto_duplicate')->count());
            $this->assertSame([3], AttachmentFaceResult::distinct()->pluck('matched_attachment_id')->all());
        } finally {
            foreach ([1, 2, 3, 4, 5] as $id) {
                @unlink(storage_path('app/public/.face-trash-scan-' . $id . '.png'));
            }
        }
    }

    public function test_trash_page_route_requires_auth_admin_and_verified(): void
    {
        $route = Route::getRoutes()->getByName('attachment-audit.face-trash.index');
        $middleware = $route->middleware();
        $this->assertContains('web', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertContains('verified', $middleware);
        $this->assertContains('rolebreeze:admin', $middleware);

        $this->get(route('attachment-audit.face-trash.index'))->assertRedirect(route('login'));

        $this->actingAs($this->user('user'))->get(route('attachment-audit.face-trash.index'))
            ->assertRedirect(route('user.dashboard'));
    }

    public function test_trash_page_lists_items_with_full_identity_and_expired_badge(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $admin = $this->user('admin');
        $file1 = '.face-trash-page-40.png';
        $file2 = '.face-trash-page-41.png';
        file_put_contents(storage_path('app/public/' . $file1), base64_decode(self::PIXEL));
        file_put_contents(storage_path('app/public/' . $file2), base64_decode(self::PIXEL));

        try {
            $this->trashService()->trash($this->attachment(40, '100000040', 1, $file1), $admin->id);
            $second = $this->trashService()->trash($this->attachment(41, '100000041', 1, $file2), $admin->id);
            AttachmentTrash::find($second['trash_id'])->update(['restore_deadline_at' => now()->subMinute()]);

            $this->actingAs($admin)->get(route('attachment-audit.face-trash.index'))
                ->assertOk()
                ->assertSee('100000040')
                ->assertSee('100000041')
                ->assertSee($file1)
                ->assertSee($file2)
                ->assertSee('انتهت المدة');
        } finally {
            @unlink(storage_path('app/public/' . $file1));
            @unlink(storage_path('app/public/' . $file2));
        }
    }

    public function test_trash_image_serves_preview_and_404s_when_file_missing(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $admin = $this->user('admin');
        $file = '.face-trash-image-50.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(self::PIXEL));

        try {
            $trash = AttachmentTrash::find(
                $this->trashService()->trash($this->attachment(50, '100000050', 1, $file), $admin->id)['trash_id'],
            );

            $this->actingAs($admin)->get(route('attachment-audit.face-trash.image', $trash))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');

            @unlink($this->trashService()->resolveTrashedPath($trash->trashed_path));

            $this->actingAs($admin)->get(route('attachment-audit.face-trash.image', $trash))
                ->assertNotFound();
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_empty_trash_route_purges_everything_regardless_of_deadline(): void
    {
        config(['face_matching.deletion_enabled' => true]);
        $admin = $this->user('admin');
        foreach ([60, 61] as $id) {
            file_put_contents(storage_path('app/public/.face-trash-empty-' . $id . '.png'), base64_decode(self::PIXEL));
        }

        try {
            $t1 = AttachmentTrash::find(
                $this->trashService()->trash($this->attachment(60, '100000060', 1, '.face-trash-empty-60.png'), $admin->id)['trash_id'],
            );
            $t2 = AttachmentTrash::find(
                $this->trashService()->trash($this->attachment(61, '100000061', 1, '.face-trash-empty-61.png'), $admin->id)['trash_id'],
            );
            $t1->update(['restore_deadline_at' => now()->addDays(5)]);

            $moved1 = $this->trashService()->resolveTrashedPath($t1->trashed_path);
            $moved2 = $this->trashService()->resolveTrashedPath($t2->trashed_path);
            $this->assertFileExists($moved1);
            $this->assertFileExists($moved2);

            $this->actingAs($admin)->postJson(route('attachment-audit.face-trash.empty'))
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.purged', 2)
                ->assertJsonPath('data.files_removed', 2);

            $this->assertSame('purged', $t1->fresh()->status);
            $this->assertSame('purged', $t2->fresh()->status);
            $this->assertFileDoesNotExist($moved1);
            $this->assertFileDoesNotExist($moved2);
        } finally {
            @unlink(storage_path('app/public/.face-trash-empty-60.png'));
            @unlink(storage_path('app/public/.face-trash-empty-61.png'));
        }
    }

    public function test_trash_migration_can_roll_back_and_reapply(): void
    {
        $trash = require database_path('migrations/2026_11_14_000003_create_attachment_trash_table.php');
        $trash->down();
        $this->assertFalse(Schema::hasTable('attachment_trash'));
        $this->assertFalse(Schema::hasColumn('attachment_face_scans', 'trashed_count'));
        $trash->up();
        $this->assertTrue(Schema::hasTable('attachment_trash'));
        $this->assertTrue(Schema::hasColumn('attachment_face_scans', 'trashed_count'));
    }

    private function serviceWithFakeEmbeddings(): FaceScanService
    {
        $embeddings = Mockery::mock(FaceEmbeddingService::class)->makePartial();
        $embeddings->shouldReceive('process')->andReturnUsing(function (Attachment $attachment): array {
            $embedding = array_fill(0, 128, 0.0);
            AttachmentFaceEmbedding::updateOrCreate(['attachment_id' => $attachment->id], [
                'model_version' => config('face_matching.model_version'),
                'status' => 'ready',
                'embedding' => $embedding,
                'source_hash' => $attachment->file_hash,
                'source_updated_at' => $attachment->updated_at,
                'processed_at' => now(),
            ]);

            return ['status' => 'ready', 'cached' => false, 'embedding' => $embedding];
        });

        return new FaceScanService($embeddings, new AttachmentTrashService($embeddings));
    }

    private function trashService(): AttachmentTrashService
    {
        return new AttachmentTrashService(new FaceEmbeddingService());
    }

    private function grantAuditPermission(User $user): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'عرض قسم إدارة الملفات', 'guard_name' => 'web'],
            ['created_at' => now(), 'updated_at' => now()]
        );
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $user->givePermissionTo('عرض قسم إدارة الملفات');
    }
    private function user(string $role): User
    {
        $user = User::create([
            'name' => $role,
            'email' => $role . '@example.test',
            'email_verified_at' => $role === 'admin' ? now() : null,
            'password' => 'secret',
            'role' => $role,
        ]);
        if ($role === 'admin') {
            $this->grantAuditPermission($user);
        }

        return $user;
    }

    private function attachment(
        int $id,
        string $person,
        int $type,
        string $filePath = 'private.jpg',
        string $createdAt = '2026-01-01 00:00:00',
    ): Attachment {
        DB::table('document_types')->insertOrIgnore([
            'id' => $type,
            'description' => 'نوع ' . $type,
            'file_type' => $type === 1 ? 'image' : 'document',
        ]);

        return Attachment::forceCreate([
            'id' => $id,
            'person_identity_number' => $person,
            'stored_file_name' => basename($filePath),
            'file_path' => $filePath,
            'file_type' => (string) $type,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
