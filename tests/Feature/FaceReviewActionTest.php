<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AttachmentFaceResult;
use App\Models\AttachmentFaceScan;
use App\Models\AttachmentTrash;
use App\Models\User;
use App\Services\AttachmentTrashService;
use App\Services\FaceEmbeddingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FaceReviewActionTest extends TestCase
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'face_matching.deletion_enabled' => true,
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
        (require database_path('migrations/2026_11_15_000001_add_review_actions_to_attachment_face_results_table.php'))->up();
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

    public function test_confirm_trashes_older_attachment_and_marks_result(): void
    {
        $admin = $this->user('admin');
        $olderFile = $this->makeFile('.face-review-60.png');
        $newerFile = $this->makeFile('.face-review-61.png');

        try {
            $this->attachment(60, '100000060', 1, $olderFile, '2026-01-01 00:00:00');
            $this->attachment(61, '100000060', 1, $newerFile, '2026-03-01 00:00:00');
            $scan = $this->scan($admin);
            $result = $this->faceResult($scan, 61, 60);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
                ->assertOk()
                ->assertJson(['success' => true]);

            $this->assertNull(Attachment::find(60));
            $this->assertNotNull(Attachment::find(61));
            $this->assertFileDoesNotExist(storage_path('app/public/' . $olderFile));
            $this->assertFileExists(storage_path('app/public/' . $newerFile));

            $trash = AttachmentTrash::where('attachment_id', 60)->first();
            $this->assertNotNull($trash);
            $this->assertSame('face-review-confirmed', $trash->reason);
            $this->assertSame($scan->id, $trash->scan_id);
            $this->assertSame($result->id, $trash->result_id);
            $this->assertSame($admin->id, $trash->deleted_by);

            $result->refresh();
            $this->assertSame('confirmed', $result->review_status);
            $this->assertSame($admin->id, $result->reviewed_by);
            $this->assertNotNull($result->reviewed_at);

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review']))
                ->assertJsonCount(0, 'data');

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review', 'review_filter' => 'reviewed']))
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.review_status', 'confirmed');
        } finally {
            @unlink(storage_path('app/public/' . $olderFile));
            @unlink(storage_path('app/public/' . $newerFile));
        }
    }

    public function test_confirm_with_newest_target_trashes_newer_attachment(): void
    {
        $admin = $this->user('admin');
        $olderFile = $this->makeFile('.face-review-76.png');
        $newerFile = $this->makeFile('.face-review-77.png');

        try {
            $this->attachment(76, '100000076', 1, $olderFile, '2026-01-01 00:00:00');
            $this->attachment(77, '100000076', 1, $newerFile, '2026-03-01 00:00:00');
            $scan = $this->scan($admin);
            $result = $this->faceResult($scan, 77, 76);

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review']))
                ->assertJsonPath('data.0.newer_attachment_id', 77);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]), ['target' => 'newest'])
                ->assertOk()
                ->assertJsonPath('data.review_target', 'newest')
                ->assertJsonPath('message', 'نُقل المرفق الأحدث إلى السلة (قابل للاسترجاع)، وبقي الأقدم.');

            $this->assertNull(Attachment::find(77));
            $this->assertNotNull(Attachment::find(76));
            $this->assertFileExists(storage_path('app/public/' . $olderFile));
            $this->assertFileDoesNotExist(storage_path('app/public/' . $newerFile));
            $this->assertSame('face-review-confirmed', AttachmentTrash::where('attachment_id', 77)->value('reason'));

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review', 'review_filter' => 'reviewed']))
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.review_status', 'confirmed')
                ->assertJsonPath('data.0.review_target', 'newest');
        } finally {
            @unlink(storage_path('app/public/' . $olderFile));
            @unlink(storage_path('app/public/' . $newerFile));
        }
    }

    public function test_confirm_with_unknown_target_still_trashes_older(): void
    {
        $admin = $this->user('admin');
        $olderFile = $this->makeFile('.face-review-78.png');
        $newerFile = $this->makeFile('.face-review-79.png');

        try {
            $this->attachment(78, '100000078', 1, $olderFile, '2026-01-01 00:00:00');
            $this->attachment(79, '100000078', 1, $newerFile, '2026-03-01 00:00:00');
            $scan = $this->scan($admin);
            $result = $this->faceResult($scan, 79, 78);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]), ['target' => 'oldest'])
                ->assertOk()
                ->assertJsonPath('data.review_target', 'older');

            $this->assertNull(Attachment::find(78));
            $this->assertNotNull(Attachment::find(79));

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review', 'review_filter' => 'reviewed']))
                ->assertJsonPath('data.0.review_target', 'older');
        } finally {
            @unlink(storage_path('app/public/' . $olderFile));
            @unlink(storage_path('app/public/' . $newerFile));
        }
    }

    public function test_confirm_is_rejected_when_already_reviewed(): void
    {
        $admin = $this->user('admin');
        $olderFile = $this->makeFile('.face-review-62.png');
        $newerFile = $this->makeFile('.face-review-63.png');

        try {
            $this->attachment(62, '100000062', 1, $olderFile, '2026-01-01 00:00:00');
            $this->attachment(63, '100000062', 1, $newerFile, '2026-03-01 00:00:00');
            $scan = $this->scan($admin);
            $result = $this->faceResult($scan, 63, 62);

            $this->actingAs($admin)->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))->assertOk();
            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
                ->assertStatus(422)
                ->assertJson(['success' => false]);

            $this->assertSame(1, AttachmentTrash::where('attachment_id', 62)->count());
        } finally {
            @unlink(storage_path('app/public/' . $olderFile));
            @unlink(storage_path('app/public/' . $newerFile));
        }
    }

    public function test_dismiss_marks_result_without_touching_files(): void
    {
        $admin = $this->user('admin');
        $olderFile = $this->makeFile('.face-review-64.png');
        $newerFile = $this->makeFile('.face-review-65.png');

        try {
            $this->attachment(64, '100000064', 1, $olderFile, '2026-01-01 00:00:00');
            $this->attachment(65, '100000064', 1, $newerFile, '2026-03-01 00:00:00');
            $scan = $this->scan($admin);
            $result = $this->faceResult($scan, 65, 64);

            $this->actingAs($admin)
                ->postJson(route('attachment-audit.face-scans.results.dismiss', [$scan, $result]))
                ->assertOk()
                ->assertJson(['success' => true]);

            $this->assertSame('dismissed', $result->fresh()->review_status);
            $this->assertNotNull(Attachment::find(64));
            $this->assertNotNull(Attachment::find(65));
            $this->assertFileExists(storage_path('app/public/' . $olderFile));
            $this->assertFileExists(storage_path('app/public/' . $newerFile));
            $this->assertSame(0, AttachmentTrash::count());

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review']))
                ->assertJsonCount(0, 'data');

            $this->actingAs($admin)
                ->getJson(route('attachment-audit.face-scans.results', [$scan, 'decision' => 'review', 'review_filter' => 'reviewed']))
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.review_status', 'dismissed');
        } finally {
            @unlink(storage_path('app/public/' . $olderFile));
            @unlink(storage_path('app/public/' . $newerFile));
        }
    }

    public function test_confirm_rejects_non_local_files_without_recording_review(): void
    {
        $admin = $this->user('admin');
        $this->attachment(66, '100000066', 1, 'missing-older.jpg', '2026-01-01 00:00:00');
        $this->attachment(67, '100000066', 1, 'missing-newer.jpg', '2026-03-01 00:00:00');
        $scan = $this->scan($admin);
        $result = $this->faceResult($scan, 67, 66);

        $this->actingAs($admin)
            ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertNull($result->fresh()->review_status);
        $this->assertSame(0, AttachmentTrash::count());
        $this->assertNotNull(Attachment::find(66));
        $this->assertNotNull(Attachment::find(67));
    }

    public function test_confirm_rejects_auto_duplicate_results(): void
    {
        $admin = $this->user('admin');
        $this->attachment(68, '100000068', 1, 'a.jpg', '2026-01-01 00:00:00');
        $this->attachment(69, '100000068', 1, 'b.jpg', '2026-03-01 00:00:00');
        $scan = $this->scan($admin);
        $result = $this->faceResult($scan, 69, 68, 'auto_duplicate');

        $this->actingAs($admin)
            ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
            ->assertStatus(422);
        $this->actingAs($admin)
            ->postJson(route('attachment-audit.face-scans.results.dismiss', [$scan, $result]))
            ->assertStatus(422);

        $this->assertNull($result->fresh()->review_status);
    }

    public function test_result_from_another_scan_returns_404(): void
    {
        $admin = $this->user('admin');
        $this->attachment(70, '100000070', 1, 'a.jpg');
        $this->attachment(71, '100000070', 1, 'b.jpg', '2026-03-01 00:00:00');
        $scan = $this->scan($admin);
        $otherScan = $this->scan($admin);
        $result = $this->faceResult($otherScan, 71, 70);

        $this->actingAs($admin)
            ->postJson(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
            ->assertNotFound();
    }

    public function test_review_action_routes_require_auth_admin_and_verified(): void
    {
        foreach (['confirm', 'dismiss'] as $action) {
            $route = Route::getRoutes()->getByName('attachment-audit.face-scans.results.' . $action);
            $middleware = $route->middleware();
            $this->assertContains('web', $middleware);
            $this->assertContains('auth', $middleware);
            $this->assertContains('verified', $middleware);
            $this->assertContains('rolebreeze:admin', $middleware);
        }

        $admin = $this->user('admin');
        $this->attachment(72, '100000072', 1, 'a.jpg');
        $this->attachment(73, '100000072', 1, 'b.jpg', '2026-03-01 00:00:00');
        $scan = $this->scan($admin);
        $result = $this->faceResult($scan, 73, 72);

        $this->post(route('attachment-audit.face-scans.results.confirm', [$scan, $result]))
            ->assertRedirect(route('login'));

        $this->actingAs($this->user('user'))
            ->post(route('attachment-audit.face-scans.results.dismiss', [$scan, $result]))
            ->assertRedirect(route('user.dashboard'));
    }

    public function test_review_migration_can_roll_back_and_reapply(): void
    {
        $migration = require database_path('migrations/2026_11_15_000001_add_review_actions_to_attachment_face_results_table.php');

        $this->assertTrue(Schema::hasColumn('attachment_face_results', 'review_status'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('attachment_face_results', 'review_status'));
        $this->assertFalse(Schema::hasColumn('attachment_face_results', 'reviewed_by'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('attachment_face_results', 'review_status'));
        $this->assertTrue(Schema::hasColumn('attachment_face_results', 'reviewed_at'));
    }

    private function makeFile(string $name): string
    {
        file_put_contents(storage_path('app/public/' . $name), base64_decode(self::PIXEL));

        return $name;
    }

    private function scan(User $admin): AttachmentFaceScan
    {
        return AttachmentFaceScan::create([
            'requested_by' => $admin->id,
            'status' => 'completed',
            'model_version' => config('face_matching.model_version'),
            'auto_threshold' => 0.44,
            'review_threshold' => 0.55,
            'expires_at' => now()->addDay(),
        ]);
    }

    private function faceResult(AttachmentFaceScan $scan, int $newerId, int $olderId, string $decision = 'review'): AttachmentFaceResult
    {
        return AttachmentFaceResult::create([
            'scan_id' => $scan->id,
            'decision' => $decision,
            'person_identity_number' => '100000060',
            'file_type' => '1',
            'attachment_id' => $newerId,
            'matched_attachment_id' => $olderId,
            'distance' => 0.468,
        ]);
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
