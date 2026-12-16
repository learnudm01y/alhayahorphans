<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * عقد الوسم في واجهات v4 الإدارية: حقل `deceased_label` واحد تُلوَّن منه البطاقة في
 * الشاشات الثلاث، محسوب من المصادر المعتمدة (deaths_list + dead_people +
 * additional_deceased) لا من persons.CI_DEAD_DT، ومبنيّ على هويات الصفحة فلا تُرسَل
 * قائمة الوفيات كاملة إلى الجهاز.
 *
 * القاعدة sqlite يدوية لا هجرة: هجرات هذا المستودع لا تُبنى على قاعدة الاختبار
 * المحلية، والمطلوب هنا هو استجابة المتحكّم لا مخطط الإنتاج.
 */
class MobileV4DeceasedLabelTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/mobile-v4-deceased-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array',
                'logging.default' => 'null', 'queue.default' => 'sync',
                'sanctum.guard' => 'web',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        DeceasedIdentityIndex::invalidate();
        $this->schema();
        Sanctum::actingAs($this->admin());
    }

    private function admin(): User
    {
        DB::table('users')->insert([
            'name' => 'مدير الاختبار', 'email' => 'admin-v4@example.test',
            'password' => 'secret', 'role' => 'admin',
        ]);

        return User::query()->where('email', 'admin-v4@example.test')->firstOrFail();
    }

    private function schema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table) {
            $table->id();
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->string('data_province')->nullable();
            $table->string('data_city')->nullable();
            $table->unsignedTinyInteger('data_section_id')->nullable();
            $table->unsignedTinyInteger('data_request_status')->nullable();
            $table->string('client_uuid')->nullable();
            $table->timestamps();
        });
        Schema::create('re_people', function (Blueprint $table) {
            $table->id();
            $table->string('registration_id')->nullable();
            $table->string('person_id')->nullable();
            // الإنتاج يخزن الاسم أربع قطع لا عمود person_name واحد
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('person_gender')->nullable();
            $table->string('person_age')->nullable();
            $table->string('person_health_status')->nullable();
            $table->timestamps();
        });
        Schema::create('sponsorships', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('guardian_identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->string('guardian_name')->nullable();
            $table->date('sponsorship_start_date')->nullable();
            $table->date('sponsorship_end_date')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->string('sponsorship_status')->nullable();
            $table->string('client_uuid')->nullable();
            $table->timestamps();
        });
        Schema::create('guardian_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('guardian_registration')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('iban_usd')->nullable();
            $table->string('iban_shekel')->nullable();
            $table->string('re_guardian_name')->nullable();
            $table->unsignedTinyInteger('check_account')->nullable();
            $table->string('client_uuid')->nullable();
            $table->timestamps();
        });
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('record_number')->nullable();
            $table->string('file_type')->nullable();
            $table->string('stored_file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->string('person_identity_number')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });
        Schema::create('admin_reports_source_v4', function (Blueprint $table) {
            $table->id();
            $table->string('report_type');
            $table->string('source_client_uuid')->nullable();
            $table->text('row_data_json')->nullable();
            $table->timestamp('last_updated_at')->nullable();
            $table->timestamps();
        });
        Schema::create('file_index_v4', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('person_name')->nullable();
            $table->string('stored_file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('client_uuid')->nullable();
            $table->timestamps();
        });
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('sponsor_name')->nullable();
            $table->string('sponsor_short_name')->nullable();
            $table->timestamps();
        });
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            // لا عمود dead_name في الإنتاج: الاسم أربع قطع للأب وقطعتان للأم
            $table->string('father_first_name')->nullable();
            $table->string('father_second_name')->nullable();
            $table->string('father_third_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('father_id')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->string('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
        });
    }

    private function deathsList(array $identities, string $status = 'متوفى'): void
    {
        foreach ($identities as $identity) {
            DB::connection('civilregistry')->table('deaths_list')->insert([
                'identity_number' => $identity, 'status' => $status,
            ]);
        }
    }

    public function test_records_index_tags_deceased_and_leaves_living_blank(): void
    {
        $this->deathsList(['4049001']);
        DB::table('data')->insert([
            ['file_id_number' => '027001', 'data_id_number' => '4049001', 'data_first_name' => 'سجل ميت'],
            ['file_id_number' => '027002', 'data_id_number' => '4049002', 'data_first_name' => 'سجل حي'],
        ]);

        $rows = $this->getJson('/api/mobile/v4/records')->assertOk()->json('data');

        $this->assertCount(2, $rows);
        $byFile = collect($rows)->keyBy('file_id_number');
        $this->assertSame('قائمة الوفيات', $byFile['027001']['deceased_label']);
        $this->assertSame('', $byFile['027002']['deceased_label']);
    }

    public function test_record_detail_tags_the_breadwinner_and_each_family_member(): void
    {
        DB::table('dead_people')->insert(['re_file_id' => '027100', 'father_id' => '4049101', 'mother_id' => null]);
        DB::table('additional_deceased')->insert(['re_file_id' => '027100', 'person_id' => '4049102']);
        DB::table('data')->insert([
            'file_id_number' => '027100', 'data_id_number' => '4049101', 'data_first_name' => 'المعيل',
        ]);
        DB::table('re_people')->insert([
            ['registration_id' => '027100', 'person_id' => '4049102', 'first_name' => 'ابن متوفى إضافي'],
            ['registration_id' => '027100', 'person_id' => '4049103', 'first_name' => 'ابن حي'],
        ]);

        $record = $this->getJson('/api/mobile/v4/records/027100')->assertOk()->json('data');

        $this->assertSame('الأب المتوفى', $record['deceased_label']);
        $members = collect($record['family_members'])->keyBy('person_id');
        $this->assertSame('متوفى إضافي', $members['4049102']['deceased_label']);
        $this->assertSame('', $members['4049103']['deceased_label']);
    }

    public function test_sponsorship_screens_tag_the_orphan_or_the_guardian(): void
    {
        $this->deathsList(['4049202']);
        DB::table('dead_people')->insert(['re_file_id' => '027200', 'father_id' => null, 'mother_id' => '4049201']);
        DB::table('sponsorships')->insert([
            'identity_number' => '4049201', 'guardian_identity_number' => '4049299',
            'orphan_name' => 'يتيم', 'guardian_name' => 'وصي حي', 'sponsorship_status_id' => 1,
            'client_uuid' => 'uuid-1',
        ]);
        DB::table('sponsorships')->insert([
            'identity_number' => '4049298', 'guardian_identity_number' => '4049202',
            'orphan_name' => 'يتيم آخر', 'guardian_name' => 'وصي متوفى', 'sponsorship_status_id' => null,
            'client_uuid' => 'uuid-2',
        ]);

        $all = collect($this->getJson('/api/mobile/v4/sponsorships')->assertOk()->json('data'))->keyBy('client_uuid');
        $this->assertSame('الأم المتوفاة', $all['uuid-1']['deceased_label'], 'هوية اليتيم من dead_people.father_id/mother_id');
        $this->assertSame('قائمة الوفيات', $all['uuid-2']['deceased_label'], 'هوية الوصي تُوسم أيضًا');

        $sponsored = collect($this->getJson('/api/mobile/v4/sponsorships-list/sponsored')->assertOk()->json('data'))->keyBy('client_uuid');
        $this->assertSame('الأم المتوفاة', $sponsored['uuid-1']['deceased_label']);
        $this->assertArrayNotHasKey('uuid-2', $sponsored->all(), 'غير المكفول لا يظهر في المكفولين');

        $unsponsored = collect($this->getJson('/api/mobile/v4/sponsorships-list/unsponsored')->assertOk()->json('data'))->keyBy('client_uuid');
        $this->assertSame('قائمة الوفيات', $unsponsored['uuid-2']['deceased_label']);
    }

    /**
     * وضع Offline يقرأ admin_reports_source_v4.row_data_json كما خُزّن، فوسم الصف هنا
     * هو ما يبقي البطاقة ملوّنة بعد انقطاع الاتصال.
     */
    public function test_reports_source_tags_rows_and_persists_them_for_offline(): void
    {
        $this->deathsList(['4049301', '4049302']);
        DB::table('sponsorships')->insert([
            'identity_number' => '4049301', 'guardian_identity_number' => '4049399',
            'orphan_name' => 'يتيم', 'guardian_name' => 'وصي', 'client_uuid' => 'uuid-off-1',
        ]);
        DB::table('data')->insert([
            'file_id_number' => '027300', 'data_id_number' => '4049302', 'client_uuid' => 'uuid-off-2',
        ]);
        DB::table('guardian_bank_accounts')->insert([
            'guardian_registration' => '027300', 'bank_name' => 'بنك', 'client_uuid' => 'uuid-off-3',
        ]);

        $reports = $this->getJson('/api/mobile/v4/admin/reports-source')->assertOk()->json('reports');

        $this->assertSame('قائمة الوفيات', $reports['sponsorships'][0]['deceased_label']);
        $this->assertSame('قائمة الوفيات', $reports['files'][0]['deceased_label']);
        $this->assertArrayNotHasKey('deceased_label', $reports['bank_accounts'][0], 'الحسابات بلا عمود هوية');

        $stored = DB::table('admin_reports_source_v4')->where('report_type', 'sponsorships')->value('row_data_json');
        $this->assertNotFalse($stored, 'لم تُحفظ نسخة الصف للجهاز');
        $this->assertSame('قائمة الوفيات', json_decode($stored, true)['deceased_label']);
    }

    /**
     * تسرب البيانات مقصود منعه: الجهاز يأخذ وسم هويات صفحته فقط، لا قائمة الوفيات.
     */
    public function test_response_carries_nothing_but_the_page_identities(): void
    {
        $hidden = [];
        for ($i = 0; $i < 25; $i++) {
            $hidden[] = (string) (4049400 + $i);
        }
        $this->deathsList($hidden);
        DB::table('data')->insert(['file_id_number' => '027400', 'data_id_number' => '4049500']);

        $response = $this->getJson('/api/mobile/v4/records')->assertOk();

        $this->assertSame('', $response->json('data.0.deceased_label'));
        foreach (array_slice($hidden, 0, 5) as $identity) {
            $this->assertStringNotContainsString($identity, $response->getContent(), 'هويات غير معروضة لا تُرسَل للجهاز');
        }
        $this->assertStringNotContainsString('deaths_list', $response->getContent());
    }

    public function test_non_admin_tokens_get_no_labels_at_all(): void
    {
        DB::table('users')->insert(['name' => 'موظف', 'email' => 'staff-v4@example.test', 'password' => 'x', 'role' => 'staff']);
        Sanctum::actingAs(User::query()->where('email', 'staff-v4@example.test')->firstOrFail());
        $this->deathsList(['4049601']);
        DB::table('data')->insert(['file_id_number' => '027600', 'data_id_number' => '4049601']);

        $this->getJson('/api/mobile/v4/records')->assertForbidden();
    }

    // ---- البقية: شاشات v4 التي تعرض رقم هوية ----

    public function test_search_screen_tags_mixed_identity_columns(): void
    {
        $this->deathsList(['4049701', '4049702']);
        DB::table('data')->insert(['file_id_number' => '027700', 'data_id_number' => '4049701', 'data_first_name' => 'معيل']);
        DB::table('re_people')->insert(['registration_id' => '027700', 'person_id' => '4049702', 'first_name' => 'فرد']);
        DB::table('data')->insert(['file_id_number' => '027701', 'data_id_number' => '4049703', 'data_first_name' => 'حي']);

        $rows = collect($this->postJson('/api/mobile/v4/search-records', ['q' => '4049'])->assertOk()->json('data'));

        $this->assertSame('قائمة الوفيات', $rows->firstWhere('file_id_number', '027700')['deceased_label']);
        $this->assertSame('قائمة الوفيات', $rows->firstWhere('person_id', '4049702')['deceased_label']);
        $this->assertSame('', $rows->firstWhere('file_id_number', '027701')['deceased_label']);
    }

    /**
     * حارس الأعمدة الحقيقية: الشاشة كانت تعرض «لا نتائج مطابقة» لأن فرعي الأسرة والوفيات
     * يستعلمان person_name/dead_name غير الموجودين في الإنتاج، فيسقط الطلب بخطأ خادم.
     */
    public function test_every_search_type_answers_on_the_real_columns(): void
    {
        $this->deathsList(['4049711', '4049712']);
        DB::table('data')->insert(['file_id_number' => '027710', 'data_id_number' => '4049711', 'data_first_name' => 'معيل']);
        DB::table('re_people')->insert(['registration_id' => '027710', 'person_id' => '4049712', 'first_name' => 'ابن', 'last_name' => 'العائلة']);
        DB::table('dead_people')->insert([
            're_file_id' => '027710', 'father_first_name' => 'والد', 'father_last_name' => 'العائلة', 'father_id' => '4049713',
        ]);

        foreach (['main', 'family', 'deceased', 'all'] as $type) {
            $res = $this->postJson('/api/mobile/v4/search-records', ['q' => '404971', 'type' => $type])->assertOk();
            $this->assertTrue((bool) $res->json('success'), "النوع {$type} لم ينجح");
        }

        $family = collect($this->postJson('/api/mobile/v4/search-records', ['q' => '4049712', 'type' => 'family'])->assertOk()->json('data'));
        $row = $family->firstWhere('person_id', '4049712');
        $this->assertSame('ابن العائلة', $row['person_name'], 'الاسم يُركَّب من قطع re_people');
        $this->assertSame('قائمة الوفيات', $row['deceased_label']);

        $deceased = collect($this->postJson('/api/mobile/v4/search-records', ['q' => 'والد', 'type' => 'deceased'])->assertOk()->json('data'));
        $this->assertSame('والد العائلة', $deceased->first()['person_name'], 'فرع الوفيات يبحث في أسماء الآباء');
    }

    /**
     * حارس لا يخدعه sqlite: SQLite يحوّل اسم عمود مزدوج الاقتباس غير موجود إلى نص حرفي
     * بلا خطأ (اختبار temp_check/sqlite_quote.php)، فلا يكشف أي استعلام وهمي هنا. المصدر
     * يُقرأ مباشرة، والأعمدة المفترضة تُطلب من المخطط المطابق للإنتاج.
     */
    public function test_search_method_names_only_real_columns(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Api/V4/AdminCrudControllerV4.php'));
        $start = strpos($source, 'public function searchRecords');
        $this->assertIsInt($start, 'دالة searchRecords غير موجودة');
        $body = substr($source, $start, strpos($source, 'public function', $start + 10) - $start);

        $this->assertStringNotContainsString("'dead_name'", $body, 'dead_people بلا عمود dead_name في الإنتاج');
        $this->assertStringNotContainsString("where('person_name'", $body, 're_people بلا عمود person_name في الإنتاج');
        foreach (["'first_name'", "'last_name'", "'father_first_name'", "'mother_first_name'"] as $needle) {
            $this->assertStringContainsString($needle, $body, "البحث لا يستعمل $needle");
        }

        foreach (['re_people' => ['first_name', 'last_name'], 'dead_people' => ['father_first_name', 'mother_first_name', 're_file_id']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} مفقود من المخطط");
            }
        }
    }

    /**
     * فرعا الوفيات والأسرة يحملان هويتهما في أعمدة خاصة، فمن دونهما يبقى تبويب الوفيات
     * بلا وسم رغم أن كل صف فيه هو متوفى.
     */
    public function test_search_tags_the_deceased_and_family_branches(): void
    {
        DB::table('dead_people')->insert([
            're_file_id' => '027720', 'father_first_name' => 'والد', 'father_id' => '4049721',
        ]);
        DB::table('additional_deceased')->insert(['re_file_id' => '027720', 'person_id' => '4049722']);
        DB::table('re_people')->insert(['registration_id' => '027720', 'person_id' => '4049722', 'first_name' => 'ابن']);

        $deceased = $this->postJson('/api/mobile/v4/search-records', ['q' => 'والد', 'type' => 'deceased'])->assertOk()->json('data');
        $this->assertSame('الأب المتوفى', $deceased[0]['deceased_label'], 'فرع الوفيات يُوسم من father_id');
        $this->assertSame('والد', $deceased[0]['person_name']);

        $family = $this->postJson('/api/mobile/v4/search-records', ['q' => 'ابن', 'type' => 'family'])->assertOk()->json('data');
        $this->assertSame('متوفى إضافي', $family[0]['deceased_label'], 'أفراد الأسرة يُوسمون من person_id');
    }

    public function test_user_requests_screen_tags_the_applicant_identity(): void
    {
        $this->deathsList(['4049801']);
        DB::table('data')->insert([
            'file_id_number' => '027800', 'data_id_number' => '4049801', 'data_request_status' => 1,
        ]);
        DB::table('data')->insert([
            'file_id_number' => '027801', 'data_id_number' => '4049899', 'data_request_status' => 2,
        ]);

        $rows = collect($this->getJson('/api/mobile/v4/user-requests')->assertOk()->json('data'))->keyBy('file_id_number');

        $this->assertSame('قائمة الوفيات', $rows['027800']['deceased_label']);
        $this->assertSame('', $rows['027801']['deceased_label']);
    }

    public function test_files_screen_response_tags_the_file_owner_identity(): void
    {
        $this->deathsList(['4049803']);
        DB::table('file_index_v4')->insert(['identity_number' => '4049809', 'stored_file_name' => 'c.jpg']);
        DB::table('file_index_v4')->insert(['identity_number' => '4049803', 'stored_file_name' => 'b.jpg']);

        $rows = $this->getJson('/api/mobile/v4/files')->assertOk()->json('data');

        $this->assertSame('قائمة الوفيات', $rows[0]['deceased_label'], 'orderByDesc(id): المتوفى أولًا');
        $this->assertSame('', $rows[1]['deceased_label']);
    }

    public function test_duplicates_screen_tags_the_grouped_person_identity(): void
    {
        $this->deathsList(['4049802']);
        DB::table('attachments')->insert([
            ['record_number' => '027800', 'stored_file_name' => 'a.jpg', 'person_identity_number' => '4049802'],
            ['record_number' => '027800', 'stored_file_name' => 'a.jpg', 'person_identity_number' => '4049802'],
            ['record_number' => '027800', 'stored_file_name' => 'z.jpg', 'person_identity_number' => '4049850'],
            ['record_number' => '027800', 'stored_file_name' => 'z.jpg', 'person_identity_number' => '4049850'],
        ]);

        $rows = collect($this->getJson('/api/mobile/v4/files/duplicates')->assertOk()->json('data'))->keyBy('identity_number');

        $this->assertSame('قائمة الوفيات', $rows['4049802']['deceased_label']);
        $this->assertSame('', $rows['4049850']['deceased_label']);
    }

    /** كل عرض من عروض التدقيق يختار عمود هوية مختلفًا؛ الاثنان موصولان بالمصادر المعتمدة. */
    public function test_audit_views_tag_whichever_identity_column_they_select(): void
    {
        $this->deathsList(['4049810', '4049811', '4049812']);
        DB::table('attachments')->insert([
            ['record_number' => '027810', 'stored_file_name' => 'd.jpg', 'person_identity_number' => '4049810'],
            ['record_number' => '027810', 'stored_file_name' => 'd.jpg', 'person_identity_number' => '4049810'],
        ]);
        DB::table('file_index_v4')->insert([
            'identity_number' => '4049811', 'file_path' => '/var/missing.jpg', 'stored_file_name' => 'e.jpg',
        ]);
        DB::table('data')->insert(['file_id_number' => '027812', 'data_id_number' => '4049812']);

        $this->assertSame('قائمة الوفيات', $this->getJson('/api/mobile/v4/files/audit?view=dupes')->assertOk()->json('data.0.deceased_label'));
        $this->assertSame('قائمة الوفيات', $this->getJson('/api/mobile/v4/files/audit?view=broken')->assertOk()->json('data.0.deceased_label'));
        $this->assertSame('قائمة الوفيات', $this->getJson('/api/mobile/v4/files/audit?view=noattach')->assertOk()->json('data.0.deceased_label'));
    }

    /** شاشة الملفات تقرأ فهرس sqlite المحلي (لا عمود جديد فيه)، فتسأل هذا المسار عند الاتصال. */
    public function test_labels_endpoint_answers_only_the_identities_it_was_given(): void
    {
        $this->deathsList(['4049901']);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4049902', 'status' => 'حي']);

        $res = $this->postJson('/api/mobile/v4/admin/deceased-labels', [
            'ids' => ['4049901', '4049902', '٤٠٤٩٩٠١', ''],
        ])->assertOk();

        // المفتاح هو ما أرسله الجهاز بكتابته، والقيمة من المصادر المعتمدة بعد التطبيع
        $this->assertSame([
            '4049901' => 'قائمة الوفيات',
            '٤٠٤٩٩٠١' => 'قائمة الوفيات',
        ], $res->json('labels'));
        $this->assertSame(3, $res->json('asked'), 'الفارغ لا يُحتسب');
    }

    public function test_labels_endpoint_caps_the_batch_and_stays_admin_only(): void
    {
        $ids = [];
        for ($i = 0; $i < 1200; $i++) {
            $ids[] = (string) (4050000 + $i);
        }
        $this->postJson('/api/mobile/v4/admin/deceased-labels', ['ids' => $ids])
            ->assertOk()->assertJsonPath('asked', 1000);

        DB::table('users')->insert(['name' => 'موظف', 'email' => 'staff-lbl@example.test', 'password' => 'x', 'role' => 'staff']);
        Sanctum::actingAs(User::query()->where('email', 'staff-lbl@example.test')->firstOrFail());
        $this->postJson('/api/mobile/v4/admin/deceased-labels', ['ids' => ['4050001']])->assertForbidden();
    }

    /** شاشة «الكفلاء» لا تعرض رقم هوية أصلاً: لا شيء يُلَوَّن فيها. */
    public function test_sponsors_screen_has_no_identity_column_to_tag(): void
    {
        DB::table('sponsors')->insert(['sponsor_name' => 'جمعية', 'file_id' => 1]);

        $row = $this->getJson('/api/mobile/v4/sponsors')->assertOk()->json('data.0');

        $this->assertArrayNotHasKey('deceased_label', $row);
        foreach (['identity_number', 'person_id', 'data_id_number'] as $column) {
            $this->assertArrayNotHasKey($column, $row, 'جدول sponsors بلا عمود هوية');
        }
    }
}
