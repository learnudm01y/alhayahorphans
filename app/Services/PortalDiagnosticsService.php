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

    /**
     * سقف الملفات لكل مصدر داخل العائلة لا للعائلة كلها: على الإنتاج عائلة العمال
     * فيها ثلاثة ملفات face_check يومية وثلاثة ملفات worker، وسقفٌ واحد كان يُسقط
     * face_check كاملة إذا كانت ملفات worker أحدث.
     */
    private const MAX_FILES_PER_SOURCE = 3;

    private const LEVELS = ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    /**
     * مسارات البوابة كما في routes/web.php و routes/api_v4.php — لا مسار مختلق:
     * الحفظ الحقيقي تحت /users/generalRegistration (السطر 148) وهو الذي يُلقي ⛔/💥.
     */
    private const PORTAL_PREFIXES = ['/user/general-registration', '/users/generalRegistration', '/api/client-log', '/api/mobile/v4/'];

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
        $rows = array_merge($rows, $this->serverRows($notices, $bytesRead), $this->failedJobRows());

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

    /** @param list<string> $prefixes @return list<string> الأحدث أولًا، بسقف لكل مصدر. */
    private function files(string $dir, array $prefixes): array
    {
        $found = [];
        foreach ($prefixes as $prefix) {
            $group = array_merge(
                glob($dir.'/'.$prefix.'*.log', GLOB_NOSORT) ?: [],
                glob($dir.'/'.$prefix.'*.log.[0-9]*', GLOB_NOSORT) ?: []
            );
            $group = array_values(array_unique(array_filter($group, 'is_file')));
            usort($group, static function ($a, $b): int {
                return (int) @filemtime($b) <=> (int) @filemtime($a);
            });
            $found = array_merge($found, array_slice($group, 0, self::MAX_FILES_PER_SOURCE));
        }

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
            'who' => (string) $described['who'],
            'now' => (string) $described['now'],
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
            'title' => '', 'detail' => '', 'who' => 'المبرمج',
            'now' => 'افتح «التفصيل» وانسخ رمز الحادثة للمبرمج.',
            'cause' => '', 'action' => 'اقرأ سطر اللوغ الخام في التفصيل.',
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
    private function serverRows(array &$notices, int &$bytes): array
    {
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
        $row['who'] = $status >= 500 ? 'المبرمج' : 'موظف الجمعية';
        $row['now'] = $status >= 500
            ? 'المستخدم يرى صفحة خطأ الآن. إن تكرر لعدة مستخدمين أرسل رمز الحادثة للمبرمج فورًا.'
            : 'غالبًا انتهاء جلسة أو ملف مرفوض: اطلب من المكفول إعادة تحميل الصفحة والمحاولة.';
        $row['status'] = $status;
        $row['ip'] = $m[1];
        $row['page'] = $path;

        return $row;
    }

    private function accessTitle(int $status): string
    {
        return [
            400 => 'طلب من صفحة المستخدم مرفوض (400)',
            401 => 'انتهت جلسة المستخدم فلم يُسمح له بالمتابعة (401)',
            403 => 'الموقع منع هذا الطلب (403)',
            404 => 'الصفحة أو الملف المطلوب غير موجود (404)',
            408 => 'انقطع الاتصال قبل اكتمال الطلب (408)',
            413 => 'الملف المرفوع أكبر من الحد المسموح (413)',
            499 => 'أغلق المستخدم الصفحة قبل اكتمال الطلب (499)',
            500 => 'خطأ في الموقع أثناء تنفيذ الطلب (500)',
            502 => 'خادم الموقع متوقف لحظة (502)',
            503 => 'الموقع في وضع صيانة أو مشغول (503)',
            504 => 'انتهت مهلة انتظار خادم الموقع (504)',
        ][$status] ?? 'استجابة رقم ' . $status . ' على مسار المستخدم';
    }

    private function isPortalPath(string $path): bool
    {
        // صفحة التسجيل العامة نفسها تُقدَّم من الجذر (routes/web.php:147)؛ مطابقة تامة
        // لا بادئة، وإلا صار كل مسار في اللوغ «مسار بوابة».
        if ($path === '/') {
            return true;
        }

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
        $row['title'] = $this->nginxErrorTitle($body);
        $row['detail'] = mb_substr(trim($body), 0, 180);
        $row['raw'] = mb_substr($line, 0, 400);
        $row['cause'] = $row['severity'] === 'حرج'
            ? 'PHP-FPM لم يرد في الوقت؛ المستخدم يرى 502/504.'
            : 'ملف أو صلاحية على القرص؛ غالبًا مجلد الرفع أو storage:link.';
        $row['who'] = $row['severity'] === 'حرج' ? 'المبرمج' : 'لا يحتاج إجراء';
        $row['now'] = $row['severity'] === 'حرج'
            ? 'إن تكرر في نفس الوقت لعدة مستخدمين أرسل رمز الحادثة للمبرمج فورًا.'
            : 'لا يوقف عمل المستخدمين؛ أرسل الرمز للمبرمج إن لاحظت مرفقات لا تُرفع.';
        $row['ip'] = preg_match('#client: ([0-9.]+)#', $line, $c) === 1 ? $c[1] : '';

        return $row;
    }

    private function nginxErrorTitle(string $body): string
    {
        foreach ([
            'upstream timed out' => 'خادم الموقع تأخر في الردّ',
            'connect() failed' => 'خادم الموقع غير متصل',
            'primary script unknown' => 'ملف التنفيذ غير موجود على الخادم',
            'No such file or directory' => 'ملف غير موجود على القرص',
            'Permission denied' => 'الموقع لا يملك صلاحية فتح الملف',
            'open()' => 'تعذّر فتح ملف',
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
    private function failedJobRows(): array
    {
        if (!Schema::hasTable('failed_jobs')) {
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
            $row['who'] = $described['who'];
            $row['now'] = 'لا تُعِد تشغيل المهمة من اللوحة قبل معرفة السبب: أرسل رمز الحادثة مع رقم الملف للمبرمج.';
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
            // التبويب والعدّ من عائلة الصفّ نفسها (R-T3fam): التصفية بمصدر الملف
            // كانت تُظهر الصفّ في تبويب وتعدّه في آخر.
            if ($filters['source'] !== 'all' && $row['family'] !== $filters['source']) {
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
                    // العنوان المبسّط لم يعد يحمل نص اللوغ، فالبحث عن كلمة خام
                    // «يقتل» النتائج لولا هذان الحقلان.
                    $row['detail'], $row['who'],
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
