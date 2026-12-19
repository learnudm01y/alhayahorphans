<?php

namespace Tests\Feature;

use App\Jobs\ProcessAttachmentFaceScanJob;
use App\Models\Attachment;
use App\Models\FaceMatchSetting;
use App\Models\User;
use App\Services\AttachmentTrashService;
use App\Services\FaceScanService;
use App\Support\FaceMatchingSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * إعدادات فحص الوجوه تُحفظ من شاشة «أدوات النظام» في face_match_settings
 * وتتقدّم على .env، فيجب أن تصل فعلاً إلى الخدمات لا إلى الشاشة فقط.
 */
class FaceScanSettingsTest extends TestCase
{
    private const PERMISSION = 'إدارة إعدادات فحص الوجوه';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'face_matching.deletion_enabled' => true,
            'face_matching.auto_threshold' => 0.44,
            'face_matching.review_threshold' => 0.55,
            'face_matching.trash_retention_days' => 30,
            'face_matching.process.min_score' => 0.50,
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->timestamps();
        });
        foreach (['permissions', 'roles'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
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
        (require database_path('migrations/2026_11_14_000001_create_attachment_face_embeddings_table.php'))->up();
        (require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php'))->up();
        (require database_path('migrations/2026_11_14_000003_create_attachment_trash_table.php'))->up();
        (require database_path('migrations/2026_12_19_000001_create_face_match_settings_table.php'))->up();
        FaceMatchingSettings::flush();
        Queue::fake();
    }

    public function test_page_reports_env_source_until_a_value_is_saved_then_the_database(): void
    {
        $manager = $this->user(true);

        $this->actingAs($manager)->get(route('admin.face-scan-settings.index'))
            ->assertOk()
            ->assertSee('data-setting="auto_threshold" data-source="env"', false);

        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'auto_threshold' => '0.38',
            'review_threshold' => '0.55',
        ])->assertRedirect(route('admin.face-scan-settings.index'));

        $this->actingAs($manager)->get(route('admin.face-scan-settings.index'))
            ->assertOk()
            ->assertSee('data-setting="auto_threshold" data-source="db"', false)
            ->assertSee('data-setting="review_threshold" data-source="db"', false);
    }

    public function test_saved_threshold_overrides_env_and_is_snapshotted_by_the_next_scan(): void
    {
        $manager = $this->user(true);

        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'auto_threshold' => '0.38',
            'review_threshold' => '0.52',
        ])->assertRedirect();

        $this->assertSame(0.38, FaceMatchingSettings::autoThreshold());
        $this->assertSame(0.52, FaceMatchingSettings::reviewThreshold());

        $scan = app(FaceScanService::class)->start(null, $manager->id);

        $this->assertEqualsWithDelta(0.38, (float) $scan->fresh()->auto_threshold, 0.0001);
        $this->assertEqualsWithDelta(0.52, (float) $scan->fresh()->review_threshold, 0.0001);
    }

    public function test_deletion_toggle_from_the_page_governs_the_trash_service(): void
    {
        $manager = $this->user(true);
        $trash = app(AttachmentTrashService::class);
        $this->assertTrue($trash->deletionEnabled());

        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'deletion_enabled' => '0',
            'trash_retention_days' => '45',
        ])->assertRedirect();

        $this->assertFalse($trash->deletionEnabled());
        $this->assertSame(['status' => 'disabled'], $trash->trash(new Attachment(), $manager->id));
        $this->assertSame(45, FaceMatchingSettings::trashRetentionDays());

        config(['face_matching.deletion_enabled' => false]);
        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'deletion_enabled' => '1',
        ])->assertRedirect();

        $this->assertTrue($trash->deletionEnabled());
    }

    public function test_review_threshold_must_stay_above_the_auto_threshold(): void
    {
        $this->actingAs($this->user(true))->postJson(route('admin.face-scan-settings.update'), [
            'auto_threshold' => '0.50',
            'review_threshold' => '0.45',
        ])->assertStatus(422)->assertJsonValidationErrors('review_threshold');

        $this->assertSame(0, FaceMatchSetting::query()->count());
    }

    public function test_out_of_range_input_is_rejected_without_writing(): void
    {
        $this->actingAs($this->user(true))->postJson(route('admin.face-scan-settings.update'), [
            'auto_threshold' => '0.01',
            'trash_retention_days' => '2',
        ])->assertStatus(422)->assertJsonValidationErrors(['auto_threshold', 'trash_retention_days']);

        $this->assertSame(0, FaceMatchSetting::query()->count());
    }

    public function test_users_without_the_permission_are_forbidden(): void
    {
        $user = $this->user(false);

        $this->actingAs($user)->get(route('admin.face-scan-settings.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.face-scan-settings.update'), ['deletion_enabled' => '0'])
            ->assertForbidden();

        $this->assertSame(0, FaceMatchSetting::query()->count());
    }

    public function test_invalid_stored_values_fall_back_to_env(): void
    {
        FaceMatchSetting::set('min_score', 'abc');
        FaceMatchSetting::set('auto_threshold', '7');
        FaceMatchingSettings::flush();

        $this->assertSame(0.50, FaceMatchingSettings::process()['min_score']);
        $this->assertSame(0.44, FaceMatchingSettings::autoThreshold());
        $this->assertSame('env', FaceMatchingSettings::source('min_score'));
    }

    public function test_reset_keys_return_a_setting_to_its_env_value(): void
    {
        $manager = $this->user(true);
        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'trash_retention_days' => '60',
        ])->assertRedirect();
        $this->assertSame(60, FaceMatchingSettings::trashRetentionDays());

        $this->actingAs($manager)->post(route('admin.face-scan-settings.update'), [
            'reset_keys' => ['trash_retention_days'],
        ])->assertRedirect();

        $this->assertSame(30, FaceMatchingSettings::trashRetentionDays());
        $this->assertSame('env', FaceMatchingSettings::source('trash_retention_days'));
    }

    public function test_each_scan_job_reads_settings_saved_after_the_previous_one(): void
    {
        $this->assertSame(0.44, FaceMatchingSettings::autoThreshold());
        DB::table('face_match_settings')->insert(['key' => 'auto_threshold', 'value' => '0.41']);
        $this->assertSame(0.44, FaceMatchingSettings::autoThreshold());

        $scans = Mockery::mock(FaceScanService::class);
        $scans->shouldReceive('run')->once()->with(999);
        (new ProcessAttachmentFaceScanJob(999))->handle($scans);

        $this->assertSame(0.41, FaceMatchingSettings::autoThreshold());
    }

    private function user(bool $canManage): User
    {
        $user = User::create([
            'name' => 'admin',
            'email' => 'admin-' . uniqid() . '@example.test',
            'email_verified_at' => now(),
            'password' => 'secret',
            'role' => 'admin',
        ]);
        if ($canManage) {
            DB::table('permissions')->updateOrInsert(
                ['name' => self::PERMISSION, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->givePermissionTo(self::PERMISSION);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }
}
