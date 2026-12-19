<?php

namespace App\Support;

use App\Models\FaceMatchSetting;
use Illuminate\Support\Facades\Schema;

/**
 * القيمة الفعّالة لإعدادات فحص الوجوه: صف face_match_settings إن كان صالحاً، وإلا config (أي .env).
 * مسجّلة scoped فتُقرأ القاعدة مرة لكل طلب/مهمة طابور لا مرة لكل عامل.
 */
final class FaceMatchingSettings
{
    public const FIELDS = [
        'deletion_enabled' => ['type' => 'bool', 'config' => 'face_matching.deletion_enabled', 'label' => 'النقل التلقائي للسلة'],
        'auto_threshold' => ['type' => 'float', 'min' => 0.05, 'max' => 0.90, 'config' => 'face_matching.auto_threshold', 'label' => 'عتبة المطابقة المؤكدة'],
        'review_threshold' => ['type' => 'float', 'min' => 0.05, 'max' => 0.95, 'config' => 'face_matching.review_threshold', 'label' => 'عتبة المراجعة'],
        'trash_retention_days' => ['type' => 'int', 'min' => 7, 'max' => 365, 'config' => 'face_matching.trash_retention_days', 'label' => 'بقاء الملف في السلة (يوم)'],
        'result_ttl_days' => ['type' => 'int', 'min' => 1, 'max' => 90, 'config' => 'face_matching.result_ttl_days', 'label' => 'عمر نتائج الفحص (يوم)'],
        'images_per_run' => ['type' => 'int', 'min' => 1, 'max' => 20, 'config' => 'face_matching.images_per_run', 'label' => 'صور كل دورة عمل'],
        'calibration_sample_size' => ['type' => 'int', 'min' => 10, 'max' => 1000, 'config' => 'face_matching.calibration_sample_size', 'label' => 'حجم عينة المعايرة'],
        'min_score' => ['type' => 'float', 'min' => 0.05, 'max' => 0.95, 'config' => 'face_matching.process.min_score', 'label' => 'أدنى درجة كشف وجه'],
        'min_face_width' => ['type' => 'int', 'min' => 20, 'max' => 400, 'config' => 'face_matching.process.min_face_width', 'label' => 'أدنى عرض وجه (بكسل)'],
        'dominance_ratio' => ['type' => 'float', 'min' => 1.0, 'max' => 5.0, 'config' => 'face_matching.process.dominance_ratio', 'label' => 'نسبة هيمنة الوجه'],
        'max_side' => ['type' => 'int', 'min' => 400, 'max' => 4000, 'config' => 'face_matching.process.max_side', 'label' => 'أقصى ضلع للصورة (بكسل)'],
        'budget_ms' => ['type' => 'int', 'min' => 1000, 'max' => 120000, 'config' => 'face_matching.process.budget_ms', 'label' => 'ميزانية المعالجة (ملي ثانية)'],
        'timeout_seconds' => ['type' => 'int', 'min' => 10, 'max' => 600, 'config' => 'face_matching.process.timeout_seconds', 'label' => 'مهلة العملية (ثانية)'],
    ];

    private const PROCESS_KEYS = ['timeout_seconds', 'budget_ms', 'max_side', 'min_score', 'min_face_width', 'dominance_ratio'];

    private ?array $stored = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::class);
    }

    public static function deletionEnabled(): bool
    {
        return (bool) self::current()->value('deletion_enabled');
    }

    public static function autoThreshold(): float
    {
        return (float) self::current()->value('auto_threshold');
    }

    public static function reviewThreshold(): float
    {
        return (float) self::current()->value('review_threshold');
    }

    public static function trashRetentionDays(): int
    {
        return max(1, (int) self::current()->value('trash_retention_days'));
    }

    public static function resultTtlDays(): int
    {
        return max(1, (int) self::current()->value('result_ttl_days'));
    }

    public static function imagesPerRun(): int
    {
        return max(1, min(20, (int) self::current()->value('images_per_run')));
    }

    public static function calibrationSampleSize(): int
    {
        return max(1, (int) self::current()->value('calibration_sample_size'));
    }

    public static function process(): array
    {
        $settings = self::current();

        return array_combine(self::PROCESS_KEYS, array_map(fn (string $key) => $settings->value($key), self::PROCESS_KEYS));
    }

    public static function source(string $key): string
    {
        return self::current()->storedValue($key) !== null ? 'db' : 'env';
    }

    public function value(string $key): bool|int|float
    {
        $field = self::FIELDS[$key];
        $stored = $this->storedValue($key);

        return self::cast($field, $stored ?? config($field['config']));
    }

    public static function isValid(string $key, mixed $raw): bool
    {
        $field = self::FIELDS[$key];
        $raw = trim((string) $raw);

        if ($field['type'] === 'bool') {
            return in_array($raw, ['0', '1'], true);
        }
        if (!is_numeric($raw) || ($field['type'] === 'int' && filter_var($raw, FILTER_VALIDATE_INT) === false)) {
            return false;
        }

        return (float) $raw >= $field['min'] && (float) $raw <= $field['max'];
    }

    private function storedValue(string $key): ?string
    {
        $raw = $this->stored()[$key] ?? null;

        return $raw !== null && self::isValid($key, $raw) ? trim($raw) : null;
    }

    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            $this->stored = Schema::hasTable('face_match_settings')
                ? FaceMatchSetting::query()->whereNotNull('value')->pluck('value', 'key')->map(fn ($v) => (string) $v)->all()
                : [];
        } catch (\Throwable) {
            $this->stored = [];
        }

        return $this->stored;
    }

    private static function cast(array $field, mixed $value): bool|int|float
    {
        return match ($field['type']) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'int' => (int) $value,
            default => (float) $value,
        };
    }
}
