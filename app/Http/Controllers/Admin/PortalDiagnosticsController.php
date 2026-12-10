<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PortalDiagnosticsService;
use App\Support\PortalDiagnostics\ErrorCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalDiagnosticsController extends Controller
{
    public function __construct(private PortalDiagnosticsService $service) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('admin.dashboard.portal-diagnostics.index', [
            'filters' => $filters,
            'report' => $this->service->report($filters, $request->boolean('fresh')),
            'families' => ['portal' => 'بوابة التسجيل والتحديث', 'browser' => 'متصفحات المستخدمين', 'workers' => 'الطوابير والعمال وفحص الوجوه', 'server' => 'الخادم (nginx)'],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->service->report($this->filters($request), $request->boolean('fresh'))['rows'];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('أخطاء البوابة');

        // الأعمدة المبسّطة أولًا: الملف يُفتح غالبًا من غير مبرمج، والتقسيم بالعمود
        // لا يحتاج شرحًا. الأعمدة التقنية تأتي بعده لمن يفتحه debugging.
        $headers = ['الوقت', 'رمز الحادثة', 'ماذا حدث', 'مَن يتصرّف', 'ما الخطوة الآن؟', 'الاسم', 'رقم الهوية', 'رقم الملف', 'درجة الخطورة', 'العائلة', 'رمز الخطأ', 'كيف عُرفت', 'HTTP', 'المضيف', 'التفصيل', 'السبب التقني', 'إجراء المبرمج'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:Q1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '009EF7']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $line = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['when'], $row['incident'], $row['title'], $row['who'], $row['now'],
                $row['name'], $row['identity'], $row['file_no'], $row['severity'], $row['family'],
                $row['code'], $row['identity_source'], $row['status'], $row['host'], $row['detail'],
                $row['cause'], $row['action'],
            ], null, 'A'.$line);
            // الهوية تُحفظ نصًا: التنسيق الرقمي يُسقط الأصفار السابقة
            $sheet->getStyle('G'.$line)->getNumberFormat()->setFormatCode('@');
            $line++;
        }

        $name = 'portal-diagnostics-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function filters(Request $request): array
    {
        $from = strtotime((string) $request->query('from')) ?: (time() - 86400);
        $to = strtotime((string) $request->query('to')) ?: time();

        return [
            'from' => min($from, $to),
            'to' => max($from, $to),
            'source' => in_array((string) $request->query('source'), ['portal', 'browser', 'workers', 'server'], true)
                ? (string) $request->query('source') : 'all',
            'severity' => in_array((string) $request->query('severity'), ErrorCatalog::SEVERITIES, true)
                ? (string) $request->query('severity') : 'all',
            'unknown_only' => $request->boolean('unknown_only'),
            'q' => mb_substr(trim((string) $request->query('q')), 0, 60),
            'noise' => $request->boolean('noise'),
        ];
    }
}
