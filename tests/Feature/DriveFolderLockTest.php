<?php

namespace Tests\Feature;

use App\Services\RcloneGoogleDriveService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * مجلد المكفول على Drive كان يُخلَق مرتين بحرفية الاسم نفسها، بدليل الإنتاج
 * (كائنان باسم «محمد حسني محمد العمصي_801907429» بفارق ٢٣٦ ميلي ثانية، وسبعة
 * صفوف رفع في الثانية واحدة). السبب: rclone mkdir/copy بلا فحص وجود ولا قفل،
 * مع عاملَين على الطابور default.
 *
 * لا لمس لقاعدة البيانات هنا: العملية كلها في rclone وهمي.
 */
class DriveFolderLockTest extends TestCase
{
    private const ORG = 'المؤاخاة البحرين';
    private const PERSON = 'محمد حسني محمد العمصي_801907429';
    private const OTHER_PERSON = 'خالد محمد سليم المغاري_404284440';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.rclone.remote_name' => 'alhayahorphans',
            'services.rclone.root_folder' => 'temp',
            'services.rclone.path' => '/bin/rclone',
            'services.rclone.config' => null,
            'services.rclone.folder_settle_ms' => 0,
            'services.rclone.folder_lock_wait_seconds' => 1,
        ]);
    }

    private function service(): RcloneGoogleDriveService
    {
        return new RcloneGoogleDriveService();
    }

    /** مسار المجلد كما يبنيه الخدمة. */
    private function remotePath(): string
    {
        return 'alhayahorphans:temp/' . self::ORG . '/' . self::PERSON;
    }

    /**
     * Fake rclone: listing() يجيب أسماء المجلدات، وmkdir يسجّل أنه جرى.
     *
     * @param  string[]  $listing  الأسماء التي يردها listing()
     * @param  array<int,string>  $mkdirCalls  تُملأ بالمرجع: كل mkdir حقيقي
     */
    private function fakeDrive(array $listing, array &$mkdirCalls, array &$lsfCalls): void
    {
        Process::fake([
            '*lsf*' => function () use ($listing, &$lsfCalls) {
                $lsfCalls[] = 'lsf';

                return implode("\n", array_map(static fn (string $n): string => $n . '/', $listing)) . "\n";
            },
            '*mkdir*' => function () use (&$mkdirCalls) {
                $mkdirCalls[] = 'mkdir';

                return '';
            },
            '*copy*' => function () {
                return '';
            },
        ]);
    }

    private function localFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'drive-test-');
        file_put_contents($path, 'xxx');

        return $path;
    }

    public function test_it_does_not_create_a_folder_the_listing_already_reports(): void
    {
        $mkdirCalls = [];
        $lsfCalls = [];
        $this->fakeDrive([self::OTHER_PERSON, self::PERSON], $mkdirCalls, $lsfCalls);

        $this->assertTrue($this->service()->ensureFolderStructure(self::ORG, self::PERSON));
        $this->assertSame([], $mkdirCalls, 'مجلد موجود لا يُعاد إنشاؤه');
    }

    public function test_it_creates_the_folder_once_when_the_listing_reports_it_missing(): void
    {
        $mkdirCalls = [];
        $lsfCalls = [];
        $this->fakeDrive([self::OTHER_PERSON], $mkdirCalls, $lsfCalls);

        $this->assertTrue($this->service()->ensureFolderStructure(self::ORG, self::PERSON));
        $this->assertCount(1, $mkdirCalls, 'مجلد غائب يُخلق مرة واحدة');
        $this->assertCount(1, $lsfCalls, 'فحص واحد يكفي حين لم يكن موجوداً');
    }

    /**
     * الجوهر: سبعة مرفقات لأسرة واحدة في حفظة واحدة = مولّد واحد للمجلد.
     * اليوم لا إنشاء صريح إطلاقاً، فتتولّى كل «rclone copy» خلق الدليل بنفسها
     * وتصطدم بأختها — وهذا هو الاختبار الذي يسقط قبل الإصلاح.
     */
    public function test_two_uploads_to_a_brand_new_folder_create_it_only_once(): void
    {
        $calls = [];
        $created = false;

        Process::fake([
            '*lsf*' => function () use (&$calls, &$created) {
                $calls[] = 'lsf';

                return ($created ? self::PERSON : self::OTHER_PERSON) . "/\n";
            },
            '*mkdir*' => function () use (&$calls, &$created) {
                $calls[] = 'mkdir';
                $created = true;

                return '';
            },
            '*copy*' => function () use (&$calls) {
                $calls[] = 'copy';

                return '';
            },
        ]);

        $file = $this->localFile();
        $service = $this->service();

        foreach (['هوية', 'شهادة'] as $index => $name) {
            $result = $service->uploadFile($file, self::ORG, self::PERSON, $name, 'jpg', $index + 1);
            $this->assertTrue($result['success'], 'الرفع رقم ' . ($index + 1) . ' فشل: ' . ($result['message'] ?? ''));
        }

        @unlink($file);

        $mkdirCount = count(array_filter($calls, static fn (string $call): bool => $call === 'mkdir'));
        $this->assertSame(1, $mkdirCount, 'مرتان = مجلدان بالاسم نفسه على Drive');

        $firstMkdir = array_search('mkdir', $calls, true);
        $firstCopy = array_search('copy', $calls, true);
        $this->assertNotFalse($firstMkdir, 'المجلد يُضمن صراحةً قبل النسخ');
        $this->assertNotFalse($firstCopy);
        $this->assertLessThan($firstCopy, $firstMkdir, 'الخلق يسبق أول نسخة، لا تخلقه النسخة');
    }

    public function test_it_refuses_to_touch_drive_while_another_process_holds_the_folder_lock(): void
    {
        $mkdirCalls = [];
        $lsfCalls = [];
        $this->fakeDrive([self::OTHER_PERSON], $mkdirCalls, $lsfCalls);

        $service = $this->service();
        $lock = Cache::lock($service->folderLockKey(self::ORG, self::PERSON), 30);
        $this->assertTrue($lock->acquire(), 'القفل قابل للاستخدام في الاختبار');

        $result = $service->uploadFile($this->localFile(), self::ORG, self::PERSON, 'هوية', 'jpg', 1);
        $lock->release();

        $this->assertFalse($result['success'], 'لا رفع على حساب مجلد محجوز: الانتظار للمهمة اللاحقة أأمن');
        $this->assertSame([], $lsfCalls, 'لا أمر rclone قبل كسب القفل');
        $this->assertSame([], $mkdirCalls);
    }

    /**
     * التكرار القائم الآن في الإنتاج: اسمان متطابقان في الأب نفسه. الصمت هنا
     * يعني مولّداً ثالثاً عند كل حفظة.
     */
    public function test_it_reports_the_folder_that_already_exists_twice_instead_of_creating_it_again(): void
    {
        config(['services.rclone.folder_settle_ms' => 0]);
        Log::spy();

        $mkdirCalls = [];
        $lsfCalls = [];
        $this->fakeDrive([self::PERSON, self::PERSON], $mkdirCalls, $lsfCalls);

        $this->assertTrue($this->service()->ensureFolderStructure(self::ORG, self::PERSON));
        $this->assertSame([], $mkdirCalls);

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message): bool => str_contains($message, 'DRIVE_FOLDER_DUPLICATE'))
            ->atLeast();
    }

    /**
     * فهرس Drive ليس لحظياً: من خلق المجلد قبل لحظة قد لا يظهر في listing
     * العامل الآخر. إعادة الفحص بعد مهدة قصيرة تسدّ هذه الفجوة.
     */
    public function test_it_rechecks_the_listing_before_creating_what_a_peer_just_created(): void
    {
        config(['services.rclone.folder_settle_ms' => 80]);

        $mkdirCalls = [];
        $lsfCalls = [];
        $seen = 0;

        Process::fake([
            '*lsf*' => function () use (&$seen, &$lsfCalls) {
                $lsfCalls[] = 'lsf';
                $seen++;

                return ($seen >= 2 ? self::PERSON : self::OTHER_PERSON) . "/\n";
            },
            '*mkdir*' => function () use (&$mkdirCalls) {
                $mkdirCalls[] = 'mkdir';

                return '';
            },
            '*copy*' => fn () => '',
        ]);

        $this->assertTrue($this->service()->ensureFolderStructure(self::ORG, self::PERSON));
        $this->assertCount(2, $lsfCalls, 'فحص ثانٍ قبل الخلق');
        $this->assertSame([], $mkdirCalls, 'مجلد خلقه زميلي للتوّ لا يُخلق مرتين');
    }

    /**
     * تثبيت وصلة: الحفظة من صفحة التحديث تخلق المجلد مرة واحدة في الطلب قبل
     * توزيع المهام، فلا تدخل سبعة عمليات طابور على مسار غير موجود.
     *
     * الوصلة محكومة بـ $driveEnabled && $hasDriveEligibleFile، لذا نطلب النص
     * كاملاً: «if (false) { … ensureFolderStructure … }» يُبقي الكلمة ولكن يقتل
     * الإنشاء المسبق — وقد نجا هذا التحريف من صياغة أخف، فشدّدها mutation test.
     */
    public function test_the_update_page_precreates_the_family_folder_before_dispatching_jobs(): void
    {
        $source = (string) file_get_contents(app_path('Http/Controllers/Users/ShowGeneralRegisrationController.php'));

        $start = strpos($source, 'private function completeUpdateAttachmentUploads');
        $this->assertNotFalse($start, 'الدالة المرجّعة غيّرت اسمها');

        $beforeDispatch = substr(
            $source,
            $start,
            strpos($source, 'foreach ($operations as $operation)', $start) - $start
        );

        $pattern = '/if \(\$driveEnabled && \$hasDriveEligibleFile\) \{\s*try \{\s*\(new RcloneGoogleDriveService\(\)\)->ensureFolderStructure\(\s*\$organizationName,\s*\$orphanFolder\s*\);/s';

        $this->assertMatchesRegularExpression(
            $pattern,
            $beforeDispatch,
            'لا إنشاء مسبق حيّ للمجلد قبل توزيع المهام (إنشاء المجلد مرة واحدة في الطلب)'
        );
    }
}
