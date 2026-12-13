<?php

namespace App\Jobs;

use App\Services\DeathRegistryMergeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * دمج قائمة الوفيات في الخلفية بدل الطلب HTTP: الدمج السابق كان يعلّق في المتصفح
 * حتى يقطعه Cloudflare (524) بينما يبقى العامل يعمل داخل الطلب.
 *
 * كل جولة تعمل حتى مهلة الجولة ثم تُعيد جدولة نفسها من المؤشّر المحفوظ، فلا تُفقَد
 * صفحة منتصف العمل ولا يُعالَج الصف مرتين.
 */
class MergeDeathsIntoRegistryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** أقل من مهلة العامل (300 ث) حتى تُقرأ النتيجة وتُستأنف الجولة بلا قتل العملية */
    public $timeout = 240;

    public $tries = 1;

    /** ثوانٍ العمل المسموح بها في الجولة الواحدة */
    private const ROUND_SECONDS = 180;

    public function __construct(public ?int $limit = null)
    {
    }

    public function handle(DeathRegistryMergeService $service): void
    {
        try {
            $stats = $service->run($this->limit, false, self::ROUND_SECONDS);
        } catch (\Throwable $exception) {
            $service->releaseLock();
            Log::error('دمج الوفيات: توقّفت الجولة بخطأ', ['error' => $exception->getMessage()]);

            throw $exception;
        }

        // قناة خاصّة: الإنتاج يرفع LOG_LEVEL إلى warning فتختفي سطور العدّاد من laravel.log.
        Log::channel('deaths_merge')->info('نهاية جولة', array_diff_key($stats, ['samples' => 1]));

        if (($stats['phase'] ?? '') !== 'yielded') {
            $service->releaseLock();

            return;
        }

        // تجديد القفل قبل التجديل: بينهما لقطة يبدأ فيها مستخدمٌ دمجاً ثانياً فتُكرَّر الصفوف.
        Cache::put(DeathRegistryMergeService::LOCK_KEY, 1, 1800);
        static::dispatch($this->limit)->delay(now()->addSeconds(5));
    }

    public function failed(\Throwable $exception): void
    {
        app(DeathRegistryMergeService::class)->releaseLock();

        Log::error('دمج الوفيات: فشلت المهمة', ['error' => $exception->getMessage()]);
    }
}
