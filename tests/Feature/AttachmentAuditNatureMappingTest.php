<?php

namespace Tests\Feature;

use App\Services\AttachmentAuditService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * صفحة تدقيق المرفقات: طبيعة النوع (document/image/none) هي ما يقرر زر
 * «حذف مكررات «وثيقة» و«بدون فحص»»؛ المرفقات الإدارية تخزّن document_types.id
 * ومرفقات البوابة تخزّن document_types.pref، فيجب أن تُقرأ الطريقتان.
 */
class AttachmentAuditNatureMappingTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/attachment-audit-nature-'.bin2hex(random_bytes(8));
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
            $table->string('file_type')->nullable();
            $table->timestamps();
        });
        Schema::create('attachments', function ($table): void {
            $table->id();
            $table->string('person_identity_number')->nullable();
            $table->string('file_type')->nullable();
            $table->string('stored_file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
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

    /** @param array<int, array{id: int, pref: string, file_type: ?string}> $types */
    private function seedTypes(array $types): void
    {
        foreach ($types as $type) {
            DB::table('document_types')->insert([
                'id' => $type['id'], 'pref' => $type['pref'],
                'description' => 'نوع '.$type['id'], 'file_type' => $type['file_type'],
            ]);
        }
    }

    /** @return array<string, string|null> طبيعة كل مجموعة مفهرسة بالقيمة المخزّنة */
    private function duplicateNatures(): array
    {
        $natures = [];
        foreach (app(AttachmentAuditService::class)->findDuplicates()['groups'] as $group) {
            $natures[(string) $group['file_type']] = $group['file_type_nature'];
        }
        ksort($natures, SORT_STRING);

        return $natures;
    }

    private function duplicatePair(string $identity, string $storedType, int $count = 2): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('attachments')->insert([
                'person_identity_number' => $identity, 'file_type' => $storedType,
                'stored_file_name' => $identity.'-'.$storedType.'-'.$i.'.png',
                'file_path' => 'storage/uploads/123456/'.$identity.'-'.$storedType.'-'.$i.'.png',
                'file_size' => 1024, 'created_at' => now()->subDays($i), 'updated_at' => now(),
            ]);
        }
    }

    public function test_nature_is_resolved_from_admin_ids_and_portal_preferences(): void
    {
        $this->seedTypes([
            ['id' => 3, 'pref' => '3', 'file_type' => 'none'],
            ['id' => 25, 'pref' => '37', 'file_type' => 'none'],
            ['id' => 8, 'pref' => '8', 'file_type' => 'document'],
            ['id' => 9, 'pref' => '90', 'file_type' => 'image'],
        ]);
        $this->duplicatePair('4000000001', '3');
        $this->duplicatePair('4000000002', '37');
        $this->duplicatePair('4000000003', '8');
        $this->duplicatePair('4000000004', '90');

        $this->assertSame([
            '3' => 'none',
            '37' => 'none',
            '8' => 'document',
            '90' => 'image',
        ], $this->duplicateNatures());
    }

    public function test_existing_type_id_wins_over_an_equal_preference_of_another_type(): void
    {
        $this->seedTypes([
            ['id' => 12, 'pref' => '120', 'file_type' => 'image'],
            ['id' => 20, 'pref' => '12', 'file_type' => 'none'],
        ]);
        $this->duplicatePair('4000000005', '12');

        $this->assertSame(['12' => 'image'], $this->duplicateNatures());
    }

    public function test_existing_type_id_keeps_its_null_nature_over_an_equal_preference(): void
    {
        $this->seedTypes([
            ['id' => 12, 'pref' => '120', 'file_type' => null],
            ['id' => 20, 'pref' => '12', 'file_type' => 'none'],
        ]);
        $this->duplicatePair('4000000008', '12');

        $this->assertSame(['12' => null], $this->duplicateNatures());
    }

    public function test_values_matching_no_type_keep_a_null_nature(): void
    {
        $this->seedTypes([['id' => 1, 'pref' => '1', 'file_type' => 'document']]);
        $this->duplicatePair('4000000006', 'pdf');
        $this->duplicatePair('4000000007', '999');

        $this->assertSame(['999' => null, 'pdf' => null], $this->duplicateNatures());
    }
}
