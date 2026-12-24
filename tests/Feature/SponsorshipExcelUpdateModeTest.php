<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SponsorshipController;
use App\Jobs\ImportSponsorshipsJob;
use App\Models\Sponsorship;
use App\Models\User;
use App\Services\ExportStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SponsorshipExcelUpdateModeTest extends TestCase
{
    private string $storagePath;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->storagePath = sys_get_temp_dir().'/sponsorship-excel-mode-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app'] as $directory) {
            (new Filesystem)->makeDirectory($this->storagePath.'/'.$directory, 0775, true);
        }
        $app->useStoragePath($this->storagePath);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'file',
                'cache.stores.file.path' => $this->storagePath.'/framework/cache',
                'filesystems.disks.local.root' => $this->storagePath.'/app',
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
        $this->seedReferenceData();
    }

    public function test_update_mode_is_forwarded_to_the_queued_worker(): void
    {
        Queue::fake();
        $this->actingAs(User::findOrFail(41));

        $request = new Request([
            'sponsor_id' => 1,
            'sponsorship_type_id' => 2,
            'sponsorship_status_id' => 3,
            'update_from_excel' => '1',
        ]);
        $request->files->set('excel_file', UploadedFile::fake()->create('sponsorships.xlsx', 10));
        $request->setUserResolver(fn () => User::findOrFail(41));
        app(SponsorshipController::class)->import($request);

        Queue::assertPushed(ImportSponsorshipsJob::class, function (ImportSponsorshipsJob $job) {
            return ($job->options['update_from_excel'] ?? null) === 1;
        });
    }

    public function test_check_only_returns_field_level_site_resolution_preview_without_writes(): void
    {
        $this->createSponsorship(['identity_number' => '100000001', 'guardian_name' => 'الاسم القديم']);

        $result = $this->runImport([
            ['نوع الشخص' => 'فرد أسرة'],
        ], ['check_only' => 1, 'update_from_excel' => 0]);

        $this->assertTrue($result['success']);
        $changes = $result['validation']['data_resolution'][0]['changes'] ?? [];
        $guardianChange = collect($changes)->firstWhere('field', 'guardian_name');
        $this->assertNotNull($guardianChange);
        $this->assertSame('site', $guardianChange['source']);
        $this->assertSame('معيل الموقع أب عائلة', $guardianChange['new']);
        $this->assertSame('الاسم القديم', Sponsorship::first()->guardian_name);
    }

    public function test_site_first_mode_updates_selected_sponsor_from_the_living_family_guardian_only(): void
    {
        $selected = $this->createSponsorship([
            'identity_number' => '100000001',
            'sponsor_id' => 1,
            'guardian_name' => 'الاسم القديم',
            'guardian_identity_number' => '111111111',
            'relation_id_number' => null,
        ]);
        $this->createSponsorship([
            'identity_number' => '100000001',
            'sponsor_id' => 2,
            'guardian_name' => 'كفالة جمعية أخرى',
            'guardian_identity_number' => '222222222',
        ]);

        $result = $this->runImport([
            ['نوع الشخص' => 'فرد أسرة'],
        ], ['update_from_excel' => 0]);

        $this->assertSame(0, $result['summary']['errors']);
        $selected->refresh();
        $this->assertSame('000100', $selected->relation_id_number);
        $this->assertSame('معيل الموقع أب عائلة', $selected->guardian_name);
        $this->assertSame('900000009', $selected->guardian_identity_number);
        $this->assertSame('كفالة جمعية أخرى', Sponsorship::where('sponsor_id', 2)->first()->guardian_name);
    }

    public function test_excel_mode_updates_selected_sponsor_without_clearing_fields_with_blank_cells(): void
    {
        $selected = $this->createSponsorship([
            'identity_number' => '200000002',
            'person_type' => 'breadwinner',
            'sponsor_id' => 1,
            'orphan_name' => 'اسم قديم',
            'guardian_name' => 'ولي قديم',
            'external_file_number' => 'OLD-EXTERNAL',
            'sponsoring_organization' => 'مؤسسة قديمة',
        ]);
        $this->createSponsorship([
            'identity_number' => '200000002',
            'person_type' => 'breadwinner',
            'sponsor_id' => 2,
            'orphan_name' => 'اسم الجمعية الأخرى',
            'external_file_number' => 'OTHER-EXTERNAL',
        ]);

        $result = $this->runImport([
            [
                'ID' => '',
                'نوع الشخص' => 'معيل',
                'رقم هوية المكفول' => '200000002',
                'اسم المكفول' => 'اسم اكسل',
                'اسم المعيل' => 'ولي اكسل',
                'هوية المعيل' => '200000002',
                'اسم الكافل' => 'مؤسسة اكسل',
                'الهاتف' => '',
                'جوال بديل' => '',
            ],
        ], ['update_from_excel' => 1]);

        $this->assertSame(0, $result['summary']['errors']);
        $selected->refresh();
        $this->assertSame('اسم اكسل', $selected->orphan_name);
        $this->assertSame('اسم اكسل', $selected->guardian_name);
        $this->assertSame('OLD-EXTERNAL', $selected->external_file_number);
        $this->assertSame('مؤسسة اكسل', $selected->sponsoring_organization);
        $this->assertSame('اسم الجمعية الأخرى', Sponsorship::where('sponsor_id', 2)->first()->orphan_name);
    }

    public function test_site_first_mode_fills_empty_phone_but_preserves_existing_alternative_phone(): void
    {
        $this->createSponsorship([
            'identity_number' => '200000002',
            'person_type' => 'breadwinner',
        ]);

        $result = $this->runImport([
            [
                'نوع الشخص' => 'معيل',
                'رقم هوية المكفول' => '200000002',
                'هوية المعيل' => '200000002',
                'الهاتف' => '0591111111',
                'جوال بديل' => '0592222222',
            ],
        ], ['update_from_excel' => 0]);

        $this->assertSame(0, $result['summary']['errors']);
        $guardian = DB::table('data')->where('data_id_number', '200000002')->first();
        $this->assertSame('591111111', (string) $guardian->data_phone_number);
        $this->assertSame('590000004', (string) $guardian->data_alt_phone_number);
    }

    public function test_deceased_father_uses_living_family_guardian_instead_of_the_deceased_person(): void
    {
        $sponsorship = $this->createSponsorship([
            'identity_number' => '300000003',
            'person_type' => 'deceased_father',
            'guardian_identity_number' => '300000003',
            'guardian_name' => 'الأب المتوفى',
        ]);

        $result = $this->runImport([
            [
                'نوع الشخص' => 'الأب المتوفي',
                'رقم هوية المكفول' => '300000003',
                'اسم المكفول' => 'اسم الأب من اكسل',
                'اسم المعيل' => 'معيل اكسل',
                'هوية المعيل' => '999999999',
            ],
        ], ['update_from_excel' => 0]);

        $this->assertSame(0, $result['summary']['errors']);
        $sponsorship->refresh();
        $this->assertSame('000300', $sponsorship->relation_id_number);
        $this->assertSame('900000003', $sponsorship->guardian_identity_number);
        $this->assertSame('ولي الأسرة الثالثة أب جد', $sponsorship->guardian_name);
    }

    public function test_additional_deceased_is_linked_to_its_family_file_and_living_guardian(): void
    {
        $sponsorship = $this->createSponsorship([
            'identity_number' => '400000004',
            'person_type' => 'deceased_other',
            'guardian_identity_number' => '400000004',
        ]);

        $result = $this->runImport([
            [
                'نوع الشخص' => 'متوفى آخر',
                'رقم هوية المكفول' => '400000004',
                'اسم المكفول' => 'متوفى إضافي',
                'اسم المعيل' => 'معيل اكسل',
                'هوية المعيل' => '999999999',
            ],
        ], ['update_from_excel' => 0]);

        $this->assertSame(0, $result['summary']['errors']);
        $sponsorship->refresh();
        $this->assertSame('000400', $sponsorship->relation_id_number);
        $this->assertSame('900000004', $sponsorship->guardian_identity_number);
        $this->assertSame('deceased_other', $sponsorship->person_type);
    }

    public function test_name_update_targets_deceased_father_and_additional_deceased_columns(): void
    {
        $this->createSponsorship(['identity_number' => '300000003', 'person_type' => 'deceased_father']);
        $this->createSponsorship(['identity_number' => '400000004', 'person_type' => 'deceased_other']);

        $result = $this->runImport([
            [
                'نوع الشخص' => 'الأب المتوفي',
                'رقم هوية المكفول' => '300000003',
                'اسم المكفول' => 'أب جديد ثالث رابع',
            ],
            [
                'نوع الشخص' => 'متوفى آخر',
                'رقم هوية المكفول' => '400000004',
                'اسم المكفول' => 'متوفى جديد ثالث رابع',
            ],
        ], ['update_from_excel' => 1, 'update_sponsored_name' => 1]);

        $this->assertSame(0, $result['summary']['errors']);
        $dead = DB::table('dead_people')->where('re_file_id', '000300')->first();
        $this->assertSame('أب', $dead->father_first_name);
        $this->assertSame('جديد', $dead->father_second_name);
        $this->assertSame('ثالث', $dead->father_third_name);
        $this->assertSame('رابع', $dead->father_last_name);
        $additional = DB::table('additional_deceased')->where('person_id', '400000004')->first();
        $this->assertSame('متوفى', $additional->first_name);
        $this->assertSame('جديد', $additional->second_name);
        $this->assertSame('ثالث', $additional->third_name);
        $this->assertSame('رابع', $additional->last_name);
    }

    public function test_site_first_mode_does_not_replace_or_deactivate_an_active_bank_account(): void
    {
        $this->createSponsorship([
            'identity_number' => '100000001',
            'relation_id_number' => '000100',
        ]);
        DB::table('guardian_bank_accounts')->insert([
            'guardian_registration' => '000100',
            'bank_name' => 1,
            're_id_number' => '900000009',
            're_guardian_name' => 'معيل الموقع',
            're_phone_number' => '0590000001',
            'person_owner_identity_number' => '900000009',
            'check_account' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $this->runImport([
            [
                'نوع الشخص' => 'فرد أسرة',
                'المحفظة' => 'محفظة جديدة',
                'هوية المحفظة' => '900000009',
                'صاحب المحفظة' => 'صاحب جديد',
                'جوال المحفظة' => '0599999999',
            ],
        ], ['update_from_excel' => 0]);

        $this->assertSame(0, $result['summary']['errors']);
        $this->assertSame(1, DB::table('guardian_bank_accounts')->count());
        $this->assertSame(1, DB::table('guardian_bank_accounts')->first()->check_account);
    }

    public function test_excel_mode_updates_location_and_site_first_mode_only_fills_missing_location(): void
    {
        $this->createSponsorship(['identity_number' => '200000002', 'person_type' => 'breadwinner']);
        $this->runImport([
            [
                'نوع الشخص' => 'معيل',
                'رقم هوية المكفول' => '200000002',
                'هوية المعيل' => '200000002',
                'المحافظة' => 'غزة',
                'المدينة' => 'رفح',
                'العنوان' => 'عنوان اكسل',
            ],
        ], ['update_from_excel' => 0]);

        $guardian = DB::table('data')->where('data_id_number', '200000002')->first();
        $this->assertSame('عنوان اكسل', $guardian->data_current_address);
        $this->assertSame(2, (int) $guardian->data_city);
        $this->assertSame(1, (int) $guardian->data_province);

        DB::table('data')->where('data_id_number', '200000002')->update([
            'data_current_address' => 'عنوان قديم',
            'data_city' => 1,
            'data_province' => 1,
        ]);
        $this->runImport([
            [
                'نوع الشخص' => 'معيل',
                'رقم هوية المكفول' => '200000002',
                'هوية المعيل' => '200000002',
                'المحافظة' => 'غزة',
                'المدينة' => 'رفح',
                'العنوان' => 'عنوان اكسل جديد',
            ],
        ], ['update_from_excel' => 1]);

        $guardian = DB::table('data')->where('data_id_number', '200000002')->first();
        $this->assertSame('عنوان اكسل جديد', $guardian->data_current_address);
        $this->assertSame(2, (int) $guardian->data_city);
    }

    public function test_update_and_grid_sources_use_real_additional_deceased_support(): void
    {
        $controller = file_get_contents(base_path('app/Http/Controllers/Admin/SponsorshipController.php'));
        $dataTable = file_get_contents(base_path('app/DataTables/SponsorshipsDataTable.php'));
        $updateStart = strpos($controller, 'public function update(');
        $updateEnd = strpos($controller, 'public function destroy(', $updateStart);
        $updateSource = substr($controller, $updateStart, $updateEnd - $updateStart);

        $this->assertStringNotContainsString('dead_id_number', $updateSource);
        $this->assertStringNotContainsString('dead_first_name', $updateSource);
        $this->assertStringContainsString('father_id', $updateSource);
        $this->assertStringContainsString('mother_id', $updateSource);
        $this->assertStringContainsString('additional_deceased', $updateSource);
        $this->assertStringContainsString('deceased_other', $controller);
        $this->assertStringContainsString('deceased_other', $dataTable);
    }

    public function test_import_report_contains_row_results_and_is_owned_by_the_importing_user(): void
    {
        $this->createSponsorship(['identity_number' => '100000001']);
        $result = $this->runImport([
            ['نوع الشخص' => 'فرد أسرة'],
        ], ['update_from_excel' => 0]);

        $this->assertSame('updated', $result['row_results'][0]['outcome'] ?? null);
        $importId = (string) Str::uuid();
        ExportStatus::finish('sponsorship_import:'.$importId, [
            'user_id' => 41,
            'import_id' => $importId,
            'result' => $result,
        ]);
        $request = Request::create('/admin/sponsorships/import-report', 'GET', ['import_id' => $importId]);
        $request->setUserResolver(fn () => User::findOrFail(41));
        $response = app(SponsorshipController::class)->importReport($request);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('100000001', $csv);
        $this->assertStringContainsString('تم تحديث الكفالة', $csv);

        $foreignRequest = Request::create('/admin/sponsorships/import-report', 'GET', ['import_id' => $importId]);
        $foreignUser = new User();
        $foreignUser->id = 42;
        $foreignRequest->setUserResolver(fn () => $foreignUser);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(SponsorshipController::class)->importReport($foreignRequest);
    }

    public function test_import_delivery_exposes_modes_preview_report_permissions_and_template_columns(): void
    {
        $sponsored = file_get_contents(base_path('resources/views/admin/dashboard/sponsorships/sponsored.blade.php'));
        $unsponsored = file_get_contents(base_path('resources/views/admin/dashboard/sponsorships/unsponsored.blade.php'));
        $this->assertStringContainsString('name="update_from_excel"', $sponsored);
        $this->assertStringContainsString('import_data_resolution', $sponsored);
        $this->assertStringContainsString('admin.sponsorships.import-report', $sponsored);
        $this->assertStringNotContainsString('بالترتيب', $sponsored);
        $this->assertStringContainsString('deceased_other', $sponsored);
        $this->assertStringContainsString('deceased_other', $unsponsored);

        foreach (['import', 'import-status', 'import-status.dismiss', 'import-report'] as $name) {
            $route = Route::getRoutes()->getByName('admin.sponsorships.'.$name);
            $this->assertNotNull($route, $name);
            $this->assertContains('permission:عرض قسم الكفالات|عرض المكفولين', $route->middleware(), $name);
        }

        $spreadsheet = IOFactory::load(base_path('public/templates/sponsorships_import_template.xlsx'));
        $headers = $spreadsheet->getActiveSheet()->rangeToArray('A1:AZ1')[0];
        $spreadsheet->disconnectWorksheets();
        foreach (['رقم هوية المكفول', 'نوع الشخص', 'المحافظة', 'المدينة', 'العنوان'] as $header) {
            $this->assertContains($header, $headers);
        }
    }

    private function runImport(array $rows, array $options = []): array
    {
        $file = $this->excelUpload($rows);
        $request = new Request(array_merge([
            'sponsor_id' => 1,
            'sponsorship_type_id' => 2,
            'sponsorship_status_id' => 3,
        ], $options));
        $request->files->set('excel_file', $file);

        return app(SponsorshipController::class)->runImport($request, 41)->getData(true);
    }

    private function excelUpload(array $rows): UploadedFile
    {
        $headers = [
            'ID', 'اسم المكفول', 'رقم هوية المكفول', 'نوع الشخص', 'اسم المعيل', 'هوية المعيل',
            'الهاتف', 'جوال بديل', 'المحافظة', 'المدينة', 'العنوان', 'اسم الكافل',
            'هوية المحفظة', 'صاحب المحفظة', 'المحفظة', 'جوال المحفظة',
        ];
        $defaults = [
            'ID' => 'EX-1',
            'اسم المكفول' => 'مكفول اكسل',
            'رقم هوية المكفول' => '100000001',
            'نوع الشخص' => 'فرد أسرة',
            'اسم المعيل' => 'معيل اكسل',
            'هوية المعيل' => '999999999',
            'الهاتف' => '0591111111',
            'جوال بديل' => '0592222222',
            'المحافظة' => '',
            'المدينة' => '',
            'العنوان' => '',
            'اسم الكافل' => 'كافل تجريبي',
            'هوية المحفظة' => '',
            'صاحب المحفظة' => '',
            'المحفظة' => '',
            'جوال المحفظة' => '',
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        foreach ($rows as $index => $overrides) {
            $row = array_merge($defaults, $overrides);
            $sheet->fromArray(array_map(fn ($header) => $row[$header], $headers), null, 'A'.($index + 2));
        }

        $path = $this->storagePath.'/import-'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'sponsorships.xlsx', null, null, true);
    }

    private function createSponsorship(array $overrides = []): Sponsorship
    {
        return Sponsorship::create(array_merge([
            'identity_number' => '100000001',
            'orphan_name' => 'مكفول قديم',
            'guardian_name' => 'معيل قديم',
            'guardian_identity_number' => '999999999',
            'person_type' => 'family_member',
            'relation_id_number' => '000100',
            'internal_file_number' => '000100',
            'external_file_number' => 'OLD-EXTERNAL',
            'sponsoring_organization' => 'مؤسسة قديمة',
            'sponsor_id' => 1,
            'sponsorship_type_id' => 2,
            'sponsorship_status_id' => 3,
            'created_by' => 41,
        ], $overrides));
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('server_sync_actions', function (Blueprint $table) {
            $table->id();
            $table->string('action_type');
            $table->integer('entity_id');
            $table->text('payload');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->string('sponsor_name')->nullable();
            $table->string('sponsor_short_name')->nullable();
        });
        Schema::create('type_of_guarantee', function (Blueprint $table) {
            $table->id();
            $table->string('description');
        });
        Schema::create('sponsorship_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('description');
        });
        Schema::create('bank_names', function (Blueprint $table) {
            $table->id();
            $table->string('description');
        });
        Schema::create('sponsorships', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_identity_number')->nullable();
            $table->string('person_type')->nullable();
            $table->string('relation_id_number')->nullable();
            $table->string('internal_file_number')->nullable();
            $table->string('external_file_number')->nullable();
            $table->string('sponsoring_organization')->nullable();
            $table->unsignedBigInteger('sponsor_id')->nullable();
            $table->unsignedBigInteger('sponsorship_type_id')->nullable();
            $table->unsignedBigInteger('sponsorship_status_id')->nullable();
            $table->date('sponsored_birth_date')->nullable();
            $table->date('sponsorship_start_date')->nullable();
            $table->date('sponsorship_end_date')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('sponsorship_sponsor', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sponsorship_id');
            $table->unsignedBigInteger('sponsor_id');
            $table->timestamps();
        });
        Schema::create('re_people', function (Blueprint $table) {
            $table->id();
            $table->string('person_id')->nullable();
            $table->string('registration_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('sponsorship_status')->nullable();
            $table->timestamps();
        });
        Schema::create('data', function (Blueprint $table) {
            $table->id();
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->unsignedBigInteger('data_phone_number')->nullable();
            $table->unsignedBigInteger('data_alt_phone_number')->nullable();
            $table->string('data_current_address')->nullable();
            $table->unsignedInteger('data_city')->nullable();
            $table->unsignedInteger('data_province')->nullable();
            $table->string('sponsorship_status')->nullable();
            $table->timestamps();
        });
        Schema::create('dead_people', function (Blueprint $table) {
            $table->string('re_file_id')->primary();
            $table->string('father_id')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_second_name')->nullable();
            $table->string('father_third_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('mother_id')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_second_name')->nullable();
            $table->string('mother_third_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->timestamps();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->string('third_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('relationship')->nullable();
            $table->timestamps();
        });
        Schema::create('guardian_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('guardian_registration')->nullable();
            $table->unsignedBigInteger('bank_name')->nullable();
            $table->string('iban_usd')->nullable();
            $table->string('iban_shekel')->nullable();
            $table->string('re_id_number')->nullable();
            $table->string('re_guardian_name')->nullable();
            $table->string('re_phone_number')->nullable();
            $table->string('person_owner_identity_number')->nullable();
            $table->integer('check_account')->default(0);
            $table->timestamps();
        });
        Schema::create('provinces', function (Blueprint $table) {
            $table->id();
            $table->string('description');
        });
        Schema::create('city', function (Blueprint $table) {
            $table->id();
            $table->string('city');
            $table->unsignedBigInteger('province_id')->nullable();
        });
    }

    private function seedReferenceData(): void
    {
        User::insert(['id' => 41, 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret']);
        DB::table('sponsors')->insert([['id' => 1, 'description' => 'الجمعية الأولى'], ['id' => 2, 'description' => 'الجمعية الثانية']]);
        DB::table('type_of_guarantee')->insert(['id' => 2, 'description' => 'كفالة']);
        DB::table('sponsorship_statuses')->insert(['id' => 3, 'description' => 'مستمر']);
        DB::table('bank_names')->insert([['id' => 1, 'description' => 'بنك قديم'], ['id' => 2, 'description' => 'محفظة جديدة']]);
        DB::table('provinces')->insert(['id' => 1, 'description' => 'غزة']);
        DB::table('city')->insert([['id' => 1, 'city' => 'غزة', 'province_id' => 1], ['id' => 2, 'city' => 'رفح', 'province_id' => 1]]);

        DB::table('re_people')->insert([
            'person_id' => '100000001',
            'registration_id' => '000100',
            'first_name' => 'فرد',
            'second_name' => 'الموقع',
            'third_name' => 'أب',
            'last_name' => 'عائلة',
        ]);
        foreach ([
            [
                'file_id_number' => '000100', 'data_id_number' => '900000009',
                'data_first_name' => 'معيل', 'data_father_name' => 'الموقع', 'data_grand_father_name' => 'أب', 'data_family_name' => 'عائلة',
                'data_phone_number' => 590000001, 'data_alt_phone_number' => 590000002,
                'data_current_address' => 'عنوان الموقع', 'data_city' => 1, 'data_province' => 1,
            ],
            [
                'file_id_number' => '000200', 'data_id_number' => '200000002',
                'data_first_name' => 'معيل', 'data_father_name' => 'ثان', 'data_grand_father_name' => 'أب', 'data_family_name' => 'عائلة',
                'data_phone_number' => null, 'data_alt_phone_number' => 590000004,
                'data_current_address' => null, 'data_city' => null, 'data_province' => null,
            ],
            [
                'file_id_number' => '000300', 'data_id_number' => '900000003',
                'data_first_name' => 'ولي', 'data_father_name' => 'الأسرة', 'data_grand_father_name' => 'الثالثة', 'data_family_name' => 'أب جد',
                'data_phone_number' => 590000003, 'data_alt_phone_number' => null,
            ],
            [
                'file_id_number' => '000400', 'data_id_number' => '900000004',
                'data_first_name' => 'ولي', 'data_father_name' => 'الأسرة', 'data_grand_father_name' => 'الرابعة', 'data_family_name' => 'أب جد',
                'data_phone_number' => 590000004, 'data_alt_phone_number' => null,
            ],
        ] as $row) {
            DB::table('data')->insert($row);
        }
        DB::table('dead_people')->insert([
            're_file_id' => '000300',
            'father_id' => '300000003',
            'father_first_name' => 'أب',
            'father_second_name' => 'قديم',
            'father_third_name' => 'ثالث',
            'father_last_name' => 'رابع',
        ]);
        DB::table('additional_deceased')->insert([
            're_file_id' => '000400',
            'person_id' => '400000004',
            'first_name' => 'متوفى',
            'second_name' => 'قديم',
            'third_name' => 'ثالث',
            'last_name' => 'رابع',
        ]);
    }
}
