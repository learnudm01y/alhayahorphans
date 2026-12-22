<?php

namespace Tests\Feature;

use App\Models\PortalSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RegistrationMaintenanceToggleTest extends TestCase
{
    private const PERMISSION = 'إدارة طلبات المستخدمين';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        Cache::flush();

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

        (require database_path('migrations/2026_12_22_000001_create_portal_settings_table.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_toggle_requires_permission_and_updates_registration_flag(): void
    {
        $this->actingAs($this->user(false))
            ->post(route('admin.manage.user.requests.registrationToggle'), ['closed' => 1])
            ->assertForbidden();
        $this->assertFalse(PortalSetting::registrationClosed());

        $manager = $this->user(true);
        $this->actingAs($manager)
            ->postJson(route('admin.manage.user.requests.registrationToggle'), ['closed' => 1])
            ->assertOk()
            ->assertJsonPath('closed', true);
        $this->assertTrue(PortalSetting::registrationClosed());

        // قراءة جديدة بعد مسح الكاش يجب أن تبقى مغلقة (حفظ فعلي في القاعدة لا كاش فقط).
        Cache::forget('portal_setting:' . PortalSetting::REGISTRATION_CLOSED_KEY);
        $this->assertTrue(PortalSetting::registrationClosed());

        $this->actingAs($manager)
            ->postJson(route('admin.manage.user.requests.registrationToggle'), ['closed' => 0])
            ->assertOk()
            ->assertJsonPath('closed', false);
        $this->assertFalse(PortalSetting::registrationClosed());

        $blade = file_get_contents(resource_path('views/admin/dashboard/civil_registry/ManageTheUserRequest.blade.php'));
        $this->assertStringContainsString('name="registration_closed_radio"', $blade);
        $this->assertStringContainsString('admin.manage.user.requests.registrationToggle', $blade);
    }

    public function test_closed_registration_shows_maintenance_page_and_blocks_store(): void
    {
        PortalSetting::setRegistrationClosed(true);

        $response = $this->get('/');
        $response->assertOk()->assertSee('عذرا مغلق للصيانة');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->postJson(route('store.generalRegistration'), ['first_name' => 'test'])
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'عذرا مغلق للصيانة');

        $this->post(route('store.generalRegistration'), ['first_name' => 'test'])
            ->assertRedirect(route('generalRegistration.index'));
    }

    public function test_missing_settings_table_keeps_registration_open(): void
    {
        PortalSetting::setRegistrationClosed(true);
        Schema::drop('portal_settings');
        Cache::forget('portal_setting:' . PortalSetting::REGISTRATION_CLOSED_KEY);

        $this->assertFalse(PortalSetting::registrationClosed());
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
