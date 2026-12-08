<?php

namespace App\Jobs;

use App\Http\Controllers\Admin\RecordsManagementEditController;
use App\Services\ExportStatus;
use App\Support\FamilyReportExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * يبني «تقرير العائلة» في الخلفية ويكتبه على القرص.
 *
 * الهدف: نقل بناء الـ PDF (4–7 ثوانٍ + ~11 ميغابايت) خارج الطلب HTTP، لأن
 * المتصفح كان ينتظر داخل تبويب فارغ عبر Cloudflare فيبدو وكأن الزر لا يعمل.
 * المنطق المُصدِّر نفسه لم يُعد كتابته: تُستدعى نفس دالة المتحكم لتبقى مخرجات
 * التقرير مطابقة تماماً للسابق.
 */
class GenerateFamilyReportPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 240;

    /**
     * @param array<string, string> $params بارامترات التقرير (person_type/member_id/additional_id/sponsor_id)
     */
    public function __construct(
        protected int $recordId,
        protected array $params,
        protected string $statusKey,
        protected int $userId,
    ) {
    }

    public function handle(): void
    {
        ExportStatus::running($this->statusKey, ['message' => 'جارٍ تجهيز التقرير...']);

        try {
            $report = $this->renderPdf();
            $path = FamilyReportExport::pathFor($this->statusKey);

            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }

            if (file_put_contents($path, $report['pdf']) === false) {
                throw new \RuntimeException('تعذّر كتابة ملف التقرير على القرص');
            }

            ExportStatus::finish($this->statusKey, [
                'message'       => 'التقرير جاهز',
                'file'          => basename($path),
                'download_name' => $report['name'],
                'file_size'     => strlen($report['pdf']),
                'user_id'       => $this->userId,
                'processed'     => 1,
                'success'       => 1,
                'failed'        => 0,
            ]);
        } catch (\Throwable $e) {
            Log::error('Family report background build failed', [
                'record_id'  => $this->recordId,
                'status_key' => $this->statusKey,
                'message'    => $e->getMessage(),
            ]);
            ExportStatus::fail($this->statusKey, $e->getMessage());
        }
    }

    /**
     * توليد بايتات الـ PDF عبر مسار التصدير الحالي نفسه.
     *
     * @return array{pdf: string, name: string}
     */
    protected function renderPdf(): array
    {
        $controller = app(RecordsManagementEditController::class);
        $request = Request::create('/internal/family-report', 'GET', $this->params + ['engine' => 'chromium']);

        $response = $controller->exportFamilyReport($this->recordId, $request);
        $pdf = FamilyReportExport::bytesFrom($response);

        if (!str_starts_with($pdf, '%PDF')) {
            throw new \RuntimeException('لم يُنتَج ملف PDF صالح');
        }

        return ['pdf' => $pdf, 'name' => $this->reportFileName($response)];
    }

    /**
     * اسم الملف الذي كان المتصفح يراه سابقاً (family_report_{person_id}.pdf).
     */
    private function reportFileName($response): string
    {
        $disposition = (string) $response->headers->get('Content-Disposition', '');

        if (preg_match('/filename="?([^";]+\.pdf)"?/i', $disposition, $match)) {
            return basename($match[1]);
        }

        return 'family_report_' . $this->recordId . '.pdf';
    }
}
