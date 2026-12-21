<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AttachmentFaceEmbedding;
use App\Models\AttachmentFaceResult;
use App\Models\AttachmentFaceScan;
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

class FaceScanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'face_matching.images_per_run' => 2,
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
        });
        Schema::create('model_has_roles', function ($table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function ($table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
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
        (require database_path('migrations/2026_11_14_000001_create_attachment_face_embeddings_table.php'))->up();
        (require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php'))->up();
        Queue::fake();
    }

    public function test_routes_require_auth_admin_verified_and_web_middleware(): void
    {
        $route = Route::getRoutes()->getByName('attachment-audit.face-scans.store');
        $middleware = $route->middleware();
        $this->assertContains('web', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertContains('verified', $middleware);
        $this->assertContains('rolebreeze:admin', $middleware);

        $this->postJson(route('attachment-audit.face-scans.store'))->assertUnauthorized();

        $user = $this->user('user');
        $this->actingAs($user)->postJson(route('attachment-audit.face-scans.store'))
            ->assertRedirect(route('user.dashboard'));

        $admin = $this->user('admin');
        $this->actingAs($admin)->postJson(route('attachment-audit.face-scans.store'))
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');
    }

    public function test_scan_pauses_resumes_and_stores_results_without_deleting_attachments(): void
    {
        DB::table('document_types')->insert([
            ['id' => 1, 'description' => 'صورة شخصية', 'file_type' => 'image'],
            ['id' => 2, 'description' => 'وثيقة', 'file_type' => 'document'],
        ]);
        foreach ([1, 2, 3] as $id) {
            $this->attachment($id, '100000001', 1, "2026-0{$id}-01 00:00:00");
        }
        $this->attachment(4, '100000002', 1, '2026-01-01 00:00:00');
        $this->attachment(5, '100000001', 2, '2026-01-01 00:00:00');

        $service = $this->serviceWithFakeEmbeddings();
        $scan = $service->start('', $this->user('admin')->id);
        $service->run($scan->id);

        $scan->refresh();
        $this->assertSame('running', $scan->status);
        $this->assertSame(2, $scan->processed_images);
        $this->assertSame(1, $scan->total_groups);
        $this->assertSame(3, $scan->total_images);

        $service->stop($scan, $scan->requested_by);
        $this->assertSame('paused', $scan->fresh()->status);
        $service->resume($scan->fresh(), $scan->requested_by);
        $service->run($scan->id);
        $service->run($scan->id);

        $scan->refresh();
        $this->assertSame('completed', $scan->status);
        $this->assertSame(3, $scan->processed_images);
        $this->assertSame(1, $scan->processed_groups);
        $this->assertSame(2, $scan->duplicate_count);
        $this->assertSame(5, Attachment::count());
        $this->assertSame(2, AttachmentFaceResult::where('decision', 'auto_duplicate')->count());
        $this->assertSame([3], AttachmentFaceResult::distinct()->pluck('matched_attachment_id')->all());
        $this->assertFalse(AttachmentFaceEmbedding::where('attachment_id', 4)->exists());
    }

    public function test_no_check_types_are_excluded_from_face_scans_even_when_they_have_duplicates(): void
    {
        DB::table('document_types')->insert([
            ['id' => 1, 'description' => 'صورة', 'file_type' => 'image'],
            ['id' => 2, 'description' => 'وثيقة', 'file_type' => 'document'],
            ['id' => 3, 'description' => 'بدون فحص', 'file_type' => 'none'],
        ]);
        foreach ([1, 2, 3] as $type) {
            $this->attachment($type * 10, '100000001', $type);
            $this->attachment($type * 10 + 1, '100000001', $type);
        }
        $service = $this->serviceWithFakeEmbeddings();
        $scan = $service->start('', $this->user('admin')->id);
        $service->run($scan->id);
        $this->assertSame(1, $scan->fresh()->total_groups);
        $this->assertSame(2, $scan->fresh()->processed_images);
        $this->assertSame([10, 11], AttachmentFaceEmbedding::orderBy('attachment_id')->pluck('attachment_id')->all());
        $this->assertSame(6, Attachment::count());
    }

    public function test_pref_stored_file_type_resolving_to_an_image_type_is_scanned_and_deduplicated(): void
    {
        DB::table('document_types')->insert([
            'id' => 19,
            'pref' => '20',
            'description' => 'صورة طولية',
            'file_type' => 'image',
        ]);
        $this->rawAttachment(1, '100000001', '20', '2026-01-01 00:00:00');
        $this->rawAttachment(2, '100000001', '20', '2026-02-01 00:00:00');

        $service = $this->serviceWithFakeEmbeddings();
        $scan = $service->start('', $this->user('admin')->id);
        $service->run($scan->id);
        $service->run($scan->id);

        $this->assertSame(['19', '20'], \App\Support\DocumentTypeLookup::valuesOfNature('image'));
        $scan->refresh();
        $this->assertSame('completed', $scan->status);
        $this->assertSame(1, $scan->total_groups);
        $this->assertSame(2, $scan->total_images);
        $this->assertSame(1, $scan->duplicate_count);
        $this->assertSame([1, 2], AttachmentFaceEmbedding::orderBy('attachment_id')->pluck('attachment_id')->all());
        $this->assertSame([1], AttachmentFaceResult::pluck('attachment_id')->all());
        $this->assertSame([2], AttachmentFaceResult::pluck('matched_attachment_id')->all());
    }

    public function test_pref_stored_file_type_resolving_to_a_non_image_type_is_excluded(): void
    {
        DB::table('document_types')->insert([
            ['id' => 25, 'pref' => '37', 'description' => 'صورة لجميع أفراد الأسرة', 'file_type' => 'none'],
            ['id' => 26, 'pref' => '38', 'description' => 'وثيقة', 'file_type' => 'document'],
        ]);
        $this->rawAttachment(1, '100000001', '37');
        $this->rawAttachment(2, '100000001', '37');
        $this->rawAttachment(3, '100000002', '38');
        $this->rawAttachment(4, '100000002', '38');

        $service = $this->serviceWithFakeEmbeddings();
        $scan = $service->start('', $this->user('admin')->id);
        $service->run($scan->id);

        $this->assertSame('completed', $scan->fresh()->status);
        $this->assertSame(0, $scan->fresh()->total_groups);
        $this->assertSame(0, $scan->fresh()->total_images);
        $this->assertSame(0, AttachmentFaceEmbedding::count());
        $this->assertSame(0, AttachmentFaceResult::count());
        $this->assertSame(4, Attachment::count());
    }

    public function test_id_match_takes_precedence_over_pref_match_when_resolving_nature(): void
    {
        DB::table('document_types')->insert([
            ['id' => 20, 'pref' => '77', 'description' => 'وثيقة تحمل الرقم 20', 'file_type' => 'document'],
            ['id' => 19, 'pref' => '20', 'description' => 'صورة طولية', 'file_type' => 'image'],
        ]);
        $this->rawAttachment(1, '100000001', '20');
        $this->rawAttachment(2, '100000001', '20');

        $service = $this->serviceWithFakeEmbeddings();
        $scan = $service->start('', $this->user('admin')->id);
        $service->run($scan->id);

        $this->assertSame('completed', $scan->fresh()->status);
        $this->assertSame(0, $scan->fresh()->total_groups);
        $this->assertSame(0, AttachmentFaceEmbedding::count());
        $this->assertSame(2, Attachment::count());
    }

    public function test_results_resolve_document_type_by_pref_for_display(): void
    {
        $admin = $this->user('admin');
        $scan = $this->scan($admin);
        DB::table('document_types')->insert([
            'id' => 19,
            'pref' => '20',
            'description' => 'صورة طولية',
            'file_type' => 'image',
        ]);
        $this->rawAttachment(10, '100000001', '20', '2026-01-01 00:00:00');
        $this->rawAttachment(11, '100000001', '20', '2026-02-01 00:00:00');
        AttachmentFaceResult::create([
            'scan_id' => $scan->id,
            'decision' => 'auto_duplicate',
            'person_identity_number' => '100000001',
            'file_type' => '20',
            'attachment_id' => 10,
            'matched_attachment_id' => 11,
            'distance' => 0.1,
        ]);

        $this->actingAs($admin)->getJson(route('attachment-audit.face-scans.results', $scan))
            ->assertOk()
            ->assertJsonPath('data.0.attachment.missing', false)
            ->assertJsonPath('data.0.attachment.document_type', 'صورة طولية')
            ->assertJsonPath('data.0.matched_attachment.missing', false)
            ->assertJsonPath('data.0.matched_attachment.document_type', 'صورة طولية');
    }

    public function test_results_show_full_identity_and_expired_results_are_rejected(): void
    {
        $admin = $this->user('admin');
        $scan = $this->scan($admin);
        $this->attachment(10, '100000001', 1);
        $this->attachment(11, '100000001', 1, '2026-02-01 00:00:00');
        AttachmentFaceResult::create([
            'scan_id' => $scan->id,
            'decision' => 'auto_duplicate',
            'person_identity_number' => '100000001',
            'file_type' => '1',
            'attachment_id' => 10,
            'matched_attachment_id' => 11,
            'distance' => 0.1,
        ]);

        $this->actingAs($admin)->getJson(route('attachment-audit.face-scans.results', $scan))
            ->assertOk()
            ->assertJsonPath('data.0.person', '100000001')
            ->assertJsonPath('data.0.person_name', null)
            ->assertJsonMissingPath('data.0.attachment.file_path');

        $scan->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($admin)->getJson(route('attachment-audit.face-scans.results', $scan))
            ->assertStatus(410);
    }

    public function test_image_endpoint_rejects_an_attachment_outside_scan_results(): void
    {
        $admin = $this->user('admin');
        $scan = $this->scan($admin);
        $this->attachment(10, '100000001', 1);
        $this->attachment(11, '100000001', 1, '2026-02-01 00:00:00');
        $this->attachment(12, '100000001', 1, '2026-03-01 00:00:00');
        AttachmentFaceResult::create([
            'scan_id' => $scan->id,
            'decision' => 'auto_duplicate',
            'person_identity_number' => '100000001',
            'file_type' => '1',
            'attachment_id' => 10,
            'matched_attachment_id' => 11,
            'distance' => 0.1,
        ]);
        $file = '.face-scan-feature-test.png';
        file_put_contents(storage_path('app/public/' . $file), base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        ));
        Attachment::whereIn('id', [10, 11, 12])->update(['file_path' => $file]);

        try {
            $this->actingAs($admin)->get(route('attachment-audit.face-scans.image', [$scan, 12]))
                ->assertNotFound();
            $this->actingAs($admin)->get(route('attachment-audit.face-scans.image', [$scan, 10]))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
        } finally {
            @unlink(storage_path('app/public/' . $file));
        }
    }

    public function test_face_scan_migrations_can_roll_back_and_reapply(): void
    {
        $scans = require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php');
        $scans->down();
        $this->assertFalse(Schema::hasTable('attachment_face_scan_events'));
        $this->assertFalse(Schema::hasTable('attachment_face_results'));
        $this->assertFalse(Schema::hasTable('attachment_face_scan_groups'));
        $this->assertFalse(Schema::hasTable('attachment_face_scans'));
        $scans->up();
        $this->assertTrue(Schema::hasTable('attachment_face_scans'));

        $embeddings = require database_path('migrations/2026_11_14_000001_create_attachment_face_embeddings_table.php');
        $embeddings->down();
        $this->assertFalse(Schema::hasTable('attachment_face_embeddings'));
        $embeddings->up();
        $this->assertTrue(Schema::hasTable('attachment_face_embeddings'));
    }

    public function test_a_second_active_scan_is_rejected(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $this->postJson(route('attachment-audit.face-scans.store'))->assertStatus(202);
        $this->postJson(route('attachment-audit.face-scans.store'))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(1, AttachmentFaceScan::count());
    }

    private function serviceWithFakeEmbeddings(): FaceScanService
    {
        $embeddings = Mockery::mock(FaceEmbeddingService::class);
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
            'stored_file_name' => 'private.jpg',
            'file_path' => 'private.jpg',
            'file_type' => (string) $type,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function rawAttachment(
        int $id,
        string $person,
        string $fileType,
        string $createdAt = '2026-01-01 00:00:00',
    ): Attachment {
        return Attachment::forceCreate([
            'id' => $id,
            'person_identity_number' => $person,
            'stored_file_name' => 'private.jpg',
            'file_path' => 'private.jpg',
            'file_type' => $fileType,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function scan(User $admin, ?string $expiresAt = null): AttachmentFaceScan
    {
        return AttachmentFaceScan::create([
            'requested_by' => $admin->id,
            'status' => 'completed',
            'model_version' => config('face_matching.model_version'),
            'auto_threshold' => 0.32,
            'review_threshold' => 0.45,
            'expires_at' => $expiresAt ?? now()->addDays(7),
        ]);
    }
}
