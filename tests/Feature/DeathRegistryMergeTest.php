<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DeathsController;
use App\Models\DeathRecord;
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
 * الدمج كان يوسم الموجود فقط، فمن لا سجل له في السجل المدني يبقى معلّقاً للأبد:
 * 2,109 صفاً على الإنتاج يتجاوز حدّ السلامة (500) فلا يُقبل دمج جديد أبداً.
 * الآن يُنشَأ للسجل الغائب شخص بالهوية والاسم المقسّم وعلامة الوفاة.
 */
class DeathRegistryMergeTest extends TestCase
{
    private string $isolatedStorage;

    private DeathRegistryMergeService $service;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/deaths-merge-test-'.bin2hex(random_bytes(8));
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

        // deaths_list و persons كلاهما على اتصال السجل المدني، كما في الإنتاج
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table): void {
            $table->id();
            $table->string('identity_number', 20)->nullable();
            $table->string('name', 255)->nullable();
            $table->string('status', 20)->default(DeathRecord::STATUS_DEAD);
            $table->boolean('civil_matched')->default(false);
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
            $table->date('CI_BIRTH_DT')->nullable();
            $table->integer('CI_SEX_CD')->nullable();
            $table->unsignedBigInteger('CI_DEAD_DT')->nullable()->default(0);
            $table->timestamps();
        });

        $this->service = app(DeathRegistryMergeService::class);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function addDeath(string $identity, string $name, ?string $status = null): int
    {
        return (int) DB::connection('civilregistry')->table('deaths_list')->insertGetId([
            'identity_number' => $identity,
            'name' => $name,
            'status' => $status ?? DeathRecord::STATUS_DEAD,
            'civil_matched' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addPerson(int $identity, int $dead = 0): void
    {
        DB::connection('civilregistry')->table('persons')->insert([
            'CI_ID_NUM' => $identity,
            'CI_FIRST_ARB' => 'سالم',
            'CI_FATHER_ARB' => 'ناصر',
            'CI_GRAND_FATHER_ARB' => null,
            'CI_FAMILY_ARB' => 'العزاوي',
            'CI_DEAD_DT' => $dead,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function person(int $identity): ?object
    {
        return DB::connection('civilregistry')->table('persons')->where('CI_ID_NUM', $identity)->first();
    }

    private function stateOf(int $deathId): int
    {
        return (int) DB::connection('civilregistry')->table('deaths_list')->where('id', $deathId)->value('civil_matched');
    }

    /* ===================== تقسيم الاسم ===================== */

    public function test_it_splits_names_of_every_length_into_the_registry_slots(): void
    {
        $this->assertSame([
            'CI_FIRST_ARB' => 'علي', 'CI_FATHER_ARB' => DeathRegistryMergeService::UNKNOWN_PART,
            'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => DeathRegistryMergeService::UNKNOWN_PART,
        ], DeathRegistryMergeService::splitFullName('علي'));

        $this->assertSame([
            'CI_FIRST_ARB' => 'علي', 'CI_FATHER_ARB' => 'حسن',
            'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => DeathRegistryMergeService::UNKNOWN_PART,
        ], DeathRegistryMergeService::splitFullName('علي حسن'));

        $this->assertSame([
            'CI_FIRST_ARB' => 'علي', 'CI_FATHER_ARB' => 'حسن',
            'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => 'الكعبي',
        ], DeathRegistryMergeService::splitFullName('علي حسن الكعبي'));

        $this->assertSame([
            'CI_FIRST_ARB' => 'علي', 'CI_FATHER_ARB' => 'حسن',
            'CI_GRAND_FATHER_ARB' => 'محمد', 'CI_FAMILY_ARB' => 'الكعبي',
        ], DeathRegistryMergeService::splitFullName('علي حسن محمد الكعبي'));

        $this->assertSame('الكعبي الجبوري الساكن',
            DeathRegistryMergeService::splitFullName('علي حسن محمد الكعبي الجبوري الساكن')['CI_FAMILY_ARB']);

        $this->assertSame([
            'CI_FIRST_ARB' => DeathRegistryMergeService::UNKNOWN_PART, 'CI_FATHER_ARB' => DeathRegistryMergeService::UNKNOWN_PART,
            'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => DeathRegistryMergeService::UNKNOWN_PART,
        ], DeathRegistryMergeService::splitFullName('   '));
    }

    public function test_it_keeps_compound_names_like_abdullah_in_one_slot(): void
    {
        $parts = DeathRegistryMergeService::splitFullName('عبد الله عبد الرحمن الجبوري');

        $this->assertSame('عبد الله', $parts['CI_FIRST_ARB']);
        $this->assertSame('عبد الرحمن', $parts['CI_FATHER_ARB']);
        $this->assertSame('الجبوري', $parts['CI_FAMILY_ARB']);
        $this->assertNull($parts['CI_GRAND_FATHER_ARB']);

        // الهمزة الزائدة والناقصة أداةٌ واحدة: «ابو» مثل «أبو»
        $this->assertSame('ابو حطب', DeathRegistryMergeService::splitFullName('ساجدة محمد عمر ابو حطب')['CI_FAMILY_ARB']);
        $this->assertSame('أبو بكر', DeathRegistryMergeService::splitFullName('خالد أبو بكر النعيمي')['CI_FATHER_ARB']);
        $this->assertSame('عز الدين', DeathRegistryMergeService::splitFullName('عز الدين صهيب الحداد')['CI_FIRST_ARB']);
    }

    public function test_it_joins_fragments_split_by_source_file_typography(): void
    {
        // من أسماء الإنتاج فعلاً: حرف مفصول وسط الكلمة و«ال» منفصلة عن ما بعدها
        $parts = DeathRegistryMergeService::splitFullName('ساميه ا ررسف عبد اللطيف ال يقاوي');
        $this->assertSame('ساميه', $parts['CI_FIRST_ARB']);
        $this->assertSame('اررسف', $parts['CI_FATHER_ARB'], 'الحرف المفصول بقي خانة مستقلة');
        $this->assertSame('عبد اللطيف', $parts['CI_GRAND_FATHER_ARB']);
        $this->assertSame('اليقاوي', $parts['CI_FAMILY_ARB'], 'أداة التعريف تُكتب ملتصقة، لا «ال يقاوي»');

        $this->assertSame('محمد', DeathRegistryMergeService::splitFullName('علي م محمد الكعبي')['CI_FATHER_ARB']);
    }

    public function test_it_drops_the_child_marker_and_keeps_slash_as_a_separator(): void
    {
        // «طفل/رشا عاطف حسين جبر» في ملف الوفيات: رشا هي المتوفاة، والترويسة ليست اسماً
        $this->assertSame([
            'CI_FIRST_ARB' => 'رشا', 'CI_FATHER_ARB' => 'عاطف',
            'CI_GRAND_FATHER_ARB' => 'حسين', 'CI_FAMILY_ARB' => 'جبر',
        ], DeathRegistryMergeService::splitFullName('طفل/رشا عاطف حسين جبر'));

        $this->assertSame('ميساء', DeathRegistryMergeService::splitFullName('طفلة / ميساء محمود محمد ابو الريش')['CI_FIRST_ARB']);
        $this->assertSame('سها', DeathRegistryMergeService::splitFullName('طفلة/سها وائل فارس السموني')['CI_FIRST_ARB']);

        // شرطة بين نسَبين: فاصل لا حرف من الكلمة
        $this->assertSame('القدرة الاسطل',
            DeathRegistryMergeService::splitFullName('اسماء احمد محمد القدرة /الاسطل')['CI_FAMILY_ARB']);

        // رقم بعد الترويسة لا يوقفها: «طفل2/ايمان …»
        $this->assertSame('ايمان', DeathRegistryMergeService::splitFullName('طفل2/ايمان نبيل عبد الرازق ابو الجديان')['CI_FIRST_ARB']);
        $this->assertSame('ابو الجديان', DeathRegistryMergeService::splitFullName('طفل2/ايمان نبيل عبد الرازق ابو الجديان')['CI_FAMILY_ARB']);

        // شرطة بلا مسافتين حولها جزء من القيمة: تاريخ لا فاصل اسمين
        $this->assertSame('مجهول21/11/23',
            DeathRegistryMergeService::splitFullName('مجهول5 مجهول 00 مجهول21/11/23')['CI_FAMILY_ARB']);

        // رقم مفرد في الملف يبقى داخل الكلمة: لا نحذف ما لم يأمر به أحد (خارج نطاق القاعدة)
        $parts = DeathRegistryMergeService::splitFullName('طفل/اخلاص محمد 0 ابومحسن');
        $this->assertSame('اخلاص', $parts['CI_FIRST_ARB']);
        $this->assertSame('0ابومحسن', $parts['CI_FAMILY_ARB']);

        // الاسم الخالي من الشرطة لا يتغيّر بما يُضاف عليها
        $this->assertSame('جبر', DeathRegistryMergeService::splitFullName('رشا عاطف حسين جبر')['CI_FAMILY_ARB']);
    }

    /* ===================== الدمج ===================== */

    public function test_it_flags_a_person_that_already_exists_in_the_registry(): void
    {
        $this->addPerson(1002003001);
        $death = $this->addDeath('1002003001', 'سالم ناصر العزاوي');

        $stats = $this->service->run();

        $this->assertSame(1, $stats['flagged']);
        $this->assertSame(0, $stats['created']);
        $this->assertSame(DeathRegistryMergeService::MATCH_FLAGGED, $this->stateOf($death));
        $this->assertSame(1, (int) $this->person(1002003001)->CI_DEAD_DT);
    }

    public function test_it_creates_a_registry_record_for_a_death_that_has_none(): void
    {
        $death = $this->addDeath('5566778899', 'علي حسن محمد الكعبي');

        $stats = $this->service->run();

        $this->assertSame(1, $stats['created']);
        $this->assertSame(DeathRegistryMergeService::MATCH_CREATED, $this->stateOf($death));

        $person = $this->person(5566778899);
        $this->assertNotNull($person, 'السجل المدني لم يتسلّم الصف الغائب');
        $this->assertSame(1, (int) $person->CI_DEAD_DT);
        $this->assertSame('علي', $person->CI_FIRST_ARB);
        $this->assertSame('حسن', $person->CI_FATHER_ARB);
        $this->assertSame('محمد', $person->CI_GRAND_FATHER_ARB);
        $this->assertSame('الكعبي', $person->CI_FAMILY_ARB);
    }

    public function test_it_fills_the_required_name_slots_instead_of_writing_null(): void
    {
        $this->addDeath('3300112244', 'غريب');

        $stats = $this->service->run();

        $this->assertSame(1, $stats['placeholder']);
        $person = $this->person(3300112244);
        $this->assertSame('غريب', $person->CI_FIRST_ARB);
        $this->assertSame(DeathRegistryMergeService::UNKNOWN_PART, $person->CI_FATHER_ARB);
        $this->assertSame(DeathRegistryMergeService::UNKNOWN_PART, $person->CI_FAMILY_ARB);
    }

    public function test_it_leaves_alive_and_unknown_rows_out_of_the_merge(): void
    {
        $alive = $this->addDeath('7000000001', 'حي لا يُمس', DeathRecord::STATUS_ALIVE);
        $unknown = $this->addDeath('7000000002', 'غير واضح', DeathRecord::STATUS_UNKNOWN);

        $stats = $this->service->run();

        $this->assertSame(0, $stats['processed']);
        $this->assertSame(0, $this->stateOf($alive));
        $this->assertSame(0, $this->stateOf($unknown));
        $this->assertSame(0, $this->service->pendingCount());
        $this->assertNull($this->person(7000000001));
    }

    public function test_a_second_run_rewrites_nothing(): void
    {
        $this->addPerson(1002003002);
        $this->addDeath('1002003002', 'سالم ناصر العزاوي');
        $this->addDeath('5566778800', 'علي حسن الكعبي');

        $first = $this->service->run();
        $createdId = $this->person(5566778800)->ID;
        $second = $this->service->run();

        $this->assertSame(2, $first['processed']);
        $this->assertSame(0, $second['processed']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, DB::connection('civilregistry')->table('persons')->where('CI_ID_NUM', 5566778800)->count());
        $this->assertSame($createdId, $this->person(5566778800)->ID, 'أُعيد إنشاء السجل ففقدنا هويته في persons');
    }

    public function test_it_stops_at_the_row_limit_and_resumes_from_the_cursor(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->addDeath((string) (9000000000 + $i), 'علي حسن الكعبي');
        }

        $first = $this->service->run(2);
        $this->assertFalse($first['finished']);
        $this->assertSame(2, $first['processed']);
        $this->assertSame(3, $this->service->pendingCount());

        $second = $this->service->run();
        $this->assertTrue($second['finished']);
        $this->assertSame(3, $second['processed']);
        $this->assertSame(0, $this->service->pendingCount());
        $this->assertSame(5, $this->service->createdCount());
    }

    public function test_a_dry_run_reports_the_split_without_touching_the_registry(): void
    {
        $death = $this->addDeath('4400440044', 'عبد الله حسن الكعبي');

        $stats = $this->service->run(null, true);

        $this->assertSame(1, $stats['created']);
        $this->assertSame('عبد الله', $stats['samples'][0]['first']);
        $this->assertSame('إنشاء', $stats['samples'][0]['action']);
        $this->assertNull($this->person(4400440044));
        $this->assertSame(0, $this->stateOf($death));
        $this->assertNull($this->service->progress()['updated'] ?? null);
    }

    public function test_invalid_identity_numbers_are_counted_and_left_pending(): void
    {
        $death = $this->addDeath('غير رقمي', 'علي حسن الكعبي');

        $stats = $this->service->run();

        $this->assertSame(1, $stats['invalid']);
        $this->assertSame(0, $stats['created']);
        $this->assertSame(0, $this->stateOf($death));
    }

    public function test_the_merge_button_runs_the_job_and_the_status_endpoint_reports_it(): void
    {
        $this->addPerson(1002003003);
        $this->addDeath('1002003003', 'سالم ناصر العزاوي');
        $death = $this->addDeath('5566778811', 'علي حسن محمد الكعبي');

        $controller = app(DeathsController::class);
        $request = \Illuminate\Http\Request::create('/admin/civil-registry/deaths/merge', 'POST', ['confirmed' => 1]);

        $response = $controller->merge($request);

        // queue.default = sync في هذا الاختبار: المهمة تُنفَّذ فور التوزيع، كما في الطابور حيّاً
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(0, $this->service->pendingCount());
        $this->assertSame(1, $this->service->flaggedCount());
        $this->assertSame(1, $this->service->createdCount());
        $this->assertSame(DeathRegistryMergeService::MATCH_CREATED, $this->stateOf($death));
        $this->assertNotNull($this->person(5566778811));
        $this->assertFalse($this->service->isRunning(), 'القفل لم يُطلق بعد اكتمال الدمج');

        $status = $controller->mergeStatus()->getData(true);
        $this->assertFalse($status['running']);
        $this->assertSame(0, $status['pending']);
        $this->assertSame(1, $status['created']);
        $this->assertSame('done', $status['progress']['phase']);
    }

    public function test_a_running_merge_is_not_dispatched_twice(): void
    {
        $this->addDeath('5566778822', 'علي حسن محمد الكعبي');
        $this->service->acquireLock();

        $response = app(DeathsController::class)
            ->merge(\Illuminate\Http\Request::create('/admin/civil-registry/deaths/merge', 'POST', ['confirmed' => 1]));

        $this->assertSame('error', $response->getSession()->get('error') === null ? 'none' : 'error');
        $this->assertSame(1, $this->service->pendingCount());
        $this->assertSame(0, $this->service->createdCount());
    }

    public function test_an_unconfirmed_large_batch_is_refused_before_anything_runs(): void
    {
        config(['deaths_merge.auto_max_rows' => 1]);
        $this->addDeath('5566778833', 'علي حسن محمد الكعبي');
        $this->addDeath('5566778844', 'سالم ناصر العزاوي');

        $response = app(DeathsController::class)
            ->merge(\Illuminate\Http\Request::create('/admin/civil-registry/deaths/merge', 'POST'));

        $this->assertStringContainsString('الدمج متوقّف', (string) $response->getSession()->get('error'));
        $this->assertSame(2, $this->service->pendingCount());
        $this->assertNull($this->person(5566778833));
    }

    /* ===================== إعادة التقسيم ===================== */

    private function addDeathAsCreated(string $identity, string $name): void
    {
        $this->addDeath($identity, $name);
        DB::connection('civilregistry')->table('deaths_list')
            ->where('identity_number', $identity)->update(['civil_matched' => DeathRegistryMergeService::MATCH_CREATED]);
    }

    private function addPersonWithSlots(int $identity, array $slots): void
    {
        DB::connection('civilregistry')->table('persons')->insert($slots + [
            'CI_ID_NUM' => $identity, 'CI_DEAD_DT' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_resplit_rewrites_only_the_names_of_created_records(): void
    {
        // صفٌّ أُنشئ بالقاعدة القديمة: حرف مفصول في خانة الأب
        $this->addDeathAsCreated('6600112233', 'محمد ع يل محمد قاضي');
        $this->addPersonWithSlots(6600112233, [
            'CI_FIRST_ARB' => 'محمد', 'CI_FATHER_ARB' => 'ع',
            'CI_GRAND_FATHER_ARB' => 'يل', 'CI_FAMILY_ARB' => 'محمد قاضي',
        ]);

        $preview = $this->service->resplit(null, true);
        $this->assertSame(1, $preview['changed']);
        $this->assertSame('ع', $this->person(6600112233)->CI_FATHER_ARB, 'المعاينة كتبت في السجل المدني');

        $applied = $this->service->resplit();
        $this->assertSame(1, $applied['checked']);
        $this->assertSame(1, $applied['changed']);
        $this->assertSame(0, $applied['missing']);
        $this->assertTrue($applied['finished']);

        $person = $this->person(6600112233);
        $this->assertSame('محمد', $person->CI_FIRST_ARB);
        $this->assertSame('عيل', $person->CI_FATHER_ARB);
        $this->assertSame('محمد', $person->CI_GRAND_FATHER_ARB);
        $this->assertSame('قاضي', $person->CI_FAMILY_ARB);
        $this->assertSame(DeathRegistryMergeService::MATCH_CREATED, $this->stateOf(
            (int) DB::connection('civilregistry')->table('deaths_list')->where('identity_number', '6600112233')->value('id')));

        $this->assertSame(0, $this->service->resplit()['changed'], 'إعادة التقسيم ليست محفوظة: غيّرت مرة أخرى');
    }

    public function test_resplit_leaves_flagged_registry_names_untouched(): void
    {
        // من وُسِم فاسمه من السجل المدني نفسه: ملف الوفيات لا حقّ له في تعديله
        $this->addPersonWithSlots(6600112244, [
            'CI_FIRST_ARB' => 'سالم', 'CI_FATHER_ARB' => 'ناصر',
            'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => 'العزاوي',
        ]);
        $death = $this->addDeath('6600112244', 'سالم ناصر العزاوي');
        DB::connection('civilregistry')->table('deaths_list')->where('id', $death)
            ->update(['civil_matched' => DeathRegistryMergeService::MATCH_FLAGGED]);

        $stats = $this->service->resplit();

        $this->assertSame(0, $stats['checked']);
        $this->assertSame(0, $stats['changed']);
        $this->assertSame('العزاوي', $this->person(6600112244)->CI_FAMILY_ARB);
    }

    public function test_resplit_reports_a_created_row_whose_person_row_vanished(): void
    {
        $this->addDeathAsCreated('6600112255', 'علي حسن الكعبي');

        $stats = $this->service->resplit();

        $this->assertSame(1, $stats['checked']);
        $this->assertSame(1, $stats['missing']);
        $this->assertSame(0, $stats['changed']);
        $this->assertNull($this->person(6600112255));
    }

    /* ===================== الحذف يُلغي وسم الوفاة ===================== */

    public function test_deleting_a_death_record_clears_the_registry_death_flag(): void
    {
        $this->addPerson(7700112233, 1);
        $death = DeathRecord::find($this->addDeath('7700112233', 'سالم ناصر العزاوي'));

        $response = app(DeathsController::class)->destroy($death);

        $this->assertSame(0, DeathRecord::query()->whereKey($death->id)->count(), 'الصف لم يُحذف');
        $this->assertNull($this->person(7700112233)->CI_DEAD_DT, 'الوسم لم يُلغى');
        $this->assertStringContainsString('أُلغيت وسم الوفاة', $response->getSession()->get('success'));
    }

    public function test_deleting_a_death_record_reports_when_the_registry_held_no_flag(): void
    {
        $this->addPerson(7700112244, 0);
        $death = DeathRecord::find($this->addDeath('7700112244', 'سالم ناصر العزاوي'));

        $response = app(DeathsController::class)->destroy($death);

        $this->assertSame(0, $this->person(7700112244)->CI_DEAD_DT, 'صف غير موسوم تغيّر بلا سبب');
        $this->assertStringContainsString('لم يكن', $response->getSession()->get('success'));
    }

    public function test_deleting_one_of_two_rows_still_reports_the_remaining_death_source(): void
    {
        $this->addPerson(7700112255, 1);
        $this->addDeath('7700112255', 'سالم ناصر العزاوي');
        $second = DeathRecord::find($this->addDeath('7700112255', 'سالم ناصر العزاوي'));

        $response = app(DeathsController::class)->destroy($second);

        $this->assertStringContainsString('ما زالت تُقرأ متوفية', $response->getSession()->get('success'));
        $this->assertStringContainsString('قائمة الوفيات', $response->getSession()->get('success'));
    }

    /* ===================== بحث برقم الهوية ===================== */

    public function test_the_identity_scope_matches_exactly_and_accepts_arabic_digits(): void
    {
        $this->addDeath('423826767', 'قاسم رياض قاسم');
        $this->addDeath('235226', 'غيره');

        $this->assertSame(1, DeathRecord::query()->identityNumber('423826767')->count());
        $this->assertSame(1, DeathRecord::query()->identityNumber('٤٢٣٨٢٦٧٦٧')->count(), 'الأرقام العربية لم تُطبَّع');
        $this->assertSame(1, DeathRecord::query()->identityNumber('423-826 767')->count(), 'الفواصل لم تُزال');
        $this->assertSame(0, DeathRecord::query()->identityNumber('23522')->count(), 'المطابقة صارت جزئية');
        $this->assertSame(0, DeathRecord::query()->identityNumber('حروف')->count(), 'قيمة بلا أرقام أظهرت القائمة');
        $this->assertSame(2, DeathRecord::query()->identityNumber('')->count(), 'الحقل الفارغ يجب ألا يفلتر');
    }
}
