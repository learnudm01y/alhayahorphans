# صفحة «تشخيص أخطاء البوابة» — خطة تنفيذ

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** صفحة إدارية مستقلة `admin/portal-diagnostics` تعرض قراءةً حيّة لأخطاء بوابة التسجيل والمتصفح والعمال والخادم، برمز حادثة ورمز خطأ ونص عربي واضح واسم صاحب المشكلة ورقم هويته.

**Architecture:** أربع طبقات صغيرة بلا قاعدة بيانات: `LogTailer` (آلية ملفات فقط) → `ErrorSignature` (تطبيع + رمز مشتق) → `ErrorCatalog` (قاموس أنماط←نصوص عربية) → `IdentityResolver` (سلّم هوية + استعلامات مجمّعة)، ويجمعها `PortalDiagnosticsService` ويعرضها متحكّم + Blade. اللوغ هو مصدر الحقيقة الوحيد؛ لا تخزين ولا حالة «معالَج».

**Tech Stack:** Laravel 12 · PHP 8.4 · PHPUnit 10.5 (sqlite `:memory:`) · Monolog line format · Spatie Permission · PhpSpreadsheet · Bootstrap 5 RTL (Metronic)

**Spec:** [docs/superpowers/specs/2026-12-06-portal-diagnostics-design.md](../specs/2026-12-06-portal-diagnostics-design.md)

## Global Constraints

- **لا commit ولا push ولا كتابة على الإنتاج إلا بأمر صريح من المالك.** خطوات Commit مذكّرة لكنها معلّقة حتى يقول «اعمل commit».
- **قراءة فقط**: لا `INSERT/UPDATE/DELETE` على جداول المكفولين، ولا حذف ملفات. الصّفّان 035042 و19172 خارج النطاق.
- **بلا جدول جديد وبلا هجرة** (قرار 1). لا شيء يُخزَّن في القاعدة من هذه الميزة.
- الحقول الخام `identity_raw` و`file_id_number_raw` تُكتب في **سطر اللوغ فقط**؛ `reason` و`technical` يبقيان عبر `PortalErrorMessages::maskTechnical()`، ولا يصل أي منهما إلى استجابة HTTP (قرار 2).
- رموز الأخطاء: `E-` + آخر 4 خانات من `dechex(crc32(التوقيع))` بحروف كبيرة بعد توسيعه بأصفار إلى 4 خانات على الأقل، **مشتقة لا مخزّنة**. رموز المتابعة `R-XXXXXX` قائمة أصلًا ولا نغيّر توليدها.
- البوابة بالاسم لا بالمعرّف: `permission:عرض قسم التشخيص|أخطاء البوابة` ( إذن Spatie يقبل أحد الاثنين — نفس نمط `عرض قسم أدوات النظام|اختبار سرعة الإنترنت`).
- ميزانية القراءة: 6 MiB لكل مصدر، سقف صلب 20 MiB، حدّ 500 صف، مخزن مؤقت 25 ثانية عبر `PortalCache` (يسقط إلى بلا كاش عند تعطّله).
- كل قراءة عمود محروس بـ`Schema::hasTable`/`hasColumn` (انحراف مخطط الإنتاج معروف)، وأي فشل يرجع `unknown` لا استثناء.
- لا مسار يُبنى من مدخل المستخدم: قائمة بيضاء ثابتة في `LogTailer::isAllowed()`.
- لا `||=` ولا `??=` في كود يُنفَّذ عبر CLI (مرفوض في هذه البيئة).

## خريطة الملفات

| الملف | إجراء | مسؤولية |
|---|---|---|
| `app/Support/PortalDiagnostics/LogTailer.php` | Create | ذيل آمن + تقطيع المدخل/أسطر الاستكمال |
| `app/Support/PortalDiagnostics/ErrorSignature.php` | Create | تطبيع النص وتوليد `E-xxxx` |
| `app/Support/PortalDiagnostics/ErrorCatalog.php` | Create | 24 نمطًا ← عنوان/عائلة/خطورة/سبب/إجراء |
| `app/Support/PortalDiagnostics/IdentityResolver.php` | Create | سلّم الهوية + الاسم باستعلامات مجمّعة |
| `app/Services/PortalDiagnosticsService.php` | Create | العائلات الأربع + التجميع + الفلاتر + الحدود |
| `app/Http/Controllers/Admin/PortalDiagnosticsController.php` | Create | طلب → خدمة → واجهة/XLSX |
| `resources/views/admin/dashboard/portal-diagnostics/index.blade.php` | Create | التبويبات والفلاتر والجدول |
| `routes/admin.php` | Modify (النهاية) | مجموعتا المسارين + البوابة |
| `resources/views/admin/dashboard/layout/sidebar.blade.php` | Modify (:70 و:775+) | عنصر القائمة + الصلاحيات المقصودة |
| `database/seeders/PermissionTableSeeder.php` | Modify | اسم الصلاحية الجديد |
| `app/Http/Controllers/Users/GeneralRegistrationController.php` | Modify (:558-:609) | حقلا الهوية الخام في سطري ⛔ و💥 |
| `tests/Feature/PortalDiagnosticsTest.php` | Create | 25 حالة + 13 عيّنة مزوّد بيانات، بملفات لوغ ثابتة |

---

### Task 1: `LogTailer` — ذيل آمن وتقطيع المدخلات

**Files:**
- Create: `app/Support/PortalDiagnostics/LogTailer.php`
- Test: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: لا شيء (طبقة سفلى).
- Produces: `LogTailer::__construct(int $budgetBytes = 6291456, string $serverLogRoot = '/var/log/nginx')` · `isAllowed(string $path): bool` · `read(string $path, int $maxEntries = 400, ?int $budgetBytes = null): array{status:string,bytes:int,entries:array}` (كل مدخل: `['at'=>'Y-m-d H:i:s','level'=>'WARNING','message'=>'⛔ …','context'=>array,'extra'=>'سطور المكدّس']`) · `readRaw(string $path, int $maxLines = 0, ?int $budgetBytes = null): array{status:string,bytes:int,lines:list<string>}` · `serverRoot(): string`. الحالة `status` واحدة من `ok|missing|denied|empty`. `bytes` = لملف عادي البايت المقروءة من الذيل، ولأرشيف `.gz` البايت المفكوكة المحتفظ بها (لا تقارن بحجم الملف على القرص). `message` محسوم عند 4000 حرف بـ`…`، و`extra` عند 8192 بايت على حدود الأسطر، وجسم JSON أضخم من 16 KiB لا يُفكَّ (يبقى في الرسالة فيُحسم معها). العقد: `bytes <= budget` على المسارين، والسطر الأطول من الميزانية وحده يعيد `empty` لا `ok`.

- [ ] **Step 1: Write the failing tests**

أنشئ `tests/Feature/PortalDiagnosticsTest.php` بنفس عزل التخزين المستعمل في `tests/Feature/PublicRegistrationValidationTest.php:33-59` (نسخة `createApplication()` مع اسم مجلد مختلف):

```php
<?php

namespace Tests\Feature;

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
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: FAIL — «Class "App\Support\PortalDiagnostics\LogTailer" not found»

- [ ] **Step 3: Write `LogTailer`**

```php
<?php

namespace App\Support\PortalDiagnostics;

/**
 * آلية ملفات فقط: لا تعرف ماذا يعني السطر ولا لمن يعود.
 * القائمة البيضاء ثابتة: لا مسار يُبنى من مدخل المستخدم، وما خارج جذرَي
 * اللوغ المسموحين (storage/logs و /var/log/nginx) لا يُقرأ ولو كان مقروءًا.
 */
final class LogTailer
{
    private const ENTRY = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \w+\.([A-Z]+): (.*)$/s';

    private const HARD_CAP_BYTES = 20_971_520;

    private const EXTRA_CAP = 8192;

    /** سطرٌ واحد قد يحمل HTML كاملًا (قيس 2.4 MB): الرسالة تُحسم بالأحرف لا بالبايت لتُقطع على حدّ عربي سليم. */
    private const MESSAGE_CHARS = 4000;

    /**
     * سياق JSON أضخم من هذا لا يُفكَّ: يبقى داخل الرسالة المحسومة. بدونه يعود تسريب
     * الذاكرة الذي منعه حدّ الرسالة، لأن `context` يُخزَّن في الكاش كما هو وتُقرأ منه الهوية.
     */
    private const CONTEXT_CAP = 16_384;

    public function __construct(
        private int $budgetBytes = 6_291_456,
        private string $serverLogRoot = '/var/log/nginx'
    ) {}

    /**
     * الحدّان يقبلان `/` و`\` لأن `realpath()` على Windows يعيد فواصل خلفية: بلا ذلك تُرفض
     * كل الملفات محليًا ولا تعمل الحزمة. على لينكس (الإنتاج) لا يتغيّر شيء: الفاصل الخلفي
     * لا يطابق إلا داخل اسم ملف موجود أصلًا تحت الجذر المسموح، لأن الحارس هو `strpos` السابق.
     */
    public function isAllowed(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        $real = realpath($path);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            return false;
        }

        $logsRoot = realpath(storage_path('logs'));
        if ($logsRoot !== false
            && strpos($real, $logsRoot.DIRECTORY_SEPARATOR) === 0
            && preg_match('#[/\\\\](?:laravel|client_errors|face_check|cron|worker[\w-]*)(?:-[\d-]+)?\.log(?:\.\d+)?(?:\.gz)?$#', $real) === 1) {
            return true;
        }

        $serverRoot = realpath($this->serverLogRoot);
        if ($serverRoot !== false
            && strpos($real, $serverRoot.DIRECTORY_SEPARATOR) === 0
            && preg_match('#[/\\\\](?:access|error)\.log(?:\.\d+)?(?:\.gz)?$#', $real) === 1) {
            return true;
        }

        return false;
    }

    /** @return array{status:string,bytes:int,entries:array} */
    public function read(string $path, int $maxEntries = 400, ?int $budgetBytes = null): array
    {
        $raw = $this->readRaw($path, 0, $budgetBytes);

        return [
            'status' => $raw['status'],
            'bytes' => $raw['bytes'],
            'entries' => $this->group($raw['lines'], $maxEntries),
        ];
    }

    /**
     * سطور خام بترتيبها: لوغات nginx لا تحمل بادئة Laravel وتضيع في group().
     *
     * @return array{status:string,bytes:int,lines:list<string>}
     */
    public function readRaw(string $path, int $maxLines = 0, ?int $budgetBytes = null): array
    {
        if (!is_file($path)) {
            return ['status' => 'missing', 'bytes' => 0, 'lines' => []];
        }
        if (!$this->isAllowed($path)) {
            return ['status' => 'denied', 'bytes' => 0, 'lines' => []];
        }

        $bytes = 0;
        $budget = max(1, $budgetBytes ?? $this->budgetBytes);
        $real = realpath($path) ?: $path;
        $lines = $this->isGz($real) ? $this->gzLines($real, $bytes, $budget) : $this->tailLines($real, $bytes, $budget);

        if ($maxLines > 0 && count($lines) > $maxLines) {
            $lines = array_slice($lines, -$maxLines);
        }

        return [
            'status' => $lines === [] ? 'empty' : 'ok',
            'bytes' => $bytes,
            'lines' => array_values($lines),
        ];
    }

    /** جذر لوغات الخادم: تحتاجه الخدمة لتهيئة قائمة الملفات. */
    public function serverRoot(): string
    {
        return $this->serverLogRoot;
    }

    private function isGz(string $path): bool
    {
        return str_ends_with(realpath($path) ?: $path, '.gz');
    }

    /**
     * نقرأ الذيل فقط: اللوغ قد يكبر عن ذاكرة الطلب، والمطلوب أحدث ما جرى.
     * الفتح على `$real` لا على المسار الخام: لا نتبع رابطًا يتغيّر بعد الفحص.
     */
    private function tailLines(string $real, int &$bytes, int $budget): array
    {
        $size = filesize($real);
        if ($size === false || $size === 0) {
            return [];
        }

        $handle = @fopen($real, 'rb');
        if ($handle === false) {
            return [];
        }

        $budget = min($budget, self::HARD_CAP_BYTES);
        $offset = max(0, $size - $budget);
        fseek($handle, $offset);

        $lines = [];
        $sizes = [];
        while ($bytes < $budget && ($line = fgets($handle)) !== false) {
            $sizes[] = strlen($line);
            $bytes += strlen($line);
            $lines[] = rtrim($line, "\r\n");
        }
        fclose($handle);

        if ($offset > 0 && $lines !== []) {
            // أول سطر مبتور من منتصف مدخل سابق: يُطرح من العرض ومن العدّ معًا.
            array_shift($lines);
            $bytes -= (int) array_shift($sizes);
        }

        while ($lines !== [] && $bytes > $budget) {
            // السطر الأخير قد يتجاوز الميزانية وحده: نطرح من الأقدم حتى نعود إليها.
            array_shift($lines);
            $bytes -= (int) array_shift($sizes);
        }

        if ($bytes < 0) {
            $bytes = 0;
        }

        return $lines;
    }

    /**
     * الأرشيف المضغوط يُقرأ بحلقة واحدة وتُحتفظ آخر `$budget` بايت مفكوكة: الذيل هو
     * المطلوب، أما gzseek للخلف فيفكّ الضغط مرتين. `bytes` هنا بايت مفكوكة محتفظ بها،
     * لا حجم الأرشيف على القرص — لا يحسبها أحد كنسبة من filesize().
     */
    private function gzLines(string $real, int &$bytes, int $budget): array
    {
        $handle = @gzopen($real, 'rb');
        if ($handle === false) {
            return [];
        }

        $budget = min($budget, self::HARD_CAP_BYTES);
        $lines = [];
        $decompressed = 0;
        while (($line = gzgets($handle)) !== false) {
            $decompressed += strlen($line);
            if ($decompressed > self::HARD_CAP_BYTES) {
                break; // أرشيف استثنائي: نتوقف بدل إنفاق ذاكرة العامل
            }
            $trimmed = rtrim($line, "\r\n");
            $lines[] = $trimmed;
            $bytes += strlen($trimmed) + 1;
            while ($lines !== [] && $bytes > $budget) {
                $bytes -= strlen((string) array_shift($lines)) + 1;
            }
            if ($bytes < 0) {
                $bytes = 0;
            }
        }
        gzclose($handle);

        return $lines;
    }

    /**
     * بادئة `[تاريخ] بيئة.مستوى:` هي فاصل المدخل؛ ما عداها استكمال له.
     * آخر maxEntries تبقى، لأن الأحدث هو المطلوب عند الاقتطاع.
     */
    private function group(array $lines, int $maxEntries): array
    {
        $entries = [];

        foreach ($lines as $line) {
            if (preg_match(self::ENTRY, $line, $matches) === 1) {
                $message = rtrim($matches[3]);
                $context = [];

                if (preg_match('/\s(\{.*\})$/s', $message, $json) === 1 && strlen($json[1]) <= self::CONTEXT_CAP) {
                    $decoded = json_decode($json[1], true);
                    if (is_array($decoded)) {
                        $context = $decoded;
                        $message = rtrim(substr($message, 0, -strlen($json[1])));
                    }
                }

                if (mb_strlen($message) > self::MESSAGE_CHARS) {
                    $message = mb_substr($message, 0, self::MESSAGE_CHARS).'…';
                }

                $entries[] = [
                    'at' => $matches[1],
                    'level' => strtoupper($matches[2]),
                    'message' => $message,
                    'context' => $context,
                    'extra' => '',
                ];

                continue;
            }

            $last = array_key_last($entries);
            if ($last !== null && strlen((string) $entries[$last]['extra']) < self::EXTRA_CAP) {
                $entries[$last]['extra'] .= ($entries[$last]['extra'] === '' ? '' : "\n").$line;
            }
        }

        if ($maxEntries > 0 && count($entries) > $maxEntries) {
            $entries = array_slice($entries, -$maxEntries);
        }

        return $entries;
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 8 اختبارات هذا Task

- [ ] **Step 5: Commit (معلّقة حتى يأمر المالك)**

```bash
git add app/Support/PortalDiagnostics/LogTailer.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "add bounded allowlisted log tailer with entry grouping"
```

---

### Task 2: `ErrorSignature` — تطبيع النص ورمز ثابت

**Files:**
- Create: `app/Support/PortalDiagnostics/ErrorSignature.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: نص `message` من مدخل `LogTailer`.
- Produces: `ErrorSignature::normalize(string $message): string` · `ErrorSignature::code(string $normalized): string` بصيغة `E-1F3C`.

- [ ] **Step 1: Write the failing tests**

```php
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
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_signature_code_is_stable`
Expected: FAIL — «Class "App\Support\PortalDiagnostics\ErrorSignature" not found»

- [ ] **Step 3: Write `ErrorSignature`**

```php
<?php

namespace App\Support\PortalDiagnostics;

/**
 * توقيع الخطأ = نصه بعد إزالة ما يتغيّر بين حدوثين. الرمز مشتق لا مخزّن،
 * فيبقى نفسه عبر الأيام وإعادة تحميل الصفحة بلا جدول ولا ترحيل.
 */
final class ErrorSignature
{
    /** وسوم تشغيلية لا تميّز الخطأ، فتُزال لأن دلالتها ثباتٌ لا تمييز. */
    private const MARKERS = ['⛔', '💥', '⚠️', '⚠', '🚫', '❌', '✅', '🔐', '🆕', '🚨', 'ℹ️', 'ℹ', '📎'];

    /**
     * ممتدات يعرف الحارس بها اسم ملف لا كلامًا: رسائل الاستثناء تحمل اسم المرفق الخام
     * بصيغة `{fileNo}_{Ymd-His}_{8hex}.jpg`، وهو يتغيّر في كل رفع فينفصل الرمز حدثًا حدثًا.
     */
    private const FILE_EXTENSIONS = 'php|module|inc|js|mjs|json|lock|log|html|xml|ya?ml|csv|txt|md|'
        .'jpe?g|png|gif|webp|svg|pdf|zip|tar|gz|7z|rar';

    public static function normalize(string $message): string
    {
        $text = trim(str_replace(self::MARKERS, '', $message));

        // سياق JSON كامل داخل الجملة يُطوى وحده، لا كل ما بعده: لو كان بعد الذيل نصٌّ دلالي
        // («حاول المستخدم لاحقًا» مقابل «انتهت حصة المستفيد») لذاب السببان في رمز واحد.
        $text = (string) preg_replace('/\{\s*"[^{}]*\}/u', ' ', $text);
        // أما الذيل المبتور بحسم `LogTailer` (يسقط القوس الأخير) فيُقطع من فتحته: الابتدار
        // بمفتاح مقتبس `{"` هو الفصل عن الأقواس الدلالية مثل `{step}` و`{tmp}`.
        if (preg_match('/(?:^|\s)\{\s*"/u', $text, $json, PREG_OFFSET_CAPTURE) === 1) {
            $text = rtrim(substr($text, 0, $json[0][1]));
        }
        // ذيل الاستثناءات: "(Connection: mysql, SQL: …)"
        $text = (string) preg_replace('/\(Connection:.*$/s', '…', $text);
        // مسارات الملفات: جذر ويندوز (لا يطابق `p://` لأن بعده شرطةً واحدة لا شرطةين)، وجذر
        // لينكس يُطوى دليلًا فقط فيبقى اسم الملف ميزانًا إن كان ثابتًا.
        $text = (string) preg_replace('#[a-z]:[\\\\/](?!\\\\/|/)[^\s"\']+|/(?:var|usr|www|home|tmp|root|proc)/[^\s"\']+/#i', '<path>', $text);
        // أسماء الملفات: تُطوى إن كانت مسارًا أو حملت أرقامًا متغيّرة (اسم مرفق: شرطة سفلية
        // سفلية يتلوها رقم، أو سلسلة رقمين فأكثر)، وتُترك إن كان اسمًا ثابتًا — فاسم كلاس ينتهي
        // برقم واحد (`SyncControllerV4.php`) ميزانٌ كـ`dashboard.blade.php`، لا ذيلٌ متغيّر.
        $text = (string) preg_replace_callback(
            '#[^\s"\']+\.(?:'.self::FILE_EXTENSIONS.')(?![a-z0-9])#i',
            static function (array $match): string {
                $volatile = strpbrk($match[0], '/\\') !== false || preg_match('#(?<![a-z])\d{2,}|_\d|\d{4,}#i', $match[0]) === 1;

                return $volatile ? '<path>' : $match[0];
            },
            $text
        );
        // عناوين IP قبل الأرقام حتى لا تتقطّع
        $text = (string) preg_replace('#\b\d{1,3}(?:\.\d{1,3}){3}\b#', '<ip>', $text);
        // تواريخ داخل نص الرسالة (سطور cron والنسخ الاحتياطي)، وISO-8601 كاملة أولًا:
        // حدّ `\b` لا ينطبق قبل `T` الحرفية، فبلا هذه الوسادة تنفصل الحادثة كل ثانية.
        $text = (string) preg_replace('#\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?#', '<date>', $text);
        $text = (string) preg_replace('#(?<!\d)\d{4}-\d{2}-\d{2}(?!\d)|(?<!\d)\d{8}-\d{6}(?!\d)#', '<date>', $text);
        $text = (string) preg_replace('#(?<![\d:])\d{1,2}:\d{2}(?::\d{2})?(?![\d:])#', '<time>', $text);
        // UUID بصيغة الشرطات: كل مقطع منه أقصر من حدّ `<hash>` فلا تلمسه قاعدة الرموز الطويلة
        $text = (string) preg_replace('#\b[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\b#i', '<hash>', $text);
        // الرموز العشوائية الطويلة (upload_uid، لواحق الأسماء): لا تُبتلع إلا علامة حملت رقمًا
        // وحرفًا معًا، حتى لا تُدمج كلمات حقيقية تتكوّن من حروف ستّ عشرية.
        $text = (string) preg_replace('#\b(?=[a-f0-9]*[0-9])(?=[a-f0-9]*[a-f])[a-f0-9]{8,}\b#i', '<hash>', $text);
        // أرقام الصفوف والهويات والأزمنة
        $text = (string) preg_replace('#\d{3,}#', '<n>', $text);

        // وسائد متجاورة من قاعدة تلو أخرى (`<path><path>`): تُدمج كي لا يتغيّر الرمز بتتابعها.
        $text = (string) preg_replace('#<(path|ip|date|time|hash|n)>+(?: +<\1>)*#i', '<$1>', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        // Trim بعد القصّ: مخرَج القصّ عند السقف قد ينتهي بمسافة، وإعادة تمريره لو иначе
        // لقصّ حرفًا وغيّر الرمز — التوقيع يجب أن يكون نقطة تثبيت.
        return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));
    }

    /**
     * آخر أربع خانات من `crc32`. التوسيع إلزامي: عندما يكون المجموع أصغر من 0x1000
     * يعيد `dechex` ثلاث خانات أو أقل، فيكسر حدّ الصيغة الذي تعرض به الصفحة الرمز.
     */
    public static function code(string $normalized): string
    {
        $hex = str_pad(dechex(crc32($normalized)), 4, '0', STR_PAD_LEFT);

        return 'E-'.strtoupper(substr($hex, -4));
    }
}
```

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 20 اختبارًا هذا Task (الحزمة 46 اختبارًا / 256 توكيدًا، مقيس 2026-12-08)

- [ ] **Step 5: Commit (معلّقة)**

```bash
git add app/Support/PortalDiagnostics/ErrorSignature.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "derive stable error codes from normalized log signatures"
```

---

### Task 3: `ErrorCatalog` — 24 نمطًا بنصوص عربية واضحة

**Files:**
- Create: `app/Support/PortalDiagnostics/ErrorCatalog.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: نص اللوغ (مع رسالة المتصفح من السياق) + مستوى السطر + عائلة التبويب (`portal|browser|workers|server`).
- Produces: `ErrorCatalog::entries(): array` · `ErrorCatalog::SEVERITIES: list<string>` · `ErrorCatalog::describe(string $haystack, string $level, string $family): array{pattern?:string,title:string,family:string,severity:string,cause:string,action:string,known:bool}`

**قيود مأخوذة من التاسك 2 (جولة 3) — مُثبَتة بطفرة، لا رأي:**
- `$haystack` هو **سطر اللوغ الخام** مضافًا إليه `context.message` لسطور المتصفح. **ممنوع** تمرير
  مخرج `ErrorSignature::normalize()` إلى `describe()`: نواشره (`<path>` `<date>` `<time>` `<hash>`
  `<n>` `<ip>`) تُلغي مطابقة أي نمط حرفي مثل `#رفض التسجيل العام#` أو اسم جدول/عمق استثناء.
- الرمز `E-xxxx` أداة تجميع وعرض فقط؛ التفريق بين عائلتَي خطأ متشابهتين مسؤوليّة **الكتالوج** الطبقة
  الأولى، فلا يُبنى قرار على الرمز وحده.
- الأرقام من خانة وخانتين تبقى كما هي عمدًا في التوقيع (`404` ≠ `422`)، لذلك لا تفترض أن الأنماط
  ستُطابق أرقامًا مطويّة؛ اكتب النمط على النص كما يظهر في اللوغ.
- السطر الذي توقيعُه فارغ (`E-0000`) يُسمّى «بلا نص رسالة» في طبقة العرض (التاسك 6)، لا في الكتالوج.

- [ ] **Step 1: Write the failing tests**

```php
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
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_real_prod_lines_map_to_catalog`
Expected: FAIL — «Class "App\Support\PortalDiagnostics\ErrorCatalog" not found»

- [ ] **Step 3: Write `ErrorCatalog`**

```php
<?php

namespace App\Support\PortalDiagnostics;

/**
 * قاموس ما تعنيه سطور اللوغ لمستخدم الصفحة: نص عربي، خطورة، وإجراء.
 * نمط واحد لكل عائلة خطأ فعلي مقيس في الإنتاج، لا تخمين.
 */
final class ErrorCatalog
{
    public const SEVERITIES = ['حرج', 'يمنع المستخدم', 'تنبيه أعمال', 'ضجيج'];

    /** @return list<array{pattern:string,family:string,severity:string,title:string,cause:string,action:string}> */
    public static function entries(): array
    {
        return [
            self::row('#رفض التسجيل العام#u', 'portal', 'يمنع المستخدم',
                'رفض النظام طلب تسجيل: حقول غير صالحة',
                'المُدخَل لا يطابق قواعد التحقق (هوية، تواريخ، تلفونات، وثائق مطلوبة).',
                'ابحث برمز المتابعة، ثم اتصل بالمستخدم واذكر له الحقول من عمود التفصيل.'),
            self::row('#عطل أثناء التسجيل العام#u', 'portal', 'حرج',
                'عطل غير متوقع أثناء حفظ طلب التسجيل',
                'استثناء داخل مسار الحفظ: قد يكون انحراف مخطط أو ملف مفقود أو خطأ تجميع أجزاء.',
                'افتح الاستثناء وسطره من التفصيل؛ إن كان SQLSTATE فراجع الفرق بين migrations ومخطط الإنتاج.'),
            self::row('#مرفق لم يُحفظ#u', 'portal', 'تنبيه أعمال',
                'مرفق واحد لم يُحفظ وأُبلغ المستخدم به',
                'غالبًا تكرار مع مرفق محفوظ (duplicate_in_db) أو نوع محتوى مرفوض.',
                'لا إجراء تقني غالبًا؛ تأكد أن المكفول بقي بمرفق صالح واحد على الأقل.'),
            self::row('#مرفقات لم تُحفظ في الطلب#u', 'portal', 'حرج',
                'مرفقات ضاعت بعد حفظ الطلب',
                'المُرسِل لم يستقبل تحذيرًا كافيًا أو فشل ما بعد Commit.',
                'اربط برقم الملف وأعد المرفق من نسخة المستخدم قبل أن يُغلق الملف.'),
            self::row('#MISSING_REQUIRED_ATTACHMENTS#', 'portal', 'يمنع المستخدم',
                'وثائق مطلوبة غير مرفوعة عند الطلب',
                'المستخدم أرسل بلا الوثائق الإلزامية أو القصّ لم يكتمل.',
                'أربط بالمكفول واطلب الوثائق الناقصة من صفحة تحديث البيانات.'),
            self::row('#تعذر تجهيز مجلد الرفع#u', 'portal', 'حرج',
                'تعذّر إنشاء مجلد الرفع المؤقت',
                'صلاحيات storage/app/public/temp_uploads أو امتلاء القرص.',
                'تحقق من المالك والمقاس: env HOME=/tmp sudo -u www-data df -h && ls -ld storage/app/public/temp_uploads'),
            self::row('#أجزاء ناقصة، أعد المحاولة#u', 'portal', 'ضجيج',
                'أجزاء من الملف لم تصل بالترتيب — إعادة المحاولة مصمّمة',
                'شبكة متقطعة على جهاز المستخدم، لا عطل في الخادم.',
                'لا إجراء إن كان نادرًا؛ راجع الرفع الكامل لنفس رفعة المستخدم إن تكرر.'),
            self::row('#تعذر إكمال الرفع المجزأ#u', 'portal', 'حرج',
                'استثناء داخل الرفع المجزّأ لبوابة التسجيل',
                'سباق mkdir عولج في 290bae1؛ أي ظهور جديد سبب آخر.',
                'اقرأ سطر الاستثناء؛ لا تُعد المحاولة عشوائيًا إن ظهر أكثر من مرة.'),
            self::row('#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u', 'portal', 'حرج',
                'فشل رفع مرفق من صفحة تحديث البيانات',
                'انقطاع جزء، صلاحيات كتابة، أو صورة فاشدة في التحويل.',
                'اربط بـ sponsorship_id ثم بالمكفول، وأعد الرفع من الجهاز نفسه.'),
            self::row('#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED#', 'portal', 'يمنع المستخدم',
                'وصل طلب تحديث بلا أي حقل',
                'نموذج أُرسل قبل تحميل الحقول أو جلسة سقطت.',
                'اطلب إعادة تحميل الصفحة ثم الإرسال.'),
            self::row('#NO APPROVED BANK ACCOUNT FOUND#', 'portal', 'تنبيه أعمال',
                'لا حساب بنكي معتمد لهذا المكفول',
                'لم يُدخل الحساب أو لم يُعتمد بعد.',
                'متابعة إدارية من قسم الكفالات، لا إجراء تقني.'),
            self::row('#AUTO_LOGIN_FAILED#', 'portal', 'يمنع المستخدم',
                'فشل الدخول التلقائي من رابط التحديث',
                'توكن/رابط منتهٍ أو هوية غير مطابقة لأي كفالة.',
                'اطلب من المستخدم رابطًا جديدًا من الواتساب.'),
            self::row('#SPONSORSHIP_NOT_FOUND#', 'portal', 'يمنع المستخدم',
                'لا كفالة مقابلة لرقم الهوية عند فتح الصفحة',
                'هوية خاطئة أو كفالة محذوفة/مدموجة.',
                'ابحث بالهوية في إدارة الكفالات قبل أي إجراء.'),
            self::row('#client:cropper-callback-error.*__cancel__#', 'browser', 'ضجيج',
                'المستخدم ألغى أداة القصّ',
                'إلغاء مقصود من المستخدم، لا عطل في النظام.',
                'لا إجراء؛ يظهر فقط مع مفتش «الضجيج».'),
            self::row('#client:cropper-callback-error#', 'browser', 'يمنع المستخدم',
                'أداة القصّ فشلت على جهاز المستخدم',
                'قراءة صورة فشل، ذاكرة جهاز، أو صيغة لا يدعمها المتصفح.',
                'انصح بإرسال الصورة بلا قصّ؛ راجع الاسم والحجم في التفصيل.'),
            self::row('#client:image-processing-(error|timeout)#', 'browser', 'يمنع المستخدم',
                'معالجة الصورة في المتصفح فشلت أو انتهت مهلتها',
                'ملف كبير/HEIC/AVIF أو جهاز بطيء (مهلة 300 ث).',
                'اطلب نسخة JPG أخف؛ لا تُلغِ رفعه الكامل.'),
            self::row('#client:upload-chunk#', 'browser', 'يمنع المستخدم',
                'فشل جزء من رفع مجزّأ لدى المستخدم',
                'انقطاع شبكة أو رفض الخادم للجزء (حجم/اسم/ترتيب).',
                'راجع عمود الجزء (chunk) ورقم الرفعة؛ أعد الرفع الكامل.'),
            self::row('#client:window_error|client:promise_rejection#', 'browser', 'حرج',
                'خطأ JavaScript غير ملتقط في صفحة المستخدم',
                'كود مكسور أو مورد ناقص بعد نشر.',
                'اربط بتاريخ النشر و`at` في التفصيل؛ أرجع التغيير المشتبه.'),
            self::row('#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#', 'workers', 'حرج',
                'رفع المرفق إلى Google Drive فشل',
                'rclone غير موجود/متوقف، توكن منتهٍ، أو مهلة شبكة.',
                'تحقق من rclone والتوكن ثم أعد تشغيل الصفراء بالنطاق name:*.')
            ,
            self::row('#RCLONE_TIMEOUT#', 'workers', 'حرج',
                'انتهت مهلة رفع Drive',
                'ملف كبير أو صلة أبطأ من المهلة.',
                'راقب عدد المرات؛ مدّد المهلة قرارٌ منفصل.'),
            self::row('#QUEUE JOB FAILED#', 'workers', 'حرج',
                'وظيفة صفّ فشلت',
                'ملف مفقود، صلاحيات، أو استثناء في المُنفِّذ.',
                'اقرأ exception من failed_jobs ثم queue:retry بعد الإصلاح.'),
            self::row('#TEMP_UPLOAD_SWEEP_FAILED#', 'workers', 'تنبيه أعمال',
                'كنس مجلدات الرفع المؤقت فشل',
                'صلاحيات أو قرص؛ التنظيف غير حرج.',
                'اشرح للعمليات إن تراكم؛ الكنس مضمون بالشهرية.'),
            self::row('#PHP Deprecated#', 'server', 'ضجيج',
                'تحذير إصدار من مكتبة خارجية (vendor)',
                'لا يؤثر على المستخدم؛ يُطوى افتراضيًا.',
                'لا إجراء حتى ترقية المكتبة.'),
            self::row('#PHP Warning|PHP Fatal#', 'server', 'حرج',
                'تحذير/فتك PHP خارج Laravel',
                'قد يسقط الرد 5xx.',
                'اربط بالزمن مع تبويب البوابة.'),
        ];
    }

    /**
     * $haystack = نص اللوغ + رسالة المتصفح من السياق: سطور client: تحمل
     * عنوانًا ثابتًا ومعنى متغيّرًا، فلا تُصنَّف بالعنوان وحده.
     *
     * @return array{title:string,family:string,severity:string,cause:string,action:string,known:bool}
     */
    public static function describe(string $haystack, string $level, string $family): array
    {
        foreach (self::entries() as $entry) {
            if (preg_match($entry['pattern'], $haystack) === 1) {
                return $entry + ['known' => true];
            }
        }

        return [
            'title' => mb_substr(trim($haystack), 0, 120),
            'family' => $family,
            'severity' => in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) ? 'حرج' : 'تنبيه أعمال',
            'cause' => 'غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.',
            'action' => 'اقرأ سطر اللوغ الخام في التفصيل.',
            'known' => false,
        ];
    }

    private static function row(string $pattern, string $family, string $severity, string $title, string $cause, string $action): array
    {
        return compact('pattern', 'family', 'severity', 'title', 'cause', 'action');
    }
}
```

ملاحظة تنفيذ إلزامية: الأسطر المولّدة أعلاه تُكتب بحروفها العربية كما هي؛ **ممنوع** ترجمة العنوان إلى نص اللوغ الخام أو العكس — العنوان هو ما يراه الأدمن، والنص الخام يبقى في عمود `raw`.

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 15 مجموعة مزوّد + 4 اختبارات لهذا Task (الحزمة 31 اختبارًا / 45 نجيبًا / 253 توكيدًا، مقيس 2026-12-08)

- [ ] **Step 5: Commit (معلّقة)**

```bash
git add app/Support/PortalDiagnostics/ErrorCatalog.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "add arabic error catalog built from measured production log samples"
```

---

### Task 4: `IdentityResolver` — الاسم ورقم الهوية

**Files:**
- Create: `app/Support/PortalDiagnostics/IdentityResolver.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: قائمة مدخلات `LogTailer` (كل مدخل فيه `context`).
- Produces: `new IdentityResolver()` · `collect(array $entries): void` · `load(): void` · `resolve(array $context): array{name:?string, identity:?string, file_no:?string, data_id:?int, source:string}` حيث `source ∈ {log, user_id, sponsorship, file_id, unknown}` و`data_id` هو `Data->id` لربط صف الخطأ بسجل المكفول.

- [ ] **Step 1: Write the failing tests**

```php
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

    private function createIdentitySchema(): void
    {
        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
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
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_identity_ladder`
Expected: FAIL — «Class "App\Support\PortalDiagnostics\IdentityResolver" not found»

- [ ] **Step 3: Write `IdentityResolver`**

```php
<?php

namespace App\Support\PortalDiagnostics;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يجيب «من صاحب هذا الخطأ؟» من سياق اللوغ ثم من القاعدة.
 * مرحلتان (collect ثم load) حتى يبقى استعلام واحد لكل نوع مفتاح،
 * ولا استعلام داخل حلقة على مئات السطور.
 */
final class IdentityResolver
{
    /** مفاتيح هوية خام صالحة، مرتبة بالأوثق. */
    private const IDENTITY_KEYS = ['identity_raw', 'identity', 'guardian_identity', 'person_identity', 'relation_id_number', 'identity_number'];

    private const FILE_KEYS = ['file_id_number_raw', 'file_id_number', 'existing_file_number', 'file_id', 'data_file_number'];

    private const NAME_KEYS = ['name', 'orphan_name', 'sponsored_person_name', 'guardian_name'];

    /** @var array<string, array<int|string, array>> */
    private array $indexes = ['users' => [], 'sponsorships' => [], 'data' => []];

    private array $pending = ['users' => [], 'sponsorships' => [], 'data' => []];

    public function collect(array $entries): void
    {
        foreach ($entries as $entry) {
            $context = $entry['context'] ?? [];
            foreach (self::IDENTITY_KEYS as $key) {
                $value = $this->identity($context[$key] ?? null);
                if ($value !== null) {
                    $this->pending['data'][] = $value;
                }
            }
            foreach (self::FILE_KEYS as $key) {
                if (is_scalar($context[$key] ?? null) && trim((string) $context[$key]) !== '') {
                    $this->pending['data'][] = (string) $context[$key];
                }
            }
            foreach (['userId', 'user_id'] as $key) {
                if (is_numeric($context[$key] ?? null)) {
                    $this->pending['users'][] = (int) $context[$key];
                }
            }
            foreach (['sponsorship_id', 'existing_sponsorship_id', 'session_sponsorship_id'] as $key) {
                if (is_numeric($context[$key] ?? null)) {
                    $this->pending['sponsorships'][] = (int) $context[$key];
                }
            }
        }
    }

    public function load(): void
    {
        $this->fill('users', 'users', ['id', 'name', 'email'], 'id');
        $this->fill('sponsorships', 'sponsorships', ['id', 'identity_number', 'orphan_name'], 'id');
        $this->fill('data', 'data', [
            'id', 'file_id_number', 'data_id_number', 'data_first_name', 'data_father_name',
            'data_grand_father_name', 'data_family_name',
        ], 'file_id_number');
        $this->fillDataByIdentity();
    }

    /** @return array{name:?string, identity:?string, file_no:?string, data_id:?int, source:string} */
    public function resolve(array $context): array
    {
        $row = ['name' => null, 'identity' => null, 'file_no' => null, 'data_id' => null, 'source' => 'unknown'];

        foreach (self::NAME_KEYS as $key) {
            $value = trim((string) ($context[$key] ?? ''));
            if ($value !== '' && $this->usable($value)) {
                $row['name'] = $value;
                break;
            }
        }

        foreach (self::IDENTITY_KEYS as $key) {
            $identity = $this->identity($context[$key] ?? null);
            if ($identity !== null) {
                $row['identity'] = $identity;
                $row['source'] = 'log';
                break;
            }
        }

        foreach (self::FILE_KEYS as $key) {
            $file = trim((string) ($context[$key] ?? ''));
            if ($file !== '' && $this->usable($file)) {
                $row['file_no'] = $file;
                $this->fromData($file, $row);
                break;
            }
        }

        foreach (['userId', 'user_id'] as $key) {
            $id = $context[$key] ?? null;
            if (is_numeric($id) && isset($this->indexes['users'][(int) $id])) {
                $user = $this->indexes['users'][(int) $id];
                $row['name'] = $row['name'] ?: ($user['name'] ?: null);
                if ($row['identity'] === null && $this->identity($user['email']) !== null) {
                    $row['identity'] = $this->identity($user['email']);
                    $row['source'] = 'user_id';
                }
                break;
            }
        }

        foreach (['sponsorship_id', 'existing_sponsorship_id', 'session_sponsorship_id'] as $key) {
            $id = $context[$key] ?? null;
            if (is_numeric($id) && isset($this->indexes['sponsorships'][(int) $id])) {
                $sponsorship = $this->indexes['sponsorships'][(int) $id];
                $row['name'] = $row['name'] ?: ($sponsorship['orphan_name'] ?: null);
                if ($row['identity'] === null) {
                    $identity = $this->identity($sponsorship['identity_number']);
                    if ($identity !== null) {
                        $row['identity'] = $identity;
                        $row['source'] = 'sponsorship';
                    }
                }
                $this->fromData($sponsorship['identity_number'], $row);
                break;
            }
        }

        return $row;
    }

    /** هوية صالحة للبحث: أرقام 9–10، لا محجوبة، لا فارغة. */
    private function identity($value): ?string
    {
        $text = trim((string) $value);

        return preg_match('/^\d{9,10}$/', $text) === 1 ? $text : null;
    }

    private function usable(string $value): bool
    {
        return strpos($value, '*') === false && strpos($value, 'محجوب') === false;
    }

    private function fill(string $bucket, string $table, array $columns, string $keyColumn): void
    {
        $keys = array_values(array_unique(array_filter($this->pending[$bucket], static function ($value) {
            return $value !== null && $value !== '';
        })));

        if ($keys === [] || !Schema::hasTable($table)) {
            return;
        }

        $selectable = array_values(array_filter($columns, static function ($column) use ($table) {
            return Schema::hasColumn($table, $column);
        }));

        if ($selectable === [] || !in_array($keyColumn, $selectable, true)) {
            return;
        }

        try {
            foreach (DB::table($table)->whereIn($keyColumn, array_slice($keys, 0, 500))->get($selectable) as $row) {
                $values = (array) $row;
                $this->indexes[$bucket][$values[$keyColumn]] = $values;
            }
        } catch (\Throwable $e) {
            // التشخيص لا يفشل الصفحة لأن جدولًا انهار
        }
    }

    /** ربط هوية اللوغ بأفراد `data` حين لا يكون رقم الملف مذكورًا. */
    private function fillDataByIdentity(): void
    {
        $identities = array_values(array_unique(array_filter($this->pending['data'], function ($value) {
            return $this->identity($value) !== null;
        })));

        if ($identities === [] || !Schema::hasTable('data') || !Schema::hasColumn('data', 'data_id_number')) {
            return;
        }

        try {
            foreach (DB::table('data')->whereIn('data_id_number', array_slice($identities, 0, 500))->get() as $row) {
                $this->indexes['data'][$row->data_id_number] = (array) $row;
            }
        } catch (\Throwable $e) {
            // تجاهل مقصود
        }
    }

    private function fromData($key, array &$row): void
    {
        $key = trim((string) $key);
        if ($key === '' || !isset($this->indexes['data'][$key])) {
            return;
        }

        $data = $this->indexes['data'][$key];
        $parts = array_filter([
            $data['data_first_name'] ?? null, $data['data_father_name'] ?? null,
            $data['data_grand_father_name'] ?? null, $data['data_family_name'] ?? null,
        ], static function ($part) {
            return is_string($part) && trim($part) !== '';
        });

        if ($parts !== []) {
            $row['name'] = $row['name'] ?: implode(' ', $parts);
        }
        if ($row['identity'] === null) {
            $identity = $this->identity($data['data_id_number'] ?? null);
            if ($identity !== null) {
                $row['identity'] = $identity;
                $row['source'] = 'file_id';
            }
        }
        $row['file_no'] = $row['file_no'] ?: (string) ($data['file_id_number'] ?? '');
        if (is_numeric($data['id'] ?? null)) {
            $row['data_id'] = (int) $data['id'];
        }
    }
}
```

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 3 اختبارات هذا Task

- [ ] **Step 5: Commit (معلّقة)**

```bash
git add app/Support/PortalDiagnostics/IdentityResolver.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "resolve person identity for log errors from context then batched db lookups"
```

---

### Task 5: حقلا الهوية الخام في سطري ⛔ و💥

**Files:**
- Modify: `app/Http/Controllers/Users/GeneralRegistrationController.php:558-610`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: `Request` نفسه الذي يصل إلى `rejectRegistration()`.
- Produces: حقلان في مصفوفة سياق `Log::warning('⛔ رفض التسجيل العام', …)` و`Log::error('💥 عطل أثناء التسجيل العام', …)`: `identity_raw` و`file_id_number_raw`. لا تغيير في أي استجابة.

- [ ] **Step 1: Write the failing test**

```php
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
        $response = $method->invoke($controller, $request, 'لم يتم حفظ الطلب: يرجى تصحيح الحقول التالية (2).', [], 422, 'Unknown column data_id_number');

        $logged = (string) file_get_contents($sink);
        $this->assertStringContainsString('"identity_raw":"470545310"', $logged);
        $this->assertStringContainsString('"file_id_number_raw":"004048"', $logged);
        $this->assertStringContainsString('[رقم محجوب]', $logged, 'reason/technical يبقيان محجوبين');
        $this->assertStringNotContainsString('470545310', $response->getContent());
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
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_rejection_line_logs_raw_identity`
Expected: FAIL — «Method rawIdentityFor does not exist» / لا يوجد `identity_raw` في اللوغ

- [ ] **Step 3: Add the two helpers and the two log fields**

في `GeneralRegistrationController`، داخل `rejectRegistration()` بعد `Log::warning('⛔ رفض التسجيل العام', [` ([السطر 568](file:///E:/laragon/www/alhayahorphans55/app/Http/Controllers/Users/GeneralRegistrationController.php#L568)) أضِف السطرين الأولين من المصفوفة:

```php
        Log::warning('⛔ رفض التسجيل العام', [
            // حقلان خامان للتشخيص الإداري فقط: لا يدخلان أي استجابة، ويبقى
            // reason/technical محجوبين كما هو الحال قبل إضافتهما.
            'identity_raw' => $this->rawIdentityFor($request),
            'file_id_number_raw' => $this->rawFileNumberFor($request),
            'reference' => $payload['reference'],
            'status' => $status,
            'reason' => PortalErrorMessages::maskTechnical($message),
            'field_keys' => array_column($fields, 'field'),
            'technical' => $technical === null ? null : PortalErrorMessages::maskTechnical($technical),
        ]);
```

وفي `failUnexpected()` ([السطر 599](file:///E:/laragon/www/alhayahorphans55/app/Http/Controllers/Users/GeneralRegistrationController.php#L599)) استبدل `'file_id_number' => $request->input('file_id_number'),` بـ:

```php
            'identity_raw' => $this->rawIdentityFor($request),
            'file_id_number_raw' => $this->rawFileNumberFor($request),
```

ثم أضِف الدالتين الخاصتين بعد `failUnexpected()`:

```php
    /**
     * أول هوية صالحة في الطلب، بالأوثق: المكفول، ثم الوالد/الوالدة/الأم،
     * ثم أفراد الأسرة والمتوفون الإضافيون، ثم بريد المستخدم الداخل.
     */
    private function rawIdentityFor(Request $request): ?string
    {
        foreach (['data_id_number', 'identity_number', 'identity', 'id_number'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['father_id', 'deceased_mother_id', 'mother_id', 'field_living_mother_id'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['family_members', 'additional_deceased'] as $group) {
            foreach ((array) $request->input($group, []) as $member) {
                foreach (['person_id', 'identity_number', 'id_number'] as $key) {
                    $value = trim((string) (is_array($member) ? ($member[$key] ?? '') : ''));
                    if (preg_match('/^\d{9,10}$/', $value) === 1) {
                        return $value;
                    }
                }
            }
        }

        $email = trim((string) optional($request->user())->email);

        return preg_match('/^\d{9,10}$/', $email) === 1 ? $email : null;
    }

    /** رقم الملف إن وُجد في الطلب — للربط المباشر بسجل المكفول. */
    private function rawFileNumberFor(Request $request): ?string
    {
        foreach (['file_id_number', 'source_file_id_number', 'file_id'] as $key) {
            $value = trim((string) $request->input($key));
            if ($value !== '' && preg_match('/^[A-Za-z0-9._-]{1,20}$/', $value) === 1) {
                return $value;
            }
        }

        return null;
    }
```

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — 2 اختبارات هذا Task

- [ ] **Step 5: Run the full suite (لا انكسار)**

Run: `php artisan test`
Expected: `OK (176 tests, …)` أو أكثر — الرقم السابق 165 + الجديد

- [ ] **Step 6: Commit (معلّقة)**

```bash
git add app/Http/Controllers/Users/GeneralRegistrationController.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "log raw identity fields on registration refusal lines for admin diagnostics"
```

---

### Task 6: `PortalDiagnosticsService` — العائلات الأربع

**Files:**
- Create: `app/Services/PortalDiagnosticsService.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: `LogTailer::read/readRaw/serverRoot` · `ErrorSignature::normalize/code` · `ErrorCatalog::describe/SEVERITIES` · `IdentityResolver::collect/load/resolve` · `PortalCache::remember/put` · `DB` و`Schema` لجدول `failed_jobs`.
- Produces: `new PortalDiagnosticsService(?LogTailer $tailer = null)` · `report(array $filters, bool $refresh = false): array{rows:list<array>,notices:list<array>,counts:array,bytes:int,truncated:bool,window:array}`، ومفاتيح صف العرض: `code, incident, family, severity, title, detail, cause, action, when, when_ts, count, name, identity, file_no, data_id, identity_source, status, host, ip, page, file_name, chunk, upload_uid, raw, extra`.

- [ ] **Step 1: Write the failing tests**

```php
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
        $this->assertSame('reem.org.ps', $rows[0]['host'] ?? $rows[1]['host']);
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
```

وأربع حالات إضافية تُكتب كاملة في نفس الملف:

```php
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
```

تحتاج هذه الحالات `use Illuminate\Support\Facades\DB;` و`use Illuminate\Support\Facades\Schema;` في أعلى الملف، وتُكتب بعد دوال المساعدة الخاصة بـ Task 6 (نفس `$this->writeLog` و`$this->service()` و`$this->filters()`).

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_vendor_deprecated_lines_are_noise`
Expected: FAIL — «Class "App\Services\PortalDiagnosticsService" not found»

- [ ] **Step 3: Write the service (core)**

```php
<?php

namespace App\Services;

use App\Support\PortalCache;
use App\Support\PortalDiagnostics\ErrorCatalog;
use App\Support\PortalDiagnostics\ErrorSignature;
use App\Support\PortalDiagnostics\IdentityResolver;
use App\Support\PortalDiagnostics\LogTailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * يقرأ اللوغات كما هي ويُرجع صفوفًا مجمّعة بالتوقيع. لا يكتب شيئًا:
 * اللوغ هو مصدر الحقيقة، وحدّ الصفوف والمخزن المؤقت هما كل الحالة.
 */
class PortalDiagnosticsService
{
    public const CACHE_TTL = 25;

    public const ROW_LIMIT = 500;

    /** ميزانية القراءة لكل عائلة كما في المواصفة §11، تُقسَّم على ملفات العائلة. */
    private const FAMILY_BUDGET = 6_291_456;

    private const MAX_FILES_PER_FAMILY = 3;

    private const LEVELS = ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    private const PORTAL_PREFIXES = ['/user/general-registration', '/user/show-general-regisration', '/api/client-log', '/api/mobile/v4/'];

    private LogTailer $tailer;

    public function __construct(?LogTailer $tailer = null)
    {
        $this->tailer = $tailer ?: new LogTailer;
    }

    /**
     * زر «تحديث» يمرر refresh=true فيعيد الحساب ويكتب النتيجة في الكاش،
     * ولا يُقرأ الكاش في هذا الفرع أصلًا. PortalCache يتدهور بنفسه عند عطل
     * المخزن، لذلك لا حاجة إلى fallback إضافي هنا.
     */
    public function report(array $filters, bool $refresh = false): array
    {
        $key = 'portal-diagnostics:'.md5(json_encode($filters, JSON_UNESCAPED_UNICODE));

        if ($refresh) {
            $fresh = $this->build($filters);
            PortalCache::put($key, $fresh, self::CACHE_TTL);

            return $fresh;
        }

        return PortalCache::remember($key, self::CACHE_TTL, function () use ($filters): array {
            return $this->build($filters);
        });
    }

    private function build(array $filters): array
    {
        $notices = [];
        $entries = [];
        $bytesRead = 0;
        $truncated = false;

        foreach ($this->sources() as $family => $paths) {
            if ($filters['source'] !== 'all' && $filters['source'] !== $family) {
                continue;
            }
            $paths = array_slice($paths, 0, self::MAX_FILES_PER_FAMILY);
            $budget = intdiv(self::FAMILY_BUDGET, max(1, count($paths)));

            foreach ($paths as $path) {
                try {
                    $result = $this->tailer->read($path, 400, $budget);
                } catch (Throwable $e) {
                    $result = ['status' => 'error', 'bytes' => 0, 'entries' => []];
                }
                $bytesRead += (int) $result['bytes'];
                if (in_array($result['status'], ['missing', 'empty'], true)) {
                    continue;
                }
                if ($result['status'] !== 'ok') {
                    $notices[] = ['severity' => 'تنبيه أعمال', 'text' => 'لا يمكن قراءة '.$path.' ('.$result['status'].')'];
                    continue;
                }
                foreach ($result['entries'] as $entry) {
                    $entry['family'] = $family;
                    $entries[] = $entry;
                }
                if (count($result['entries']) >= 400) {
                    $truncated = true;
                }
            }
        }

        $resolver = new IdentityResolver;
        $resolver->collect($entries);
        $resolver->load();

        $rows = $this->rows($entries, $resolver, $filters);
        $rows = array_merge($rows, $this->serverRows($filters, $notices, $bytesRead), $this->failedJobRows($filters));

        $rows = $this->filterRows($rows, $filters);
        usort($rows, static function ($a, $b): int {
            return $b['when_ts'] <=> $a['when_ts'];
        });

        $truncated = $truncated || count($rows) > self::ROW_LIMIT;

        return [
            'rows' => array_slice($rows, 0, self::ROW_LIMIT),
            'notices' => $notices,
            'counts' => $this->counts($rows),
            'bytes' => $bytesRead,
            'truncated' => $truncated,
            'window' => ['from' => $filters['from'], 'to' => $filters['to']],
        ];
    }
}
```

**Step 3 (تتمة): بقية دوال نفس الكلاس** — تُكتب كما هي، لا وصفًا، ثم يُغلق الكلاس:

```php
    /**
     * خرائط التبويبات الأربعة إلى ملفات بصيغة Laravel. لوغات nginx لا تحمل
     * هذه الصيغة ولها مفسّرها الخاص، لذا عائلة «الخادم» فارغة هنا عمدًا.
     *
     * @return array<string, list<string>>
     */
    private function sources(): array
    {
        $logs = storage_path('logs');

        return [
            'portal' => $this->files($logs, ['laravel', 'cron']),
            'browser' => $this->files($logs, ['client_errors']),
            'workers' => $this->files($logs, ['face_check', 'worker']),
            'server' => [],
        ];
    }

    /** @param list<string> $prefixes @return list<string> الأحدث أولًا. */
    private function files(string $dir, array $prefixes): array
    {
        $found = [];
        foreach ($prefixes as $prefix) {
            foreach (glob($dir.'/'.$prefix.'*.log', GLOB_NOSORT) ?: [] as $path) {
                $found[] = $path;
            }
            foreach (glob($dir.'/'.$prefix.'*.log.[0-9]*', GLOB_NOSORT) ?: [] as $path) {
                $found[] = $path;
            }
        }
        $found = array_values(array_unique(array_filter($found, 'is_file')));
        usort($found, static function ($a, $b): int {
            return (int) @filemtime($b) <=> (int) @filemtime($a);
        });

        return $found;
    }

    /**
     * مدخل لوغ → صف، ثم دمج المتطابق بالتوقيع: عدّاد + أحدث زمن + حتى 5 مراجيع.
     *
     * @param list<array> $entries
     * @return list<array>
     */
    private function rows(array $entries, IdentityResolver $resolver, array $filters): array
    {
        $groups = [];

        foreach ($entries as $entry) {
            $described = ErrorCatalog::describe($this->haystack($entry), $entry['level'], $entry['family']);
            $isNoise = $described['severity'] === 'ضجيج';
            if ($isNoise && !$filters['noise']) {
                continue;
            }
            // INFO/DEBUG ليست أخطاء أصلًا إلا لو صنّفها الكتالوج صراحة
            if (!in_array($entry['level'], self::LEVELS, true) && $described['severity'] === 'تنبيه أعمال') {
                continue;
            }

            $at = strtotime((string) $entry['at']) ?: time();
            $code = ErrorSignature::code($this->signatureOf($entry));
            $who = $resolver->resolve($entry['context']);

            if (!isset($groups[$code])) {
                $groups[$code] = $this->newRow($code, $described, $entry, $who, $at, !$isNoise);
            }
            $row = &$groups[$code];
            $row['count']++;

            if ($at >= $row['when_ts']) {
                $row['when'] = (string) $entry['at'];
                $row['when_ts'] = $at;
                $row['detail'] = $this->detail($entry);
                $row['raw'] = (string) $entry['message'];
                $row['extra'] = (string) ($entry['extra'] ?? '');
                $row['page'] = (string) ($entry['context']['page'] ?? $entry['context']['url'] ?? $row['page']);
                $row['host'] = $this->hostOf($entry['context']) ?: $row['host'];
            }

            foreach (['name', 'identity', 'file_no', 'data_id'] as $key) {
                if (empty($row[$key]) && !empty($who[$key])) {
                    $row[$key] = $who[$key];
                    if ($key === 'identity') {
                        $row['identity_source'] = (string) $who['source'];
                    }
                }
            }

            $reference = trim((string) ($entry['context']['reference'] ?? ''));
            if ($reference !== '' && count($row['references']) < 5 && !in_array($reference, $row['references'], true)) {
                $row['references'][] = $reference;
            }
            unset($row);
        }

        foreach ($groups as $code => $row) {
            $groups[$code]['incident'] = implode(' ', $row['references']);
            unset($groups[$code]['references']);
        }

        return array_values($groups);
    }

    /** @return array<string, mixed> صف أول مرة لكل توقيع. */
    private function newRow(string $code, array $described, array $entry, array $who, int $at, bool $known): array
    {
        $context = $entry['context'];

        return [
            'code' => $code,
            'incident' => '',
            'family' => (string) $described['family'],
            'severity' => (string) $described['severity'],
            'title' => (string) $described['title'],
            'detail' => $this->detail($entry),
            'cause' => (string) $described['cause'],
            'action' => (string) $described['action'],
            'when' => (string) $entry['at'],
            'when_ts' => $at,
            'count' => 0,
            'name' => (string) ($who['name'] ?? ''),
            'identity' => (string) ($who['identity'] ?? ''),
            'file_no' => (string) ($who['file_no'] ?? ''),
            'data_id' => $who['data_id'] ?? null,
            'identity_source' => (string) ($who['source'] ?? 'unknown'),
            'status' => $this->intOrNull($context['status'] ?? null),
            'host' => $this->hostOf($context),
            'ip' => (string) ($context['ip'] ?? ''),
            'page' => (string) ($context['page'] ?? $context['url'] ?? ''),
            'file_name' => (string) ($context['file_name'] ?? $context['file'] ?? ''),
            'chunk' => $this->intOrNull($context['chunk'] ?? $context['chunk_index'] ?? $context['part'] ?? null),
            'upload_uid' => (string) ($context['upload_uid'] ?? ''),
            'raw' => (string) $entry['message'],
            'extra' => (string) ($entry['extra'] ?? ''),
            'known' => $known,
            'references' => [],
        ];
    }

    /** نص التصنيف: عنوان اللوغ + رسالة المتصفح إن وُجدت في السياق. */
    private function haystack(array $entry): string
    {
        $detail = trim((string) ($entry['context']['message'] ?? $entry['context']['reason'] ?? ''));

        return $detail === '' ? (string) $entry['message'] : $entry['message'].' '.$detail;
    }

    /** التوقيع = النص المطبّع + مفاتيح قليلة تغيّر المعنى فعلًا. */
    private function signatureOf(array $entry): string
    {
        $extra = '';
        foreach (['status', 'stage', 'file_name', 'curl_errno'] as $key) {
            $value = $entry['context'][$key] ?? null;
            if (is_scalar($value)) {
                $extra .= ' '.$key.'='.$value;
            }
        }

        return ErrorSignature::normalize($this->haystack($entry).$extra);
    }

    /** سطر مختصر مفهوم: رسالة المتصفح إن وُجدت، وإلا نص اللوغ. */
    private function detail(array $entry): string
    {
        $message = trim((string) ($entry['context']['message'] ?? ''));
        if ($message === '' || $message === '__cancel__') {
            $message = trim((string) $entry['message']);
        }
        $flat = preg_replace('/\s+/u', ' ', $message) ?? $message;

        return mb_substr($flat, 0, 180);
    }

    private function intOrNull($value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /** المضيف من الصفحة/المرجع: منتجان يخدمان البوابة ولا يجوز خلطهما. */
    private function hostOf(array $context): string
    {
        foreach (['page', 'url', 'referer'] as $key) {
            $host = parse_url((string) ($context[$key] ?? ''), PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                return $host;
            }
        }

        return '';
    }

    /** هيكل صف جاهز لغير لوغات Laravel (nginx وfailed_jobs). */
    private function blankRow(string $code, string $family, int $at): array
    {
        return [
            'code' => $code, 'incident' => '', 'family' => $family, 'severity' => 'تنبيه أعمال',
            'title' => '', 'detail' => '', 'cause' => '', 'action' => 'اقرأ سطر اللوغ الخام في التفصيل.',
            'when' => date('Y-m-d H:i:s', $at), 'when_ts' => $at, 'count' => 1,
            'name' => '', 'identity' => '', 'file_no' => '', 'data_id' => null, 'identity_source' => 'unknown',
            'status' => null, 'host' => '', 'ip' => '', 'page' => '', 'file_name' => '', 'chunk' => null,
            'upload_uid' => '', 'raw' => '', 'extra' => '', 'known' => true,
        ];
    }

    private const ACCESS = '#^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) (\d+)#';

    private const NGINX_ERROR = '#^(\d{4}/\d{2}/\d{2} \d{2}:\d{2}:\d{2}) \[(\w+)\] #';

    /**
     * سطور nginx الخام: access للردود ≥400 على مسارات البوابة/الموبايل،
     * وerror لأعطال الطبقة الويب (upstream، فتح ملف، صلاحيات).
     */
    private function serverRows(array $filters, array &$notices, int &$bytes): array
    {
        if ($filters['source'] !== 'all' && $filters['source'] !== 'server') {
            return [];
        }

        $rows = [];
        foreach (['access.log' => 'access', 'error.log' => 'error'] as $name => $kind) {
            $path = $this->tailer->serverRoot().'/'.$name;
            try {
                $result = $this->tailer->readRaw($path, 500, self::FAMILY_BUDGET);
            } catch (Throwable $e) {
                $result = ['status' => 'error', 'bytes' => 0, 'lines' => []];
            }
            $bytes += (int) ($result['bytes'] ?? 0);
            if ($result['status'] === 'missing' || $result['status'] === 'empty') {
                continue;
            }
            if ($result['status'] !== 'ok') {
                $notices[] = ['severity' => 'تنبيه أعمال', 'text' => 'لا يمكن قراءة '.$path.' ('.$result['status'].')'];
                continue;
            }

            foreach ($result['lines'] as $line) {
                $row = $kind === 'access' ? $this->accessRow((string) $line) : $this->nginxErrorRow((string) $line);
                if ($row === null) {
                    continue;
                }
                $code = $row['code'];
                if (isset($rows[$code])) {
                    $rows[$code]['count']++;
                    if ($row['when_ts'] >= $rows[$code]['when_ts']) {
                        $rows[$code]['when'] = $row['when'];
                        $rows[$code]['when_ts'] = $row['when_ts'];
                    }
                    continue;
                }
                $rows[$code] = $row;
            }
        }

        return array_values($rows);
    }

    /** سطر access → صف، أو null حين لا يعني مستخدم البوابة. */
    private function accessRow(string $line): ?array
    {
        if (preg_match(self::ACCESS, $line, $m) !== 1) {
            return null;
        }

        $path = (string) strtok($m[4], '?');
        $status = (int) $m[5];
        if ($status < 400 || !$this->isPortalPath($path)) {
            return null;
        }

        $at = strtotime(str_replace('/', '-', $m[2])) ?: time();
        $code = ErrorSignature::code($m[3].' '.$this->pathTemplate($path).' '.$status);
        $row = $this->blankRow($code, 'server', $at);
        $row['severity'] = $status >= 500 ? 'حرج' : 'تنبيه أعمال';
        $row['title'] = $this->accessTitle($status);
        $row['detail'] = $m[3].' '.mb_substr($path, 0, 120).' → '.$status;
        $row['raw'] = mb_substr($line, 0, 400);
        $row['cause'] = $status >= 500
            ? 'PHP-FPM كسر الردّ؛ المستخدم يرى صفحة بيضاء أو 500.'
            : 'البوابة ردّت '.$status.'؛ غالبًا انتهاء جلسة أو صلاحية أو رفض رفع.';
        $row['status'] = $status;
        $row['ip'] = $m[1];
        $row['page'] = $path;

        return $row;
    }

    private function accessTitle(int $status): string
    {
        return [
            400 => 'طلب مرفوض من البوابة (400)',
            401 => 'انتهت جلسة المستخدم أو تُرفض هويته (401)',
            403 => 'ممنوع (403)',
            404 => 'مسار غير موجود (404)',
            408 => 'انقطع من العميل قبل الاكتمال (408)',
            413 => 'الرفع أكبر من حد nginx (413)',
            499 => 'انقطع من العميل قبل الاكتمال (499)',
            500 => 'خطأ داخلي 500 على مسار المستخدم',
            502 => 'PHP-FPM مغلق أو انهار (502)',
            503 => 'التطبيق في وضع صيانة أو مرفوض (503)',
            504 => 'timeout من nginx إلى FPM (504)',
        ][$status] ?? 'رمز HTTP '.$status.' على مسار المستخدم';
    }

    private function isPortalPath(string $path): bool
    {
        foreach (self::PORTAL_PREFIXES as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /** أرقام المسارات تتبدّل كل طلب؛ التوقيع يوحّدها حتى لا ينفجر عدد الصفوف. */
    private function pathTemplate(string $path): string
    {
        return preg_replace('#/\d{2,}#', '/{id}', $path) ?? $path;
    }

    /** سطر error.log → صف للعلل التي لها معنى للمستخدم. */
    private function nginxErrorRow(string $line): ?array
    {
        if (preg_match(self::NGINX_ERROR, $line, $m) !== 1) {
            return null;
        }
        if (preg_match('#(upstream|open\(\) failed|Permission denied|No such file|secondary source|BIO|SSL)#i', $line) !== 1) {
            return null;
        }

        $at = strtotime(str_replace('/', '-', $m[1])) ?: time();
        $body = (string) preg_replace('#^\S+ \S+ \[\w+\] \S+: (?:\*\d+ )?#', '', $line);
        $row = $this->blankRow(ErrorSignature::code(ErrorSignature::normalize($body)), 'server', $at);
        $row['severity'] = stripos($body, 'upstream') !== false ? 'حرج' : 'تنبيه أعمال';
        $row['title'] = 'nginx: '.$this->nginxErrorTitle($body);
        $row['detail'] = mb_substr(trim($body), 0, 180);
        $row['raw'] = mb_substr($line, 0, 400);
        $row['cause'] = $row['severity'] === 'حرج'
            ? 'PHP-FPM لم يرد في الوقت؛ المستخدم يرى 502/504.'
            : 'ملف أو صلاحية على القرص؛ غالبًا مجلد الرفع أو storage:link.';
        $row['ip'] = preg_match('#client: ([0-9.]+)#', $line, $c) === 1 ? $c[1] : '';

        return $row;
    }

    private function nginxErrorTitle(string $body): string
    {
        foreach ([
            'upstream timed out' => 'FPM لم يرد في الوقت',
            'connect() failed' => 'تعذّر الاتصال بـPHP-FPM',
            'primary script unknown' => 'SCRIPT_FILENAME غير معروف',
            'No such file or directory' => 'ملف غير موجود',
            'Permission denied' => 'صلاحية مرفوضة على القرص',
            'open()' => 'فشل فتح ملف',
        ] as $needle => $title) {
            if (stripos($body, $needle) !== false) {
                return $title;
            }
        }

        return 'خطأ في طبقة الويب';
    }

    /**
     * الطوابير المكسورة لا تظهر في لوغ FPM: مصدرها جدول failed_jobs.
     * مقيّد بالعائلة نفسها حتى لا يتعارض مع تبويب الخادم.
     */
    private function failedJobRows(array $filters): array
    {
        if (!Schema::hasTable('failed_jobs')) {
            return [];
        }
        if ($filters['source'] !== 'all' && $filters['source'] !== 'workers') {
            return [];
        }

        $columns = array_values(array_filter(
            ['id', 'queue', 'failed_at', 'exception'],
            static function ($column) {
                return Schema::hasColumn('failed_jobs', $column);
            }
        ));
        if ($columns === []) {
            return [];
        }

        try {
            $jobs = DB::table('failed_jobs')->orderByDesc('id')->limit(100)->get($columns);
        } catch (Throwable $e) {
            return [];
        }

        $rows = [];
        foreach ($jobs as $job) {
            $exception = (string) ($job->exception ?? '');
            $first = trim((string) strtok($exception."\n", "\n"));
            $at = strtotime((string) ($job->failed_at ?? 'now')) ?: time();
            $described = ErrorCatalog::describe($first, 'CRITICAL', 'workers');
            $row = $this->blankRow(ErrorSignature::code(ErrorSignature::normalize($first)), 'workers', $at);
            $row['severity'] = $described['severity'] === 'ضجيج' ? 'تنبيه أعمال' : $described['severity'];
            $row['title'] = 'مهمة فاشلة'.(empty($job->queue) ? '' : ' في طابور '.$job->queue);
            $row['detail'] = mb_substr($first, 0, 180);
            $row['cause'] = $described['cause'];
            $row['action'] = 'أصلح السبب ثم أعد المحاولة من سطر failed_jobs (زر إعادة في صفحة الطوابير أو `php artisan queue:retry <id>`).';
            $row['raw'] = mb_substr($exception, 0, 500);
            $row['extra'] = mb_substr($exception, 500, 1500);
            $row['known'] = $described['known'];
            $rows[] = $row;
        }

        return $rows;
    }

    /** الفلاتر تُطبَّق بعد التجميع حتى تبقى العدّادات مطابقة للشاشة. */
    private function filterRows(array $rows, array $filters): array
    {
        $from = (int) $filters['from'];
        $to = (int) $filters['to'];
        $q = trim((string) $filters['q']);

        return array_values(array_filter($rows, static function ($row) use ($filters, $from, $to, $q): bool {
            if ($row['when_ts'] < $from || $row['when_ts'] > $to) {
                return false;
            }
            if ($filters['severity'] !== 'all' && $row['severity'] !== $filters['severity']) {
                return false;
            }
            if ($filters['unknown_only'] && $row['identity'] !== '') {
                return false;
            }
            if ($q !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row['code'], $row['incident'], $row['identity'], $row['file_no'], $row['name'], $row['title'],
                ]), 'UTF-8');
                if (strpos($haystack, mb_strtolower($q, 'UTF-8')) === false) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** @return array{total:int,severity:array<string,int>,family:array<string,int>} */
    private function counts(array $rows): array
    {
        $counts = [
            'total' => 0,
            'severity' => array_fill_keys(ErrorCatalog::SEVERITIES, 0),
            'family' => array_fill_keys(array_keys($this->sources()), 0),
        ];

        foreach ($rows as $row) {
            $counts['total']++;
            $counts['severity'][$row['severity']] = ($counts['severity'][$row['severity']] ?? 0) + 1;
            $counts['family'][$row['family']] = ($counts['family'][$row['family']] ?? 0) + 1;
        }

        return $counts;
    }
}
```

`build()` يستدعيها كما في الخطوة 3: `array_merge($rows, $this->serverRows($filters, $notices, $bytesRead), $this->failedJobRows($filters))` — `serverRows` تُمرَّر بالمرجع لعدّاد البايت تمامًا مثل `$notices`.

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — كل حالات عائلات الخدمة خضراء

- [ ] **Step 5: Commit (معلّقة)**

```bash
git add app/Services/PortalDiagnosticsService.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "aggregate portal browser worker and server errors from live logs"
```

---

### Task 7: الطريق + الصلاحية + المتحكّم + الواجهة

**Files:**
- Create: `app/Http/Controllers/Admin/PortalDiagnosticsController.php`
- Create: `resources/views/admin/dashboard/portal-diagnostics/index.blade.php`
- Modify: `routes/admin.php` (النهاية)
- Modify: `resources/views/admin/dashboard/layout/sidebar.blade.php:70-76` وعنصر `أدوات النظام` بعد السطر 775
- Modify: `database/seeders/PermissionTableSeeder.php`
- Modify: `tests/Feature/PortalDiagnosticsTest.php`

**Interfaces:**
- Consumes: `PortalDiagnosticsService::report()`.
- Produces: أسماء مسار `admin.portal-diagnostics.index` و`admin.portal-diagnostics.export`.

- [ ] **Step 1: Write the failing tests**

```php
    public function test_page_requires_permission(): void
    {
        $this->createIdentitySchema();
        $this->seed('Database\Seeders\PermissionTableSeeder');
        $user = \App\Models\User::create(['name' => 'محايد', 'email' => 'plain@test', 'password' => bcrypt('x')]);

        $this->actingAs($user)->get(route('admin.portal-diagnostics.index'))->assertForbidden();
    }

    public function test_page_shows_name_and_identity_for_a_logged_error(): void
    {
        $this->createIdentitySchema();
        $this->seed('Database\Seeders\PermissionTableSeeder');
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '470545310',
            'data_first_name' => 'سارة', 'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمود', 'data_family_name' => 'العلي',
        ]);
        $this->writeLog('laravel.log', $this->noiseAndRealLines());

        $user = \App\Models\User::create(['name' => 'أدمن', 'email' => 'diag@test', 'password' => bcrypt('x')]);
        $user->givePermissionTo('أخطاء البوابة');

        $html = $this->actingAs($user)->get(route('admin.portal-diagnostics.index'))->assertOk()->getContent();

        $this->assertStringContainsString('E-', $html);
        $this->assertStringContainsString('R-A61F9F', $html);
        $this->assertStringContainsString('سارة أحمد محمود العلي', $html);
        $this->assertStringContainsString('470545310', $html);
    }
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=test_page_requires_permission`
Expected: FAIL — «Attempted to handle non existent scope/route» أو «The route admin.portal-diagnostics.index not found»

- [ ] **Step 3: الصلاحية والطريق**

في `database/seeders/PermissionTableSeeder.php` أضِف داخل مصفوفة `$permissions` (بعد مجموعة أدوات النظام):

```php
           'عرض قسم التشخيص',
           'أخطاء البوابة',
```

في نهاية `routes/admin.php`:

```php
/* ============================================================
 * تشخيص أخطاء البوابة /admin/portal-diagnostics — صلاحيات: admin.portal-diagnostics.*
 * قراءة لوغات الإنتاج فقط: لا كتابة، لا إصلاح، لا حذف.
 * ============================================================ */
Route::prefix('admin/portal-diagnostics')->group(function () {
    Route::get('/', [PortalDiagnosticsController::class, 'index'])
        ->middleware(['auth', 'permission:عرض قسم التشخيص|أخطاء البوابة'])
        ->name('admin.portal-diagnostics.index');

    Route::get('export', [PortalDiagnosticsController::class, 'export'])
        ->middleware(['auth', 'permission:عرض قسم التشخيص|أخطاء البوابة'])
        ->name('admin.portal-diagnostics.export');
});
```

مع `use App\Http\Controllers\Admin\PortalDiagnosticsController;` في أعلى الملف مع بقية الاستيرادات.

- [ ] **Step 4: المتحكّم**

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PortalDiagnosticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalDiagnosticsController extends Controller
{
    public function __construct(private PortalDiagnosticsService $service) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('admin.dashboard.portal-diagnostics.index', [
            'filters' => $filters,
            'report' => $this->service->report($filters, $request->boolean('fresh')),
            'families' => ['portal' => 'بوابة التسجيل والتحديث', 'browser' => 'متصفحات المستخدمين', 'workers' => 'الطوابير والعمال وفحص الوجوه', 'server' => 'الخادم (nginx)'],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->service->report($this->filters($request), $request->boolean('fresh'))['rows'];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('أخطاء البوابة');

        $headers = ['الوقت', 'رمز الحادثة', 'رمز الخطأ', 'العائلة', 'الخطورة', 'الخطأ', 'الاسم', 'رقم الهوية', 'رقم الملف', 'كيف عُرفت', 'HTTP', 'المضيف', 'التفصيل'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:M1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '009EF7']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $line = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['when'], $row['incident'], $row['code'], $row['family'], $row['severity'],
                $row['title'], $row['name'], $row['identity'], $row['file_no'], $row['identity_source'],
                $row['status'], $row['host'], $row['detail'],
            ], null, 'A'.$line);
            // الهوية تُحفظ نصًا: التنسيق الرقمي يُسقط الأصفار السابقة
            $sheet->getStyle('H'.$line)->getNumberFormat()->setFormatCode('@');
            $line++;
        }

        $name = 'portal-diagnostics-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function filters(Request $request): array
    {
        $from = strtotime((string) $request->query('from')) ?: (time() - 86400);
        $to = strtotime((string) $request->query('to')) ?: time();

        return [
            'from' => min($from, $to),
            'to' => max($from, $to),
            'source' => in_array((string) $request->query('source'), ['portal', 'browser', 'workers', 'server'], true)
                ? (string) $request->query('source') : 'all',
            'severity' => in_array((string) $request->query('severity'), ErrorCatalog::SEVERITIES, true)
                ? (string) $request->query('severity') : 'all',
            'unknown_only' => $request->boolean('unknown_only'),
            'q' => mb_substr(trim((string) $request->query('q')), 0, 60),
            'noise' => $request->boolean('noise'),
        ];
    }
}
```

(مع `use App\Support\PortalDiagnostics\ErrorCatalog;` في الأعلى.)

- [ ] **Step 5: الواجهة**

`resources/views/admin/dashboard/portal-diagnostics/index.blade.php` — `@extends('admin.dashboard.toolbars.index')` و`@section('content')`، بنفس قالب صفحة `attachment-audit`:

```blade
@php($query = array_diff_key(request()->query(), array_flip(['fresh'])))

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-6">
        <h1 class="h3 fw-bold"><i class="fas fa-stethoscope me-2 text-primary"></i>تشخيص أخطاء البوابة</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.portal-diagnostics.export', $query) }}" class="btn btn-light">
                <i class="fas fa-file-excel me-2"></i>تصدير XLSX
            </a>
            <a href="{{ route('admin.portal-diagnostics.index', $query + ['fresh' => 1]) }}" class="btn btn-light">
                <i class="fas fa-rotate me-2"></i>تحديث
            </a>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-light"><i class="fas fa-arrow-right me-2"></i>رجوع</a>
        </div>
    </div>

    <ul class="nav nav-tabs nav-line-tabs mb-4">
        @foreach(['all' => 'الكل'] + $families as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filters['source'] === $key ? 'active' : '' }}"
                   href="{{ route('admin.portal-diagnostics.index', $query + ['source' => $key]) }}">
                    {{ $label }}
                    @if($filters['source'] === 'all')
                        <span class="badge badge-light">{{ $key === 'all' ? $report['counts']['total'] : ($report['counts']['family'][$key] ?? 0) }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>

    <form method="get" class="row g-2 align-items-end mb-4">
        <input type="hidden" name="source" value="{{ $filters['source'] }}">
        <div class="col-md-2">
            <label class="form-label">من</label>
            <input type="datetime-local" name="from" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['from'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">إلى</label>
            <input type="datetime-local" name="to" class="form-control" value="{{ \Illuminate\Support\Carbon::createFromTimestamp($filters['to'])->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">الخطورة</label>
            <select name="severity" class="form-select">
                <option value="all">الكل</option>
                @foreach(\App\Support\PortalDiagnostics\ErrorCatalog::SEVERITIES as $severity)
                    <option value="{{ $severity }}" @selected($filters['severity'] === $severity)>{{ $severity }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">بحث برمز / هوية / رقم ملف / اسم</label>
            <input type="search" name="q" class="form-control" value="{{ $filters['q'] }}">
        </div>
        <div class="col-md-1 d-flex gap-2 align-items-center">
            <label class="form-check m-0">
                <input type="checkbox" class="form-check-input" name="noise" value="1" @checked($filters['noise'])>
                <span class="form-check-label">الضجيج</span>
            </label>
        </div>
        <div class="col-md-2">
            <label class="form-check">
                <input type="checkbox" class="form-check-input" name="unknown_only" value="1" @checked($filters['unknown_only'])>
                <span class="form-check-label">الهوية غير معروفة فقط</span>
            </label>
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-2"></i>تصفية</button>
        </div>
    </form>

    @if($report['truncated'])
        <div class="alert alert-warning">اقتُطعت النتائج عند {{ \App\Services\PortalDiagnosticsService::ROW_LIMIT }} صفًا — ضيّق النافذة أو العائلة.</div>
    @endif
    @foreach($report['notices'] as $notice)
        <div class="alert alert-secondary py-2">{{ $notice['text'] }}</div>
    @endforeach

    <div class="card">
        <div class="table-responsive">
            <table class="table table-row-bordered align-middle">
                <thead>
                <tr>
                    <th>الوقت</th><th>رمز الحادثة</th><th>رمز الخطأ</th><th>الخطأ</th>
                    <th>الاسم</th><th>الهوية</th><th>رقم الملف</th><th>الحالة</th><th>المضيف</th><th>العدد</th><th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($report['rows'] as $row)
                    <tr class="{{ $row['severity'] === 'حرج' ? 'table-danger' : ($row['severity'] === 'ضجيج' ? 'text-muted' : '') }}">
                        <td class="text-nowrap">{{ $row['when'] }}</td>
                        <td><code>{{ $row['incident'] ?: '—' }}</code></td>
                        <td><code>{{ $row['code'] }}</code></td>
                        <td>
                            {{ $row['title'] }}
                            <div class="fs-7 text-muted">{{ $row['detail'] }}</div>
                            <details class="mt-1">
                                <summary class="fs-7 text-primary">التفصيل (سطر اللوغ الخام)</summary>
                                <pre class="fs-7 text-muted mb-0 mt-1" style="white-space:pre-wrap;max-height:200px;overflow:auto">{{ $row['raw'] }}{{ $row['extra'] !== '' ? "\n".$row['extra'] : '' }}</pre>
                                @if($row['page'] !== '')
                                    <div class="fs-7 text-muted">{{ $row['page'] }} @if($row['upload_uid'] !== '')· {{ $row['upload_uid'] }} @endif</div>
                                @endif
                            </details>
                        </td>
                        <td>{{ $row['name'] ?: '—' }}</td>
                        <td>{{ $row['identity'] ?: '—' }}</td>
                        <td>{{ $row['file_no'] ?: '—' }}</td>
                        <td>{{ $row['status'] ?: '—' }}</td>
                        <td>{{ $row['host'] ?: '—' }}</td>
                        <td><span class="badge badge-light">{{ $row['count'] }}</span></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-light" onclick="navigator.clipboard.writeText('{{ $row['code'] }}{{ $row['incident'] ? ' '.$row['incident'] : '' }}')">
                                <i class="fas fa-copy"></i>
                            </button>
                            @if($row['data_id'])
                                <a class="btn btn-sm btn-light" title="سجل المكفول" target="_blank"
                                   href="{{ route('admin.records.management.show', ['id' => $row['data_id']]) }}">
                                    <i class="fas fa-folder-open"></i>
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="text-center py-6">
                            لا أخطاء في النافذة المختارة.
                            <div class="fs-7 text-muted mt-2">
                                قُرئت {{ number_format($report['bytes'] / 1024, 0) }} KiB من ذيل اللوغات.
                                وسّع النافذة من/إلى أو أطفئ «الهوية غير معروفة فقط» لعرض المزيد.
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
```

اسم المسار مُتحقَّق منه في المستودع: مجموعة `routes/admin.php:58` تحمل `as => admin.`، والسطران `:182` و`:342` يعرّفان `records.management.edit` و`records.management.show`، فالاسم النهائي `admin.records.management.show` كما تستخدمه `resources/views/admin/dashboard/component/_admin_records_table.blade.php:20`. المعرّف الذي يقبله المسار هو `Data->id` (وليس رقم الملف)، ولذلك يوفّره المحلّل في مفتاح `data_id`.

- [ ] **Step 6: عنصر القائمة**

في `sidebar.blade.php` تُضاف الصلاحتان إلى `$toolsSectionPermissions` (السطر 70) وإلى الحلف في `@canany` الفرعي، وعنصر داخل `أدوات النظام`:

```blade
                @canany(['عرض قسم التشخيص', 'أخطاء البوابة'])
                <div class="menu-item">
                    <a class="menu-link" href="{{ route('admin.portal-diagnostics.index') }}">
                        <span class="menu-bullet">
                            <i class="fas fa-stethoscope"></i>
                        </span>
                        <span class="menu-title"> تشخيص أخطاء البوابة </span>
                    </a>
                </div>
                @endcanany
```

- [ ] **Step 7: Run to verify pass**

Run: `php artisan test --filter=PortalDiagnosticsTest`
Expected: PASS — كل اختبارات الملف (مجمّع Tasks 1–7)

- [ ] **Step 8: Commit (معلّقة)**

```bash
git add routes/admin.php database/seeders/PermissionTableSeeder.php resources/views/admin/dashboard/layout/sidebar.blade.php app/Http/Controllers/Admin/PortalDiagnosticsController.php resources/views/admin/dashboard/portal-diagnostics/index.blade.php &&
git add -f tests/Feature/PortalDiagnosticsTest.php
git commit -m "add admin portal diagnostics page with named permission gate"
```

---

### Task 8: التحقق المحلي الحيّ (متصفح حقيقي)

**Files:**
- Modify مؤقتًا: `storage/logs/laravel.log` (سطر مكسور مضاف للتحمل، يُترك: اللوغ ليس شيفرة)

- [ ] **Step 1: شغّل الخادم المحلي**

```bash
php artisan serve --host=127.0.0.1 --port=8099
```

لا سكربت وسيط: الصفحة تُفتح بجلسة أدمن حقيقية لأن البوابة نفسها `auth` + صلاحية.

- [ ] **Step 2: افتح الصفحة بمتصفح حقيقي**

ادخل بملف تعريف الأدمن إلى `http://127.0.0.1:8099/admin/portal-diagnostics`، وجرّب الأربعة:
- التبويبات الأربعة (بوابة/متصفحات/عمال/خادم) — كل تبويب يعرض صفوفه وحده.
- بحث برمز `E-` منصف الشاشة، وبحث برقم هوية كامل.
- «الهوية غير معروفة فقط» ثم أطفئه — عدد الصفوف يتغيّر.
- «الضجيج» — تظهر سطور `PHP Deprecated`.

- [ ] **Step 3: صدّق رقم الحادثة عبر grep**

```bash
grep -o 'R-[0-9A-Fa-f]\{6\}' storage/logs/laravel.log | tail -3
```

المتوقع: كل رمز `R-` موجود في اللوغ يظهر في عمود «رمز الحادثة» عند البحث به في الصفحة (نفس النص، لا تحوير).

- [ ] **Step 4: أثبِت أن الصفحة لا تموت مع لوغ مكسور**

```bash
{ printf '['; date '+%Y-%m-%d %H:%M:%S'; printf '] production.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-TEST01","status":500
'; } >> storage/logs/laravel.log
```


ثم أعد تحميل الصفحة. المتوقع: `200` مع النتائج، لا `500`. إن ظهر استثناء، هذا فشل حقيقي يُصلَح قبل النشر ولا يُبرَّر.

- [ ] **Step 5: التصدير**

اضغط «تصدير XLSX» وافتح الملف: الأعمدة الثلاثة عشر بالعربية، ورقم الهوية نص (الأصفار السابقة محفوظة).

- [ ] **Step 6: سجّل النتيجة الحقيقية في التقرير**

يُكتب في رسالة التسليم: عدد صفوف كل عائلة، مثال واحد باسم وهوية صحيحين، وحجم اللوغات المقروء كما تعرضه الصفحة. إن تعذّر تشغيل MySQL محليًا (متقطّع في هذا الجهاز) يُقال ذلك صراحةً ويُعتمد على sqlite في الاختبارات الآلية فقط.

---

### Task 9: النشر والتحقق على الإنتاج (كل خطوة تحتاج «نعم» مستقلة)

- [ ] **Step 1:** بعد قول المالك «اعمل commit»: دفع `origin/adndoid-v2-edited`.
- [ ] **Step 2:** على السيرفر (SSH بنفس الأوامر الآمنة: `-o BatchMode=yes -o IdentitiesOnly=yes -o PreferredAuthentications=publickey`): `git fetch origin adndoid-v2-edited && git merge --ff-only FETCH_HEAD && php artisan view:clear && systemctl restart php8.4-fpm`.
- [ ] **Step 3:** `php artisan db:seed --class=PermissionTableSeeder --force` (لإنشاء الصلاحتين الجديدين) — كتابة في القاعدة، تحتاج نعمًا مستقلًا.
- [ ] **Step 4:** منح الصلاحتين لدور **بالاسم** لا بالمعرّف (`assignRole`/`givePermissionTo` عبر `env HOME=/tmp sudo -u www-data php /tmp/x.php` مع سكربت مؤقت يُحذف بعده).
- [ ] **Step 5:** تحقق حيّ: افتح الصفحة، وقارن عدد صفوف تبويب البوابة بعدّ grep:
  ```bash
  grep -c "رفض التسجيل العام" /var/www/html/alhayahorphans/storage/logs/laravel.log
  ```
  واطلب رفعًا يفشل عمدا برقم هوية صحيح ثم ابحث برمز الحادثة في الصفحة؛ المتوقع: صف واحد بالاسم والهوية.
- [ ] **Step 6:** وثّق في `project-server-ops.md` تاريخ النشر ورقم الـcommit.

---

## Self-Review ضد المواصفة

| بند في المواصفة | مهمة تغطّيه |
|---|---|
| §5 المكوّنات السبعة | 1، 2، 3، 4، 6، 7 |
| §6 عقد صف الخطأ | 6 (المفاتيح نفسها) |
| §7 التطبيع والرمز | 2 |
| §8 الكتالوج بـ22 صنفًا (أُضيف سطر إلغاء القصّ بعد قياس client_errors) | 3 |
| §9.1 الحقلان الخامان | 5 |
| §9.2–§9.5 السلّم/الاسم/التجميع/التغطية | 4 |
| §10 الواجهة والفلاتر والتصدير | 7 (التصدير في 7 خطوة 4) |
| §11 الميزانية، القائمة البيضاء، الكاش الآمن، البوابة | 1، 6، 7 |
| §12 حالات الاختبار الثلاث عشرة | 1 (8 — خمسة من §12 زائد ذيل الأرشيف وحدّ الرسالة وحدّ السياق)، 2 (19 — أربعة من §12 زائد: صيغة الرمز، ثبات UUID والذيل المبتور، اسم-الملف والمسار، التاريخ داخل النص، ترتيب الوسوم، حدّ الدمج، حدّ 160، وسلامة القصّ عند قوس غير JSON، ISO-8601، الوقت المجرد، JSON المتوسّط، ثبات الاسم مقابل المرفق، ترتيب المسار قبل الأسماء، مخطط URL، عوائدية التطبيع)، 3 (2 + 13 عيّنة مزوّد)، 4 (3)، 5 (2)، 6 (9)، 7 (2) |
| §13 النشر | 9 |
| §16 المؤجّلات | خارج النطاق عمدًا (مذكورة في §2 من المواصفة) |
