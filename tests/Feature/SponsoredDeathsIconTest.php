<?php

namespace Tests\Feature;

use App\Models\DeathRecord;
use App\Models\User;
use App\Services\DeathRegistryMergeService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * أيقونة «إضافة إلى قائمة الوفيات» في شاشة المكفولين: الصف نفسه يرسل هوية المكفول
 * واسمه إلى مسار الإضافة الفردية، فلا شاشة وسيطة ولا مسار جديد — والشرط أن يُرسل
 * رقم هوية أرقاماً فقط، لأن المسار يرفض غيره.
 */
class SponsoredDeathsIconTest extends TestCase
{
    private const PERMISSION = 'إضافة مواطن';

    private const BUTTON = 'add-death-sponsorship';

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/sponsored-deaths-test-'.bin2hex(random_bytes(8));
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

        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table): void {
            $table->id();
            $table->string('identity_number', 20)->nullable();
            $table->string('name', 255)->nullable();
            $table->string('status', 20)->default(DeathRecord::STATUS_DEAD);
            $table->integer('civil_matched')->default(0);
            $table->string('source_file')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();
        });

        Schema::connection('civilregistry')->create('persons', function (Blueprint $table): void {
            $table->bigIncrements('ID');
            $table->unsignedBigInteger('CI_ID_NUM')->unique();
            $table->string('CI_FIRST_ARB', 255);
            $table->string('CI_FATHER_ARB', 255);
            $table->string('CI_GRAND_FATHER_ARB', 255)->nullable();
            $table->string('CI_FAMILY_ARB', 255);
            $table->unsignedBigInteger('CI_DEAD_DT')->nullable()->default(0);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->timestamps();
        });

        (require database_path('migrations/2025_05_01_034534_create_permission_tables.php'))->up();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    public function test_the_deaths_button_is_absent_without_the_registry_permission(): void
    {
        $this->actingAs($this->user(role: 'admin', withPermission: false));

        $this->assertStringNotContainsString(self::BUTTON, $this->actionsMarkup('111222333'));
    }

    public function test_the_deaths_button_carries_the_orphan_identity_and_name(): void
    {
        $this->actingAs($this->user(role: 'admin', withPermission: true));

        $markup = $this->actionsMarkup('111222333', 'سارة محمود العتيلا');

        $this->assertStringContainsString(self::BUTTON, $markup);
        $this->assertStringContainsString('data-identity="111222333"', $markup);
        $this->assertStringContainsString('data-name="سارة محمود العتيلا"', $markup);
        $this->assertStringNotContainsString('disabled', $markup);
    }

    public function test_the_deaths_button_is_disabled_when_the_orphan_has_no_numeric_identity(): void
    {
        $this->actingAs($this->user(role: 'admin', withPermission: true));

        $markup = $this->actionsMarkup('—');

        $this->assertStringContainsString(self::BUTTON, $markup, 'الزر يبقى مرئياً ليُعرف سبب تعطيله');
        $this->assertStringContainsString('disabled', $markup);
        $this->assertStringNotContainsString('data-identity=', $markup);
    }

    public function test_the_button_payload_flags_an_existing_registry_person_as_dead(): void
    {
        $this->actingAs($this->user(role: 'admin', withPermission: true));
        $this->addPerson(111222333);

        $response = $this->postJson(route('civil-registry.deaths.store'), [
            'identity_number' => '111222333',
            'name'            => 'سارة محمود العتيلا',
            'status'          => DeathRecord::STATUS_DEAD,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame(DeathRecord::STATUS_DEAD, DB::connection('civilregistry')->table('deaths_list')
            ->where('identity_number', '111222333')->value('status'));
        $this->assertSame(DeathRegistryMergeService::MATCH_FLAGGED, (int) DB::connection('civilregistry')
            ->table('deaths_list')->where('identity_number', '111222333')->value('civil_matched'));
        $this->assertGreaterThan(0, (int) $this->person(111222333)->CI_DEAD_DT);
    }

    public function test_the_button_payload_creates_a_registry_record_when_the_orphan_has_none(): void
    {
        $this->actingAs($this->user(role: 'admin', withPermission: true));

        $this->postJson(route('civil-registry.deaths.store'), [
            'identity_number' => '445566778',
            'name'            => 'طفل/ريم زياد سالم الحمد',
            'status'          => DeathRecord::STATUS_DEAD,
        ])->assertOk()->assertJsonPath('record.civil_matched', DeathRegistryMergeService::MATCH_CREATED);

        $person = $this->person(445566778);
        $this->assertNotNull($person, 'المسار مكلّف بإنشاء السجل الغائب، لا بتعليق الصف');
        $this->assertSame('ريم', $person->CI_FIRST_ARB);
        $this->assertSame('الحمد', $person->CI_FAMILY_ARB);
        $this->assertGreaterThan(0, (int) $person->CI_DEAD_DT);
    }

    /** ما تُخرجه أيقونة الإجراءات لصفّ مكفول بعينه — نفس الملف الجزئي الذي يقرأه الجدول */
    private function actionsMarkup(string $identity, string $name = 'سارة محمود العتيلا'): string
    {
        $row = (object) ['id' => 7, 'identity_number' => $identity, 'orphan_name' => $name];

        return view('admin.dashboard.sponsorships.partials.actions', compact('row'))->render();
    }

    private function user(string $role, bool $withPermission): User
    {
        $user = User::create([
            'name' => 'مشرف الكفالات',
            'email' => 'sponsorships@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('test-only-password'),
            'role' => $role,
        ]);

        if ($withPermission) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate(self::PERMISSION, 'web'));
        }

        return $user;
    }

    private function addPerson(int $identity): void
    {
        DB::connection('civilregistry')->table('persons')->insert([
            'CI_ID_NUM' => $identity,
            'CI_FIRST_ARB' => 'سارة',
            'CI_FATHER_ARB' => 'محمود',
            'CI_GRAND_FATHER_ARB' => null,
            'CI_FAMILY_ARB' => 'العتيلا',
            'CI_DEAD_DT' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function person(int $identity): ?object
    {
        return DB::connection('civilregistry')->table('persons')->where('CI_ID_NUM', $identity)->first();
    }
}
