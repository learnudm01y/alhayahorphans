<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RecordsManagementEditController;
use App\Http\Controllers\Admin\SearchOnRecordsController;
use App\Http\Controllers\Users\ShowGeneralRegisrationController;
use App\Models\Data;
use App\Services\SearchService;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Yajra\DataTables\Utilities\Helper;

/**
 * صفحة طلب التسجيل فيها ست بطاقات تحمل هويات (المعيل/الأب/الأم/فرد/متوفى إضافي/الأم الحية)،
 * والجداول في الموقع تُوصل بنفس النمط: عمود الهوية بالمساعد + rawColumns + createdRow.
 * B3 يضيف الأسطح الخارجية: بوابة الراعي (هويات المتحكّم + وسوم data-deceased-*)، التسجيل العام
 * (old() وحده)، السطحان القابلان للطباعة (PDF واستمارة الأيتام — لون inline لأن لا CSS خارجي).
 *
 * الحدود: PHPUnit يثبت منطق التجميع وأن كل موضع بطاقة ينادي المساعد، ويثبت بترجمة
 * جزء من القالب أن الصنف والشارة يخرجان في HTML، ويثبت بتفقد النص أن بقية الجداول
 * وشاشة البحث موصولة. لا يثبت درجة اللون ولا تنسيق الشاشة؛ ذلك يتطلب متصفحًا حقيقيًا
 * على قاعدة البيانات الفعلية (MySQL معطّلة محليًا)، فيُنفَّذ عند التسليم.
 */
class DeceasedCardHighlightTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/deceased-card-test-' . bin2hex(random_bytes(8));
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
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function schema(): void
    {
        Schema::create('data', function (Blueprint $table) {
            $table->id();
            $table->string('file_id_number')->nullable();
            $table->bigInteger('data_id_number')->nullable();
            $table->timestamps();
        });
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->integer('father_id')->nullable();
            $table->integer('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id', 20)->nullable();
        });
        // العلاقة في Data::rePeople() تستخدم registration_id، لا re_file_id
        Schema::create('re_people', function (Blueprint $table) {
            $table->id();
            $table->string('registration_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('status')->nullable();
        });
    }

    private function seededFile(): Data
    {
        DB::table('data')->insert(['id' => 1, 'file_id_number' => '027691', 'data_id_number' => 4048005]);
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => '4048002']);
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048003']);
        DB::table('re_people')->insert(['registration_id' => '027691', 'person_id' => '4048004']);
        DB::connection('civilregistry')->table('deaths_list')->insert([
            ['identity_number' => '4048004', 'status' => 'متوفى'],
            ['identity_number' => '4048006', 'status' => 'متوفى'],
        ]);

        return Data::with('deadPepole', 'rePeople')->find(1);
    }

    public function test_labels_cover_every_card_on_the_show_page(): void
    {
        $this->schema();
        $data = $this->seededFile();

        // المتوفون الإضافيون والأم الحيّة يُمرَّران كوسائط إضافية كما تفعل show()
        $labels = (new RecordsManagementEditController)->deceasedLabelsFor($data, ['4048003', '4048006']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048001', $labels));
        $this->assertSame('الأم المتوفاة', DeceasedIdentityIndex::label('4048002', $labels));
        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048003', $labels));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048004', $labels), 'فرد أسرة من قائمة الوفيات');
        $this->assertNull(DeceasedIdentityIndex::label('4048005', $labels), 'المعيل الحي لا يوسم');
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048006', $labels), 'تناقض البيانات هو ما تكشفه الميزة');
    }

    public function test_blank_and_null_identities_never_reach_a_query(): void
    {
        $this->schema();
        DB::table('data')->insert(['id' => 2, 'file_id_number' => '027692', 'data_id_number' => null]);
        DB::table('dead_people')->insert(['re_file_id' => '027692', 'father_id' => null, 'mother_id' => null]);
        $data = Data::with('deadPepole', 'rePeople')->find(2);

        $labels = (new RecordsManagementEditController)->deceasedLabelsFor($data, [null, '', '   ']);

        $this->assertSame([], $labels);
    }

    public function test_every_card_site_in_the_template_calls_the_helper(): void
    {
        $blade = file_get_contents(resource_path('views/admin/dashboard/records_management/show.blade.php'));
        $this->assertNotFalse($blade);

        $sites = [
            'بطاقة المعيل' => "classes(\$data->data_id_number, \$deceasedLabels",
            'هوية المعيل' => "idClasses(\$data->data_id_number, \$deceasedLabels",
            'بطاقة الأم الحيّة' => "classes(\$liveMotherIdentity, \$deceasedLabels",
            'هوية الأم الحيّة' => "idClasses(\$liveMotherIdentity, \$deceasedLabels",
            'بطاقة الفرد' => "classes(\$member->person_id, \$deceasedLabels",
            'هوية الفرد' => "idClasses(\$member->person_id, \$deceasedLabels",
            'بطاقة الأب' => "classes(\$data->deadPepole->father_id, \$deceasedLabels",
            'هوية الأب' => "idClasses(\$data->deadPepole->father_id, \$deceasedLabels",
            'بطاقة الأم' => "classes(\$data->deadPepole->mother_id, \$deceasedLabels",
            'هوية الأم' => "idClasses(\$data->deadPepole->mother_id, \$deceasedLabels",
            'بطاقة إضافي' => "classes(\$adDeceased->person_id, \$deceasedLabels",
            'هوية إضافي' => "idClasses(\$adDeceased->person_id, \$deceasedLabels",
            'قالب JS' => 'const DECEASED_LABELS = @json($deceasedLabels);',
        ];

        foreach ($sites as $label => $needle) {
            $this->assertStringContainsString($needle, $blade, $label . ' لم يُوصل بالمساعد');
        }
    }

    /**
     * إثبات أن التلوين يصل إلى HTML، لا إلى نص القالب فقط: يُقتطع موضع بطاقة الأب
     * ويُصرَّف مستقلة، بنفس نمط RecordTimestampsTest.
     */
    public function test_father_card_html_carries_the_tint_and_badge(): void
    {
        $fragment = $this->fatherCardFragment();

        $tinted = Blade::render($fragment, [
            'data' => (object) ['deadPepole' => (object) ['father_id' => '4048001']],
            'deceasedLabels' => ['4048001' => 'الأب المتوفى'],
        ]);
        $this->assertStringContainsString('card h-100 shadow-sm border-0 is-deceased', $tinted);
        $this->assertStringContainsString('info-value deceased-id', $tinted);
        $this->assertStringContainsString('الأب المتوفى', $tinted);
        $this->assertStringContainsString('deceased-badge', $tinted);

        $plain = Blade::render($fragment, [
            'data' => (object) ['deadPepole' => (object) ['father_id' => '4048001']],
            'deceasedLabels' => [],
        ]);
        $this->assertStringNotContainsString('is-deceased', $plain);
        $this->assertStringNotContainsString('deceased-badge', $plain);
        $this->assertStringContainsString('4048001', $plain, 'الرقم يبقى معروضًا بلا وسم');
    }

    private function fatherCardFragment(): string
    {
        $source = (string) file_get_contents(resource_path('views/admin/dashboard/records_management/show.blade.php'));
        $start = strpos($source, '<div class="{{ \App\Support\DeceasedIdentityIndex::classes($data->deadPepole->father_id');
        $this->assertNotFalse($start, 'موضع بطاقة الأب تغيّر اسم مناداته');
        $endMark = 'badge($data->deadPepole->father_id, $deceasedLabels) !!}</span>';
        $end = strpos($source, $endMark, $start);
        $this->assertNotFalse($end, 'سطر هوية الأب لم يعد ينادي badge()');

        return substr($source, $start, $end + strlen($endMark) - $start);
    }

    /**
     * جدول التسجيل: عمود الهوية يمرّ بالمساعد، وrawColumns تستقبله، وcreatedRow
     * تخرج دالةً حقيقية في سكربت Yajra (لا نصًا حرفيًا).
     */
    public function test_records_datatable_wires_the_identity_column_and_row_marker(): void
    {
        $source = (string) file_get_contents(app_path('DataTables/RecordsManagementeDataTable.php'));

        $this->assertStringContainsString("editColumn('data_id_number', fn (\$row) => DeceasedIdentityIndex::cell(\$row->data_id_number, DeceasedIdentityIndex::fullLabels()))", $source);
        $this->assertMatchesRegularExpression("/rawColumns\(\[[^\]]*'data_id_number'[^\]]*\]\)/", $source);
        $this->assertStringContainsString("'createdRow' => DeceasedIdentityIndex::createdRowOption()", $source);

        $script = Helper::toJsonScript(['createdRow' => DeceasedIdentityIndex::createdRowOption()]);
        $this->assertStringContainsString('"createdRow":function', $script, 'مرّر كدالة JS لا كنصّ');
        $this->assertStringContainsString('deceasedRowMarker', $script);

        // بقايا كتلة filename بعد إغلاق الصنف (سابقة للنطاق) حُذفت؛ تُعاد هنا فتُقرأ مرتين
        $this->assertSame(1, substr_count($source, "return 'RecordsManagemente_' . date('YmdHis');"));
        $this->assertStringEndsWith("}\n", $source, 'لا شيفرة بعد قوس إغلاق الصنف');
    }

    /**
     * بقية جداول الموقع: كل جدول يمرّر عمود هويته بالمساعد ويصرّح به في rawColumns
     * ويستقبل createdRow. الأسماء مختلفة (كائن/مصفوفة) فلكل جدول صيغة المناداة.
     */
    public function test_remaining_datatables_wire_their_identity_columns(): void
    {
        $tables = [
            'DeathsDataTable' => [
                'file' => 'DeathsDataTable.php',
                'call' => "editColumn('identity_number', fn (\$row) => DeceasedIdentityIndex::cell(\$row->identity_number, DeceasedIdentityIndex::fullLabels()))",
                'raw' => "'identity_number'",
            ],
            'PersonsDataTable' => [
                'file' => 'PersonsDataTable.php',
                'call' => "editColumn('CI_ID_NUM', fn (\$row) => DeceasedIdentityIndex::cell(\$row->CI_ID_NUM, DeceasedIdentityIndex::fullLabels()))",
                'raw' => "'CI_ID_NUM'",
            ],
            'ManageTheUserRequestDataTable' => [
                'file' => 'ManageTheUserRequestDataTable.php',
                'call' => "DeceasedIdentityIndex::cell(\$row->data_id_number, DeceasedIdentityIndex::fullLabels())",
                'raw' => "'guardian_id'",
            ],
        ];

        foreach ($tables as $name => $wiring) {
            $source = (string) file_get_contents(app_path('DataTables/' . $wiring['file']));

            $this->assertStringContainsString($wiring['call'], $source, $name . ' لم يُوصل عمود هويته');
            $this->assertMatchesRegularExpression(
                "/rawColumns\(\[[^\]]*" . preg_quote($wiring['raw'], '/') . "[^\]]*\]\)/",
                $source,
                $name . ' لم يصرّح عن عموده في rawColumns'
            );
            $this->assertStringContainsString("'createdRow' => DeceasedIdentityIndex::createdRowOption()", $source, $name . ' بلا createdRow');
        }
    }

    /**
     * البحث الشامل: الصفحات تصل من SearchService بلا وسم، فيُضاف في المتحكم
     * لهويات صفحة النتائج فقط.
     */
    public function test_search_results_carry_the_deceased_label_of_their_own_page(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048002', 'status' => 'متوفى']);

        $controller = new SearchOnRecordsController(new SearchService());
        $method = new \ReflectionMethod($controller, 'markDeceasedRows');
        $method->setAccessible(true);
        $rows = $method->invoke($controller, [
            ['identity_number' => '4048001'],
            ['identity_number' => '٤٠٤٨٠٠٢'],
            ['identity_number' => '4048003'],
            ['identity_number' => null],
        ]);

        $this->assertSame('الأب المتوفى', $rows[0]['deceased_label']);
        $this->assertSame('قائمة الوفيات', $rows[1]['deceased_label'], 'معروضة بالعربية ومخزّنة باللاتينية');
        $this->assertNull($rows[2]['deceased_label'], 'حيّ لا يوسم');
        $this->assertNull($rows[3]['deceased_label'], 'هوية فارغة بلا وسم');
    }

    /** نتائج البحث تُبنى بالـ JS، فيُثبت هنا أن راسم الصف يقرأ deceased_label. */
    public function test_search_results_script_marks_the_deceased_row_and_cell(): void
    {
        $script = (string) file_get_contents(public_path('js/search-results.js'));

        $this->assertStringContainsString("if (record.deceased_label) row.classList.add('is-deceased');", $script);
        $this->assertStringContainsString("identityCell(record)", $script);
        $this->assertStringContainsString("td.classList.add('deceased-id');", $script);
        $this->assertStringNotContainsString("row.append(element('td', record.full_name || 'غير محدد'), element('td', record.identity_number", $script, 'خلية الهوية تمرّ بالمساعد لا بالنص الخام');

        $css = (string) file_get_contents(public_path('css/deceased-highlight.css'));
        $this->assertStringContainsString("\n.deceased-id {", $css, 'الصنف يلبس td و span معًا');
    }

    /**
     * جدول الكفالات والجدول الموحّد: الكفالات كائنات، والموحّد مصفوفات من
     * CollectionDataTable — فصيغة المناداة تختلف والقاعدة واحدة.
     */
    public function test_sponsorships_and_unified_tables_wire_every_identity_column(): void
    {
        $sponsorships = (string) file_get_contents(app_path('DataTables/SponsorshipsDataTable.php'));
        $this->assertStringContainsString("editColumn('identity_number', function (\$row) {\n                return DeceasedIdentityIndex::cell(\$row->identity_number, DeceasedIdentityIndex::fullLabels());", $sponsorships);
        $this->assertStringContainsString("DeceasedIdentityIndex::cell(\$row->guardian_identity_number, DeceasedIdentityIndex::fullLabels())", $sponsorships);
        $this->assertStringContainsString('DeceasedIdentityIndex::cell($approvedAccount->person_owner_identity_number, DeceasedIdentityIndex::fullLabels())', $sponsorships);
        foreach (['identity_number', 'guardian_identity', 'account_holder_id'] as $column) {
            $this->assertMatchesRegularExpression("/rawColumns\(\[[^\]]*'" . $column . "'[^\]]*\]\)/", $sponsorships, $column . ' غير مصرّح به');
        }
        $this->assertStringContainsString("'createdRow' => DeceasedIdentityIndex::createdRowOption()", $sponsorships);

        $unified = (string) file_get_contents(app_path('DataTables/UnifiedPeopleDataTable.php'));
        $this->assertStringContainsString("editColumn('identity_number', fn (\$row) => DeceasedIdentityIndex::cell(\$row['identity_number'] ?? null, DeceasedIdentityIndex::fullLabels()))", $unified);
        $this->assertMatchesRegularExpression("/rawColumns\(\[[^\]]*'identity_number'[^\]]*\]\)/", $unified);
        $this->assertStringContainsString("'createdRow' => DeceasedIdentityIndex::createdRowOption()", $unified);
    }

    /** بوابة الراعي: الخريطة تُبنى من هويات السجل المعروض فقط، لا من الموقع كله. */
    public function test_sponsor_portal_collects_only_the_identities_on_its_page(): void
    {
        $this->schema();
        $session = app('session')->driver();
        $session->start();
        app('request')->setLaravelSession($session);

        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => '4048002']);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048004', 'status' => 'متوفى']);

        $controller = new ShowGeneralRegisrationController();
        $method = new \ReflectionMethod($controller, 'deceasedLabelsFor');
        $method->setAccessible(true);

        $labels = $method->invoke(
            $controller,
            (object) ['identity_number' => '4048005', 'guardian_identity_number' => '4048001'],
            [
                'field_data_id_number' => '4048005',
                'field_father_id' => '4048001',
                'field_mother_id' => '4048002',
                'field_living_mother_id' => '',
                'field_guardian_id_owner' => '4048003',
            ],
            [(object) ['person_id' => '4048004']],
            null
        );

        $this->assertSame(['4048001' => 'الأب المتوفى', '4048002' => 'الأم المتوفاة', '4048004' => 'قائمة الوفيات'], $labels);
        $this->assertArrayNotHasKey('4048006', $labels, 'متوفٍ خارج هذا السجل لا يُسرَّب للراعي');
    }

    /** بوابة الراعي: كل بطاقة هوية تمرّ بالمساعد وترسل وسوم التلوين الحيّ للـ JS المشترك. */
    public function test_sponsor_portal_template_wires_identity_cards(): void
    {
        $blade = (string) file_get_contents(resource_path('views/user/dashboard/component/generalRegisrationIndex.blade.php'));

        foreach ([
            'حارس الخريطة' => '$deceasedLabels = $deceasedLabels ?? [];',
            'خريطة JS' => 'window.DECEASED_LABELS = @json($deceasedLabels);',
            'بطاقة الوالد المتوفى' => 'label($deceasedIdentity, $deceasedLabels)',
            'بطاقة اسم الوالد' => 'label($parentIdentityValue, $deceasedLabels)',
            'حقول الحلقة' => 'label($identityForField, $deceasedLabels)',
            'بطاقة الفرد' => 'label($memberIdentityValue, $deceasedLabels)',
        ] as $label => $needle) {
            $this->assertStringContainsString($needle, $blade, $label . ' لم يُوصل');
        }

        // خمس حاويات: أب/أم متوفيان (موضعان)، عمود الحقل في الحلقة، بطاقة الفرد، وقالب addFamilyMember.
        // ثمان وسوم check: سبعة حقول + سؤال hasAttribute في JS.
        $this->assertSame(5, substr_count($blade, 'data-deceased-card'), 'حاويات التلوين الحيّ');
        $this->assertSame(8, substr_count($blade, 'data-deceased-check'), 'حقول الهوية المراقَبة');
        $this->assertStringContainsString("if (input.hasAttribute('data-deceased-check') && window.deceasedLiveMark)", $blade, 'التعبئة من السجل المدني تُحدّث التلوين');

        $layout = (string) file_get_contents(resource_path('views/user/dashboard/toolbars/index.blade.php'));
        $this->assertStringContainsString('css/deceased-highlight.css', $layout);
        $this->assertStringContainsString('js/deceased-highlight.js', $layout);
    }

    /** التسجيل العام: القيم من old() وحدها، فلا تُكشف هويات خارج ما كتبه الزائر. */
    public function test_public_registration_maps_page_inputs_only(): void
    {
        $create = (string) file_get_contents(resource_path('views/user/generalRegistration/create.blade.php'));
        $this->assertStringContainsString('App\Support\DeceasedIdentityIndex::index(array_filter(array_merge(', $create);
        foreach (["old('data_id_number')", "old('father_id')", "old('deceased_mother_id')", "old('mother_id')", "array_column(\$oldPublicFamilyMembers, 'person_id')", "array_column(\$oldPublicDeceased, 'id_number')"] as $needle) {
            $this->assertStringContainsString($needle, $create, $needle . ' مفقود من خريطة التسجيل العام');
        }
        $this->assertStringNotContainsString('DeceasedIdentityIndex::fullLabels', $create, 'الصفحة العامة لا تطلب خريطة الموقع');
        $this->assertStringContainsString('window.DECEASED_LABELS = @json($deceasedLabels);', $create);

        $layout = (string) file_get_contents(resource_path('views/user/generalRegistration/index.blade.php'));
        $this->assertStringContainsString('css/deceased-highlight.css', $layout);
        $this->assertStringContainsString('js/deceased-highlight.js', $layout);

        $components = [
            'component/baseTap.blade.php' => ["label(old('data_id_number'), \$deceasedLabels)", "label(old('mother_id'), \$deceasedLabels)"],
            'component/deceased.blade.php' => ["label(old('father_id'), \$deceasedLabels)", "label(old('deceased_mother_id'), \$deceasedLabels)"],
            'component/familyMemberFields.blade.php' => ['data-deceased-card', 'data-deceased-check'],
        ];
        foreach ($components as $file => $needles) {
            $source = (string) file_get_contents(resource_path('views/user/generalRegistration/' . $file));
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $source, $file . ': ' . $needle);
            }
        }
    }

    /** تقرير PDF: الـ mPDF وdompdf لا يقرآن ملفات خارجية، فاللون يُكتب inline. */
    public function test_pdf_report_paints_identity_cells_inline(): void
    {
        $blade = (string) file_get_contents(resource_path('views/user/dashboard/pdf/orphan-report.blade.php'));

        $this->assertStringContainsString('App\Support\DeceasedIdentityIndex::index($reportIdentities)', $blade);
        $this->assertStringContainsString("'background-color:#FDE8E8;'", $blade);
        $this->assertStringContainsString("style=\"{{ \$row['styles'][\$fieldIndex] }}\"", $blade);
        $this->assertStringContainsString('$memberDeceasedStyle', $blade);
        $this->assertStringNotContainsString('DeceasedIdentityIndex::fullLabels', $blade, 'التقرير يُسلَّم للراعي فلا يحمل هويات الموقع');
    }

    /** استمارة الأيتام القابلة للطباعة مستقلة عن أصول الإدارة، فخلايا الهوية تُلوَّن inline. */
    public function test_family_report_paints_identity_cells_inline(): void
    {
        $blade = (string) file_get_contents(resource_path('views/admin/dashboard/reports/family_report.blade.php'));

        $this->assertStringContainsString('App\Support\DeceasedIdentityIndex::index(array_filter(array_merge(', $blade);
        $this->assertStringNotContainsString('DeceasedIdentityIndex::fullLabels', $blade);
        foreach ([
            '$deceasedCellStyle($selectedMember->person_id)',
            '$deceasedCellStyle($guardian->data_id_number)',
            '$deceasedCellStyle($member->person_id)',
            '$deceasedCellStyle(optional($deadPeople)->father_id)',
            '$deceasedCellStyle(optional($deadPeople)->mother_id)',
            '$deceasedCellStyle($ad->person_id)',
            '$deceasedCellStyle($liveMother->person_id)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $blade, 'خلية بلا تلوين: ' . $needle);
        }
    }

    /** معاينة التسجيل العام: أحمر واحد للمعنى الواحد (متوفى) بدل الألوان المكرّرة. */
    public function test_preview_reuses_the_approved_tint_variable(): void
    {
        foreach ([
            'views/user/generalRegistration/javascript/showInsertedData.blade.php',
            'views/admin/dashboard/records_management/sections/deceased.blade.php',
            'views/admin/dashboard/records_management/javascript_create.blade.php',
            'views/admin/dashboard/records_management/editSectionJavascript/viewFinalInformation.blade.php',
        ] as $view) {
            $source = (string) file_get_contents(resource_path($view));
            $this->assertStringContainsString('var(--deceased-tint', $source, $view . ' ما زال بلون منفصل');
            $this->assertStringNotContainsString('background:#fff3f3', $source, $view . ' فيه لون قديم');
            $this->assertStringNotContainsString('background:#fff8f8', $source, $view . ' فيه لون قديم');
        }
    }

    /** التلوين الحيّ مشترك بين البوابة والتسجيل العام، بحدّ أدنى من الكود في الملف الثابت. */
    public function test_shared_script_marks_typed_identity_inputs(): void
    {
        $script = (string) file_get_contents(public_path('js/deceased-highlight.js'));

        foreach ([
            'window.deceasedNormalize = function (identity)',
            "digits.length >= 3 ? digits : ''",
            'window.deceasedLiveMark = function (input)',
            "input.closest('[data-deceased-card]')",
            "card.classList.toggle('is-deceased', label !== '')",
            "querySelector('[data-deceased-badge]')",
            "addEventListener('input'",
            "matches('[data-deceased-check]')",
        ] as $needle) {
            $this->assertStringContainsString($needle, $script, 'السكريبت المشترك بلا: ' . $needle);
        }
    }

    /** قوالب B3 الجديدة تُترجم إلى PHP صالح (أخطاء المناداة تظهر هنا لا في المتصفح). */
    public function test_b3_templates_compile_to_valid_php(): void
    {
        $views = [
            'user/dashboard/component/generalRegisrationIndex',
            'user/generalRegistration/create',
            'user/generalRegistration/component/baseTap',
            'user/generalRegistration/component/deceased',
            'user/generalRegistration/component/familyMemberFields',
            'user/generalRegistration/index',
            'user/dashboard/pdf/orphan-report',
            'admin/dashboard/reports/family_report',
            'admin/dashboard/records_management/sections/deceased',
            'admin/dashboard/records_management/javascript_create',
            'admin/dashboard/records_management/editSectionJavascript/viewFinalInformation',
            'user/generalRegistration/javascript/showInsertedData',
        ];

        foreach ($views as $view) {
            $compiled = Blade::compileString((string) file_get_contents(resource_path('views/' . $view . '.blade.php')));
            $file = $this->isolatedStorage . '/compiled-' . str_replace('/', '-', $view) . '.php';
            file_put_contents($file, $compiled);

            exec('php -l ' . escapeshellarg($file) . ' 2>&1', $output, $exitCode);
            $this->assertSame(0, $exitCode, $view . ' ترجم إلى PHP غير صالح: ' . implode("\n", $output));
            $output = [];
        }
    }

    /** ترجمة Blade تكفي لكشف خطأ صياغة؛ الشكل النهائي يحتاج متصفحًا. */
    public function test_show_template_compiles_to_valid_php(): void
    {
        $compiled = Blade::compileString((string) file_get_contents(resource_path('views/admin/dashboard/records_management/show.blade.php')));
        $file = $this->isolatedStorage . '/compiled-show.php';
        file_put_contents($file, $compiled);

        exec('php -l ' . escapeshellarg($file) . ' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, 'Blade ترجم إلى PHP غير صالح: ' . implode("\n", $output));
    }

    /** الفهرس يرسل نصوصًا لا أعدادًا: المقارنة العددية تُهمل فهرس VARCHAR على الإنتاج. */
    public function test_identity_candidates_reach_the_query_as_strings(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027699', 'father_id' => '4048001', 'mother_id' => null]);

        $bindings = [];
        DB::listen(function ($query) use (&$bindings): void {
            if (str_contains($query->sql, 'father_id')) {
                $bindings = array_merge($bindings, $query->bindings);
            }
        });

        DeceasedIdentityIndex::index(['4048001', '٤٠٤٨٠٠١']);

        $this->assertNotSame([], $bindings, 'لم تُلتقط استعلامات الهوية');
        foreach ($bindings as $value) {
            $this->assertIsString($value, 'مرشّح الهوية يصل نصًّا ليطابق عمود VARCHAR بفهرسه');
        }
    }

    /** الأصفار السابقة كانت تسقط لأن قيمة الهوية كانت تُخزن في مفتاح مصفوفة. */
    public function test_leading_zero_identity_still_matches_the_stored_spelling(): void
    {
        $this->schema();
        DB::table('additional_deceased')->insert(['re_file_id' => '027698', 'person_id' => '0012345']);

        $labels = DeceasedIdentityIndex::index(['0012345']);

        $this->assertArrayHasKey('0012345', $labels, 'هوية نصية بأصفار سابقة تظل مقيّمة');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->isolatedStorage, true);
        parent::tearDown();
    }
}
