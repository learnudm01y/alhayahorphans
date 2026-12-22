<?php

namespace Tests\Feature;

use App\DataTables\SponsorshipsDataTable;
use App\Models\Sponsorship;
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
 * فلتر «حالة الكفالة» في شاشة المكفولين يقبل تحديد أكثر من حالة (OR بينها)،
 * ويُطبَّق في عرض الجدول وتصدير Excel وفي نطاق التغيير الجماعي للحالة.
 * القيمة المفردة كما كانت تبقى صالحة، والفراغ يعني بلا تقييد.
 */
class SponsoredStatusMultiFilterTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/sponsored-status-multi-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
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
        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->unsignedBigInteger('sponsorship_type_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->timestamps();
        });
        Schema::create('sponsorship_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('description');
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('data_id_number', 20)->nullable();
            $table->unsignedBigInteger('sponsorship_status')->nullable();
            $table->timestamps();
        });
        Schema::create('re_people', function (Blueprint $table): void {
            $table->id();
            $table->string('person_id', 20)->nullable();
            $table->unsignedBigInteger('sponsorship_status')->nullable();
            $table->timestamps();
        });
        $this->createPermissionSchema();
        $this->seedStatuses();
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

    private function seedStatuses(): void
    {
        foreach (['حالة-أ', 'حالة-ب', 'حالة-ج', 'حالة-د'] as $index => $name) {
            DB::table('sponsorship_statuses')->insert(['id' => $index + 1, 'description' => $name]);
        }
    }

    private function admin(): User
    {
        $user = User::create([
            'name' => 'مشرف الكفالات', 'email' => 'status-multi-'.uniqid().'@example.test',
            'password' => bcrypt('test-only-password'), 'role' => 'admin',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function seedRows(): void
    {
        // صفان بحالة ١، وصف بحالة ٢، وصف بحالة ٣، وصف بلا حالة
        foreach ([['أ-١', 1], ['أ-٢', 1], ['ب-١', 2], ['ج-١', 3], ['بلا-حالة', null]] as [$name, $status]) {
            DB::table('sponsorships')->insert([
                'orphan_name' => $name,
                'identity_number' => '9'.str_pad((string) random_int(1000000, 9999999), 8, '0', STR_PAD_LEFT),
                'sponsorship_status_id' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array<int, string> أسماء الصفوف المتبقية بعد فلتر حالة الكفالة */
    private function namesAfterStatusFilter($param): array
    {
        if ($param === null) {
            request()->offsetUnset('sponsorship_status_id');
        } else {
            request()->merge(['sponsorship_status_id' => $param]);
        }

        $query = Sponsorship::query()->select('sponsorships.*');
        SponsorshipsDataTable::applyRequestFilters($query);

        return $query->orderBy('id')->pluck('orphan_name')->all();
    }

    public function test_two_selected_statuses_keep_both_groups_and_hide_the_others(): void
    {
        $this->seedRows();

        $this->assertSame(['أ-١', 'أ-٢', 'ب-١'], $this->namesAfterStatusFilter([1, 2]));
    }

    public function test_a_single_status_still_works_exactly_as_before(): void
    {
        $this->seedRows();

        $this->assertSame(['ج-١'], $this->namesAfterStatusFilter('3'));
        $this->assertSame(['أ-١', 'أ-٢'], $this->namesAfterStatusFilter('1'));
    }

    public function test_an_empty_selection_leaves_every_row_visible(): void
    {
        $this->seedRows();
        $all = ['أ-١', 'أ-٢', 'ب-١', 'ج-١', 'بلا-حالة'];

        $this->assertSame($all, $this->namesAfterStatusFilter([]));
        $this->assertSame($all, $this->namesAfterStatusFilter(''));
        $this->assertSame($all, $this->namesAfterStatusFilter(null));
    }

    public function test_non_numeric_entries_are_ignored_without_opening_the_filter(): void
    {
        $this->seedRows();

        $this->assertSame(['ب-١'], $this->namesAfterStatusFilter(['x', '', '2']));
        $this->assertSame($this->namesAfterStatusFilter(null), $this->namesAfterStatusFilter(['x']));
    }

    public function test_the_bulk_status_change_scope_follows_the_selected_statuses(): void
    {
        $this->seedRows();

        $response = $this->actingAs($this->admin())->postJson(route('admin.sponsorships.bulkUpdateStatusFiltered'), [
            'sponsorship_status_id' => [1, 2],
            'new_status_id' => 4,
            'preview' => 1,
        ])->assertOk()->json();

        $this->assertSame(3, $response['total'], 'المعاينة تحسب صفوف الحالتين المختارتين فقط');
        $this->assertSame(3, $response['to_update']);
        $this->assertSame(0, $response['unchanged']);
        $statusChip = collect($response['filters'])->firstWhere('label', 'الحالة');
        $this->assertSame('حالة-أ، حالة-ب', $statusChip['value'] ?? null, 'ملخص الفلاتر يذكر كل الأسماء المختارة');
        $this->assertSame(0, DB::table('sponsorships')->where('sponsorship_status_id', 4)->count(), 'المعاينة لا تكتب');

        $this->actingAs($this->admin())->postJson(route('admin.sponsorships.bulkUpdateStatusFiltered'), [
            'sponsorship_status_id' => [1, 2],
            'new_status_id' => 4,
        ])->assertOk();

        $this->assertSame(['أ-١', 'أ-٢', 'ب-١'], $this->namesAfterStatusFilter(4));
        $this->assertSame('ج-١', DB::table('sponsorships')->where('orphan_name', 'ج-١')->value('sponsorship_status_id') === 3 ? 'ج-١' : 'غير كما كانت');
        $this->assertNull(DB::table('sponsorships')->where('orphan_name', 'بلا-حالة')->value('sponsorship_status_id'));
    }

    public function test_export_uses_the_same_multi_status_filter(): void
    {
        $source = (string) file_get_contents(app_path('Http/Controllers/Admin/SponsorshipController.php'));
        $this->assertStringContainsString('SponsorshipsDataTable::statusFilterIds(', $source,
            'تصدير Excel يجب أن يستهلك نفس مصفوفة الحالات من الملف المشترك');
        $this->assertStringContainsString("whereIn('sponsorship_status_id', \$statusIds)", $source);
    }
}
