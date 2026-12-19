<?php

namespace App\Jobs;

use App\Http\Controllers\Admin\SponsorshipController;
use App\Services\ExportStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportSponsorshipsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;
    public bool $failOnTimeout = true;

    public function __construct(
        public string $path,
        public array $options,
        public string $importId,
        public int $userId,
    ) {
    }

    public function handle(): void
    {
        $key = 'sponsorship_import:' . $this->importId;
        $status = ExportStatus::get($key);
        if ($status && in_array($status['stage'], ['completed', 'failed'], true)) {
            return;
        }
        $lock = Cache::lock($key . ':worker', $this->timeout + 60);
        if (!$lock->get()) {
            return;
        }
        try {
            ExportStatus::running($key, [
                'user_id' => $this->userId, 'import_id' => $this->importId,
                'message' => 'جارٍ فحص البيانات والاستيراد في الخلفية',
            ]);
            $request = Request::create('/admin/sponsorships/import', 'POST', $this->options, [], [
                'excel_file' => new UploadedFile(Storage::disk('local')->path($this->path), basename($this->path), null, null, true),
            ]);
            $response = app(SponsorshipController::class)->runImport($request, $this->userId,
                function (int $processed, int $total, int $success, int $failed) use ($key): void {
                    ExportStatus::progress($key, $processed, $success, $failed, $total);
                });
            $result = $response->getData(true);
            if ($response->getStatusCode() >= 400 || !($result['success'] ?? false)) {
                throw new \RuntimeException($result['message'] ?? 'تعذر إكمال الاستيراد');
            }
            ExportStatus::finish($key, [
                'result' => $result, 'message' => 'اكتملت عملية الاستيراد',
                'processed' => $result['summary']['total'], 'total' => $result['summary']['total'],
                'success' => $result['summary']['success'], 'failed' => $result['summary']['errors'],
            ]);
        } catch (Throwable $e) {
            $this->failed($e);
            throw $e;
        } finally {
            Storage::disk('local')->delete($this->path);
            $lock->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        $key = 'sponsorship_import:' . $this->importId;
        if ((ExportStatus::get($key)['stage'] ?? null) === 'completed') {
            return;
        }
        Log::error('Sponsorship background import failed', ['import_id' => $this->importId, 'exception' => $exception]);
        ExportStatus::fail($key, 'تعذر إكمال الاستيراد. قد تكون بعض الصفوف حُفظت؛ راجع النتيجة قبل إعادة المحاولة.');
        Storage::disk('local')->delete($this->path);
    }
}
