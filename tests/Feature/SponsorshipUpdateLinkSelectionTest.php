<?php

namespace Tests\Feature;

use App\Http\Controllers\Users\ShowGeneralRegisrationController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * رابط /s/{identity}-{file} لا يحمل معرّف الكفالة، وقد يطابق أكثر من صفّ عندما
 * يُسجَّل اليتيم لدى أكثر من جمعية بنفس رقم الملف الداخلي.
 */
class SponsorshipUpdateLinkSelectionTest extends TestCase
{
    private ShowGeneralRegisrationController $controller;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $isolatedStorage = sys_get_temp_dir().'/link-selection-test-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($isolatedStorage.'/'.$directory, 0755, true);
        }
        $app->useStoragePath($isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($isolatedStorage): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array', 'logging.default' => 'null',
                'queue.default' => 'sync', 'services.rclone.enabled' => false,
                'filesystems.disks.public.root' => $isolatedStorage.'/app/public',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = app(ShowGeneralRegisrationController::class);

        Schema::create('sponsorship_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('description');
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number')->nullable();
        });
        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->string('internal_file_number')->nullable();
            $table->string('relation_id_number')->nullable();
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->text('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        foreach ([1 => 'جديد', 2 => 'تدقيق', 4 => 'ارسل للصرف'] as $id => $description) {
            DB::table('sponsorship_statuses')->insert(['id' => $id, 'description' => $description]);
        }
        DB::table('users')->insert(['id' => 7, 'name' => 'تامر', 'email' => '800800633', 'role' => 'user']);
    }

    private function seedSponsorship(int $id, int $statusId, ?string $updatedAt = null): void
    {
        DB::table('sponsorships')->insert([
            'id' => $id,
            'sponsor_id' => 9,
            'internal_file_number' => '020479',
            'relation_id_number' => '020479',
            'identity_number' => '800800633',
            'orphan_name' => 'تامر سعيد اسماعيل الخطيب',
            'sponsorship_status_id' => $statusId,
            'created_at' => $updatedAt ?? '2026-01-29 12:06:58',
            'updated_at' => $updatedAt ?? '2026-01-29 12:06:58',
        ]);
    }

    private function activeSponsorshipIdFromLink(): int
    {
        $this->get('/s/800800633-020479')->assertRedirect(route('user.generalRegistration.index'));

        return (int) session('active_sponsorship_id');
    }

    public function test_auto_login_prefers_the_open_sponsorship_over_an_older_closed_duplicate(): void
    {
        $this->seedSponsorship(986, 4);
        $this->seedSponsorship(1720, 1, '2026-04-16 10:39:12');

        $this->assertSame(1720, $this->activeSponsorshipIdFromLink());
    }

    public function test_auto_login_falls_back_to_the_newest_sponsorship_when_every_duplicate_is_closed(): void
    {
        $this->seedSponsorship(986, 4);
        $this->seedSponsorship(1720, 2, '2026-04-16 10:39:12');

        $this->assertSame(1720, $this->activeSponsorshipIdFromLink());
    }

    public function test_closed_file_message_names_the_real_status_of_a_file_never_updated(): void
    {
        $this->seedSponsorship(986, 4);
        $sponsorship = \App\Models\Sponsorship::find(986);

        $message = $this->invokeClosedFileMessage($sponsorship);

        $this->assertStringContainsString('ارسل للصرف', $message);
        $this->assertStringNotContainsString('تم تحديث البيانات مسبقاً', $message);
    }

    public function test_closed_file_message_keeps_the_previous_update_wording_for_audited_files(): void
    {
        $this->seedSponsorship(1720, 2);
        $sponsorship = \App\Models\Sponsorship::find(1720);

        $this->assertStringContainsString('تم تحديث البيانات مسبقاً وإغلاق الملف', $this->invokeClosedFileMessage($sponsorship));
    }

    public function test_fallback_lookup_offers_the_open_sponsorship_first(): void
    {
        $this->seedSponsorship(986, 4);
        $this->seedSponsorship(1720, 1, '2026-04-16 10:39:12');

        $method = new ReflectionMethod($this->controller, 'preferUpdatableSponsorship');
        $method->setAccessible(true);
        $query = $method->invoke($this->controller, \App\Models\Sponsorship::query());

        $this->assertSame([1720, 986], $query->pluck('id')->all());
    }

    public function test_stale_session_pinned_to_a_closed_duplicate_is_repointed_to_the_open_one(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->seedSponsorship(986, 4);
        $this->seedSponsorship(1720, 1, '2026-04-16 10:39:12');
        session(['active_sponsorship_id' => 986]);

        $repaired = $this->invokeRepinner(\App\Models\Sponsorship::find(986));

        $this->assertSame(1720, (int) $repaired->id);
        $this->assertSame(1720, (int) session('active_sponsorship_id'));
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message): bool => $message === 'SPONSORSHIP_REPIN');
    }

    public function test_a_genuinely_closed_file_stays_blocked_when_it_has_no_open_sibling(): void
    {
        $this->seedSponsorship(986, 4);
        session(['active_sponsorship_id' => 986]);

        $result = $this->invokeRepinner(\App\Models\Sponsorship::find(986));

        $this->assertSame(986, (int) $result->id);
        $this->assertSame(986, (int) session('active_sponsorship_id'));
    }

    public function test_repinner_leaves_an_already_open_sponsorship_untouched(): void
    {
        $this->seedSponsorship(1720, 1, '2026-04-16 10:39:12');
        session(['active_sponsorship_id' => 1720]);

        $this->assertSame(1720, (int) $this->invokeRepinner(\App\Models\Sponsorship::find(1720))->id);
    }

    private function invokeRepinner(\App\Models\Sponsorship $sponsorship): \App\Models\Sponsorship
    {
        $method = new ReflectionMethod($this->controller, 'repinStaleSessionSponsorship');
        $method->setAccessible(true);

        return $method->invoke($this->controller, $sponsorship);
    }

    private function invokeClosedFileMessage(\App\Models\Sponsorship $sponsorship): string
    {
        $method = new ReflectionMethod($this->controller, 'closedSponsorshipMessage');
        $method->setAccessible(true);

        return (string) $method->invoke($this->controller, $sponsorship);
    }
}
