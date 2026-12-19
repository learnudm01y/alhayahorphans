<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * زر «بيانات المعيل إلى السجل المدني» يوجّه فقط: يقرأ persons، ثم يفتح نموذج الإضافة أو
 * نموذج تسجيله القائم معبّأًا بالحقول المأمونة. لا يكتب شيء في السجل المدني هنا، ولا يمرّر
 * أرقام المدن والحالات الاجتماعية لأن قائمتي الجدولَين مختلفتان.
 */
class GuardianToCivilRegistryTest extends TestCase
{
    private const FILE_NUMBER = '014885';

    private const GUARDIAN_IDENTITY = '900000001';

    private const PERMISSION = 'إضافة مواطن';

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/guardian-registry-'.bin2hex(random_bytes(8));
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
                'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role');
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number', 20);
            $table->string('data_id_number', 20)->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->string('data_birth_date')->nullable();
            $table->string('data_gender', 2)->nullable();
            $table->string('data_city')->nullable();
            $table->string('data_marital_status')->nullable();
            $table->timestamps();
        });
        Schema::create('ci_personal_cd', function (Blueprint $table): void {
            $table->id();
            $table->string('CI_PERSONAL_CD')->nullable();
            $table->timestamps();
        });
        // التسمات كما هي في الإنتاج: الترقيم يختلف عن قائمة نموذج السجل المدني
        foreach ([0 => 'غير معرف', 1 => 'أرمل', 2 => 'متزوج', 3 => 'مطلق', 4 => 'اعزب', 5 => 'متروك/مهجور', 6 => 'متعدد الزوجات'] as $id => $label) {
            DB::table('ci_personal_cd')->insert(['id' => $id, 'CI_PERSONAL_CD' => $label]);
        }
        $this->createPermissionSchema();
        Schema::connection('civilregistry')->create('persons', function (Blueprint $table): void {
            $table->id('ID');
            $table->unsignedBigInteger('CI_ID_NUM')->nullable();
            $table->string('CI_FIRST_ARB')->nullable();
            $table->string('CI_FATHER_ARB')->nullable();
            $table->string('CI_GRAND_FATHER_ARB')->nullable();
            $table->string('CI_FAMILY_ARB')->nullable();
            $table->string('MOTHER_NAME1')->nullable();
            $table->string('MOTHER_NAME')->nullable();
            $table->string('STREET')->nullable();
            $table->string('HOUSE_NO')->nullable();
            $table->date('CI_BIRTH_DT')->nullable();
            $table->integer('CI_SEX_CD')->nullable();
            $table->integer('CI_PERSONAL_CD')->nullable();
            $table->integer('CI_BIRTH_CD')->nullable();
            $table->integer('CI_BIRTH_TB_CD')->nullable();
            $table->integer('CITY')->nullable();
            $table->integer('CI_DEAD_DT')->nullable();
        });

        $this->actingAs($this->citizenAdmin());
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function createPermissionSchema(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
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

        DB::table('permissions')->insert([
            'name' => self::PERMISSION,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function citizenAdmin(bool $canAdd = true): User
    {
        $user = User::create([
            'name' => 'مشرف السجل المدني',
            'email' => 'citizen-'.uniqid().'@example.test',
            'password' => bcrypt('test-only-password'),
            'role' => 'admin',
        ]);
        if ($canAdd) {
            $user->givePermissionTo(self::PERMISSION);
        } else {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $user;
    }

    /** @return int row id in `data` */
    private function guardian(array $overrides = []): int
    {
        return DB::table('data')->insertGetId(array_merge([
            'file_id_number' => self::FILE_NUMBER,
            'data_id_number' => self::GUARDIAN_IDENTITY,
            'data_first_name' => 'زيدون',
            'data_father_name' => 'كامل',
            'data_grand_father_name' => 'سعيد',
            'data_family_name' => 'العزاوي',
            'data_birth_date' => '1975-04-02',
            'data_gender' => '1',
            'data_city' => '5',
            'data_marital_status' => '3',
        ], $overrides));
    }

    private function registryRow(array $overrides = []): int
    {
        return DB::connection('civilregistry')->table('persons')->insertGetId(array_merge([
            'CI_ID_NUM' => self::GUARDIAN_IDENTITY,
            'CI_FIRST_ARB' => 'زيدان',
            'CI_FATHER_ARB' => 'كامل',
            'CI_GRAND_FATHER_ARB' => 'سعيد',
            'CI_FAMILY_ARB' => 'العزاوي',
            'CI_SEX_CD' => 1,
            'CI_DEAD_DT' => null,
        ], $overrides), 'ID');
    }

    public function test_a_guardian_missing_from_the_registry_opens_the_create_form_prefilled(): void
    {
        $recordId = $this->guardian();

        $target = $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))
            ->assertRedirect()
            ->headers
            ->get('Location');

        $this->assertStringContainsString('civil-registry/create', $target);
        $this->assertStringContainsString('CI_FIRST_ARB=%D8%B2%D9%8A%D8%AF%D9%88%D9%86', $target);
        $this->assertStringContainsString('CI_ID_NUM='.self::GUARDIAN_IDENTITY, $target);
    }

    public function test_a_guardian_already_in_the_registry_opens_his_record_for_update(): void
    {
        $rowId = $this->registryRow();
        $recordId = $this->guardian();

        $target = $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))
            ->assertRedirect()
            ->headers
            ->get('Location');

        $this->assertStringContainsString('civil-registry/'.$rowId.'/edit', $target);
        $this->assertStringContainsString('CI_FIRST_ARB=%D8%B2%D9%8A%D8%AF%D9%88%D9%86', $target);
        $this->assertStringNotContainsString('CI_ID_NUM=', $target);
    }

    public function test_an_admin_without_the_add_citizen_permission_is_refused(): void
    {
        $recordId = $this->guardian();
        $this->actingAs($this->citizenAdmin(canAdd: false));

        $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))->assertForbidden();
    }

    public function test_the_create_form_prints_the_values_carried_by_the_link(): void
    {
        $this->get('/admin/civil-registry/create?CI_ID_NUM=900000001&CI_FIRST_ARB=%D8%B2%D9%8A%D8%AF%D9%88%D9%86&CI_SEX_CD=2')
            ->assertOk()
            ->assertSee('value="900000001"', false)
            ->assertSee('value="زيدون"', false)
            ->assertSee('<option value="2" selected>', false);
    }

    public function test_the_edit_form_prefers_the_link_over_the_recorded_value(): void
    {
        $rowId = $this->registryRow(['CI_FIRST_ARB' => 'زيدان']);

        $this->get('/admin/civil-registry/'.$rowId.'/edit?CI_FIRST_ARB=%D8%B2%D9%8A%D8%AF%D9%88%D9%86')
            ->assertOk()
            ->assertSee('value="زيدون"', false)
            ->assertDontSee('value="زيدان"', false);
    }

    public function test_no_code_list_field_ever_reaches_the_generated_link(): void
    {
        $recordId = $this->guardian();

        $targets = [
            $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))->headers->get('Location'),
        ];
        $rowId = $this->registryRow();
        $targets[] = $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))->headers->get('Location');

        foreach ($targets as $target) {
            $this->assertStringNotContainsString('CITY=', $target);
            $this->assertStringNotContainsString('CI_DEAD_DT=', $target);
            $this->assertStringNotContainsString('CI_BIRTH_CD=', $target);
            $this->assertStringNotContainsString('CI_BIRTH_TB_CD=', $target);
            $this->assertStringNotContainsString('MOTHER_NAME', $target);
            $this->assertStringNotContainsString('STREET=', $target);
            $this->assertStringNotContainsString('HOUSE_NO=', $target);
        }

        $this->assertStringContainsString('/edit', $targets[1]);
    }

    public function test_the_guardian_status_crosses_as_a_registry_code_not_the_app_id(): void
    {
        $recordId = $this->guardian(['data_marital_status' => '1']);

        $target = $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))
            ->headers
            ->get('Location');

        $this->assertStringContainsString('CI_PERSONAL_CD=4', $target);
    }

    public function test_a_status_the_registry_form_has_no_option_for_stays_blank(): void
    {
        foreach (['0', '5', '6', null] as $status) {
            $recordId = $this->guardian(['data_marital_status' => $status]);

            $target = $this->get(route('admin.records-management.guardian-to-civil-registry', $recordId))
                ->headers
                ->get('Location');

            $this->assertStringNotContainsString('CI_PERSONAL_CD=', $target, 'status '.var_export($status, true));
        }
    }

    public function test_the_create_form_selects_the_carried_social_status(): void
    {
        $this->get('/admin/civil-registry/create?CI_PERSONAL_CD=4')
            ->assertOk()
            ->assertSee('<option value="4" selected>أرمل</option>', false);
    }

    public function test_the_edit_form_prefers_the_carried_status_over_the_recorded_one(): void
    {
        $rowId = $this->registryRow(['CI_PERSONAL_CD' => 1]);

        $this->get('/admin/civil-registry/'.$rowId.'/edit?CI_PERSONAL_CD=4')
            ->assertOk()
            ->assertSee('<option value="4"', false);

        $html = $this->get('/admin/civil-registry/'.$rowId.'/edit?CI_PERSONAL_CD=4')->getContent();
        // مفصولتان بالاسم: خيار الجنس يحمل القيمة 1 أيضًا
        $this->assertMatchesRegularExpression('/<option value="4"[^>]*selected[^>]*>\s*أرمل/u', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="1"[^>]*selected[^>]*>\s*أعزب/u', $html);
    }

    public function test_the_button_needs_a_numeric_guardian_identity(): void
    {
        $button = 'guardian-to-civil-registry';

        $this->assertStringContainsString(
            $button,
            view('admin.dashboard.records_management.partials.guardian_to_civil_registry', [
                'recordId' => 77,
                'personIdentity' => self::GUARDIAN_IDENTITY,
            ])->render()
        );

        $this->assertStringNotContainsString(
            $button,
            view('admin.dashboard.records_management.partials.guardian_to_civil_registry', [
                'recordId' => 77,
                'personIdentity' => 'غير مرقمن',
            ])->render()
        );
    }

    public function test_the_button_is_hidden_without_the_add_citizen_permission(): void
    {
        $this->actingAs($this->citizenAdmin(canAdd: false));

        $this->assertStringNotContainsString(
            'guardian-to-civil-registry',
            view('admin.dashboard.records_management.partials.guardian_to_civil_registry', [
                'recordId' => 77,
                'personIdentity' => self::GUARDIAN_IDENTITY,
            ])->render()
        );
    }

    public function test_the_show_page_offers_the_button_in_the_file_action_row(): void
    {
        $blade = (string) file_get_contents(resource_path('views/admin/dashboard/records_management/show.blade.php'));

        $this->assertStringContainsString('partials.guardian_to_civil_registry', $blade);
        $this->assertStringContainsString("'recordId' => \$data->id", $blade);
        $this->assertStringContainsString("'personIdentity' => \$data->data_id_number", $blade);
    }
}
