<?php

namespace App\Support;

/**
 * مفاتيح وملفات بناء «تقرير العائلة» في الخلفية.
 *
 * المفتاح يميّز بناءً واحداً لكل (سجل + شخص + جمعية) حتى لا يتداخل بناء
 * شخصين، ويُشتق منه اسم الملف على القرص بلا تخزين مسار في قاعدة البيانات.
 */
final class FamilyReportExport
{
    private const PREFIX = 'export_status:family_report:';

    /** البارامترات التي تغيّر مضمون التقرير فعلياً. */
    private const PARAM_KEYS = ['person_type', 'member_id', 'additional_id', 'sponsor_id'];

    public const FILE_PATTERN = '/^family_report_\d+_[0-9a-f]{12}\.pdf$/';

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    public static function paramsFrom(array $query): array
    {
        $params = [];
        foreach (self::PARAM_KEYS as $key) {
            $value = trim((string) ($query[$key] ?? ''));
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        ksort($params);

        return $params;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function statusKey(int $recordId, array $params): string
    {
        return self::PREFIX . $recordId . ':' . substr(md5(json_encode(self::paramsFrom($params))), 0, 12);
    }

    public static function isValidStatusKey(string $key): bool
    {
        return (bool) preg_match('/^' . preg_quote(self::PREFIX, '/') . '\d+:[0-9a-f]{12}$/', $key);
    }

    /**
     * بايتات الـ PDF من استجابة المتحكم: الاستجابة المباشرة تحمل المحتوى،
     * أما استجابة Snappy الاحتياطية فتبث المحتوى أثناء الإرسال فقط.
     */
    public static function bytesFrom($response): string
    {
        if ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            ob_start();
            $response->sendContent();

            return (string) ob_get_clean();
        }

        return (string) $response->getContent();
    }

    public static function directory(): string
    {
        return storage_path('app/family-reports');
    }

    public static function pathFor(string $statusKey): string
    {
        if (!self::isValidStatusKey($statusKey)) {
            throw new \InvalidArgumentException('مفتاح حالة تقرير غير صالح');
        }

        [$recordId, $hash] = explode(':', substr($statusKey, strlen(self::PREFIX)));

        return self::directory() . DIRECTORY_SEPARATOR . "family_report_{$recordId}_{$hash}.pdf";
    }

    public static function downloadUrl(string $statusKey): string
    {
        return route('admin.records.management.familyReportExportDownload', ['key' => $statusKey]);
    }

    /**
     * حذف ملفات التقارير التي لم تُنزَّل، لأن حجم التقرير الواحد ~11 ميغابايت.
     *
     * @return int عدد الملفات المحذوفة
     */
    public static function prune(int $olderThanSeconds): int
    {
        $directory = self::directory();
        if (!is_dir($directory)) {
            return 0;
        }

        $deadline = time() - $olderThanSeconds;
        $removed = 0;

        foreach (new \GlobIterator($directory . '/family_report_*.pdf') as $file) {
            if ($file->isFile() && $file->getMTime() < $deadline && @unlink($file->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }
}
