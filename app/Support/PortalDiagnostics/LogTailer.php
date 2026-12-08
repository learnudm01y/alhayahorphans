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
     * سياق JSON أضخم من هذا لا يُفكَّ: يبقى داخل الرسالة المحسومة. بدونه يعود التسريب
     * الذي منعه حدّ الرسالة، لأن `context` يُخزَّن في الكاش كما هو وتُقرأ منه الهوية.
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
