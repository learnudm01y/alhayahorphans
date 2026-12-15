<?php

namespace App\Support;

use App\Models\DeathRecord;
use Illuminate\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class DeceasedIdentityIndex
{
    /** @var array<string, string> مصدر => وسم، والترتيب هو أولوية الوسم */
    private const SOURCE_LABELS = [
        'father' => 'الأب المتوفى',
        'mother' => 'الأم المتوفاة',
        'additional' => 'متوفى إضافي',
        'deaths_list' => 'قائمة الوفيات',
    ];

    /** @var array<string, array<string, string>> مفتاح مجموعة الهويات => خريطتها */
    private static array $pageMemo = [];

    /** @var \Illuminate\Contracts\Container\Container|null النسخة التي تخصّها الذاكرة */
    private static $memoOwner = null;

    /**
     * ذاكرة الخريطة تخصّ نسخة التطبيق لا العملية: مع FPM هناك نسخة لكل طلب،
     * وفي الاختبارات نسخة لكل اختبار، فلا تُحمَل نتائج طلب إلى طلب بعده.
     *
     * @return array<string, array<string, string>>
     */
    private static function &memo(): array
    {
        $app = Container::getInstance();
        if (self::$memoOwner !== $app) {
            self::$memoOwner = $app;
            self::$pageMemo = [];
        }

        return self::$pageMemo;
    }

    /** لاتينية => عربية هندية، لمطابقة ما خُزّن بأرقام الملف المستورَد */
    private const LATIN_TO_ARABIC = [
        '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
        '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩',
    ];

    /** عربية هندية وفارسية => لاتينية */
    private const ARABIC_TO_LATIN = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function toArabicDigits(string $value): string
    {
        return strtr($value, self::LATIN_TO_ARABIC);
    }

    /** أرقام عربية وفارسية إلى لاتينية، ثم حذف الفواصل وصفوف الاتجاه */
    public static function normalize($identity): string
    {
        $latin = strtr(trim((string) $identity), self::ARABIC_TO_LATIN);
        $clean = preg_replace('/[\s\-._\x{0640}\x{066B}\x{066C}\x{200B}\x{200E}\x{200F}]+/u', '', $latin);

        return preg_match('/^\d{3,}$/', (string) $clean) ? $clean : '';
    }

    public const CACHE_KEY = 'deceased_identity.full_labels';

    private const CACHE_TTL = 600;

    /**
     * المجموعة كاملة للجداول والمُصدِّرات التي لا تعرف هويات صفحتها مسبقًا:
     * تُحمَّل مرة واحدة لكل CACHE_TTL ثانية، ومرة أخرى داخل الطلب نفسه لأن
     * خلايا DataTables تناديه لكل صف، فلا يكلّف أكثر من قراءة مصفوفة.
     *
     * Yajra v10 لا يوفّر خطّافًا عامًّا لتحويل الصفوف (transform محمي)، فبديلها هذا.
     *
     * @return array<string, string>
     */
    public static function fullLabels(): array
    {
        $memo = &self::memo();
        if (isset($memo[self::CACHE_KEY])) {
            return $memo[self::CACHE_KEY];
        }

        return $memo[self::CACHE_KEY] = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            $map = [];
            self::collectFull($map, 'dead_people', ['father_id' => 'father', 'mother_id' => 'mother']);
            self::collectFull($map, 'additional_deceased', ['person_id' => 'additional']);

            try {
                DeathRecord::query()->statusKey('dead')->chunkById(5000, function ($rows) use (&$map): void {
                    foreach ($rows as $row) {
                        self::put($map, $row->identity_number, 'deaths_list');
                    }
                });
            } catch (\Throwable $exception) {
                Log::warning('DeceasedIdentityIndex: قائمة الوفيات غير مقروءة، التلوين من مصادر التطبيق', [
                    'error' => $exception->getMessage(),
                ]);
            }

            return $map;
        });
    }

    /** بعد استيراد وفيات أو دمجها أو حذفها: النسخ القديمة لم تعد صالحة. */
    public static function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
        self::$pageMemo = [];
        self::$memoOwner = null;
    }

    /**
     * وسم صفوف استجابة JSON بـ `deceased_label` من أول عمود هوية يطابق متوفى.
     * تُقرأ المصادر المعتمدة وحدها (لا persons.CI_DEAD_DT)، وبُنيَت الخريطة من هويات
     * الصفوف المعروضة فلا تُرسَل قائمة الوفيات كاملة إلى الجهاز. الحُزَم تحفظ حدّ
     * whereIn لأن واجهة الجلب في الجوال تمرّر حتى ألف صف دفعة واحدة.
     *
     * @param  iterable<object>      $rows
     * @param  array<int, string>    $identityColumns
     */
    public static function tagRows(iterable $rows, array $identityColumns): void
    {
        $rows = Collection::make($rows)->all();

        foreach (array_chunk($rows, 250) as $chunk) {
            $identities = [];
            foreach ($chunk as $row) {
                foreach ($identityColumns as $column) {
                    $identities[] = $row->{$column} ?? null;
                }
            }

            $labels = self::index($identities);

            foreach ($chunk as $row) {
                $label = '';
                foreach ($identityColumns as $column) {
                    $found = self::label($row->{$column} ?? null, $labels);
                    if ($found !== null) {
                        $label = $found;
                        break;
                    }
                }
                $row->deceased_label = $label;
            }
        }
    }

    /**
     * @param array<string, string> $map
     * @param array<string, string> $columns
     */
    private static function collectFull(array &$map, string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column => $source) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            // chunkById بلا عمود id يُرجع في sqlite النص "id" كقيمة حرفية لا خطأ، فيفشل
            // التكرار بصوتٍ عالٍ ويقتل التصدير. الجداول التي لا تملك id تُقرأ بمؤشر.
            if (Schema::hasColumn($table, 'id')) {
                DB::table($table)->select(['id', $column])->chunkById(5000, function ($rows) use (&$map, $column, $source): void {
                    foreach ($rows as $row) {
                        self::put($map, $row->{$column}, $source);
                    }
                });

                continue;
            }

            foreach (DB::table($table)->select($column)->cursor() as $row) {
                self::put($map, $row->{$column}, $source);
            }
        }
    }

    /**
     * خريطة لهويات معروضة فقط: whereIn لا تحميل الجدول كاملًا، لأن قائمة الوفيات
     * على قاعدة السجل المدني وقد تكبر، وrows الصفحة صغيرة دائمًا.
     *
     * المطابقة نصية حرفية في SQL، لذا تُجرَّب كل صيغ الكتابة للمعروض (نيء/لاتيني/عربي).
     * قيمة مخزّنة بشرطات لا تُطابق، وهو مقبول لأن الاستيراد يرفضها (^\d+$) ولأن
     * التوحيد عند الخزن يحتاج هجرة كتابة خارج نطاق هذه الميزة.
     *
     * @param iterable<mixed> $identities
     * @return array<string, string> هوية مطبّعة => وسم مصدر الوفاة
     */
    public static function index(iterable $identities): array
    {
        $candidates = [];
        foreach ($identities as $identity) {
            $raw = trim((string) $identity);
            if ($raw === '') {
                continue;
            }
            // كل صيغ الكتابة: النيء والمطبّع والعربي، لأن الخزن قد يكون بأي منها
            $candidates[] = $raw;
            $key = self::normalize($raw);
            if ($key !== '') {
                $candidates[] = $key;
                $candidates[] = self::toArabicDigits($key);
            }
            $candidates[] = self::toArabicDigits($raw);
        }

        // قائمة لا مفاتيح: مفتاح المصفوفة يحوّل الرقم النصي إلى int، فيقارن MySQL
        // عدديًا ويتجاهل الفهرس (ثانية كاملة على deaths_list)، وتضيع الأصفار السابقة.
        $ids = array_values(array_unique($candidates));
        sort($ids);
        if ($ids === []) {
            return [];
        }

        $memo = &self::memo();
        $memoKey = sha1(implode('|', $ids));
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }

        $map = [];
        self::collectFrom($map, $ids, 'dead_people', ['father_id' => 'father', 'mother_id' => 'mother']);
        self::collectFrom($map, $ids, 'additional_deceased', ['person_id' => 'additional']);
        self::collectDeathsList($map, $ids);

        return $memo[$memoKey] = $map;
    }

    /**
     * عمود ناقض يعني هجرة لم تُطبَّق على الإنتاج؛ يُتجاهل بلا استثناء.
     *
     * @param array<string, string> $map
     * @param array<string, string> $columns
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

        return $label === null ? '' : '<span class="deceased-badge" data-deceased-badge>' . e($label) . '</span>';
    }

    /**
     * خلية جدول واحدة: القيمة مهَرَّبة دائمًا، وتُلفّ بالكلاس والوسم عند التطابق.
     * تُستعمل في كل جداول DataTables بعد إضافتها إلى rawColumns.
     *
     * @param array<string, string> $labels
     */
    public static function cell($identity, array $labels, string $placeholder = '-'): string
    {
        $raw = trim((string) $identity);
        $value = e($raw !== '' ? $raw : $placeholder);

        if (($label = self::label($identity, $labels)) === null) {
            return $value;
        }

        return '<span class="' . self::idClasses($identity, $labels) . '" title="' . e($label) . '">'
            . $value . self::badge($identity, $labels) . '</span>';
    }

    /**
     * خيار createdRow الموحّد للجداول. يجب أن يبدأ النص بـ function حرفيًّا، لأن
     * Yajra يمرّر الخيار دالةً فقط حين يبدأ بها (Utilities\Helper::isJavascript)،
     * وإلا يُطبع كنصّ فلا ينفّذ ولا يظهر خطأ.
     */
    public static function createdRowOption(): string
    {
        return 'function (row, data, dataIndex) { window.deceasedRowMarker && window.deceasedRowMarker(row); }';
    }
}
