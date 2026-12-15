<?php

namespace App\Services;

use App\Models\DeathRecord;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * دمج «قائمة الوفيات» مع جدول persons في السجل المدني.
 *
 * الموجود يُوسَم بعلامة وفاة، وغير الموجود يُنشَأ له سجل بالهوية والاسم المقسَّم
 * وعلامة الوفاة نفسها. العمل يتم على مؤشّر (cursor) بـ deaths_list.id فيستأنف من
 * حيث توقف بعد أي انقطاع، وهو قابل لإعادة التشغيل: الصفوف المعالَجة تخرج من pending.
 */
class DeathRegistryMergeService
{
    /** civil_matched = 1: مطابقة موجودة في persons فوُسِمَت بعلامة الوفاة */
    public const MATCH_FLAGGED = 1;

    /** civil_matched = 2: لم يكن لها سجل، فأُنشئ في persons بهذه الهوية */
    public const MATCH_CREATED = 2;

    /**
     * خانات الاسم إلزامية في persons (NOT NULL)، فالناقص يُعلَّن نصاً بدل أن يُبتر
     * التقسيم أو تُرفض الكتابة بصمت؛ والعلامة تظهر في تقرير ما قبل التنفيذ.
     */
    public const UNKNOWN_PART = 'غير معروف';

    public const PROGRESS_KEY = 'deaths:merge:progress';

    public const CURSOR_KEY = 'deaths:merge:cursor';

    public const LOCK_KEY = 'deaths:merge:lock';

    /**
     * أدوات تسبق الاسم تُدمج مع الكلمة التالية في الخانة نفسها، لأن «عبد الله»
     * اسم واحد وقسمته إلى «عبد» + «الله» تُفسد السجل المنشأ.
     *
     * الصور هنا مطبَّعة (بلا همز) لأن المقارنة تتم بعد normalizeArabicText:
     * «أبو» و«ابو» و«آل» ترد من الملف بصور مختلفة. «ال» ليست هنا لأنها تُلحق
     * بلا فاصل (القاعدة أدناه)، لا بمسافة كما في «عبد».
     */
    private const PARTICLES = ['عبد', 'عبيد', 'ابن', 'ابنه', 'بن', 'بنت', 'ابو', 'ام', 'عز'];

    /** «طفل/فلانة» و«طفلة2/فلانة»: الاسم بعد الشرطة هو اسم المتوفاة، والترويسة ليست اسماً */
    private const CHILD_MARKER = '/^\s*طفل(?:ة|ه)?\s*\d*\s*\/\s*/u';

    /**
     * شرطة بسندٍ من مسافة: فاصل نسَبين («القدرة /الاسطل»). والشرطة بلا مسافة تبقى كما
     * هي لأنها جزء من القيمة: «مجهول21/11/23» تاريخ لا اسم، و«0ابومحسن» رقم ضائع في الملف.
     */
    private const SPACED_SLASH = '/\s+\/\s*|\s*\/\s+/u';

    /** أداة التعريف تُكتب ملتصقة فيما بعدها دائماً */
    private const ARTICLE = 'ال';

    private const CHUNK = 1000;

    private const WRITE_BATCH = 200;

    private const SAMPLES = 25;

    private const PROGRESS_TTL = 3600;

    public function pendingCount(): int
    {
        return DeathRecord::query()->statusKey('dead')->where('civil_matched', 0)->count();
    }

    public function flaggedCount(): int
    {
        return DeathRecord::query()->statusKey('dead')->where('civil_matched', self::MATCH_FLAGGED)->count();
    }

    public function createdCount(): int
    {
        return DeathRecord::query()->statusKey('dead')->where('civil_matched', self::MATCH_CREATED)->count();
    }

    public function progress(): array
    {
        return (array) Cache::get(self::PROGRESS_KEY, $this->blankProgress('idle') + $this->counters(0));
    }

    public function reset(): void
    {
        Cache::forget(self::CURSOR_KEY);
        Cache::forget(self::PROGRESS_KEY);
    }

    public function acquireLock(): bool
    {
        return Cache::add(self::LOCK_KEY, 1, 1800);
    }

    /**
     * قفل الدمج هو دليل العمل: يجدّده كل job بجولته ويطلقه عند الانتهاء،
     * فمهلته (30 د) سقف بطيء لعامل ميت لا لتقدّم حيّ.
     */
    public function isRunning(): bool
    {
        return Cache::has(self::LOCK_KEY);
    }

    public function releaseLock(): void
    {
        Cache::forget(self::LOCK_KEY);
    }

    /**
     * تطبيق صف واحد بلا طابور: للإدخال الفردي من الشاشة، فلا ينتظر المشرف عاملاً
     * ولا يوقفه حدّ السلامة — الدفعة القادمة من ملف هي ما يحتاج تأكيداً.
     *
     * الكتابة نفسها مشروطة كما في الدفعة (CI_DEAD_DT فارغ/0، وcivil_matched = 0)،
     * فإعادة الطلب على الهوية نفسها لا تُنشئ سجلاً ثانياً في persons.
     *
     * @return array{state:int,action:string,placeholder:int,invalid:int}
     */
    public function applyOne(DeathRecord $record): array
    {
        $stats = $this->counters(0) + ['samples' => []];

        $this->applyBatch(collect([$record]), $stats, false);

        $state = (int) ($record->fresh()->civil_matched ?? 0);

        return [
            'state'  => $state,
            'action' => match ($state) {
                self::MATCH_FLAGGED => 'flagged',
                self::MATCH_CREATED => 'created',
                default             => 'pending',
            },
            'placeholder' => (int) $stats['placeholder'],
            'invalid'     => (int) $stats['invalid'],
        ];
    }

    /**
     * @param  int|null  $limit       أقصى عدد صفوف تُعالَج في هذه الجولة (مرحلة التجربة)
     * @param  bool      $dryRun      حساب وتقرير بلا أي كتابة
     * @param  int       $maxSeconds  صفر = بلا حد (سطر الأوامر)، وغير ذلك يترك العمل للاستئناف
     * @return array{processed:int,flagged:int,created:int,invalid:int,cursor:int,finished:bool,phase:string,samples:array}
     */
    public function run(?int $limit = null, bool $dryRun = false, int $maxSeconds = 0): array
    {
        $startedAt = microtime(true);
        $cursor = $dryRun ? 0 : (int) Cache::get(self::CURSOR_KEY, 0);

        $stats = $this->blankProgress($dryRun ? 'dry-run' : 'running')
            + $this->counters($cursor)
            + ['pending' => $this->pendingCount(), 'samples' => []];

        if (! $dryRun) {
            $this->saveProgress($stats);
        }

        while (true) {
            $take = self::CHUNK;

            if ($limit !== null) {
                $remainingRows = $limit - $stats['processed'];
                if ($remainingRows <= 0) {
                    $stats['phase'] = 'limit-reached';
                    break;
                }
                $take = min($take, $remainingRows);
            }

            $rows = DeathRecord::query()
                ->statusKey('dead')
                ->where('civil_matched', 0)
                ->where('id', '>', $cursor)
                ->orderBy('id')
                ->limit($take)
                ->get(['id', 'identity_number', 'name']);

            if ($rows->isEmpty()) {
                $stats['finished'] = true;
                $stats['phase'] = 'done';
                break;
            }

            // المؤشّر يسبق الكتابة: صفٌ تفشل معالجته يُترك pending ولا يُعيد الدورة.
            $cursor = (int) $rows->pluck('id')->max();
            $stats['cursor'] = $cursor;
            $stats['processed'] += $rows->count();

            $this->applyBatch($rows, $stats, $dryRun);

            if ($maxSeconds > 0 && (microtime(true) - $startedAt) >= $maxSeconds) {
                $stats['phase'] = 'yielded';
                break;
            }

            if (! $dryRun) {
                $this->saveProgress($stats);
            }
        }

        if (! $dryRun) {
            $this->saveProgress($stats);
            if ($stats['finished']) {
                Cache::forget(self::CURSOR_KEY);
            }
            DeceasedIdentityIndex::invalidate();
        }

        return $stats;
    }

    /**
     * تقسيم الاسم العربي إلى خانات السجل المدني الأربعة.
     *
     * الخانات الثلاث الأولى إلزامية في persons، فما ينقص من الاسم يُملأ بالعلامة.
     *
     * @return array{CI_FIRST_ARB:string,CI_FATHER_ARB:string,CI_GRAND_FATHER_ARB:?string,CI_FAMILY_ARB:string}
     */
    public static function splitFullName(?string $name): array
    {
        // «طفل/رشا عاطف…»: الشرطة جزءٌ من ترويسة الملف لا من الاسم، فتُزال ويُبداً من الاسم.
        $clean = preg_replace(self::CHILD_MARKER, '', trim((string) $name), 1);

        // ثم الشرطة التي تقف بين مسافتين تُجعَل فاصلاً؛ وما عداها يبقى داخل الكلمة.
        $clean = preg_replace(self::SPACED_SLASH, ' ', (string) $clean);

        $tokens = preg_split('/\s+/u', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $units = [];
        $last = count($tokens) - 1;

        for ($i = 0; $i <= $last; $i++) {
            $token = $tokens[$i];

            if ($i < $last && (mb_strlen($token) === 1 || self::isParticle($token) || self::isArticle($token))) {
                $next = $tokens[++$i];

                if (mb_strlen($token) === 1 && mb_substr($next, 0, 1) === $token) {
                    // مضاعفة من قارئ الملفات: «م محمد» اسمها «محمد»، لا «ممحمد».
                    $units[] = $next;
                    continue;
                }

                // الأداة تُشارَك بمسافة («عبد الله» اسم واحد)، والقطعة ذات الحرف الواحد
                // و«ال» يُلحقان بلا مسافة: «ا ررسف» خطأ إدخال في الملف واسمها أصلًا «اررسف».
                $units[] = self::isParticle($token) ? $token.' '.$next : $token.$next;
                continue;
            }

            if ($units !== [] && $i === $last && mb_strlen($token) === 1) {
                $units[count($units) - 1] .= $token;
                continue;
            }

            $units[] = $token;
        }

        $first = $units[0] ?? self::UNKNOWN_PART;
        $count = count($units);

        if ($count === 0) {
            return [
                'CI_FIRST_ARB' => self::UNKNOWN_PART, 'CI_FATHER_ARB' => self::UNKNOWN_PART,
                'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => self::UNKNOWN_PART,
            ];
        }

        if ($count === 1) {
            return [
                'CI_FIRST_ARB' => $first, 'CI_FATHER_ARB' => self::UNKNOWN_PART,
                'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => self::UNKNOWN_PART,
            ];
        }

        if ($count === 2) {
            // الكلمة الثانية أبٌ لا عائلة: هذا ترتيب الأسماء العراقية، وخانة الأب إلزامية.
            return [
                'CI_FIRST_ARB' => $first, 'CI_FATHER_ARB' => $units[1],
                'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => self::UNKNOWN_PART,
            ];
        }

        if ($count === 3) {
            return [
                'CI_FIRST_ARB' => $first, 'CI_FATHER_ARB' => $units[1],
                'CI_GRAND_FATHER_ARB' => null, 'CI_FAMILY_ARB' => $units[2],
            ];
        }

        return [
            'CI_FIRST_ARB' => $first, 'CI_FATHER_ARB' => $units[1],
            'CI_GRAND_FATHER_ARB' => $units[2],
            'CI_FAMILY_ARB' => implode(' ', array_slice($units, 3)),
        ];
    }

    /** أداة تركب مع ما بعدها؟ المقارنة بعد تطبيع الهمزات والتاء المربوطة */
    private static function isParticle(string $token): bool
    {
        return in_array(mb_strtolower(normalizeArabicText($token), 'UTF-8'), self::PARTICLES, true);
    }

    /** «ال» وحدها قطعة في الملف = أداة تعريف ناقصة، تُكتب ملتصقة بما بعدها */
    private static function isArticle(string $token): bool
    {
        return mb_strtolower(normalizeArabicText($token), 'UTF-8') === self::ARTICLE;
    }

    /**
     * دفعة واحدة: وسم جماعي للموجودين، وإنشاء لمن ليس له سجل.
     *
     * @param  \Illuminate\Support\Collection<int, DeathRecord>  $rows
     * @param  array  $stats
     */
    private function applyBatch($rows, array &$stats, bool $dryRun): void
    {
        $rowIdsByIdentity = [];
        $nameByIdentity = [];

        foreach ($rows as $row) {
            // الهوية عمود نصي: تُقارَن نصاً وإلا أُلغى استعمال المؤشر في deaths_list.
            $identity = trim((string) $row->identity_number);

            if ($identity === '' || ! preg_match('/^\d{1,20}$/', $identity)) {
                $stats['invalid']++;
                continue;
            }

            $rowIdsByIdentity[$identity][] = (int) $row->id;
            if (! isset($nameByIdentity[$identity])) {
                $nameByIdentity[$identity] = (string) $row->name;
            }
        }

        if ($rowIdsByIdentity === []) {
            return;
        }

        $identities = array_keys($rowIdsByIdentity);

        $found = DB::connection('civilregistry')->table('persons')
            ->whereIn('CI_ID_NUM', $identities)
            ->pluck('CI_ID_NUM')
            ->map(fn ($value) => (string) (int) trim((string) $value))
            ->unique()
            ->all();

        $existing = array_fill_keys($found, true);

        $flag = [];
        $create = [];

        foreach ($identities as $identity) {
            if (isset($existing[$identity])) {
                $flag[$identity] = $rowIdsByIdentity[$identity];
            } else {
                $create[$identity] = $rowIdsByIdentity[$identity];
            }

            if ($dryRun && count($stats['samples']) < self::SAMPLES) {
                $stats['samples'][] = $this->sample($identity, $nameByIdentity[$identity], isset($existing[$identity]));
            }
        }

        if ($flag !== []) {
            $stats['flagged'] += $this->flagExisting($flag, $dryRun);
        }

        if ($create !== []) {
            $stats['created'] += $this->createMissing($create, $nameByIdentity, $stats, $dryRun);
        }
    }

    /**
     * @param  array<string, array<int>>  $rowIdsByIdentity
     */
    private function flagExisting(array $rowIdsByIdentity, bool $dryRun): int
    {
        $deathRowIds = array_merge(...array_values($rowIdsByIdentity));

        if ($dryRun) {
            return count($deathRowIds);
        }

        $persons = array_map(fn (string $identity) => (int) $identity, array_keys($rowIdsByIdentity));

        foreach (array_chunk($persons, self::WRITE_BATCH) as $chunk) {
            DB::connection('civilregistry')->table('persons')
                ->whereIn('CI_ID_NUM', $chunk)
                ->where(fn ($query) => $query->whereNull('CI_DEAD_DT')->orWhere('CI_DEAD_DT', 0))
                ->update(['CI_DEAD_DT' => 1, 'updated_at' => now()]);
        }

        $this->markRows($deathRowIds, self::MATCH_FLAGGED);

        return count($deathRowIds);
    }

    /**
     * @param  array<string, array<int>>  $rowIdsByIdentity
     * @param  array<string, string>      $nameByIdentity
     * @param  array  $stats
     */
    private function createMissing(array $rowIdsByIdentity, array $nameByIdentity, array &$stats, bool $dryRun): int
    {
        $created = 0;

        foreach ($rowIdsByIdentity as $identity => $deathRowIds) {
            $parts = self::splitFullName($nameByIdentity[$identity] ?? null);

            if (in_array(self::UNKNOWN_PART, [$parts['CI_FATHER_ARB'], $parts['CI_FAMILY_ARB']], true)) {
                $stats['placeholder']++;
            }

            if ($dryRun) {
                $created++;
                continue;
            }

            $payload = [
                'CI_ID_NUM' => (int) $identity,
                'CI_DEAD_DT' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ] + $parts;

            try {
                DB::connection('civilregistry')->table('persons')->insert($payload);
                $this->markRows($deathRowIds, self::MATCH_CREATED);
                $created++;
            } catch (\Throwable $exception) {
                // الازدحام على هوية واحدة: السجل صار موجوداً، فيُوسَم بدل أن يُنشَأ.
                $alreadyExists = DB::connection('civilregistry')->table('persons')
                    ->where('CI_ID_NUM', (int) $identity)->exists();

                if (! $alreadyExists) {
                    $stats['invalid']++;
                    Log::warning('death merge insert failed', [
                        'identity' => $identity,
                        'reason'   => $exception->getMessage(),
                    ]);
                    continue;
                }

                DB::connection('civilregistry')->table('persons')
                    ->where('CI_ID_NUM', (int) $identity)
                    ->where(fn ($query) => $query->whereNull('CI_DEAD_DT')->orWhere('CI_DEAD_DT', 0))
                    ->update(['CI_DEAD_DT' => 1, 'updated_at' => now()]);

                $this->markRows($deathRowIds, self::MATCH_FLAGGED);
                $stats['flagged'] += count($deathRowIds);
            }
        }

        return $created;
    }

    /**
     * إعادة تقسيم الأسماء التي أنشأها الدمج، بعد تحسين القاعدة.
     *
     * يمسّ من أُنشئ له سجل فقط (civil_matched = 2): أما من وُسِم فاسمه وأبوه وجدّه
     * من السجل المدني نفسه، وملف الوفيات لا حقّ له في تعديلها.
     *
     * Lookup لكل هوية على حده لا join بين العمودين: identity_number نصّ و CI_ID_NUM رقم،
     * والمقارنة بينهما تُبطل الفهرس الفريد فتُ scanned الجدول كلّه لكل صفّ.
     *
     * @return array{checked: int, changed: int, missing: int, samples: array, finished: bool}
     */
    public function resplit(?int $limit = null, bool $dryRun = false): array
    {
        $stats = ['checked' => 0, 'changed' => 0, 'missing' => 0, 'samples' => [], 'finished' => false];
        $cursor = 0;
        $seen = [];

        while (true) {
            $take = self::CHUNK;

            if ($limit !== null) {
                $remaining = $limit - $stats['checked'];

                if ($remaining <= 0) {
                    return $stats + ['finished' => false];
                }

                $take = min($take, $remaining);
            }

            $rows = DB::connection('civilregistry')->table('deaths_list')
                ->select(['id', 'identity_number', 'name'])
                ->where('civil_matched', self::MATCH_CREATED)
                ->where('id', '>', $cursor)
                ->orderBy('id')
                ->limit($take)
                ->get();

            if ($rows->isEmpty()) {
                $stats['finished'] = true;
                break;
            }

            $cursor = (int) $rows->pluck('id')->max();

            foreach ($rows as $row) {
                $identity = trim((string) $row->identity_number);

                if ($identity === '' || ! preg_match('/^\d{1,20}$/', $identity) || isset($seen[$identity])) {
                    continue;
                }

                $seen[$identity] = true;
                $stats['checked']++;

                $person = DB::connection('civilregistry')->table('persons')
                    ->select(['ID', 'CI_FIRST_ARB', 'CI_FATHER_ARB', 'CI_GRAND_FATHER_ARB', 'CI_FAMILY_ARB'])
                    ->where('CI_ID_NUM', (int) $identity)
                    ->first();

                if (! $person) {
                    $stats['missing']++;
                    continue;
                }

                $parts = self::splitFullName((string) $row->name);
                $current = [
                    'CI_FIRST_ARB' => (string) $person->CI_FIRST_ARB,
                    'CI_FATHER_ARB' => (string) $person->CI_FATHER_ARB,
                    'CI_GRAND_FATHER_ARB' => $person->CI_GRAND_FATHER_ARB === null ? null : (string) $person->CI_GRAND_FATHER_ARB,
                    'CI_FAMILY_ARB' => (string) $person->CI_FAMILY_ARB,
                ];

                if ($current === $parts) {
                    continue;
                }

                if (count($stats['samples']) < self::SAMPLES) {
                    $stats['samples'][] = ['identity' => $identity, 'name' => (string) $row->name, 'before' => $current, 'after' => $parts];
                }

                if ($dryRun) {
                    $stats['changed']++;
                    continue;
                }

                DB::connection('civilregistry')->table('persons')
                    ->where('ID', (int) $person->ID)
                    ->update($parts + ['updated_at' => now()]);

                $stats['changed']++;
            }
        }

        return $stats;
    }

    /**
     * عيّنة تُعرض قبل التنفيذ: الاسم الأصلي وأجزاءه الأين ستذهب.
     *
     * @return array<string, string|null>
     */
    private function sample(string $identity, string $name, bool $existed): array
    {
        $parts = self::splitFullName($name);

        return [
            'identity'  => $identity,
            'name'      => $name,
            'action'    => $existed ? 'وسم' : 'إنشاء',
            'first'     => $parts['CI_FIRST_ARB'],
            'father'    => $parts['CI_FATHER_ARB'],
            'grand'     => $parts['CI_GRAND_FATHER_ARB'],
            'family'    => $parts['CI_FAMILY_ARB'],
        ];
    }

    /**
     * إخراج الصفوف من pending دفعة واحدة؛ تُحدَّد الحالة لكل مجموعة على حده.
     *
     * @param  array<int>  $deathRowIds
     */
    private function markRows(array $deathRowIds, int $state): void
    {
        foreach (array_chunk(array_values(array_unique($deathRowIds)), self::WRITE_BATCH) as $chunk) {
            DB::connection('civilregistry')->table('deaths_list')
                ->whereIn('id', $chunk)
                ->where('civil_matched', 0)
                ->update(['civil_matched' => $state, 'updated_at' => now()]);
        }
    }

    private function counters(int $cursor): array
    {
        return [
            'processed'   => 0,
            'flagged'     => 0,
            'created'     => 0,
            'placeholder' => 0,
            'invalid'     => 0,
            'cursor'      => $cursor,
        ];
    }

    private function blankProgress(string $phase): array
    {
        return [
            'phase'    => $phase,
            'finished' => false,
            'started'  => now()->toDateTimeString(),
        ];
    }

    private function saveProgress(array $stats): void
    {
        unset($stats['samples']);
        $stats['updated'] = now()->toDateTimeString();
        $stats['remaining'] = max(0, ($stats['pending'] ?? 0) - $stats['processed']);
        Cache::put(self::CURSOR_KEY, (int) $stats['cursor'], self::PROGRESS_TTL);
        Cache::put(self::PROGRESS_KEY, $stats, self::PROGRESS_TTL);
    }
}
