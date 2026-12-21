<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * نصوص صفحة فحص تطابق الوجوه ورسالة بدء الفحص يجب أن تتبع إعداد الحذف الفعلي،
 * لأن العبارة الثابتة «لا تنفّذ أي حذف» كانت تخدع المشغّل عند تفعيل النقل للسلة.
 */
class FaceScanWordingTest extends TestCase
{
    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'face_matching.deletion_enabled' => false,
            'face_matching.trash_retention_days' => 30,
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
        (require database_path('migrations/2026_11_14_000001_create_attachment_face_embeddings_table.php'))->up();
        (require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php'))->up();
        (require database_path('migrations/2026_11_14_000003_create_attachment_trash_table.php'))->up();
        Queue::fake();
    }

    public function test_audit_page_keeps_dry_run_copy_while_deletion_is_disabled(): void
    {
        $page = $this->renderAuditPage();

        $page->assertSee('Dry run', false);
        $page->assertSee('دون نقل أو حذف', false);
        $page->assertDontSee('تُنقل تلقائياً إلى سلة فحص الوجوه', false);
        $page->assertDontSee('حذف تلقائي إلى السلة', false);
    }

    public function test_audit_page_announces_auto_trashing_once_the_flag_is_enabled(): void
    {
        config([
            'face_matching.deletion_enabled' => true,
            'face_matching.trash_retention_days' => 45,
        ]);

        $page = $this->renderAuditPage();

        $page->assertSee('حذف تلقائي إلى السلة', false);
        $page->assertSee('تُنقل تلقائياً إلى سلة فحص الوجوه وقابلة للاسترجاع 45 يوماً', false);
        $page->assertSee('الاسترجاع متاح 45 يوماً', false);
        $page->assertDontSee('Dry run', false);
        $page->assertDontSee('دون نقل أو حذف', false);
    }

    public function test_audit_page_stays_dry_run_when_the_trash_table_is_missing(): void
    {
        Schema::drop('attachment_trash');
        config(['face_matching.deletion_enabled' => true]);

        $this->renderAuditPage()
            ->assertSee('Dry run', false)
            ->assertSee('دون نقل أو حذف', false)
            ->assertDontSee('حذف تلقائي إلى السلة', false);
    }

    public function test_start_message_names_auto_trashing_only_when_it_is_enabled(): void
    {
        $this->postStartScan()->assertStatus(202)
            ->assertJsonPath('message', 'بدأ الفحص التجريبي. لن يُحذف أي مرفق.');

        DB::table('attachment_face_scans')->delete();
        config([
            'face_matching.deletion_enabled' => true,
            'face_matching.trash_retention_days' => 45,
        ]);

        $this->postStartScan()->assertStatus(202)
            ->assertJsonPath('message', 'بدأ الفحص. المطابقات المؤكدة تُنقل تلقائياً إلى السلة وقابلة للاسترجاع 45 يوماً.');
    }

    private function admin(): User
    {
        if ($this->admin === null) {
            $this->admin = User::create([
                'name' => 'admin',
                'email' => 'admin@example.test',
                'email_verified_at' => now(),
                'password' => 'secret',
                'role' => 'admin',
            ]);
            DB::table('permissions')->updateOrInsert(
                ['name' => 'عرض قسم إدارة الملفات', 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            $this->admin->givePermissionTo('عرض قسم إدارة الملفات');
        }

        return $this->admin;
    }

    private function renderAuditPage()
    {
        return $this->actingAs($this->admin())->get(route('attachment-audit.index'));
    }

    private function postStartScan()
    {
        return $this->actingAs($this->admin())->postJson(route('attachment-audit.face-scans.store'));
    }
}
