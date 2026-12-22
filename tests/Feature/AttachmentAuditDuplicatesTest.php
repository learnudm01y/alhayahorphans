<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AttachmentAuditService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * تبويب «الملفات المكررة» في فحص المرفقات:
 * - التجميع حسب (رقم الهوية + نوع الوثيقة) مهما اختلف اسم الملف أو مساره.
 * - حذف الملف من القرص يحترم كل صيغ المسار (x / storage/x / /x / /storage/x).
 * - «الأقدم» حسب created_at لا حسب id.
 * - صلاحية «عرض قسم إدارة الملفات» على المسارات + حذف دفعات + تصدير POST بخلية CSV آمنة.
 */
class AttachmentAuditDuplicatesTest extends TestCase
{
    private string $isolatedStorage;

    private const PERMISSION = 'عرض قسم إدارة الملفات';

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/attachment-audit-duplicates-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage.'/'.$directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array', 'logging.default' => 'null',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->timestamps();
        });
        foreach (['permissions', 'roles'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->id();
                $blueprint->string('name');
                $blueprint->string('guard_name');
                $blueprint->timestamps();
            });
        }
        foreach (['model_has_permissions', 'model_has_roles'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->unsignedBigInteger('permission_id');
                $blueprint->string('model_type');
                $blueprint->unsignedBigInteger('model_id');
            });
        }
        Schema::create('role_has_permissions', function ($table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('document_types', function ($table): void {
            $table->id();
            $table->string('description');
            $table->string('pref')->unique();
            $table->string('file_type')->nullable();
            $table->timestamps();
        });
        Schema::create('attachments', function ($table): void {
            $table->id();
            $table->string('person_identity_number')->nullable();
            $table->string('file_type')->nullable();
            $table->string('stored_file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function service(): AttachmentAuditService
    {
        return app(AttachmentAuditService::class);
    }

    private function admin(bool $withPermission): User
    {
        $user = User::create([
            'name' => 'admin',
            'email' => ($withPermission ? 'permitted' : 'plain').'-'.uniqid().'@example.test',
            'email_verified_at' => now(),
            'password' => 'secret',
            'role' => 'admin',
        ]);
        if ($withPermission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => self::PERMISSION, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->givePermissionTo(self::PERMISSION);
        }

        return $user;
    }

    private function row(
        string $identity,
        string $type,
        ?string $name,
        ?string $path,
        string $createdAt = '2026-01-01 00:00:00',
        ?int $id = null
    ): int {
        $data = [
            'person_identity_number' => $identity,
            'file_type' => $type,
            'stored_file_name' => $name,
            'file_path' => $path,
            'file_size' => 1024,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
        if ($id !== null) {
            $data['id'] = $id;
            DB::table('attachments')->insert($data);

            return $id;
        }

        return (int) DB::table('attachments')->insertGetId($data);
    }

    private function physicalFile(string $normalized): string
    {
        $full = $this->isolatedStorage.'/app/public/'.$normalized;
        (new Filesystem)->ensureDirectoryExists(dirname($full));
        file_put_contents($full, 'pixel');

        return $full;
    }

    public function test_duplicates_group_by_person_and_document_type(): void
    {
        $this->row('100', '8', 'id-front.png', 'storage/uploads/1/id-front.png', '2026-01-01 00:00:00', 1);
        $this->row('100', '8', 'id-front.png', 'storage/uploads/1/id-front.png', '2026-01-02 00:00:00', 2);
        // أسماء ومسارات مختلفة لنفس الشخص ونفس النوع = مكررة
        $this->row('100', '8', 'id-back.png', 'storage/uploads/1/id-back.png', '2026-01-03 00:00:00', 3);
        $this->row('100', '8', 'renamed.png', 'storage/uploads/1/id-front.png', '2026-01-04 00:00:00', 4);
        // نفس الاسم لكن لشخص آخر أو نوع آخر = ليست مكررة
        $this->row('200', '8', 'id-front.png', 'storage/uploads/2/id-front.png');
        $this->row('100', '9', 'id-front.png', 'storage/uploads/1/id-front.png');

        $result = $this->service()->findDuplicates();

        $this->assertSame(1, $result['total_groups']);
        $this->assertSame(3, $result['total_to_delete']);
        $group = $result['groups'][0];
        $this->assertSame('100', $group['person_identity_number']);
        $this->assertSame('8', $group['file_type']);
        $this->assertSame(4, $group['count']);
        $this->assertSame([1, 2, 3, 4], array_column($group['records'], 'id'));
        $this->assertSame(
            ['id-front.png', 'id-front.png', 'id-back.png', 'renamed.png'],
            array_column($group['records'], 'stored_file_name')
        );
    }

    public function test_duplicates_group_rows_with_empty_or_varied_names_by_person_and_type(): void
    {
        $this->row('300', '12', '', 'storage/uploads/9/a.jpg', '2026-01-01 00:00:00', 10);
        $this->row('300', '12', null, '/storage/uploads/9/a.jpg', '2026-01-02 00:00:00', 11);
        $this->row('300', '12', '', '/uploads/9/b.jpg', '2026-01-03 00:00:00', 12);

        $result = $this->service()->findDuplicates();

        $this->assertSame(1, $result['total_groups']);
        $this->assertSame([10, 11, 12], array_column($result['groups'][0]['records'], 'id'));
    }

    public function test_oldest_copy_is_chosen_by_created_at_not_by_id(): void
    {
        $this->row('400', '8', 'doc.png', 'storage/uploads/4/doc.png', '2026-03-01 00:00:00', 20);
        $this->row('400', '8', 'doc.png', 'storage/uploads/4/doc.png', '2026-01-01 00:00:00', 21);

        $result = $this->service()->findDuplicates();

        $group = $result['groups'][0];
        $this->assertSame(21, $group['keep_id']);
        $this->assertSame([21, 20], array_column($group['records'], 'id'));
    }

    public function test_deleting_a_copy_keeps_file_referenced_by_a_leading_slash_path(): void
    {
        $file = $this->physicalFile('uploads/9/shared.jpg');
        $first = $this->row('500', '8', 'shared.jpg', 'storage/uploads/9/shared.jpg', '2026-01-01 00:00:00', 30);
        $second = $this->row('500', '8', 'shared.jpg', '/storage/uploads/9/shared.jpg', '2026-01-02 00:00:00', 31);

        $this->assertTrue($this->service()->deleteSingleDuplicate($first));

        $this->assertFileExists($file, 'الملف ما زال مرجوعاً من السجل ذي الشرطة البادئة');
        $this->assertDatabaseHas('attachments', ['id' => $second]);

        $this->assertTrue($this->service()->deleteSingleDuplicate($second));
        $this->assertFileDoesNotExist($file);
    }

    public function test_delete_duplicates_keep_oldest_removes_extra_rows_of_same_person_and_type(): void
    {
        $this->row('600', '8', 'doc-a.png', 'storage/uploads/6/doc-a.png', '2026-01-01 00:00:00', 40);
        $this->row('600', '8', 'doc-a.png', 'storage/uploads/6/doc-a.png', '2026-01-02 00:00:00', 41);
        $this->row('600', '8', 'doc-b.png', 'storage/uploads/6/doc-b.png', '2026-01-03 00:00:00', 42);

        $result = $this->service()->deleteDuplicatesKeepOldest();

        $this->assertSame(2, $result['deleted_count']);
        $this->assertSame([], $result['errors']);
        $this->assertDatabaseHas('attachments', ['id' => 40]);
        $this->assertDatabaseMissing('attachments', ['id' => 41]);
        $this->assertDatabaseMissing('attachments', ['id' => 42]);
    }

    public function test_delete_single_endpoint_validates_id_and_returns_404_when_missing(): void
    {
        $admin = $this->admin(true);

        $this->actingAs($admin)
            ->deleteJson(route('attachment-audit.duplicates.delete-single'), ['id' => 'abc'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($admin)
            ->deleteJson(route('attachment-audit.duplicates.delete-single'), ['id' => 9999])
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_duplicate_routes_require_the_files_permission(): void
    {
        $expected = 'permission:عرض قسم إدارة الملفات|إدارة الملفات المكررة';
        foreach ([
            'attachment-audit.index',
            'attachment-audit.duplicates',
            'attachment-audit.duplicate-paths',
            'attachment-audit.duplicates.delete',
            'attachment-audit.duplicates.delete-single',
            'attachment-audit.duplicates.delete-batch',
            'attachment-audit.export',
        ] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->middleware();
            $this->assertContains($expected, $middleware, $name);
        }

        $plain = $this->admin(false);
        $this->actingAs($plain)->get(route('attachment-audit.duplicates'))->assertForbidden();

        $permitted = $this->admin(true);
        $this->actingAs($permitted)
            ->get(route('attachment-audit.duplicates'))
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_batch_delete_endpoint_deletes_ids_and_reports_counts(): void
    {
        $file = $this->physicalFile('uploads/7/dup.png');
        $keep = $this->row('700', '8', 'dup.png', 'storage/uploads/7/dup.png', '2026-01-01 00:00:00', 50);
        $remove = $this->row('700', '8', 'dup.png', 'storage/uploads/7/dup.png', '2026-01-02 00:00:00', 51);
        $singleton = $this->row('701', '8', 'single.png', 'storage/uploads/7/single.png', '2026-01-01 00:00:00', 52);
        $admin = $this->admin(true);

        $this->actingAs($admin)
            ->deleteJson(route('attachment-audit.duplicates.delete-batch'), ['ids' => ['bad']])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->deleteJson(route('attachment-audit.duplicates.delete-batch'), ['ids' => [$remove, 9999]])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => ['deleted_count' => 1, 'not_found_count' => 1, 'failed_count' => 0],
            ]);

        $this->assertDatabaseHas('attachments', ['id' => $keep]);
        $this->assertDatabaseMissing('attachments', ['id' => $remove]);
        $this->assertDatabaseHas('attachments', ['id' => $singleton]);
        $this->assertFileExists($file);
    }

    public function test_bulk_endpoint_deletes_duplicates_by_person_and_type(): void
    {
        $this->row('800', '8', 'a.png', 'storage/uploads/8/a.png', '2026-01-01 00:00:00', 60);
        $this->row('800', '8', 'a.png', 'storage/uploads/8/a.png', '2026-01-02 00:00:00', 61);
        $this->row('800', '8', 'b.png', 'storage/uploads/8/b.png', '2026-01-03 00:00:00', 62);
        $admin = $this->admin(true);

        $this->actingAs($admin)
            ->deleteJson(route('attachment-audit.duplicates.delete'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseHas('attachments', ['id' => 60]);
        $this->assertDatabaseMissing('attachments', ['id' => 61]);
        $this->assertDatabaseMissing('attachments', ['id' => 62]);
    }

    public function test_export_accepts_post_escapes_csv_and_rejects_invalid_input(): void
    {
        $admin = $this->admin(true);
        $payload = [[
            'id' => 1,
            'person_identity_number' => '900',
            'stored_file_name' => '=cmd"x,y.png',
            'file_path' => 'uploads/9/x.png',
            'file_type' => '8',
            'file_size' => 10,
        ]];

        $response = $this->actingAs($admin)->post(route('attachment-audit.export'), [
            'type' => 'duplicates',
            'data' => json_encode($payload),
        ]);
        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('"\'=cmd""x,y.png"', $content);
        $this->assertStringContainsString('attachment_audit_duplicates_', $response->headers->get('Content-Disposition'));

        $this->actingAs($admin)->post(route('attachment-audit.export'), [
            'type' => '../evil',
            'data' => '[]',
        ])->assertStatus(422);

        $this->actingAs($admin)->post(route('attachment-audit.export'), [
            'type' => 'duplicates',
            'data' => 'not-json',
        ])->assertStatus(422);
    }

    public function test_duplicates_view_escapes_rendered_fields_and_uses_batch_delete(): void
    {
        $blade = file_get_contents(resource_path('views/admin/dashboard/attachment-audit/index.blade.php'));

        $this->assertStringContainsString('function escapeHtml(value)', $blade);
        $this->assertStringContainsString('escapeHtml(group.person_identity_number)', $blade);
        $this->assertStringContainsString('escapeHtml(group.full_name)', $blade);
        $this->assertStringContainsString('escapeHtml(r.stored_file_name', $blade);
        $this->assertStringContainsString('attachment-audit.duplicates.delete-batch', $blade);
        $this->assertStringContainsString("downloadAuditCsv('duplicates', flatData)", $blade);
        $this->assertStringNotContainsString('?type=duplicates&data=', $blade);
    }
}
