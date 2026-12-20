<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\RecordsManagementeDataTable;
use App\Http\Controllers\Controller;
use App\Models\AcademicDegree;
use App\Models\Attachment;
use App\Models\CategoryOfRelation;
use App\Models\City;
use App\Models\CI_PERSONAL_CD;
use App\Models\GeneralCategory;
use App\Models\Data;
use App\Models\DeadPepole;
use App\Models\DeathReason;
use App\Models\DisplacementStatus;
use App\Models\DocumentType;
use App\Models\Employment;
use App\Models\HealthStatus;
use App\Models\HousingStatus;
use App\Models\MaritalStatus;
use App\Models\Province;
use App\Models\RePeople;
use App\Models\SponsorshipStatus;
use App\Models\TypeOfAccommodation;
use App\Models\TypeOfGuarantee;
use App\Models\GuardianBankAccount;
use App\Models\BankName;
use App\Services\BankAccountValidationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpParser\Comment\Doc;
use App\Services\RecordsExportService;
use App\Services\RecordsExportCSVService;
use App\Services\RecordsStreamingExportService;
use App\Services\ExportStatus;
use App\Jobs\ExportAllRecordsJob;
use Illuminate\Support\Facades\Response;

class RecordsManagementController extends Controller
{
    public function index(RecordsManagementeDataTable $dataTable)
    {
        return $dataTable->render('admin.dashboard.records_management.index');
    }

    // Export all records into a single Excel file with three sheets (قديم - قد يسبب crash مع البيانات الكبيرة)
    public function exportAll(RecordsExportService $exportService)
    {
        return $exportService->exportAll();
    }

    // Export all records as CSV files (أخف على الذاكرة)
    public function exportAllCSV(RecordsExportCSVService $exportService)
    {
        return $exportService->exportAllAsCSV();
    }

    /**
     * 🏆 التصدير الاحترافي - Streaming Architecture
     *
     * ✅ يعمل مع ملايين السجلات بدون crash
     * ✅ استهلاك ذاكرة ثابت (50-100MB فقط)
     * ✅ معمارية enterprise-grade
     *
     * الموصى به للاستخدام الدائم
     */
    public function exportAllStreaming(RecordsStreamingExportService $exportService)
    {
        return $exportService->exportAll();
    }

    /*
    |--------------------------------------------------------------------------
    | التصدير الخلفي (Background Export) — لتجنب خطأ Cloudflare 524
    |--------------------------------------------------------------------------
    | يبني الملف في الطابور (بلا اتصال HTTP مفتوح) ثم يُحمّل الملف الجاهز.
    | لا يمسّ التصدير القديم (export-all-csv) — يبقى كما هو.
    */

    // مفتاح حالة التصدير الخلفي (تصدير واحد عام — بدون ربط بكفالة)
    private function recordsExportStatusKey(): string
    {
        return ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);
    }

    // بدء التصدير في الخلفية — يُرجع فورًا (خلال أقل من ثانية)
    public function exportRecordsBackground()
    {
        try {
            $statusKey = $this->recordsExportStatusKey();

            // منع تشغيل تصدير آخر أثناء وجود جارٍ
            $existing = ExportStatus::get($statusKey);
            if ($existing && in_array($existing['stage'] ?? '', [ExportStatus::STAGE_QUEUED, ExportStatus::STAGE_RUNNING], true)) {
                return response()->json([
                    'success'    => false,
                    'message'    => 'يوجد تصدير جارٍ بالفعل. انتظر انتهائه.',
                    'status_key' => $statusKey,
                    'status'     => $existing,
                ], 409);
            }

            ExportStatus::start($statusKey, [
                'label'   => 'تصدير البيانات المدخلة (6 شيتات)',
                'message' => 'في انتظار عامل الطابور...',
                'total'   => 6,
            ]);

            ExportAllRecordsJob::dispatch($statusKey);

            Log::info('Records background export dispatched', ['status_key' => $statusKey]);

            return response()->json([
                'success'    => true,
                'message'    => 'تم بدء عملية التصدير في الخلفية',
                'status_key' => $statusKey,
            ]);
        } catch (\Exception $e) {
            Log::error('Error dispatching records export', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'تعذّر بدء التصدير: ' . $e->getMessage(),
            ], 500);
        }
    }

    // متابعة حالة التصدير (تُستدعى بشكل دوري من الواجهة)
    public function exportRecordsStatus()
    {
        try {
            $statusKey = $this->recordsExportStatusKey();
            $status = ExportStatus::get($statusKey);

            if (!$status) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يوجد تصدير جارٍ',
                    'status'  => null,
                ], 404);
            }

            // عامل الطابور يبني الرابط من APP_URL، وموظفو reem.org.ps لا جلسة لهم على ذلك النطاق
            if (($status['stage'] ?? '') === ExportStatus::STAGE_COMPLETED && !empty($status['file_name'])) {
                $status['download_url'] = route('admin.records.management.exportRecordsDownload', ['file' => $status['file_name']]);
            }

            return response()->json([
                'success'    => true,
                'status_key' => $statusKey,
                'status'     => $status,
            ]);
        } catch (\Exception $e) {
            Log::error('Error reading records export status', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'تعذّر قراءة الحالة: ' . $e->getMessage(),
            ], 500);
        }
    }

    // تحميل الملف الجاهز بعد اكتمال البناء (ملف ثابت — سريع، بلا بناء أثناء الطلب)
    public function downloadRecordsExport(Request $request)
    {
        $file = (string) $request->query('file', '');

        // حماية: اسم ملف فقط من مجلد exports، بلا اجتياز مسارات
        $safeName = basename($file);
        if (!preg_match('/^all_records_\d{8}_\d{6}\.xlsx$/', $safeName)) {
            abort(400, 'اسم ملف غير صالح');
        }

        $filePath = storage_path('app/exports/' . $safeName);

        if (!file_exists($filePath)) {
            abort(404, 'الملف غير موجود أو انتهت صلاحيته');
        }

        return Response::download($filePath, $safeName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
       public function create()
    {
        $generalSection = GeneralCategory::all();
        // $file_id_number = generateFiveDigitCode(Data::class, 'file_id_number');
        $file_id_number = generateUniqueReservedCode('data', 'file_id_number');
        $category_of_relationship = CategoryOfRelation::all();
        $marital_status = CI_PERSONAL_CD::all(); // الحالة الاجتماعية
        $academic_qualification = AcademicDegree::all();
        $displacement_status = DisplacementStatus::all();
        $city = City::all();
        $province = Province::all();
        $health_status = HealthStatus::all();
        $employment_status_breadwinner = Employment::all();
        $HousingStatus = HousingStatus::all();
        $TypeOfAccommodation = TypeOfAccommodation::all();
        $documentTypes = DocumentType::all(); // Assuming you have a DocumentType model
        $sponsorship_status = SponsorshipStatus::all();
        $guarantee_types = TypeOfGuarantee::all(); // Assuming you have a TypeOfGuarantee model
        $death_reasons = DeathReason::all(); // Assuming you have a DeathReason model
        $bank_name = BankName::all(); // قائمة البنوك
        return view(
            'admin.dashboard.records_management.create',
            compact(
                'generalSection',
                'file_id_number',
                'category_of_relationship',
                'marital_status',
                'academic_qualification',
                'displacement_status',
                'city',
                'province',
                'health_status',
                'employment_status_breadwinner',
                'HousingStatus',
                'TypeOfAccommodation',
                'documentTypes',
                'sponsorship_status',
                'bank_name',
                'guarantee_types',
                'death_reasons'
            )
        );
    }
     public function store(Request $request)
    {
        try {
            // 1. Validate basic data and attachments
            $request->validate([
                'file_id_number' => 'required|string',
                'data_section_id' => 'required|integer',
                'data_id_number' => 'required|string',
                'data_first_name' => 'required|string|max:255',
                'data_father_name' => 'nullable|string|max:255',
                'data_grand_father_name' => 'nullable|string|max:255',
                'data_family_name' => 'nullable|string|max:255',
                'data_relationship' => 'nullable|string|max:100',
                'data_birth_date' => 'nullable|date',
                'data_gender' => 'nullable|in:1,2',
                'data_phone_number' => ['nullable', 'regex:/^05\d{8}$/'],
                'data_alt_phone_number' => ['nullable', 'regex:/^05\d{8}$/'],
                'data_number_of_individuals' => 'nullable|integer',
                'data_marital_status' => 'nullable|string',
                'data_academic_qualification' => 'nullable|string',
                'data_displacement_status' => 'nullable|string',
                'data_address_before_displacement' => 'nullable|string',
                'data_current_address' => 'nullable|string',
                'data_city' => 'nullable|string',
                'data_province' => 'required|integer|exists:provinces,id',
                'data_health_status' => 'nullable|string',
                'data_description_needs' => 'nullable|string',
                'data_number_mail' => 'nullable|integer',
                'data_number_female' => 'nullable|integer',
                'data_number_of_individuals_with_chronic_diseases' => 'nullable|integer',
                'data_number_of_people_with_special_needs' => 'nullable|integer',
                'data_employment_status_breadwinner' => 'nullable|string',
                'data_housing_status' => 'nullable|string',
                'data_current_housing_type' => 'nullable|string',
                'data_user_insert_data' => 'nullable|string',
                // Family members (if any)
                'family_members' => 'sometimes|array',
                // Attachments (optional unless files are uploaded)
                // 'person_identity_number' => 'required|string',
                'file_type' => 'nullable|string',
                'document_file.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf,heic,heif|max:5120',
                'attachments' => 'sometimes|array',
                'attachments.*.temp_path' => ['nullable', 'string', 'max:255', 'regex:#^temp_uploads/\d{6}/[^/\x5c]+$#'],
                'attachments.*.person_identity_number' => 'nullable|string|max:50',
                'attachments.*.stored_file_name' => 'nullable|string|max:255',
                'attachments.*.file_type' => 'nullable|string|max:100',
                'attachments.*.file_id_number' => 'nullable|string|max:20',
            ], [
                'file_id_number.required' => 'رقم الملف الموحد مطلوب.',
                'document_file.*.mimes' => 'يجب أن تكون صيغة الملف jpg أو jpeg أو png أو pdf أو heic.',
                'document_file.*.max' => 'حجم الملف لا يجوز أن يتجاوز 5 ميغابايت.',
            ]);


            DB::beginTransaction();

            // استخدم رقم الملف مع الأصفار البادئة دائماً
            $fileIdNumber = str_pad($request->input('file_id_number'), 6, '0', STR_PAD_LEFT);

            // 2. Store main Data record
            $data = Data::create([
                'file_id_number' => $fileIdNumber,
                'data_section_id' => $request->input('data_section_id'),
                'data_id_number' => $request->input('data_id_number'),
                'data_first_name' => $request->input('data_first_name'),
                'data_father_name' => $request->input('data_father_name'),
                'data_grand_father_name' => $request->input('data_grand_father_name'),
                'data_family_name' => $request->input('data_family_name'),
                'data_relationship' => $request->input('data_relationship'),
                'data_birth_date' => $request->input('data_birth_date'),
                'data_gender' => $request->input('data_gender'),
                'data_phone_number' => $request->input('data_phone_number'),
                'data_alt_phone_number' => $request->input('data_alt_phone_number'),
                'data_number_of_individuals' => $request->input('data_number_of_individuals'),
                'data_marital_status' => $request->input('data_marital_status'),
                'data_academic_qualification' => $request->input('data_academic_qualification'),
                'data_displacement_status' => $request->input('data_displacement_status'),
                'data_address_before_displacement' => $request->input('data_address_before_displacement'),
                'data_current_address' => $request->input('data_current_address'),
                'data_city' => $request->input('data_city'),
                'data_province' => $request->input('data_province'), // <-- تم التصحيح هنا
                'data_health_status' => $request->input('data_health_status'),
                'data_description_needs' => $request->input('data_description_needs'),
                'data_number_mail' => $request->input('data_number_mail'),
                'data_number_female' => $request->input('data_number_female'),
                'data_number_of_individuals_with_chronic_diseases' => $request->input('data_number_of_individuals_with_chronic_diseases'),
                'data_number_of_people_with_special_needs' => $request->input('data_number_of_people_with_special_needs'),
                'data_employment_status_breadwinner' => $request->input('data_employment_status_breadwinner'),
                'data_housing_status' => $request->input('data_housing_status'),
                'data_current_housing_type' => $request->input('data_current_housing_type'),
                'data_user_insert_data' => $request->input('data_user_insert_data'),
                'data_request_status' => 2, // تأكد من وجود هذا السطر دائماً
            ]);

            // وضع علامة على الرقم كمستخدم في جدول reserved_codes
            markCodeAsUsed($fileIdNumber);

            // 2.5 Store bank accounts إضا وُجدت مع التحقق من التكرار
            $bankAccounts = $request->input('bank_accounts', []);
            $bankValidationService = app(BankAccountValidationService::class);
            $duplicateBankErrors = [];

            Log::info('🟢 بيانات الحسابات البنكية المستلمة من Admin:', ['bank_accounts' => $bankAccounts]);
            if (is_array($bankAccounts) && count($bankAccounts) > 0) {
                foreach ($bankAccounts as $index => $bankAccount) {
                    Log::info('🔵 حساب بنكي فردي من Admin:', $bankAccount);
                    $reIdNumber = $bankAccount['person_owner_identity_number'] ?? null;
                    if (
                        (!empty($bankAccount['bank_name'])) ||
                        (!empty($bankAccount['iban_usd'])) ||
                        (!empty($bankAccount['iban_shekel'])) ||
                        (!empty($bankAccount['re_guardian_name'])) ||
                        (!empty($bankAccount['re_phone_number'])) ||
                        (!empty($reIdNumber))
                    ) {
                        // 🔍 التحقق من عدم تكرار الحساب البنكي
                        $accountIdNumber = $reIdNumber ?? $request->input('data_id_number');

                        $duplicateCheck = $bankValidationService->checkDuplicateBankAccount([
                            'guardian_registration' => $fileIdNumber,
                            're_phone_number' => $bankAccount['re_phone_number'] ?? null,
                            'bank_name' => $bankAccount['bank_name'] ?? null,
                            're_id_number' => $accountIdNumber
                        ]);

                        if ($duplicateCheck['is_duplicate']) {
                            $duplicateBankErrors[] = [
                                'index' => $index + 1,
                                'message' => $duplicateCheck['message']
                            ];
                            Log::warning('⚠️ محاولة إضافة حساب بنكي مكرر في إدارة السجلات', [
                                'index' => $index,
                                'existing_account' => $duplicateCheck['existing_account']
                            ]);
                            continue; // تجاوز هذا الحساب المكرر
                        }

                        // 🆕 التحقق إذا كان هذا أول حساب بنكي للشخص (يُعتمد تلقائياً)
                        $existingAccountsCount = GuardianBankAccount::where('guardian_registration', $fileIdNumber)->count();
                        $isFirstAccount = ($existingAccountsCount == 0);

                        GuardianBankAccount::create([
                            'guardian_registration' => $fileIdNumber,
                            'bank_name' => $bankAccount['bank_name'] ?? null,
                            'iban_usd' => $bankAccount['iban_usd'] ?? null,
                            'iban_shekel' => $bankAccount['iban_shekel'] ?? null,
                            're_id_number' => $reIdNumber,
                            're_guardian_name' => $bankAccount['re_guardian_name'] ?? null,
                            're_phone_number' => $bankAccount['re_phone_number'] ?? null,
                            'check_account' => $isFirstAccount ? 1 : 0, // ✅ الحساب الأول يُعتمد تلقائياً
                        ]);
                        Log::info('✅ تم تخزين حساب بنكي من Admin بنجاح', ['file_id' => $fileIdNumber, 'bank_name' => $bankAccount['bank_name'] ?? 'N/A']);
                    } else {
                        Log::warning('⚠️ لم يتم تخزين حساب بنكي من Admin بسبب نقص البيانات', $bankAccount);
                    }
                }
            }

            // 3. Store deceased only إذا كان القسم أيتام ويوجد بيانات للأب أو الأم
            if ($request->input('data_section_id') == 1) {
                $fatherFilled = $request->filled('father_first_name') || $request->filled('father_last_name') || $request->filled('father_id');
                $motherFilled = $request->filled('mother_first_name') || $request->filled('mother_last_name') || $request->filled('mother_id');
                if ($fatherFilled || $motherFilled) {
                    DeadPepole::create([
                        're_file_id' => $fileIdNumber,

                        // بيانات الأب
                        'father_first_name' => $request->input('father_first_name'),
                        'father_second_name' => $request->input('father_second_name'),
                        'father_third_name' => $request->input('father_third_name'),
                        'father_last_name' => $request->input('father_last_name'),
                        'father_id' => $request->input('father_id'),
                        'father_death_date' => $request->input('father_death_date'),
                        'father_death_reason' => $request->input('father_death_reason'),

                        // بيانات الأم (قد تكون فارغة)
                        'mother_first_name' => $request->input('mother_first_name'),
                        'mother_second_name' => $request->input('mother_second_name'),
                        'mother_third_name' => $request->input('mother_third_name'),
                        'mother_last_name' => $request->input('mother_last_name'),
                        'mother_id' => $request->input('mother_id'),
                        'mother_death_date' => $request->input('mother_death_date'),
                        'mother_death_reason' => $request->input('mother_death_reason'),
                    ]);
                }
            }

            // حفظ المتوفين الإضافيين عند الإنشاء
            if ($request->has('additional_deceased')) {
                foreach ($request->input('additional_deceased', []) as $adDeceased) {
                    $personId = $adDeceased['id_number'] ?? $adDeceased['person_id'] ?? null;
                    if (empty($adDeceased['first_name']) && empty($adDeceased['last_name']) && empty($personId)) {
                        continue;
                    }
                    \App\Models\AdditionalDeceased::create([
                        're_file_id'   => $fileIdNumber,
                        'person_id'    => $personId,
                        'first_name'   => $adDeceased['first_name'] ?? null,
                        'second_name'  => $adDeceased['second_name'] ?? null,
                        'third_name'   => $adDeceased['third_name'] ?? null,
                        'last_name'    => $adDeceased['last_name'] ?? null,
                        'relationship' => $adDeceased['relationship'] ?? 'other',
                        'death_date'   => $adDeceased['death_date'] ?? null,
                        'death_reason' => $adDeceased['death_reason'] ?? null,
                    ]);
                }
            }


            // 4. Store family members
            $familyMembers = $request->input('family_members');

            if (is_array($familyMembers)) {
                foreach ($familyMembers as $member) {
                    RePeople::create([
                        'registration_id' => $fileIdNumber,
                        'sponsorship_status' => $member['sponsorship_status'] ?? null,
                        'first_name' => $member['first_name'] ?? null,
                        'second_name' => $member['second_name'] ?? null,
                        'third_name' => $member['third_name'] ?? null,
                        'last_name' => $member['last_name'] ?? null,
                        'person_id' => $member['person_id'] ?? null,
                        'person_birth_date' => $member['person_birth_date'] ?? null,
                        'person_age' => $member['person_age'] ?? null,
                        'person_gender' => $member['person_gender'] ?? null,
                        'person_health_status' => $member['person_health_status'] ?? null,
                        'person_type_of_guarantee' => $member['person_type_of_guarantee'] ?? null,
                        'person_note' => $member['person_note'] ?? null,
                    ]);
                }
            }



            // عند التخزين، Laravel سيحفظ في storage/app/public/$folder
            // تأكد أن $folder لا يساوي 'public' فقط، بل دائماً يوجد مجلد فرعي (مثل 'uploads/000123')
            // تأكد من صلاحيات الكتابة على storage/app/public ووجود الرابط الرمزي public/storage

            if ($request->hasFile('document_file')) {
                $files = $request->file('document_file');
                $types = $request->input('file_type', []);
                $personIds = $request->input('person_identity_number', []);

                foreach ($files as $index => $file) {
                    $personId = $personIds[$index] ?? null;
                    $type = $types[$index] ?? null;
                    if (!$file) {
                        continue;
                    }

                    $storedFileName = app(\App\Services\AttachmentFilenameGenerator::class)->generate(
                        $type,
                        $fileIdNumber,
                        (string) $personId,
                        $file->getClientOriginalExtension()
                    );

                    $folder = 'uploads/' . $fileIdNumber; // يجب أن يكون دائماً مجلد فرعي
                    // منع أي محاولة لتخزين في مجلد public مباشرة
                    if ($folder === 'public' || $folder === 'public/') {
                        throw new \Exception('خطأ في مسار التخزين: يجب تحديد مجلد فرعي داخل uploads');
                    }
                    $path = $file->storeAs($folder, $storedFileName, 'public');

                    Attachment::create([
                        'person_identity_number' => $personId,
                        'stored_file_name' => $storedFileName,
                        'file_path' => 'storage/' . $path,
                        'file_type' => $type,
                        'file_size' => $file->getSize(),
                    ]);
                }
            }

            // معالجة المرفقات الجديدة كمصفوفة Laravel
            $attachmentsData = $request->input('attachments', []);
            $pendingAttachmentStores = [];
            $deferredTempCleanup = [];
            $seenAttachments = [];
            $attachmentsHasFileHash = \Illuminate\Support\Facades\Schema::hasColumn('attachments', 'file_hash');

            foreach ($attachmentsData as $index => $attachmentData) {
                $file = $request->file("attachments.{$index}.file");
                $tempPath = $attachmentData['temp_path'] ?? null;
                if ($tempPath && !$this->isAllowedTempPath($tempPath)) {
                    $tempPath = null;
                }
                if (!$file && !$tempPath) {
                    continue;
                }

                $personType = $attachmentData['person_identity_number'] ?? null;
                $fileType = $attachmentData['file_type'] ?? null;
                $fileIdNumberAttach = $fileIdNumber;

                $realPersonId = null;
                if ($personType === 'main') {
                    $realPersonId = $request->input('data_id_number');
                } elseif ($personType === 'deceased_father') {
                    $realPersonId = $request->input('father_id');
                } elseif ($personType === 'deceased_mother') {
                    $realPersonId = $request->input('mother_id');
                } elseif (strpos((string) $personType, 'family_') === 0) {
                    $familyIndex = (int)str_replace('family_', '', $personType);
                    $familyMembers = $request->input('family_members', []);
                    $realPersonId = $familyMembers[$familyIndex]['person_id'] ?? null;
                } elseif (preg_match('/^additional_deceased_(\d+)$/', (string) $personType, $matches)) {
                    $realPersonId = $request->input("additional_deceased.{$matches[1]}.id_number");
                } else {
                    $realPersonId = is_numeric($personType) ? $personType : null;
                }

                if (!$realPersonId || !$fileType || !preg_match('/^\d+$/', (string) $realPersonId)) {
                    continue;
                }

                $storedFileName = $attachmentData['stored_file_name'] ?? ($file ? $file->getClientOriginalName() : null);
                $extension = $file
                    ? $file->getClientOriginalExtension()
                    : pathinfo((string) $storedFileName, PATHINFO_EXTENSION);
                $extension = strtolower($extension);
                if (!in_array($extension, ['jpg', 'jpeg', 'png', 'pdf', 'heic', 'heif'], true)) {
                    continue;
                }

                $newFileName = app(\App\Services\AttachmentFilenameGenerator::class)->generate(
                    $fileType,
                    $fileIdNumberAttach,
                    $realPersonId,
                    $extension
                );
                $folder = 'uploads/' . $fileIdNumberAttach;
                $finalPath = $folder . '/' . $newFileName;
                $sourcePath = $file ? $file->getRealPath() : Storage::disk('public')->path($tempPath);

                $fileHash = hash_file('sha1', $sourcePath) ?: null;
                $deduplicationKey = $realPersonId . '|' . $fileType . '|' . ($fileHash ?? $storedFileName);
                if (isset($seenAttachments[$deduplicationKey])) {
                    if ($tempPath) {
                        $deferredTempCleanup[] = $tempPath;
                    }
                    continue;
                }
                $seenAttachments[$deduplicationKey] = true;

                $attachmentPayload = [
                    'person_identity_number' => $realPersonId,
                    'stored_file_name' => $newFileName,
                    'file_path' => 'storage/' . $finalPath,
                    'file_type' => $fileType,
                    'file_size' => filesize($sourcePath) ?: 0,
                ];
                if ($attachmentsHasFileHash) {
                    $attachmentPayload['file_hash'] = $fileHash;
                }
                $attachment = Attachment::create($attachmentPayload);

                $pendingAttachmentStores[] = [
                    'attachment_id' => $attachment->id,
                    'file' => $file,
                    'temp_path' => $tempPath,
                    'folder' => $folder,
                    'file_name' => $newFileName,
                    'final_path' => $finalPath,
                ];
            }

            DB::commit();

            foreach ($pendingAttachmentStores as $pending) {
                $disk = Storage::disk('public');
                try {
                    $stored = $pending['file']
                        ? $pending['file']->storeAs($pending['folder'], $pending['file_name'], 'public') !== false
                        : $disk->move($pending['temp_path'], $pending['final_path']);
                    if (!$stored) {
                        throw new \RuntimeException('تعذر نقل المرفق إلى مساره النهائي.');
                    }
                    if (!$pending['file']) {
                        $this->deleteEmptyTempDirectory($pending['temp_path']);
                    }
                } catch (\Throwable $exception) {
                    Attachment::whereKey($pending['attachment_id'])->delete();
                    $disk->delete($pending['final_path']);
                    Log::error('تعذر نقل مرفق إنشاء سجل بعد الحفظ', ['error' => $exception->getMessage()]);
                }
            }

            foreach (array_unique($deferredTempCleanup) as $tempPath) {
                Storage::disk('public')->delete($tempPath);
                $this->deleteEmptyTempDirectory($tempPath);
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true]);
            }
            return redirect()->route('admin.records.management.create')
                ->with('success', 'تم حفظ السجل بنجاح');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'يرجى مراجعة البيانات والمرفقات المدخلة.',
                    'errors' => $e->errors(),
                ], 422);
            }
            return redirect()->back()->withInput()->withErrors($e->errors());
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في تخزين السجل: ' . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage()
                ], 500);
            }
            return redirect()->back()
                ->withInput()
                ->with('error', 'حدث خطأ أثناء حفظ السجل: ' . $e->getMessage());
        }
    }

    private function isAllowedTempPath(string $tempPath): bool
    {
        if (!preg_match('#^temp_uploads/\d{6}/[^/\x5c]+$#', $tempPath)) {
            return false;
        }

        $tempRoot = realpath(Storage::disk('public')->path('temp_uploads'));
        $absolute = realpath(Storage::disk('public')->path($tempPath));

        return $tempRoot !== false
            && $absolute !== false
            && is_file($absolute)
            && str_starts_with($absolute, $tempRoot . DIRECTORY_SEPARATOR);
    }

    private function deleteEmptyTempDirectory(string $tempPath): void
    {
        $disk = Storage::disk('public');
        $directory = dirname($tempPath);
        if ($directory !== 'temp_uploads' && $disk->exists($directory) && empty($disk->allFiles($directory))) {
            $disk->deleteDirectory($directory);
        }
    }
}


