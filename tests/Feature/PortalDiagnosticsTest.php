<?php

namespace Tests\Feature;

use App\Support\PortalDiagnostics\ErrorCatalog;
use App\Support\PortalDiagnostics\ErrorSignature;
use App\Support\PortalDiagnostics\IdentityResolver;
use App\Support\PortalDiagnostics\LogTailer;
use App\Support\PortalUploadMessages;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PortalDiagnosticsTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir().'/portal-diagnostics-test-'.bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'logs/nginx'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage.'/'.$directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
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

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->isolatedStorage);
        }
    }

    /** تكتب نصًا في ملف لوغ داخل التخزين المعزول وتعيد مساره المطلق. */
    private function writeLog(string $relative, string $body): string
    {
        $path = $this->isolatedStorage.'/logs/'.$relative;
        (new Filesystem)->ensureDirectoryExists(dirname($path));
        file_put_contents($path, $body);

        return $path;
    }

    public function test_continuation_lines_join_their_entry(): void
    {
        // الحقيقة المقيسة: 1391 مدخلًا مقابل 5639 سطرًا — بلا دمج تضيع المكدّسات.
        $path = $this->writeLog('laravel.log', implode("\n", [
            '[2026-12-07 03:10:01] production.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-AAAAAA","exception":"Illuminate\\\\View\\\\ViewException"}',
            '#0 /var/www/html/alhayahorphans/app/Foo.php(10): bar()',
            '#1 {main}',
            '[2026-12-07 03:10:09] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-BBBBBB","status":422}',
            '',
        ]));

        $entries = (new LogTailer)->read($path)['entries'];

        $this->assertCount(2, $entries);
        $this->assertSame('R-AAAAAA', $entries[0]['context']['reference']);
        $this->assertStringContainsString('#1 {main}', $entries[0]['extra']);
        $this->assertSame('R-BBBBBB', $entries[1]['context']['reference']);
    }

    public function test_missing_and_undecodable_files_never_throw(): void
    {
        $tailer = new LogTailer;

        $this->assertSame('missing', $tailer->read($this->isolatedStorage.'/logs/nope.log')['status']);

        $blocked = $this->writeLog('laravel.log', 'سطر بلا بادئة لوغ أصلًا');
        $this->assertSame(0, count($tailer->read($blocked)['entries']));
    }

    public function test_readraw_keeps_nginx_lines_that_group_would_drop(): void
    {
        $path = $this->writeLog('nginx/access.log', implode("\n", [
            '162.158.80.178 - - [07/Dec/2026:05:41:54 +0000] "GET /user/general-registration HTTP/1.1" 500 78114 "-" "Mozilla/5.0 (iPhone)"',
            '',
        ]));
        $tailer = new LogTailer(6_291_456, $this->isolatedStorage.'/logs/nginx');

        $raw = $tailer->readRaw($path, 500);
        $this->assertSame('ok', $raw['status']);
        $this->assertCount(1, $raw['lines']);
        $this->assertCount(0, $tailer->read($path)['entries'], 'سطر nginx لا يطابق بادئة Laravel فلا يدخل التجميع');
        $this->assertSame($this->isolatedStorage.'/logs/nginx', $tailer->serverRoot());
    }

    public function test_outside_allowlist_is_denied(): void
    {
        $secret = $this->writeLog('../private/secret.log', '[2026-12-07 03:10:01] production.ERROR: x');

        $this->assertFalse((new LogTailer)->isAllowed($secret));
        $this->assertSame('denied', (new LogTailer)->read($secret)['status']);
    }

    public function test_gz_archives_are_tailed_not_headed(): void
    {
        // الأرشيف المدوَّر هو ما تُقرأ منه الصفحة «أمس»: الحلقة القديمة كانت تتوقف عند
        // أقدم 3000 بايت فتُظهر بداية اليوم المنقضي وتخفي الأحداث التي جاء المدير لأجلها.
        $lines = [];
        for ($i = 1; $i <= 400; $i++) {
            $lines[] = sprintf(
                '[2026-12-06 %02d:%02d:%02d] production.WARNING: ⛔ رفض التسجيل العام {"ref":"R-%d"}',
                intdiv($i, 60) % 24, $i % 60, $i % 60, $i
            );
        }
        $path = $this->writeLog('laravel-2026-12-06.log.gz', (string) gzencode(implode("\n", $lines)."\n"));

        $result = (new LogTailer)->read($path, 400, 3000);

        $this->assertSame('ok', $result['status']);
        $this->assertLessThanOrEqual(3000, $result['bytes']);
        $this->assertNotEmpty($result['entries']);
        $this->assertSame('R-400', $result['entries'][array_key_last($result['entries'])]['context']['ref']);
    }

    public function test_an_oversized_message_is_capped(): void
    {
        // قيس في الإنتاج سطر واحد بحجم 2.4 MB: الرسالة المفتوحة تُخزَّن في الكاش 25 ثانية
        // لكل مصدر، فحدّ الأحرف ليس تجميلًا المخرج بل حماية الذاكرة.
        $path = $this->writeLog('laravel.log',
            '[2026-12-07 03:10:01] production.ERROR: 💥 عطل '.str_repeat('ك', 20_000)."\n");

        $entry = (new LogTailer)->read($path)['entries'][0];

        $this->assertLessThanOrEqual(4001, mb_strlen($entry['message']));
        $this->assertStringEndsWith('…', $entry['message']);
    }

    public function test_an_oversized_context_is_not_decoded(): void
    {
        // `context` يُخزَّن كما هو وتُقرأ منه الهوية: جسم JSON أضخم من الحدّ يبقى داخل
        // الرسالة المحسومة، وإلا عاد تسريب الذاكرة الذي منعه حدّ الرسالة نفسه.
        $path = $this->writeLog('laravel.log',
            '[2026-12-07 03:10:01] production.ERROR: 💥 عطل {"blob":"'.str_repeat('ك', 20_000).'"}'."\n");

        $entry = (new LogTailer)->read($path)['entries'][0];

        $this->assertSame([], $entry['context']);
        $this->assertLessThanOrEqual(4001, mb_strlen($entry['message']));
    }

    public function test_tail_budget_never_reads_more_than_configured_bytes(): void
    {
        $body = '';
        for ($i = 0; $i < 400; $i++) {
            $body .= '[2026-12-07 03:10:01] production.WARNING: ⚠️ سطر طويل '.str_repeat('ك', 200)."\n";
        }
        $path = $this->writeLog('laravel.log', $body);
        $size = filesize($path);

        $result = (new LogTailer(20_000))->read($path, 400);

        $this->assertLessThanOrEqual(20_000, $result['bytes']);
        $this->assertLessThan($size, $result['bytes']);
        $this->assertNotEmpty($result['entries']);
    }

    public function test_signature_code_is_stable_across_days_and_numbers(): void
    {
        // النصّان الخامّان على normalize مباشرة، لا عبر LogTailer: الفصل الآلي للسياق كان يسوّي
        // المدخلين قبل أي قاعدة، فيبقى الاختبار أجوف لا يثبّت شيئًا (recheck-2 §N1/M5).
        $first = ErrorSignature::normalize('[2026-12-06 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}');
        $second = ErrorSignature::normalize('[2026-12-07 19:44:59] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-ZZZ999","status":500}');

        $this->assertNotSame('', $first);
        $this->assertSame($first, $second);
        $this->assertStringNotContainsString('2026-12-06', $first);
        $this->assertStringNotContainsString('R-A61F9F', $first);
        $this->assertMatchesRegularExpression('/^E-[0-9A-F]{4}$/', ErrorSignature::code($first));
        $this->assertSame(ErrorSignature::code($first), ErrorSignature::code($second));
    }

    public function test_normalization_collapses_ids_paths_ips_and_sql(): void
    {
        $raw = '💥 عطل أثناء التسجيل العام في E:\\laragon\\www\\x\\a.php:12 و 162.158.80.178 '.
            'و SQLSTATE[42S22]: Column not found: 1054 Unknown column \'user_type\' '.
            '(Connection: mysql, SQL: select * from data where id = 470545310)';
        $normalized = ErrorSignature::normalize($raw);

        // النواشير نفسها لا غياب النص: حذف قاعدة IP يترك `<n>.<n>.80.<n>` بلا `<ip>`،
        // وحذف قاعدة المسار يترك `laragon`، وحذف قاعدة الأرقام يترك `1054`.
        $this->assertStringContainsString('<ip>', $normalized);
        $this->assertStringContainsString('<path>', $normalized);
        $this->assertStringContainsString('<n>', $normalized);
        $this->assertStringNotContainsString('162.158.80.178', $normalized);
        $this->assertStringNotContainsString('laragon', $normalized);
        $this->assertStringNotContainsString('1054', $normalized);
        $this->assertStringContainsString('unknown column', $normalized);
        $this->assertStringNotContainsString('select * from data', $normalized);
        $this->assertLessThanOrEqual(160, mb_strlen($normalized));
    }

    public function test_a_pathological_message_is_cut_to_the_signature_cap(): void
    {
        // القصّ عند 160 ثم trim: لو تُرك ذيل المخرجات بمسافة، أعادت تمريرها على normalize حذفَها
        // فتتغيّر الحرفة الأخيرة وينفصل الرمز — التوقيع يجب أن يكون نقطة تثبيت (recheck-2 §N7).
        $spaced = ErrorSignature::normalize(str_repeat('خطأ معروف ', 60));
        $solid = ErrorSignature::normalize(str_repeat('خ', 200));

        $this->assertSame(160, mb_strlen($solid));
        $this->assertLessThanOrEqual(160, mb_strlen($spaced));
        $this->assertSame($spaced, ErrorSignature::normalize($spaced));
        $this->assertSame(ErrorSignature::code($spaced), ErrorSignature::code(ErrorSignature::normalize($spaced)));
    }

    public function test_uuids_and_truncated_json_tails_do_not_split_a_signature(): void
    {
        $withUuid = ErrorSignature::normalize('فشل رفع الملف 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d في الخادم');
        $otherUuid = ErrorSignature::normalize('فشل رفع الملف 1111aaaa-bbbb-cccc-dddd-eeeeffff0000 في الخادم');

        $this->assertStringContainsString('<hash>', $withUuid);
        $this->assertSame($withUuid, $otherUuid);

        // رسالة حسمها LogTailer عند 4000 حرف يفقد قوسه الأخير: بلا القصّ البديل يدخل جسم
        // JSON الخام إلى التوقيع فتانشقّ الحادثة الواحدة إلى رمزَين.
        $truncated = ErrorSignature::normalize('⛔ فشل الرفع {"blob":"'.str_repeat('ك', 200));

        $this->assertStringNotContainsString('blob', $truncated);
        $this->assertSame(ErrorSignature::normalize('⛔ فشل الرفع'), $truncated);
    }

    public function test_a_short_crc32_still_yields_four_hex_digits(): void
    {
        // قيس: crc32('seed-2718108') = 1238 ← `dechex` يعيد «4d6» بثلاث خانات، فبلا توسيع
        // يسلم الرمز إلى الصفحة بكسر حدّها `E-[0-9A-F]{4}` الذي تُطبع به أرقام المتابعة.
        $this->assertSame('E-04D6', ErrorSignature::code('seed-2718108'));
        $this->assertMatchesRegularExpression('/^E-[0-9A-F]{4}$/', ErrorSignature::code('seed-2718108'));
    }

    public function test_paths_and_file_names_leave_no_volatile_fragment(): void
    {
        // قاعدة المسار وحدها تكفي للدليل، وقاعدة اسم-الملف وحدها تكفي للنسبي: كل واحدة
        // تثبت بحذفها وحدها. المسار المجرّد بلا ممتد لا تمسّه قاعدة الأسماء، والاسم النسبي
        // لا جذر له تعرفه قاعدة المسارات.
        $directory = ErrorSignature::normalize('لا يمكن الكتابة إلى /var/www/html/alhayahorphans/storage/app/tmp');
        $relative = ErrorSignature::normalize('app/SupportPortalDiagnosticsFoo.php(123): ->method()');

        $this->assertStringNotContainsString('alhayahorphans', $directory);
        $this->assertStringNotContainsString('supportportaldiagnosticsfoo', $relative);
        $this->assertStringContainsString('<path>', $relative);
    }

    public function test_dates_written_inside_a_message_do_not_split_a_signature(): void
    {
        // بادئة اللوغ تحمل التاريخ وتسقط معه، أما سطر cron فهو تاريخٌ في جسد النص: بلا
        // قاعدة التاريخ/الوقت تنفصل النسخة الاحتياطية الليلية برمز لكل ليلة.
        $nightOne = ErrorSignature::normalize('فشل cron nightly 2026-12-07 03:00:01 تعطلت المهمة');
        $nightTwo = ErrorSignature::normalize('فشل cron nightly 2026-12-08 04:11:59 تعطلت المهمة');

        $this->assertSame($nightOne, $nightTwo);
        $this->assertStringContainsString('<date>', $nightOne);
        $this->assertStringNotContainsString('2026-12-07', $nightOne);
        $this->assertStringNotContainsString('03:00:01', $nightOne);

        // تاريخٌ بلا وقت، وطابع `Ymd-His` داخل اسم أرشيف: هذان من فرع القاعدة الجزئية وحدها،
        // فبدونها يبقى `2026-12-07` خامًا أو ينطوي تحت `<n>` لا `<date>`.
        $dayOne = ErrorSignature::normalize('فشل النسخ 2026-12-07 قبل الفجر');
        $dayTwo = ErrorSignature::normalize('فشل النسخ 2026-12-08 قبل الفجر');
        $this->assertSame($dayOne, $dayTwo);
        $this->assertStringContainsString('<date>', $dayOne);

        $stamp = ErrorSignature::normalize('أرشيف 20261207-031001 اكتمل جزئيًا');
        $stampTwo = ErrorSignature::normalize('أرشيف 20261208-041159 اكتمل جزئيًا');
        $this->assertSame($stamp, $stampTwo);
        $this->assertStringContainsString('<date>', $stamp);
    }

    public function test_a_marker_with_or_without_variation_selector_shares_one_code(): void
    {
        // الترتيب في MARKERS إلزامي: لو سبق المفردُ نظيرَه بـ VS16 لتبقّى حرفٌ عائم
        // وانفصل الرمز بين سطر كتبه «⚠️» وسطر كتبه «⚠».
        $this->assertSame(
            ErrorSignature::normalize('⚠ تحذير بلا معنى'),
            ErrorSignature::normalize('⚠️ تحذير بلا معنى'),
        );
        $this->assertSame(
            ErrorSignature::normalize('ℹ معلومات إضافية'),
            ErrorSignature::normalize('ℹ️ معلومات إضافية'),
        );
        $this->assertStringNotContainsString("\u{FE0F}", ErrorSignature::normalize('⚠️ تحذير'));
    }

    public function test_collapsing_a_token_never_merges_two_different_messages(): void
    {
        // حدّ الإفراط: `<hash>` تُبتلع الرمز العشوائي وحده. لو امتدّ الجشع لالتهم النص كله
        // خرجت عائلتان مختلفتان برمز واحد، وهو أسوأ من تفتّت الحادثة.
        $upload = ErrorSignature::normalize('فشل الرفع uid=3f2a1b8c9d4e5f6a');
        $store = ErrorSignature::normalize('فشل التسجيل uid=3f2a1b8c9d4e5f6a');

        $this->assertStringContainsString('<hash>', $upload);
        $this->assertNotSame(ErrorSignature::code($upload), ErrorSignature::code($store));
    }

    public function test_unquoted_placeholders_survive_and_keep_two_reasons_apart(): void
    {
        // القصّ لا يسقط إلا ذيل فتحته بمفتاح مقتبس: `{step}` قوس دلالي لا سياق لوغه،
        // ولو ابتُلع لذاب «تعذر الاتصال» و«الترخيص منتهي» في حادثة واحدة أمام المدير.
        $timeout = ErrorSignature::normalize('فشل في المرحلة {step}: تعذر الاتصال بالخادم');
        $license = ErrorSignature::normalize('فشل في المرحلة {step}: الترخيص منتهي الصلاحية');

        $this->assertStringContainsString('{step}', $timeout);
        $this->assertNotSame(ErrorSignature::code($timeout), ErrorSignature::code($license));
    }

    public function test_a_message_that_is_only_context_leaves_an_empty_signature(): void
    {
        // حالة معلنة لا عطل خفي: رسالة لا تحمل نصًا دلالياً توقيعها فارغ (`E-0000`)،
        // والخدمة هي من تسمّي صفّها «بلا نص رسالة» بدل أن تترك الرمز يفسّر نفسه.
        $this->assertSame('', ErrorSignature::normalize('{"reference":"R-A61F9F","status":422}'));
        $this->assertSame('', ErrorSignature::normalize('⛔ {"reference":"R-A61F9F"}'));
    }

    public function test_iso_8601_timestamps_inside_a_message_collapse(): void
    {
        // `\b` لا ينطبق قبل `T` الحرفية: بلا قاعدة مخصّصة تنفصل الحادثة كل ثانية، وهو الداء
        // الذي أُضيفت قاعدة التاريخ لمنعه. الصيغتان (Z و+03:00) من Carbon وJWT.
        $one = ErrorSignature::normalize('انتهى الرمز في 2026-12-07T03:10:01Z');
        $two = ErrorSignature::normalize('انتهى الرمز في 2026-12-08T04:11:59Z');
        $offset = ErrorSignature::normalize('انتهى الرمز في 2026-12-07T03:10:01+03:00');

        $this->assertSame($one, $two);
        $this->assertSame($one, $offset);
        $this->assertStringContainsString('<date>', $one);
        $this->assertStringNotContainsString('03:10', $one);
    }

    public function test_a_bare_clock_time_in_a_message_still_collapses(): void
    {
        // قاعدة الوقت تُثبَت وحدها: التواريخ الكاملة صارت تبتلعها قاعدة ISO-8601، فبلا هذا
        // السطر يسقط تثبيت القاعدة دون أن يفشل أي اختبار آخر.
        $one = ErrorSignature::normalize('أُغلقت الجلسة 03:10:01 تمهيدًا');
        $two = ErrorSignature::normalize('أُغلقت الجلسة 04:11:59 تمهيدًا');

        $this->assertSame($one, $two);
        $this->assertStringContainsString('<time>', $one);
    }

    public function test_a_json_object_inside_a_message_keeps_the_text_after_it(): void
    {
        // الذيل المبتور يُقطع من فتحته، أما الجسم الكامل المتوسّط فيُزال في موضعه: لو مُدّ القصّ
        // لابتلع «حاول المستخدم لاحقًا» لذاب سببان مختلفان خلف نفس القوس (recheck-2 §N3).
        $retry = ErrorSignature::normalize('خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا');
        $expired = ErrorSignature::normalize('خطأ في الإرسال {"code":422} انتهت حصة المستفيد');

        $this->assertStringContainsString('حاول المستخدم', $retry);
        $this->assertStringNotContainsString('422', $retry);
        $this->assertNotSame(ErrorSignature::code($retry), ErrorSignature::code($expired));
    }

    public function test_a_stable_file_name_stays_while_an_upload_name_folds(): void
    {
        // ميزان الاسم: ما حمل رقمًا أو شرطة مسار متغيّر كاسم مرفق، وما كان اسم كلاس ثابتًا
        // دالّ — فصفحتان معطبتان حادثتان لا واحدة، ولو طويتا معًا أضلّ المدير سببه (recheck-2 §N4).
        $dashboard = ErrorSignature::normalize('تعذر عرض dashboard.blade.php');
        $payment = ErrorSignature::normalize('تعذر عرض payment.blade.php');
        $uploadOne = ErrorSignature::normalize('مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg');
        $uploadTwo = ErrorSignature::normalize('مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg');

        $this->assertStringContainsString('dashboard.blade.php', $dashboard);
        $this->assertNotSame(ErrorSignature::code($dashboard), ErrorSignature::code($payment));
        $this->assertStringContainsString('<path>', $uploadOne);
        $this->assertStringNotContainsString('400792495', $uploadOne);
        $this->assertSame(ErrorSignature::code($uploadOne), ErrorSignature::code($uploadTwo));
    }

    public function test_a_class_name_ending_in_one_digit_is_not_folded_into_another_class(): void
    {
        // عقد recheck-3 §N1: رقم واحد في آخر اسم كلاس ثابت (`…ControllerV4`) ميزانٌ لا ذيل
        // متغيّر. لو عادت قاعدة «يحمل رقمًا» الفضفاضة طُوي الاسم إلى `<path>` والتحمت حادثتان،
        // فيسقط هذا الاختبار بالاسم وحده (بقية المصفوفة لا تراعيه). التوكيد على الرمز لا النص.
        $sync = ErrorSignature::normalize('تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php');
        $device = ErrorSignature::normalize('تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php');
        $indexTwo = ErrorSignature::normalize('تعذر عرض index-2.blade.php');
        $indexThree = ErrorSignature::normalize('تعذر عرض index-3.blade.php');

        $this->assertNotSame(ErrorSignature::code($sync), ErrorSignature::code($device));
        $this->assertNotSame(ErrorSignature::code($indexTwo), ErrorSignature::code($indexThree));
    }

    public function test_the_path_rules_apply_before_file_names_are_weighed(): void
    {
        // الترتيب حرج: قاعدة المسار تُطوى أولًا فيبتلع فرعُ الجذر ما بعد الاسم، ولو سبقتْه
        // قاعدةُ الأسماء بقي `:12` خارج `<path>` وتغيّر الرمز بتبديل السطحين (recheck-2 §N5).
        $windows = ErrorSignature::normalize('💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل');

        $this->assertStringContainsString('<path>', $windows);
        $this->assertStringNotContainsString(':12', $windows);
        $this->assertStringNotContainsString('laragon', $windows);

        $linux = ErrorSignature::normalize('💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل');
        $this->assertStringContainsString('<path>', $linux);
        $this->assertStringNotContainsString('alhayahorphans', $linux);
    }

    public function test_a_url_host_is_not_folded_into_a_path(): void
    {
        // شرطةٌ واحدة بعد النقطتين تحمي المخطط من فرع الجذر: لو ابتُلع `http://` لصارت نقطتا
        // نهاية مختلفتان `htt<path>` واحدة، وهو اندماج كان قائمًا في الجولتين السابقتين.
        $one = ErrorSignature::normalize('timeout http://api1.example.com/v1');
        $two = ErrorSignature::normalize('refused http://api2.example.com/v1');

        $this->assertStringContainsString('http://api1.example.com/v1', $one);
        $this->assertNotSame(ErrorSignature::code($one), ErrorSignature::code($two));
    }

    public function test_normalization_is_idempotent_over_every_measured_shape(): void
    {
        // يُمرَّر التطبيع على مخرجه في صفحة التشخيص (الرمز يُحسب من النص المطبّع). لو كان أي
        // وسام مطبَّع يغيّر شكله عند التكرار، انفصل الرمز بين صف وآخر من نفس الحادثة.
        $shapes = [
            '⛔ رفض {"reference":"R-A61F9F","status":422} من /var/www/html/app/T.php',
            'فشل في 2026-12-07T03:10:01Z بعد 162.158.80.178 و E:\\laragon\\www\\x\\a.php:12',
            'مرفق 400792495_20261207-031001_ab12cd34.jpg فشل uid=3f2a1b8c9d4e5f6a',
            'فشل cron nightly 2026-12-07 03:00:01 و 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d',
            'SQLSTATE[42S22]: Column not found: 1054 (Connection: mysql, SQL: select * from data)',
            str_repeat('خطأ معروف ', 60),
        ];

        foreach ($shapes as $shape) {
            $once = ErrorSignature::normalize($shape);
            $this->assertSame($once, ErrorSignature::normalize($once), 'not idempotent: '.mb_substr($shape, 0, 30));
            $this->assertSame(ErrorSignature::code($once), ErrorSignature::code(ErrorSignature::normalize($once)));
        }
    }
    public function test_collapsing_leaves_no_adjacent_placeholders_or_double_spaces(): void
    {
        // القياس: `/var/…/Jobs/Sync2Drive.php` يعطي <path> واحدة (قاعدة الأسماء تبتلع الوسام
        // السابق معها)، فالفرع الموصول بلا فراغ في قاعدة الدمج لم يولّده نصّ حي — المثبَّت هنا
        // هو فرع الفراغ: زوج IP يعطي <ip> <ip>، وإزالة JSON في الموضع تصنع مسافتين.
        $job = ErrorSignature::normalize('فشل في /var/www/html/alhayahorphans/app/Jobs/Sync2Drive.php');
        $other = ErrorSignature::normalize('فشل في /home/deploy/releases/app/Jobs/Sync2Drive.php');
        $spaced = ErrorSignature::normalize('خطأ في الإرسال {"code":422} حاول المستخدم');

        $this->assertStringNotContainsString('<path><path>', $job);
        $this->assertStringNotContainsString('<path> <path>', $job);
        $this->assertStringContainsString('<path>', $job);
        $this->assertSame(ErrorSignature::code($job), ErrorSignature::code($other));
        $ips = ErrorSignature::normalize('رُفض من 162.158.80.178 162.158.80.179 ثلاث مرات');
        $this->assertStringContainsString('<ip>', $ips);
        $this->assertStringNotContainsString('<ip> <ip>', $ips);
        $this->assertStringNotContainsString('  ', $spaced);
    }

    /** عيّنات حرفية من لوغ الإنتاج بتاريخ 2026-12-06/07. */
    public static function prodSamples(): array
    {
        return [
            ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'portal', 'يمنع المستخدم', 'refusal'],
            ['💥 عطل أثناء التسجيل العام {"reference":"R-11AABB"}', 'portal', 'حرج', 'crash'],
            ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال', 'attachment_skipped'],
            ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج', 'attachments_lost'],
            ['⚠️ مرفقات مكرّرة لم تُضف {"file_id_number":"030447","skipped_count":3,"reasons":{"duplicate_in_db":3}}', 'portal', 'ضجيج', 'attachment_dedupe'],
            ['UPDATE_SPONSORSHIP_UNMAPPED_FIELDS {"sponsorship_id":6779,"unmapped_count":26}', 'portal', 'ضجيج', 'unmapped_portal_only'],
            ['client:image-processing-error {"message":"تم إلغاء القص","file_name":"48704.jpg"}', 'browser', 'ضجيج', 'crop_cancel_as_image_error'],
            ['MISSING_REQUIRED_ATTACHMENTS', 'portal', 'يمنع المستخدم', 'missing_docs'],
            ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج', 'cropper_cancel'],
            ['client:cropper-callback-error', 'browser', 'يمنع المستخدم', 'cropper_failed'],
            ['client:image-processing-timeout', 'browser', 'يمنع المستخدم', 'image_timeout'],
            ['client:upload-chunk', 'browser', 'يمنع المستخدم', 'upload_chunk'],
            ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج', 'update_chunk'],
            ['NO APPROVED BANK ACCOUNT FOUND', 'portal', 'تنبيه أعمال', 'no_bank'],
            ['AUTO_LOGIN_FAILED', 'portal', 'يمنع المستخدم', 'auto_login'],
            ['RCLONE_UPLOAD_FAILED', 'workers', 'حرج', 'drive_upload'],
            ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج', 'deprecated'],
            ['⚠️ تعذر إكمال رفع الملف — انقطع الاتصال', 'portal', 'حرج', 'update_chunk_alt'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prodSamples')]
    public function test_real_prod_lines_map_to_catalog(string $message, string $source, string $severity, string $needle): void
    {
        $described = ErrorCatalog::describe($message, 'WARNING', $source);

        $this->assertTrue($described['known'], $needle.' غير مصنّف');
        $this->assertSame($severity, $described['severity'], $needle);
        $this->assertNotSame('', $described['title'], $needle);
        $this->assertNotSame('', $described['action'], $needle);
    }

    public function test_uncatalogued_error_still_surfaces_with_own_code(): void
    {
        $described = ErrorCatalog::describe('توقيع لم نره قط 42', 'ERROR', 'portal');

        $this->assertFalse($described['known']);
        $this->assertSame('حرج', $described['severity'], 'مستوى ERROR يجب أن يبقى ظاهرًا');
        $this->assertSame('portal', $described['family']);
        // اللوغ الخام لم يعد عنوانًا: الصفحة تقرأها موظفة لا تعرف الإنجليزية،
        // والنص يبقى reachable عبر detail/raw وزر النسخ.
        $this->assertStringNotContainsString('توقيع لم نره قط', $described['title']);
        $this->assertContains($described['who'], ErrorCatalog::ACTORS);
        $this->assertNotSame('', $described['now']);
    }

    public function test_catalog_plain_copy_has_no_programmer_jargon(): void
    {
        foreach (ErrorCatalog::entries() as $entry) {
            $this->assertContains($entry['who'], ErrorCatalog::ACTORS, $entry['title']);
            foreach (['title', 'who', 'now', 'cause', 'action'] as $key) {
                $this->assertNotSame('', trim($entry[$key]), $key.' فارغ في: '.$entry['title']);
            }
            // الطبقة المبسّطة عربية فقط؛ المصطلح اللاتيني يعني تعليمات مبرمج.
            $this->assertSame(0, preg_match('/[A-Za-z]/u', $entry['title']), 'لاتيني في العنوان: '.$entry['title']);
            $this->assertSame(0, preg_match('/[A-Za-z]/u', $entry['now']), 'لاتيني في الخطوة: '.$entry['now']);
        }
    }

    public function test_no_catalog_pattern_is_ill_formed_or_matches_everything(): void
    {
        foreach (ErrorCatalog::entries() as $row) {
            $pattern = $row['pattern'];
            $warning = null;
            set_error_handler(static function (int $no, string $msg) use (&$warning): bool {
                $warning = $msg;

                return true;
            });
            $empty = @preg_match($pattern, '');
            $random = @preg_match($pattern, 'توقيع لم نره قط 42');
            restore_error_handler();

            $this->assertNull($warning, 'تحذير أثناء تصريف النمط: '.$pattern);
            $this->assertSame(0, $empty, 'نمط بفرع بديل فارغ يطابق كل شيء: '.$pattern);
            $this->assertSame(0, $random, 'نمط يبتلع سطرًا عشوائيًا: '.$pattern);
        }
    }

    public function test_a_raw_error_line_is_not_hijacked_by_a_level_pattern(): void
    {
        $raw = '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف';
        $described = ErrorCatalog::describe($raw, 'ERROR', 'server');

        $this->assertFalse($described['known'], 'قاعدة مستوى ابتلعت سطرًا غير مصنّف');
        $this->assertSame('حرج', $described['severity']);
        $this->assertSame('server', $described['family']);
        $this->assertSame('غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.', $described['cause']);
    }
    public function test_identity_ladder_prefers_log_identity_then_user_then_sponsorship_then_file(): void
    {
        $this->createIdentitySchema();
        DB::table('users')->insert(['id' => 5792, 'name' => 'مستخدم البوابة', 'email' => '470545310']);
        DB::table('sponsorships')->insert(['id' => 771, 'identity_number' => '445952609', 'orphan_name' => 'خالد محمد']);
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '445881477',
            'data_first_name' => 'سارة', 'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمود', 'data_family_name' => 'العلي',
        ]);
        $resolver = new IdentityResolver;
        $resolver->collect([
            ['context' => ['identity_raw' => '470107871']],
            ['context' => ['userId' => 5792]],
            ['context' => ['sponsorship_id' => 771]],
            ['context' => ['file_id_number' => '004048']],
        ]);
        $resolver->load();

        $this->assertSame('log', $resolver->resolve(['identity_raw' => '470107871'])['source']);
        $this->assertSame('470107871', $resolver->resolve(['identity_raw' => '470107871'])['identity']);
        $this->assertSame('470545310', $resolver->resolve(['userId' => 5792])['identity']);
        $this->assertSame('user_id', $resolver->resolve(['userId' => 5792])['source']);
        $this->assertSame('445952609', $resolver->resolve(['sponsorship_id' => 771])['identity']);
        $this->assertSame('خالد محمد', $resolver->resolve(['sponsorship_id' => 771])['name']);
        $this->assertSame('سارة أحمد محمود العلي', $resolver->resolve(['file_id_number' => '004048'])['name']);
        $this->assertSame('445881477', $resolver->resolve(['file_id_number' => '004048'])['identity']);
        $this->assertSame('file_id', $resolver->resolve(['file_id_number' => '004048'])['source']);
    }

    public function test_masked_values_never_leak_and_unknown_is_explicit(): void
    {
        $this->createIdentitySchema();
        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['person_identity_masked' => '*****y_0', 'identity_number' => '******921']]]);
        $resolver->load();
        $resolved = $resolver->resolve(['person_identity_masked' => '*****y_0', 'identity_number' => '******921']);

        $this->assertSame('unknown', $resolved['source']);
        $this->assertNull($resolved['identity']);
        $this->assertStringNotContainsString('*', (string) $resolved['name']);
    }

    public function test_missing_tables_degrade_to_unknown_instead_of_throwing(): void
    {
        // لا جداول إطلاقًا: انحراف مخطط الإنتاج يجب ألا يكسر الصفحة.
        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['userId' => 1, 'sponsorship_id' => 2, 'file_id_number' => '9']]]);
        $resolver->load();

        $this->assertSame('unknown', $resolver->resolve(['userId' => 1])['source']);
    }

    public function test_identity_only_portal_line_resolves_name_from_data(): void
    {
        // ⛔/💥 يحملان هوية صحيحة ورقم ملف كتبه المستخدم خطأً: الاسم يجب أن
        // يأتي من الهوية، وإلا بقي عمود الاسم «—» لأغلب سطور البوابة.
        $this->createIdentitySchema();
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '470545310',
            'data_first_name' => 'سارة', 'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمود', 'data_family_name' => 'العلي',
        ]);
        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['identity_raw' => '470545310', 'file_id_number_raw' => '000123']]]);
        $resolver->load();

        $resolved = $resolver->resolve(['identity_raw' => '470545310', 'file_id_number_raw' => '000123']);

        $this->assertSame('سارة أحمد محمود العلي', $resolved['name']);
        $this->assertSame('470545310', $resolved['identity']);
        $this->assertNotNull($resolved['data_id']);
    }

    private function createIdentitySchema(): void
    {
        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            // الإنتاج: users.password + users.role (enum admin|user) — بدونهما يفشل
            // User::create ويردّ RoleMiddleware إعادة توجيه بدل 403.
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            // Eloquent يكتب created_at/updated_at عند User::create.
            $table->timestamps();
        });
        Schema::create('sponsorships', function ($table) {
            $table->increments('id');
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
        });
        Schema::create('data', function ($table) {
            $table->increments('id');
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
        });
    }
    public function test_rejection_line_logs_raw_identity_while_user_message_stays_masked(): void
    {
        $sink = $this->isolatedStorage.'/logs/diag-sink.log';
        config([
            'logging.default' => 'diagsink',
            'logging.channels.diagsink' => ['driver' => 'single', 'path' => $sink, 'level' => 'debug'],
        ]);
        app('log')->forgetChannel('diagsink');

        $request = Request::create('/user/general-registration', 'POST', [
            'file_id_number' => '004048',
            'data_id_number' => '470545310',
            'family_members' => [['person_id' => '445952609']],
        ]);
        $controller = new \App\Http\Controllers\Users\GeneralRegistrationController;
        $method = new \ReflectionMethod($controller, 'rejectRegistration');
        $method->setAccessible(true);
        $response = $method->invoke(
            $controller,
            $request,
            'لم يتم حفظ الطلب: يرجى تصحيح الحقول التالية (2).',
            [],
            422,
            'Unknown column data_id_number for 470545310'
        );

        $logged = (string) file_get_contents($sink);
        $this->assertStringContainsString('"identity_raw":"470545310"', $logged);
        $this->assertStringContainsString('"file_id_number_raw":"004048"', $logged);
        $this->assertStringContainsString('[رقم محجوب]', $logged, 'reason/technical يبقيان محجوبين');
        $this->assertStringNotContainsString('470545310', (string) $response->getContent());
    }

    public function test_nested_identity_is_used_when_top_level_is_absent(): void
    {
        $controller = new \App\Http\Controllers\Users\GeneralRegistrationController;
        $method = new \ReflectionMethod($controller, 'rawIdentityFor');
        $method->setAccessible(true);

        $request = Request::create('/', 'POST', ['family_members' => [['person_id' => ''], ['person_id' => '445881477']]]);
        $this->assertSame('445881477', $method->invoke($controller, $request));

        $empty = Request::create('/', 'POST', []);
        $this->assertNull($method->invoke($controller, $empty));
    }
    /**
     * عيّنة لكل صفّ: يجب أن يفوز بها صفّها، لا صفّ أسبق يبتلعها.
     * هذه هي الشبكة التي لا يراها حارس «لا يطابق كل شيء».
     */
    public static function catalogRowSamples(): array
    {
        return [
            [1, '[2026-12-07 03:00:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A1B2C3","status":422}'],
            [2, '[2026-12-07 03:00:02] production.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-D4E5F6"}'],
            [3, '⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings'],
            [4, '⚠️ مرفقات لم تُحفظ في الطلب {"skipped_count":2,"reasons":{"storage_failed":2}}'],
            [5, '⚠️ مرفقات مكرّرة لم تُضف {"skipped_count":3,"reasons":{"duplicate_in_db":3}}'],
            [6, '[2026-12-07 03:05:01] production.ERROR: MISSING_REQUIRED_ATTACHMENTS {"missing":["id_card"]}'],
            [7, 'client:upload-chunk {"message":"تعذر تجهيز مجلد الرفع","chunk":"1/9"}'],
            [8, 'أجزاء ناقصة، أعد المحاولة'],
            [9, 'تعذر إكمال الرفع المجزأ'],
            [10, 'UPDATE_ATTACHMENT_CHUNK_FAILED {"chunk":3}'],
            [11, '[2026-12-07 03:24:00] production.ERROR: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED {"sponsor_id":3,"fields_count":0}'],
            [12, '[2026-12-07 03:24:01] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}'],
            [13, '[2026-12-07 03:25:01] production.ERROR: UPDATE_SPONSORSHIP_ERROR {"reference":"R-7A1B2C","file_no":"004048"}'],
            [14, 'production.INFO: UPDATE_SPONSORSHIP_UNMAPPED_FIELDS {"sponsorship_id":6779,"unmapped_count":26}'],
            [15, '[2026-12-07 03:26:01] production.ERROR: PDF_GENERATION_ERROR {"reference":"R-9C3D4E","sponsorship_id":771}'],
            [16, '[2026-12-07 03:10:01] production.WARNING: NO APPROVED BANK ACCOUNT FOUND {"sponsorship_id":771}'],
            [17, '[2026-12-07 03:11:01] production.WARNING: AUTO_LOGIN_FAILED {"user_id":251}'],
            [18, '[2026-12-07 04:00:01] production.ERROR: SPONSORSHIP NOT FOUND {"identity":"470107871"}'],
            [19, 'client:cropper-callback-error {"reason":"__cancel__"}'],
            [20, 'client:cropper-callback-error {"reason":"timeout"}'],
            [21, 'client:image-processing-error {"message":"تم إلغاء القص","file_name":"48704_20261206-102952_ab12cd34.jpg"}'],
            [22, 'client:image-processing-timeout {"message":"Image processing timed out after 2 minutes"}'],
            [23, 'client:upload-chunk {"message":"فشل جزء من رفع مجزأ","status":409}'],
            [24, 'client:window_error {"message":"Cannot read x"}'],
            [25, '[2026-12-07 03:19:11] production.ERROR: RCLONE_EXECUTION_ERROR {"stderr":"token expired"}'],
            [26, '[2026-12-07 03:20:01] production.ERROR: RCLONE_TIMEOUT {"file":"id.jpg","secs":300}'],
            [27, '[2026-12-07 03:21:01] production.ERROR: Illuminate\Queue\MaxAttemptsExceededException: App\Jobs\Sync2Drive has been attempted too many times.'],
            [28, '[2026-12-07 03:22:01] production.WARNING: TEMP_UPLOAD_SWEEP_FAILED {"exception":"UnexpectedValueException"}'],
            [29, '[07-Dec-2026 03:22:40] PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image(): Implicitly marking parameter as nullable is deprecated'],
            [30, 'PHP Warning:  fopen(/var/www/html/alhayahorphans/storage/logs/x.log): Failed to open stream: Permission denied'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('catalogRowSamples')]
    public function test_every_catalog_row_wins_on_its_own_sample(int $want, string $line): void
    {
        $rows = ErrorCatalog::entries();
        $this->assertArrayHasKey($want - 1, $rows, 'رقم صفّ خارج الكتالوج: '.$want);
        $described = ErrorCatalog::describe($line, 'ERROR', 'portal');

        $this->assertTrue($described['known'], 'السطر لم يُصنَّف: '.$line);
        $this->assertSame($rows[$want - 1]['title'], $described['title'], 'صفّ أسبق ابتلع العيّنة: '.$line);
    }

    public function test_the_benign_no_fields_branch_is_not_reported_as_blocking(): void
    {
        $line = '[2026-12-07 03:24:01] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}';
        $described = ErrorCatalog::describe($line, 'WARNING', 'portal');

        $this->assertTrue($described['known']);
        $this->assertSame('ضجيج', $described['severity']);
    }

    public function test_a_pattern_without_an_emitter_cannot_win(): void
    {
        $line = '[2026-12-07 03:21:01] production.ERROR: QUEUE JOB FAILED {"job":"App\Jobs\Sync2Drive","attempts":3}';
        $described = ErrorCatalog::describe($line, 'ERROR', 'workers');

        $this->assertFalse($described['known'], 'نمط بلا مُصدِر ما زال يفوز');
    }

    public function test_catalog_vocabulary_is_closed_and_titles_are_unique(): void
    {
        $rows = ErrorCatalog::entries();
        $this->assertCount(30, $rows);

        $titles = [];
        foreach ($rows as $row) {
            $this->assertContains($row['family'], ['portal', 'browser', 'workers', 'server']);
            $this->assertContains($row['severity'], ErrorCatalog::SEVERITIES);
            $titles[] = $row['title'];
        }

        $this->assertSame(count($titles), count(array_unique($titles)), 'عنوانان متطابقان يدمجان حادثتين');
    }

    public function test_describe_normalizes_the_level_case(): void
    {
        $line = 'توقيع لم نره قط 42';

        $this->assertSame('حرج', ErrorCatalog::describe($line, 'error', 'server')['severity']);
        $this->assertSame('حرج', ErrorCatalog::describe($line, 'critical', 'server')['severity']);
        $this->assertSame('تنبيه أعمال', ErrorCatalog::describe($line, 'warning', 'server')['severity']);
    }

    public function test_vendor_deprecated_lines_are_noise_and_hidden_by_default(): void
    {
        $this->writeLog('laravel.log', $this->noiseAndRealLines());
        $this->writeLog('nginx/access.log', $this->nginxLines());

        $service = $this->service();
        $rows = $service->report($this->filters())['rows'];

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertNotSame('ضجيج', $row['severity']);
        }

        $withNoise = $service->report($this->filters(['noise' => true]))['rows'];
        $found = array_values(array_filter($withNoise, static function ($row) {
            return $row['severity'] === 'ضجيج';
        }));
        $this->assertNotEmpty($found);
    }

    public function test_nginx_status_filter_keeps_only_errors_on_portal_and_mobile_routes(): void
    {
        $this->writeLog('nginx/access.log', $this->nginxLines());
        $rows = $this->service()->report($this->filters(['source' => 'server']))['rows'];

        $paths = array_map(static function ($row) {
            return $row['page'];
        }, $rows);

        $this->assertContains('/user/general-registration', $paths);
        $this->assertContains('/api/mobile/v4/records', $paths);
        $this->assertNotContains('/', $paths);
    }

    public function test_broken_cache_store_falls_back_to_live_parse(): void
    {
        $this->writeLog('laravel.log', $this->noiseAndRealLines());
        config(['cache.default' => 'broken']);
        app('log')->forgetChannel(null);

        $service = $this->service();
        $this->assertNotEmpty($service->report($this->filters())['rows']);
        $this->assertNotEmpty($service->report($this->filters())['rows'], 'الكاش المكسور يجب ألا يفرّغ النتيجة');
    }

    public function test_client_stage_cancel_is_grouped_as_noise_and_timeouts_are_not(): void
    {
        $this->writeLog('client_errors-2026-12-07.log', implode("\n", [
            '[2026-12-07 08:49:45] production.WARNING: client:cropper-callback-error {"message":"__cancel__","file_id_number":null,"userId":null,"ip":"162.158.80.179","page":"https://reem.org.ps/"}',
            '[2026-12-07 08:52:45] production.WARNING: client:image-processing-error {"message":"خطأ في تحميل الصورة","file_id_number":"004048","userId":5792,"ip":"162.158.80.179","page":"https://alhayahorphans.org/user/general-registration"}',
        ]))."\n";

        $rows = $this->service()->report($this->filters(['source' => 'browser', 'noise' => true]))['rows'];
        $byTitle = array_column($rows, 'detail');

        $this->assertNotEmpty(array_filter($byTitle, static function ($detail) {
            return strpos($detail, 'خطأ في تحميل الصورة') !== false;
        }));

        // الصفوف مرتّبة الأحدث أولًا، فالإلغاء (08:49:45) ليس الصفّ الأول؛ نربط كل
        // صفّ بمصدره بدل الاعتماد على الترتيب حتى لا يختلط منتجان على نفس الشاشة.
        $cancel = array_values(array_filter($rows, static function ($row) {
            return strpos($row['raw'], 'cropper-callback-error') !== false;
        }));
        $image = array_values(array_filter($rows, static function ($row) {
            return strpos($row['raw'], 'image-processing-error') !== false;
        }));

        $this->assertCount(1, $cancel);
        $this->assertSame('ضجيج', $cancel[0]['severity'], 'الإلغاء المقصود ضجيج لا عطل');
        $this->assertSame('reem.org.ps', $cancel[0]['host']);
        $this->assertCount(1, $image);
        $this->assertNotSame('ضجيج', $image[0]['severity'], 'عطل معالجة الصورة ليس ضجيجًا');
        $this->assertSame('alhayahorphans.org', $image[0]['host']);
    }

    /** نافذة الشاشة (24 ساعة افتراضيًا) يجب أن تُخرج الأقدم فعلًا. */
    public function test_time_window_excludes_lines_outside_range(): void
    {
        $old = date('Y-m-d H:i:s', time() - 172_800);
        $recent = date('Y-m-d H:i:s', time() - 600);
        $this->writeLog('laravel.log', implode("\n", [
            '['.$old.'] production.WARNING: 💥 عطل أثناء التسجيل العام {"reference":"R-OLD","exception":"Illuminate\\\\View\\\\ViewException"}',
            '['.$recent.'] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-NEW","status":422}',
            '',
        ]));

        $rows = $this->service()->report($this->filters(['from' => time() - 3_600]))['rows'];
        $references = array_map(static function ($row) {
            return $row['incident'];
        }, $rows);

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('R-NEW', $references[0]);
    }

    private function service(): \App\Services\PortalDiagnosticsService
    {
        return new \App\Services\PortalDiagnosticsService(
            new LogTailer(6_291_456, $this->isolatedStorage.'/logs/nginx')
        );
    }

    /**
     * النافذة هنا أوسع من افتراضي الشاشة (24 ساعة) لأن السطور الثابتة في
     * الملفات تحمل تواريخ مكتوبة باليد؛ نافذة الواجهة نفسها يُختبر فيها
     * الاستبعاد في test_time_window_excludes_lines_outside_range.
     */
    private function filters(array $overrides = []): array
    {
        return $overrides + [
            'from' => time() - 2_592_000, 'to' => time() + 86_400, 'source' => 'all',
            'severity' => 'all', 'unknown_only' => false, 'q' => '', 'noise' => false,
        ];
    }

    private function noiseAndRealLines(): string
    {
        return implode("\n", [
            '[2026-12-07 09:21:24] production.ERROR: PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image(): Implicitly marking parameter as nullable in /var/www/html/alhayahorphans/vendor/yajra/laravel-datatables-html/src/Html/HtmlBuilder.php on line 137',
            '[2026-12-07 09:30:02] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422,"identity_raw":"470545310","file_id_number_raw":"004048"}',
            '',
        ]);
    }

    private function nginxLines(): string
    {
        return implode("\n", [
            '162.158.80.178 - - [07/Dec/2026:05:41:54 +0000] "GET /user/general-registration HTTP/1.1" 500 78114 "-" "Mozilla/5.0 (iPhone)"',
            '162.158.80.172 - - [07/Dec/2026:05:42:54 +0000] "POST /api/mobile/v4/records HTTP/1.1" 401 90 "-" "okhttp/4.9"',
            '162.158.80.173 - - [07/Dec/2026:05:43:54 +0000] "GET / HTTP/1.1" 200 5000 "-" "Mozilla/5.0"',
            '',
        ]);
    }

    public function test_groups_identical_signatures_with_count_and_latest_time(): void
    {
        $this->writeLog('laravel.log', implode("\n", [
            '[2026-12-07 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-111111","status":422,"identity_raw":"470107871"}',
            '[2026-12-07 05:45:09] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-222222","status":422,"identity_raw":"470107872"}',
            '[2026-12-07 04:20:00] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-333333","status":422,"identity_raw":"470107873"}',
            '',
        ]));

        $rows = $this->service()->report($this->filters())['rows'];
        $refusals = array_values(array_filter($rows, static function ($row) {
            return strpos($row['raw'], 'رفض التسجيل العام') !== false;
        }));

        $this->assertCount(1, $refusals, 'ثلاثة سطور بنفس التوقيع = صف واحد');
        $this->assertSame(3, $refusals[0]['count']);
        $this->assertSame('2026-12-07 05:45:09', $refusals[0]['when']);
        $this->assertStringContainsString('R-222222', $refusals[0]['incident']);
        $this->assertStringContainsString('R-111111', $refusals[0]['incident']);
    }

    public function test_unknown_identity_only_filter_hides_rows_with_identity(): void
    {
        $this->writeLog('laravel.log', implode("\n", [
            '[2026-12-07 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-KNOWN","status":422,"identity_raw":"470107871"}',
            '[2026-12-07 03:11:01] production.WARNING: 💥 عطل أثناء التسجيل العام {"reference":"R-VOID","exception":"Illuminate\\\\View\\\\ViewException"}',
            '',
        ]));

        $rows = $this->service()->report($this->filters(['unknown_only' => true]))['rows'];

        $this->assertCount(1, $rows, 'سطر ⛔ له هوية في اللوغ فلا يبقى مع فلتر بلا هوية');
        $this->assertSame('', $rows[0]['identity']);
        $this->assertSame('unknown', $rows[0]['identity_source']);
    }

    public function test_row_limit_marks_truncated(): void
    {
        $lines = [];
        for ($i = 0; $i < 520; $i++) {
            $lines[] = '[2026-12-07 03:10:01] production.WARNING: ⛔ رفض التسجيل العام '.base_convert((string) $i, 10, 26).' {"reference":"R-'.$i.'"}';
        }
        $this->writeLog('laravel.log', implode("\n", $lines)."\n");

        $report = $this->service()->report($this->filters());

        $this->assertTrue($report['truncated']);
        $this->assertLessThanOrEqual(\App\Services\PortalDiagnosticsService::ROW_LIMIT, count($report['rows']));
    }

    public function test_failed_jobs_appear_in_workers_family(): void
    {
        Schema::create('failed_jobs', function ($table) {
            $table->increments('id');
            $table->string('queue')->nullable();
            $table->string('failed_at')->nullable();
            $table->text('exception')->nullable();
        });
        DB::table('failed_jobs')->insert([
            'queue' => 'drive-upload',
            'failed_at' => date('Y-m-d H:i:s', time() - 600),
            'exception' => "RuntimeException: rclone copy failed: Failed to create client root\n#0 /var/www/html/alhayahorphans/app/Support/Drive.php(88)",
        ]);

        $rows = $this->service()->report($this->filters(['source' => 'workers']))['rows'];
        $failed = array_values(array_filter($rows, static function ($row) {
            return strpos($row['title'], 'مهمة فاشلة') !== false;
        }));

        $this->assertNotEmpty($failed, 'failed_jobs يجب أن يظهر في تبويب العمال');
        $this->assertSame('workers', $failed[0]['family']);
        $this->assertStringContainsString('drive-upload', $failed[0]['title']);
    }

    public function test_nginx_rows_cover_the_real_registration_post_and_drop_the_invented_path(): void
    {
        $this->writeLog('nginx/access.log', implode("\n", [
            '162.158.80.178 - - [07/Dec/2026:05:41:54 +0000] "POST /users/generalRegistration/store HTTP/1.1" 500 78114 "-" "Mozilla/5.0"',
            '162.158.80.172 - - [07/Dec/2026:05:42:54 +0000] "GET /user/show-general-regisration HTTP/1.1" 500 90 "-" "okhttp/4.9"',
            '162.158.80.173 - - [07/Dec/2026:05:43:54 +0000] "GET / HTTP/1.1" 500 5000 "-" "Mozilla/5.0"',
            '',
        ]));

        $pages = array_column($this->service()->report($this->filters(['source' => 'server']))['rows'], 'page');

        $this->assertContains('/users/generalRegistration/store', $pages, 'مسار الحفظ الحقيقي هو الذي يُلقي سطري ⛔ و💥');
        $this->assertNotContains('/user/show-general-regisration', $pages, 'مسار مختلق لا وجود له في routes/web.php');
        $this->assertContains('/', $pages, 'صفحة التسجيل العامة نفسها تُقدَّم من /');
    }

    public function test_each_source_group_keeps_its_newest_files_even_when_another_group_is_newer(): void
    {
        // عائلة العمال على الإنتاج: 3 ملفات face_check يومية + worker.log + worker-documents.log
        // + worker-faces.log. سقف الثلاثة للعائلة كلها كان يُسقط face_check كاملة.
        // العلامات حروف لا أرقام: التوقيع يطوي الأرقام فتتدمج السطور المتقاربة زمنيًا.
        $marks = ['2026-12-04' => 'OLDEST', '2026-12-05' => 'THIRD', '2026-12-06' => 'SECOND', '2026-12-07' => 'NEWEST'];
        $i = 0;
        foreach ($marks as $day => $mark) {
            $path = $this->writeLog('face_check-'.$day.'.log', '['.$day.' 03:10:01] production.ERROR: FACE_MARK_'.$mark.' {"reference":"R-'.$i.'"}'."\n");
            touch($path, time() - (40 - $i) * 3600);
            $i++;
        }
        foreach (['worker', 'worker-documents', 'worker-faces'] as $i => $name) {
            $path = $this->writeLog($name.'.log', '[2026-12-07 03:10:01] production.ERROR: WORKER_MARK_'.$name.' {}'."\n");
            touch($path, time() - (3 - $i) * 3600);
        }

        $raws = implode("\n", array_column($this->service()->report($this->filters(['source' => 'workers']))['rows'], 'raw'));

        $this->assertStringContainsString('FACE_MARK_NEWEST', $raws);
        $this->assertStringContainsString('FACE_MARK_SECOND', $raws);
        $this->assertStringContainsString('FACE_MARK_THIRD', $raws);
        $this->assertStringNotContainsString('FACE_MARK_OLDEST', $raws, 'الأقدم في مجموعته يُسقطه السقف');
        $this->assertStringContainsString('WORKER_MARK_worker-documents', $raws, 'سقف المصدر لا يُسقط ملفات worker');
    }

    public function test_a_file_number_links_the_record_even_when_one_side_drops_leading_zeros(): void
    {
        $this->createIdentitySchema();
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '445881477',
            'data_first_name' => 'سارة', 'data_family_name' => 'العلي',
        ]);

        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['file_id_number' => '4048']]]);
        $resolver->load();
        $resolved = $resolver->resolve(['file_id_number' => '4048']);

        $this->assertSame('سارة العلي', $resolved['name'], 'الرقم بلا أصفار يجب أن يجد السجل المخزّن بست خانات');
        $this->assertSame('445881477', $resolved['identity']);
        $this->assertSame('file_id', $resolved['source']);
    }

    public function test_a_leading_zero_identity_matches_a_numeric_column(): void
    {
        // الإنتاج: data.data_id_number = bigint(20) بينما اللوغ يحمل نصًا بتسعة أرقام.
        Schema::create('data', function ($table) {
            $table->increments('id');
            $table->string('file_id_number')->nullable();
            $table->bigInteger('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
        });
        Schema::create('sponsorships', function ($table) {
            $table->increments('id');
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
        });
        DB::table('data')->insert(['file_id_number' => '004048', 'data_id_number' => 12345678, 'data_first_name' => 'سارة']);
        DB::table('sponsorships')->insert(['id' => 5, 'identity_number' => '012345678', 'orphan_name' => null]);

        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['sponsorship_id' => 5]]]);
        $resolver->load();
        $resolved = $resolver->resolve(['sponsorship_id' => 5]);

        $this->assertSame('012345678', $resolved['identity']);
        $this->assertSame('سارة', $resolved['name'], 'هوية الكفالة تقود إلى سجل data حتى لو خزّنته القاعدة عددًا');
        $this->assertNotNull($resolved['data_id']);
    }

    /** جداول Spatie كما في migration 2025_05_01_034534 — الصنف بلا RefreshDatabase. */
    private function createPermissionSchema(): void
    {
        Schema::create('permissions', function ($table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('roles', function ($table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function ($table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function ($table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function ($table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
    }

    public function test_renaming_an_upload_message_keeps_its_catalog_row(): void
    {
        // صفوف الرفع تلتقط نص الرسالة الذي يعيده المتصفح في client:upload-chunk.
        // لو تغيّر النص في PortalUploadMessages دون النمط، تسقط الحادثة إلى الصف العام.
        $pairs = [
            PortalUploadMessages::TEMP_DIR_FAILED => 'الموقع لم يستطع تجهيز مكان يستقبل فيه الملفات المرفوعة',
            PortalUploadMessages::MISSING_PARTS => 'انقطعت أجزاء من الملف أثناء الرفع، والموقع أعاد المحاولة تلقائيًا',
            PortalUploadMessages::UPDATE_FINAL_FAILED => 'فشل رفع مرفق من صفحة تحديث البيانات',
        ];

        foreach ($pairs as $message => $title) {
            $line = 'client:upload-chunk {"message":"' . $message . '","chunk":"2/7"}';
            $described = ErrorCatalog::describe($line, 'ERROR', 'browser');

            $this->assertTrue($described['known'], 'الرسالة صارت غير مصنّفة: ' . $message);
            $this->assertSame($title, $described['title'], 'الرسالة ذهبت لصفّ آخر: ' . $message);
            $this->assertSame(0, preg_match('/[A-Za-z]/u', $message), 'رسالة للمستخدم فيها لاتيني: ' . $message);
        }
    }

    public function test_page_requires_permission(): void
    {
        $this->createIdentitySchema();
        $this->createPermissionSchema();

        // دوره admin كي يعبر rolebreeze:admin، وبلا صلاحية البوابة فيرفضها Spatie بـ403.
        $user = \App\Models\User::create([
            'name' => 'محايد', 'email' => 'plain@test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);

        $this->actingAs($user)->get(route('admin.portal-diagnostics.index'))->assertForbidden();
    }

    public function test_page_shows_name_and_identity_for_a_logged_error(): void
    {
        $this->createIdentitySchema();
        $this->createPermissionSchema();
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '470545310',
            'data_first_name' => 'سارة', 'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمود', 'data_family_name' => 'العلي',
        ]);
        $this->writeLog('laravel.log', $this->noiseAndRealLines());

        $user = \App\Models\User::create([
            'name' => 'أدمن', 'email' => 'diag@test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);
        $permissionId = DB::table('permissions')->insertGetId(['name' => 'أخطاء البوابة', 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permissionId,
            'model_type' => \App\Models\User::class,
            'model_id' => $user->id,
        ]);

        // نافذة صريحة: افتراضي الصفحة 24 ساعة، وسطر اللوغ ثابت بتاريخ 2026-12-07.
        $html = $this->actingAs($user)
            ->get(route('admin.portal-diagnostics.index', ['from' => '2026-12-01 00:00']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('E-', $html);
        $this->assertStringContainsString('R-A61F9F', $html);
        $this->assertStringContainsString('سارة أحمد محمود العلي', $html);
        $this->assertStringContainsString('470545310', $html);
    }

    public function test_every_row_carries_an_actor_and_a_next_step(): void
    {
        $this->createIdentitySchema();
        $this->writeLog('laravel.log', $this->noiseAndRealLines());

        $rows = $this->service()->report($this->filters(['noise' => true]))['rows'];
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertContains($row['who'], ErrorCatalog::ACTORS, $row['raw']);
            $this->assertNotSame('', trim($row['now']), $row['raw']);
            $this->assertNotSame('', trim($row['title']), $row['raw']);
        }
    }

    public function test_simple_view_hides_technical_copy_and_keeps_the_plain_columns(): void
    {
        [$user, $window] = $this->pageUserAndWindow();

        $html = $this->actingAs($user)->get(route('admin.portal-diagnostics.index', $window))
            ->assertOk()->getContent();

        $this->assertStringContainsString('مَن يتصرّف', $html);
        $this->assertStringContainsString('ما الخطوة الآن؟', $html);
        $this->assertStringContainsString('النظام رفض الطلب', $html);
        $this->assertStringNotContainsString('السبب التقني', $html);
        $this->assertStringNotContainsString('PHP-FPM', $html);
        $this->assertStringNotContainsString('⛔ رفض التسجيل العام', $html);
    }

    public function test_technical_view_keeps_the_raw_line_and_technical_cause(): void
    {
        [$user, $window] = $this->pageUserAndWindow();

        $html = $this->actingAs($user)->get(route('admin.portal-diagnostics.index', $window + ['view' => 'tech']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('السبب التقني', $html);
        $this->assertStringContainsString('⛔ رفض التسجيل العام', $html);
    }

    /** مستخدم له صلاحية الصفحة + نافذة تغطي سطور الملفات الثابتة. */
    private function pageUserAndWindow(): array
    {
        $this->createIdentitySchema();
        $this->createPermissionSchema();
        $this->writeLog('laravel.log', $this->noiseAndRealLines());

        $user = \App\Models\User::create([
            'name' => 'أدمن عرض', 'email' => 'diag-view@test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);
        $permissionId = DB::table('permissions')->insertGetId(['name' => 'أخطاء البوابة', 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permissionId,
            'model_type' => \App\Models\User::class,
            'model_id' => $user->id,
        ]);

        return [$user, ['from' => '2026-12-01 00:00']];
    }
}
