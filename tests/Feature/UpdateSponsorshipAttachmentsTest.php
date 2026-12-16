<?php

namespace Tests\Feature;

use App\Http\Controllers\Users\ShowGeneralRegisrationController;
use App\Models\Attachment;
use App\Models\DocumentType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class UpdateSponsorshipAttachmentsTest extends TestCase
{
    private string $isolatedStorage;
    private ShowGeneralRegisrationController $controller;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/update-attachments-test-'.bin2hex(random_bytes(8));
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
                'queue.default' => 'sync', 'services.rclone.enabled' => false,
                'filesystems.disks.public.root' => $this->isolatedStorage.'/app/public',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Queue::fake();
        $this->controller = app(ShowGeneralRegisrationController::class);
        (new ReflectionProperty($this->controller, 'documentTypeRequiredColumns'))->setValue(null, null);
        (new ReflectionProperty($this->controller, 'attachmentSectionTogglesCache'))->setValue(null, []);
        Schema::create('sponsor_field_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('sponsor_id');
            $table->text('enabled_documents');
            $table->boolean('compress_attachments_images')->default(false);
        });
        Schema::create('document_types', function (Blueprint $table): void {
            $table->id();
            $table->string('pref');
            $table->string('description');
            $table->string('file_type');
            foreach (['basic', 'family', 'deceased'] as $scope) {
                $table->boolean($scope.'_enabled')->default(false);
                $table->boolean($scope.'_required')->default(false);
            }
        });
        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('person_identity_number');
            $table->string('stored_file_name');
            $table->string('file_path');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_hash')->nullable();
            $table->string('record_number')->nullable();
            $table->timestamps();
            $table->unique(['person_identity_number', 'file_type', 'file_hash']);
        });
        Schema::create('dead_people', function (Blueprint $table): void {
            $table->id();
            $table->string('re_file_id');
            foreach (['father', 'mother'] as $parent) {
                $table->string($parent.'_id')->nullable();
                foreach (['first_name', 'second_name', 'third_name', 'last_name', 'death_date', 'death_reason'] as $part) {
                    $table->string($parent.'_'.$part)->nullable();
                }
            }
            $table->timestamps();
        });
        Schema::create('re_people', function (Blueprint $table): void {
            $table->id();
            $table->string('registration_id');
            $table->string('person_id');
            foreach (['first_name', 'second_name', 'third_name', 'last_name'] as $column) $table->string($column)->nullable();
            $table->timestamps();
        });
        Schema::create('category_of_relations', function (Blueprint $table): void {
            $table->id();
            $table->string('attribute');
        });
        DB::table('sponsor_field_settings')->insert(['sponsor_id' => 7, 'enabled_documents' => '[21,22]']);
        DB::table('document_types')->insert([
            ['id' => 21, 'pref' => 'identity_doc', 'description' => 'Identity document', 'file_type' => 'document'],
            ['id' => 22, 'pref' => 'portrait', 'description' => 'Portrait', 'file_type' => 'image'],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    private function sponsorship(): object
    {
        return (object) [
            'id' => 123, 'sponsor_id' => 7, 'sponsor' => null, 'sponsoring_organization' => 'Test',
            'identity_number' => '900123450', 'orphan_name' => 'Child', 'person_type' => 'family_member',
            'guardian_identity_number' => '900123451', 'guardian_name' => 'Old guardian',
            'internal_file_number' => '000482', 'relation_id_number' => '000482',
            'relationData' => (object) [
                'file_id_number' => '000482', 'data_relationship' => 1,
                'deadPepole' => (object) [
                    'father_id' => '900123452', 'mother_id' => '900123453',
                    'father_first_name' => 'Father', 'father_second_name' => '', 'father_third_name' => '', 'father_last_name' => '',
                    'mother_first_name' => 'Mother', 'mother_second_name' => '', 'mother_third_name' => '', 'mother_last_name' => '',
                ],
            ],
        ];
    }

    private function invoke(string $name, mixed ...$args): mixed
    {
        return (new ReflectionMethod($this->controller, $name))->invokeArgs($this->controller, $args);
    }

    private function uploadRequest(string $name, string $bytes, string $docType = '21'): Request
    {
        Storage::disk('public')->put('temp_uploads/000482/'.$name, $bytes);

        return new Request(['attachment_uploads' => [[
            'person_key' => 'sponsored', 'doc_type_id' => $docType,
            'temp_path' => 'temp_uploads/000482/'.$name, 'stored_file_name' => $name,
        ]]]);
    }

    private function operation(string $name): array
    {
        $attachment = Attachment::create([
            'person_identity_number' => '900123450', 'stored_file_name' => $name,
            'file_path' => 'storage/uploads/000482/'.$name, 'file_type' => 'identity_doc', 'file_size' => 5,
        ]);

        return [
            'attachment_id' => $attachment->id, 'temp_path' => 'temp_uploads/000482/'.$name,
            'final_path' => 'uploads/000482/'.$name, 'file_name' => $name, 'file_size' => 5,
            'mime_type' => 'application/pdf', 'person' => ['drive_eligible' => false],
            'document_type' => DocumentType::find(21), 'file_id_number' => '000482',
        ];
    }

    public function test_submitted_owner_identities_are_used_for_the_new_attachments(): void
    {
        $request = new Request(['fields' => [
            'field_data_id_number' => '900999991', 'field_father_id' => '900999992', 'field_mother_id' => '900999993',
        ]]);
        $people = $this->invoke('buildUpdateAttachmentPeople', $this->sponsorship(), $request);
        $this->assertSame('900999991', $people['guardian']['identity']);
        $this->assertSame('900999992', $people['deceased_father']['identity']);
        $this->assertSame('900999993', $people['deceased_mother']['identity']);
    }

    public function test_required_check_accepts_the_same_identity_and_pref_aliases_as_preparation(): void
    {
        $request = new Request(['fields' => ['field_mother_status' => 'حية'], 'attachment_uploads' => [
            ['person_key' => '900123450', 'doc_type_id' => 'identity_doc'],
            ['person_key' => 'sponsored', 'doc_type_id' => 'portrait'],
        ]]);
        $this->assertSame([], $this->invoke('validateRequiredAttachments', $this->sponsorship(), [], $request));
    }

    public function test_pdf_is_rejected_for_a_personal_image_card(): void
    {
        $request = $this->uploadRequest('identity.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF", '22');
        $this->expectException(ValidationException::class);
        $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
    }

    public function test_image_above_250_kib_is_rejected_even_when_compression_is_disabled(): void
    {
        $image = UploadedFile::fake()->image('portrait.png', 10, 10);
        $bytes = file_get_contents($image->getRealPath());
        $request = $this->uploadRequest('portrait.png', str_pad($bytes, 250 * 1024 + 1, "\0"), '22');
        $this->expectException(ValidationException::class);
        $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
    }

    public function test_valid_document_is_prepared_without_consuming_the_temporary_file(): void
    {
        $bytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF";
        $request = $this->uploadRequest('identity.pdf', $bytes);
        $operations = $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        $this->assertCount(1, $operations);
        $this->assertSame('900123450', Attachment::find($operations[0]['attachment_id'])->person_identity_number);
        $this->assertSame($bytes, Storage::disk('public')->get('temp_uploads/000482/identity.pdf'));
    }

    public function test_missing_temporary_file_asks_for_a_new_upload_instead_of_aborting_the_save(): void
    {
        $request = new Request(['attachment_uploads' => [[
            'person_key' => 'sponsored', 'doc_type_id' => '21',
            'temp_path' => 'temp_uploads/000482/gone.pdf', 'stored_file_name' => 'gone.pdf',
        ]]]);
        try {
            $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
            $this->fail('الملف المؤقت المحذوف كان يجب أن يُرفض كخطأ تحقق');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('أعد رفع الملف', implode(' ', $exception->validator->errors()->all()));
        }
        $this->assertSame(0, Attachment::count());
    }

    public function test_missing_finalization_source_fails_without_silently_deleting_its_database_row(): void
    {
        $operation = $this->operation('missing.pdf');
        $failure = null;
        try {
            $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), [$operation]);
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }
        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertNotNull(Attachment::find($operation['attachment_id']));
    }

    public function test_finalization_keeps_temporary_files_until_database_commit(): void
    {
        $operation = $this->operation('ready.pdf');
        Storage::disk('public')->put($operation['temp_path'], 'ready');
        DB::beginTransaction();
        try {
            $paths = $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), [$operation]);
            $this->assertSame([$operation['final_path']], $paths);
            $this->assertSame('ready', Storage::disk('public')->get($operation['temp_path']));
            $this->assertSame('ready', Storage::disk('public')->get($operation['final_path']));
        } finally {
            DB::rollBack();
        }
    }

    public function test_partial_finalization_failure_removes_only_new_copies_and_preserves_retry_sources(): void
    {
        $first = $this->operation('first.pdf');
        $second = $this->operation('missing.pdf');
        Storage::disk('public')->put($first['temp_path'], 'first');
        $failure = null;
        try {
            $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), [$first, $second]);
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }
        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertSame('first', Storage::disk('public')->get($first['temp_path']));
        $this->assertFalse(Storage::disk('public')->exists($first['final_path']));
    }

    public function test_relinked_guardian_file_accepts_only_the_original_authorized_temp_folder(): void
    {
        $request = $this->uploadRequest('identity.pdf', "%PDF-1.4\n%%EOF");
        $sponsorship = $this->sponsorship();
        $sponsorship->relationData->file_id_number = '000499';
        $skipped = [];
        $operations = (new ReflectionMethod($this->controller, 'prepareUpdateAttachmentUploads'))->invokeArgs(
            $this->controller, [$sponsorship, $request, null, &$skipped, '000482']
        );
        $this->assertSame('temp_uploads/000482/identity.pdf', $operations[0]['temp_path']);
        $this->assertStringStartsWith('uploads/000499/', $operations[0]['final_path']);
        $this->assertSame('000499', Attachment::find($operations[0]['attachment_id'])->record_number);
    }

    public function test_duplicate_does_not_consume_retry_source_before_commit(): void
    {
        $bytes = "%PDF-1.4\n%%EOF";
        $request = $this->uploadRequest('identity.pdf', $bytes);
        DB::beginTransaction();
        $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        DB::rollBack();
        $this->assertSame($bytes, Storage::disk('public')->get('temp_uploads/000482/identity.pdf'));
        $this->assertCount(1, $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request));
    }

    public function test_finalization_never_overwrites_an_existing_destination(): void
    {
        $operation = $this->operation('collision.pdf');
        Storage::disk('public')->put($operation['temp_path'], 'new');
        Storage::disk('public')->put($operation['final_path'], 'existing');
        $failure = null;
        try {
            $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), [$operation]);
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }
        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertSame('existing', Storage::disk('public')->get($operation['final_path']));
        $this->assertSame('new', Storage::disk('public')->get($operation['temp_path']));
    }

    public function test_new_parent_without_a_database_row_uses_submitted_identity(): void
    {
        $sponsorship = $this->sponsorship();
        $sponsorship->relationData->deadPepole = null;
        $request = new Request(['fields' => ['field_father_id' => '900999992'], 'names' => [
            'father' => ['first_name' => 'New', 'last_name' => 'Father'],
        ]]);
        $people = $this->invoke('buildUpdateAttachmentPeople', $sponsorship, $request);
        $this->assertSame('900999992', $people['deceased_father']['identity']);
        $this->assertSame('New Father', $people['deceased_father']['name']);
    }

    private function prepareHttpUpdate(): array
    {
        \Illuminate\Support\Facades\Event::fake();
        \Illuminate\Support\Facades\Http::fake();
        Schema::create('sponsors', function (Blueprint $table): void {
            $table->id();
            $table->string('sponsor_name');
            $table->boolean('google_drive_enabled')->default(false);
        });
        Schema::create('sponsorships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('sponsor_id');
            foreach (['identity_number', 'internal_file_number', 'relation_id_number', 'orphan_name', 'guardian_name', 'guardian_identity_number', 'person_type', 'sponsoring_organization'] as $column) $table->string($column)->nullable();
            $table->unsignedInteger('sponsorship_status_id')->default(1);
            $table->timestamps();
        });
        DB::table('category_of_relations')->insert(['id' => 1, 'attribute' => 'mother']);
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number');
            $table->string('data_id_number')->nullable();
            $table->integer('data_relationship')->nullable();
            $table->timestamps();
        });
        Schema::create('portal_general_registration_field_values', function (Blueprint $table): void {
            $table->id();
            foreach (['identity_number', 'file_id_number', 'field_key', 'field_value'] as $column) $table->string($column)->nullable();
            $table->unsignedInteger('sponsorship_id');
            $table->unsignedInteger('updated_by_user_id')->nullable();
            $table->timestamps();
        });
        DB::table('sponsors')->insert(['id' => 7, 'sponsor_name' => 'Test']);
        DB::table('sponsor_field_settings')->update(['enabled_documents' => '[21]']);
        DB::table('sponsorships')->insert([
            'id' => 123, 'sponsor_id' => 7, 'identity_number' => '900123450', 'internal_file_number' => '000482',
            'relation_id_number' => '000482', 'person_type' => 'family_member', 'orphan_name' => 'Test child',
        ]);
        DB::table('data')->insert(['file_id_number' => '000482', 'data_relationship' => 1]);
        DB::table('re_people')->insert([
            ['id' => 1, 'registration_id' => '000482', 'person_id' => '900123450', 'first_name' => 'Child'],
            ['id' => 2, 'registration_id' => '000482', 'person_id' => '900123451', 'first_name' => 'Member'],
            ['id' => 3, 'registration_id' => '000483', 'person_id' => '900123459', 'first_name' => 'Other file'],
        ]);
        $this->actingAs((new User)->forceFill(['id' => 999, 'email' => '900123450']));
        $request = $this->uploadRequest('identity.pdf', "%PDF-1.4\n%%EOF")->all();
        $request['sponsorship_id'] = '123';
        $request['fields'] = ['field_custom_note' => 'Draft restored data'];
        return $request;
    }

    public function test_http_success_commits_fields_and_attachment_before_acknowledgement(): void
    {
        $request = $this->prepareHttpUpdate();
        $errors = [];
        \Illuminate\Support\Facades\Log::spy();
        \Illuminate\Support\Facades\Log::shouldReceive('error')->andReturnUsing(function ($message, $context = []) use (&$errors): void { $errors[] = $context; });
        $response = $this->postJson(route('user.update-sponsorship-data'), $request);
        $this->assertSame(200, $response->status(), json_encode([$response->json(), $errors]));
        $response->assertJsonPath('success', true);
        $this->assertSame('Draft restored data', DB::table('portal_general_registration_field_values')->where('field_key', 'field_custom_note')->value('field_value'));
        $attachment = Attachment::firstOrFail();
        $this->assertSame("%PDF-1.4\n%%EOF", Storage::disk('public')->get(substr($attachment->file_path, 8)));
        $this->assertFalse(Storage::disk('public')->exists('temp_uploads/000482/identity.pdf'));
        $this->assertSame(2, DB::table('sponsorships')->where('id', 123)->value('sponsorship_status_id'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_http_edited_family_identity_is_used_for_record_and_attachment(): void
    {
        $request = $this->prepareHttpUpdate();
        $request['family_members'] = [0 => ['id' => 2, 'person_id' => '900123451', 'identity_number' => '900123452', 'first_name' => 'Edited member']];
        DB::table('document_types')->where('id', 21)->update(['family_enabled' => true, 'family_required' => true]);
        $familyUpload = $this->uploadRequest('family.pdf', "%PDF-1.4\n%%EOF")->input('attachment_uploads.0');
        $familyUpload['person_key'] = 'family_0';
        $request['attachment_uploads'][] = $familyUpload;
        $this->postJson(route('user.update-sponsorship-data'), $request)->assertOk()->assertJsonPath('success', true);
        $this->assertSame('900123452', DB::table('re_people')->where('id', 2)->value('person_id'));
        $this->assertTrue(Attachment::where('person_identity_number', '900123452')->exists());
        $this->assertFalse(Attachment::where('person_identity_number', '900123451')->exists());
    }

    public function test_http_cannot_edit_a_family_row_from_another_file_by_hidden_id(): void
    {
        $request = $this->prepareHttpUpdate();
        $request['family_members'] = [0 => ['id' => 3, 'identity_number' => '900123452', 'first_name' => 'Unrelated overwrite']];
        $response = $this->postJson(route('user.update-sponsorship-data'), $request);
        $this->assertSame('Other file', DB::table('re_people')->where('id', 3)->value('first_name'));
        $response->assertStatus(422);
        $this->assertSame(0, Attachment::count());
        $this->assertTrue(Storage::disk('public')->exists('temp_uploads/000482/identity.pdf'));
    }

    public function test_chunk_upload_rejects_a_file_shorter_than_the_declared_size(): void
    {
        $this->prepareHttpUpdate();
        $route = route('user.generalRegistration.uploadChunk');
        $payload = function (int $index, string $bytes) use ($route) {
            return $this->post($route, [
                'sponsorship_id' => '123', 'file_name' => 'big.pdf', 'chunk_index' => $index,
                'total_chunks' => 2, 'file_size' => 10_000, 'upload_uid' => 'uidtest1',
                'chunk' => UploadedFile::fake()->createWithContent('chunk' . $index, $bytes),
            ]);
        };
        $payload(0, "%PDF-1.4\n" . str_repeat('A', 1024))->assertJsonPath('complete', false);
        $payload(1, str_repeat('B', 512))->assertStatus(409);
        $this->assertSame([], glob($this->isolatedStorage . '/app/public/temp_uploads/000482/big*'));
    }

    public function test_chunk_upload_accepts_a_file_matching_its_declared_size(): void
    {
        $this->prepareHttpUpdate();
        $route = route('user.generalRegistration.uploadChunk');
        $first = "%PDF-1.4\n" . str_repeat('A', 1024);
        $second = str_repeat('B', 512);
        $payload = function (int $index, string $bytes) use ($route, $first, $second) {
            return $this->post($route, [
                'sponsorship_id' => '123', 'file_name' => 'whole.pdf', 'chunk_index' => $index,
                'total_chunks' => 2, 'file_size' => strlen($first) + strlen($second), 'upload_uid' => 'uidtest2',
                'chunk' => UploadedFile::fake()->createWithContent('chunk' . $index, $bytes),
            ]);
        };
        $payload(0, $first)->assertJsonPath('complete', false);
        $payload(1, $second)->assertOk()->assertJsonPath('complete', true);
        $this->assertSame($first . $second, Storage::disk('public')->get('temp_uploads/000482/whole.uidtest2.pdf'));
    }

    public function test_http_chunk_route_keeps_authentication_and_authorization_statuses(): void
    {
        $this->postJson(route('user.generalRegistration.uploadChunk'), ['sponsorship_id' => 'invalid'])->assertUnauthorized();
        $this->actingAs((new User)->forceFill(['id' => 999, 'email' => 'audit@example.invalid']));
        $this->postJson(route('user.generalRegistration.uploadChunk'), ['sponsorship_id' => 'invalid'])->assertForbidden();
        $this->postJson(route('user.update-sponsorship-data'), ['sponsorship_id' => 'invalid'])->assertForbidden();
    }

    public function test_optional_recompression_cannot_grow_a_cropped_image_past_the_limit(): void
    {
        DB::table('sponsor_field_settings')->update(['compress_attachments_images' => true]);
        $image = imagecreatetruecolor(1800, 1800);
        for ($y = 0; $y < 1800; $y++) {
            for ($x = 0; $x < 1800; $x++) {
                imagesetpixel($image, $x, $y, (($x * 7919 + $y * 3571) % 256) * 65793);
            }
        }
        ob_start();
        imagejpeg($image, null, 1);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $this->assertGreaterThan(100 * 1024, strlen($bytes));
        $this->assertLessThanOrEqual(250 * 1024, strlen($bytes));
        $request = $this->uploadRequest('portrait.jpg', $bytes, '22');
        $operations = $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        clearstatcache();
        $this->assertLessThanOrEqual(250 * 1024, Storage::disk('public')->size($operations[0]['temp_path']));
    }

    public function test_image_at_exactly_250_kib_is_accepted(): void
    {
        $image = UploadedFile::fake()->image('portrait.png', 10, 10);
        $request = $this->uploadRequest('portrait.png', str_pad(file_get_contents($image->getRealPath()), 250 * 1024, "\0"), '22');
        $this->assertCount(1, $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request));
    }

    public function test_failed_transaction_can_retry_with_the_original_temporary_upload(): void
    {
        $request = $this->uploadRequest('identity.pdf', "%PDF-1.4\n%%EOF");
        DB::beginTransaction();
        $operations = $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        $operations[] = $this->operation('missing.pdf');
        try {
            $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), $operations);
        } catch (RuntimeException $exception) {
            DB::rollBack();
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, Attachment::count());
        DB::beginTransaction();
        $retry = $this->invoke('prepareUpdateAttachmentUploads', $this->sponsorship(), $request);
        $this->invoke('finalizeUpdateAttachmentUploads', $this->sponsorship(), $retry);
        DB::commit();
        $this->assertSame(1, Attachment::count());
        $this->assertSame("%PDF-1.4\n%%EOF", Storage::disk('public')->get($retry[0]['final_path']));
    }

    public function test_chunk_authorization_preserves_forbidden_status(): void
    {
        Auth::setUser((new User)->forceFill(['id' => 999, 'email' => 'audit@example.invalid']));
        try {
            $response = $this->controller->uploadAttachmentChunk(new Request(['sponsorship_id' => 'invalid']));
            $this->assertSame(403, $response->getStatusCode());
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    /** الفهرس الإنتاجي: id = 1 هي «الأم»، و2 هي «جد / جدة جهة الأب». */
    public function test_the_mother_relationship_is_id_one_and_not_id_two(): void
    {
        $this->assertTrue($this->invoke('relationshipIsMother', 1, 'الأم'));
        $this->assertTrue($this->invoke('relationshipIsMother', 1, ''));
        $this->assertTrue($this->invoke('relationshipIsMother', 23, 'أم'));
        $this->assertFalse($this->invoke('relationshipIsMother', 2, 'جد / جدة جهة الأب'));
        $this->assertFalse($this->invoke('relationshipIsMother', null, ''));
    }

    private function requireDeathCertificates(): void
    {
        DB::table('document_types')->where('id', 21)->update([
            'deceased_enabled' => true, 'deceased_required' => true,
        ]);
    }

    private function sponsorshipWithRelationship(int $id): object
    {
        DB::table('category_of_relations')->insertOrIgnore([
            ['id' => $id, 'attribute' => $id === 1 ? 'الأم' : 'جد / جدة جهة الأب'],
        ]);
        $sponsorship = $this->sponsorship();
        $sponsorship->relationData->data_relationship = $id;

        return $sponsorship;
    }

    public function test_a_paternal_grandfather_guardian_is_still_asked_for_the_mother_death_certificate(): void
    {
        $this->requireDeathCertificates();
        $missing = $this->invoke('validateRequiredAttachments', $this->sponsorshipWithRelationship(2), [], new Request([]));
        $this->assertStringContainsString('الأم المتوفية', implode(' | ', $missing));
    }

    public function test_a_mother_guardian_is_never_asked_for_her_own_death_certificate(): void
    {
        $this->requireDeathCertificates();
        $missing = $this->invoke('validateRequiredAttachments', $this->sponsorshipWithRelationship(1), [], new Request([]));
        $this->assertStringNotContainsString('الأم المتوفية', implode(' | ', $missing));
        $this->assertStringContainsString('الأب المتوفى', implode(' | ', $missing));
    }

    public function test_the_relationship_name_still_decides_when_the_catalog_id_moves(): void
    {
        $this->requireDeathCertificates();
        DB::table('category_of_relations')->insert(['id' => 31, 'attribute' => 'الأم']);
        $sponsorship = $this->sponsorship();
        $sponsorship->relationData->data_relationship = 31;

        $missing = $this->invoke('validateRequiredAttachments', $sponsorship, [], new Request([]));
        $this->assertStringNotContainsString('الأم المتوفية', implode(' | ', $missing));
    }

    public function test_a_mother_status_row_keyed_only_by_the_sponsorship_is_honoured(): void
    {
        Schema::create('portal_general_registration_field_values', function (Blueprint $table): void {
            $table->id();
            foreach (['identity_number', 'file_id_number', 'field_key', 'field_value'] as $column) $table->string($column)->nullable();
            $table->unsignedInteger('sponsorship_id');
            $table->unsignedInteger('updated_by_user_id')->nullable();
            $table->timestamps();
        });
        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => 123, 'file_id_number' => null,
            'field_key' => 'field_mother_status', 'field_value' => 'متوفية',
        ]);
        // صلة الجد وحدها لا تُثبت أن الأم حية، والمفتاح المحفوظ هو القرار.
        $this->assertFalse($this->invoke('motherIsAlive', $this->sponsorshipWithRelationship(2), new Request([])));

        DB::table('portal_general_registration_field_values')->insert([
            'sponsorship_id' => 123, 'file_id_number' => null, 'updated_at' => now()->addMinute(),
            'field_key' => 'field_mother_status', 'field_value' => 'حية',
        ]);
        $this->assertTrue($this->invoke('motherIsAlive', $this->sponsorshipWithRelationship(2), new Request([])));
    }

    public function test_family_documents_are_demanded_even_when_the_submission_omits_the_members(): void
    {
        DB::table('document_types')->where('id', 21)->update(['family_enabled' => true, 'family_required' => true]);
        DB::table('re_people')->insert([
            ['registration_id' => '000482', 'person_id' => '900123450', 'first_name' => 'Child'],
            ['registration_id' => '000482', 'person_id' => '900123451', 'first_name' => 'Member'],
        ]);

        $missing = $this->invoke('validateRequiredAttachments', $this->sponsorship(), [], new Request([]));

        $this->assertStringContainsString('فرد الأسرة 1', implode(' | ', $missing));
    }

    /** وثيقة متوفين غير إجبارية: بطاقة مصنَّفة «متوفى» بلا مطالبة برفع. */
    private function deceasedDocumentCard(): void
    {
        DB::table('document_types')->insert([
            'id' => 23, 'pref' => 'death_cert', 'description' => 'Death certificate',
            'file_type' => 'document', 'deceased_enabled' => true, 'deceased_required' => false,
        ]);
    }

    private function storedMotherDeathCertificate(string $contents = 'stale'): void
    {
        Storage::disk('public')->put('uploads/000482/death-cert.pdf', $contents);
        Attachment::create([
            'person_identity_number' => '900123453',
            'stored_file_name' => 'death-cert.pdf',
            'file_path' => 'storage/uploads/000482/death-cert.pdf',
            'file_type' => 'death_cert',
            'file_size' => strlen($contents),
        ]);
    }

    public function test_declaring_the_mother_alive_clears_her_dead_people_columns_and_portal_rows(): void
    {
        $request = $this->prepareHttpUpdate();
        $this->deceasedDocumentCard();
        DB::table('dead_people')->insert([
            'id' => 5, 're_file_id' => '000482',
            'father_id' => '900123452', 'father_first_name' => 'Father', 'father_death_date' => '2001-02-03',
            'mother_id' => '900123453', 'mother_first_name' => 'Mother', 'mother_death_date' => '2002-03-04',
            'mother_death_reason' => '7',
        ]);
        DB::table('portal_general_registration_field_values')->insert([
            ['sponsorship_id' => 123, 'file_id_number' => '000482', 'field_key' => 'field_mother_id', 'field_value' => '900123453'],
            ['sponsorship_id' => 123, 'file_id_number' => '000482', 'field_key' => 'field_mother_death_date', 'field_value' => '2002-03-04'],
            ['sponsorship_id' => 123, 'file_id_number' => '000482', 'field_key' => 'field_custom_note', 'field_value' => 'keep me'],
        ]);
        $request['fields'] = ['field_mother_status' => 'حية'];

        $this->postJson(route('user.update-sponsorship-data'), $request)->assertOk()->assertJsonPath('success', true);

        $row = DB::table('dead_people')->where('id', 5)->first();
        foreach (['mother_id', 'mother_first_name', 'mother_death_date', 'mother_death_reason'] as $column) {
            $this->assertNull($row->{$column}, $column.' كان يجب أن يُفرَّغ');
        }
        // أثر الأم لا يمسّ الأب: نفس الصف، أعمدة باقية.
        $this->assertSame('900123452', $row->father_id);
        $this->assertSame('Father', $row->father_first_name);
        $this->assertSame('2001-02-03', $row->father_death_date);

        $portal = DB::table('portal_general_registration_field_values');
        $this->assertSame(0, (clone $portal)->whereIn('field_key', ['field_mother_id', 'field_mother_death_date'])->count());
        $this->assertSame('keep me', $portal->where('field_key', 'field_custom_note')->value('field_value'));
    }

    public function test_declaring_the_mother_alive_removes_her_attachments_and_their_files(): void
    {
        $request = $this->prepareHttpUpdate();
        $this->deceasedDocumentCard();
        DB::table('dead_people')->insert(['id' => 6, 're_file_id' => '000482', 'mother_id' => '900123453']);
        $this->storedMotherDeathCertificate();
        $request['fields'] = ['field_mother_status' => 'حية'];

        $response = $this->postJson(route('user.update-sponsorship-data'), $request);
        $response->assertOk()->assertJsonPath('success', true);

        $this->assertSame(0, Attachment::where('person_identity_number', '900123453')->count());
        $this->assertFalse(Storage::disk('public')->exists('uploads/000482/death-cert.pdf'));
        // مرفق المكفول في نفس الإرسال يبقى بملفه: الحذف محصور بهوية الأم.
        $this->assertSame(1, Attachment::count());
        $this->assertSame([], $response->json('skipped_attachments'));
    }

    public function test_mother_attachments_stay_when_her_identity_still_serves_another_file(): void
    {
        $request = $this->prepareHttpUpdate();
        $this->deceasedDocumentCard();
        DB::table('dead_people')->insert(['id' => 7, 're_file_id' => '000482', 'mother_id' => '900123453']);
        DB::table('re_people')->insert([
            'id' => 4, 'registration_id' => '000483', 'person_id' => '900123453', 'first_name' => 'Mother elsewhere',
        ]);
        $this->storedMotherDeathCertificate('keep me');
        $request['fields'] = ['field_mother_status' => 'حية'];

        $response = $this->postJson(route('user.update-sponsorship-data'), $request);
        $response->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, Attachment::where('person_identity_number', '900123453')->count());
        $this->assertTrue(Storage::disk('public')->exists('uploads/000482/death-cert.pdf'));
        $this->assertContains('deceased_mother_still_referenced', array_column((array) $response->json('skipped_attachments'), 'reason'));

        // التفريغ نفسه تمّ: الأثر المحذوف هو ما لا يحميه سبب، لا ما تحميه.
        $this->assertNull(DB::table('dead_people')->where('id', 7)->value('mother_id'));
    }
}
