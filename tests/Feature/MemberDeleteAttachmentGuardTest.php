<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * حذف فرد من الأسرة يجب ألا يمسّ مرفقاته ما دامت هويته still تلعب دوراً: معيل ملفه،
 * متوفّاه (أب/أم أو إضافي)، أو مرتبطة بملف آخر بنفس الأدوار الأربعة — وقاعدة المقارنة
 * هي نفسها في حذف الملف الكامل، فلا مصدرين لقرار الحفظ.
 */
class MemberDeleteAttachmentGuardTest extends TestCase
{
    private const MEMBER_FILE = '000111';

    private const ORPHAN_IDENTITY = '900000001';

    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/member-delete-guard-'.bin2hex(random_bytes(8));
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
        Storage::fake('public');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('data', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number', 20);
            $table->string('data_id_number', 20)->nullable();
            $table->string('data_first_name')->nullable();
            $table->timestamps();
        });

        Schema::create('re_people', function (Blueprint $table): void {
            $table->id();
            $table->string('registration_id', 20);
            $table->string('person_id', 20)->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->timestamps();
        });

        Schema::create('dead_people', function (Blueprint $table): void {
            $table->id();
            $table->string('re_file_id', 20);
            $table->string('father_id', 20)->nullable();
            $table->string('mother_id', 20)->nullable();
        });

        Schema::create('additional_deceased', function (Blueprint $table): void {
            $table->id();
            $table->string('re_file_id', 20);
            $table->string('person_id', 20)->nullable();
        });

        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('person_identity_number', 20);
            $table->string('stored_file_name');
            $table->string('file_path');
            $table->string('file_type', 20)->default('0');
            $table->timestamps();
        });

        Schema::create('portal_general_registration_field_values', function (Blueprint $table): void {
            $table->id();
            $table->string('file_id_number', 20);
            $table->string('field_key')->nullable();
        });

        $this->actingAs(User::create([
            'name' => 'مشرف السجلات',
            'email' => 'records@example.test',
            'password' => bcrypt('test-only-password'),
            'role' => 'admin',
        ]));
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    public function test_deleting_a_member_keeps_his_attachments_while_he_is_his_own_breadwinner(): void
    {
        $this->guardianFile(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        [$attachmentId, $path] = $this->attachment(self::ORPHAN_IDENTITY, 'هوية.jpg');

        $response = $this->deleteMember($memberId);

        $response->assertOk()->assertJsonPath('attachments_kept', 1)->assertJsonPath('attachments_deleted', 0);
        $this->assertContains('معيل هذا الملف', $response->json('reasons'));
        $this->assertNotNull($this->attachmentRow($attachmentId));
        Storage::disk('public')->assertExists($path);
        $this->assertNull($this->memberRow($memberId), 'الفرد نفسه يُحذف، المحفوظ مرفقاته فقط');
    }

    public function test_deleting_a_member_keeps_his_attachments_while_he_is_a_deceased_parent_of_his_file(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        DB::table('dead_people')->insert(['re_file_id' => self::MEMBER_FILE, 'father_id' => self::ORPHAN_IDENTITY, 'mother_id' => null]);
        [, $path] = $this->attachment(self::ORPHAN_IDENTITY, 'شهادة_وفاة.jpg');

        $response = $this->deleteMember($memberId);

        $this->assertContains('متوفى هذا الملف (أب/أم)', $response->json('reasons'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_deleting_a_member_keeps_his_attachments_while_he_is_additional_deceased_of_his_file(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        DB::table('additional_deceased')->insert(['re_file_id' => self::MEMBER_FILE, 'person_id' => self::ORPHAN_IDENTITY]);
        $this->attachment(self::ORPHAN_IDENTITY, 'تقرير.pdf');

        $this->assertContains('متوفى إضافي في هذا الملف', $this->deleteMember($memberId)->json('reasons'));
        $this->assertSame(1, $this->attachmentCount(self::ORPHAN_IDENTITY));
    }

    public function test_another_file_having_him_as_breadwinner_keeps_the_attachments_and_names_that_file(): void
    {
        $this->assertCrossFileLink(fn () => $this->guardianFile('000222', self::ORPHAN_IDENTITY), 'معيل في الملف 000222');
    }

    public function test_another_file_having_him_as_a_member_keeps_the_attachments(): void
    {
        $this->assertCrossFileLink(fn () => $this->member('000222', self::ORPHAN_IDENTITY), 'فرد في الملف 000222');
    }

    public function test_another_file_having_him_as_a_deceased_parent_keeps_the_attachments(): void
    {
        $this->assertCrossFileLink(
            fn () => DB::table('dead_people')->insert(['re_file_id' => '000222', 'father_id' => self::ORPHAN_IDENTITY, 'mother_id' => null]),
            'متوفى (أب/أم) في الملف 000222'
        );
    }

    public function test_another_file_having_him_as_additional_deceased_keeps_the_attachments(): void
    {
        $this->assertCrossFileLink(
            fn () => DB::table('additional_deceased')->insert(['re_file_id' => '000222', 'person_id' => self::ORPHAN_IDENTITY]),
            'متوفى إضافي في الملف 000222'
        );
    }

    private function assertCrossFileLink(callable $link, string $reason): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        $link();
        [, $path] = $this->attachment(self::ORPHAN_IDENTITY, 'وثيقة.jpg');

        $response = $this->deleteMember($memberId);

        $this->assertContains($reason, $response->json('reasons'), "ارتباط «{$reason}» لم يُحسب حافظاً");
        $this->assertContains('000222', $response->json('files'), 'رسالة السبب يجب أن تسمّي الملف الآخر');
        $this->assertSame(1, $this->attachmentCount(self::ORPHAN_IDENTITY));
        Storage::disk('public')->assertExists($path);
    }

    public function test_a_second_membership_row_of_the_same_identity_in_the_same_file_keeps_the_attachments(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $keptMember = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        $deletedMember = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        [, $path] = $this->attachment(self::ORPHAN_IDENTITY, 'توأم.jpg');

        $response = $this->deleteMember($deletedMember);

        $this->assertContains('لا يزال فرداً مسجّلاً في هذا الملف', $response->json('reasons'));
        Storage::disk('public')->assertExists($path);
        $this->assertNull($this->memberRow($deletedMember));
        $this->assertNotNull($this->memberRow($keptMember));
    }

    public function test_an_unreferenced_member_still_loses_his_rows_files_and_folder(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        [$attachmentId, $path] = $this->attachment(self::ORPHAN_IDENTITY, 'زائدة.jpg');

        $response = $this->deleteMember($memberId);

        $response->assertJsonPath('attachments_kept', 0)->assertJsonPath('attachments_deleted', 1);
        $this->assertSame([], $response->json('reasons'));
        $this->assertNull($this->attachmentRow($attachmentId));
        Storage::disk('public')->assertMissing($path);
        $this->assertSame([], Storage::disk('public')->allFiles('uploads/'.self::ORPHAN_IDENTITY), 'المجلد الفارغ يُزال');
    }

    public function test_a_physically_shared_file_survives_when_another_row_still_references_it(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        $sharedPath = 'uploads/'.self::ORPHAN_IDENTITY.'/مشترك.jpg';
        $dropped = DB::table('attachments')->insertGetId([
            'person_identity_number' => self::ORPHAN_IDENTITY,
            'stored_file_name' => 'مشترك.jpg',
            'file_path' => 'storage/'.$sharedPath,
            'file_type' => '12',
        ]);
        DB::table('attachments')->insert([
            'person_identity_number' => '700000007',
            'stored_file_name' => 'مشترك.jpg',
            'file_path' => $sharedPath,
            'file_type' => '12',
        ]);
        Storage::disk('public')->put($sharedPath, 'bytes');

        $response = $this->deleteMember($memberId);

        $response->assertJsonPath('attachments_deleted', 1);
        $this->assertNull($this->attachmentRow($dropped), 'الصف المحذوف يبقى محذوفاً');
        Storage::disk('public')->assertExists($sharedPath);
    }

    public function test_a_shared_file_survives_even_when_the_retained_row_names_it_differently(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        $sharedPath = 'uploads/'.self::ORPHAN_IDENTITY.'/مشترك.jpg';
        $dropped = DB::table('attachments')->insertGetId([
            'person_identity_number' => self::ORPHAN_IDENTITY,
            'stored_file_name' => 'مشترك.jpg',
            'file_path' => $sharedPath,
            'file_type' => '12',
        ]);
        DB::table('attachments')->insert([
            'person_identity_number' => '700000007',
            'stored_file_name' => 'لقب-آخر.jpg',
            'file_path' => 'storage/'.$sharedPath,
            'file_type' => '12',
        ]);
        Storage::disk('public')->put($sharedPath, 'bytes');

        $this->deleteMember($memberId)->assertJsonPath('attachments_deleted', 1);

        $this->assertNull($this->attachmentRow($dropped));
        Storage::disk('public')->assertExists($sharedPath);
    }

    public function test_a_non_numeric_identity_never_touches_the_attachment_table(): void
    {
        $this->guardianFile(self::MEMBER_FILE, '700000007');
        $memberId = $this->member(self::MEMBER_FILE, '—');
        [, $path] = $this->attachment('—', 'نادر.jpg');

        $this->deleteMember($memberId)->assertJsonPath('attachments_kept', 0);

        $this->assertSame(1, $this->attachmentCount('—'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_whole_file_deletion_protects_only_links_outside_that_file(): void
    {
        $recordId = $this->guardianFile(self::MEMBER_FILE, '700000007');
        $this->guardianFile('000222', self::ORPHAN_IDENTITY);
        $this->member(self::MEMBER_FILE, self::ORPHAN_IDENTITY);
        [$kept, $keptPath] = $this->attachment(self::ORPHAN_IDENTITY, 'معيل-ملف-آخر.jpg');
        [$dropped, $droppedPath] = $this->attachment('700000007', 'معيل-هذا-الملف.jpg');

        $this->delete(route('admin.records.management.delete', $recordId))->assertRedirect(route('admin.records.management'));

        $this->assertNotNull($this->attachmentRow($kept), 'ارتباط بملف آخر يبقى محفوظاً كما كان قبل إعادة التوصيل');
        Storage::disk('public')->assertExists($keptPath);
        $this->assertNull($this->attachmentRow($dropped), 'أدوار الملف المحذوف نفسه لا تُحسب حمايةً');
        Storage::disk('public')->assertMissing($droppedPath);
        $this->assertStringContainsString('تم الحفاظ على 1 مرفق', session('success'));
    }

    private function deleteMember(int $memberId)
    {
        return $this->postJson(route('admin.records-management.delete-family-member', $memberId));
    }

    private function guardianFile(string $fileNumber, string $identity): int
    {
        return DB::table('data')->insertGetId([
            'file_id_number' => $fileNumber,
            'data_id_number' => $identity,
            'data_first_name' => 'معيل',
        ]);
    }

    private function member(string $fileNumber, string $identity): int
    {
        return DB::table('re_people')->insertGetId([
            'registration_id' => $fileNumber,
            'person_id' => $identity,
            'first_name' => 'فرد',
            'last_name' => 'أسرة',
        ]);
    }

    /** @return array{0:int,1:string} */
    private function attachment(string $identity, string $name): array
    {
        $path = 'uploads/'.$identity.'/'.$name;
        Storage::disk('public')->put($path, 'bytes');
        $id = DB::table('attachments')->insertGetId([
            'person_identity_number' => $identity,
            'stored_file_name' => $name,
            'file_path' => 'storage/'.$path,
            'file_type' => '3',
        ]);

        return [$id, $path];
    }

    private function attachmentRow(int $id): ?object
    {
        return DB::table('attachments')->where('id', $id)->first();
    }

    private function attachmentCount(string $identity): int
    {
        return DB::table('attachments')->where('person_identity_number', $identity)->count();
    }

    private function memberRow(int $id): ?object
    {
        return DB::table('re_people')->where('id', $id)->first();
    }
}
