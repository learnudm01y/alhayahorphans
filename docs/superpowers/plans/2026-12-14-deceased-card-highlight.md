# تمييز بطاقات «هوية متوفى» — خطة التنفيذ

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** تلوين خلفية أي بطاقة أو صف أو صفّ Excel تظهر فيه هوية شخص متوفى، مع شارة عربية تشرح مصدر الوسم.

**Architecture:** طبقة ساكنة واحدة `App\Support\DeceasedIdentityIndex` (تطبيع + خريطة هوية⇒وسم + تدهور آمن عند تعذّر اتصال السجل المدني) تُغذّي ثلاث واجهات: كلاسات CSS في Blade، عمود خفي + `createdRow` في جداول Yajra، وتعبئة `Fill::FILL_SOLID` في PhpSpreadsheet مع عمود نصي بدل ذلك في CSV.

**Tech Stack:** Laravel 10، Yajra `laravel-datatables ^10.1`، `phpoffice/phpspreadsheet ^1.29` (1.30.6 مثبّتة)، Bootstrap/KeenThemes RTL، PHPUnit مع عزل sqlite `:memory:`.

**Spec:** [docs/superpowers/specs/2026-12-14-deceased-card-highlight-design.md](../specs/2026-12-14-deceased-card-highlight-design.md)

## Global Constraints

- **لا تعديل بلا اعتماد صريح من المالك لكل دفعة**؛ التوثيق وحده مستثنى لأنه معتمد.
- لا حزم جديدة: `composer.json` يبقى كما هو (يُمنع إضافة أي dependency).
- لا هجرة قاعدة بيانات ولا كتابة في أي جدول.
- نص الوسم عربي، ضمن `App\Support\DeceasedIdentityIndex::SOURCE_LABELS`: `الأب المتوفى` · `الأم المتوفاة` · `متوفى إضافي` · `قائمة الوفيات`.
- اللون المعتمد `#FDE8E8` (مطابق لسابقة [AttachmentAuditController.php:385](../../../app/Http/Controllers/AttachmentAuditController.php)).
- لا تغيير في بوابات التحقّق/الحفظ في بوابة الراعي (`prepareUpdateAttachmentUploads`, `validateRequiredAttachments`) ولا في منطق بطاقات المرفقات.
- تعديلات git ينفّذها المالك نفسه؛ خطوات «نقطة تسليم» أدناه تُعرض ولا تُنفّذ إلا بأمر صريح.
- أوامر الاختبار تُنفَّذ من جذر المستودع: `php artisan test --filter=<Name>`.
- لا إعادة بناء أصول المطلوبة: Vite يخصّ `layouts/app.blade.php` فقط. بعد النشر: `php artisan view:clear`.

## File Structure

| ملف | مسؤولية | يُنشأ في |
|---|---|---|
| `app/Support/DeceasedIdentityIndex.php` | تطبيع الهوية، بناء الخريطة (precise + cached)،اشتقاق كلاسات CSS | T1 |
| `tests/Feature/DeceasedIdentityIndexTest.php` | إثبات التطبيع والمصادر والأوسمة والتدهور والـmemoization | T1 |
| `public/css/deceased-highlight.css` | المتغير `-deceased-tint` وقواعد `.is-deceased` والشارة | T3 |
| `public/js/deceased-highlight.js` | `window.deceasedRowMarker(row)` | T3 |
| `tests/Feature/DeceasedHighlightAssetsTest.php` | الأصلان موجودان ويخدمهما الـ layout | T3 |
| `resources/views/admin/dashboard/toolbars/index.blade.php` | حقن الأصلين في الإدارة | T3 |
| `app/Http/Controllers/Admin/RecordsManagementEditController.php` | تجميع هويات الصفحة + تمرير `$deceasedLabels` | T4 |
| `resources/views/admin/dashboard/records_management/show.blade.php` | بطاقات المعيل/الأم الحيّة/الأفراد/الأب/الأم/الإضافيون + قالب JS | T4 |
| `app/DataTables/*.php` + `resources/views/**/index.blade.php` | وسم الهوية + `createdRow` | T5-T7 |
| `app/Support/DeceasedExportStyles.php` | تعبئة صف/خلية الهوية في xlsx | T10 |
| `mobile-app-v4/src/admin/*.html` | التلوين في حزمة الموبايل | T13 |

---

## الدفعة B1 — الطبقة الأساسية وبطاقة طلب التسجيل

### Task 1: `DeceasedIdentityIndex` (تطبيع + خريطة + كلاسات)

**Files:**
- Create: `app/Support/DeceasedIdentityIndex.php`
- Test: `tests/Feature/DeceasedIdentityIndexTest.php`

**Interfaces:**
- Consumes: جداول `dead_people(father_id, mother_id)`، `additional_deceased(person_id)` على الاتصال الافتراضي؛ `DeathRecord` (اتصال `civilregistry`، جدول `deaths_list`، حالة `متوفى`).
- Produces:
  - `normalize($identity): string` — قيمة مطبّعة أو `''`
  - `index(iterable $identities): array<string,string>` — خريطة هويات معروضة فقط
  - `fullLabels(): array<string,string>` — المجموعة كاملة (تُستخدم في J2/T10، تُبنى في T2)
  - `label($identity, array $labels): ?string`
  - `classes($identity, array $labels, string $base = ''): string`
  - `idClasses($identity, array $labels, string $base = 'info-value'): string`
  - `badge($identity, array $labels): string` — وسم `<span class="deceased-badge">…</span>` فارغ عند عدم المطابقة

- [x] **Step 1: كتابة اختبار فاشل للتطبيع**

```php
<?php

namespace Tests\Feature;

use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeceasedIdentityIndexTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/deceased-index-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array',
                'logging.default' => 'null', 'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_normalization_accepts_only_digit_runs_of_three_or_more(): void
    {
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize(' 123-456-789 '));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize('١٢٣٤٥٦٧٨٩'));
        $this->assertSame('123456789', DeceasedIdentityIndex::normalize("123\x{200F}456\x{200E}789"));
        $this->assertSame('', DeceasedIdentityIndex::normalize('0'));
        $this->assertSame('', DeceasedIdentityIndex::normalize(null));
        $this->assertSame('', DeceasedIdentityIndex::normalize('12'));
        $this->assertSame('', DeceasedIdentityIndex::normalize('A12345'));
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->isolatedStorage, true);
        parent::tearDown();
    }
}
```

- [x] **Step 2: تشغيله للتأكد من فشله**

Run: `php artisan test --filter=test_normalization_accepts_only_digit_runs_of_three_or_more`
Expected: FAIL — `Class "App\Support\DeceasedIdentityIndex" not found`

- [x] **Step 3: أقل تنفيذ ينجح**

```php
<?php

namespace App\Support;

final class DeceasedIdentityIndex
{
    /** @var array<string, string> مصدر => وسم ظاهر، والترتيب هو الأولوية */
    private const SOURCE_LABELS = [
        'father' => 'الأب المتوفى',
        'mother' => 'الأم المتوفاة',
        'additional' => 'متوفى إضافي',
        'deaths_list' => 'قائمة الوفيات',
    ];

    /** أرقام عربية وفارسية إلى لاتينية + حذف الفواصل وصفوف الاتجاه */
    public static function normalize($identity): string
    {
        $latin = strtr(trim((string) $identity), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $clean = preg_replace('/[\s\-\x{0640}\x{200B}\x{200E}\x{200F}]+/u', '', $latin);

        return preg_match('/^\d{3,}$/', (string) $clean) ? $clean : '';
    }
}
```

- [x] **Step 4: تشغيله للتأكد من نجاحه**

Run: `php artisan test --filter=test_normalization_accepts_only_digit_runs_of_three_or_more`
Expected: PASS

- [x] **Step 5: اختبار المصادر والأولوية (يفشل)**

```php
    private function schema(): void
    {
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
        });
    }

    public function test_index_labels_every_source_and_prefers_the_family_role(): void
    {
        $this->schema();
        DB::table('dead_people')->insert [['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => '4048002']];
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048003']);
        DB::connection('civilregistry')->table('deaths_list')->insert([
            ['identity_number' => '4048001', 'status' => 'متوفى'],
            ['identity_number' => '4048004', 'status' => 'متوفى'],
            ['identity_number' => '4048005', 'status' => 'حي'],
        ]);

        $labels = DeceasedIdentityIndex::index([
            '4048001', '4048002', '4048003', '4048004', '4048005', '4048006',
        ]);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048001', $labels));
        $this->assertSame('الأم المتوفاة', DeceasedIdentityIndex::label('4048002', $labels));
        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048003', $labels));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048004', $labels));
        $this->assertNull(DeceasedIdentityIndex::label('4048005', $labels), 'حي لا يوسم');
        $this->assertNull(DeceasedIdentityIndex::label('4048006', $labels));
        $this->assertCount(4, $labels, 'الخريطة لا تحمل هويات غير متوفاة');
    }
```

Run: `php artisan test --filter=test_index_labels_every_source_and_prefers_the_family_role`
Expected: FAIL — `Call to undefined method ...::index()`

> ملاحظة تنفيذية: إن شارك اتصالا sqlite قاعدة `:memory:` واحدة (ت พฤติกรรม Laravel عند تطابق الإعدادات)، فالجدولان يقيمان في نفس القاعدة ويظل الاختبار صحيحًا؛ لا تغيّر العزل لإجبار الانفصال.

- [x] **Step 6: تنفيذ `index()` ومساعدات الكلاس**

```php
    /** @var array<string, array<string, string>> مفتاح مجموعة الهويات => الخريطة */
    private static array $pageMemo = [];

    /**
     * خريطة لهويات معروضة فقط: whereIn لا pluck كامل، لأن deaths_list قد يكبر.
     *
     * @param iterable<mixed> $identities
     * @return array<string, string> هوية مطبّعة => وسم
     */
    public static function index(iterable $identities): array
    {
        $candidates = [];
        foreach ($identities as $identity) {
            $raw = trim((string) $identity);
            if ($raw === '') {
                continue;
            }
            // النيء والمرقّم كلاهما: العمود قد يخزّن «٤٠٤٨٠٠١» بينما تعرضه البطاقة «4048001»
            $candidates[$raw] = true;
            $key = self::normalize($raw);
            if ($key !== '') {
                $candidates[$key] = true;
            }
        }

        $ids = array_keys($candidates);
        if ($ids === []) {
            return [];
        }

        $memoKey = sha1(implode('|', $ids));
        if (isset(self::$pageMemo[$memoKey])) {
            return self::$pageMemo[$memoKey];
        }

        $map = [];
        self::collectFrom($map, $ids, 'dead_people', ['father_id' => 'father', 'mother_id' => 'mother']);
        self::collectFrom($map, $ids, 'additional_deceased', ['person_id' => 'additional']);
        self::collectDeathsList($map, $ids);

        return self::$pageMemo[$memoKey] = $map;
    }

    /**
     * عمود إضافي في الجدول يعني هجرة لم تُطبَّق على الإنتاج؛ نتجاهله بلا استثناء.
     *
     * @param array<string, string> $map
     */
    private static function collectFrom(array &$map, array $ids, string $table, array $columns): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column => $source) {
            if (!Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (DB::table($table)->whereIn($column, $ids)->pluck($column) as $value) {
                self::put($map, $value, $source);
            }
        }
    }

    /** @param array<string, string> $map */
    private static function collectDeathsList(array &$map, array $ids): void
    {
        try {
            $values = DeathRecord::query()->statusKey('dead')->whereIn('identity_number', $ids)->pluck('identity_number');
        } catch (\Throwable $exception) {
            Log::warning('DeceasedIdentityIndex: تعذّرت قراءة قائمة الوفيات، اكتُفيت بمصادر التطبيق', [
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        foreach ($values as $value) {
            self::put($map, $value, 'deaths_list');
        }
    }

    /** @param array<string, string> $map */
    private static function put(array &$map, $value, string $source): void
    {
        $key = self::normalize($value);

        if ($key !== '' && !isset($map[$key])) {
            $map[$key] = self::SOURCE_LABELS[$source] ?? $source;
        }
    }

    /** @param array<string, string> $labels */
    public static function label($identity, array $labels): ?string
    {
        return $labels[self::normalize($identity)] ?? null;
    }

    /** @param array<string, string> $labels */
    public static function classes($identity, array $labels, string $base = ''): string
    {
        return self::label($identity, $labels) === null ? $base : trim($base . ' is-deceased');
    }

    /** @param array<string, string> $labels */
    public static function idClasses($identity, array $labels, string $base = 'info-value'): string
    {
        return self::label($identity, $labels) === null ? $base : trim($base . ' deceased-id');
    }

    /** @param array<string, string> $labels */
    public static function badge($identity, array $labels): string
    {
        $label = self::label($identity, $labels);

        return $label === null ? '' : '<span class="deceased-badge">' . e($label) . '</span>';
    }
```

مع `use App\Models\DeathRecord; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Log; use Illuminate\Support\Facades\Schema;` أعلى الملف.

- [x] **Step 7: تشغيل الاختبارين**

Run: `php artisan test --filter=DeceasedIdentityIndexTest`
Expected: PASS (2)

- [x] **Step 8: اختبار «هوية غير موجودة لا تستعلم مرتين» + التدهور**

```php
    public function test_missing_deaths_list_connection_degrades_to_app_sources(): void
    {
        $this->schema();
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048009']);
        // لا صفوف deaths_list: الاتصال الأصلي قد يكون معطوبًا في التطوير، والمنطق يجب ألّا ينفجر

        $labels = DeceasedIdentityIndex::index(['4048009', '4048010']);

        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048009', $labels));
        $this->assertNull(DeceasedIdentityIndex::label('4048010', $labels));
    }

    public function test_broken_civil_registry_never_breaks_the_render(): void
    {
        $this->schema();
        DB::connection('civilregistry')->dropIfExists('deaths_list');

        $labels = DeceasedIdentityIndex::index(['4048009']);

        $this->assertSame([], $labels);
    }

    public function test_classes_and_badge_are_pure(): void
    {
        $labels = ['4048001' => 'الأب المتوفى'];

        $this->assertSame('card h-100 border-0', DeceasedIdentityIndex::classes('999', $labels, 'card h-100 border-0'));
        $this->assertSame('card h-100 border-0 is-deceased', DeceasedIdentityIndex::classes('4048001', $labels, 'card h-100 border-0'));
        $this->assertSame('info-value deceased-id', DeceasedIdentityIndex::idClasses('٤٠٤٨٠٠١', $labels));
        $this->assertStringContainsString('deceased-badge', DeceasedIdentityIndex::badge('4048001', $labels));
        $this->assertSame('', DeceasedIdentityIndex::badge('999', $labels));
    }
```

Run: `php artisan test --filter=DeceasedIdentityIndexTest`
Expected: PASS (5)

- [ ] **Step 9: نقطة تسليم git (بأمر المالك فقط)**

```bash
git add app/Support/DeceasedIdentityIndex.php tests/Feature/DeceasedIdentityIndexTest.php
git commit -m "feat(deaths): فهرس هويات المتوفين للتمييز البصري"
```

---

### Task 2: `fullLabels()` — نسخة كاملة مُخزَّنة لمرة، مع إبطال بعد الكتابة

**Files:**
- Modify: `app/Support/DeceasedIdentityIndex.php`
- Modify: `app/Http/Controllers/Admin/DeathsController.php:351` (بعد نجاح الاستيراد) و`:415` (بعد الحذف)
- Modify: `app/Services/DeathRegistryMergeService.php` (نهاية `run()` قبل `return`)
- Test: `tests/Feature/DeceasedIdentityIndexTest.php`

**Interfaces:**
- Consumes: نفس جداول T1.
- Produces: `fullLabels(): array<string,string>` · `invalidate(): void` · ثابت `CACHE_KEY = 'deceased_identity.full_labels'` · `CACHE_TTL = 600`

- [x] **Step 1: اختبار فاشل**

```php
    public function test_full_labels_load_once_and_invalidate_forces_reload(): void
    {
        $this->schema();
        DB::table('dead_people')->insert(['re_file_id' => '027691', 'father_id' => '4048100', 'mother_id' => null]);
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048101', 'status' => 'متوفى']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048100', DeceasedIdentityIndex::fullLabels()));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048101', DeceasedIdentityIndex::fullLabels()));

        DB::table('dead_people')->insert(['re_file_id' => '027692', 'father_id' => '4048102', 'mother_id' => null]);
        $this->assertNull(DeceasedIdentityIndex::label('4048102', DeceasedIdentityIndex::fullLabels()), 'النسخة مخزّنة حتى الإبطال');

        DeceasedIdentityIndex::invalidate();
        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048102', DeceasedIdentityIndex::fullLabels()));
    }
```

Run: `php artisan test --filter=test_full_labels_load_once_and_invalidate_forces_reload`
Expected: FAIL — `Call to undefined method ...::fullLabels()`

- [x] **Step 2: التنفيذ**

```php
    public const CACHE_KEY = 'deceased_identity.full_labels';

    private const CACHE_TTL = 600;

    /**
     * المجموعة كاملة للجداول والمُصدِّرات التي لا تعرف هويات صفحتها مسبقًا.
     * Yajra v10 لا يخطاف عام لتحويل الصفوف، فبديلها استعلام مصغّر لكل صف.
     *
     * @return array<string, string>
     */
    public static function fullLabels(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            $map = [];

            if (Schema::hasTable('dead_people')) {
                foreach (['father_id' => 'father', 'mother_id' => 'mother'] as $column => $source) {
                    if (Schema::hasColumn('dead_people', $column)) {
                        foreach (DB::table('dead_people')->pluck($column) as $value) {
                            self::put($map, $value, $source);
                        }
                    }
                }
            }

            if (Schema::hasTable('additional_deceased') && Schema::hasColumn('additional_deceased', 'person_id')) {
                foreach (DB::table('additional_deceased')->pluck('person_id') as $value) {
                    self::put($map, $value, 'additional');
                }
            }

            try {
                foreach (DeathRecord::query()->statusKey('dead')->pluck('identity_number') as $value) {
                    self::put($map, $value, 'deaths_list');
                }
            } catch (\Throwable $exception) {
                Log::warning('DeceasedIdentityIndex: قائمة الوفيات غير مقروءة، التلوين من مصادر التطبيق', [
                    'error' => $exception->getMessage(),
                ]);
            }

            return $map;
        });
    }

    public static function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
```

مع `use Illuminate\Support\Facades\Cache;`.

- [x] **Step 3: تشغيله**

Run: `php artisan test --filter=test_full_labels_load_once_and_invalidate_forces_reload`
Expected: PASS

- [x] **Step 4: إبطال الكاش في مواضع الكتابة**

في [DeathsController.php](../../../app/Http/Controllers/Admin/DeathsController.php) قبل `return redirect()->route('civil-registry.deaths.index')->with('success', $message . $report);` (سطر 351) وقبل `return redirect()->route('civil-registry.deaths.index')->with('success', 'تم حذف السجل');` (سطر 415):

```php
        \App\Support\DeceasedIdentityIndex::invalidate();
```

وفي `DeathRegistryMergeService::run()` قبل `return $stats;` الأخير:

```php
        DeceasedIdentityIndex::invalidate();
```

- [x] **Step 5: اختبار الإبطال بعد استيراد/دمج**

```php
    public function test_writing_deaths_rows_invalidates_the_cached_set(): void
    {
        $this->schema();
        DeceasedIdentityIndex::fullLabels();
        DB::connection('civilregistry')->table('deaths_list')->insert(['identity_number' => '4048200', 'status' => 'متوفى']);
        DeceasedIdentityIndex::invalidate();

        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048200', DeceasedIdentityIndex::fullLabels()));
    }
```

Run: `php artisan test --filter=DeceasedIdentityIndexTest`
Expected: PASS (7)

- [x] **Step 6: فحص صياغة PHP للملفات المعدّلة**

Run: `php -l app/Http/Controllers/Admin/DeathsController.php && php -l app/Services/DeathRegistryMergeService.php && php -l app/Support/DeceasedIdentityIndex.php`
Expected: `No syntax errors detected` ×3

- [ ] **Step 7: نقطة تسليم git (بأمر المالك)**

```bash
git add app/Support/DeceasedIdentityIndex.php app/Http/Controllers/Admin/DeathsController.php app/Services/DeathRegistryMergeService.php tests/Feature/DeceasedIdentityIndexTest.php
```

---

### Task 3: أصلَا CSS/JS وحقنهما في layout الإدارة

**Files:**
- Create: `public/css/deceased-highlight.css`
- Create: `public/js/deceased-highlight.js`
- Modify: `resources/views/admin/dashboard/toolbars/index.blade.php` (بعد السطر 47)
- Test: `tests/Feature/DeceasedHighlightAssetsTest.php`

**Interfaces:**
- Consumes: لا شيء.
- Produces: كلاسات `.is-deceased` / `span.deceased-id` / `.deceased-badge` + دالة `window.deceasedRowMarker(row)` + متغير `--deceased-tint`.

- [x] **Step 1: اختبار فاشل**

```php
<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Tests\TestCase;

class DeceasedHighlightAssetsTest extends TestCase
{
    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set(['logging.default' => 'null', 'cache.default' => 'array']);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_css_defines_the_approved_tint_and_row_rules(): void
    {
        $css = file_get_contents(public_path('css/deceased-highlight.css'));
        $this->assertNotFalse($css, 'ملف التلوين غير موجود');
        foreach (['--deceased-tint: #FDE8E8', '.is-deceased', 'tr.is-deceased > td', '.deceased-badge', 'span.deceased-id'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_js_marks_the_row_that_carries_a_deceased_identity(): void
    {
        $js = file_get_contents(public_path('js/deceased-highlight.js'));
        $this->assertNotFalse($js);
        $this->assertStringContainsString('deceasedRowMarker', $js);
        $this->assertStringContainsString("querySelector('.deceased-id')", $js);
        $this->assertStringContainsString("classList.add('is-deceased')", $js);
    }
}
```

Run: `php artisan test --filter=DeceasedHighlightAssetsTest`
Expected: FAIL — `ملف التلوين غير موجود`

- [x] **Step 2: إنشاء `public/css/deceased-highlight.css`**

```css
/* تمييز هوية متوفى — تُقرأ من App\Support\DeceasedIdentityIndex */
:root {
    --deceased-tint: #FDE8E8;
    --deceased-border: #f1aeb5;
    --deceased-ink: #842029;
}

.card.is-deceased,
.card-custom.is-deceased {
    background: var(--deceased-tint) !important;
    border-color: var(--deceased-border) !important;
}

/* table-striped في شاشة التسجيل يرسم خلفيته على td، فلا بد من !important هنا */
tr.is-deceased > td,
tr.is-deceased > th {
    background-color: var(--deceased-tint) !important;
}

span.deceased-id {
    color: var(--deceased-ink);
    font-weight: 700;
    border-bottom: 1px dashed var(--deceased-border);
}

.deceased-badge {
    display: inline-block;
    margin-inline-start: .4rem;
    padding: 1px .5rem;
    border: 1px solid var(--deceased-border);
    border-radius: 999px;
    background: #fff;
    color: var(--deceased-ink);
    font-size: .75rem;
    font-weight: 700;
    line-height: 1.6;
}
```

- [x] **Step 3: إنشاء `public/js/deceased-highlight.js`**

```js
// يناديها Yajra من خيار createdRow. الاسم لا يمرّر خامًا إلا كنص يبدأ بـ function
// (Yajra\DataTables\Utilities\Helper::isJavascript)، لذلك تُكتب دالة مجهولة في كل جدول.
window.deceasedRowMarker = function (row) {
    if (row && row.querySelector && row.querySelector('.deceased-id')) {
        row.classList.add('is-deceased');
    }
};
```

- [x] **Step 4: تشغيل الاختبار**

Run: `php artisan test --filter=DeceasedHighlightAssetsTest`
Expected: PASS (2)

- [x] **Step 5: حقن الأصلين في layout الإدارة**

بعد السطر 47 في [toolbars/index.blade.php](../../../resources/views/admin/dashboard/toolbars/index.blade.php)، وبنفس نمط `profile-search-suggestions.css`:

```blade
    <link href="{{ asset('css/deceased-highlight.css') }}?v={{ filemtime(public_path('css/deceased-highlight.css')) }}" rel="stylesheet" type="text/css" />
    <script src="{{ asset('js/deceased-highlight.js') }}?v={{ filemtime(public_path('js/deceased-highlight.js')) }}"></script>
```

- [x] **Step 6: اختبار الحقن**

```php
    public function test_admin_layout_loads_both_assets(): void
    {
        $blade = file_get_contents(resource_path('views/admin/dashboard/toolbars/index.blade.php'));
        $this->assertStringContainsString('css/deceased-highlight.css', $blade);
        $this->assertStringContainsString('js/deceased-highlight.js', $blade);
    }
```

Run: `php artisan test --filter=DeceasedHighlightAssetsTest`
Expected: PASS (3)

- [ ] **Step 7: نقطة تسليم git (بأمر المالك)**

---

### Task 4: تلوين بطاقات صفحة طلب التسجيل

**Files:**
- Modify: `app/Http/Controllers/Admin/RecordsManagementEditController.php:271-306`
- Modify: `resources/views/admin/dashboard/records_management/show.blade.php` (الأسطر 225/259، 361/373، 614/619، 733/737، 791/795، 855/865، 1226-1233)
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

**Interfaces:**
- Consumes: `DeceasedIdentityIndex::index/label/classes/idClasses/badge` (T1).
- Produces: متغيّر view جديد `array $deceasedLabels` داخل `admin.dashboard.records_management.show` — تعتمد عليه B3 حين تُستعمل نفس الأسماء.

- [x] **Step 1: اختبار فاشل — هويات البطاقات تُجمَع وتُوسَم**

لا تُستدعى `show()` كاملة في الاختبار (تحتاج 15 جدولًا وتُصيّر 1300 سطر Blade)؛ بدلًا من ذلك تُفصل التجميع في دالة عامة واحدة يختبرها الاختبار مباشرةً، وتناديها `show()`.

```php
<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RecordsManagementEditController;
use App\Models\Data;
use App\Models\DeadPepole;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeceasedCardHighlightTest extends TestCase
{
    private string $isolatedStorage;

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $this->isolatedStorage = sys_get_temp_dir() . '/deceased-card-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $directory) {
            (new Filesystem)->makeDirectory($this->isolatedStorage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($this->isolatedStorage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections' => $connections,
                'cache.default' => 'array', 'session.driver' => 'array',
                'logging.default' => 'null', 'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function schema(): void
    {
        Schema::create('data', function (Blueprint $table) {
            $table->id();
            $table->string('file_id_number')->nullable();
            $table->bigInteger('data_id_number')->nullable();
            $table->timestamps();
        });
        Schema::create('dead_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('father_id')->nullable();
            $table->string('mother_id')->nullable();
        });
        Schema::create('additional_deceased', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::create('re_people', function (Blueprint $table) {
            $table->id();
            $table->string('re_file_id')->nullable();
            $table->string('person_id')->nullable();
        });
        Schema::connection('civilregistry')->create('deaths_list', function (Blueprint $table) {
            $table->id();
            $table->string('identity_number')->nullable();
            $table->string('status')->nullable();
        });
    }

    public function test_labels_cover_every_card_on_the_show_page(): void
    {
        $this->schema();
        $data = Data::create(['id' => 1, 'file_id_number' => '027691', 'data_id_number' => 4048005]);
        DeadPepole::create(['re_file_id' => '027691', 'father_id' => '4048001', 'mother_id' => '4048002']);
        DB::table('additional_deceased')->insert(['re_file_id' => '027691', 'person_id' => '4048003']);
        DB::table('re_people')->insert(['re_file_id' => '027691', 'person_id' => '4048004']);
        DB::connection('civilregistry')->table('deaths_list')->insert([
            ['identity_number' => '4048004', 'status' => 'متوفى'],
            ['identity_number' => '4048006', 'status' => 'متوفى'],
        ]);

        $data->load('deadPepole', 'rePeople');
        // هويات إضافية لا يحملها السجل نفسه: متوفون إضافيون + أفراد + الأم الحيّة
        $labels = (new RecordsManagementEditController)->deceasedLabelsFor($data, ['4048003', '4048004', '4048006']);

        $this->assertSame('الأب المتوفى', DeceasedIdentityIndex::label('4048001', $labels));
        $this->assertSame('الأم المتوفاة', DeceasedIdentityIndex::label('4048002', $labels));
        $this->assertSame('متوفى إضافي', DeceasedIdentityIndex::label('4048003', $labels));
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048004', $labels), 'فرد أسرة من قائمة الوفيات');
        $this->assertNull(DeceasedIdentityIndex::label('4048005', $labels), 'المعيل الحي لا يوسم');
        $this->assertSame('قائمة الوفيات', DeceasedIdentityIndex::label('4048006', $labels), 'تناقض بيانات هو بالضبط ما تكشفه الميزة');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->isolatedStorage, true);
        parent::tearDown();
    }
}
```

Run: `php artisan test --filter=DeceasedCardHighlightTest`
Expected: FAIL — `Call to undefined method App\Http\Controllers\Admin\RecordsManagementEditController::deceasedLabelsFor()`

- [x] **Step 2: دالة التجميع في المتحكّم + استدعاؤها**

السطر 259 في [RecordsManagementEditController.php:259](../../../app/Http/Controllers/Admin/RecordsManagementEditController.php) يقرأ `$livingMotherFields->get('field_living_mother_id')?->field_value` (مجموعة مفاتيح، ليست مصفوفة) — فنلتزم نفس القراءة. دالة جديدة عامة في نفس الصنف:

```php
    /**
     * وسوم هويات المتوفين لكل بطاقات صفحة العرض: المعيل، الأب، الأم، المتوفون الإضافيون،
     * أفراد الأسرة، والأم الحيّة — فالتناقض بين «حيّة» و«قائمة الوفيات» هو المقصود بالكشف.
     *
     * @param iterable<mixed> $extraIdentities
     * @return array<string, string>
     */
    public function deceasedLabelsFor(Data $data, iterable $extraIdentities): array
    {
        $identities = collect([$data->data_id_number])
            ->push($data->deadPepole?->father_id)
            ->push($data->deadPepole?->mother_id)
            ->merge($extraIdentities)
            ->filter(fn ($identity) => trim((string) $identity) !== '')
            ->all();

        return DeceasedIdentityIndex::index($identities);
    }
```

وفي `show()` (الدالة من السطر 141) قبل `return view(...)` عند السطر 306:

```php
        $deceasedLabels = $this->deceasedLabelsFor(
            $data,
            $additionalDeceased->pluck('person_id')
                ->merge($data->rePeople?->pluck('person_id') ?? [])
                ->push($livingMotherFields->get('field_living_mother_id')?->field_value)
        );
```

ثم `'deceasedLabels'` إلى `compact([...])`، مع `use App\Support\DeceasedIdentityIndex;` أعلى الملف.

- [x] **Step 3: بطاقة المعيل (الرأس) — سطر 225 و259**

```blade
<div class="{{ \App\Support\DeceasedIdentityIndex::classes($data->data_id_number, $deceasedLabels, 'card card-custom p-3 mb-4') }}">
```

وسطر الهوية 259:

```blade
<span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($data->data_id_number, $deceasedLabels, 'info-value') }}" style="display:inline-block; font-size:1.25rem;">{{ $data->data_id_number }}{!! \App\Support\DeceasedIdentityIndex::badge($data->data_id_number, $deceasedLabels) !!}</span>
```

- [x] **Step 4: بطاقة الأم الحيّة — سطر 361 (وقيمتها في `livingMotherFields`)**

قبل `<div class="card" style="border-right: 4px solid #17a2b8; ...">` عرّف مرة واحدة داخل نفس الـ`@if`:

```blade
@php $liveMotherIdentity = $livingMotherFields->get('field_living_mother_id')?->field_value; @endphp
<div class="card {{ \App\Support\DeceasedIdentityIndex::classes($liveMotherIdentity, $deceasedLabels) }}" style="border-right: 4px solid #17a2b8; background: #f8f9fa;">
```

- [x] **Step 5: بطاقة الفرد — سطر 614 و619**

```blade
<div class="{{ \App\Support\DeceasedIdentityIndex::classes($member->person_id, $deceasedLabels, 'card h-100 shadow-sm border-0') }}">
```
```blade
<div class="info-label mb-1">رقم الهوية: <span class="{{ \App\Support\DeceasedIdentityIndex::idClasses($member->person_id, $deceasedLabels) }}">{{ $member->person_id ?? '-' }}{!! \App\Support\DeceasedIdentityIndex::badge($member->person_id, $deceasedLabels) !!}</span></div>
```

- [x] **Step 6: بطاقات الأب (733/737) والأم (791/795) والمتوفين الإضافيين (855/865)**

نفس النمط بثلاثة متغيّرات: `$data->deadPepole->father_id`، `$data->deadPepole->mother_id`، `$adDeceased->person_id`. لبطاقة الإضافيين تُحفَظ الحدود الحالية:

```blade
<div class="{{ \App\Support\DeceasedIdentityIndex::classes($adDeceased->person_id, $deceasedLabels, 'card h-100 shadow-sm border border-danger-subtle') }}">
```

- [x] **Step 7: قالب البطاقة المولّد بـ JS (الأسطر 1226-1233)**

أعلى كتلة `<script>` أضِف الخريطة، وداخل القالب:

```blade
const DECEASED_LABELS = @json($deceasedLabels);
```
```js
const label = DECEASED_LABELS[String(sponsorship.identity_number).replace(/[^\d]/g, '')] || '';
// ...ثم داخل div البطاقة:
`<div class="card mb-3${label ? ' is-deceased' : ''}" style="border: 2px solid ${roleColor}; border-radius: 10px; ${label ? '' : 'background: #f8f9fa;'}">`
```

وسطر الهوية داخل القالب يلفّها بـ`<span class="deceased-id">` عند وجود `label`، مع شارة `label`.

- [x] **Step 8: فحص ترجمة Blade ثم تشغيل الاختبار**

Run: `php artisan view:clear && php artisan test --filter=DeceasedCardHighlightTest`
Expected: PASS

- [ ] **Step 9: فحص بصري حقيقي (معيار القبول الفعلي)**

شغّل `php artisan serve` وافتح صفحة طلب فيه أب متوفٍ؛ المطلوب: خلفية `#FDE8E8` على بطاقة الأب وشارة «الأب المتوفى»، وصفحة طلب سليم بلا أي تلوين. هذا هو الدليل الوحيد على تنسيق الشاشة — اختبارات PHPUnit لا تُثبت الشكل.

- [ ] **Step 10: نقطة تسليم git (بأمر المالك) — إغلاق B1**

---

## سجل تنفيذ B1 (14-12-2026) — ما تغيّر عن الخطة

نُفِّذت المهام 1–4، والنتيجة: `DeceasedIdentityIndexTest` (10) + `DeceasedHighlightAssetsTest` (3) + `DeceasedCardHighlightTest` (5) = 18 اختبارًا أخضر، مع بقاء `DeathRegistryMergeTest` (14) و`RecordTimestampsTest` وغيرها خضرًا.

| # | الخطة | ما نُفِّذ | السبب |
|---|-------|----------|-------|
| 1 | `fullLabels()` تقرأ بجلب العمود كاملًا | `chunkById(5000)` مع `select(['id', $column])` | جلب العمود وحده يرمي `RuntimeException: the [id] column is not present in the query result`؛ والقطع أخف ذاكرةً على جداول كبيرة |
| 2 | `invalidate()` = `Cache::forget` فقط | يفرّغ كذلك ذاكرة الطلب | بعد استيراد وفيات في نفس الطلب يجب ألّا تُعاد خريطة قديمة |
| 3 | ذاكرة الخريطة `static` بلا وسيط | الذاكرة تخصّ نسخة التطبيق (`Container::getInstance()`) وتُفرَّغ عند تغيّرها | اختباران مختلفان لهما نفس مجموعة الهويات كان تسرّبت نتائج أحدهما إلى الآخر؛ ومع FPM النسخة = الطلب |
| 4 | إبطال بعد `return redirect()` في الاستيراد والحذف | إبطال واحد قبل فرعَي JSON وredirect في الاستيراد + إبطال بعد `$death->delete()` | مسار `expectsJson()` كان يهرب من الإبطال |
| 5 | `deceasedLabelsFor($data, $extras)` تمرّر أفراد الأسرة كوسيط | `rePeople` تُقرأ من العلاقة داخل الدالة | `show()` حمّلتها مسبقًا بـ`with`، فلا استعلام إضافي ولا تكرار وسائط |
| 6 | كاشف الاختبار يفترض أن هوية مخزّنة بشرطة تُطابق | اختباران: المخزَّن نظيف/المعروض بشرطة يُطابق، والمخزَّن بشرطة لا يُطابق | `DeathsController:170` يرفض غير `^\d+$` عند الاستيراد و`DeathRegistryMergeService:296` يرفضه عند الدمج، و`dead_people.father_id` عمود `integer` — فالتخزين بشرطة حالة تاريخية نظرية. موثّق في §4 من المواصفة |
| 7 | لا اختبار تجزئة للقالب | `test_father_card_html_carries_the_tint_and_badge` بترجمة مقطع بطاقة الأب عبر `Blade::render` (نفس نمط `RecordTimestampsTest:232`) | يثبت أن الصنف والشارة تخرجان في HTML فعلًا |

**لم يُنفَّذ بعد من B1:** الفحص البصري في متصفح حقيقي (Step 9) — قاعدة التطبيق غير متصلة محليًا (`SQLSTATE[HY000] 2002`)، فيُنفَّذ عند التشغيل على خادم فيه بيانات. وخطوات git (Step 7/10) بأمر المالك.

---

## الدفعة B2 — جداول DataTables

### Task 5: شاشة عرض التسجيل

**Files:**
- Modify: `app/DataTables/RecordsManagementeDataTable.php` (عمود `data_id_number` عند السطر 176، ومنطقة `editColumn`/`rawColumns` عند 100-115)
- Modify: `resources/views/admin/dashboard/records_management/index.blade.php:88`
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

**Interfaces:**
- Consumes: `DeceasedIdentityIndex::fullLabels()` (T2) و`idClasses()` (T1)، `window.deceasedRowMarker` (T3).
- Produces: عمود خفي `deceased_label` في حمولة الجدول + `is-deceased` على `<tr>`.

- [x] **Step 1: اختبار فاشل على مخرجات الجدول**

```php
    public function test_records_datatable_marks_deceased_identity_cells(): void
    {
        $this->seedSingleRecord();
        $html = (new RecordsManagementeDataTable)->ajax()->toArray()['data'][0];

        $this->assertStringContainsString('deceased-id', $html['data_id_number']);
    }
```

Expected: FAIL — لا يوجد `editColumn` للـ عمود.

- [x] **Step 2: تنفيذ وسم الخلية**

في `ajax()` بعد سلسلة الأعمدة:

```php
            ->editColumn('data_id_number', function ($row) {
                $labels = DeceasedIdentityIndex::fullLabels();
                $label = DeceasedIdentityIndex::label($row->data_id_number, $labels);
                $value = e($row->data_id_number ?: '-');

                return $label === null
                    ? $value
                    : '<span class="' . DeceasedIdentityIndex::idClasses($row->data_id_number, $labels) . '" title="' . e($label) . '">' . $value . DeceasedIdentityIndex::badge($row->data_id_number, $labels) . '</span>';
            })
```

وأضِف `data_id_number` إلى قائمة `->rawColumns([...])` عند السطر 107، وإلا يظهر HTML كنصّ.

- [x] **Step 3: `createdRow` في الواجهة**

```blade
{!! $dataTable->table(['class'=>'table table-bordered table-striped text-center align-middle w-100', 'createdRow' => 'function (row, data, dataIndex) { window.deceasedRowMarker && window.deceasedRowMarker(row); }'], true) !!}
```

- [ ] **Step 4: تشغيل الاختبارات + فحص بصري**

Run: `php artisan test --filter=DeceasedCardHighlightTest`
Expected: PASS

- [ ] **Step 5: نقطة تسليم git**

---

### Task 6: شاشة عرض الكفالات (كل التبويبات)

**Files:**
- Modify: `app/DataTables/SponsorshipsDataTable.php` (`:352` قائمة `rawColumns`، `:568` عمود `identity_number`، وعمود هوية المعيل)
- Modify: `resources/views/admin/dashboard/sponsorships/index.blade.php:132`، `sponsorships/sponsored.blade.php:362`، `sponsorships/unsponsored.blade.php`
- Modify: `app/DataTables/UnifiedPeopleDataTable.php:286` (عمود `identity_number`)
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

- [x] **Step 1: اختبار فاشل** — نفس اختبار T5 لكن على `SponsorshipsDataTable`، ويتوقّع `deceased-id` في `identity_number` و`guardian_identity_number`.
- [x] **Step 2: نفس نمط `editColumn` لعمودَي الهوية** في `SponsorshipsDataTable` (كود حرفي كما في T5-Step 2 مع استبدال `data_id_number` باسم العمود)، وإضافة العمودين إلى `rawColumns` عند `:352`.
- [x] **Step 3: وسم `identity_number` في `UnifiedPeopleDataTable`** بنفس النمط + إضافة العمود إلى `rawColumns` الخاص به.
- [x] **Step 4: خيار `createdRow` في الواجهات الثلاث** (index/sponsored/unsponsored) بنفس نص T5-Step 3.
- [ ] **Step 5: تشغيل الاختبارات + فحص بصري على التبويبات الثلاثة** — Expected: PASS.
- [ ] **Step 6: نقطة تسليم git**

---

### Task 7: بقية جداول الموقع

**Files:**
- Modify: `app/DataTables/DeathsDataTable.php:93` · `app/DataTables/PersonsDataTable.php:34-36,116` · `app/DataTables/ManageTheUserRequestDataTable.php:106` · `resources/views/admin/dashboard/civil_registry/index.blade.php` (يملك `rowClass='table-info fw-bold'` عند ~1121) · `resources/views/admin/dashboard/records_management/searchOnRecords.blade.php` + `search_modal_content.blade.php:55,99-105`
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

- [x] **Step 1: اختبار لكل جدول يوسم هويته** — نمط T5-Step 1 مع اسم الجدول والعمود.
- [x] **Step 2: تطبيق نمط `editColumn` + `rawColumns` + `createdRow`** على كل جدول من القائمة. ملاحظة: `PersonsDataTable`/`civil_registry` يعملان على اتصال `civilregistry` وقيمتها `CI_ID_NUM`؛ لا تلوين مزدوج مع `table-info` القائم — تُمرَّر `createdRow` التي تضيف الصنف فقط، وقاعدة CSS تتغلب بـ`!important`.
- [x] **Step 3: نتائج البحث الشامل (`searchOnRecords`)** — الحقن في `SearchOnRecordsController.php:33,38` عبر `fullLabels()` وإضافة الكلاس في `search_modal_content.blade.php`.
- [ ] **Step 4: تشغيل كل الاختبارات + فحص بصري** — Expected: PASS.
- [ ] **Step 5: نقطة تسليم git — إغلاق B2**

---

## سجل تنفيذ B2 (14-12-2026) — ما تغيّر عن الخطة

نُفِّذت المهام 5–7 على سبعة جداول: `RecordsManagementeDataTable`، `SponsorshipsDataTable` (هوية المكفول + هوية المعيل + هوية صاحب الحساب)، `UnifiedPeopleDataTable`، `DeathsDataTable`، `PersonsDataTable`، `ManageTheUserRequestDataTable`، ونتائج البحث الشامل. النتيجة: 26 اختبارًا أخضر في الثلاث حزم (`DeceasedIdentityIndexTest` 13 + `DeceasedCardHighlightTest` 10 + `DeceasedHighlightAssetsTest` 3)، وبقيت `DeathRegistryMergeTest` و`RecordTimestampsTest` خضرًا.

| # | الخطة | ما نُفِّذ | السبب |
|---|-------|----------|-------|
| 1 | `createdRow` في قوالب الواجهات (`index.blade.php:88` وغيرها) | أُدرجت في `html()->parameters([...])` داخل كل صنف DataTable | نفس الأثر في ملف واحد لكل جدول بدل أربعة قوالب؛ والصنف هو مالك إعداد الجدول |
| 2 | «عمود خفي `deceased_label` في حمولة الجدول» (T5 Interfaces) | لا عمود إضافي؛ الوسم داخل HTML الخلية و`createdRow` يبحث عن `.deceased-id` | `cell()` يخرج الصنف والشارة معًا، فعمود وسطي في الحمولة تكرار لا يقرأه أحد |
| 3 | عمودا هوية في `SponsorshipsDataTable` | ثلاثة: `identity_number`، `guardian_identity`، `account_holder_id` | `account_holder_id` يعرض `person_owner_identity_number` من `guardian_bank_accounts` (سطر 266)، وهو رقم هوية فعلي ظاهر للمستخدم |
| 4 | تعديل `civil_registry/index.blade.php` عند `rowClass='table-info fw-bold'` (~1121) | لم يُمَسّ | الجدول هناك شجرة عائلية تُبنى من `persons.CI_DEAD_DT`، والمواصفة استثنته صراحةً من مصادر الوفاة؛ وحالته تُعرض أصلًا بشارة «متوفي/حي» فاصلة. الجدول الرئيسي في نفس الشاشة (`PersonsDataTable`) موصول بالكامل |
| 5 | تعديل `CI_DEAD_DT` في `PersonsDataTable:34-36` | بقي كما هو | نفس السبب: مصدر غير معتمد، وشاشته تعرض حالته صراحة |
| 6 | `rawColumns` كشرط لعرض HTML | أُضيفت دفاعيًا، لكن HTML كان سيُعرض بدونها | في Yajra v10 التهريب اختيارى: `DataProcessor:99` يقرأ `columnDef['escape']` وهو فارغ ما لم تُنادَ `escapeColumns()` (الإعداد `escape => '*'` غير مقروء من الكود)، و`PersonsDataTable` كان يخرج أزراره HTML قبل هذا العمل. الحماية الحقيقية من XSS هي `e()` داخل `cell()` |
| 7 | اقتراحات البحث (`getSearchSuggestions`) تُوصل بالوسم | لا شيء | ترجع `SearchService:460` قائمة نصوص مجرّدة (`array of string`) لا سجلات، فلا كيان لكل هوية يُلوَّن فوقه؛ مبدّد نتائج البحث (`search-results.js`) موصول بالـ `deceased_label` |
| 8 | `fullLabels()` لنتائج البحث | `DeceasedIdentityIndex::index()` على هويات صفحة النتائج فقط | البحث مُرحَّل (≤100 صف) فلا داعي لقراءة فهرس الوفيات الكامل لكل ضغطة، والنتيجة تبقى خارج كاش `SearchService` لأن الوسم يُضاف في المتتحكم بعده |

**لم يُنفَّذ بعد من B2:** الفحص البصري في متصفح حقيقي على السبعة جداول (Task 5 Step 4 / Task 6 Step 5 / Task 7 Step 4) — MySQL محليًا مرفوضة (`SQLSTATE[HY000] 2002`)، وثلاثة اختبارات قائمة تستخدم `RefreshDatabase` تفشل لنفس السبب البيئي لا للتغيير (`LivingMotherRegistrationTest`, `WhatsAppRegistrationFlowTest`, `WhatsAppRegistrationSaveTest`). وخطوات git بأمر المالك.

---

## الدفعة B3 — بوابة الراعي والتسجيل العام والتقارير

### Task 8: صفحة تحديث بيانات المكفول

**Files:**
- Modify: `app/Http/Controllers/Users/ShowGeneralRegisrationController.php` (مكان بناء بطاقات الأفراد/المتوفين للعرض)
- Modify: `resources/views/user/dashboard/component/generalRegisrationIndex.blade.php:101-106,1322,1345,3613`
- Modify: `resources/views/user/dashboard/component/partials/old-data-view.blade.php:2-15`
- Modify: الـ layout الخاص بالبوابة (حيث تُحقن أصول `user/`) لإضافة `css/deceased-highlight.css`
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

- [x] **Step 1: اختبار أن الواجهة تستلم `deceasedLabels`** — استدعاء دالة عرض البوابة نفسها على سجل مُهيَّأ بنفس صفوف `seedSingleRecord()`، والتأكّد أن `label('4048001', $labels)` يرجع الوسم.
- [x] **Step 2: تمرير `$deceasedLabels = DeceasedIdentityIndex::index($identities)`** من المتحكّم، بنفس فكرة T4-Step 2 (هويات المعيل + الأفراد + المتوفون).
- [x] **Step 3: تطبيق `classes()`/`idClasses()`/`badge()` على `.family-member-card` (سطر 1322 و1345) وقالب `addFamilyMember()` JS (سطر ~3613) و`old-data-view.blade.php`.** القاعدة الموجودة `.family-member-card{background:#f8f9fa}` تحتاج `!important` في كلاس `.is-deceased` (موجودة أصلًا في css T3).
- [x] **Step 4: لا مساس** بسلسلة المرفقات (`prepareUpdateAttachmentUploads`, `validateRequiredAttachments`, `motherIsAlive`) — مراجعة diff قبل التشغيل.
- [ ] **Step 5: فحص بصري على ملف حقيقي من البوابة + تشغيل الاختبارات** — Expected: PASS.
- [ ] **Step 6: نقطة تسليم git**

### Task 9: التسجيل العام + المعاينة + PDF

**Files:**
- Modify: `resources/views/user/generalRegistration/component/{baseTap,familyMember,deceased}.blade.php` (سطور الهوية 231، 61، 27-30/96-101/181-191/336-345)
- Modify: `resources/views/user/generalRegistration/javascript/showInsertedData.blade.php:205-228`
- Modify: الـ layout العام لإضافة `css/deceased-highlight.css`
- Modify: `resources/views/user/dashboard/pdf/orphan-report.blade.php:356-360,443-451,595,606` (تلوين داخل PDF يُكتب inline لأن PDF لا يقرأ ملفات خارجية)
- Test: `tests/Feature/DeceasedCardHighlightTest.php`

- [x] **Step 1: توحيد اللون القائم** — `background:#fff3f3` (بطاقات المتوفين في المعاينة) و`#fff8f8` + حدود `2px dashed #dc3545` (أسطر 169/325 في `sections/deceased.blade.php`) تُستبدل بمتغير `--deceased-tint` كي لا يكون للأحمر معنيان.
- [x] **Step 2: تطبيق نفس ثلاث مساعدات** على بطاقات المعيل/الأفراد/المتوفين في نموذج التسجيل العام (القيم من `request()->input`/`old()`؛ استخدم القيمة المُدخلة وقت العرض).
- [x] **Step 3: PDF** — إضافة `style="background:#FDE8E8"` لخلية/بطاقة الهوية المتوفاة في `orphan-report.blade.php`، مع تمرير `$deceasedLabels` من `GenerateOrphanReportPdf`.
- [ ] **Step 4: فحص بصري (نموذج عام + معاينة + توليد PDF واحد)** + `php artisan test --filter=DeceasedCardHighlightTest` — Expected: PASS.
- [ ] **Step 5: نقطة تسليم git — إغلاق B3**

---

## سجل تنفيذ B3 (14-12-2026) — ما تغيّر عن الخطة

نُفِّذت المهام 8–9 على ثلاثة أسطح: بوابة الراعي (`ShowGeneralRegisrationController` + `generalRegisrationIndex.blade.php` + layout البوابة)، التسجيل العام (`create.blade.php` + `baseTap`/`deceased`/`familyMemberFields` + layout عام)، وتقرير PDF (`orphan-report.blade.php`)، مع توحيد الألوان القائمة. النتيجة: 17 اختبارًا أخضر في `DeceasedCardHighlightTest` و3 في `DeceasedHighlightAssetsTest` و13 في `DeceasedIdentityIndexTest`؛ ومع `DeathRegistryMerge`/`RecordTimestamps` المجموع 93 أخضر و3 أحمر بيئي (نفس البقية من B2).

| # | الخطة | ما نُفِّذ | السبب |
|---|-------|----------|-------|
| 1 | `old-data-view.blade.php:2-15` | لم يُمَسّ | الـ partial لا يُستدعى إلا من `generalRegisrationIndex_new.blade.php:252`، وهذا القالب لا يذكره أي متحكّم أو مسار (فحص `grep` على `app/` و`routes/`)، فهو كود ميت |
| 2 | «تلوين أثناء الكتابة خارج النطاق» | نُفِّذ جزئيًا: مستمع `input` مفوّض في `deceased-highlight.js` + `window.DECEASED_LABELS` + `data-deceased-card`/`data-deceased-check`/`data-deceased-badge` | لا حاجة لنقطة نهاية جديدة: الخريطة المرسلة هي هويات الصفحة نفسها (من `index()`)، فلا تسريب؛ والحدّ المتبقي أن هوية جديدة يكتبها الزائر لأول مرة لا تظهر في الخريطة حتى تُعاد الصفحة |
| 3 | تطبيق `classes()`/`badge()` في البوابة | الصنف والشارة كُتبا مباشرة (`$label === null ? '' : 'is-deceased'` + `<span data-deceased-badge hidden>`) | الشارة يجب أن موجودة في HTML وهي مخفية ليتحكم بها JS أثناء الكتابة؛ `badge()` لا يُخرج شيئًا عند عدم التطابق |
| 4 | عمودان في الحلقة (`field_data_id_number`) | ثلاثة حقول في حلقة الحقول ديناميكيًا: `field_data_id_number`, `field_guardian_id_owner`, `field_living_mother_id` عبر `$identityFieldColumns` + `data-deceased-card` على `col-md-6` | الحاوية واحدة لكل الحقول، فقرار الهوية في `@php` قبلها يغطّي الثلاثة بموضع تعديل واحد |
| 5 | `deceasedLabelsFor()` في المتحكّم | دالة خاصة تبني القائمة من `sponsorship` + `fieldValues` (خمسة مفاتيح) + `familyMembers[*].person_id` + `old('family_members')[*].identity_number` + الحساب البنكي، ثم `index()` | إعادة العرض بعد فشل التحقق تحمل ما كتبه الراعي في `old()`، فلا تفقد البطاقة تلوينها؛ ولا `fullLabels()` في واجهة يراها الراعي |
| 6 | توحيد `#fff3f3` في `showInsertedData.blade.php:213,224` | نُفِّذ، وزيد عليه `sections/deceased.blade.php:169,325`، `javascript_create.blade.php:1328,1339,1877`، `editSectionJavascript/viewFinalInformation.blade.php:253,264` كلها `var(--deceased-tint, …)` | نفس البطاقات منسوخة في أربعة قوالب؛ ترك ثلاثة منها بلون قديم يبقي «للأحمر معنيان» وهو ما استُثنيت من أجله الخطوة. كل متغيّر أُعطي قيمة احتياطية حتى لا يختفي اللون إن لم تُحمَّل الورقة |
| 7 | PDF: «تمرير `$deceasedLabels` من `GenerateOrphanReportPdf`» | حُسبت في القالب نفسه (`$reportIdentities` ← حقول عنوانها «هوية» + `family_members[*].person_id`) | `collectReportData()` مكرّرة حرفيًا في المتحكّم والمهمة (`OrphanReportPdfController:135` و`GenerateOrphanReportPdf:160`)؛ الحساب في القالب موضع واحد ويحدّد القائمة بما يُطبع فعلًا، والقيمة أرخص (استعلام `whereIn` واحد لكل مصدر) |
| 8 | لون PDF | `style="background-color:#FDE8E8;"` على خلايا الحقول وعلى كل `<td>` في صف الفرد + كلمة «متوفى» بجانب الرقم | القالب يُصدَّر بمحركين (mPDF في المتحكّم، dompdf في المهمة) ولا يقرأ أيهما ملف CSS خارجيًا، والطباعة الأحادية تحتاج نصًا لا لونًا فقط |
| 9 | (جديد) `badge()` يخرج `data-deceased-badge` | أُضيف الوسم على الشارة | يحتاجه المستمع المشترك ليبدّل ظهور الشارة نفسها بدل إنشاء عقدة جديدة |
| 10 | (جديد) `window.deceasedNormalize` موحّد | أُضيف للملف المشترك بنفس حدّ PHP (`^\d{3,}$`)، واستُبدل المبدّد المكرّر في `show.blade.php:1196-1204` به | نسختان من قاعدة الطباعة تنفصلان بصمت عند تعديل إحداهما |
| 11 | (جديد) تعبئة السجل المدني في البوابة | `setInputValueWithHighlight()` تنادي `window.deceasedLiveMark()` بعد تعيين القيمة | تعيين `.value` برمجيًا لا يطلق حدث `input`، فالبطاقة تبقى بلا تلوين بعد جلب بيانات المعيل/صاحب الحساب. استعادة صفوف التسجيل العام تعمل وحدها لأن `restoreRows.blade.php` يُطلق `input` و`change` فعليًا |
| 12 | قائمة ملفات Task 9 لا تذكر `admin/dashboard/reports/family_report.blade.php` | وُصلت الاستمارة (سبع خلايا هوية + قائمة `index()` لهويات السجل) | المواصفة §7 B3 تذكرها صراحة، وهي شاشة عرض هويات كاملة؛ وقالبها مستقل (لا يحمّل أصول الإدارة) فالتلوين كُتب inline مثل PDF |

**لم يُنفَّذ بعد من B3:** الفحص البصري في متصفح حقيقي (بوابة الراعي، نموذج التسجيل العام، توليد PDF واحد) — قاعدة الاختبار local MySQL في حالة غير متسقة (`aso_testing.migrations` مفقودة و`deaths_list` باقٍ من تشغيل سابق)، وهي نفس أسباب فشل الاختبارات الثلاثة المذكورة؛ وخطوات git بأمر المالك.

---

## الدفعة B4 — تصدير Excel/CSV

### Task 10: `DeceasedExportStyles` + تصدير التسجيل الرئيسي

**Files:**
- Create: `app/Support/DeceasedExportStyles.php`
- Modify: `app/Services/RecordsExportCSVService.php` (Data عند ~118-168، DeadPeople عند ~187-193، RePeople عند ~256-260، Attachments عند ~320-346، Bank accounts عند ~379-392، Portal عند ~449-479)
- Modify: `app/Jobs/ExportAllRecordsJob.php` (نسخة مطابقة، `styleHeader()` عند 453-456)
- Test: `tests/Feature/DeceasedExportHighlightTest.php`

**Interfaces:**
- Consumes: `DeceasedIdentityIndex::fullLabels()` (T2).
- Produces:
  - `identityColumn(array $headers, array $titles = ['رقم الهوية','رقم هوية الأب','رقم هوية الأم','رقم هوية صاحب الحساب','رقم هوية المعيل','رقم هوية ولي الأمر','رقم هوية المكفول']): ?string` — حرف العمود من نصّ العنوان
  - `fillRow($sheet, int $row, string $lastColumn, string $rgb = self::TINT): void`
  - `decorate(array $headers, array $rowValues, int $row, $sheet, array $labels): void` — قرار التلوين لكل صف

- [x] **Step 1: اختبار فاشل يفتح ملفًا مولّدًا**

```php
<?php

namespace Tests\Feature;

use App\Support\DeceasedExportStyles;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class DeceasedExportHighlightTest extends TestCase
{
    public function test_identity_column_is_resolved_from_header_text_not_a_fixed_letter(): void
    {
        $headers = ['ID', 'رقم الملف', 'القسم', 'رقم الهوية'];
        $this->assertSame('D', DeceasedExportStyles::identityColumn($headers));
        $this->assertNull(DeceasedExportStyles::identityColumn(['ID', 'الاسم']));
    }

    public function test_fill_row_paints_the_whole_row_with_the_approved_tint(): void
    {
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->fromArray(['ID', 'رقم الهوية'], null, 'A1');
        $sheet->fromArray([1, '4048001'], null, 'A2');
        DeceasedExportStyles::fillRow($sheet, 2, 'B');

        $style = $sheet->getStyle('A2:B2')->getFill();
        $this->assertSame('FDE8E8', strtoupper($style->getStartColor()->getRGB()));
        $this->assertSame('FDE8E8', strtoupper($style->getEndColor()->getRGB()));
        $this->assertTrue($style->getFillType() === \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID);
    }
}
```

Run: `php artisan test --filter=DeceasedExportHighlightTest`
Expected: FAIL — صنف غير موجود.

- [x] **Step 2: التنفيذ**

```php
<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class DeceasedExportStyles
{
    public const TINT = 'FDE8E8';

    /** @var string[] عناوين هويات الأشخاص المعروفة في مُصدِّرات الموقع */
    private const IDENTITY_TITLES = [
        'رقم الهوية', 'رقم هوية الأب', 'رقم هوية الأم', 'رقم هوية صاحب الحساب',
        'رقم هوية المعيل', 'رقم هوية ولي الأمر', 'رقم هوية المكفول', 'رقم هوية المكفول (الحارس)',
    ];

    /**
     * فهرس الأعمدة يتغيّر حسب SponsorFieldSetting، فلا يُفترض حرف ثابت.
     *
     * @param array<int, string> $headers
     */
    public static function identityColumn(array $headers, array $titles = self::IDENTITY_TITLES): ?string
    {
        foreach ($headers as $index => $header) {
            if (in_array(trim((string) $header), $titles, true)) {
                return Coordinate::stringFromColumnIndex((int) $index + 1);
            }
        }

        return null;
    }

    /** @param array<int, mixed> $rowValues صنف صف `fromArray` بنفس الترتيب */
    public static function decorate(array $headers, array $rowValues, int $row, Worksheet $sheet, array $labels, string $lastColumn = ''): void
    {
        $column = self::identityColumn($headers);
        if ($column === null) {
            return;
        }

        $value = $rowValues[Coordinate::columnIndexFromString($column) - 1] ?? null;

        if (DeceasedIdentityIndex::label($value, $labels) !== null) {
            self::fillRow($sheet, $row, $lastColumn ?: $column);
        }
    }

    public static function fillRow(Worksheet $sheet, int $row, string $lastColumn, string $rgb = self::TINT): void
    {
        $sheet->getStyle('A' . $row . ':' . $lastColumn . $row)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB($rgb)
            ->getEndColor()->setRGB($rgb);
    }
}
```

- [x] **Step 3: ربط كل sheet في `RecordsExportCSVService`**

بعد `$sheet->fromArray($headers, NULL, 'A1');` احفظ `$identityColumn = DeceasedExportStyles::identityColumn($headers);` و`$lastColumn = $sheet->getHighestColumn()` لا يُستخدم قبل الكتابة — بدلاً منه تُمرّر قائمة `Coordinate::stringFromColumnIndex(count($headers))`، وداخل الحلقة بعد `fromArray`:

```php
                DeceasedExportStyles::decorate($headers, $data, $row, $sheet, $labels);
```

مع `$labels = DeceasedIdentityIndex::fullLabels();` **قبل** `Data::with(...)->chunk()` (مرة واحدة لكل تشغيل، لا داخل الحلقة).

- [x] **Step 4: نفس الربط في `ExportAllRecordsJob`** (نسخة الطابور) — نفس الأسطر، لأن الملفّين مستقلّان في المستودع.
- [x] **Step 5: اختبار نهاية-ل-نهاية على ملف حقيقي**

```php
    public function test_registration_export_paints_the_deceased_row(): void
    {
        // after seeding: build via service, then
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $fill = $spreadsheet->getSheet(0)->getStyle('A2:F2')->getFill();
        $this->assertSame('FDE8E8', strtoupper($fill->getStartColor()->getRGB()));
    }
```

Run: `php artisan test --filter=DeceasedExportHighlightTest`
Expected: PASS

- [ ] **Step 6: نقطة تسليم git**

---

### Task 11: بقية مُصدِّرات xlsx

**Files:**
- Modify: `app/Services/ChildFormExportService.php` (نصّ الأعمدة `['B','J','M','U','X','Y']` عند 106-111؛ الأسماء عند 541/549/552/562)
- Modify: `app/Jobs/BulkExportUpdateDataExcel.php` (رؤوس `رقم هوية المكفول` 433 و`رقم هوية المعيل` 443؛ تسلسل التنسيق 989-1008)
- Modify: `app/Jobs/BulkExportSponsorshipForms.php:820-846`
- Modify: `app/Http/Controllers/AttachmentAuditController.php:355-390`
- Modify: `app/Http/Controllers/Admin/DuplicateRecordsController.php:200`
- Test: `tests/Feature/DeceasedExportHighlightTest.php`

- [x] **Step 1: لكل ملف — اختبار أن صف هوية متوفى يخرج مُلوّنًا** (نمط T10-Step 5، بفتح الملف الناتج بـ`IOFactory::load`).
- [x] **Step 2: تطبيق `decorate()`** على كل مُصدِّر: تُبنى `$labels` **مرة واحدة قبل الحلقة/chunk**، ويُستعمل `identityColumn($headers)` بدل الأحرف الثابتة. في `ChildFormExportService` (قالب ثابت) تُحسب الأحرف من نص العناوين لا من `B/J/M` حرفيًا.
- [x] **Step 3: لا تلوين مزدوج** — `AttachmentAuditController` يلوّن بالفعل عند «بدون مرفقات» (`:382-386`)؛ القاعدة المعتمدة: لوفاة الأولوية، فلا تُلوَّن مرة ثانية بنفس اللون (نفس `TINT`، فيكفي عدم استدعاء `fillRow` مرتين).
- [x] **Step 4: تشغيل** `php artisan test --filter=DeceasedExportHighlightTest` — Expected: PASS.
- [ ] **Step 5: نقطة تسليم git**

---

### Task 12: عمود نصي في مُصدِّرات CSV

**Files:**
- Modify: `app/Services/RecordsStreamingExportService.php` + `app/Exports/{Data,DeadPeople,RePeople,Attachments}StreamingExport.php`
- Modify: `app/Http/Controllers/Admin/PersonSearchController.php:250-277`
- Modify: `app/Services/AttachmentAuditService.php` (`exportReport`)
- Test: `tests/Feature/DeceasedExportHighlightTest.php`

- [x] **Step 1: اختبار فاشل**

```php
    public function test_streaming_csv_adds_the_arabic_status_column(): void
    {
        $lines = $this->runStreamingExportToTempFile();
        $this->assertStringContainsString('حالة الوفاة', $lines[0]);
        $this->assertMatchesRegularExpression('/متوفى/', $lines[1]);
    }
```

- [x] **Step 2: التنفيذ في كل مُصدِّر CSV** — إلحاق عنوان `حالة الوفاة` بنهاية `$headers`، وقيمة `DeceasedIdentityIndex::label($identity, $labels) ?? ''` بنهاية صف البيانات، مع `$labels = DeceasedIdentityIndex::fullLabels();` مرة واحدة قبل الحلقة.

Run: `php artisan test --filter=DeceasedExportHighlightTest`
Expected: PASS

- [ ] **Step 3: فحص يدوي لملف CSV واحد** بفتحه في Excel والتأكد أن الترميز العربي لم يتكسّر (`UTF-8 BOM` مستعمل أصلًا في هذه الملفات — لا يُحذف).
- [ ] **Step 4: نقطة تسليم git — إغلاق B4**

---

## سجل تنفيذ B4 (15-12-2026) — ما تغيّر عن الخطة

| # | الخطة قالت | ما نُفِّذ ولماذا |
|---|---|---|
| 1 | `decorate()` تُطبِّق التعبئة فورًا لكل صف | الصنف يبني **نطاقات مُجمَّعة**: `mark()` يمدّد النطاق المتصل و`flush()` يطبّق التنسيق مرة واحدة لكل كتلة. القياس الفعلي على 5000×30: صفًّا بصف 6.6s/258MB، خلية بخلية 39.0s/352MB، كتل متصلة 4.0s/192MB، وعلى 20k صفًّا بصف 27.5s مع نفاد ذاكرة القارئ (512MB). التكلفة في PhpSpreadsheet على عدد **الخلايا** لا عدد النطاقات. |
| 2 | واجهة واحدة: `decorate($values, $row)` | أُضيفت `forHeaders()` (تُحلّ أعمدة الهوية من **نص العناوين** لأن ترتيبها يتغيّر مع `SponsorFieldSetting`) و`identityIndexes()`/مصفوفة أحرف صريحة للمخرجات ثابتة التخطيط، و`valuesHaveDeceased()` و`statusText()` و`fillRow()`/`fillRange()` كدوال ثابتة. |
| 3 | عمود هوية واحد لكل ورقة | **كل** أعمدة الهوية تُفحص في الصف: `DeadPepole` (G+N) و`BankAccounts` (G+H) و`Data` (هوية المعيل + هوية صاحب الحساب). أي تطابق يوسم الصف كاملًا. |
| 4 | `$labels` تُمرَّر عبر ست دوال خاصة في `RecordsExportCSVService` | `fullLabels()` تُنادى داخل كل شيت/حلقة؛ الصنف يُذكّرها على مستوى العملية (`Container` + كاش 600s) فالكلفة قراءة مصفوفة. التصدير سطح إداري، فالنسخة الكاملة مقبولة (بوابة الراعي تبقى على `index()` المحدود). |
| 5 | `ChildFormExportService` يحسب الأحرف من نص العناوين | الأحرف صريحة `['B','J','M','U']` لأن رأس `U` في ملف القالب مكتوب «**عوية** صاحب الحساب» (خطأ مطبعي في `public/templates/child_form_template.xlsx`) فلا يُطابق «رقم هوية…». الأعمدة الإضافية تُطابق بالعنوان. الخطأ المطبعي لم يُصلَّح — خارج النطاق ومنتظر أمر المالك. |
| 6 | قائمة مُصدِّرات CSV: أربعة `app/Exports` + `PersonSearchController` + `AttachmentAuditService` | أُضيف `Jobs/BulkExportFamilyReportsJob.php` (رؤوسه تُبنى من `array_keys($rows[0])`)؛ العمود القديم `حالة_الشخص` (قيمة `'حي` ثابتة في `:433`) تُرك كما هو لأنه مستهلك خارجيًا محتمل. |
| 7 | — | **عطل وُجد وأُصلح**: `DeceasedIdentityIndex::collectFull()` كانت تفترض عمود `id`؛ على جدول بمفتاح `re_file_id` يُرجع sqlite النص `"id"` قيمةً حرفية بدل خطأ، فيتوقف `chunkById` بـ`RuntimeException` ويقتل التصدير. ظهر في `ChildFormExportTest > mother deceased uses dead people record`. المُصلَح: عند غياب `id` تُقرأ الهوية بـ`cursor()`. الإنتاج سليم (المخطط فيه `id`) لكن الحماة تغطي انحراف المخطط. |
| 8 | T11-Step 1: فتح ملف مولّد لكل مُصدِّر | round-trip حقيقي (`Xlsx` ثم `IOFactory::load`) مُثبَت لورقة التسجيل الرئيسية ولاحقًا لصف `ChildFormExportService` داخل `ChildFormExportTest` (صف متوفى مُلوّن + صف ضابط غير مُلوَّن). بقية مُصدِّرات xlsx (مهام طابور ثقيلة البذر) مُثبَتة بتحقيق الربط في الشيفرة لا بملف مولّد. |
| 9 | T12-Step 3: فتح CSV في Excel | لم يُفتح في Excel. المُثبَت آليًّا: `BOM` باقٍ عند كاتبيه الخمسة (الملف الموحّد يكتبه في `RecordsStreamingExportService:111`)، وتساوي عدد العناوين/القيم لكل مُصدِّر (38/38، 19/19، 16/16)، وعمودان متساويان في اختباري `attachments` و`audit`، ومطابقة نص عربي مولّد. الفحص البشري في Excel يبقى على المالك. |
| 10 | `AdminCrudControllerV4::civilImportTemplate` | لم يُلْمس: قالب استيراد فارغ لا تصدير بيانات، والاختبار `every_csv_producer…` يثبّت غيابه عمدًا. |
| 11 | تلوين مزدوج في `AttachmentAuditController` | شرط «بدون مرفقات» وشرط «هوية متوفى» اندمجا في فرع `fillRow` واحد بنفس الدرجة؛ لا `setRGB('FDE8E8')` مكتوب يدويًا بعد الآن (يؤكده الاختبار). |

**نتيجة الاختبارات:** `DeceasedExportHighlightTest` 16 passed (126 assertion)، `DeceasedIdentityIndexTest` 14 passed (فيها اختبار جديد لجدول بلا `id`)، `ChildFormExportTest` 17 passed، `php artisan test --filter=Deceased` = 85 passed / 3 failed، والثلاثة الفاشلة هي الفشل البيئي المعروف في `RefreshDatabase` (`deaths_list already exists` / `aso_testing.migrations doesn't exist`) بسبب اختبار MySQL المحلي — لا علاقة لها بـB4.

---

## الدفعة B5 — حزمة `mobile-app-v4`

### Task 13: التلوين في الحزمة الثابتة

**Files:**
- Modify: `mobile-app-v4/src/admin/sponsorships.html:101,110` · `records.html:57` · `record-show.html:64`
- Modify: `public/css/style.css` (متغيرات التلوين ضمن `:root` عند 6-18)
- Test: يدوي على الجهاز (لا بنية اختبار JS في هذه الحزمة)

- [x] **Step 1: نسخ قواعد CSS** إلى `public/css/style.css` بنفس الأسماء (`--deceased-tint`, `.is-deceased`, `.deceased-badge`) لأن الحزمة لا تخدم `public/css/deceased-highlight.css`. — **نفّذ في مكان آخر:** `mobile-app-v4/src/css/admin.css` (انظر سجل B5، السطر 2).
- [x] **Step 2: استخدام `is_deceased`** من استجابة `MobileRegistrationController` (`:1181,1264-1269,1357`) لإضافة الكلاس على البطاقة في الشيفات الثلاثة، مع شارة `قائمة الوفيات`/الدور. — **نفّذ بحقل مختلف:** `deceased_label` (انظر سجل B5، السطر 1).
- [ ] **Step 3: إعادة البناء والنسخ** إلى `android-v4/app/src/main/assets/public/` (تُنفَّذ بأمر المالك؛ تُعلَّن كخطوة غير مثبتة محليًا إن تعذّر تشغيل الأندرويد). — النسخ اليدوي للخمسة تمّ وثُبّت بمقارنة md5؛ `npx cap sync android` وبناء Gradle **لم يُنفّذا**.
- [x] **Step 4: تقرير ختامي** يفرّق صراحةً بين ما ثُبّت محليًا (اختبارات phpunit، sqlite) وما لم يُثبَت (اتصال `deaths_list` الإنتاجي، الشاشة الحقيقية، حزمة الأندرويد).

---

## سجل تنفيذ B5 (15-12-2026) — ما تغيّر عن الخطة

| # | الخطة قالت | ما نُفِّذ | السبب |
|---|---|---|---|
| 1 | الشاشات تقرأ `is_deceased` من `MobileRegistrationController` | حقل جديد `deceased_label` تُضيفه `DeceasedIdentityIndex::tagRows()` في `AdminCrudControllerV4` و`AdminOfflineExportControllerV4` | `is_deceased` مصدره `persons.CI_DEAD_DT`، والمالك استثنى هذا المصدر صراحةً؛ كما أن مسارات v4 الإدارية لا تمرّ بـ `MobileRegistrationController` أصلاً فتستجيب بلا أي إشارة وفاة |
| 2 | القواعد في `public/css/style.css` | القواعد في `mobile-app-v4/src/css/admin.css` (+ نفس الأسماء: `--deceased-tint`, `.is-deceased`, `.deceased-badge`, `.deceased-id`) | صفحات الحزمة تخدم `../css/admin.css` فقط ولا تخدم `public/css/*`؛ قرار «admin.css في الشجرتين» من بطاقة المالك |
| 3 | تعديل ثلاثة ملفات HTML فقط | الملفات الثلاثة + `js/crud-helper.js` + طبقة خلفية PHP في `app/Support/DeceasedIdentityIndex.php` و`app/Http/Controllers/Api/V4/{AdminCrudControllerV4,AdminOfflineExportControllerV4}.php` | لا بيانات وفاة في الاستجابة قبل ذلك، فأي تلوين في المتصفح كان سيكون كلاسًا فارغًا؛ `crud-helper.js` هو المولّد الوحيد للجدول في الحزمة |
| 4 | «اختبار يدوي على الجهاز (لا بنية اختبار JS)» | 6 اختبارات ميزة على مسارات v4 + 4 اختبارات `tagRows` + 4 اختبارات شكل الشيفرة ومطابقة النسخة الأندرويد | البنية المطلوبة هي بنية PHPUnit القائمة؛ الاختبار اليدوي على الجهاز يبقى مطلوبًا ولا يغطّيه هذا |
| 5 | — | `detailList()` في `record-show.html` صار يهرّب القيم بـ `CrudHelper.esc()` بدل حقنها خامًا | دالة HTML تُبنى في نفس السطر المعدَّل؛ تمنع XSS من قيم السجل المخزّنة |
| 6 | — | تبويب «الوفيات» في `record-show.html` تُرِك كما هو | يقرأ `dead_name/dead_relation/dead_date/dead_reason` وهي أعمدة لا تُنشئها أي هجرة (الموجود `father_*`/`mother_*`)؛ خلل سابق للنطاق يُبلَّغ ولا يُصلَح هنا |
| 7 | — | شاشات الحزمة الأخرى (`files`, `search-records`, `civil-registry`, `duplicates`, `user-requests`, `attachment-audit`, `sponsors`) لم تُلَوَّن | خارج ملفّات Task 13 المعتمدة؛ `renderTable` يقبل `rowClass` الآن فإضافتها دفعة صغيرة بانتظار الموافقة |
| 8 | — | نسخة `android-v4/app/src/main/assets/public/` يدوية لا يولّدها أي بناء، و`capacitor.config.json` يشير إلى `mobile-app/dist` | لهذا أُضيف اختبار md5 يفشل عند أي انحراف بين الشجرتين |

**نتائج الاختبارات (15-12-2026، sqlite in-memory):** `MobileV4DeceasedLabelTest` 6/6 (31 تأكيدًا)، `DeceasedIdentityIndexTest` 18/18 (59)، `DeceasedHighlightAssetsTest` 7/7 (71). إعادة كامل دفعة الوفيات: `DeceasedCardHighlightTest` + `DeceasedExportHighlightTest` + `ChildFormExportTest` = 51/51 (380). فحص الصيغة: `node --check` على `crud-helper.js` وعلى النص المضمّن في الملفات الثلاثة — نظيف.

**غير مثبَت محليًا:** ظهور اللون على شاشة الجهاز، بناء APK (`cap sync` + Gradle لم يُشغّلا)، قراءة `deaths_list` على قاعدة السجل المدني الإنتاجية، وأن `person_name`/`dead_name` أعمدة موجودة فعلًا في الإنتاج (انحراف مخطط معروف).

---

## الدفعة B6 — بقية شاشات `mobile-app-v4` التي تعرض هوية

موافقة المالك (15-12-2026): «كمّل تلوين بقية شاشات mobile-app-v4 اللي تعرض هوية: files
وsearch-records وcivil-registry وduplicates وuser-requests وattachment-audit وsponsors».

### Task 14: وسام السيرفر + تلوين الشاشات الست

**Files:**
- Modify: `app/Http/Controllers/Api/V4/AdminCrudControllerV4.php` — `searchRecords:440` · `filesIndex:770` · `duplicatesIndex:806` · `filesAudit:846` · `userRequestsIndex:996`
- Modify: `app/Http/Controllers/Api/V4/AdminOfflineExportControllerV4.php` — `deceasedLabels()` جديد (:154)
- Modify: `routes/api_v4.php` — `POST admin/deceased-labels` (:77) و`POST search-records` (:102)
- Modify: `mobile-app-v4/src/js/admin-api.js` · `css/admin.css` · `admin/{files,search-records,civil-registry,duplicates,user-requests,attachment-audit}.html`
- Test: `tests/Feature/MobileV4DeceasedLabelTest.php` · `tests/Feature/DeceasedHighlightAssetsTest.php`

**Interfaces:**
- Consumes: `DeceasedIdentityIndex::tagRows(iterable $rows, array $columns)` و`index()/label()` (T1/T2)، `CrudHelper.deceasedCell/deceasedRowClass/esc` (T13).
- Produces: `deceased_label` في استجابات الشاشات الست، و`POST /api/mobile/v4/admin/deceased-labels` → `{success, labels: {<id>: <label>}, asked: n}` بمفاتيح بنفس كتابة الجهاز.

- [x] **Step 1: وسم صفوف كل شاشة على حدة** بعمود هويتها الحقيقي: `searchRecords` بأعمدة
  `['data_id_number','person_id','identity_number']` (نتيجة مصادر مختلطة)، و`filesIndex`
  و`duplicatesIndex` بـ `['identity_number']`، و`filesAudit` بـ `['identity_number','data_id_number']`
  (الـ views تنتقي أعمدة مختلفة)، و`userRequestsIndex` بـ `['data_id_number']`.
- [x] **Step 2: مسار وسوم محدود** `deceasedLabels` للجهاز (حتى 1000 هوية، `index()` فقط)
  لأن فهرس المرفقات جدول sqlite محلي تبنيه شيفرة أندرويد الأصلية فلا يحمل حقلًا جديدًا.
- [x] **Step 3: طبقة العرض** — `getDeceasedLabels` في `admin-api.js`، و`withDeceasedLabels()`
  في `files.html` (تُتَجَاوَز offline)، و`deceasedCell`/`deceasedRowClass` في الشاشات الخمس الباقية،
  و`.search-result.is-deceased` في `admin.css`.
- [x] **Step 4: نسخ الشجرتين + فحص parity** — الملفّات الاثنا عشر منسوخة بايت ببايت إلى
  `android-v4/app/src/main/assets/public/`، وماسح كامل لكل `admin/*.html css/*.css js/*.js` نظيف.
  `cap sync` وبناء Gradle **لم يُنفّذا** (خطوة المالك).
- [x] **Step 5: الاختبارات** — 14/14 في `MobileV4DeceasedLabelTest` و9/9 في
  `DeceasedHighlightAssetsTest`، مع بقاء B1–B4 خضراء (52/52).

---

## سجل تنفيذ B6 (15-12-2026) — ما تغيّر عن الخطة

| # | الخطة/الموافقة قالت | ما نُفِّذ | السبب |
|---|---|---|---|
| 1 | قائمة الملفّات المعتمدة لا تذكر مسارًا جديدًا | `POST /api/mobile/v4/admin/deceased-labels` + `getDeceasedLabels()` في `admin-api.js` | `files.html` يقرأ `SyncClientV4.queryFileIndex` أي جدول `file_index_v4` المحلي الذي تبنيه الشيفرة الأصلية؛ لا سبيل لحمل `deceased_label` فيه بلا إعادة بناء APK، فالصلة تُطلب عند الاتصال فقط |
| 2 | — | `Route::post('search-records', ...)` alias بجانب GET الموجود | الحزمة ترسل البحث POST (body عبر `http('POST', …)`)، فبدون Alias كانت الشاشة ستبقى بلا نتائج ولا وسوم |
| 3 | تلوين `sponsors` | لم يُلَوَّن — ولا وسم في الاستجابة | جدول `sponsors` لا يملك أي عمود رقم هوية (`2025_05_01_124442_create_sponsors_table.php`: name/short_name/phone/email/address/بنك فقط)، والشاشة تعرض `file_id/sponsor_*`. أُضيف اختباران يُثبِتان هذا القصد |
| 4 | «نفس نمط B5» | `files.html` أُعيد تنظيمه إلى `withDeceasedLabels()` + `renderRows()` مع تهريب كل الخلايا وسمات `data-*` بـ `CrudHelper.esc` | الحقن الخام لاسم الملف كان سيبقى XSS بعد التعديل، والمُوسِّم يحتاج خطوة قبل الرسم |
| 5 | — | `filesAudit` موسوم بعمودين `['identity_number','data_id_number']` | views الأربعة تنتقي أعمدة مختلفة (`person_identity_number as identity_number` في dupes، `data_id_number` في noattach) |
| 6 | — | `foldersIndex` تُرِكت بلا وسم | لا تعرض رقم هوية (مسار/اسم ملف فقط) — خارج قائمة المالك |
| 7 | — | `admin_reports_source_v4` (civil-registry.html) تعتمد وسم B5 المخزَّن | الشاشة تقرأ `row_data_json` كاملًا فلا تحتاج مسارًا جديدًا؛ offline تظل ملوّنة |
| 8 | — | `deathsList()` في الاختبار يُدرج في `civilregistry.deaths_list`، و`schema()` نمت بـ `file_index_v4`/`sponsors`/`dead_name`/`person_identity_number` | `searchRecords` (type=all) يستعلم `dead_people.dead_name`، و`filesAudit`/`duplicatesIndex` يستعملان الأعمدة الثلاثة |

**نتائج الاختبارات (15-12-2026، sqlite in-memory):** تشغيل الخمس معًا:
`MobileV4DeceasedLabelTest` 14/14، `DeceasedHighlightAssetsTest` 9/9، `DeceasedIdentityIndexTest` 18/18،
`DeceasedCardHighlightTest` 18/18، `DeceasedExportHighlightTest` 16/16 = **75 اختبارًا / 523 تأكيدًا**،
مع بقاء `ChildFormExportTest` 17/17 (114).
`php -l` نظيف على المتحكّمين و`routes/api_v4.php`؛ `node --check` نظيف على `admin-api.js`
و`crud-helper.js` و`sync-client-v4.js` والنص المضمّن في التسع شاشات.

**غير مثبَت محليًا:** ظهور اللون على شاشة الجهاز (لم تُشغَّل أي HTML في متصفح)، بناء APK
(`cap sync` + Gradle لم يُشغّلا)، قراءة `deaths_list` الإنتاجية، وأن `file_index_v4` الإنتاجي
يملك فعلًا `identity_number` (المخطط المحلي لا يُنشئه — انحراف مخطط معروف).

**ملاحظة سابقة للنطاق رُصِدت ولم تُصلَح:** `mobile-app-v4/src/config.js` (جذر الحزمة) لا نسخة له
في `android-v4/.../assets/public/config.js`؛ لا صفحة تشير إليه بهذا المسار (`../js/config.js` هو
المستعمل)، فهو زائد في `src` لا شاشة مكسورة — قرار حذفه/نسخه للمالك.

---

## الدفعة B7 — تنظيف ما رُصد (موافقة المالك 15-12-2026)

المراد: «صلح ما رصدته سابقًا: بقايا `RecordsManagementeDataTable:208`، الخطأ المطبعي
«عوية صاحب الحساب»، وقيمة `'حي'` الثابتة في `BulkExportFamilyReportsJob` مع بقاء الاختبارات خضراء».

### Task 15: بقايا الجدول + رأس القالب + حالة الشخص الحقيقية

**Files:**
- Modify: `app/DataTables/RecordsManagementeDataTable.php` (حذف 208-210 + السطر الفارغ الزائد)
- Modify: `public/templates/child_form_template.xlsx` (نص sharedString رقم 24)
- Modify: `app/Services/ChildFormExportService.php:96` · `app/Jobs/BulkExportFamilyReportsJob.php:432-442,477`
- Test: `tests/Feature/{DeceasedCardHighlightTest,DeceasedExportHighlightTest,ChildFormExportTest}.php`

- [x] **Step 1: حذف بقايا الكتلة بعد قوس الصنف** — كانت `    { return 'RecordsManagemente_' . date('YmdHis'); }`
  بعد `}` عند 208، سابقة لهذا العمل (موجودة في HEAD). PHP يقبلها ككتلة عليا مع `return`، فلا خطأ
  صياغة ولا fatal: شيفرة ميتة تُقرأ كأنها سلامة. الحذف الآن، وحارسه `substr_count(...) === 1`
  و`assertStringEndsWith("}\n")` في `test_records_datatable_wires_the_identity_column_and_row_marker`.
- [x] **Step 2: تصحيح رأس U في القالب نفسه** — `عوية صاحب الحساب` → `هوية صاحب الحساب` باستبدال
  `<t>` الوحيد في `xl/sharedStrings.xml` (فهرس 24) وإعادة كتابته داخل نفس الـ zip، فلا إعادة توليد
  للقالب: 12 مدخلًا بأحجامها الأصلية باقية (styles، theme، printerSettings1.bin) والصحة مُثبَتة
  بفتح PhpSpreadsheet و17 اختبار ChildFormExport. المسار الجديد
  `test_child_form_template_headers_resolve_the_four_identity_letters` يُثبت أن `identityIndexes`
  على صف العناوين تُخرج `B J M U` بالنص وحده؛ تُركت الأحرف في المتحكّم لأنها مرجع الأعمدة الثابتة.
- [x] **Step 3: حالة الشخص من المصادر المعتمدة** — `BulkExportFamilyReportsJob::buildExcelRow` كان
  يكتب `'حي'` ثابتًا؛ صار `DeathRecord::STATUS_DEAD/ALIVE` حسب `DeceasedIdentityIndex::label($person->person_id, fullLabels())`،
  و`fullLabels()` تُبنى مرة واحدة للصف فيتشاركها العمودان. `حالة_الشخص` تخصّ فرد العائلة، وعمود
  `حالة الوفاة` يبقى جامعًا لهوية الفرد والمعيل — يُثبت ذلك اختباران عبر Reflection على الصف الحقيقي.
- [x] **Step 4: تصحيح التعليقات القديمة** — تعليق `ChildFormExportService` لم يعد يربط الأحرف
  بالخطأ المطبعي، وتعليق `BulkExportFamilyReportsJob` صار يفرّق العمودين بدل «يبقى كما هو».
- [x] **Step 5: إعادة التشغيل** — ست حزم معًا: 36 + 17 + 41 = **94 اختبارًا / 646 تأكيدًا** خضراء.

---

## Self-Review (ما روجِع فعليًا)

- **تغطية المواصفة:** §4 مصدر/تطبيع → T1/T2 · §4.3 تدهور → T1 Step 8 + T2 · §5 مكوّنات → T1-T3 · §6 جداول → T5-T7 · §6 بوابة → T8-T9 · §6 تصدير → T10-T12 · §7 B5 → T13 · §9 اختبارات → خطوة اختبار في كل مهمة · §10 نشر → Global Constraints + T13 Step 3.
- **تغطية B6:** بقية شاشات الحزمة الست → T14، مع استثناء موثّق لـ `sponsors` (لا عمود هوية) وسجل انحراف يشرح مسار الوسوم الجديد وAlias الخاص بالبحث.
- **placeholders:** لا «لاحقًا/التالي/مثل ما فوقه»؛ الأكواد مكتوبة لكل ملف، وما تكرّر كُرد مكرّرًا مع اسم العمود الصحيح.
- **اتساق الأسماء:** `normalize/index/fullLabels/label/classes/idClasses/badge/invalidate/CACHE_KEY` مستعملة بنفس التوقيع في T1-T12؛ `DeceasedExportStyles::identityColumn/fillRow/decorate/TINT` بنفس الأسماء في T10-T11.
