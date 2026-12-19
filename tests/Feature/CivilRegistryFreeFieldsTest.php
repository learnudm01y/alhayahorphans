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
use Tests\TestCase;

/**
 * حقول اسم الأم ودولة الميلاد ومنطقة الميلاد والمدينة والشارع ورقم المنزل: تُترك فارغة في نموذج
 * السجل المدني، بلا إلزام ولا تعبئة تلقائية. الفارغ يُخزَّن null لا سلسلة فارغة، لأن العمود عددي.
 */
class CivilRegistryFreeFieldsTest extends TestCase
{
    private const FREE_FIELDS = ['MOTHER_NAME1', 'CI_BIRTH_CD', 'CI_BIRTH_TB_CD', 'CITY', 'STREET', 'HOUSE_NO'];

    private const CODE_SELECTS = ['CI_BIRTH_CD', 'CI_BIRTH_TB_CD', 'CITY'];

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/registry-free-fields-'.bin2hex(random_bytes(8));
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
        $this->createPermissionSchema();
        Schema::connection('civilregistry')->create('persons', function (Blueprint $table): void {
            $table->id('ID');
            $table->unsignedBigInteger('CI_ID_NUM')->nullable();
            $table->string('CI_FIRST_ARB')->nullable();
            $table->string('CI_FATHER_ARB')->nullable();
            $table->string('CI_GRAND_FATHER_ARB')->nullable();
            $table->string('CI_FAMILY_ARB')->nullable();
            $table->string('MOTHER_NAME1')->nullable();
            $table->string('STREET')->nullable();
            $table->string('HOUSE_NO')->nullable();
            $table->date('CI_BIRTH_DT')->nullable();
            $table->integer('CI_SEX_CD')->nullable();
            $table->integer('CI_PERSONAL_CD')->nullable();
            $table->integer('CI_BIRTH_CD')->nullable();
            $table->integer('CI_BIRTH_TB_CD')->nullable();
            $table->integer('CITY')->nullable();
            $table->integer('CI_DEAD_DT')->nullable();
            $table->timestamps();
        });

        $admin = User::create([
            'name' => 'مشرف السجل المدني',
            'email' => 'registry-'.uniqid().'@example.test',
            'password' => bcrypt('test-only-password'),
            'role' => 'admin',
        ]);
        $admin->givePermissionTo('إضافة مواطن');
        $this->actingAs($admin);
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
            'name' => 'إضافة مواطن',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    /** العنصر الذي يحمل الاسم: وسم input واحد، أو select مع خياراته. */
    private function fieldMarkup(string $html, string $field): string
    {
        if (preg_match('/<input[^>]*name="'.preg_quote($field, '/').'"[^>]*>/', $html, $match) === 1) {
            return $match[0];
        }

        $start = strpos($html, '<select name="'.$field.'"');
        $this->assertNotFalse($start, 'الحقل '.$field.' ليس input ولا select');
        $end = strpos($html, '</select>', $start);

        return substr($html, $start, $end - $start);
    }

    /** @return string وسم الخيار الأول داخل القائمة */
    private function firstOption(string $selectMarkup): string
    {
        return preg_match('/<option\b[^>]*>.*?<\/option>/us', $selectMarkup, $match) === 1 ? $match[0] : '';
    }

    /** @return string وسم الخيار الحامل للقيمة المطلوبة، أو سلسلة فارغة إن غاب */
    private function option(string $selectMarkup, string $value): string
    {
        $pattern = '/<option\b[^>]*value="'.preg_quote($value, '/').'"[^>]*>.*?<\/option>/us';

        return preg_match($pattern, $selectMarkup, $match) === 1 ? $match[0] : '';
    }

    private function createForm(): string
    {
        return $this->get('/admin/civil-registry/create')->assertOk()->getContent();
    }

    private function editForm(array $personOverrides = []): string
    {
        $rowId = DB::connection('civilregistry')->table('persons')->insertGetId(array_merge([
            'CI_ID_NUM' => 900000001,
            'CI_FIRST_ARB' => 'زيدون',
            'CI_FATHER_ARB' => 'كامل',
            'CI_FAMILY_ARB' => 'العزاوي',
            'CI_SEX_CD' => 1,
        ], $personOverrides), 'ID');

        return $this->get('/admin/civil-registry/'.$rowId.'/edit')->assertOk()->getContent();
    }

    /** @return array<string, mixed> صف persons بعد الحفظ */
    private function store(array $overrides = []): array
    {
        $this->post(route('civil-registry.store'), array_merge([
            'CI_ID_NUM' => '900000002',
            'CI_FIRST_ARB' => 'زيدون',
            'CI_FATHER_ARB' => 'كامل',
            'CI_GRAND_FATHER_ARB' => 'سعيد',
            'CI_FAMILY_ARB' => 'العزاوي',
            'CI_SEX_CD' => '1',
        ], $overrides))->assertRedirect(route('civil-registry.index'));

        $row = DB::connection('civilregistry')->table('persons')->where('CI_ID_NUM', 900000002)->first();
        $this->assertNotNull($row, 'لم يُحفظ المواطن');

        return (array) $row;
    }

    public function test_none_of_the_six_fields_is_marked_required_on_the_create_form(): void
    {
        $html = $this->createForm();

        foreach (self::FREE_FIELDS as $field) {
            $this->assertStringNotContainsString(
                'required',
                $this->fieldMarkup($html, $field),
                $field.' ما زال إلزاميًا في نموذج الإضافة'
            );
        }
    }

    public function test_the_three_code_selects_start_on_an_empty_choice_in_the_create_form(): void
    {
        $html = $this->createForm();

        foreach (self::CODE_SELECTS as $field) {
            $first = $this->firstOption($this->fieldMarkup($html, $field));
            $this->assertStringContainsString('value=""', $first, $field.' يبدأ بخيار محدد بدل أن يكون فارغًا');
            $this->assertMatchesRegularExpression('/\bselected\b/u', $first, $field.' خياره الفارغ غير معتمد');
        }
    }

    public function test_the_mother_name_field_renders_empty_in_the_create_form(): void
    {
        $this->assertMatchesRegularExpression('/name="MOTHER_NAME1"[^>]*value=""/', $this->createForm());
    }

    public function test_a_citizen_is_created_when_the_six_fields_are_left_out(): void
    {
        $row = $this->store();

        $this->assertNull($row['CITY']);
        $this->assertNull($row['CI_PERSONAL_CD']);
        $this->assertTrue($row['MOTHER_NAME1'] === null || $row['MOTHER_NAME1'] === '');
        $this->assertTrue($row['STREET'] === null || $row['STREET'] === '');
        $this->assertTrue($row['HOUSE_NO'] === null || $row['HOUSE_NO'] === '');
    }

    public function test_an_empty_city_submitted_from_the_form_stores_null(): void
    {
        $row = $this->store([
            'CITY' => '',
            'CI_PERSONAL_CD' => '',
            'MOTHER_NAME1' => '',
            'STREET' => '',
            'HOUSE_NO' => '',
            'CI_BIRTH_CD' => '',
            'CI_BIRTH_TB_CD' => '',
        ]);

        $this->assertNull($row['CITY'], 'الفارغ حُوّل إلى 0 أو سلسلة فارغة');
        $this->assertNull($row['CI_PERSONAL_CD']);
    }

    public function test_the_edit_form_leaves_an_unrecorded_city_unselected(): void
    {
        $markup = $this->fieldMarkup($this->editForm(), 'CITY');

        $this->assertStringContainsString('selected', $this->option($markup, ''), 'الفارغ غير معتمد في نموذج التعديل');
        $this->assertStringNotContainsString('selected', $this->option($markup, '1'), 'المدينة الفارغة التهمت رمز بغداد');
    }

    public function test_the_edit_form_still_shows_a_recorded_city(): void
    {
        $markup = $this->fieldMarkup($this->editForm(['CITY' => 5]), 'CITY');

        $this->assertStringContainsString('selected', $this->option($markup, '5'));
        $this->assertStringNotContainsString('selected', $this->option($markup, ''));
    }

    public function test_the_edit_form_never_marks_the_six_fields_required(): void
    {
        $html = $this->editForm();

        foreach (self::FREE_FIELDS as $field) {
            $this->assertStringNotContainsString('required', $this->fieldMarkup($html, $field), $field.' إلزامي في نموذج التعديل');
        }
    }
}
