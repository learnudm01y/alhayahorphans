<?php

namespace App\Jobs;

use App\Models\Attachment;
use App\Models\Data;
use App\Models\DeadPepole;
use App\Models\GuardianBankAccount;
use App\Models\PortalGeneralRegistrationFieldValue;
use App\Models\RePeople;
use App\Services\ExportStatus;
use App\Support\DeceasedIdentityIndex;
use App\Support\StreamingXlsxExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * مهمة خلفية لتصدير «البيانات المدخلة» إلى ملف Excel بـ 6 شيتات.
 *
 * الهدف: تجنب خطأ Cloudflare 524 — كان التصدير المتزامن يبني الملف كاملاً
 * ثم يرسله، فيتجاوز مهلة Cloudflare (~100 ثانية) وتُقطع الجلسة. هنا يُبنى
 * الملف في الطابور (خلفية) بلا اتصال HTTP مفتوح، ثم يُحمّل الملف الجاهز فورًا.
 *
 * الكتابة تيارًا بـ OpenSpout (صفٌّ عند كل سطر) لا شبكة خلايا في الذاكرة:
 * بقياس الإنتاج كان PhpSpreadsheet يكلّف 599 بايت لكل خلية، فتموت المهمة
 * بـ Allowed memory size داخل Writer/Xlsx/StringTable عند ~2.65 مليون خلية.
 *
 * الشيتات (نفس محتوى RecordsExportCSVService — بدون تعديل تلك الخدمة):
 *   1. Data            (المعيلون)
 *   2. DeadPepole      (المتوفون)
 *   3. RePeople        (أفراد الأسرة)
 *   4. Attachment      (المستندات المرفقة)
 *   5. BankAccounts    (الحسابات البنكية)
 *   6. Portal_feiled   (حقول portal)
 */
class ExportAllRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $statusKey;
    protected int $chunkSize = 1000;

    public $tries = 1;
    public $backoff = 120;
    public $timeout = 3600;

    /** عدد الشيتات (لحساب نسبة التقدّم) */
    private const TOTAL_SHEETS = 6;

    public function __construct(string $statusKey)
    {
        $this->statusKey = $statusKey;
    }

    public function handle(): void
    {
        $lock = Cache::lock('export_all_records_lock', 3600);

        if (!$lock->get()) {
            ExportStatus::fail($this->statusKey, 'يوجد تصدير جارٍ بالفعل. انتظر انتهائه ثم أعد المحاولة.');
            return;
        }

        $this->watchForFatalExit();

        $exportDir = storage_path('app/exports');
        $fileName = 'all_records_' . date('Ymd_His') . '.xlsx';
        $filePath = $exportDir . DIRECTORY_SEPARATOR . $fileName;
        $export = null;
        $completed = false;

        try {
            ini_set('memory_limit', '2048M');
            set_time_limit(0);

            ExportStatus::running($this->statusKey, [
                'message'   => 'جارٍ تجهيز الملف...',
                'processed' => 0,
                'total'     => self::TOTAL_SHEETS,
            ]);

            if (!is_dir($exportDir)) {
                mkdir($exportDir, 0755, true);
            }

            // قائمة المتوفين تُبنى مرة واحدة للمهمة كلها: الخريطة مُذكَرة داخل الطلب
            $labels = DeceasedIdentityIndex::fullLabels();
            $export = new StreamingXlsxExport($filePath);

            $this->writeDataSheet($export, $labels);
            $this->afterSheet(1);
            $this->writeDeadPeopleSheet($export, $labels);
            $this->afterSheet(2);
            $this->writeRePeopleSheet($export, $labels);
            $this->afterSheet(3);
            $this->writeAttachmentsSheet($export, $labels);
            $this->afterSheet(4);
            $this->writeBankAccountsSheet($export, $labels);
            $this->afterSheet(5);
            $this->writePortalFieldValuesSheet($export, $labels);
            $this->afterSheet(6);

            $export->close();
            $export = null;
            $completed = true;

            $downloadUrl = route('admin.records.management.exportRecordsDownload', ['file' => $fileName]);

            ExportStatus::finish($this->statusKey, [
                'total'        => self::TOTAL_SHEETS,
                'processed'    => self::TOTAL_SHEETS,
                'success'      => self::TOTAL_SHEETS,
                'failed'       => 0,
                'file_name'    => $fileName,
                'download_url' => $downloadUrl,
                'message'      => 'اكتمل التصدير — الملف جاهز للتحميل',
            ]);

            Log::info('ExportAllRecordsJob: Completed', [
                'file_name' => $fileName,
                'file_size' => round(filesize($filePath) / 1048576, 2) . ' MB',
                'peak_mb'   => round(memory_get_peak_usage(true) / 1048576, 1),
            ]);
        } catch (\Throwable $e) {
            Log::error('ExportAllRecordsJob: Critical error', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            ExportStatus::fail($this->statusKey, $e->getMessage());
            throw $e;
        } finally {
            // الإغلاق أولًا حتى يُحذف الملف الناقص: المفتوح لا يُحذف على Windows
            if ($export !== null) {
                $export->close();
            }

            if (!$completed && is_file($filePath)) {
                File::delete($filePath);
            }

            $lock->release();
        }
    }

    /**
     * نفاد الذاكرة وFatalError مثله لا يلتقطهما catch \Throwable ولا ينفّذان
     * ExportStatus::fail، فتبقى الشاشة على «جارٍ حفظ الملف النهائي» حتى يعيد
     * الطابور سحب المهمة بعد retry_after (65 دقيقة على الاستضافة). الخاتمة
     * تكتب الفشل باسم السطر القاتل فور موت العملية.
     */
    private function watchForFatalExit(): void
    {
        $key = $this->statusKey;

        register_shutdown_function(function () use ($key): void {
            $fatal = error_get_last();

            if (! $fatal || ! \in_array($fatal['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }

            $stage = ExportStatus::get($key)['stage'] ?? null;
            if (! \in_array($stage, [ExportStatus::STAGE_QUEUED, ExportStatus::STAGE_RUNNING], true)) {
                return;
            }

            ExportStatus::fail($key, Str::limit(
                $fatal['message'] . ' في ' . basename((string) $fatal['file']) . ':' . $fatal['line'],
                300
            ));
        });
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ExportAllRecordsJob: Job failed', ['error' => $exception->getMessage()]);

        ExportStatus::fail($this->statusKey, $exception->getMessage());
    }

    /**
     * عدّاد شيت منتهٍ، والرسالة التالية تُقرأ فورًا من الواجهة فلا تتجمّد على شيت منتهٍ.
     */
    private function afterSheet(int $sheetNumber): void
    {
        ExportStatus::progress(
            $this->statusKey,
            $sheetNumber,
            $sheetNumber,
            0,
            self::TOTAL_SHEETS
        );

        ExportStatus::running($this->statusKey, [
            'message' => $sheetNumber >= self::TOTAL_SHEETS
                ? 'جارٍ إنهاء الملف...'
                : sprintf('جارٍ بناء الشيت %d من %d...', $sheetNumber + 1, self::TOTAL_SHEETS),
        ]);

        gc_collect_cycles();
    }

    /* ===================== بناء الشيتات (نفس محتوى RecordsExportCSVService) ===================== */

    private function writeDataSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'رقم الملف', 'القسم', 'رقم الهوية', 'الاسم الأول', 'اسم الأب',
            'اسم الجد', 'اسم العائلة', 'صلة القرابة', 'تاريخ الميلاد', 'الجنس',
            'رقم الهاتف', 'رقم هاتف بديل', 'عدد الأفراد', 'الحالة الاجتماعية',
            'المؤهل الأكاديمي', 'حالة النزوح', 'العنوان قبل النزوح', 'العنوان الحالي',
            'المدينة', 'المحافظة', 'الحالة الصحية', 'وصف الاحتياجات',
            'حالة التوظيف', 'حالة السكن', 'نوع السكن', 'المستخدم', 'حالة الطلب',
            'تاريخ الإنشاء', 'تاريخ التحديث',
        ];

        $export->startSheet('Data', $headers, '4472C4');

        Data::with([
            'section', 'categoryOfRelation', 'maritalStatus', 'academicQualification',
            'displacementStatus', 'city', 'province', 'healthStatus',
            'employmentStatusBreadwinner', 'housingStatus', 'currentHousingType',
            'userInserted', 'requestStatus',
        ])->chunk($this->chunkSize, function ($records) use ($export, $labels): void {
            foreach ($records as $record) {
                $export->write([
                    $record->id,
                    $record->file_id_number,
                    $record->section?->description ?? '-',
                    $record->data_id_number,
                    $record->data_first_name,
                    $record->data_father_name,
                    $record->data_grand_father_name,
                    $record->data_family_name,
                    $record->categoryOfRelation?->attribute ?? '-',
                    $record->data_birth_date,
                    $record->gender_text,
                    $record->data_phone_number,
                    $record->data_alt_phone_number,
                    $record->data_number_of_individuals,
                    $record->maritalStatus?->CI_PERSONAL_CD ?? '-',
                    $record->academicQualification?->description ?? '-',
                    $record->displacementStatus?->description ?? '-',
                    $record->data_address_before_displacement,
                    $record->data_current_address,
                    $record->city?->city ?? '-',
                    $record->province?->description ?? '-',
                    $record->healthStatus?->description ?? '-',
                    $record->data_description_needs,
                    $record->employmentStatusBreadwinner?->description ?? '-',
                    $record->housingStatus?->description ?? '-',
                    $record->currentHousingType?->description ?? '-',
                    $record->data_user_insert_data ?? $record->userInserted?->name ?? '-',
                    $record->requestStatus?->description ?? '-',
                    $record->created_at,
                    $record->updated_at,
                ], $labels);
            }
        });
    }

    private function writeDeadPeopleSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'رقم الملف', 'اسم الأب الأول', 'اسم الأب الثاني', 'اسم الأب الثالث',
            'لقب الأب', 'رقم هوية الأب', 'تاريخ وفاة الأب', 'سبب وفاة الأب',
            'اسم الأم الأول', 'اسم الأم الثاني', 'اسم الأم الثالث', 'لقب الأم',
            'رقم هوية الأم', 'تاريخ وفاة الأم', 'سبب وفاة الأم',
            'تاريخ الإنشاء', 'تاريخ التحديث',
        ];

        $export->startSheet('DeadPepole', $headers, 'E74C3C');

        DeadPepole::with(['fatherDeathReason', 'motherDeathReason'])
            ->chunk($this->chunkSize, function ($records) use ($export, $labels): void {
                foreach ($records as $record) {
                    $export->write([
                        $record->id,
                        $record->re_file_id,
                        $record->father_first_name,
                        $record->father_second_name,
                        $record->father_third_name,
                        $record->father_last_name,
                        $record->father_id,
                        $record->father_death_date,
                        $record->fatherDeathReason?->description ?? '-',
                        $record->mother_first_name,
                        $record->mother_second_name,
                        $record->mother_third_name,
                        $record->mother_last_name,
                        $record->mother_id,
                        $record->mother_death_date,
                        $record->motherDeathReason?->description ?? '-',
                        $record->created_at,
                        $record->updated_at,
                    ], $labels);
                }
            });
    }

    private function writeRePeopleSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'رقم التسجيل', 'حالة الكفالة', 'الاسم الأول', 'الاسم الثاني',
            'الاسم الثالث', 'اللقب', 'رقم الهوية', 'تاريخ الميلاد', 'العمر',
            'الجنس', 'الحالة الصحية', 'نوع الكفالة', 'تاريخ الإنشاء', 'تاريخ التحديث',
        ];

        $export->startSheet('RePeople', $headers, '2ECC71');

        RePeople::with(['sponsorshipStatus', 'healthStatus', 'guaranteeType'])
            ->chunk($this->chunkSize, function ($records) use ($export, $labels): void {
                foreach ($records as $record) {
                    $export->write([
                        $record->id,
                        $record->registration_id,
                        $record->sponsorshipStatus?->description ?? '-',
                        $record->first_name,
                        $record->second_name,
                        $record->third_name,
                        $record->last_name,
                        $record->person_id,
                        $record->person_birth_date,
                        $record->person_age,
                        $record->gender_text,
                        $record->healthStatus?->description ?? '-',
                        $record->guaranteeType?->description ?? '-',
                        $record->created_at,
                        $record->updated_at,
                    ], $labels);
                }
            });
    }

    private function writeAttachmentsSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'رقم الهوية', 'اسم الملف المخزن', 'مسار الملف', 'نوع الملف',
            'تاريخ الإضافة', 'تاريخ التحديث',
        ];

        $export->startSheet('Attachment', $headers, 'F39C12');

        Attachment::chunk($this->chunkSize, function ($records) use ($export, $labels): void {
            foreach ($records as $record) {
                $export->write([
                    $record->id,
                    $record->person_identity_number,
                    $record->stored_file_name,
                    $record->file_path,
                    $record->file_type,
                    $record->created_at,
                    $record->updated_at,
                ], $labels);
            }
        });
    }

    private function writeBankAccountsSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'رقم تسجيل المعيل', 'اسم البنك', 'IBAN USD', 'IBAN Shekel',
            'رقم الحساب', 'رقم هوية صاحب الحساب', 'رقم هوية ولي الأمر',
            'اسم ولي الأمر', 'رقم هاتف ولي الأمر', 'تاريخ الإنشاء', 'تاريخ التحديث',
        ];

        $export->startSheet('BankAccounts', $headers, '9B59B6');

        GuardianBankAccount::with(['bank', 'guardian'])
            ->chunk($this->chunkSize, function ($records) use ($export, $labels): void {
                foreach ($records as $record) {
                    $export->write([
                        $record->id,
                        $record->guardian_registration,
                        $record->bank?->description ?? '-',
                        $record->iban_usd ?? '-',
                        $record->iban_shekel ?? '-',
                        $record->check_account ?? '-',
                        $record->person_owner_identity_number ?? '-',
                        $record->re_id_number ?? '-',
                        $record->re_guardian_name ?? '-',
                        $record->re_phone_number ?? '-',
                        $record->created_at,
                        $record->updated_at,
                    ], $labels);
                }
            });
    }

    private function writePortalFieldValuesSheet(StreamingXlsxExport $export, array $labels): void
    {
        $headers = [
            'ID', 'Sponsorship ID', 'رقم الملف', 'رقم الهوية', 'مفتاح الحقل',
            'قيمة الحقل', 'تم التحديث بواسطة', 'تاريخ الإنشاء', 'تاريخ التحديث',
        ];

        $export->startSheet('Portal_feiled', $headers, '16A085');

        PortalGeneralRegistrationFieldValue::chunk($this->chunkSize, function ($records) use ($export, $labels): void {
            foreach ($records as $record) {
                $export->write([
                    $record->id,
                    $record->sponsorship_id ?? '-',
                    $record->file_id_number ?? '-',
                    $record->identity_number ?? '-',
                    $record->field_key ?? '-',
                    $record->field_value ?? '-',
                    $record->updated_by_user_id ?? '-',
                    $record->created_at,
                    $record->updated_at,
                ], $labels);
            }
        });
    }
}
