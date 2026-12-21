<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * حقل «رقم هوية المكفول» في نموذج إضافة كفالة يجلب بيانات الشخص تلقائياً:
 * بيانات تطبيقنا أولاً (re_people ثم data)، والسجل المدني يملأ الفراغ فقط.
 * لا يُستنتج شيء غير موثق: لا نوع شخص، لا مدينة، لا اسم أم.
 */
class SponsoredIdentityPrefillTest extends TestCase
{
    private const ORPHAN_IDENTITY = '900000002';

    private const GUARDIAN_IDENTITY = '900000001';

    private const FILE_NUMBER = '014885';

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/sponsored-prefill-'.bin2hex(random_bytes(8));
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
            $table->string('data_phone_number', 20)->nullable();
            $table->string('data_alt_phone_number', 20)->nullable();
            $table->timestamps();
        });
        Schema::create('re_people', function (Blueprint $table): void {
            $table->id();
            $table->string('registration_id', 20)->nullable();
            $table->string('person_id', 20)->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('person_birth_date')->nullable();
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
            $table->date('CI_BIRTH_DT')->nullable();
        });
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
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function adminWith(array $permissions): User
    {
        $user = User::create([
            'name' => 'مشرف الكفالات', 'email' => 'sponsor-'.uniqid().'@example.test',
            'password' => bcrypt('test-only-password'), 'role' => 'admin',
        ]);
        foreach ($permissions as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        $user->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function profile(string $identity, ?User $user = null): array
    {
        $user ??= $this->adminWith(['عرض قسم إدارة التسجيلات']);

        return $this->actingAs($user)->get(route('api.sponsorships.person-profile', ['identity_number' => $identity]))
            ->assertOk()->json();
    }

    private function guardianFile(array $overrides = []): void
    {
        DB::table('data')->insert(array_merge([
            'file_id_number' => self::FILE_NUMBER,
            'data_id_number' => self::GUARDIAN_IDENTITY,
            'data_first_name' => 'زيدون',
            'data_father_name' => 'كامل',
            'data_grand_father_name' => 'سعيد',
            'data_family_name' => 'العزاوي',
            'data_birth_date' => '1975-04-02',
            'data_phone_number' => '0599000111',
            'data_alt_phone_number' => '0599000222',
        ], $overrides));
    }

    private function orphanInPeople(array $overrides = []): void
    {
        DB::table('re_people')->insert(array_merge([
            'registration_id' => self::FILE_NUMBER,
            'person_id' => self::ORPHAN_IDENTITY,
            'first_name' => 'ياسر',
            'second_name' => 'زيدون',
            'third_name' => 'سعيد',
            'last_name' => 'العزاوي',
            'person_birth_date' => '2011-06-15',
        ], $overrides));
    }

    private function registryRow(string $identity, array $overrides = []): void
    {
        DB::connection('civilregistry')->table('persons')->insert(array_merge([
            'CI_ID_NUM' => $identity,
            'CI_FIRST_ARB' => 'مسجل',
            'CI_FATHER_ARB' => 'مسجل',
            'CI_GRAND_FATHER_ARB' => 'مسجل',
            'CI_FAMILY_ARB' => 'مسجل',
            'CI_BIRTH_DT' => '2000-01-01',
        ], $overrides), 'ID');
    }

    public function test_an_orphan_in_re_people_also_bring_his_file_breadwinner_block(): void
    {
        $this->orphanInPeople();
        $this->guardianFile();

        $payload = $this->profile(self::ORPHAN_IDENTITY);

        $this->assertTrue($payload['success']);
        $this->assertSame([
            'first_name' => 'ياسر', 'father_name' => 'زيدون', 'grandfather_name' => 'سعيد',
            'family_name' => 'العزاوي', 'birth_date' => '2011-06-15', 'source' => 're_people',
        ], $payload['sponsored']);
        $this->assertSame([
            'identity_number' => self::GUARDIAN_IDENTITY, 'first_name' => 'زيدون', 'father_name' => 'كامل',
            'grandfather_name' => 'سعيد', 'family_name' => 'العزاوي', 'birth_date' => '1975-04-02',
            'phone' => '0599000111', 'alt_phone' => '0599000222', 'source' => 'data_file',
        ], $payload['guardian']);
    }

    public function test_app_values_win_and_the_civil_registry_fills_only_the_gaps(): void
    {
        $this->orphanInPeople(['third_name' => null, 'person_birth_date' => null]);
        $this->guardianFile();
        $this->registryRow(self::ORPHAN_IDENTITY, [
            'CI_FIRST_ARB' => 'من السجل',
            'CI_GRAND_FATHER_ARB' => 'سعيد',
            'CI_BIRTH_DT' => '2011-06-15',
        ]);

        $sponsored = $this->profile(self::ORPHAN_IDENTITY)['sponsored'];

        $this->assertSame('ياسر', $sponsored['first_name'], 'قيمة التطبيق يجب أن تتقدم على السجل المدني');
        $this->assertSame('سعيد', $sponsored['grandfather_name'], 'الحقل الفارغ يُملأ من السجل المدني');
        $this->assertSame('2011-06-15', $sponsored['birth_date']);
        $this->assertSame('re_people+civil_registry', $sponsored['source']);
    }

    public function test_arabic_indic_digits_are_matched_to_the_same_person(): void
    {
        $this->orphanInPeople();
        $this->guardianFile();

        $this->assertSame($this->profile(self::ORPHAN_IDENTITY), $this->profile('٩٠٠٠٠٠٠٠٢'));
    }

    public function test_a_file_head_fills_both_blocks_from_his_own_data_row(): void
    {
        $this->guardianFile();

        $payload = $this->profile(self::GUARDIAN_IDENTITY);

        $this->assertSame('زيدون', $payload['sponsored']['first_name']);
        $this->assertSame('data', $payload['sponsored']['source']);
        $this->assertSame([
            'identity_number' => self::GUARDIAN_IDENTITY, 'first_name' => 'زيدون', 'father_name' => 'كامل',
            'grandfather_name' => 'سعيد', 'family_name' => 'العزاوي', 'birth_date' => '1975-04-02',
            'phone' => '0599000111', 'alt_phone' => '0599000222', 'source' => 'data_head',
        ], $payload['guardian']);
    }

    public function test_a_phone_stored_without_its_leading_zero_comes_back_complete(): void
    {
        $this->orphanInPeople();
        $this->guardianFile(['data_phone_number' => '599000111', 'data_alt_phone_number' => '0599112233']);

        $guardian = $this->profile(self::ORPHAN_IDENTITY)['guardian'];

        $this->assertSame('0599000111', $guardian['phone']);
        $this->assertSame('0599112233', $guardian['alt_phone']);
    }

    public function test_an_unknown_identity_and_a_short_one_both_return_no_data(): void
    {
        $this->assertNull($this->profile('999999999')['sponsored']);
        $this->assertSame('not_found', $this->profile('999999999')['reason']);

        $short = $this->profile('90000002');
        $this->assertNull($short['sponsored']);
        $this->assertSame('invalid_identity', $short['reason']);
    }

    public function test_a_person_known_only_to_the_civil_registry_still_fills_the_sponsored_block(): void
    {
        $this->registryRow(self::ORPHAN_IDENTITY, ['CI_BIRTH_DT' => '2009-09-09']);

        $payload = $this->profile(self::ORPHAN_IDENTITY);

        $this->assertSame([
            'first_name' => 'مسجل', 'father_name' => 'مسجل', 'grandfather_name' => 'مسجل',
            'family_name' => 'مسجل', 'birth_date' => '2009-09-09', 'source' => 'civil_registry',
        ], $payload['sponsored']);
        $this->assertNull($payload['guardian'], 'لا يُخترع المعيل من السجل المدني');
    }

    public function test_a_staff_member_without_the_registration_permission_is_rejected(): void
    {
        $this->actingAs($this->adminWith([]))
            ->get(route('api.sponsorships.person-profile', ['identity_number' => self::ORPHAN_IDENTITY]))
            ->assertForbidden();
    }

    /** ترجمة Blade وحدها لا تكفي: هذا الاختبار يربط الوصلة باسم المسار الحقيقي. */
    public function test_the_sponsored_page_compiles_and_still_wires_the_prefill_endpoint(): void
    {
        $compiled = Blade::compileString((string) file_get_contents(
            resource_path('views/admin/dashboard/sponsorships/sponsored.blade.php')
        ));
        $file = $this->isolatedStorage.'/compiled-sponsored.php';
        file_put_contents($file, $compiled);
        $output = [];
        exec('php -l '.escapeshellarg($file).' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, 'Blade ترجم إلى PHP غير صالح: '.implode("\n", $output));

        $this->assertSame('/admin/api/sponsorships/person-profile', parse_url(route('api.sponsorships.person-profile'), PHP_URL_PATH));
        $needles = [
            '// ===== بداية جلب بيانات المكفول بالهوية =====',
            '// ===== نهاية جلب بيانات المكفول بالهوية =====',
            'const sponsoredProfileRoute =',
            'sponsoredProfileTargets',
            'sponsoredIdentityDigits',
            'loadSponsoredProfile',
            'api.sponsorships.person-profile',
        ];
        foreach ($needles as $needle) {
            $this->assertStringContainsString($needle, $compiled, 'وصلة الجلب اختفت من الصفحة: '.$needle);
        }
    }
}
