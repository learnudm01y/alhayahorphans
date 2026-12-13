<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\DeathsDataTable;
use App\Http\Controllers\Controller;
use App\Models\DeathRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DeathsController extends Controller
{
    /** شاشة قائمة الوفيات */
    public function index(DeathsDataTable $dataTable, Request $request)
    {
        $statusKey = DeathRecord::statusKey($request->input('status'));

        $counts = [
            'all'   => DeathRecord::query()->count(),
            'dead'  => DeathRecord::query()->statusKey('dead')->count(),
            'alive' => DeathRecord::query()->statusKey('alive')->count(),
        ];
        $counts['unknown'] = $counts['all'] - $counts['dead'] - $counts['alive'];

        $scoped = (string) $statusKey;

        return $dataTable->render('admin.dashboard.deaths.index', [
            'statusKey'  => $scoped,
            'counts'     => $counts,
            'total'      => DeathRecord::query()->statusKey($scoped)->count(),
            // عدّادات الدمج تخص المتوفين فقط — لأن الدمج لا يمسّ الأحياء ولا غير المحددين
            'matched'    => DeathRecord::query()->statusKey('dead')->where('civil_matched', true)->count(),
            'unmatched'  => DeathRecord::query()->statusKey('dead')->where('civil_matched', false)->count(),
            'mergeGate'  => $this->mergeGate(),
        ]);
    }

    /**
     * تنزيل قالب Excel لرفع قائمة الوفيات (٣ أعمدة: رقم الهوية، الاسم، الحالة)
     */
    public function importTemplate()
    {
        try {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('قائمة الوفيات');

            $headers = ['رقم الهوية', 'الاسم', 'الحالة'];
            foreach ($headers as $i => $header) {
                $sheet->setCellValueByColumnAndRow($i + 1, 1, $header);
                $sheet->getStyleByColumnAndRow($i + 1, 1)->getFont()->setBold(true);
            }

            $sheet->getStyle('A1:C1')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFDC3545');
            $sheet->getStyle('A1:C1')->getFont()->getColor()->setARGB('FFFFFFFF');

            // سطر مثال
            $sheet->setCellValue('A2', 123456789);
            $sheet->setCellValue('B2', 'محمد أحمد خالد العبد الله');
            $sheet->setCellValue('C2', 'متوفى');

            foreach (['A', 'B', 'C'] as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            $tempPath = storage_path('app/temp_deaths_template_' . time() . '.xlsx');
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save($tempPath);

            return response()->download($tempPath, 'قالب_قائمة_الوفيات.xlsx')->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return back()->with('error', 'خطأ في إنشاء القالب: ' . $e->getMessage());
        }
    }

    /**
     * رفع قائمة الوفيات من ملف Excel + الدمج التلقائي مع السجل المدني
     * - يقرأ: رقم الهوية، الاسم، الحالة
     * - يحفظ في deaths_list
     * - يضع علامة متوفى (CI_DEAD_DT=1) على كل هوية مطابقة في persons
     */
    public function importFromExcel(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'excel_files' => 'required|array|min:1',
            'excel_files.*' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'excel_files.required' => 'يرجى اختيار ملف واحد على الأقل',
            'excel_files.min' => 'يرجى اختيار ملف واحد على الأقل',
            'excel_files.*.mimes' => 'إحدى الصيغ غير مدعومة. يجب أن يكون XLSX أو XLS أو CSV',
            'excel_files.*.max' => 'أحد الملفات يتجاوز الحد المسموح (10MB)',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()->all()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $files = $request->file('excel_files');
        $userId = auth()->id();

        // مؤشرات إجمالية
        $imported = 0;
        $updated = 0;
        $conflicts = 0;
        $duplicates = 0;
        $merged = 0;
        $notFound = 0;
        $errors = [];
        $unknownStatusValues = []; // قيم الحالة غير المفهومة (قيمة => عدد) ليقراها المشرف
        $processedFileStats = [];

        // كل أرقام الهويات الموجودة مسبقاً في deaths_list مرة واحدة، مع حالتها
        $existing = $this->existingRecordsIndex();

        try {
            foreach ($files as $file) {
                $fileName = $file->getClientOriginalName();
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname());
                } catch (\Throwable $loadErr) {
                    $errors[] = "الملف لا يمكن فتحه ({$fileName}): " . $loadErr->getMessage();
                    $processedFileStats[] = ['file' => $fileName, 'imported' => 0, 'updated' => 0, 'conflicts' => 0, 'duplicates' => 0, 'errors' => 1];
                    continue;
                }

                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->toArray(null, true, true, true);
                $headers = array_shift($rows); // إزالة صف الرؤوس
                $headerMap = $this->buildHeaderMap(is_array($headers) ? $headers : []);

                $fileImported = 0;
                $fileUpdated = 0;
                $fileConflicts = 0;
                $fileDuplicates = 0;
                $fileErrors = 0;
                $batch = [];
                $statusUpgrades = []; // هوية => بيانات التحديث بعد تصعيد الحالة
                $seenInFile = []; // منع تكرار الهوية داخل الملف

                foreach ($rows as $index => $row) {
                    $rowNumber = $index + 2;

                    $cellValues = array_values($row);
                    if (empty(array_filter($cellValues, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                        continue;
                    }

                    $get = fn (array $synonyms) => $this->getCellValue($row, $headerMap, $synonyms);

                    $identity = trim((string) ($get(['رقم الهوية', 'الهوية', 'identity', 'CI_ID_NUM']) ?? ''));

                    if ($identity === '') {
                        $errors[] = "الملف ({$fileName}) السطر {$rowNumber}: رقم الهوية فارغ";
                        $fileErrors++;
                        continue;
                    }
                    if (!preg_match('/^\d+$/', $identity)) {
                        $errors[] = "الملف ({$fileName}) السطر {$rowNumber}: رقم الهوية ({$identity}) غير صالح";
                        $fileErrors++;
                        continue;
                    }

                    $name = trim((string) ($get(['الاسم', 'الاسم الكامل', 'name']) ?? ''));
                    $rawStatus = (string) ($get(DeathRecord::STATUS_HEADERS) ?? '');
                    $status = DeathRecord::normalizeStatus($rawStatus);

                    if ($status === DeathRecord::STATUS_UNKNOWN && trim($rawStatus) !== '') {
                        $sample = mb_substr(trim($rawStatus), 0, 30);
                        $unknownStatusValues[$sample] = ($unknownStatusValues[$sample] ?? 0) + 1;
                    }

                    if (isset($seenInFile[$identity])) {
                        $duplicates++;
                        $fileDuplicates++;
                        continue;
                    }
                    $seenInFile[$identity] = true;

                    // الهوية مسجّلة سابقاً: صعود الحالة يحدّث الصف، والنزول يُبلَّغ ولا يُنفَّذ
                    if (isset($existing[$identity])) {
                        $oldStatus = (string) $existing[$identity]['status'];
                        $comparison = DeathRecord::rank($status) <=> DeathRecord::rank($oldStatus);

                        if ($comparison > 0 && $existing[$identity]['id'] !== null) {
                            $statusUpgrades[] = [
                                'id'          => $existing[$identity]['id'],
                                'status'      => $status,
                                'source_file' => $fileName,
                            ];
                            $existing[$identity]['status'] = $status;
                            $updated++;
                            $fileUpdated++;
                        } elseif ($comparison > 0) {
                            $errors[] = "الملف ({$fileName}) السطر {$rowNumber}: الهوية {$identity} أُضيفت في هذا الرفع بـ«{$oldStatus}» ثم تكرّرت بـ«{$status}» — تُحدَّث في الرفع التالي";
                            $fileErrors++;
                        } elseif ($comparison < 0) {
                            $conflicts++;
                            $fileConflicts++;
                            $errors[] = "الملف ({$fileName}) السطر {$rowNumber}: الهوية {$identity} مسجّلة «{$oldStatus}» وتكرّرت «{$status}» — أُبقيت الحالة الأرفع";
                            $fileErrors++;
                        } else {
                            $duplicates++;
                            $fileDuplicates++;
                        }
                        continue;
                    }

                    $existing[$identity] = ['id' => null, 'status' => $status];

                    $batch[] = [
                        'identity_number' => $identity,
                        'name' => $name,
                        'status' => $status,
                        'civil_matched' => false,
                        'source_file' => $fileName,
                        'imported_by' => $userId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    if (count($batch) >= 500) {
                        $insertedNow = $this->insertBatch($batch, $errors, $fileName, $fileErrors);
                        $imported += $insertedNow;
                        $fileImported += $insertedNow;
                        $batch = [];
                    }
                }

                if (!empty($batch)) {
                    $insertedNow = $this->insertBatch($batch, $errors, $fileName, $fileErrors);
                    $imported += $insertedNow;
                    $fileImported += $insertedNow;
                }

                $this->applyStatusUpgrades($statusUpgrades, $errors, $fileName);

                $processedFileStats[] = [
                    'file' => $fileName,
                    'imported' => $fileImported,
                    'updated' => $fileUpdated,
                    'conflicts' => $fileConflicts,
                    'duplicates' => $fileDuplicates,
                    'errors' => $fileErrors,
                ];

                unset($spreadsheet, $worksheet, $rows, $headers, $headerMap, $batch, $seenInFile, $statusUpgrades);
            }
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'خطأ في معالجة الملفات: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'خطأ في معالجة الملفات: ' . $e->getMessage());
        }

        // ===== الدمج التلقائي مع السجل المدني — يخضع لحدّ السلامة =====
        $gate = $this->mergeGate();
        $mergeSkipped = null;

        if ($gate['blocked']) {
            $mergeSkipped = "الدمج التلقائي متوقّف: {$gate['pending']} من سجلات الوفيات بانتظار الدمج، وهو أكثر من الحد الآمن ({$gate['limit']}). راجع الحالات في القائمة، ثم أكّد الدمج يدوياً إذا كانت صحيحة.";
        } else {
            [$merged, $notFound] = $this->mergeWithCivilRegistry();
        }

        // بناء رسالة التقرير النهائي
        $parts = [];
        if ($imported > 0) {
            $parts[] = "تم رفع {$imported} سجل";
        }
        if ($updated > 0) {
            $parts[] = "تحديث حالة {$updated} سجل";
        }
        if ($merged > 0) {
            $parts[] = "دمج {$merged} مع السجل المدني";
        }
        if ($notFound > 0) {
            $parts[] = "{$notFound} غير موجود في السجل المدني";
        }
        if ($conflicts > 0) {
            $parts[] = "{$conflicts} تعارض حالة أُبقيت فيه الحالة الأرفع";
        }
        if ($duplicates > 0) {
            $parts[] = "تخطي {$duplicates} مكرر";
        }
        if (!empty($unknownStatusValues)) {
            $unknownTotal = array_sum($unknownStatusValues);
            arsort($unknownStatusValues);
            $samples = [];
            foreach (array_slice($unknownStatusValues, 0, 5, true) as $value => $times) {
                $samples[] = "«{$value}»×{$times}";
            }
            $parts[] = "{$unknownTotal} حالة غير مفهومة سُجّلت «غير محدد» (" . implode('، ', $samples) . ')';
        }
        if (!empty($errors)) {
            $parts[] = 'تخطي ' . count($errors) . ' صف بسبب أخطاء';
            \Illuminate\Support\Facades\Log::warning('أخطاء رفع قائمة الوفيات', $errors);
        }
        if ($imported === 0 && $updated === 0 && $merged === 0 && empty($errors)) {
            $parts[] = 'لم يتم العثور على بيانات صالحة في الملفات';
        }
        if ($mergeSkipped !== null) {
            $parts[] = $mergeSkipped;
        }
        $message = implode('، ', $parts);

        $report = '';
        foreach ($processedFileStats as $stat) {
            $report .= "\n• " . $stat['file'] . ': رفع ' . $stat['imported']
                . '، تحديث ' . ($stat['updated'] ?? 0)
                . '، تعارض ' . ($stat['conflicts'] ?? 0)
                . '، مكرر ' . $stat['duplicates'] . '، أخطاء ' . $stat['errors'];
        }

        $result = [
            'success' => $imported > 0 || $updated > 0 || $merged > 0,
            'imported' => $imported,
            'updated' => $updated,
            'conflicts' => $conflicts,
            'merged' => $merged,
            'merge_skipped' => $mergeSkipped,
            'not_found' => $notFound,
            'duplicates' => $duplicates,
            'unknown_status' => array_sum($unknownStatusValues),
            'message' => $message,
            'report' => nl2br(trim($report)),
            'errors_count' => count($errors),
            'errors' => $errors,
        ];

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        if ($imported === 0 && $updated === 0 && $merged === 0 && empty($errors)) {
            return back()->with('error', 'لم يتم العثور على بيانات في الملفات. تأكد من تطابق صف الرؤوس مع القالب.');
        }

        return redirect()->route('civil-registry.deaths.index')->with('success', $message . $report);
    }

    /**
     * إعادة الدمج: تطبيق الوفيات على أي سجلات أُضيفت لاحقاً في persons
     * الدفعة الكبيرة تتطلب تأكيداً صريحاً، فلا تكفي ضغطة زر واحدة لوسم السجل المدني كاملاً.
     */
    public function merge(Request $request)
    {
        $gate = $this->mergeGate();

        if ($gate['blocked'] && !$request->boolean('confirmed')) {
            return redirect()->route('civil-registry.deaths.index')
                ->with('error', "الدمج متوقّف: {$gate['pending']} من سجلات الوفيات بانتظار الدمج، والحد الآمن {$gate['limit']}. راجع الحالات في القائمة، ثم اضغط «تأكيد الدمج» إذا كانت صحيحة.");
        }

        [$merged, $notFound] = $this->mergeWithCivilRegistry();

        $message = "تم دمج {$merged} سجل مع السجل المدني";
        if ($notFound > 0) {
            $message .= "، و{$notFound} غير موجود في السجل المدني";
        }

        return redirect()->route('civil-registry.deaths.index')->with('success', $message);
    }

    /**
     * حذف سجل من قائمة الوفيات
     */
    public function destroy(DeathRecord $death)
    {
        $death->delete();

        return redirect()->route('civil-registry.deaths.index')->with('success', 'تم حذف السجل');
    }

    /* ===================== الدمج مع السجل المدني ===================== */

    /**
     * يضع علامة متوفى (CI_DEAD_DT=1) على كل هوية في deaths_list موجودة في persons
     *
     * السجلات ذات الحالة «حي» أو «غير محدد» مستثناة: وسمها كان يحوّل الأحياء إلى
     * متوفين في السجل المدني نفسه، وهي خطوة لا رجعة فيها من هذه الشاشة.
     * @return array [$merged, $notFound]
     */
    private function mergeWithCivilRegistry(): array
    {
        $merged = 0;
        $notFound = 0;

        // كل الهويات غير المدموجة بعد
        $pending = DeathRecord::query()
            ->statusKey('dead')
            ->where('civil_matched', false)
            ->pluck('identity_number')
            ->map(fn ($v) => trim((string) $v))
            ->unique()
            ->values();

        if ($pending->isEmpty()) {
            return [0, 0];
        }

        foreach ($pending->chunk(500) as $chunk) {
            // جلب الهويات الموجودة فعلياً في persons
            $found = DB::connection('civilregistry')->table('persons')
                ->whereIn('CI_ID_NUM', $chunk->all())
                ->pluck('CI_ID_NUM')
                ->map(fn ($v) => trim((string) $v))
                ->flip();

            foreach ($chunk as $identity) {
                if (isset($found[$identity])) {
                    // وضع علامة الوفاة على السجل المطابق
                    DB::connection('civilregistry')->table('persons')
                        ->where('CI_ID_NUM', $identity)
                        ->where(fn ($q) => $q->whereNull('CI_DEAD_DT')->orWhere('CI_DEAD_DT', 0))
                        ->update(['CI_DEAD_DT' => 1]);

                    DeathRecord::query()
                        ->statusKey('dead')
                        ->whereIn('identity_number', [$identity])
                        ->where('civil_matched', false)
                        ->update(['civil_matched' => true]);

                    $merged++;
                } else {
                    $notFound++;
                }
            }
        }

        return [$merged, $notFound];
    }

    /* ===================== أدوات قراءة الملف ===================== */

    private function insertBatch(array $batch, array &$errors, string $fileName, int &$fileErrors): int
    {
        if (empty($batch)) {
            return 0;
        }

        try {
            DeathRecord::query()->insert($batch);
            return count($batch);
        } catch (\Throwable $e) {
            $inserted = 0;
            foreach ($batch as $row) {
                try {
                    DeathRecord::query()->insert($row);
                    $inserted++;
                } catch (\Throwable $rowErr) {
                    $errors[] = "الملف ({$fileName}) الهوية {$row['identity_number']}: فشل حفظ السجل";
                    $fileErrors++;
                }
            }
            return $inserted;
        }
    }

    private function buildHeaderMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            if ($header === null || trim((string) $header) === '') {
                continue;
            }
            $map[$this->normalizeHeaderKey((string) $header)] = $index;
        }
        return $map;
    }

    private function normalizeHeaderKey(string $header): string
    {
        return mb_strtolower(normalizeArabicText(trim($header)));
    }

    private function getCellValue(array $row, array $headerMap, array $synonyms)
    {
        foreach ($synonyms as $alias) {
            $key = $headerMap[$this->normalizeHeaderKey((string) $alias)] ?? null;
            if ($key !== null && array_key_exists($key, $row) && $row[$key] !== null && trim((string) $row[$key]) !== '') {
                return $row[$key];
            }
        }
        return null;
    }

    /* ===================== حالة السجل وحدود الدمج ===================== */

    /**
     * خريطة هوية => ['id' => , 'status' => ] لكل صفوف deaths_list الحالية.
     * تُحمَّل مرة واحدة لكل رفع، كما كانت قائمة الهويات تُحمَّل قبل ذلك.
     */
    private function existingRecordsIndex(): array
    {
        return DeathRecord::query()
            ->get(['id', 'identity_number', 'status'])
            ->mapWithKeys(fn ($row) => [
                trim((string) $row->identity_number) => [
                    'id'     => $row->id,
                    'status' => (string) $row->status,
                ],
            ])
            ->all();
    }

    /**
     * تصعيد حالة هوية مسجّلة سابقاً (حي/غير محدد => متوفى) بدل تخطّيها كتكرار،
     * مع إعادة civil_matched إلى false حتى يلتقطها الدمج من جديد.
     */
    private function applyStatusUpgrades(array $upgrades, array &$errors, string $fileName): void
    {
        foreach ($upgrades as $upgrade) {
            try {
                DeathRecord::query()
                    ->whereKey($upgrade['id'])
                    ->update([
                        'status'        => $upgrade['status'],
                        'source_file'   => $upgrade['source_file'],
                        'civil_matched' => false,
                        'updated_at'    => now(),
                    ]);
            } catch (\Throwable $e) {
                $rowId = $upgrade['id'];
                $errors[] = "الملف ({$fileName}) السجل {$rowId}: فشل تحديث الحالة";
            }
        }
    }

    /**
     * حدّ السلامة للدمج: كم سجلاً معلّقاً، وما أقصى دفعة تُقبل بلا تأكيد صريح.
     * الحدّان من config/deaths_merge.php حتى يُضبطا على السيرفر بلا تعديل كود.
     */
    private function mergeGate(): array
    {
        $pending = DeathRecord::query()
            ->statusKey('dead')
            ->where('civil_matched', false)
            ->count();

        $maxRows = max(1, (int) config('deaths_merge.auto_max_rows', 500));
        $maxRatio = (float) config('deaths_merge.auto_max_ratio', 0.05);
        $registrySize = $this->registrySize();

        $limit = $registrySize > 0
            ? min($maxRows, max(1, (int) floor($registrySize * $maxRatio)))
            : $maxRows;

        return [
            'pending' => $pending,
            'limit'   => $limit,
            'blocked' => $pending > $limit,
        ];
    }

    /** حجم جدول persons — يُحسب مرة واحدة في الطلب، والفشل لا يوقف الشاشة */
    private function registrySize(): int
    {
        static $size = null;

        if ($size === null) {
            try {
                $size = (int) DB::connection('civilregistry')->table('persons')->count();
            } catch (\Throwable $e) {
                $size = 0;
            }
        }

        return $size;
    }
}
