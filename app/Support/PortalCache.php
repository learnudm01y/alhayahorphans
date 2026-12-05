<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * غلاف آمن حول الكاش لصفحة التسجيل العامة ومسار البحث في السجل المدني.
 *
 * عطل مخزن الكاش (صلاحيات storage/framework/cache/data، قرص ممتلئ، تعطل redis)
 * ليس له أي علاقة بصحة بيانات المقدِّم، لذلك لا يجوز أن يحوّل حفظ الطلب إلى 500
 * ولا أن يُفقد المستخدم رسالة السبب العربية. العمليات هنا تسقط تدريجياً:
 * نتابع بدون كاش ونُسجّل تحذيراً واحداً في الطلب لنتمكن من التشخيص لاحقاً.
 */
class PortalCache
{
    private static ?float $lastReportAt = null;

    /**
     * قراءة مع إعادة حساب عند الغياب. عند تعطل الكاش تُنفَّذ الدالة مباشرة
     * فتُقرأ البيانات من مصدرها الحقيقي دون تخزين.
     */
    public static function remember(string $key, int $ttl, Closure $value): mixed
    {
        try {
            $cached = Cache::get($key);
        } catch (\Throwable $e) {
            self::report('get', $key, $e);

            return $value();
        }

        if ($cached !== null) {
            return $cached;
        }

        $fresh = $value();

        try {
            Cache::put($key, $fresh, $ttl);
        } catch (\Throwable $e) {
            self::report('put', $key, $e);
        }

        return $fresh;
    }

    /**
     * حجز معرّف طلب للحماية من التكرار. القيمة false تعني تكراراً مؤكداً فقط؛
     * حين لا يمكن الثقة بالكاش نسمح بالمتابعة لأن قاعدة البيانات تحتفظ
     * بحمايتها الخاصة (فحص رقم الملف ومعالجة خطأ التكرار 1062).
     */
    public static function reserve(string $key, mixed $value, int $ttl): bool
    {
        try {
            return Cache::add($key, $value, $ttl);
        } catch (\Throwable $e) {
            self::report('add', $key, $e);

            return true;
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Cache::get($key);
        } catch (\Throwable $e) {
            self::report('get', $key, $e);

            return $default;
        }

        return $value ?? $default;
    }

    public static function put(string $key, mixed $value, int $ttl): void
    {
        try {
            Cache::put($key, $value, $ttl);
        } catch (\Throwable $e) {
            self::report('put', $key, $e);
        }
    }

    public static function forget(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (\Throwable $e) {
            self::report('forget', $key, $e);
        }
    }

    /** قفل الحفظ اختياري: null تعني تعذّر تأمين قفل، ويتابع الطلب بدونه. */
    public static function lock(string $name, int $seconds): ?Lock
    {
        try {
            return Cache::lock($name, $seconds);
        } catch (\Throwable $e) {
            self::report('lock', $name, $e);

            return null;
        }
    }

    /**
     * تحذير واحد كل دقيقة لكل عامل: عطل الكاش يتكرر في كل عملية قراءة، والناقل يبقى
     * حياً بين الطلبات في php-fpm، لذا المنطق «مرة واحدة للأبد» يصمّ اللوغات بعد أول عطل.
     */
    private static function report(string $operation, string $key, \Throwable $e): void
    {
        $now = microtime(true);

        if (self::$lastReportAt !== null && ($now - self::$lastReportAt) < 60) {
            return;
        }

        self::$lastReportAt = $now;

        Log::warning('⚠️ مخزن الكاش غير متاح: تم متابعة الطلب بدون كاش', [
            'operation' => $operation,
            'key' => substr($key, 0, 64),
            'path' => request()?->getPathInfo(),
            'detail' => PortalErrorMessages::maskTechnical($e->getMessage()),
        ]);
    }
}
