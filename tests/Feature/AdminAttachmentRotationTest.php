<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminAttachmentRotationTest extends TestCase
{
    private const PERMISSION = 'تعديل سجل';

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
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        foreach (['permissions', 'roles'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->id();
                $blueprint->string('name');
                $blueprint->string('guard_name');
                $blueprint->timestamps();
                $blueprint->unique(['name', 'guard_name']);
            });
        }
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_type', 'model_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_type', 'model_id']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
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
        (require database_path('migrations/2026_11_20_000001_add_document_enhancement_to_attachments.php'))->up();
    }

    private function user(string $role, bool $canEdit): User
    {
        $user = User::create([
            'name' => $role,
            'email' => $role.'-'.uniqid().'@example.test',
            'password' => 'secret',
            'role' => $role,
        ]);
        if ($canEdit) {
            DB::table('permissions')->updateOrInsert(
                ['name' => self::PERMISSION, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->givePermissionTo(self::PERMISSION);
        } else {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $user;
    }

    /** A w x h canvas with a black 10x10 block pinned to its top-left corner. */
    private function markedImage(int $width, int $height, string $extension): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 0, 0, 9, 9, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        match (strtolower($extension)) {
            'jpg', 'jpeg' => imagejpeg($image, null, 95),
            default => imagepng($image),
        };
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function markerCorner(string $bytes): string
    {
        $image = imagecreatefromstring($bytes);
        $width = imagesx($image);
        $height = imagesy($image);
        $corners = [
            'top-left' => [2, 2],
            'top-right' => [$width - 3, 2],
            'bottom-left' => [2, $height - 3],
            'bottom-right' => [$width - 3, $height - 3],
        ];
        imagedestroy($image);
        foreach ($corners as $corner => [$x, $y]) {
            $probe = imagecreatefromstring($bytes);
            $red = imagecolorsforindex($probe, imagecolorat($probe, $x, $y))['red'];
            imagedestroy($probe);
            if ($red < 100) {
                return $corner;
            }
        }

        return 'none';
    }

    private function attachment(
        int $width = 48,
        int $height = 64,
        string $extension = 'png',
        string $fileType = 'identity',
        ?string $bytes = null
    ): Attachment {
        $name = 'attachment-'.uniqid().'.'.$extension;
        $relative = 'uploads/123456/'.$name;
        $bytes ??= $this->markedImage($width, $height, $extension);
        Storage::disk('public')->put($relative, $bytes);

        return Attachment::create([
            'person_identity_number' => '111111111',
            'stored_file_name' => $name,
            'file_path' => 'storage/'.$relative,
            'file_type' => $fileType,
            'file_size' => strlen($bytes),
            'file_hash' => hash('sha256', $bytes),
        ]);
    }

    private function bytes(Attachment $attachment): string
    {
        return (string) Storage::disk('public')->get(substr($attachment->file_path, strlen('storage/')));
    }

    private function rotate(Attachment|int $attachment): \Illuminate\Testing\TestResponse
    {
        $id = $attachment instanceof Attachment ? $attachment->id : $attachment;

        return $this->postJson(route('admin.records-management.rotate-attachment', $id));
    }

    public function test_rotation_endpoint_requires_admin_role_and_edit_permission(): void
    {
        $admin = $this->user('admin', true);
        $attachment = $this->attachment();
        $before = $this->bytes($attachment);
        $url = route('admin.records-management.rotate-attachment', $attachment->id);

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs($this->user('user', true))->postJson($url)->assertRedirect(route('user.dashboard'));
        $this->actingAs($this->user('admin', false))->postJson($url)->assertForbidden();
        $this->assertSame($before, $this->bytes($attachment));

        $this->actingAs($admin)->postJson(route('admin.records-management.rotate-attachment', 99999))
            ->assertStatus(422)
            ->assertJson(['success' => false, 'status' => 'missing']);
        $this->assertSame($before, $this->bytes($attachment));
    }

    public function test_rotation_turns_the_file_clockwise_in_place_and_keeps_its_identity(): void
    {
        $this->actingAs($this->user('admin', true));
        $attachment = $this->attachment(48, 64);
        $before = $this->bytes($attachment);
        $this->assertSame('top-left', $this->markerCorner($before));

        $this->rotate($attachment)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'rotated',
                'width' => 64,
                'height' => 48,
                'file_name' => $attachment->stored_file_name,
            ])
            ->assertJsonStructure(['version', 'message']);

        $after = $this->bytes($attachment);
        $dimensions = getimagesizefromstring($after);
        $this->assertNotSame($before, $after);
        $this->assertSame([64, 48], [$dimensions[0], $dimensions[1]]);
        $this->assertSame('image/png', $dimensions['mime']);
        $this->assertSame('top-right', $this->markerCorner($after));

        $fresh = $attachment->fresh();
        $this->assertSame($attachment->file_path, $fresh->file_path);
        $this->assertSame($attachment->stored_file_name, $fresh->stored_file_name);
        $this->assertSame($attachment->file_hash, $fresh->file_hash);
        $this->assertSame(strlen($after), (int) $fresh->file_size);
        $this->assertCount(1, Storage::disk('public')->files('uploads/123456'));
    }

    public function test_four_rotations_restore_the_original_orientation(): void
    {
        $this->actingAs($this->user('admin', true));
        $attachment = $this->attachment(48, 64);

        $expected = ['top-right' => [64, 48], 'bottom-right' => [48, 64], 'bottom-left' => [64, 48], 'top-left' => [48, 64]];
        foreach ($expected as $corner => [$width, $height]) {
            $this->rotate($attachment)->assertOk()->assertJson([
                'status' => 'rotated',
                'width' => $width,
                'height' => $height,
            ]);
            $this->assertSame($corner, $this->markerCorner($this->bytes($attachment)));
        }
    }

    public function test_jpeg_stays_jpeg_and_photos_are_rotatable_too(): void
    {
        $this->actingAs($this->user('admin', true));
        $photo = $this->attachment(40, 80, 'jpg', 'photo');

        $this->rotate($photo)->assertOk()->assertJson(['success' => true, 'status' => 'rotated', 'width' => 80, 'height' => 40]);

        $dimensions = getimagesizefromstring($this->bytes($photo));
        $this->assertSame('image/jpeg', $dimensions['mime']);
        $this->assertSame('top-right', $this->markerCorner($this->bytes($photo)));
    }

    public function test_non_raster_and_outside_files_are_rejected_without_touching_them(): void
    {
        $this->actingAs($this->user('admin', true));
        $pdf = $this->attachment(1, 1, 'pdf', 'identity', "%PDF-1.4\n% fake pdf payload\n");
        $escape = $this->attachment(48, 64, 'png', 'identity', $this->markedImage(48, 64, 'png'));
        $escape->forceFill(['file_path' => 'storage/app/private/x.png'])->save();

        $this->rotate($pdf)
            ->assertStatus(422)
            ->assertJson(['success' => false, 'status' => 'not-allowed']);
        $this->assertStringStartsWith('%PDF-1.4', $this->bytes($pdf));

        $this->rotate($escape)
            ->assertStatus(422)
            ->assertJson(['success' => false, 'status' => 'not-allowed']);
        $this->assertStringStartsWith('storage/app/private/', $escape->fresh()->file_path);
        $this->assertCount(2, Storage::disk('public')->files('uploads/123456'));
    }

    public function test_rotation_is_refused_while_document_enhancement_is_in_flight(): void
    {
        $this->actingAs($this->user('admin', true));
        $attachment = $this->attachment();
        $attachment->forceFill(['document_enhancement_status' => 'processing'])->save();
        $before = $this->bytes($attachment);

        $this->rotate($attachment)
            ->assertStatus(422)
            ->assertJson(['success' => false, 'status' => 'busy']);
        $this->assertSame($before, $this->bytes($attachment));
        $this->assertSame('processing', $attachment->fresh()->document_enhancement_status);
    }
}
