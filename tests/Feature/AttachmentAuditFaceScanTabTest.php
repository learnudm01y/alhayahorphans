<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * لوحة «فحص تطابق الوجوه» تنتقل من داخل تبويب المكررات إلى تبويب مستقل،
 * لأن الفحص يعمل دقائق طويلة وكانت اللوحة مخفية خلف زر طيّ داخل تبويب آخر.
 */
class AttachmentAuditFaceScanTabTest extends TestCase
{
    private User $adminUser;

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
        (require database_path('migrations/2026_11_14_000002_create_attachment_face_scan_tables.php'))->up();
        (require database_path('migrations/2026_11_14_000003_create_attachment_trash_table.php'))->up();
        $this->adminUser = User::create([
            'name' => 'admin', 'email' => 'admin@example.test', 'email_verified_at' => now(),
            'password' => 'secret', 'role' => 'admin',
        ]);
        DB::table('permissions')->updateOrInsert(
            ['name' => 'عرض قسم إدارة الملفات', 'guard_name' => 'web'],
            ['created_at' => now(), 'updated_at' => now()]
        );
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->adminUser->givePermissionTo('عرض قسم إدارة الملفات');
    }

    private function pageDom(): \DOMXPath
    {
        $html = $this->actingAs($this->adminUser)->get(route('attachment-audit.index'))->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    public function test_face_matching_gets_its_own_tab_next_to_the_duplicates_tab(): void
    {
        $xpath = $this->pageDom();

        $this->assertSame(1, $xpath->query('//button[@data-bs-toggle="tab" and @data-bs-target="#face-matching-tab"]')->length);
        $this->assertSame(1, $xpath->query('//div[@id="face-matching-tab"]//*[@id="face-scan-start"]')->length);
    }

    public function test_duplicates_tab_no_longer_contains_the_face_matching_controls(): void
    {
        $xpath = $this->pageDom();

        $this->assertSame(0, $xpath->query('//div[@id="duplicates-tab"]//*[@id="face-scan-start"]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-bs-target="#face-matching-panel"]')->length);
    }

    public function test_panel_content_shows_whenever_its_tab_is_active(): void
    {
        $xpath = $this->pageDom();

        $this->assertSame(
            '1',
            (string) $xpath->evaluate('count(//div[@id="face-matching-tab"]//*[@id="face-scan-start"][not(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " collapse ")])])')
        );
    }

    public function test_deletion_configuration_wording_moves_with_the_panel(): void
    {
        $this->assertStringContainsString(
            'دون نقل أو حذف',
            $this->pageDom()->query('//div[@id="face-matching-tab"]')->item(0)->C14N()
        );

        config(['face_matching.deletion_enabled' => true, 'face_matching.trash_retention_days' => 45]);
        $this->assertStringContainsString(
            'تُنقل تلقائياً إلى سلة فحص الوجوه وقابلة للاسترجاع 45 يوماً',
            $this->pageDom()->query('//div[@id="face-matching-tab"]')->item(0)->C14N()
        );
    }
}
