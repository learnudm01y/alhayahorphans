<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RecordsManagementController;
use App\Models\Attachment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminRecordsManagementTemporaryAttachmentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        $this->createSchema();
        Storage::fake('public');
    }

    private function createSchema(): void
    {
        Schema::create('provinces', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number');
            $table->unsignedInteger('data_section_id');
            $table->string('data_id_number');
            $table->string('data_first_name');
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
            $table->string('data_relationship')->nullable();
            $table->date('data_birth_date')->nullable();
            $table->integer('data_gender')->nullable();
            $table->string('data_phone_number')->nullable();
            $table->string('data_alt_phone_number')->nullable();
            $table->integer('data_number_of_individuals')->nullable();
            $table->string('data_marital_status')->nullable();
            $table->string('data_academic_qualification')->nullable();
            $table->string('data_displacement_status')->nullable();
            $table->string('data_address_before_displacement')->nullable();
            $table->string('data_current_address')->nullable();
            $table->string('data_city')->nullable();
            $table->unsignedInteger('data_province');
            $table->string('data_health_status')->nullable();
            $table->text('data_description_needs')->nullable();
            $table->integer('data_number_mail')->nullable();
            $table->integer('data_number_female')->nullable();
            $table->integer('data_number_of_individuals_with_chronic_diseases')->nullable();
            $table->integer('data_number_of_people_with_special_needs')->nullable();
            $table->string('data_employment_status_breadwinner')->nullable();
            $table->string('data_housing_status')->nullable();
            $table->string('data_current_housing_type')->nullable();
            $table->string('data_user_insert_data')->nullable();
            $table->unsignedInteger('data_request_status');
            $table->timestamps();
        });
        Schema::create('reserved_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('session_id');
            $table->timestamp('reserved_at')->nullable();
            $table->boolean('used')->default(false);
            $table->timestamps();
        });
        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('person_identity_number');
            $table->string('stored_file_name');
            $table->string('file_path');
            $table->string('file_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_hash')->nullable();
            $table->timestamps();
        });
        DB::table('provinces')->insert(['id' => 1]);
    }

    private function store(array $attachments, array $overrides = [])
    {
        $request = Request::create('/admin/records-management/store', 'POST', array_merge([
            'file_id_number' => '123456',
            'data_section_id' => 2,
            'data_id_number' => '123456789',
            'data_first_name' => 'اختبار',
            'data_father_name' => 'أب',
            'data_grand_father_name' => 'جد',
            'data_family_name' => 'عائلة',
            'data_birth_date' => '1990-01-01',
            'data_gender' => 1,
            'data_province' => 1,
            'attachments' => $attachments,
        ], $overrides), [], [], ['HTTP_ACCEPT' => 'application/json']);

        return app(RecordsManagementController::class)->store($request);
    }

    public function test_phone_number_with_leading_zero_is_accepted_without_attachments(): void
    {
        $response = $this->store([], ['data_phone_number' => '0599999999']);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('0599999999', DB::table('data')->value('data_phone_number'));
        $this->assertSame(0, Attachment::count());
    }

    public function test_duplicate_temporary_content_is_saved_only_once(): void
    {
        $bytes = 'same-image-content';
        $firstPath = 'temp_uploads/123456/first.jpg';
        $secondPath = 'temp_uploads/123456/second.jpg';
        Storage::disk('public')->put($firstPath, $bytes);
        Storage::disk('public')->put($secondPath, $bytes);

        $response = $this->store([
            [
                'temp_path' => $firstPath,
                'person_identity_number' => 'main',
                'stored_file_name' => 'first.jpg',
                'file_type' => 'identity',
                'file_id_number' => '123456',
            ],
            [
                'temp_path' => $secondPath,
                'person_identity_number' => 'main',
                'stored_file_name' => 'second.jpg',
                'file_type' => 'identity',
                'file_id_number' => '123456',
            ],
        ]);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(1, Attachment::count());
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertMissing($secondPath);
        Storage::disk('public')->assertMissing('temp_uploads/123456');
    }

    public function test_invalid_temporary_path_is_rejected_without_saving_the_record(): void
    {
        $response = $this->store([[
            'temp_path' => 'temp_uploads/../secret.jpg',
            'person_identity_number' => 'main',
            'stored_file_name' => 'secret.jpg',
            'file_type' => 'identity',
            'file_id_number' => '123456',
        ]]);

        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $this->assertSame(0, Attachment::count());
        $this->assertSame(0, DB::table('data')->count());
    }

    public function test_completed_temporary_attachment_is_saved_moved_and_cleaned_up(): void
    {
        $bytes = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAH/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAEFAqf/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oACAEDAQE/ASP/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oACAECAQE/ASP/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAY/Al//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAE/IV//2gAMAwEAAgADAAAAEP/EABQRAQAAAAAAAAAAAAAAAAAAABD/2gAIAQMBAT8QH//EABQRAQAAAAAAAAAAAAAAAAAAABD/2gAIAQIBAT8QH//EABQQAQAAAAAAAAAAAAAAAAAAABD/2gAIAQEAAT8QH//Z', true);
        $tempPath = 'temp_uploads/123456/identity.jpg';
        Storage::disk('public')->put($tempPath, $bytes);

        $response = $this->store([[
            'temp_path' => $tempPath,
            'person_identity_number' => 'main',
            'stored_file_name' => 'identity.jpg',
            'file_type' => 'identity',
            'file_id_number' => '123456',
        ]]);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(1, Attachment::count());
        $attachment = Attachment::first();
        $this->assertSame('123456789', $attachment->person_identity_number);
        $this->assertSame('identity', $attachment->file_type);
        $this->assertSame(hash('sha1', $bytes), $attachment->file_hash);
        $this->assertSame(strlen($bytes), (int) $attachment->file_size);
        $this->assertStringStartsWith('storage/uploads/123456/', $attachment->file_path);
        Storage::disk('public')->assertExists(substr($attachment->file_path, strlen('storage/')));
        Storage::disk('public')->assertMissing($tempPath);
        Storage::disk('public')->assertMissing('temp_uploads/123456');
    }
}
