<?php

namespace Tests\Feature;

use App\Support\PortalDiagnostics\ErrorCatalog;
use App\Support\PortalDiagnostics\ErrorSignature;
use App\Support\PortalDiagnostics\LogTailer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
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
        $this->assertStringContainsString('توقيع لم نره قط', $described['title']);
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
}
