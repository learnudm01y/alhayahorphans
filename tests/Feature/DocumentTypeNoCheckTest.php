<?php

namespace Tests\Feature;

use App\DataTables\DocumentTypeDataTable;
use App\Http\Controllers\Admin\DocumentTypeCotroller;
use App\Http\Controllers\Users\FaceVerifyController;
use App\Models\DocumentType;
use App\Services\FaceVerifyService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DocumentTypeNoCheckTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/document-type-test-'.bin2hex(random_bytes(8));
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
                'logging.channels.face_check' => ['driver' => 'null'],
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('document_types', function ($table): void {
            $table->id();
            $table->string('description');
            $table->string('pref')->unique();
            $table->string('file_type')->default('document');
            foreach (['basic', 'deceased', 'family'] as $portal) {
                $table->boolean($portal.'_enabled')->default(false);
                $table->boolean($portal.'_required')->default(false);
            }
            $table->timestamps();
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

    private function request(array $input): Request
    {
        $request = Request::create('/admin/DocumentType_name', 'POST', $input);
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->instance('request', $request);

        return $request;
    }

    public function test_no_check_can_be_created_and_updated_without_changing_other_types(): void
    {
        $controller = app(DocumentTypeCotroller::class);
        $controller->store($this->request(['description' => 'مرفق بدون فحص', 'pref' => 'unchecked', 'file_type' => 'none']));
        $type = DocumentType::where('pref', 'unchecked')->firstOrFail();
        $this->assertSame('none', $type->file_type);

        foreach (['image', 'document', 'none'] as $nature) {
            $response = $controller->update($this->request(['file_type' => $nature]), (string) $type->id);
            $this->assertSame($nature, $response->getData(true)['file_type']);
            $this->assertSame($nature, $type->fresh()->file_type);
        }
        $controller->update($this->request(['description' => 'مرفق معدل', 'pref' => 'unchecked', 'file_type' => 'none']), (string) $type->id);
        $this->assertSame('none', $type->fresh()->file_type);
        $this->assertSame('مرفق معدل', $type->fresh()->description);
    }

    public function test_ajax_rejects_unknown_nature_instead_of_reclassifying_the_document(): void
    {
        $type = DocumentType::create(['description' => 'مرفق', 'pref' => 'unchanged', 'file_type' => 'image']);
        try {
            app(DocumentTypeCotroller::class)->update($this->request(['file_type' => 'unexpected']), (string) $type->id);
            $this->fail('Unknown nature must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('file_type', $exception->errors());
        }
        $this->assertSame('image', $type->fresh()->file_type);
    }

    public function test_table_renders_a_selected_no_check_button_not_a_selected_document_button(): void
    {
        DocumentType::create(['description' => 'مرفق', 'pref' => 'unchecked', 'file_type' => 'none']);
        $this->request([]);
        $response = app(DocumentTypeDataTable::class)->dataTable(DocumentType::query())->toJson();
        $html = $response->getData(true)['data'][0]['file_type'];
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//button[@data-value="none" and contains(@class,"active")]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-value="document" and contains(@class,"active")]')->length);
        $this->assertSame(3, $xpath->query('//button')->length);
        $this->assertStringContainsString('بدون فحص', $html);
    }

    public function test_image_face_request_still_uses_the_engine_result(): void
    {
        $this->mock(FaceVerifyService::class)->shouldReceive('verifyFile')->once()
            ->andReturn(['ok' => true, 'pass' => false, 'code' => 'no-face']);
        $request = $this->request(['file_type' => 'image']);
        $request->files->set('image', UploadedFile::fake()->image('faceless.png'));
        $response = app(FaceVerifyController::class)->verify($request)->getData(true);
        $this->assertSame('no-face', $response['code']);
        $this->assertFalse($response['pass']);
        $this->assertSame('image', $response['fileType']);
    }

    public function test_no_check_does_not_bypass_upload_validation(): void
    {
        $request = $this->request(['file_type' => 'none']);
        $request->files->set('image', UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'));
        try {
            app(FaceVerifyController::class)->verify($request);
            $this->fail('Non-image input must still be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('image', $exception->errors());
        }
    }

    public function test_no_check_face_request_returns_without_running_the_engine_or_staging_a_file(): void
    {
        $verifier = $this->mock(FaceVerifyService::class);
        $verifier->shouldNotReceive('verifyFile');
        $request = $this->request(['file_type' => 'none']);
        $request->files->set('image', UploadedFile::fake()->image('unchecked.png'));
        $result = app(FaceVerifyController::class)->verify($request);
        $this->assertSame(200, $result->getStatusCode());
        $response = $result->getData(true);
        $this->assertTrue($response['ok']);
        $this->assertTrue($response['pass']);
        $this->assertSame('skipped', $response['code']);
        $this->assertDirectoryDoesNotExist(storage_path('app/face_tmp'));
    }
}
