<?php

namespace Tests\Feature;

use App\Models\Sponsorship;
use App\Services\ChildFormExportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Tests\TestCase;

class ChildFormExportTest extends TestCase
{
    private string $isolatedStorage;

    private string $templatePath;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/child-form-export-' . bin2hex(random_bytes(8));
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
        $this->templatePath = public_path('templates/child_form_template.xlsx');
        $this->createSchema();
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
        Schema::create('data', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->string('data_relationship')->nullable();
            $table->date('data_birth_date')->nullable();
            $table->string('data_phone_number')->nullable();
            $table->string('data_alt_phone_number')->nullable();
            $table->string('data_address_before_displacement')->nullable();
            $table->string('data_current_address')->nullable();
            $table->integer('data_number_of_individuals')->nullable();
            $table->integer('data_number_female')->nullable();
            $table->integer('data_number_mail')->nullable();
            $table->unsignedBigInteger('data_city')->nullable();
            $table->unsignedBigInteger('data_province')->nullable();
            $table->timestamps();
        });

        Schema::create('re_people', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->bigInteger('person_id')->nullable();
            $table->date('person_birth_date')->nullable();
            $table->integer('person_age')->nullable();
            $table->integer('person_gender')->nullable();
            $table->unsignedBigInteger('person_health_status')->nullable();
            $table->text('person_health_note')->nullable();
            $table->text('person_note')->nullable();
            $table->unsignedBigInteger('person_type_of_guarantee')->nullable();
            $table->timestamps();
        });

        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->string('sponsoring_organization')->nullable();
            $table->string('internal_file_number')->nullable();
            $table->string('external_file_number')->nullable();
            $table->string('relation_id_number')->nullable();
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->date('sponsored_birth_date')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_identity_number')->nullable();
            $table->integer('sponsorship_duration_months')->nullable();
            $table->date('sponsorship_start_date')->nullable();
            $table->date('sponsorship_end_date')->nullable();
            $table->unsignedBigInteger('sponsorship_type_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->string('person_type')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_general_registration_field_values', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sponsorship_id')->nullable();
            $table->string('field_key')->nullable();
            $table->text('field_value')->nullable();
            $table->timestamps();
        });

        Schema::create('dead_people', function (Blueprint $table): void {
            $table->string('re_file_id')->primary();
            $table->string('father_first_name')->nullable();
            $table->string('father_second_name')->nullable();
            $table->string('father_third_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('father_id')->nullable();
            $table->date('father_death_date')->nullable();
            $table->unsignedBigInteger('father_death_reason')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_second_name')->nullable();
            $table->string('mother_third_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->string('mother_id')->nullable();
            $table->date('mother_death_date')->nullable();
            $table->unsignedBigInteger('mother_death_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('guardian_bank_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('guardian_registration')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('iban_usd')->nullable();
            $table->string('iban_shekel')->nullable();
            $table->string('re_id_number')->nullable();
            $table->string('re_guardian_name')->nullable();
            $table->string('re_phone_number')->nullable();
            $table->string('person_owner_identity_number')->nullable();
            $table->integer('check_account')->default(0);
            $table->timestamps();
        });

        Schema::create('category_of_relations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('attribute')->nullable();
        });

        Schema::create('bank_names', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });

        Schema::create('health_statuses', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });

        Schema::create('death_reasons', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });
    }

    private function seedRichRecord(): int
    {
        DB::table('re_people')->insert([
            'person_id' => 1234567890,
            'first_name' => 'أحمد',
            'second_name' => 'محمد',
            'third_name' => 'علي',
            'last_name' => 'حسن',
            'person_birth_date' => '2014-01-05',
            'person_gender' => 1,
        ]);

        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '111111111',
            'data_first_name' => 'وليد',
            'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمد',
            'data_family_name' => 'حسن',
            'data_relationship' => 3,
            'data_phone_number' => '0599000111',
            'data_alt_phone_number' => '0598111222',
            'data_address_before_displacement' => 'حلب - الشارع القديم',
            'data_current_address' => 'حلب - المباركة',
            'data_number_of_individuals' => 4,
            'data_number_female' => 2,
            'data_number_mail' => 2,
        ]);

        DB::table('category_of_relations')->insert(['id' => 3, 'attribute' => 'خالة']);

        $sponsorshipId = DB::table('sponsorships')->insertGetId([
            'identity_number' => '1234567890',
            'orphan_name' => 'أحمد محمد علي حسن',
            'sponsored_birth_date' => '2015-03-10',
            'guardian_name' => 'وليد أحمد محمد حسن',
            'guardian_identity_number' => '111111111',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'sponsoring_organization' => 'جمعية الخير',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $portalFields = [
            'field_mother_status' => 'حية',
            'field_living_mother_first_name' => 'فاطمة',
            'field_living_mother_second_name' => 'عمر',
            'field_living_mother_third_name' => 'سالم',
            'field_living_mother_last_name' => 'حسن',
            'field_living_mother_id' => '999888777',
        ];
        foreach ($portalFields as $key => $value) {
            DB::table('portal_general_registration_field_values')->insert([
                'sponsorship_id' => $sponsorshipId,
                'field_key' => $key,
                'field_value' => $value,
            ]);
        }

        DB::table('guardian_bank_accounts')->insert([
            'guardian_registration' => 200,
            'bank_name' => 1,
            're_guardian_name' => 'فاطمة عمر سالم',
            'person_owner_identity_number' => '999888777',
            're_phone_number' => '0599444555',
            'iban_shekel' => 'PS92PALS000000000123456789012',
            'iban_usd' => 'PS92PALS000000000987654321098',
            'check_account' => 1,
        ]);

        DB::table('guardian_bank_accounts')->insert([
            'guardian_registration' => 200,
            'bank_name' => 1,
            're_guardian_name' => 'غير مفعّل',
            'check_account' => 0,
        ]);

        return $sponsorshipId;
    }

    private function generate(array $extraColumns = []): Spreadsheet
    {
        $rows = Sponsorship::query()->orderBy('id')->get();

        return app(ChildFormExportService::class)->generate($rows, $extraColumns);
    }

    private function cell(Spreadsheet $ss, string $address)
    {
        return $ss->getActiveSheet()->getCell($address)->getValue();
    }

    public function test_template_layout_is_preserved_and_single_row_is_mapped(): void
    {
        $this->seedRichRecord();

        $extraColumns = [
            'internal_file_number' => [
                'title' => 'رقم الملف الداخلي',
                'callback' => fn ($s) => $s->internal_file_number ?: '-',
            ],
        ];

        $ss = $this->generate($extraColumns);

        $this->assertSame('معلومات عن اليتيم', trim((string) $this->cell($ss, 'A1')));
        $this->assertSame('معلومات عن الام', trim((string) $this->cell($ss, 'I1')));
        $this->assertSame('معلومات عن المعيل', trim((string) $this->cell($ss, 'L1')));
        $this->assertSame('السكن', trim((string) $this->cell($ss, 'R1')));
        $this->assertSame('معلومات الحساب البنكي', trim((string) $this->cell($ss, 'T1')));

        $this->assertSame('#', $this->cell($ss, 'A2'));
        $this->assertSame('رقم الهوية', $this->cell($ss, 'B2'));
        $this->assertSame('الاسم الأول', $this->cell($ss, 'C2'));
        $this->assertSame('اسم الأب', $this->cell($ss, 'D2'));
        $this->assertSame('اسم الجد', $this->cell($ss, 'E2'));
        $this->assertSame('اسم العائلة', $this->cell($ss, 'F2'));
        $this->assertSame('تاريخ الميلاد', $this->cell($ss, 'G2'));
        $this->assertSame('الجنس', $this->cell($ss, 'H2'));
        $this->assertSame('الاسم الرباعي', $this->cell($ss, 'I2'));
        $this->assertSame('رقم هوية الأم', $this->cell($ss, 'J2'));
        $this->assertSame('على قيد الحياة؟', $this->cell($ss, 'K2'));
        $this->assertSame('الاسم الرباعي', $this->cell($ss, 'L2'));
        $this->assertSame('رقم الهوية', $this->cell($ss, 'M2'));
        $this->assertSame('صلة القرابة', $this->cell($ss, 'N2'));
        $this->assertSame('عدد من يعيلهم', $this->cell($ss, 'O2'));
        $this->assertSame('رقم الهاتف', $this->cell($ss, 'P2'));
        $this->assertSame('رقم الهاتف احتياط', $this->cell($ss, 'Q2'));
        $this->assertSame('العنوان السابق', $this->cell($ss, 'R2'));
        $this->assertSame('العنوان الحالي مفصلاً', $this->cell($ss, 'S2'));
        $this->assertSame('اسم صاحب الحساب', $this->cell($ss, 'T2'));
        $this->assertSame('هوية صاحب الحساب', $this->cell($ss, 'U2'));
        $this->assertSame('رقم الحساب', $this->cell($ss, 'V2'));
        $this->assertSame('رقم الجوال', $this->cell($ss, 'W2'));
        $this->assertSame('الايبان شيكل', $this->cell($ss, 'X2'));
        $this->assertSame('الايبان دولار', $this->cell($ss, 'Y2'));
        $this->assertSame('رقم الملف الداخلي', $this->cell($ss, 'Z2'));

        $this->assertSame(1, $this->cell($ss, 'A3'));
        $this->assertSame('1234567890', $this->cell($ss, 'B3'));
        $this->assertSame('أحمد', $this->cell($ss, 'C3'));
        $this->assertSame('محمد', $this->cell($ss, 'D3'));
        $this->assertSame('علي', $this->cell($ss, 'E3'));
        $this->assertSame('حسن', $this->cell($ss, 'F3'));
        $this->assertSame('2015-03-10', $this->cell($ss, 'G3'));
        $this->assertSame('ذكر', $this->cell($ss, 'H3'));
        $this->assertSame('فاطمة عمر سالم حسن', $this->cell($ss, 'I3'));
        $this->assertSame('999888777', $this->cell($ss, 'J3'));
        $this->assertSame('نعم', $this->cell($ss, 'K3'));
        $this->assertSame('وليد أحمد محمد حسن', $this->cell($ss, 'L3'));
        $this->assertSame('111111111', $this->cell($ss, 'M3'));
        $this->assertSame('خالة', $this->cell($ss, 'N3'));
        $this->assertSame(4, $this->cell($ss, 'O3'));
        $this->assertSame('0599000111', $this->cell($ss, 'P3'));
        $this->assertSame('0598111222', $this->cell($ss, 'Q3'));
        $this->assertSame('حلب - الشارع القديم', $this->cell($ss, 'R3'));
        $this->assertSame('حلب - المباركة', $this->cell($ss, 'S3'));
        $this->assertSame('فاطمة عمر سالم', $this->cell($ss, 'T3'));
        $this->assertSame('999888777', $this->cell($ss, 'U3'));
        $this->assertNull($this->cell($ss, 'V3'));
        $this->assertSame('0599444555', $this->cell($ss, 'W3'));
        $this->assertSame('PS92PALS000000000123456789012', $this->cell($ss, 'X3'));
        $this->assertSame('PS92PALS000000000987654321098', $this->cell($ss, 'Y3'));
        $this->assertSame('100', $this->cell($ss, 'Z3'));

        $this->assertStringContainsString('توضيحات', (string) $this->cell($ss, 'A53'));
    }

    public function test_missing_values_leave_template_cells_empty_but_extra_columns_keep_dash(): void
    {
        $sponsorshipId = DB::table('sponsorships')->insertGetId([
            'guardian_name' => 'سالم أحمد عمر',
            'internal_file_number' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => $sponsorshipId,
            'field_key' => 'field_mother_status',
            'field_value' => 'غير محدد',
        ]);

        $extraColumns = [
            'internal_file_number' => [
                'title' => 'رقم الملف الداخلي',
                'callback' => fn ($s) => $s->internal_file_number ?: '-',
            ],
        ];

        $ss = $this->generate($extraColumns);

        $this->assertNull($this->cell($ss, 'B3'));
        $this->assertNull($this->cell($ss, 'C3'));
        $this->assertNull($this->cell($ss, 'G3'));
        $this->assertNull($this->cell($ss, 'H3'));
        $this->assertNull($this->cell($ss, 'I3'));
        $this->assertNull($this->cell($ss, 'J3'));
        $this->assertNull($this->cell($ss, 'K3'));
        $this->assertSame('سالم أحمد عمر', $this->cell($ss, 'L3'));
        $this->assertNull($this->cell($ss, 'N3'));
        $this->assertNull($this->cell($ss, 'O3'));
        $this->assertNull($this->cell($ss, 'T3'));
        $this->assertNull($this->cell($ss, 'X3'));
        $this->assertNull($this->cell($ss, 'Y3'));
        $this->assertSame('-', $this->cell($ss, 'Z3'));
    }

    public function test_orphan_name_falls_back_when_re_people_missing(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '555000111',
            'orphan_name' => 'ريم خالد يوسف علي',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ss = $this->generate();

        $this->assertSame('ريم', $this->cell($ss, 'C3'));
        $this->assertSame('خالد', $this->cell($ss, 'D3'));
        $this->assertSame('يوسف', $this->cell($ss, 'E3'));
        $this->assertSame('علي', $this->cell($ss, 'F3'));
    }

    public function test_mother_deceased_uses_dead_people_record(): void
    {
        $sponsorshipId = DB::table('sponsorships')->insertGetId([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => $sponsorshipId,
            'field_key' => 'field_mother_status',
            'field_value' => 'متوفية',
        ]);

        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'mother_first_name' => 'سعاد',
            'mother_second_name' => 'محمد',
            'mother_third_name' => 'سالم',
            'mother_last_name' => 'حسن',
            'mother_id' => '777666555',
        ]);

        // صف ضابط: أم على قيد الحياة، لا في dead_people ولا في قائمة الوفيات
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567891',
            'internal_file_number' => '101',
            'relation_id_number' => '201',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ss = $this->generate();

        $this->assertSame('سعاد محمد سالم حسن', $this->cell($ss, 'I3'));
        $this->assertSame('777666555', $this->cell($ss, 'J3'));
        $this->assertSame('لا', $this->cell($ss, 'K3'));

        // وفاة الأم لا تلوّن صف المكفول الحي؛ التلوين من هويته هو (اختبار التلوين منفصل)
        $this->assertSame(Fill::FILL_NONE, $ss->getActiveSheet()->getStyle('A3:Y3')->getFill()->getFillType());
        $this->assertSame(Fill::FILL_NONE, $ss->getActiveSheet()->getStyle('A4:Y4')->getFill()->getFillType());
    }

    public function test_dependents_uses_children_sum_when_individuals_include_guardian(): void
    {
        DB::table('data')->insert([
            'file_id_number' => '300',
            'data_id_number' => '222222222',
            'data_number_of_individuals' => 5,
            'data_number_female' => 2,
            'data_number_mail' => 2,
        ]);

        DB::table('sponsorships')->insert([
            'guardian_identity_number' => '222222222',
            'relation_id_number' => '300',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ss = $this->generate();

        $this->assertSame(4, $this->cell($ss, 'O3'));
    }

    public function test_over_fifty_rows_extends_numbering_and_keeps_notes_block_last(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            DB::table('sponsorships')->insert([
                'identity_number' => (string) (900000000 + $i),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $ss = $this->generate();

        $this->assertSame(1, $this->cell($ss, 'A3'));
        $this->assertSame(50, $this->cell($ss, 'A52'));
        $this->assertSame(51, $this->cell($ss, 'A53'));
        $this->assertSame(60, $this->cell($ss, 'A62'));
        $this->assertSame('900000051', $this->cell($ss, 'B53'));
        $this->assertSame('900000060', $this->cell($ss, 'B62'));
        $this->assertStringContainsString('توضيحات', (string) $this->cell($ss, 'A63'));
    }

    public function test_bank_name_extra_column_resolves_description_without_check_flag(): void
    {
        $this->seedRichRecord();
        DB::table('bank_names')->insert(['id' => 1, 'description' => 'بنك فلسطين']);

        $service = app(ChildFormExportService::class);
        $rows = Sponsorship::query()->orderBy('id')->get();
        $ss = $service->generate($rows, []);

        $this->assertSame('بنك فلسطين', $service->bankNameFor($rows->first()));
    }

    public function test_full_export_route_downloads_child_form_workbook(): void
    {
        $adminModel = $this->seedFullExportRouteContext();

        $response = $this->actingAs($adminModel)
            ->get('/admin/sponsorships/export?export_type=full');

        $response->assertStatus(200);
        $this->assertStringContainsString('sponsorships_', $response->headers->get('content-disposition'));

        $temp = tempnam(sys_get_temp_dir(), 'child_form_export_') . '.xlsx';
        copy($response->getFile()->getPathname(), $temp);
        $ss = IOFactory::load($temp);
        unlink($temp);

        $this->assertSame('رقم الهوية', $ss->getActiveSheet()->getCell('B2')->getValue());
        $this->assertSame('1234567890', $ss->getActiveSheet()->getCell('B3')->getValue());
        $this->assertSame('وليد أحمد محمد حسن', $ss->getActiveSheet()->getCell('L3')->getValue());
        $this->assertSame('الإسم', $ss->getActiveSheet()->getCell('Z2')->getValue());
        $this->assertSame('أحمد محمد علي حسن', $ss->getActiveSheet()->getCell('Z3')->getValue());
        $this->assertSame('حلب', $ss->getActiveSheet()->getCell('AI3')->getValue());
        $this->assertSame('الحالة الصحية', $ss->getActiveSheet()->getCell('AM2')->getValue());
        $this->assertSame('وصف الحالة الصحية', $ss->getActiveSheet()->getCell('AN2')->getValue());
        $this->assertSame('-', $ss->getActiveSheet()->getCell('AM3')->getValue());
        $this->assertSame('-', $ss->getActiveSheet()->getCell('AN3')->getValue());
        $this->assertStringContainsString('توضيحات', (string) $ss->getActiveSheet()->getCell('A53')->getValue());

        // لا يظهر أي عمود مرتين داخل الملف: الأعمدة الإضافية فريدة ولا تكرر أعمدة الاستمارة A–Y
        $extras = $this->extraHeaders($ss);
        $this->assertSame($extras, array_values(array_unique($extras)));
        $templateHeaders = array_map(
            fn (string $col) => trim((string) $ss->getActiveSheet()->getCell($col . '2')->getValue()),
            range('B', 'Y')
        );
        $this->assertEmpty(array_intersect($extras, $templateHeaders));
    }

    public function test_health_status_prefers_re_people_catalog_description(): void
    {
        $this->seedRichRecord();
        $this->seedHealthStatuses();
        DB::table('re_people')->where('person_id', 1234567890)->update(['person_health_status' => 3]);

        $this->assertSame('مريض', $this->healthStatusValue());
    }

    public function test_health_status_falls_back_to_portal_value_when_re_people_empty(): void
    {
        $sponsorshipId = $this->seedRichRecord();
        $this->seedHealthStatuses();
        $this->seedPortalHealth($sponsorshipId, 'جريح');

        $this->assertSame('جريح', $this->healthStatusValue());
    }

    public function test_health_status_translates_numeric_portal_value_to_catalog_description(): void
    {
        $sponsorshipId = $this->seedRichRecord();
        $this->seedHealthStatuses();
        $this->seedPortalHealth($sponsorshipId, '3');

        $this->assertSame('مريض', $this->healthStatusValue());
    }

    public function test_health_status_without_any_source_returns_null(): void
    {
        $this->seedRichRecord();
        $this->seedHealthStatuses();
        DB::table('re_people')->where('person_id', 1234567890)->update(['person_health_status' => 0]);

        $this->assertNull($this->healthStatusValue());
    }

    public function test_health_status_returns_null_when_person_is_missing(): void
    {
        $this->seedRichRecord();
        $this->seedHealthStatuses();
        DB::table('re_people')->where('person_id', 1234567890)->delete();

        $this->assertNull($this->healthStatusValue());
    }

    public function test_health_description_prefers_person_health_note(): void
    {
        $this->seedRichRecord();
        DB::table('re_people')->where('person_id', 1234567890)
            ->update(['person_health_note' => 'ضمور عضلي', 'person_note' => 'سليم']);

        $this->assertSame('ضمور عضلي', $this->healthDescriptionValue());
    }

    public function test_health_description_falls_back_to_person_note_when_health_note_blank(): void
    {
        $this->seedRichRecord();
        DB::table('re_people')->where('person_id', 1234567890)
            ->update(['person_health_note' => '   ', 'person_note' => 'سليم']);

        $this->assertSame('سليم', $this->healthDescriptionValue());
    }

    public function test_health_description_returns_null_when_both_notes_blank(): void
    {
        $this->seedRichRecord();
        DB::table('re_people')->where('person_id', 1234567890)
            ->update(['person_health_note' => null, 'person_note' => '']);

        $this->assertNull($this->healthDescriptionValue());
    }

    public function test_full_export_appends_derived_columns_last_even_when_visible_columns_are_filtered(): void
    {
        $adminModel = $this->seedFullExportRouteContext();
        $this->seedHealthStatuses();
        DB::table('re_people')->insert([
            'person_id' => 1234567890,
            'first_name' => 'أحمد',
            'last_name' => 'حسن',
            'person_health_status' => 4,
            'person_note' => 'يستخدم نظارة',
        ]);

        $response = $this->actingAs($adminModel)
            ->get('/admin/sponsorships/export?export_type=full&visible_columns[]=sponsor_name');

        $response->assertStatus(200);

        $temp = tempnam(sys_get_temp_dir(), 'child_form_export_') . '.xlsx';
        copy($response->getFile()->getPathname(), $temp);
        $ss = IOFactory::load($temp);
        unlink($temp);

        $this->assertSame(
            [
                'إسم المؤسسة الكافلة',
                'الحالة الصحية',
                'وصف الحالة الصحية',
                'اسم الأب المتوفى',
                'هوية الأب',
                'تاريخ وفاة الأب',
                'سبب وفاة الأب',
                'تاريخ وفاة الأم',
                'سبب وفاة الأم',
            ],
            $this->extraHeaders($ss)
        );
        $this->assertSame('مريض مزمن', $this->cell($ss, 'AA3'));
        $this->assertSame('يستخدم نظارة', $this->cell($ss, 'AB3'));
        $this->assertSame('-', $this->cell($ss, 'AC3'));
    }

    public function test_deceased_father_and_mother_data_resolves_from_dead_people_record(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('death_reasons')->insert([
            ['id' => 1, 'description' => 'مرض'],
            ['id' => 2, 'description' => 'حادث'],
        ]);
        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'father_first_name' => 'خالد',
            'father_second_name' => 'يوسف',
            'father_third_name' => 'سليم',
            'father_last_name' => 'حسن',
            'father_id' => '111222333',
            'father_death_date' => '2020-05-12',
            'father_death_reason' => 2,
            'mother_first_name' => 'سعاد',
            'mother_second_name' => 'محمد',
            'mother_third_name' => 'سالم',
            'mother_last_name' => 'حسن',
            'mother_id' => '777666555',
            'mother_death_date' => '2022-01-03',
            'mother_death_reason' => 1,
        ]);

        [$service, $sponsorship] = $this->exportContext();

        $this->assertSame('خالد يوسف سليم حسن', $service->deceasedFatherNameFor($sponsorship));
        $this->assertSame('111222333', $service->deceasedFatherIdFor($sponsorship));
        $this->assertSame('2020-05-12', $service->deceasedFatherDeathDateFor($sponsorship));
        $this->assertSame('حادث', $service->deceasedFatherDeathReasonFor($sponsorship));
        $this->assertSame('2022-01-03', $service->deceasedMotherDeathDateFor($sponsorship));
        $this->assertSame('مرض', $service->deceasedMotherDeathReasonFor($sponsorship));
    }

    public function test_deceased_parent_fields_are_null_without_dead_people_record(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        [$service, $sponsorship] = $this->exportContext();

        $this->assertNull($service->deceasedFatherNameFor($sponsorship));
        $this->assertNull($service->deceasedFatherIdFor($sponsorship));
        $this->assertNull($service->deceasedFatherDeathDateFor($sponsorship));
        $this->assertNull($service->deceasedFatherDeathReasonFor($sponsorship));
        $this->assertNull($service->deceasedMotherDeathDateFor($sponsorship));
        $this->assertNull($service->deceasedMotherDeathReasonFor($sponsorship));
    }

    public function test_zero_father_id_is_not_an_identity(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'father_first_name' => 'خالد',
            'father_id' => '0',
        ]);

        [$service, $sponsorship] = $this->exportContext();

        $this->assertSame('خالد', $service->deceasedFatherNameFor($sponsorship));
        $this->assertNull($service->deceasedFatherIdFor($sponsorship));
    }

    public function test_dead_people_row_with_zero_mother_id_is_not_death_evidence(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('category_of_relations')->insert(['id' => 5, 'attribute' => 'خالة']);
        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '111111111',
            'data_first_name' => 'هدى',
            'data_family_name' => 'حسن',
            'data_relationship' => 5,
        ]);

        // وفاة الأب فقط؛ عمود mother_id بقيمة العمود الافتراضية صفر بدون أي بيان للأم
        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'father_first_name' => 'محمد',
            'father_last_name' => 'حسن',
            'father_death_date' => '2023-12-05',
            'mother_id' => '0',
        ]);

        $ss = $this->generate();

        $this->assertNull($this->cell($ss, 'K3'));
        $this->assertNull($this->cell($ss, 'I3'));
        $this->assertNull($this->cell($ss, 'J3'));
    }

    public function test_guardian_being_the_mother_overrides_dead_people_inference(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'guardian_identity_number' => '400998464',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('category_of_relations')->insert(['id' => 1, 'attribute' => 'الأم']);
        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '400998464',
            'data_first_name' => 'غادة',
            'data_father_name' => 'سائد',
            'data_grand_father_name' => 'نبيل',
            'data_family_name' => 'العديني',
            'data_relationship' => 1,
        ]);

        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'mother_first_name' => 'غادة',
            'mother_last_name' => 'العديني',
            'mother_id' => '400998464',
        ]);

        $ss = $this->generate();

        $this->assertSame('نعم', $this->cell($ss, 'K3'));
    }

    public function test_explicit_portal_mother_status_still_wins_over_guardian_being_the_mother(): void
    {
        $sponsorshipId = DB::table('sponsorships')->insertGetId([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'guardian_identity_number' => '400998464',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('category_of_relations')->insert(['id' => 1, 'attribute' => 'الأم']);
        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '400998464',
            'data_first_name' => 'غادة',
            'data_family_name' => 'العديني',
            'data_relationship' => 1,
        ]);

        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => $sponsorshipId,
            'field_key' => 'field_mother_status',
            'field_value' => 'متوفية',
        ]);

        $ss = $this->generate();

        $this->assertSame('لا', $this->cell($ss, 'K3'));
    }

    public function test_deceased_mother_sponsorship_keeps_dead_people_inference_over_guardian_relation(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'guardian_identity_number' => '400998464',
            'person_type' => 'deceased_mother',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('category_of_relations')->insert(['id' => 1, 'attribute' => 'الأم']);
        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '400998464',
            'data_first_name' => 'غادة',
            'data_family_name' => 'العديني',
            'data_relationship' => 1,
        ]);

        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'mother_first_name' => 'غادة',
            'mother_last_name' => 'العديني',
            'mother_id' => '400998464',
            'mother_death_date' => '2024-01-10',
        ]);

        $ss = $this->generate();

        $this->assertSame('لا', $this->cell($ss, 'K3'));
    }

    public function test_nonzero_dead_people_mother_id_without_names_still_counts_as_mother_data(): void
    {
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'mother_id' => '777666555',
        ]);

        $ss = $this->generate();

        $this->assertSame('لا', $this->cell($ss, 'K3'));
        $this->assertSame('777666555', $this->cell($ss, 'J3'));
    }

    public function test_row_tint_follows_the_child_identity_number_only(): void
    {
        // صفّان: الأول أمّه متوفاة وهو حي، والثاني المكفول نفسه متوفى.
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('dead_people')->insert([
            're_file_id' => '200',
            'mother_first_name' => 'سعاد',
            'mother_id' => '777666555',
        ]);

        DB::table('sponsorships')->insert([
            'identity_number' => '555555555',
            'internal_file_number' => '300',
            'relation_id_number' => '400',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('dead_people')->insert([
            're_file_id' => '400',
            'father_id' => '555555555',
        ]);

        $ss = $this->generate();

        $motherDeceasedChildAlive = $ss->getActiveSheet()->getStyle('A3:Y3')->getFill();
        $this->assertSame(Fill::FILL_NONE, $motherDeceasedChildAlive->getFillType());
        $this->assertSame('لا', $this->cell($ss, 'K3'));

        $childIsDeceased = $ss->getActiveSheet()->getStyle('A4:Y4')->getFill();
        $this->assertSame(Fill::FILL_SOLID, $childIsDeceased->getFillType());
        $this->assertSame('FDE8E8', strtoupper($childIsDeceased->getStartColor()->getRGB()));
    }

    private function seedHealthStatuses(): void
    {
        DB::table('health_statuses')->insert([
            ['id' => 1, 'description' => 'Unknown'],
            ['id' => 3, 'description' => 'مريض'],
            ['id' => 4, 'description' => 'مريض مزمن'],
        ]);
    }

    private function seedPortalHealth(int $sponsorshipId, string $value): void
    {
        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => $sponsorshipId,
            'field_key' => 'field_health_status',
            'field_value' => $value,
        ]);
    }

    /** يحمّل سياق الخدمة ثم يعيد الخدمة وصفها مع صف الكفالة الأول. */
    private function exportContext(): array
    {
        $service = app(ChildFormExportService::class);
        $rows = Sponsorship::query()->orderBy('id')->get();
        $service->generate($rows, []);

        return [$service, $rows->first()];
    }

    private function healthStatusValue()
    {
        [$service, $sponsorship] = $this->exportContext();

        return $service->healthStatusFor($sponsorship);
    }

    private function healthDescriptionValue()
    {
        [$service, $sponsorship] = $this->exportContext();

        return $service->healthDescriptionFor($sponsorship);
    }

    /** رؤوس الأعمدة الإضافية في الصف 2 ابتداءً من Z، تتوقف عند أول فراغ. */
    private function extraHeaders(Spreadsheet $ss): array
    {
        $sheet = $ss->getActiveSheet();
        $headers = [];
        for ($index = 26; $index <= 50; $index++) {
            $value = $sheet->getCell(Coordinate::stringFromColumnIndex($index) . '2')->getValue();
            if ($value === null || $value === '') {
                break;
            }
            $headers[] = $value;
        }

        return $headers;
    }

    private function seedFullExportRouteContext(): \App\Models\User
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('sponsors', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('sponsor_name')->nullable();
            $table->timestamps();
        });

        Schema::create('sponsorship_sponsor', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sponsorship_id')->nullable();
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->timestamps();
        });

        Schema::create('type_of_guarantee', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });

        Schema::create('sponsorship_statuses', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });

        Schema::create('provinces', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('description')->nullable();
        });

        Schema::create('city', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('city')->nullable();
            $table->unsignedBigInteger('province_id')->nullable();
        });

        DB::table('city')->insert(['id' => 1, 'city' => 'حلب', 'province_id' => 1]);
        DB::table('data')->insert([
            'file_id_number' => '200',
            'data_id_number' => '111111111',
            'data_first_name' => 'وليد',
            'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمد',
            'data_family_name' => 'حسن',
            'data_current_address' => 'حلب - المباركة',
            'data_city' => 1,
        ]);
        DB::table('sponsorships')->insert([
            'identity_number' => '1234567890',
            'orphan_name' => 'أحمد محمد علي حسن',
            'guardian_identity_number' => '111111111',
            'internal_file_number' => '100',
            'relation_id_number' => '200',
            'sponsoring_organization' => 'جمعية الخير',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->insert([
            'name' => 'admin',
            'email' => 'admin@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        $admin = DB::table('users')->where('email', 'admin@example.test')->first();

        return \App\Models\User::find($admin->id);
    }
}
