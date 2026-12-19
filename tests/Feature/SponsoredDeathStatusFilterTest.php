<?php

namespace Tests\Feature;

use App\DataTables\SponsorshipsDataTable;
use App\Models\Sponsorship;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * فرز جدول «المكفولين» بحالة المكفول نفسه: الوفاة تُقرأ من رقم هوية المكفول فقط،
 * من اتحاد المصادر الثلاثة المعتمدة (dead_people، additional_deceased، deaths_list).
 */
class SponsoredDeathStatusFilterTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/sponsored-death-filter-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'array',
                'session.driver' => 'array',
                'logging.default' => 'null',
                'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        DeceasedIdentityIndex::invalidate();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if (isset($this->isolatedStorage)) {
                (new Filesystem)->deleteDirectory($this->isolatedStorage);
            }
        }
    }

    private function createSchema(): void
    {
        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->string('guardian_name')->nullable();
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->unsignedBigInteger('sponsorship_type_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->timestamps();
        });

        Schema::create('dead_people', function (Blueprint $table): void {
            $table->string('re_file_id')->primary();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
            $table->timestamps();
        });

        Schema::create('additional_deceased', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('person_id')->nullable();
            $table->string('person_name')->nullable();
            $table->timestamps();
        });

        // قائمة الوفيات على اتصال السجل المدني، وهو قاعدة منفصلة عن قاعدة التطبيق
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('identity_number')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
            $table->integer('civil_matched')->default(0);
            $table->string('source_file')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();
        });
    }

    private function child(string $name, ?string $identity): void
    {
        DB::table('sponsorships')->insert([
            'orphan_name' => $name,
            'identity_number' => $identity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<int, string> أسماء الصفوف المتبقية بعد الفلتر */
    private function namesAfterFilter(?string $deathStatus): array
    {
        if ($deathStatus === null) {
            request()->offsetUnset('death_status');
        } else {
            request()->merge(['death_status' => $deathStatus]);
        }

        $query = Sponsorship::query()->select('sponsorships.*');
        SponsorshipsDataTable::applyDeathStatusFilter($query);

        return $query->orderBy('id')->pluck('orphan_name')->all();
    }

    private function seedPopulation(): void
    {
        $this->child('سراج-من-الأب', '200000001');
        $this->child('كريم-حي', '200000002');
        $this->child('لينا-من-قائمة-الوفاة', '200000003');
        $this->child('ياسر-متوفى-إضافي', '200000004');
        $this->child('هالة-بلا-هوية', null);

        DB::table('dead_people')->insert(['re_file_id' => '9001', 'father_id' => '200000001', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert([
            'identity_number' => '200000003',
            'name' => 'لينا',
            'status' => 'متوفى',
        ]);
        DB::table('additional_deceased')->insert(['person_id' => '200000004', 'person_name' => 'ياسر']);
    }

    public function test_deceased_filter_keeps_children_found_in_dead_people(): void
    {
        $this->seedPopulation();

        $this->assertSame(
            ['سراج-من-الأب', 'لينا-من-قائمة-الوفاة', 'ياسر-متوفى-إضافي'],
            $this->namesAfterFilter('deceased')
        );
    }

    public function test_deceased_filter_reads_the_civil_registry_list_and_the_additional_deaths(): void
    {
        $this->seedPopulation();
        // حيّ مذكور في قائمة الوفيات بحالة «حي» لا يدخل فلتر المتوفين
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '200000002', 'status' => 'حي']);

        $names = $this->namesAfterFilter('deceased');

        $this->assertNotContains('كريم-حي', $names);
        $this->assertContains('لينا-من-قائمة-الوفاة', $names);
        $this->assertContains('ياسر-متوفى-إضافي', $names);
    }

    public function test_alive_filter_hides_deceased_children_and_keeps_rows_without_identity(): void
    {
        $this->seedPopulation();

        $this->assertSame(
            ['كريم-حي', 'هالة-بلا-هوية'],
            $this->namesAfterFilter('alive')
        );
    }

    public function test_deceased_filter_matches_identities_written_in_arabic_digits(): void
    {
        $this->child('رامي-بأرقام-عربية', '٤٣٣٧٨٢٨٣٦');
        DB::table('dead_people')->insert(['re_file_id' => '9002', 'father_id' => null, 'mother_id' => '433782836']);

        $this->assertSame(['رامي-بأرقام-عربية'], $this->namesAfterFilter('deceased'));
    }

    public function test_empty_or_unknown_death_status_leaves_the_query_untouched(): void
    {
        $this->seedPopulation();
        $all = ['سراج-من-الأب', 'كريم-حي', 'لينا-من-قائمة-الوفاة', 'ياسر-متوفى-إضافي', 'هالة-بلا-هوية'];

        $this->assertSame($all, $this->namesAfterFilter(''));
        $this->assertSame($all, $this->namesAfterFilter('bogus'));
        $this->assertSame($all, $this->namesAfterFilter(null));
    }

    public function test_deceased_filter_returns_nothing_when_no_child_is_deceased(): void
    {
        $this->child('ناج-حي', '200000009');

        $this->assertSame([], $this->namesAfterFilter('deceased'));
        $this->assertSame(['ناج-حي'], $this->namesAfterFilter('alive'));
    }
}
