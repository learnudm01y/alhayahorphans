<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\AcademicDegree;
use App\Models\Attachment;
use App\Models\BankName;
use App\Models\CategoryOfRelation;
use App\Models\CI_PERSONAL_CD;
use App\Models\City;
use App\Models\Data;
use App\Models\DeadPepole;
use App\Models\AdditionalDeceased;
use App\Models\DeathReason;
use App\Models\DisplacementStatus;
use App\Models\DocumentType;
use App\Models\Employment;
use App\Models\GeneralCategory;
use App\Models\HealthStatus;
use App\Models\HousingStatus;
use App\Models\MaritalStatus;
use App\Models\MemberTransferRequest;
use App\Models\PortalSetting;
use App\Models\Province;
use App\Models\RePeople;
use App\Models\SponsorshipStatus;
use App\Models\TypeOfAccommodation;
use App\Models\TypeOfGuarantee;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\GuardianBankAccount;
use App\Services\BankAccountValidationService;
use App\Services\GuardianFileService;
use App\Support\AttachmentIngest;
use App\Support\PortalCache;
use App\Support\PortalErrorMessages;
use App\Support\PortalUploadMessages;

class GeneralRegistrationController extends Controller
{
    use AttachmentIngest;

    /**
     * تحويل بيانات النموذج إلى مصفوفة بيانات المعيل
     */
    private function mapGuardianData(Request $request, string $fileIdNumber): array
    {
        return [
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
            'data_province' => $request->input('data_province'),
            'data_health_status' => $request->input('data_health_status'),
            'data_description_needs' => $request->input('data_description_needs'),
            'data_number_mail' => $request->input('data_number_mail'),
            'data_number_female' => $request->input('data_number_female'),
            'data_number_of_individuals_with_chronic_diseases' => $request->input('data_number_of_individuals_with_chronic_diseases'),
            'data_number_of_people_with_special_needs' => $request->input('data_number_of_people_with_special_needs'),
            'data_employment_status_breadwinner' => $request->input('data_employment_status_breadwinner'),
            'data_housing_status' => $request->input('data_housing_status'),
            'data_current_housing_type' => $request->input('data_current_housing_type'),
        ];
    }

    /**
     * (2.6) عند تحديث المعيل: إبقاء الحقول الغائبة عن الطلب كما هي بدل كتابة null.
     */
    private function filterPresentGuardianFields(Request $request, array $guardianData): array
    {
        $filtered = ['file_id_number' => $guardianData['file_id_number']];

        foreach ($guardianData as $key => $value) {
            if ($key === 'file_id_number') {
                continue;
            }

            if ($request->exists($key)) {
                $filtered[$key] = $value;
            }
        }

        return $filtered;
    }

    /**
     * سياسة العمل: هل هذا الشخص (معيل أو فرد أسرة) مرتبط حالياً بملف معيل آخر؟
     *
     * يفحص جدول data (معيلون) وجدول re_people (أفراد الأسرة) بالهوية ورقم الملف.
     *
     * @return array{type: string, file_id_number: string, data_id?: int}|null نوع الارتباط ورقم الملف الآخر، أو null عند لا ارتباط
     */
    private function classifyIdentityLink(string $identity, string $fileIdNumber): ?array
    {
        $identity = trim($identity);

        if ($identity === '') {
            return null;
        }

        // (2.6) مقارنة أرقام الملفات بشكل موحّد (بلا أصفار بادئة)
        $normalizedFileId = ltrim(trim($fileIdNumber), '0');

        $linkedData = Data::where('data_id_number', $identity)->first();
        if ($linkedData && ltrim(trim((string) $linkedData->file_id_number), '0') !== $normalizedFileId) {
            return [
                'type' => 'guardian',
                'file_id_number' => (string) $linkedData->file_id_number,
                'data_id' => (int) $linkedData->id,
            ];
        }

        $linkedRePeople = RePeople::where('person_id', $identity)->get(['registration_id'])
            ->first(function ($row) use ($normalizedFileId) {
                return ltrim(trim((string) $row->registration_id), '0') !== $normalizedFileId;
            });
        if ($linkedRePeople) {
            return ['type' => 'member', 'file_id_number' => (string) $linkedRePeople->registration_id];
        }

        return null;
    }

    private function findOtherFileForIdentity(string $identity, string $fileIdNumber): ?string
    {
        $link = $this->classifyIdentityLink($identity, $fileIdNumber);

        return $link === null ? null : $link['file_id_number'];
    }

    /**
     * معرّف حالة الطلب التي تُبقي الملف في طابور المراجعة.
     * يُبحث بالوصف لا بالرقم: قيم request_status مرجعية وقد تختلف بين الاستضافات.
     */
    private function resolveReviewStatusId(): ?int
    {
        foreach (['مراجعة', 'قيد المراجعة'] as $description) {
            $statusId = \DB::table('request_status')->where('description', $description)->value('id');

            if ($statusId !== null) {
                return (int) $statusId;
            }
        }

        return null;
    }

    /**
     * إلغاء طلبات النقل المعلّقة التي لم يعد الفرد ضمنها مسجَّلاً في الطلب.
     *
     * تعمل فقط عند مصفوفة family_members مُرسلة فعلياً: غياب المصفوفة يعني
     * "لم تُرسل" لا "لا يوجد أفراد"، فلا نُلغي طلبات قائمة بسبب حقول ناقصة.
     */
    private function cancelStalePendingTransfers(Data $data, string $fileIdNumber, $familyMembers): void
    {
        if (!is_array($familyMembers) || !MemberTransferRequest::tableExists()) {
            return;
        }

        $stillRequested = [];
        foreach ($familyMembers as $member) {
            $identity = ltrim(trim((string) ($member['person_id'] ?? '')), '0');
            if ($identity !== '') {
                $stillRequested[$identity] = true;
            }
        }

        $stale = MemberTransferRequest::pending()
            ->where('file_id_number', $fileIdNumber)
            ->where('data_id', $data->id)
            ->get(['id', 'identity_number']);

        foreach ($stale as $request) {
            $identity = ltrim(trim((string) $request->identity_number), '0');
            if (isset($stillRequested[$identity])) {
                continue;
            }

            $request->update([
                'status' => MemberTransferRequest::STATUS_CANCELLED,
                'reason' => 'أُلغي بإعادة إرسال الطلب: لم يعد الفرد ضمن أفراد الأسرة.',
            ]);

            Log::info('🗑️ أُلغي طلب نقل فرد لم يعد ضمن الطلب', [
                'file_id_number' => $fileIdNumber,
                'transfer_request_id' => $request->id,
                'person_id' => $request->identity_number,
            ]);
        }
    }

    /**
     * سياسة العمل: هل رقم الملف محجوز أو مستخدم فعلاً في أحد الجداول الحاملة لرقم الملف؟
     *
     * يفحص data (معيلون) و re_people (أفراد الأسرة) و dead_people (المتوفون)
     * و sponsorships (الكفالة). يُستخدم داخل المعاملة قبل الكتابة، وعند وجود
     * تكرار يُولَّد رقم بديل فوراً بدل كتابة سجلات فوق ملف آخر.
     *
     * @return string|null اسم الجدول المتعارض مع الرقم، أو null إذا كان الرقم حراً
     */
    private function findFileNumberConflict(string $fileIdNumber, ?string $guardianIdentity = null): ?string
    {
        $fileIdNumber = trim($fileIdNumber);

        if ($fileIdNumber === '') {
            return null;
        }

        // (2.6) توحيد شكل رقم الملف: قد يكون مخزّناً بأصفار بادئة أو بدونها
        $fileIdVariants = array_values(array_unique(array_filter([
            $fileIdNumber,
            ltrim($fileIdNumber, '0'),
        ], static function ($value) {
            return $value !== '';
        })));

        if (MemberTransferRequest::tableExists() && MemberTransferRequest::pending()
            ->where('file_id_number', (int) $fileIdNumber)
            ->where('member_snapshot->request_type', MemberTransferRequest::TYPE_GUARDIAN_PROMOTION)
            ->when($guardianIdentity !== null, fn ($query) => $query->where('identity_number', '!=', $guardianIdentity))
            ->exists()) {
            return 'member_transfer_requests';
        }

        if (Data::whereIn('file_id_number', $fileIdVariants)->exists()) {
            return 'data';
        }

        if (RePeople::whereIn('registration_id', $fileIdVariants)->exists()) {
            return 're_people';
        }

        if (DeadPepole::whereIn('re_file_id', $fileIdVariants)->exists()) {
            return 'dead_people';
        }

        if (\App\Models\Sponsorship::whereIn('internal_file_number', $fileIdVariants)->exists()
            || \App\Models\Sponsorship::whereIn('relation_id_number', $fileIdVariants)->exists()) {
            return 'sponsorships';
        }

        return null;
    }

    /**
     * (3.3) رقم الملف المطلوب للنموذج: يُحجز مرة واحدة لكل جلسة ويُعاد استخدامه
     * حتى الحفظ (أو 12 ساعة كحد أقصى) بدل حجز رقم جديد عند كل زيارة.
     */
    private function resolveReservedFileNumber(): string
    {
        $sessionCode = session('reserved_code');
        $reservedAt = (int) session('reserved_code_at', 0);

        if (is_string($sessionCode)
            && preg_match('/^\d{6}$/', $sessionCode)
            && $reservedAt > 0
            && (time() - $reservedAt) < 43200) {
            return $sessionCode;
        }

        try {
            $fileIdNumber = generateUniqueReservedCode('data', 'file_id_number', session()->getId());
        } catch (\Throwable $e) {
            Log::warning('generateUniqueReservedCode failed, using temp fallback', [
                'error' => $e->getMessage(),
            ]);
            $fileIdNumber = null;
        }

        if (!is_string($fileIdNumber) || $fileIdNumber === '') {
            // رقم مؤقت فريد لا يُحفظ في DB - المستخدم سيحصل على رقم حقيقي عند الحفظ
            return 'TEMP-' . strtoupper(substr(uniqid(), -6));
        }

        session([
            'reserved_code' => $fileIdNumber,
            'reserved_code_at' => time(),
        ]);

        return $fileIdNumber;
    }

    public function index(): View|Response
    {
        if (PortalSetting::registrationClosed()) {
            return response()
                ->view('user.generalRegistration.maintenance')
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        // (3.3) لا نحجز رقماً جديداً عند كل زيارة — نعيد استخدام رقم الجلسة المحجوز
        $file_id_number = $this->resolveReservedFileNumber();

        // (3.3) كاش قوائم النموذج لمدة ساعة (يُبطَل تلقائياً عند تعديل الجداول)
        $lookups = PortalCache::remember('portal.lookups', 3600, static function () {
            return [
                'generalSection' => GeneralCategory::all(),
                'category_of_relationship' => CategoryOfRelation::all(),
                'ci_personal_cd' => CI_PERSONAL_CD::all(),
                'academic_qualification' => AcademicDegree::all(),
                'displacement_status' => DisplacementStatus::all(),
                'city' => City::all(),
                'province' => Province::all(),
                'health_status' => HealthStatus::all(),
                'employment_status_breadwinner' => Employment::all(),
                'HousingStatus' => HousingStatus::all(),
                'TypeOfAccommodation' => TypeOfAccommodation::all(),
                'documentTypes' => \App\Models\DocumentType::all(),
                'sponsorship_status' => SponsorshipStatus::all(),
                'guarantee_types' => TypeOfGuarantee::all(),
                'death_reasons' => DeathReason::all(),
                'bank_name' => BankName::all(),
            ];
        });

        $generalSection = $lookups['generalSection'];
        $category_of_relationship = $lookups['category_of_relationship'];
        $ci_personal_cd = $lookups['ci_personal_cd'];
        $academic_qualification = $lookups['academic_qualification'];
        $displacement_status = $lookups['displacement_status'];
        $city = $lookups['city'];
        $province = $lookups['province'];
        $health_status = $lookups['health_status'];
        $employment_status_breadwinner = $lookups['employment_status_breadwinner'];
        $HousingStatus = $lookups['HousingStatus'];
        $TypeOfAccommodation = $lookups['TypeOfAccommodation'];
        $documentTypes = $lookups['documentTypes'];
        $sponsorship_status = $lookups['sponsorship_status'];
        $guarantee_types = $lookups['guarantee_types'];
        $death_reasons = $lookups['death_reasons'];
        $bank_name = $lookups['bank_name'];
        
        // القيمة الافتراضية للضغط: مفعّل للتسجيل الرئيسي (لا توجد جمعية محددة بعد)
        $compressAttachments = true;
        
        return view(
            'user.generalRegistration.create',
            compact(
                'generalSection',
                'file_id_number',
                'category_of_relationship',
                'ci_personal_cd',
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
                'guarantee_types',
                'death_reasons',
                'bank_name',
                'compressAttachments'
            )
        );
    }

    /** مدة اعتبار الطلب «قيد المعالجة» (ثوانٍ) وبعدها يُسمح بإعادة المحاولة بنفس المعرّف */
    private const REQUEST_ID_PROCESSING_TTL = 600;
    /** مدة حفظ نتيجة الطلب الناجح لإعادتها عند تكرار الإرسال بنفس المعرّف */
    private const REQUEST_ID_DONE_TTL = 3600;

    /** تتبّع تقدّم الحفظ (يُقرأ عبر مسار save-progress بنفس معرّف الطلب) */
    private ?\App\Support\PortalSaveProgress $saveProgress = null;

    /**
     * نقطة الدخول لحفظ التسجيل العام.
     *
     * إن وصل معرّف طلب فريد (الترويسة X-Request-Id أو الحقل request_id) يُعالَج الطلب مرة واحدة فقط:
     *  - نفس المعرّف بعد نجاح الطلب الأول: تُعاد النتيجة السابقة دون إعادة معالجة (لا مرفقات مكررة).
     *  - نفس المعرّف والطلب الأول ما زال يعمل: 409 «قيد المعالجة».
     *  - بعد أي فشل يُحرَّر المعرّف فيُسمح بإعادة المحاولة.
     * بدون معرّف (مثل مسار واتساب الداخلي) يبقى السلوك القديم كما هو.
     */
    public function store(Request $request)
    {
        if (PortalSetting::registrationClosed()) {
            $message = 'عذرا مغلق للصيانة';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(array_merge(['success' => false], PortalErrorMessages::payload($message)), 503);
            }

            return redirect()->route('generalRegistration.index');
        }

        $requestId = $this->sanitizeRequestId($request->header('X-Request-Id') ?: $request->input('request_id'));

        if ($requestId === null) {
            return $this->storeInternal($request);
        }

        $key = 'public_reg_req:' . $requestId;
        $wantsJson = $request->ajax() || $request->wantsJson();

        if (!PortalCache::reserve($key, ['status' => 'processing', 'at' => time()], self::REQUEST_ID_PROCESSING_TTL)) {
            $existing = PortalCache::get($key);

            if (is_array($existing) && ($existing['status'] ?? null) === 'done') {
                Log::info('♻️ طلب تسجيل مكرر بنفس المعرّف: إعادة النتيجة السابقة دون معالجة', [
                    'request_id_prefix' => substr($requestId, 0, 8),
                ]);

                $redirect = (string) ($existing['redirect'] ?? route('user.thank.you.page'));
                if ($wantsJson) {
                    return response()->json([
                        'success' => true,
                        'duplicate' => true,
                        'redirect' => $redirect,
                        'warnings' => $existing['warnings'] ?? [],
                        'skipped_attachments' => $existing['warnings'] ?? [],
                        'pending_transfers_count' => $existing['pending_transfers_count'] ?? 0,
                    ]);
                }

                return redirect($redirect);
            }

            Log::info('⏳ طلب تسجيل مكرر بنفس المعرّف والطلب الأول قيد المعالجة', [
                'request_id_prefix' => substr($requestId, 0, 8),
            ]);

            $processingMessage = 'طلبك قيد الحفظ حالياً، يرجى الانتظار وعدم إعادة الإرسال.';
            $processingPayload = PortalErrorMessages::payload($processingMessage);
            if ($wantsJson) {
                return response()->json([
                    'success' => false,
                    'processing' => true,
                    'message' => $processingMessage,
                    'error_reference' => $processingPayload['reference'],
                    'error_fields' => [],
                ], 409);
            }

            return redirect()->back()->withInput()->with('registration_error', $processingPayload);
        }

        $this->saveProgress = class_exists(\App\Support\PortalSaveProgress::class)
            ? new \App\Support\PortalSaveProgress($requestId)
            : null;
        $this->progressUpdate(2, 'جاري استلام البيانات...');

        try {
            $response = $this->storeInternal($request);
        } catch (\Throwable $e) {
            PortalCache::forget($key);

            return $this->failUnexpected(
                $request,
                $e,
                'تعذّر حفظ الطلب بسبب عطل مؤقت. يرجى المحاولة مرة أخرى، وإن تكرر العطل تواصل مع الإدارة وأخبرهم برمز المتابعة.'
            );
        }

        $this->settleRequest($key, $response);

        return $response;
    }

    private function sanitizeRequestId($value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^[A-Za-z0-9\-]{16,64}$/', $value) === 1 ? $value : null;
    }

    /** يحسم نتيجة الطلب: النجاح يُخزَّن لإعادته عند التكرار، والفشل يُحرّر المعرّف. */
    private function settleRequest(string $key, $response): void
    {
        $success = false;
        $redirect = null;
        $extra = [];
        $failureMessage = 'تعذّر إكمال الحفظ، يرجى المحاولة مرة أخرى.';

        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            $success = $response->getStatusCode() < 400 && !empty($data['success']);
            $redirect = $data['redirect'] ?? null;
            $extra = [
                'warnings' => $data['warnings'] ?? [],
                'pending_transfers_count' => $data['pending_transfers_count'] ?? 0,
            ];
            if (!empty($data['message']) && is_string($data['message'])) {
                $failureMessage = $data['message'];
            }
        } elseif ($response instanceof \Illuminate\Http\RedirectResponse) {
            $thankYou = route('user.thank.you.page');
            $success = explode('?', $response->getTargetUrl(), 2)[0] === $thankYou;
            $redirect = $success ? $response->getTargetUrl() : null;

            // سبب الرفض يُقرأ من الجلسة نفسها التي ستعرضه الصفحة، حتى لا يظهر شريط التقدم برسالة عامة
            $session = $response->getSession();
            $registrationError = $session !== null ? $session->get('registration_error') : null;
            if (!$success && is_array($registrationError) && !empty($registrationError['message'])) {
                $failureMessage = (string) $registrationError['message'];
            }
        }

        if ($success) {
            PortalCache::put($key, array_merge([
                'status' => 'done',
                'redirect' => $redirect,
            ], $extra), self::REQUEST_ID_DONE_TTL);
            $this->progressDone($redirect);
            return;
        }

        PortalCache::forget($key);
        $this->progressFail($failureMessage);
    }

    private function progressUpdate(int $percent, string $message): void
    {
        if ($this->saveProgress !== null) {
            $this->saveProgress->update($percent, $message);
        }
    }

    private function progressStartFiles(int $total): void
    {
        if ($this->saveProgress !== null && $total > 0) {
            $this->saveProgress->startFiles($total, 0);
        }
    }

    private function progressAttachmentStep(string $label): void
    {
        if ($this->saveProgress !== null) {
            $this->saveProgress->fileStart($label);
            $this->saveProgress->fileDone(0);
        }
    }

    private function progressDone(?string $redirect): void
    {
        if ($this->saveProgress !== null) {
            $this->saveProgress->done('تم حفظ الطلب بنجاح', ['redirect' => $redirect]);
        }
    }

    private function progressFail(string $message): void
    {
        if ($this->saveProgress !== null) {
            $this->saveProgress->fail($message);
        }
    }

    /**
     * بوابة الرفض الوحيدة للتسجيل العام.
     *
     * تُنتج رسالة عربية واضحة مع أسباب مرتبطة بحقولها (التسمية والتبويب ورقم البطاقة)
     * ورمز متابعة قصير. لا يصل أي نص تقني إلى المستخدم: التفاصيل تُسجَّل في اللوغ
     * تحت الرمز نفسه ليراجعها المطوّر عند الشكوى.
     */
    private function rejectRegistration(
        Request $request,
        string $message,
        array $fields = [],
        int $status = 422,
        ?string $technical = null,
        ?string $reference = null
    ) {
        $payload = PortalErrorMessages::payload($message, $fields, $reference);

        Log::warning('⛔ رفض التسجيل العام', [
            // حقلان خامان للتشخيص الإداري فقط: لا يدخلان أي استجابة، ويبقى
            // reason/technical محجوبين كما هو الحال قبل إضافتهما.
            'identity_raw' => $this->rawIdentityFor($request),
            'file_id_number_raw' => $this->rawFileNumberFor($request),
            'reference' => $payload['reference'],
            'status' => $status,
            'reason' => PortalErrorMessages::maskTechnical($message),
            'field_keys' => array_column($fields, 'field'),
            'technical' => $technical === null ? null : PortalErrorMessages::maskTechnical($technical),
        ]);

        $this->progressFail($message);

        if ($request->ajax() || $request->wantsJson()) {
            $errors = [];
            foreach ($fields as $field) {
                $errors[$field['field']][] = $field['message'];
            }

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $errors,
                'error_reference' => $payload['reference'],
                'error_fields' => $payload['fields'],
            ], $status);
        }

        return redirect()->back()->withInput()->with('registration_error', $payload);
    }

    /** عطل غير متوقع: رسالة عامة للمستخدم، والاستثناء كامل في اللوغ مع رمز المتابعة. */
    private function failUnexpected(Request $request, \Throwable $e, string $message)
    {
        $reference = PortalErrorMessages::reference();

        Log::error('💥 عطل أثناء التسجيل العام', [
            'reference' => $reference,
            'exception' => get_class($e),
            'detail' => PortalErrorMessages::maskTechnical($e->getMessage()),
            'at' => $e->getFile() . ':' . $e->getLine(),
            'identity_raw' => $this->rawIdentityFor($request),
            'file_id_number_raw' => $this->rawFileNumberFor($request),
        ]);

        return $this->rejectRegistration($request, $message, [], 500, $e->getMessage(), $reference);
    }
    /**
     * أول هوية صالحة في الطلب، بالأوثق: المكفول، ثم الوالد/الوالدة/الأم،
     * ثم أفراد الأسرة والمتوفون الإضافيون، ثم بريد المستخدم الداخل.
     */
    private function rawIdentityFor(Request $request): ?string
    {
        foreach (['data_id_number', 'identity_number', 'identity', 'id_number'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['father_id', 'deceased_mother_id', 'mother_id', 'field_living_mother_id'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['family_members', 'additional_deceased'] as $group) {
            foreach ((array) $request->input($group, []) as $member) {
                foreach (['person_id', 'identity_number', 'id_number'] as $key) {
                    $value = trim((string) (is_array($member) ? ($member[$key] ?? '') : ''));
                    if (preg_match('/^\d{9,10}$/', $value) === 1) {
                        return $value;
                    }
                }
            }
        }

        $email = trim((string) optional($request->user())->email);

        return preg_match('/^\d{9,10}$/', $email) === 1 ? $email : null;
    }

    /** رقم الملف إن وُجد في الطلب — للربط المباشر بسجل المكفول. */
    private function rawFileNumberFor(Request $request): ?string
    {
        foreach (['file_id_number', 'source_file_id_number', 'file_id'] as $key) {
            $value = trim((string) $request->input($key));
            if ($value !== '' && preg_match('/^[A-Za-z0-9._-]{1,20}$/', $value) === 1) {
                return $value;
            }
        }

        return null;
    }

    private function validatePublicRegistration(Request $request): void
    {
        $numericRows = static function ($attribute, $value, $fail) {
            if (is_array($value)) {
                foreach (array_keys($value) as $index) {
                    if (!ctype_digit((string) $index)) {
                        $fail('ترتيب البطاقات غير صالح. احذف البطاقة وأضفها من جديد.');
                        break;
                    }
                }
            }
        };
        $rules = [
            'data_section_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('general_category', 'id')->where('status', 1)],
            'data_id_number' => 'required|string|digits:9',
            'data_first_name' => 'required|string|max:30',
            'data_father_name' => 'required|string|max:30',
            'data_grand_father_name' => 'required|string|max:30',
            'data_family_name' => 'required|string|max:30',
            'data_relationship' => 'required|integer|exists:category_of_relations,id',
            'data_birth_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'data_gender' => 'required|in:1,2',
            'data_phone_number' => ['required', 'string', 'regex:/^05[0-9]{8}$/'],
            'data_alt_phone_number' => ['nullable', 'string', 'regex:/^05[0-9]{8}$/'],
            'data_marital_status' => 'required|integer|exists:ci_personal_cd,id',
            'data_academic_qualification' => 'nullable|integer|exists:academic_degrees,id',
            'data_displacement_status' => 'required|integer|exists:displacement_statuses,id',
            'data_current_address' => 'required|string|max:30',
            'data_address_before_displacement' => 'nullable|string|max:30',
            'data_city' => 'required|integer|exists:city,id',
            'data_province' => 'required|integer|exists:provinces,id',
            'data_health_status' => 'required|integer|exists:health_statuses,id',
            'data_description_needs' => 'nullable|string',
            'mother_is_alive' => 'nullable|in:0,1',
            'mother_id' => 'nullable|string|digits:9',
            'family_members' => ['required', 'array', 'min:1', $numericRows],
            'family_members.*' => 'required|array',
            'family_members.*.person_id' => 'nullable|string|digits:9',
            'family_members.*.first_name' => 'required|string|max:30',
            'family_members.*.second_name' => 'nullable|string|max:30',
            'family_members.*.third_name' => 'nullable|string|max:30',
            'family_members.*.last_name' => 'required|string|max:30',
            'family_members.*.person_birth_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'family_members.*.person_gender' => 'required|in:1,2',
            'family_members.*.person_health_status' => 'nullable|integer|exists:health_statuses,id',
            'family_members.*.person_academic_degree' => 'nullable|integer|exists:academic_degrees,id',
            'family_members.*.person_note' => 'nullable|string',
            'additional_deceased' => ['nullable', 'array', $numericRows],
            'additional_deceased.*' => 'required|array',
            'additional_deceased.*.id_number' => 'required|string|digits:9',
            'additional_deceased.*.first_name' => 'required|string|max:30',
            'additional_deceased.*.second_name' => 'nullable|string|max:30',
            'additional_deceased.*.third_name' => 'nullable|string|max:30',
            'additional_deceased.*.last_name' => 'required|string|max:30',
            'additional_deceased.*.relationship' => 'required|string|in:father,mother,brother,sister,grandfather,grandmother,uncle,aunt,other',
            'additional_deceased.*.death_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'additional_deceased.*.death_reason' => 'required|integer|exists:death_reasons,id',
            'attachments' => ['nullable', 'array', $numericRows],
            'attachments.*' => 'required|array',
            'attachments.*.file_type' => 'required|string|max:64',
            'attachments.*.person_identity_number' => 'required|string|max:32',
        ];
        $needsMother = !in_array($request->input('data_relationship'), ['1', 1], true);
        foreach (['first_name', 'second_name', 'third_name', 'last_name'] as $name) {
            $rules['mother_' . $name] = ($needsMother ? 'required' : 'nullable') . '|string|max:30';
        }
        if ($needsMother) {
            $rules['mother_id'] = 'required|string|digits:9';
            $rules['mother_is_alive'] = 'required|in:0,1';
        }
        $deceasedSection = in_array($request->input('data_section_id'), ['1', 1], true);
        // الوصية هي الأم تعني أنه لا سجل أم أصلاً، فخانة الأم المتوفية لا تُحتسب لها ولا تُطالب ببياناتها
        $motherDeceased = $deceasedSection && $needsMother && (
            in_array($request->input('mother_is_alive'), ['0', 0], true)
            || $request->anyFilled(['deceased_mother_id', 'deceased_mother_first_name', 'deceased_mother_second_name',
                'deceased_mother_third_name', 'deceased_mother_last_name', 'mother_death_date', 'mother_death_reason'])
        );
        foreach (['father' => $deceasedSection, 'deceased_mother' => $motherDeceased] as $prefix => $required) {
            $presence = $required ? 'required' : 'nullable';
            $rules[$prefix . '_id'] = $presence . '|string|digits:9';
            $rules[$prefix . '_first_name'] = $presence . '|string|max:30';
            $rules[$prefix . '_last_name'] = $presence . '|string|max:30';
            $rules[$prefix . '_second_name'] = 'nullable|string|max:30';
            $rules[$prefix . '_third_name'] = 'nullable|string|max:30';
            $deathPrefix = $prefix === 'father' ? 'father' : 'mother';
            $rules[$deathPrefix . '_death_date'] = $presence . '|date_format:Y-m-d|before_or_equal:today';
            $rules[$deathPrefix . '_death_reason'] = $presence . '|integer|exists:death_reasons,id';
        }
        foreach ($rules as &$rule) {
            $rule = is_array($rule) ? array_merge(['bail'], $rule) : 'bail|' . $rule;
        }
        unset($rule);
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, [
            'required' => ':attribute مطلوب.',
            'array' => 'بيانات :attribute غير صالحة.',
            'string' => ':attribute يجب أن يكون نصاً صالحاً.',
            'integer' => 'يرجى اختيار قيمة صحيحة لحقل :attribute.',
            'exists' => 'القيمة المختارة لحقل :attribute غير متاحة، يرجى اختيار قيمة من القائمة الحالية.',
            'in' => 'القيمة المختارة لحقل :attribute غير صحيحة.',
            'digits' => ':attribute يجب أن يتكون من تسعة أرقام.',
            'date_format' => ':attribute غير صالح، يرجى اختيار تاريخ صحيح.',
            'before_or_equal' => ':attribute لا يمكن أن يكون في المستقبل.',
            'regex' => ':attribute يجب أن يتكون من عشرة أرقام ويبدأ بصفر وخمسة.',
            'family_members.required' => 'يجب إضافة فرد أسرة واحد على الأقل واستكمال بياناته.',
        ]);
        $attributes = [];
        foreach (array_keys($validator->getRules()) as $key) {
            $attributes[$key] = PortalErrorMessages::label($key);
        }
        $validator->setAttributeNames($attributes);
        $validator->after(function ($validator) use ($request, $needsMother, $deceasedSection, $motherDeceased) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $city = City::find($request->input('data_city'));
            if ($city && (string) $city->province_id !== (string) $request->input('data_province')) {
                $validator->errors()->add('data_city', 'المدينة لا تتبع المحافظة المحددة، يرجى إعادة اختيار المدينة.');
            }
            if (!$deceasedSection && $request->filled('additional_deceased')) {
                $validator->errors()->add('additional_deceased', 'بيانات المتوفين متاحة في قسم الأيتام فقط.');
            }
            if ($motherDeceased && in_array($request->input('mother_is_alive'), ['1', 1], true)) {
                // الخانة فُتحت فعلاً: يُرفض بسبب واضح على حقول الأم المتوفية، ولا يُطلب تعديل صلة القرابة
                $reason = 'الأم مسجَّلة في البيانات الأساسية على أنها على قيد الحياة، فلا يمكن حفظها في خانة الأم المتوفية. صحّحي حالة الأم إلى «متوفية» إن كانت متوفاة فعلاً، أو أفرغي خانة بيانات الأم المتوفية. لم يتم حفظ الطلب.';
                $validator->errors()->add('mother_is_alive', $reason);
                $validator->errors()->add('deceased_mother_id', $reason);
            }
            if ($motherDeceased && $request->input('mother_id') !== $request->input('deceased_mother_id')) {
                $validator->errors()->add('deceased_mother_id', 'رقم هوية الأم في البيانات الأساسية لا يطابق رقمها في بيانات المتوفين.');
            }
            $identities = ['data_id_number' => $request->input('data_id_number')];
            if ($needsMother) {
                $identities['mother_id'] = $request->input('mother_id');
            }
            if ($deceasedSection) {
                $identities['father_id'] = $request->input('father_id');
                foreach ($request->input('additional_deceased', []) ?? [] as $index => $person) {
                    $identities["additional_deceased.{$index}.id_number"] = $person['id_number'];
                }
            }
            foreach ($request->input('family_members') as $index => $member) {
                $identities["family_members.{$index}.person_id"] = $member['person_id'] ?? '';
            }
            $seen = [];
            foreach ($identities as $key => $identity) {
                if ($identity === '' || $identity === null) {
                    continue;
                }
                if (isset($seen[$identity])) {
                    $first = $seen[$identity];
                    $message = 'رقم الهوية مكرر بين ' . PortalErrorMessages::label($first) . ' و' . PortalErrorMessages::label($key) . '. لا يمكن إدخال الشخص مرتين.';
                    $validator->errors()->add($first, $message);
                    $validator->errors()->add($key, $message);
                } else {
                    $seen[$identity] = $key;
                }
            }
        });
        $validator->validate();
    }

    /** حقول خانة «بيانات الأم المتوفية» كما يرسلها نموذج التسجيل. */
    private const DECEASED_MOTHER_INPUTS = [
        'deceased_mother_id', 'deceased_mother_first_name', 'deceased_mother_second_name',
        'deceased_mother_third_name', 'deceased_mother_last_name', 'mother_death_date', 'mother_death_reason',
    ];

    /** أعمدة الأم في dead_people المقابلة لخانة الأم المتوفية. */
    private const DECEASED_MOTHER_COLUMNS = [
        'mother_id', 'mother_first_name', 'mother_second_name', 'mother_third_name',
        'mother_last_name', 'mother_death_date', 'mother_death_reason',
    ];

    /** مفاتيح بوابة الأم المتوفية في portal_general_registration_field_values. */
    private const DECEASED_MOTHER_PORTAL_KEYS = [
        'field_mother_status', 'field_mother_id', 'field_mother_first_name', 'field_mother_second_name',
        'field_mother_third_name', 'field_mother_last_name', 'field_mother_death_date', 'field_mother_death_reason',
    ];

    private function guardianIsMother(Request $request): bool
    {
        $relationship = $request->input('data_relationship');

        if (is_scalar($relationship) && (string) $relationship === '1') {
            return true;
        }

        return in_array($request->input('data_relationship_text'), ['أم', 'الأم'], true);
    }

    /**
     * مصدر الحقيقة في حالة الأم هو إعلان النموذج لا امتلاء خانة المتوفية:
     * الوصية هي الأم، أو حالة الأم «حية».
     */
    private function motherDeclaredAlive(Request $request): bool
    {
        if ($this->guardianIsMother($request)) {
            return true;
        }

        $isAlive = $request->input('mother_is_alive');

        return is_scalar($isAlive) && (string) $isAlive === '1';
    }

    /**
     * إخفاء خانة الأم المتوفية يعني أن قيمها بقايا النسخ الآلي أو المسودة، لا قرار المستخدم:
     * تُمسح الحقول وتُستبعد مرفقاتها وملفاتها المؤقتة قبل التحقق، فلا تُكتب في dead_people
     * ولا تُطالب شهادة وفاة بأمٍّ حية. أما عند فتح الخانة صراحةً فلا تُمسح القيم، لأن
     * validatePublicRegistration هو من يرفض بالسبب المفصّل بدل إسكات التناقض بصمت.
     * استثناء واحد: إذا كانت الوصية هي الأم فلا سجل أم أصلاً، فتُفرَّغ الخانة حتى لو فُتحت
     * ويُكمل التسجيل، لأن رفض طلب لا يمكن للمستخدم إصلاحه من واجهة لا تعرض له خانة.
     */
    private function discardHiddenDeceasedMother(Request $request): void
    {
        if (!$this->motherDeclaredAlive($request)) {
            return;
        }

        if (!$this->guardianIsMother($request)
            && is_scalar($request->input('deceased_mother_section_opened'))
            && (string) $request->input('deceased_mother_section_opened') === '1') {
            return;
        }

        $hasFieldValues = $request->anyFilled(self::DECEASED_MOTHER_INPUTS);
        $attachments = $request->input('attachments');
        $discardedIndexes = [];
        $tempPaths = [];
        $deceasedMotherIdentity = is_scalar($request->input('deceased_mother_id'))
            ? trim((string) $request->input('deceased_mother_id')) : '';
        $guardianIdentity = is_scalar($request->input('data_id_number'))
            ? trim((string) $request->input('data_id_number')) : '';

        // هوية المعيل تُستثنى: وسمٌ مطابق لها يخص بطاقة الوصي لا خانة الأم
        if ($deceasedMotherIdentity === $guardianIdentity) {
            $deceasedMotherIdentity = '';
        }

        if (is_array($attachments)) {
            foreach ($attachments as $index => $attachment) {
                if (!is_array($attachment)) {
                    continue;
                }

                $person = is_scalar($attachment['person_identity_number'] ?? null)
                    ? trim((string) $attachment['person_identity_number']) : '';
                $isDeceasedMotherZone = in_array($person, ['deceased_mother', 'default_mother'], true)
                    || ($deceasedMotherIdentity !== '' && $person === $deceasedMotherIdentity);

                if (!$isDeceasedMotherZone) {
                    continue;
                }

                $discardedIndexes[] = $index;

                if (is_string($attachment['temp_path'] ?? null)) {
                    $tempPaths[] = $attachment['temp_path'];
                }
            }
        }

        if (!$hasFieldValues && $discardedIndexes === []) {
            return;
        }

        $request->merge(array_fill_keys(self::DECEASED_MOTHER_INPUTS, null));

        if ($discardedIndexes !== []) {
            // الفهارس الأصلية لبقية المرفقات تبقى كما هي حتى لا تتغير مطابقة family_{idx}
            $remaining = $attachments;
            $remainingFiles = is_array($request->files->get('attachments')) ? $request->files->get('attachments') : [];
            foreach ($discardedIndexes as $index) {
                unset($remaining[$index], $remainingFiles[$index]);
            }
            $request->merge(['attachments' => $remaining]);
            // كومة الملفات تُنقّى أيضاً: Request::all() يدمجها، وبقاؤها تُبقي خانة فارضة التحقق
            $request->files->set('attachments', $remainingFiles);
        }

        $this->deleteTempAttachments($tempPaths);

        Log::info('🗑️ تجاهل خانة الأم المتوفية لأن الأم حية أو هي الوصية', [
            'cleared_fields' => $hasFieldValues ? count(self::DECEASED_MOTHER_INPUTS) : 0,
            'discarded_attachments' => count($discardedIndexes),
        ]);
    }

    /** حذف ملفات الرفع المؤقتة المستبعدة، بمسار بوابة التسجيل فقط. */
    private function deleteTempAttachments(array $tempPaths): void
    {
        $disk = \Storage::disk('public');

        foreach (array_unique($tempPaths) as $tempPath) {
            if (preg_match(self::TEMP_ATTACHMENT_PATH_PATTERN, $tempPath) !== 1
                || in_array(basename($tempPath), ['.', '..'], true)) {
                continue;
            }

            try {
                $disk->delete($tempPath);
            } catch (\Throwable $exception) {
                Log::warning('تعذر حذف ملف مؤقت مستبعد: '
                    . PortalErrorMessages::maskTechnical($exception->getMessage()));
            }
        }
    }

    /**
     * أعمدة الأم في dead_people: لا تُكتب من خانة الأم المتوفية إذا أعلن النموذج أنها حية،
     * حتى لو وصلت قيمها بتعديل يدوي على الطلب.
     */
    private function deceasedMotherColumnValues(Request $request): array
    {
        if ($this->motherDeclaredAlive($request)) {
            return array_fill_keys(self::DECEASED_MOTHER_COLUMNS, null);
        }

        return [
            'mother_id' => $request->input('deceased_mother_id'),
            'mother_first_name' => $request->input('deceased_mother_first_name'),
            'mother_second_name' => $request->input('deceased_mother_second_name'),
            'mother_third_name' => $request->input('deceased_mother_third_name'),
            'mother_last_name' => $request->input('deceased_mother_last_name'),
            'mother_death_date' => $request->input('mother_death_date'),
            'mother_death_reason' => $request->input('mother_death_reason'),
        ];
    }

    public function approveGuardianPromotion(MemberTransferRequest $transfer, ?int $reviewerId)
    {
        if (!$transfer->isGuardianPromotion() || $transfer->status !== MemberTransferRequest::STATUS_PENDING) {
            throw new \RuntimeException('هذا الطلب ليس طلب تحويل معلقاً إلى معيل.');
        }

        $snapshot = $transfer->member_snapshot;
        $request = Request::create('/', 'POST', $snapshot['registration']);
        $request->headers->set('Accept', 'application/json');
        $request->setRouteResolver(fn () => (new \Illuminate\Routing\Route('POST', '/', []))->name('store.generalRegistration'));
        foreach ($snapshot['files'] ?? [] as $index => $file) {
            $request->files->set('attachments', array_replace($request->files->get('attachments', []), [
                $index => ['file' => new \Illuminate\Http\UploadedFile(
                    $transfer->promotionAttachmentPath((int) $index), $file['name'], $file['mime'], null, true
                )],
            ]));
        }

        return $this->storeInternal($request, $transfer, $reviewerId);
    }

    private function queueGuardianPromotion(Request $request, string $fileIdNumber, array $link)
    {
        $existing = MemberTransferRequest::pending()
            ->where('identity_number', $request->input('data_id_number'))
            ->where('member_snapshot->request_type', MemberTransferRequest::TYPE_GUARDIAN_PROMOTION)
            ->lockForUpdate()->first();
        $createdPaths = [];

        try {
            if (!$existing) {
                $registration = $request->input();
                unset($registration['_token'], $registration['request_id'], $registration['document_file']);
                $registration['file_id_number'] = $fileIdNumber;
                $registration['original_file_id_number'] = $fileIdNumber;
                $files = [];
                $directory = 'pending_guardian_promotions/' . bin2hex(random_bytes(16));
                foreach ($registration['attachments'] ?? [] as $index => $attachment) {
                    $file = $request->file("attachments.$index.file");
                    $source = $file ? $file->getRealPath() : \Storage::disk('public')->path($attachment['temp_path']);
                    $mime = $this->detectUploadMime($source);
                    $extension = $this->resolveAttachmentExtension($mime, $source);
                    $path = $directory . '/' . $index . '.' . $extension;
                    $createdPaths[] = $path;
                    $stream = fopen($source, 'rb');
                    try {
                        if (!is_resource($stream) || !\Storage::disk('local')->put($path, $stream)
                            || \Storage::disk('local')->size($path) !== filesize($source)) {
                            throw new \RuntimeException('تعذر حفظ مرفقات طلب التحويل.');
                        }
                    } finally {
                        if (is_resource($stream)) fclose($stream);
                    }
                    $files[$index] = ['path' => $path, 'name' => $file ? $file->getClientOriginalName() : basename($source), 'mime' => $mime];
                    unset($registration['attachments'][$index]['temp_path'], $registration['attachments'][$index]['file']);
                }
                $existing = MemberTransferRequest::create([
                    'data_id' => null,
                    'file_id_number' => (int) $fileIdNumber,
                    'source_file_id_number' => (int) $link['file_id_number'],
                    'identity_number' => (int) $request->input('data_id_number'),
                    'status' => MemberTransferRequest::STATUS_PENDING,
                    'member_snapshot' => [
                        'request_type' => MemberTransferRequest::TYPE_GUARDIAN_PROMOTION,
                        'first_name' => $request->input('data_first_name'),
                        'second_name' => $request->input('data_father_name'),
                        'third_name' => $request->input('data_grand_father_name'),
                        'last_name' => $request->input('data_family_name'),
                        'registration' => $registration,
                        'files' => $files,
                    ],
                ]);
                markCodeAsUsed($fileIdNumber);
            }
            DB::commit();
        } catch (\Throwable $error) {
            \Storage::disk('local')->delete($createdPaths);
            throw $error;
        }

        if ($request->hasSession()) {
            $request->session()->forget(['reserved_code', 'reserved_code_at']);
        }
        $redirect = route('user.thank.you.page', ['guardian_promotion' => 'pending']);
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم استلام طلب التسجيل، وتحويلك إلى معيل مستقل بانتظار موافقة الإدارة. لم يتغير ارتباطك بالأسرة الحالية.',
                'redirect' => $redirect,
                'pending_transfers_count' => 1,
            ]);
        }

        return redirect()->to($redirect);
    }

    private function storeInternal(Request $request, ?MemberTransferRequest $promotion = null, ?int $reviewerId = null)
    {
        $maxRetries = 3;
        $retryCount = 0;
        $pendingStores = [];
        $preparedFiles = [];
        $publicSubmission = $request->route()?->getName() === 'store.generalRegistration';

        // (3.1) قفل لكل هوية معيل: يمنع حفظين متزامنين لنفس الشخص
        $lockIdentity = is_scalar($request->input('data_id_number'))
            ? trim((string) $request->input('data_id_number')) : '';
        $storeLock = null;
        if ($lockIdentity !== '') {
            $storeLock = PortalCache::lock('guardian:' . sha1($lockIdentity), 30);
            try {
                $storeLock?->block(5);
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException $lockTimeout) {
                return $this->rejectRegistration(
                    $request,
                    'يوجد طلب آخر قيد الحفظ لنفس الشخص. يرجى الانتظار قليلاً ثم إعادة المحاولة.',
                    [PortalErrorMessages::field('data_id_number', 'عليه طلب حفظ آخر قيد التنفيذ الآن.')],
                    409,
                    $lockTimeout->getMessage()
                );
            } catch (\Throwable $lockError) {
                // القفل حماية إضافية من التزامن، لا شرط للحفظ: تعذّر تأمينه لا يرفض طلباً صحيحاً
                Log::warning('تعذّر تأمين قفل الحفظ، تم المتابعة بدونه: '
                    . PortalErrorMessages::maskTechnical($lockError->getMessage()));
                $storeLock = null;
            }
        }

        try {
        while (true) {
            try {
                // 🔹 استبعاد بطاقات أفراد الأسرة الفارغة تماماً (بلا هوية ولا أسماء)
                //    مع الحفاظ على أرقامها الأصلية حتى لا تتغير مطابقة مرفقات family_{idx}
                $rawFamilyMembers = $request->input('family_members');
                if ($publicSubmission) {
                    if (is_array($rawFamilyMembers)) {
                        unset($rawFamilyMembers['template']);
                        $request->merge(['family_members' => $rawFamilyMembers]);
                    }
                    // حالة الأم هي الحكم: خانة الأم المتوفية المخفية لا تُكتب ولا تُطلب
                    $this->discardHiddenDeceasedMother($request);
                    $this->validatePublicRegistration($request);
                } elseif (is_array($rawFamilyMembers)) {
                    $rawFamilyMembers = array_filter($rawFamilyMembers, function ($member) {
                        if (!is_array($member)) {
                            return false;
                        }
                        return !empty($member['person_id'])
                            || !empty($member['first_name'])
                            || !empty($member['second_name'])
                            || !empty($member['third_name'])
                            || !empty($member['last_name']);
                    });
                    $request->merge(['family_members' => $rawFamilyMembers]);
                }

                // عدّادات ملخص التسجيل (تُسجَّل بعد commit للتأكد من دخول جميع الأقسام)
                $attachmentsSaved = 0;
                $userCreated = false;
                // (2.4) المرفقات التي لم تُحفظ مع سببها — تُعاد في warnings بدل إسقاطها بصمت
                $skippedAttachments = [];
                // ما غطّاه الطلب فعلياً من (هوية → نوع وثيقة) لفحص الوثائق الإلزامية
                $coveredAttachments = [];

                // 1. Validate basic data and attachments
                // صفحة التسجيل العامة (المسار store.generalRegistration) تفرض «صور فقط»،
                // بينما مسار واتساب الداخلي (Request مُصنَّع بلا Route) يبقى محتفظاً بدعم PDF.
                $imagesOnly = $request->route() !== null
                    && $request->route()->getName() === 'store.generalRegistration';

                $documentFileMimes = $imagesOnly
                    ? 'jpg,jpeg,png,webp,gif,bmp,avif,tif,tiff,ico,jfif,heic,heif'
                    : 'jpg,jpeg,png,pdf,heic';

                $attachmentMimetypes = 'image/jpeg,image/pjpeg,image/png,image/webp,image/gif,image/bmp,image/x-bmp,image/x-ms-bmp,image/avif,image/heic,image/heif,image/tiff,image/x-icon,image/vnd.microsoft.icon,application/octet-stream'
                    . ($imagesOnly ? '' : ',application/pdf');

                $request->validate([
                'file_id_number' => 'required|string|regex:/^[0-9]{6}$/',
                'original_file_id_number' => ['nullable', 'string', 'regex:/^(?:[0-9]{6}|TEMP-[A-Z0-9]{6})$/'],
                'data_section_id' => 'required|integer',
                'data_id_number' => 'required|string|digits:9',
                'data_first_name' => 'required|string|max:255',
                'data_father_name' => 'nullable|string|max:255',
                'data_grand_father_name' => 'nullable|string|max:255',
                'data_family_name' => 'nullable|string|max:255',
                'data_relationship' => 'nullable|string|max:100',
                'data_birth_date' => 'nullable|date',
                'data_gender' => 'nullable|in:1,2',
                'data_phone_number' => 'nullable|string|max:15',
                'data_alt_phone_number' => 'nullable|string|max:15',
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
                'data_request_status' => 'nullable|integer',
                // Mother fields (living - baseTap)
                'mother_id' => 'nullable|string|digits:9',
                'mother_first_name' => 'nullable|string|max:255',
                'mother_second_name' => 'nullable|string|max:255',
                'mother_third_name' => 'nullable|string|max:255',
                'mother_last_name' => 'nullable|string|max:255',
                'mother_is_alive' => 'nullable|in:0,1',
                // Mother fields (deceased - deceased tab)
                'deceased_mother_id' => 'nullable|string|digits:9',
                'deceased_mother_first_name' => 'nullable|string|max:255',
                'deceased_mother_second_name' => 'nullable|string|max:255',
                'deceased_mother_third_name' => 'nullable|string|max:255',
                'deceased_mother_last_name' => 'nullable|string|max:255',
                // Family members (required — at least one)
                'family_members' => 'required|array|min:1',
                // Attachments
                'document_file.*' => 'required|file|mimes:' . $documentFileMimes . '|max:5120',
                // 🛡️ (2.2) مرفقات البوابة: قائمة سماح للامتداد + حد للحجم + مسار مؤقت مُقيَّد
                'attachments' => 'nullable|array',
                // mimetypes (نوع المحتوى) بدل mimes (الامتداد).
                // application/octet-stream مسموح فقط لصور HEIC التي يعجز finfo عن كشفها،
                // ويُرفض لاحقاً في resolveAttachmentExtension إن لم تكن صورة HEIC حقيقية.
                'attachments.*.file' => 'nullable|file|max:5120|mimetypes:' . $attachmentMimetypes,
                // مصفوفة لا نص: فاصل القواعد "|" موجود داخل النمط نفسه
                'attachments.*.temp_path' => ['nullable', 'string', 'max:255', 'regex:' . self::TEMP_ATTACHMENT_PATH_PATTERN],
                'attachments.*.stored_file_name' => 'nullable|string|max:255',
                'attachments.*.file_type' => 'nullable|string|max:64',
                'attachments.*.person_identity_number' => 'nullable|string|max:32',
                'attachments.*.file_id_number' => 'nullable|string|max:16',
            ], [
                'file_id_number.required' => 'رقم الملف الموحد مطلوب.',
                'file_id_number.regex' => 'رقم الملف يجب أن يتكون من 6 أرقام فقط (لا يقبل TEMP- أو أي رمز آخر). يرجى إعادة تحميل الصفحة ثم المحاولة مرة أخرى.',
                'original_file_id_number.regex' => 'رقم الملف الأصلي أو رمز الصفحة المؤقت غير صالح. يرجى إعادة تحميل الصفحة ثم المحاولة مرة أخرى.',
                'data_id_number.required' => 'رقم الهوية مطلوب.',
                'data_id_number.digits' => 'رقم الهوية يجب أن يكون 9 أرقام بالضبط.',
                'mother_id.digits' => 'رقم هوية الأم يجب أن يكون 9 أرقام بالضبط.',
                'deceased_mother_id.digits' => 'رقم هوية الأم المتوفية يجب أن يكون 9 أرقام بالضبط.',
                'document_file.*.mimes' => $imagesOnly
                    ? 'يجب أن تكون صيغة الملف صورة فقط (jpg، jpeg، png، webp، gif، bmp، avif، tiff، heic).'
                    : 'يجب أن تكون صيغة الملف jpg أو jpeg أو png أو pdf أو heic.',
                'document_file.*.max' => 'حجم الملف لا يجوز أن يتجاوز 5 ميغابايت.',
                'attachments.*.file.mimetypes' => $imagesOnly
                    ? 'صيغة المرفق غير مدعومة. تُقبل الصور فقط وتُحوَّل تلقائياً إلى JPG، ولا تُقبل ملفات PDF أو الفيديو أو المستندات.'
                    : 'صيغة المرفق غير مدعومة. الصور تُقبل بكل صيغها وتُحوَّل تلقائياً إلى JPG، كما يُقبل PDF.',
                'attachments.*.file.max' => 'حجم المرفق لا يجوز أن يتجاوز 5 ميغابايت.',
                'attachments.*.temp_path.regex' => 'مسار الرفع المؤقت غير صالح.',
                'family_members.required' => 'يجب إضافة فرد أسرة واحد على الأقل قبل الحفظ.',
                'family_members.min' => 'يجب إضافة فرد أسرة واحد على الأقل قبل الحفظ.',
            ]);


            // استخدم رقم الملف مع الأصفار البادئة دائماً
            $fileIdNumber = str_pad($request->input('file_id_number'), 6, '0', STR_PAD_LEFT);

            $guardianIdentity = $request->input('data_id_number');
            $useExistingGuardian = false;
            $existingGuardianData = null;
            $existingFileIdNumber = null;
            // رقم الملف الذي وُلِّد لهذه الصفحة قبل أي استبدال
            // (يُستخدم لإعادة ربط السجلات التابعة له بملف المعيل الموجود)
            $originalPageFileId = $request->input('original_file_id_number');
            $requestedFileIdNumber = is_string($originalPageFileId) && preg_match('/^[0-9]{6}$/', $originalPageFileId)
                ? $originalPageFileId
                : $fileIdNumber;

            // 1️⃣ أولاً: البحث عن معيل موجود في قاعدة البيانات (أحدث سجل عند تكرار الهوية)
            if (!empty($guardianIdentity)) {
                $existingGuardianData = app(GuardianFileService::class)->findLatestDataByIdentity((string) $guardianIdentity);

                if ($existingGuardianData) {
                    $useExistingGuardian = true;
                    $existingFileIdNumber = $existingGuardianData->file_id_number;
                    $fileIdNumber = $existingFileIdNumber; // استخدام رقم الملف الموجود
                    Log::info('🔗 تم العثور على معيل موجود', [
                        'file_id' => $existingFileIdNumber,
                        'identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                    ]);
                }
            }

            // لم يُعثر على ملف للمعيل: استخدام رقم الملف المولَّد لهذه الصفحة
            // (يُلغي أي تعديل قد تسببت به الواجهة عند وجود ملف سابق)
            if (!$useExistingGuardian && $requestedFileIdNumber !== $fileIdNumber) {
                $fileIdNumber = $requestedFileIdNumber;
            }

            if ($promotion && $useExistingGuardian) {
                return $this->rejectRegistration($request, 'أصبح لهذا الشخص ملف معيل مستقل؛ لم يتم تنفيذ التحويل.', [], 422);
            }

            $guardianLink = null;
            if (!$useExistingGuardian && !$promotion && !empty($guardianIdentity)) {
                $guardianLink = $this->classifyIdentityLink((string) $guardianIdentity, $fileIdNumber);
                if ($guardianLink !== null && !($publicSubmission && $guardianLink['type'] === 'member' && MemberTransferRequest::tableExists())) {
                    $otherFile = $guardianLink['file_id_number'];
                    return $this->rejectRegistration(
                        $request,
                        'هذا الشخص مسجل مسبقاً في النظام ومرتبط بمعيل آخر (رقم ملف ' . $otherFile . '). لا يمكن ربطه بهذا الطلب. يرجى التواصل مع إدارة المؤسسة.',
                        [PortalErrorMessages::field('data_id_number', 'مسجل مسبقاً في ملف آخر برقم ' . $otherFile . '.')],
                        422
                    );
                }
            }

            // تحقق من تكرار رقم الملف العام
            // سياسة العمل: عند وجود بيانات قديمة لنفس رقم الملف يتم تحديثها فقط دون حذف أي سجل
            //              (بدلاً من رفض الحفظ برسالة خطأ)
            if (!$useExistingGuardian && \App\Models\Data::where('file_id_number', $fileIdNumber)->exists()) {
                $conflictingFileData = \App\Models\Data::where('file_id_number', $fileIdNumber)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();

                if ($conflictingFileData) {
                    if ($publicSubmission && (string) $conflictingFileData->data_id_number !== (string) $guardianIdentity) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'file_id_number' => 'رقم الملف مرتبط بشخص آخر. أعد فتح صفحة التسجيل للحصول على رقم ملف جديد؛ لم تُعدّل بيانات أي شخص.',
                        ]);
                    }
                    $useExistingGuardian = true;
                    $existingGuardianData = $conflictingFileData;
                    $existingFileIdNumber = $conflictingFileData->file_id_number;

                    Log::info('ℹ️ رقم الملف موجود مسبقاً - سيتم تحديث السجل الموجود بدلاً من إنشاء سجل جديد', [
                        'file_id_number' => $fileIdNumber,
                        'existing_identity_masked' => $this->maskTail((string) $conflictingFileData->data_id_number, 3),
                        'submitted_identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                    ]);
                }
            }

            // 1️⃣ التحقق من أفراد الأسرة قبل فتح المعاملة
            //    (أي فشل هنا يعيد الرد قبل أي كتابة في القاعدة، فلا تبقى معاملة مفتوحة)
            $familyMembers = $request->input('family_members');

            if (is_array($familyMembers) && count($familyMembers) > 0) {
                // منع تكرار نفس رقم الهوية داخل الطلب الواحد
                $seenFamilyIdentities = [];

                // التحقق من صحة أرقام الهوية لأفراد الأسرة ومنع التكرار
                foreach ($familyMembers as $index => $member) {
                    if (!empty($member['person_id'])) {
                        // التحقق من أن رقم الهوية 9 أرقام
                        if (!preg_match('/^\d{9}$/', $member['person_id'])) {
                            $reason = 'رقم الهوية يجب أن يكون 9 أرقام بالضبط.';
                            return $this->rejectRegistration(
                                $request,
                                'فرد الأسرة رقم ' . ($index + 1) . ': ' . $reason,
                                [PortalErrorMessages::field("family_members.{$index}.person_id", $reason)],
                                422
                            );
                        }

                        // 🆕 منع تكرار نفس الرقم داخل الطلب الواحد (وإلا ضاع فرد بصمت)
                        $memberIdentityKey = (string) $member['person_id'];
                        if (isset($seenFamilyIdentities[$memberIdentityKey])) {
                            $firstIndex = $seenFamilyIdentities[$memberIdentityKey];
                            $reason = 'نفس رقم الهوية مسجّل في البطاقة ' . ($firstIndex + 1) . ' وفي هذه البطاقة. احذف إحدى البطاقتين.';
                            return $this->rejectRegistration(
                                $request,
                                'رقم الهوية ' . $memberIdentityKey . ' مكرر في أفراد الأسرة: البطاقة ' . ($firstIndex + 1) . ' والبطاقة ' . ($index + 1) . '. لا يمكن حفظ الشخص نفسه مرتين.',
                                [
                                    PortalErrorMessages::field("family_members.{$firstIndex}.person_id", $reason),
                                    PortalErrorMessages::field("family_members.{$index}.person_id", $reason),
                                ],
                                422
                            );
                        }
                        $seenFamilyIdentities[$memberIdentityKey] = $index;

                        // 🆕 الشخص مرتبط بملف معيل آخر:
                        //    - معيل لملف آخر: يبقى رفضاً، فضمّه فرداً يعني تجريده من ملفه (قرار إداري)
                        //    - فرد أسرة في ملف آخر: الطلب يُقبل والنقل يُعلَّق حتى موافقة الإدارة (يُسجَّل داخل المعاملة)
                        $memberLink = $this->classifyIdentityLink($memberIdentityKey, $fileIdNumber);

                        if ($memberLink !== null && $memberLink['type'] === 'guardian'
                            && $publicSubmission && MemberTransferRequest::tableExists()
                            && Data::where('data_id_number', $memberIdentityKey)->count() !== 1) {
                            $reason = 'لهذه الهوية أكثر من ملف معيل؛ يلزم توحيد ملفاتها قبل طلب الضم.';
                            return $this->rejectRegistration(
                                $request,
                                'الشخص برقم هوية ' . $memberIdentityKey . ' له أكثر من ملف معيل. لا يمكن إنشاء طلب الضم قبل مراجعة الملفات.',
                                [PortalErrorMessages::field("family_members.{$index}.person_id", $reason)],
                                422
                            );
                        }

                        if ($memberLink !== null && $memberLink['type'] === 'guardian'
                            && !($publicSubmission && MemberTransferRequest::tableExists())) {
                            $reason = 'مسجّل كمعيل لملف آخر برقم ' . $memberLink['file_id_number'] . '. لا يمكن ضمّه كفرد أسرة.';
                            return $this->rejectRegistration(
                                $request,
                                'الشخص برقم هوية ' . $memberIdentityKey . ' (البطاقة ' . ($index + 1) . ') مسجل كمعيل لملف آخر (رقم ملف ' . $memberLink['file_id_number'] . '). لا يمكن ضمه كفرد أسرة. يرجى التواصل مع إدارة المؤسسة.',
                                [PortalErrorMessages::field("family_members.{$index}.person_id", $reason)],
                                422
                            );
                        }
                    }
                }
            }

            if ($publicSubmission) {
                $this->validatePublicAttachmentSources($request, $fileIdNumber);
            }

            DB::beginTransaction();
            $promotionMember = null;
            if ($promotion) {
                $lockedPromotion = MemberTransferRequest::whereKey($promotion->id)->lockForUpdate()->first();
                if (!$lockedPromotion || $lockedPromotion->status !== MemberTransferRequest::STATUS_PENDING
                    || !$lockedPromotion->isGuardianPromotion() || $lockedPromotion->member_snapshot !== $promotion->member_snapshot) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data_id_number' => 'لم يعد طلب التحويل معلقاً أو تغيّرت بياناته؛ أعد تحميل الصفحة.']);
                }
                $promotion = $lockedPromotion;
                $members = RePeople::where('person_id', $guardianIdentity)->lockForUpdate()->get();
                $promotionMember = $members->first(fn ($member) => (int) $member->registration_id === $promotion->source_file_id_number);
                if (!$promotionMember || $members->count() !== 1) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data_id_number' => 'تغيّر ارتباط الفرد أو أصبح مكرراً في الأسر؛ لم يتم تنفيذ التحويل.']);
                }
                if (Data::where('data_id_number', $guardianIdentity)->lockForUpdate()->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['data_id_number' => 'أصبح لهذا الشخص ملف معيل مستقل؛ لم يتم تنفيذ التحويل.']);
                }
            }
            $this->progressUpdate(10, 'جاري إنشاء وحفظ بيانات الاستمارة...');

            // ================================================
            // 🔄 إعادة فحص تكرار رقم الملف نفسه داخل المعاملة
            //    قد كتب طلب متزامن هذا الرقم في data / re_people /
            //    dead_people / sponsorships بين الفحص السابق والكتابة.
            //    عند التكرار يُولَّد رقم بديل فوراً ويُستبدل في كل ما بعده
            //    (سجل المعيل، الأفراد، المتوفون، البنك، المرفقات، الملخص).
            // ================================================
            if (!$useExistingGuardian) {
                $fileNumberConflictTable = $this->findFileNumberConflict($fileIdNumber, (string) $guardianIdentity);

                if ($fileNumberConflictTable !== null) {
                    $regeneratedFileIdNumber = generateUniqueReservedCode('data', 'file_id_number');

                    if (empty($regeneratedFileIdNumber) || $regeneratedFileIdNumber === $fileIdNumber) {
                        DB::rollBack();
                        return $this->rejectRegistration(
                            $request,
                            'تعذر حفظ الطلب: رقم الملف مستخدم في سجل آخر ولم ينجح توليد رقم بديل. يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى.',
                            [PortalErrorMessages::field('file_id_number', 'مستخدم في سجل آخر، وتعذّر توليد رقم بديل.')],
                            422,
                            'conflict_table=' . $fileNumberConflictTable
                        );
                    }

                    Log::warning('♻️ رقم ملف مكرر داخل المعاملة - تم توليد رقم بديل', [
                        'old_file_id' => $fileIdNumber,
                        'new_file_id' => $regeneratedFileIdNumber,
                        'conflict_table' => $fileNumberConflictTable,
                        'guardian_identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                    ]);

                    $fileIdNumber = $regeneratedFileIdNumber;
                    $requestedFileIdNumber = $regeneratedFileIdNumber;
                    $originalPageFileId = $regeneratedFileIdNumber;
                }
            }

            // ================================================
            // 🔒 إعادة فحص الارتباط بملف آخر داخل المعاملة
            //    (يُغلق سباق التزامن: قد يُدخل طلب آخر نفس الشخص بين الفحص السابق والكتابة)
            //    سياسة العمل:
            //      - معيل مرتبط بملف آخر (المعيل المتقدم أو فرد مُدخل وهو ولي أمر ملف) ⇒ إيقاف العملية دون كتابة
            //      - فرد أسرة مرتبط بملف آخر ⇒ الطلب يُقبل، ويُصف الفرد في طابور نقل معلّق حتى موافقة الإدارة
            // ================================================
            $inTransactionConflictMsg = null;
            $inTransactionConflictField = 'data_id_number';
            $inTransactionConflictReason = '';
            $pendingTransfers = [];

            if (!$useExistingGuardian && !$promotion && !empty($guardianIdentity)) {
                RePeople::where('person_id', $guardianIdentity)->lockForUpdate()->get();
                $guardianLink = $this->classifyIdentityLink((string) $guardianIdentity, $fileIdNumber);
                if ($guardianLink !== null && !($publicSubmission && $guardianLink['type'] === 'member' && MemberTransferRequest::tableExists())) {
                    $otherFile = $guardianLink['file_id_number'];
                    $inTransactionConflictMsg = 'هذا الشخص مسجل مسبقاً في النظام ومرتبط بمعيل آخر (رقم ملف ' . $otherFile . '). لا يمكن ربطه بهذا الطلب. يرجى التواصل مع إدارة المؤسسة.';
                    $inTransactionConflictReason = 'مسجّل مسبقاً في ملف آخر برقم ' . $otherFile . '.';
                }
            }

            if ($inTransactionConflictMsg === null && is_array($familyMembers)) {
                foreach ($familyMembers as $memberIndex => $member) {
                    $memberIdentity = trim((string) ($member['person_id'] ?? ''));
                    if ($memberIdentity === '') {
                        continue;
                    }

                    $memberLink = $this->classifyIdentityLink($memberIdentity, $fileIdNumber);

                    if ($memberLink === null) {
                        continue;
                    }

                    if ($memberLink['type'] === 'guardian') {
                        if ($publicSubmission && MemberTransferRequest::tableExists()
                            && Data::where('data_id_number', $memberIdentity)->lockForUpdate()->get(['id'])->count() !== 1) {
                            $inTransactionConflictMsg = 'الشخص برقم هوية ' . $memberIdentity . ' له أكثر من ملف معيل. لا يمكن إنشاء طلب الضم قبل مراجعة الملفات.';
                            $inTransactionConflictField = "family_members.{$memberIndex}.person_id";
                            $inTransactionConflictReason = 'لهذه الهوية أكثر من ملف معيل؛ يلزم توحيد ملفاتها قبل طلب الضم.';
                            break;
                        }

                        if (!$publicSubmission || !MemberTransferRequest::tableExists()) {
                            $inTransactionConflictMsg = 'الشخص برقم هوية ' . $memberIdentity . ' (البطاقة ' . ($memberIndex + 1) . ') مسجل كمعيل لملف آخر (رقم ملف ' . $memberLink['file_id_number'] . '). لا يمكن ضمه كفرد أسرة. يرجى التواصل مع إدارة المؤسسة.';
                            $inTransactionConflictField = "family_members.{$memberIndex}.person_id";
                            $inTransactionConflictReason = 'مسجّل كمعيل لملف آخر برقم ' . $memberLink['file_id_number'] . '.';
                            break;
                        }

                        $pendingTransfers[$memberIdentity] = [
                            'source_file_id_number' => (int) $memberLink['file_id_number'],
                            'source_data_id' => (int) ($memberLink['data_id'] ?? 0),
                            'member' => $member,
                            'request_type' => MemberTransferRequest::TYPE_GUARDIAN_AS_MEMBER,
                        ];
                        continue;
                    }

                    // جدول الطابور غير مثبَّت: لا نكتب طلباً ولا نسقط الفرد بصمت، بل نعود للسلوك القديم
                    if (!MemberTransferRequest::tableExists()) {
                        $inTransactionConflictMsg = 'الشخص برقم هوية ' . $memberIdentity . ' (البطاقة ' . ($memberIndex + 1) . ') مرتبط بمعيل آخر (رقم ملف ' . $memberLink['file_id_number'] . '). لا يمكن ضمّه الآن. يرجى التواصل مع إدارة المؤسسة.';
                        $inTransactionConflictField = "family_members.{$memberIndex}.person_id";
                        $inTransactionConflictReason = 'مرتبط بمعيل آخر برقم ' . $memberLink['file_id_number'] . '، وطابور النقل غير متاح.';
                        break;
                    }

                    $pendingTransfers[$memberIdentity] = [
                        'source_file_id_number' => (int) $memberLink['file_id_number'],
                        'member' => $member,
                    ];
                }
            }

            if ($inTransactionConflictMsg !== null) {
                DB::rollBack();
                return $this->rejectRegistration(
                    $request,
                    $inTransactionConflictMsg,
                    [PortalErrorMessages::field($inTransactionConflictField, $inTransactionConflictReason)],
                    422
                );
            }

            if ($guardianLink !== null && !$promotion) {
                return $this->queueGuardianPromotion($request, $fileIdNumber, $guardianLink);
            }

            if (!empty($pendingTransfers)) {
                Log::info('🕒 أفراد مرتبطون بمعيل آخر: الطلب أُقبل والنقل معلّق بانتظار موافقة الإدارة', [
                    'file_id_number' => $fileIdNumber,
                    'pending_count' => count($pendingTransfers),
                    'pending_identities' => array_keys($pendingTransfers),
                ]);
            }

            // ================================================
            // 🆕 عند العثور على معيل له ملف في قاعدة البيانات:
            // إعادة ربط كل السجلات التابعة للملف المطلوب برقم ملف
            // المعيل الموجود (الأفراد، المتوفون، الكفالات، البنك، البوابة)
            // ================================================
            if ($useExistingGuardian && $existingFileIdNumber !== null) {
                $requestedNorm = ltrim((string) $requestedFileIdNumber, '0');
                $existingNorm = ltrim((string) $existingFileIdNumber, '0');

                if ($requestedNorm !== $existingNorm) {
                    if ($publicSubmission && Data::where('file_id_number', $requestedFileIdNumber)
                        ->where('data_id_number', '!=', $guardianIdentity)->exists()) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'file_id_number' => 'رقم الملف مرتبط بشخص آخر. لم يتم حفظ الطلب أو نقل بيانات أي شخص؛ يرجى إعادة فتح التسجيل.',
                        ]);
                    }
                    $relinkCounts = app(GuardianFileService::class)->relinkFile(
                        (string) $requestedFileIdNumber,
                        (string) $existingFileIdNumber,
                        null,
                        (string) $guardianIdentity
                    );

                    Log::info('🔗 تم إعادة ربط سجلات الملف المطلوب بملف المعيل الموجود', [
                        'requested_file' => $requestedFileIdNumber,
                        'existing_file' => $existingFileIdNumber,
                        'guardian_identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                        'counts' => $relinkCounts,
                    ]);
                }
            }

            // 2. Store main Data record أو استخدام المعيل الموجود
            $data = null;

            // وجود أفراد معلّقين ⇒ الملف في «مراجعة» حتى تُحسم طلبات النقل من لوحة الإدارة
            $reviewStatusId = empty($pendingTransfers) ? null : $this->resolveReviewStatusId();

            if (!empty($pendingTransfers) && $reviewStatusId === null) {
                Log::warning('⚠️ لم تُعثر حالة مراجعة في جدول request_status — بقيت حالة الطلب كما هي مع وجود أفراد معلّقين', [
                    'file_id_number' => $fileIdNumber,
                    'pending_count' => count($pendingTransfers),
                ]);
            }

            if ($useExistingGuardian && $existingGuardianData) {
                $guardianData = $this->mapGuardianData($request, $fileIdNumber);
                // (2.6) لا نكتب null لحقل غاب من الطلب؛ المسح الصريح (حقل مُرسَل فارغاً) يبقى مسموحاً
                $guardianData = $this->filterPresentGuardianFields($request, $guardianData);
                $guardianData['data_request_status'] = $reviewStatusId ?? 2; // تحديث طلب موجود
                $existingGuardianData->update($guardianData);
                $data = $existingGuardianData;
                $fileIdNumber = $existingFileIdNumber;

                Log::info('✅ تم تحديث بيانات المعيل', [
                    'file_id_number' => $fileIdNumber,
                    'data_request_status' => $guardianData['data_request_status'],
                ]);
            } else {
                $guardianData = $this->mapGuardianData($request, $fileIdNumber);
                $guardianData['data_user_insert_data'] = "N_user";
                $guardianData['data_request_status'] = $reviewStatusId ?? 1;
                $data = Data::create($guardianData);

                // وضع علامة على الرقم كمستخدم في جدول reserved_codes
                markCodeAsUsed($fileIdNumber);
                Log::info('✅ تم إنشاء سجل معيل جديد: ' . $fileIdNumber);
            } // نهاية else (إنشاء سجل جديد)

            // ⚠️ حلقة المرفقات تعيد ربط $data بمصفوفة المرفق، لذا يُحفظ معرّف السجل هنا
            $registrationDataId = (int) $data->id;

            // إضافة بيانات الحساب البنكي إذا وُجدت أي قيمة بنكية مع التحقق من التكرار
            $bankAccounts = $request->input('bank_accounts', []);
            $bankValidationService = app(BankAccountValidationService::class);
            $duplicateBankErrors = [];

            Log::info('🟢 الحسابات البنكية المستلمة من الواجهة', [
                'count' => is_array($bankAccounts) ? count($bankAccounts) : 0,
            ]);
            if (is_array($bankAccounts) && count($bankAccounts) > 0) {
                // جلب كل الحسابات البنكية الموجودة مسبقاً دفعة واحدة (تحسين الأداء)
                $existingAccounts = GuardianBankAccount::where('guardian_registration', $fileIdNumber)->get();
                $existingAccountsCount = $existingAccounts->count();
                $existingAccountsByIdentity = $existingAccounts->keyBy('person_owner_identity_number');
                $accountsCreatedInRequest = 0;

                foreach ($bankAccounts as $index => $bankAccount) {
                    Log::info('🔵 معالجة حساب بنكي', [
                        'index' => $index,
                        'has_usd_iban' => !empty($bankAccount['iban_usd']),
                        'has_shekel_iban' => !empty($bankAccount['iban_shekel']),
                    ]);
                    // تأكد من استقبال وتخزين person_owner_identity_number
                    $reIdNumber = $bankAccount['person_owner_identity_number'] ?? null;
                    if (
                        (!empty($bankAccount['bank_name'])) ||
                        (!empty($bankAccount['iban_usd'])) ||
                        (!empty($bankAccount['iban_shekel'])) ||
                        (!empty($bankAccount['re_guardian_name'])) ||
                        (!empty($bankAccount['re_phone_number'])) ||
                        (!empty($reIdNumber))
                    ) {
                        // (2.6) الحساب الجاري تحديثه مستثنى من فحص التكرار
                        $existingBankAccount = null;
                        if (!empty($reIdNumber)) {
                            $existingBankAccount = $existingAccountsByIdentity->get($reIdNumber);
                        }

                        // (2.6) التكرار يُقارن بالـ IBAN ونوعه (دولار/شيكل) بدل هوية المالك
                        $incomingUsdIban = trim((string) ($bankAccount['iban_usd'] ?? ''));
                        $incomingShekelIban = trim((string) ($bankAccount['iban_shekel'] ?? ''));

                        $isDuplicate = false;
                        foreach ($existingAccounts as $existingAccount) {
                            if ($existingBankAccount && (int) $existingAccount->id === (int) $existingBankAccount->id) {
                                continue;
                            }

                            $sameUsdIban = $incomingUsdIban !== ''
                                && trim((string) $existingAccount->iban_usd) === $incomingUsdIban;
                            $sameShekelIban = $incomingShekelIban !== ''
                                && trim((string) $existingAccount->iban_shekel) === $incomingShekelIban;

                            if ($sameUsdIban || $sameShekelIban) {
                                $isDuplicate = true;
                                $duplicateBankErrors[] = [
                                    'index' => $index + 1,
                                    'message' => 'الحساب البنكي رقم ' . ($index + 1) . ' مكرر — رقم الحساب نفسه مسجّل مسبقاً في هذا الملف، ولم يُضف مرة أخرى.',
                                ];
                                Log::warning('⚠️ محاولة إضافة حساب بنكي مكرر في التسجيل العام', [
                                    'index' => $index,
                                    'existing_account' => $existingAccount->id,
                                    'iban_type' => $sameUsdIban ? 'usd' : 'shekel',
                                ]);
                                break;
                            }
                        }

                        if ($isDuplicate) {
                            continue; // تجاوز هذا الحساب المكرر
                        }

                        // (2.6) أول حساب في الملف فقط يأخذ check_account=1
                        //       مع احتساب ما أُضيف في هذا الطلب نفسه
                        $isFirstAccount = ($existingAccountsCount === 0 && $accountsCreatedInRequest === 0);

                        $bankData = [
                            'guardian_registration' => $fileIdNumber,
                            'bank_name' => $bankAccount['bank_name'] ?? null,
                            'iban_usd' => $bankAccount['iban_usd'] ?? null,
                            'iban_shekel' => $bankAccount['iban_shekel'] ?? null,
                            'person_owner_identity_number' => $reIdNumber,
                            're_id_number' => $reIdNumber,
                            're_guardian_name' => $bankAccount['re_guardian_name'] ?? null,
                            're_phone_number' => $bankAccount['re_phone_number'] ?? null,
                            'check_account' => $isFirstAccount ? 1 : 0,
                        ];

                        $createdBankAccount = null;

                        if ($existingBankAccount) {
                            // لا نُصفِّر حساباً أساسياً قائماً: نحفظ حالته إلا إذا أرسل العميل قيمة صريحة
                            $bankData['check_account'] = array_key_exists('check_account', $bankAccount)
                                ? (int) (!empty($bankAccount['check_account']) ? 1 : 0)
                                : (int) $existingBankAccount->check_account;

                            $existingBankAccount->update($bankData);
                            Log::info('✅ تم تحديث حساب بنكي موجود', [
                                'index' => $index,
                                'person_identity_masked' => $this->maskTail((string) $reIdNumber, 3),
                            ]);
                        } else {
                            $createdBankAccount = GuardianBankAccount::create($bankData);
                            $accountsCreatedInRequest++;
                            Log::info('🟢 تم إنشاء حساب بنكي جديد', [
                                'index' => $index,
                                'person_identity_masked' => $this->maskTail((string) $reIdNumber, 3),
                            ]);
                        }

                        // (2.6) خدمة التحقق البنكي تُفعَّل كتحذير فقط (لا تمنع الحفظ)
                        try {
                            $serviceCheck = $bankValidationService->checkDuplicateBankAccount(
                                $bankData,
                                $existingBankAccount?->id ?? ($createdBankAccount->id ?? null)
                            );

                            if (!empty($serviceCheck['is_duplicate'])) {
                                Log::warning('⚠️ خدمة التحقق البنكي أشارت إلى تكرار محتمل (لم يُمنع الحفظ)', [
                                    'index' => $index,
                                    'existing_account' => $serviceCheck['existing_account']['id'] ?? null,
                                ]);
                            }
                        } catch (\Throwable $bankCheckError) {
                            Log::warning('تعذر تشغيل خدمة التحقق البنكي: ' . $bankCheckError->getMessage());
                        }
                    } else {
                        Log::warning('⚠️ لم يتم تخزين حساب بنكي بسبب نقص البيانات', ['index' => $index]);
                    }
                }
            }


            // 3. Store deceased only إذا كان القسم أيتام ويوجد بيانات للأب أو الأم
            if ($request->input('data_section_id') == 1) {
                $fatherFilled = $request->filled('father_first_name') || $request->filled('father_last_name') || $request->filled('father_id');
                $motherFilled = $request->filled('deceased_mother_first_name') || $request->filled('deceased_mother_last_name') || $request->filled('deceased_mother_id');

                if ($fatherFilled || $motherFilled) {
                    // التحقق من صحة أرقام الهوية
                    $validationRules = [];
                    $validationMessages = [];

                    if ($request->filled('father_id')) {
                        $validationRules['father_id'] = 'required|digits:9';
                        $validationMessages['father_id.required'] = 'رقم هوية الأب مطلوب';
                        $validationMessages['father_id.digits'] = 'رقم هوية الأب يجب أن يكون 9 أرقام بالضبط';
                    }

                    if ($request->filled('deceased_mother_id')) {
                        $validationRules['deceased_mother_id'] = 'required|digits:9';
                        $validationMessages['deceased_mother_id.required'] = 'رقم هوية الأم مطلوب';
                        $validationMessages['deceased_mother_id.digits'] = 'رقم هوية الأم يجب أن يكون 9 أرقام بالضبط';
                    }

                    // تنفيذ التحقق إذا كان هناك قواعد
                    if (!empty($validationRules)) {
                        $request->validate($validationRules, $validationMessages);
                    }

                    // تحديث أو إنشاء بيانات الأب والأم المتوفين
                    $existingDeadRecord = DeadPepole::where('re_file_id', $fileIdNumber)->first();
                    $deceasedData = [
                        're_file_id' => $fileIdNumber,
                        // بيانات الأب
                        'father_first_name' => $request->input('father_first_name'),
                        'father_second_name' => $request->input('father_second_name'),
                        'father_third_name' => $request->input('father_third_name'),
                        'father_last_name' => $request->input('father_last_name'),
                        'father_id' => $request->input('father_id'),
                        'father_death_date' => $request->input('father_death_date'),
                        'father_death_reason' => $request->input('father_death_reason'),
                    ] + $this->deceasedMotherColumnValues($request);

                    if ($existingDeadRecord) {
                        $existingDeadRecord->update($deceasedData);
                        Log::info('✅ تم تحديث بيانات الأب والأم المتوفين', ['file_id' => $fileIdNumber]);
                    } else {
                        DeadPepole::create($deceasedData);
                        Log::info('✅ تم إنشاء سجل بيانات الأب والأم المتوفين', ['file_id' => $fileIdNumber]);
                    }
                }

                // 🆕 حفظ المتوفين الإضافيين (غير الأب والأم) - يتم تنفيذه دائماً للقسم 1 (أيتام)
                $additionalDeceased = $request->input('additional_deceased', []);

                Log::info('📋 المتوفون الإضافيون المستلمون من النموذج', [
                    'is_array' => is_array($additionalDeceased),
                    'count' => is_array($additionalDeceased) ? count($additionalDeceased) : 0,
                ]);

                if (is_array($additionalDeceased) && count($additionalDeceased) > 0) {
                    Log::info('🟢 بدء حفظ المتوفين الإضافيين:', ['count' => count($additionalDeceased)]);

                    foreach ($additionalDeceased as $index => $deceased) {
                        // الحصول على رقم الهوية (يمكن أن يكون id_number أو person_id)
                        $personId = $deceased['id_number'] ?? $deceased['person_id'] ?? null;

                        // تجاهل السجلات الفارغة
                        if (empty($deceased['first_name']) && empty($deceased['last_name']) && empty($personId)) {
                            Log::info('⏭️ تجاهل متوفي إضافي فارغ:', ['index' => $index]);
                            continue;
                        }

                        // التحقق من صحة رقم الهوية إذا تم إدخاله
                        if (!empty($personId) && !preg_match('/^\d{9}$/', $personId)) {
                            Log::warning('⚠️ رقم هوية متوفي إضافي غير صالح', [
                                'index' => $index,
                            ]);
                        }

                        // تحديث أو إنشاء متوفي إضافي
                        $existingAdditional = null;
                        if (!empty($personId)) {
                            $existingAdditional = \App\Models\AdditionalDeceased::where('re_file_id', $fileIdNumber)
                                ->where('person_id', $personId)
                                ->first();
                        }

                        $additionalData = [
                            're_file_id' => $fileIdNumber,
                            'person_id' => $personId,
                            'first_name' => $deceased['first_name'] ?? null,
                            'second_name' => $deceased['second_name'] ?? null,
                            'third_name' => $deceased['third_name'] ?? null,
                            'last_name' => $deceased['last_name'] ?? null,
                            'relationship' => $deceased['relationship'] ?? 'other',
                            'death_date' => $deceased['death_date'] ?? null,
                            'death_reason' => $deceased['death_reason'] ?? null,
                        ];

                        if ($existingAdditional) {
                            $existingAdditional->update($additionalData);
                            Log::info('✅ تم تحديث متوفي إضافي', ['index' => $index]);
                        } else {
                            \App\Models\AdditionalDeceased::create($additionalData);
                            Log::info('✅ تم إنشاء متوفي إضافي جديد', ['index' => $index]);
                        }
                    }
                }
            } // نهاية شرط if ($request->input('data_section_id') == 1)

            // ═══════════════════════════════════════════════════════════════
            // 3.5. معالجة بيانات الأم — ذكية (حية أو متوفية أو المعيل هي الأم)
            // ═══════════════════════════════════════════════════════════════
            $guardianRelationship = $request->input('data_relationship');
            $guardianRelationshipText = $request->input('data_relationship_text', '');
            $motherIsAlive = $request->input('mother_is_alive');
            // الهوية تتبع الحالة المعلنة: الحية من mother_id والمتوفاة من deceased_mother_id
            $motherIsDeclaredAlive = $this->motherDeclaredAlive($request);
            $motherId = $motherIsDeclaredAlive
                ? ($request->input('mother_id') ?: $request->input('deceased_mother_id'))
                : ($request->input('deceased_mother_id') ?: $request->input('mother_id'));
            $motherFilled = $request->filled('mother_first_name') || $request->filled('mother_last_name') || !empty($motherId)
                || $request->filled('deceased_mother_first_name') || $request->filled('deceased_mother_last_name')
                || $request->filled('deceased_mother_id');

            Log::info('🔍 فحص بيانات الأم', [
                'relationship' => $guardianRelationship,
                'mother_is_alive' => $motherIsAlive,
                'mother_filled' => $motherFilled,
                'file_id' => $fileIdNumber,
            ]);

            // تحديد ما إذا كان المعيل هو الأم
            $guardianIsMother = ($guardianRelationship == 1 || $guardianRelationshipText === 'أم' || $guardianRelationshipText === 'الأم');

            if ($guardianIsMother) {
                // ═══════════════════════════════════════════════════════════
                // الحالة 1: المعيل هو الأم — نسخ بيانات المعيل كبيانات للأم
                // ═══════════════════════════════════════════════════════════
                $this->saveLivingMotherToPortal($request, $fileIdNumber, null, true);
                Log::info('✅ تم نسخ بيانات المعيل (الأم) إلى portal_general_registration_field_values', [
                    'guardian_identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                    'file_id' => $fileIdNumber,
                ]);

            } elseif ($motherFilled) {
                // ═══════════════════════════════════════════════════════════
                // الحالة 2: المعيل ليس الأم — حفظ حسب الحالة (حية/متوفية)
                // ═══════════════════════════════════════════════════════════
                if ($motherIsDeclaredAlive) {
                    // الأم حية — حفظ البيانات في portal_general_registration_field_values
                    $this->saveLivingMotherToPortal($request, $fileIdNumber, $motherId, false);
                    Log::info('✅ تم حفظ بيانات الأم الحية في portal_general_registration_field_values', [
                        'mother_identity_masked' => $this->maskTail((string) $motherId, 3),
                        'file_id' => $fileIdNumber,
                    ]);
                } else {
                    // الأم متوفاة — حفظ البيانات في dead_people
                    $deadRecord = DeadPepole::where('re_file_id', $fileIdNumber)->first();

                    $motherData = [
                        'mother_first_name' => $request->input('deceased_mother_first_name'),
                        'mother_second_name' => $request->input('deceased_mother_second_name'),
                        'mother_third_name' => $request->input('deceased_mother_third_name'),
                        'mother_last_name' => $request->input('deceased_mother_last_name'),
                        'mother_id' => $motherId,
                        'mother_death_date' => $request->input('mother_death_date'),
                    ];

                    if ($request->filled('mother_death_reason')) {
                        $motherData['mother_death_reason'] = $request->input('mother_death_reason');
                    }

                    if ($deadRecord) {
                        $deadRecord->update($motherData);
                        Log::info('✅ تم تحديث بيانات الأم المتوفاة في dead_people', ['file_id' => $fileIdNumber]);
                    } else {
                        $motherData['re_file_id'] = $fileIdNumber;
                        DeadPepole::create($motherData);
                        Log::info('✅ تم إنشاء سجل بيانات الأم المتوفاة في dead_people', ['file_id' => $fileIdNumber]);
                    }

                    // حفظ بيانات الأم المتوفية في portal_general_registration_field_values
                    $this->saveDeceasedMotherToPortal($request, $fileIdNumber, $motherId);
                }
            }


            // 4. Store family members
            $familyMembers = $request->input('family_members');

            // 🔎 توثيق فقط (بدون أي تغيير بالمنطق أو بقواعد التحقق): حالة family_members كما وصلت
            Log::info('🔎 حالة family_members عند الحفظ', [
                'file_id_number' => $fileIdNumber,
                'family_members_state' => $familyMembers === null ? 'غير موجودة' : (!is_array($familyMembers) ? 'غير صالحة' : (count($familyMembers) === 0 ? 'فارغة' : 'موجودة')),
                'family_members_count' => is_array($familyMembers) ? count($familyMembers) : 0,
            ]);

            if (is_array($familyMembers) && count($familyMembers) > 0) {
                // حفظ أفراد الأسرة (تحديث أو إنشاء)
                foreach ($familyMembers as $member) {
                    $memberData = [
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
                        'person_academic_degree' => $member['person_academic_degree'] ?? null,
                        'person_type_of_guarantee' => $member['person_type_of_guarantee'] ?? null,
                        'person_note' => $member['person_note'] ?? null,
                    ];

                    // 🕒 الفرد مرتبط بمعيل آخر: لا يُكتب في re_people إطلاقاً
                    //    (سجل واحد لكل فرد ⇒ كتابته الآن تعني ملكيتين لملفين معاً).
                    //    تُحفظ لقطة بياناته في طلب النقل ويُستكمل عند موافقة الإدارة.
                    $memberIdentityKey = trim((string) ($member['person_id'] ?? ''));
                    if ($memberIdentityKey !== '' && isset($pendingTransfers[$memberIdentityKey])) {
                        $snapshot = $memberData;
                        unset($snapshot['registration_id']);
                        if (($pendingTransfers[$memberIdentityKey]['request_type'] ?? null) === MemberTransferRequest::TYPE_GUARDIAN_AS_MEMBER) {
                            $snapshot['request_type'] = MemberTransferRequest::TYPE_GUARDIAN_AS_MEMBER;
                            $snapshot['source_data_id'] = (int) ($pendingTransfers[$memberIdentityKey]['source_data_id'] ?? 0);
                        }

                        MemberTransferRequest::recordPending(
                            $registrationDataId,
                            (int) $fileIdNumber,
                            (int) $memberIdentityKey,
                            $pendingTransfers[$memberIdentityKey]['source_file_id_number'],
                            $snapshot
                        );

                        Log::info('🕒 فرد أُوقف نقله بانتظار موافقة الإدارة', [
                            'file_id_number' => $fileIdNumber,
                            'person_id' => $memberIdentityKey,
                            'source_file_id_number' => $pendingTransfers[$memberIdentityKey]['source_file_id_number'],
                        ]);
                        continue;
                    }

                    // البحث عن سجل موجود لنفس الشخص في نفس الملف
                    $existingMember = null;
                    if (!empty($member['person_id'])) {
                        $existingMember = RePeople::where('registration_id', $fileIdNumber)
                            ->where('person_id', $member['person_id'])
                            ->first();
                    }

                    if ($existingMember) {
                        $existingMember->update($memberData);
                    } else {
                        RePeople::create($memberData);
                    }
                }
            }

            // إلغاء طلبات النقل المعلّقة التي لم تعد ضمن قائمة الأفراد المُرسلة في هذا الطلب
            $this->cancelStalePendingTransfers($data, $fileIdNumber, $familyMembers);



            // معالجة المرفقات الجديدة كمصفوفة Laravel
            $attachmentsData = $request->input('attachments', []);
            $allFiles = $request->allFiles();
            Log::info('🟢 عدد المرفقات المستلمة من جميع البوابات', [
                'count' => is_array($attachmentsData) ? count($attachmentsData) : 0,
                'files_count' => count($allFiles),
            ]);
            // 🛡️ هل أُضيف عمود file_hash إلى جدول attachments؟ (حماية من ترتيب الـ migrations)
            $attachmentsHasFileHash = \Illuminate\Support\Facades\Schema::hasColumn('attachments', 'file_hash');
            $attachmentsHasRecordNumber = \Illuminate\Support\Facades\Schema::hasColumn('attachments', 'record_number');

            // 🛡️ منع التكرار داخل نفس الطلب: مفتاح فريد = شخص + نوع الوثيقة + بصمة المحتوى
            $seenAttachments = [];
            $pendingStores = [];
            // مصادر مؤقتة أصلية لا تُحذف إلا بعد نجاح الـ commit (وإلا ضاعت عند إعادة المحاولة/التراجع)
            $deferredTempCleanup = [];

            $this->progressUpdate(40, 'تم حفظ بيانات الاستمارة — جاري معالجة المرفقات...');
            $this->progressStartFiles(is_array($attachmentsData) ? count($attachmentsData) : 0);

            foreach ($attachmentsData as $index => $data) {
                $this->progressAttachmentStep('مرفق ' . (is_numeric($index) ? ((int) $index + 1) : $index));
                // استقبال الملف بشكل صحيح
                $file = $request->hasFile("attachments.$index.file") ? $request->file("attachments.$index.file") : null;
                $tempPath = $data['temp_path'] ?? null;

                // 🛡️ (2.2) temp_path يُستقبل من العميل: صيغة صارمة + احتواء فعلي داخل مجلد الرفع المؤقت
                $tempPath = is_string($tempPath) ? trim($tempPath) : null;
                $tempPathRejected = false;
                $tempPathRejection = null;
                if ($tempPath === '') {
                    $tempPath = null;
                } elseif ($tempPath !== null && ($tempPathRejection = $this->tempPathRejection($tempPath)) !== null) {
                    // السبب يُسجَّل بدقة؛ وإن وصل مع المرفق ملف حقيقي يُستخدم الملف ولا يُسقط المرفق
                    Log::warning('🚫 تجاهل temp_path غير صالح أو خارج مجلد الرفع المؤقت', [
                        'index' => $index,
                        'rejection' => $tempPathRejection,
                        'has_uploaded_file' => (bool) $file,
                    ]);
                    $tempPath = null;
                    $tempPathRejected = true;
                }

                if (!$file && !$tempPath) {
                    // الملف المؤقت المفقود غالباً نُقل/حُذف (طلب سابق أو تنظيف دوري) فيُطلب من المستخدم إعادة رفعه
                    $tempMissing = in_array($tempPathRejection, ['file_not_found', 'not_a_file'], true);
                    $this->recordSkippedAttachment(
                        $skippedAttachments,
                        $index,
                        $data,
                        $tempPathRejected ? 'invalid_temp_path' : 'missing_file',
                        $tempPathRejected
                            ? ($tempMissing
                                ? 'انتهت صلاحية الملف المؤقت أو نُقل بطلب سابق ولم يصل الملف مع الطلب، يرجى إعادة رفعه.'
                                : 'مسار الرفع المؤقت غير صالح، ولم يصل الملف مع الطلب.')
                            : 'لم يتم استقبال ملف المرفق.',
                        $tempPathRejection
                    );
                    continue;
                }
                Log::info('📸 استلام مرفق', [
                    'index' => $index,
                    'source' => $file ? 'upload' : 'temp_path',
                    'size' => $file ? $file->getSize() : null,
                ]);
                $personType = $data['person_identity_number'] ?? null;
                $fileType = $data['file_type'] ?? null;
                // 📎 رقم المرفق يُوحَّد دائماً مع رقم الملف النهائي لهذه المعاملة
                //    (الرقم القادم من الواجهة قد يكون قديماً إذا استُبدل الرقم
                //    عند إعادة التوليد أو عند اعتماد ملف معيل موجود)
                $fileIdNumberAttach = $fileIdNumber;
                if (isset($data['file_id_number']) && $data['file_id_number'] && $data['file_id_number'] !== $fileIdNumber) {
                    Log::info('📎 توحيد رقم ملف المرفق مع رقم الملف النهائي', [
                        'index' => $index,
                        'attachment_file_id' => $data['file_id_number'],
                        'final_file_id' => $fileIdNumber,
                    ]);
                }
                if (!$fileIdNumberAttach || $fileIdNumberAttach === 'undefined') {
                    $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'missing_file_id', 'رقم الملف غير صالح، تعذّر ربط المرفق بالملف.');
                    continue;
                }
                $storedFileName = $data['stored_file_name'] ?? ($file ? $file->getClientOriginalName() : null);
                if (!$storedFileName && $file) {
                    $storedFileName = $file->getClientOriginalName();
                }
                // (2.4) لم تعد الصورة الأصلية (غير المقصوصة) تُرفض: تُحفظ كنسخة أصلية
                if (!$storedFileName) {
                    $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'missing_file_name', 'اسم الملف مفقود.');
                    continue;
                }
                $realPersonId = null;
                // الواجهة تضع default_main/default_father/default_mother مؤقتاً لمن رفع وثائقه قبل إدخال الهوية؛
                // نعاملها كوسوم البوابات نفسها بدل إسقاط المرفق
                if ($publicSubmission) {
                    $groups = $this->publicDocumentGroups($request, $fileIdNumber);
                    $group = $groups[$personType] ?? collect($groups)->first(fn ($group) => (string) $group['identity'] === $personType);
                    $realPersonId = $group['identity'] ?? null;
                } elseif ($personType === 'main' || $personType === 'default_main') {
                    $realPersonId = $request->input('data_id_number');
                } elseif ($personType === 'deceased_father' || $personType === 'default_father') {
                    $realPersonId = $request->input('father_id');
                } elseif ($personType === 'deceased_mother' || $personType === 'default_mother') {
                    // (2.4) الأولوية لهوية الأم المتوفاة، ثم هوية الأم الحية كاحتياط
                    $realPersonId = $request->input('deceased_mother_id') ?: $request->input('mother_id');
                } elseif (strpos($personType, 'family_') === 0) {
                    $familyIndex = (int)str_replace('family_', '', $personType);
                    $familyMembers = $request->input('family_members', []);
                    if (isset($familyMembers[$familyIndex]['person_id'])) {
                        $realPersonId = $familyMembers[$familyIndex]['person_id'];
                    } else {
                        foreach ($familyMembers as $member) {
                            if (isset($member['person_id']) && $member['person_id'] == $personType) {
                                $realPersonId = $member['person_id'];
                                break;
                            }
                        }
                    }
                    // (2.4) فرد أسرة بلا رقم هوية: هوية الطلب إن وُجدت، وإلا مفتاح بديل ثابت
                    //        (9 + رقم الملف + رقم الفرد) بدل إسقاط المرفق بصمت
                    if (empty($realPersonId) || !preg_match('/^\d+$/', (string) $realPersonId)) {
                        $submittedIdentity = trim((string) ($data['person_identity_number'] ?? ''));
                        $realPersonId = preg_match('/^\d{9,10}$/', $submittedIdentity)
                            ? $submittedIdentity
                            : $this->buildFamilyFallbackIdentity((string) $fileIdNumberAttach, $familyIndex);
                        Log::info('🪪 ربط مرفق فرد أسرة بلا هوية بمفتاح بديل', [
                            'index' => $index,
                            'family_index' => $familyIndex,
                            'fallback_identity_masked' => $this->maskTail((string) $realPersonId, 3),
                        ]);
                    }
                } else {
                    $realPersonId = is_numeric($personType) ? $personType : null;
                }
                if (($file || $tempPath) && $realPersonId && $fileType && $fileIdNumberAttach && $storedFileName && preg_match('/^\d+$/', $realPersonId)) {
                    // ملاحظة: فحص الوجه يتم الآن Client-Side عبر face-api.js في الواجهة الأمامية

                    // 🛡️ (2.2) النوع الحقيقي للمحتوى عبر finfo بدل الثقة باسم الملف،
                    // والامتداد النهائي يُشتق من قائمة سماح ثابتة فقط.
                    $absolutePath = $file
                        ? $file->getRealPath()
                        : ($tempPath ? \Storage::disk('public')->path($tempPath) : null);

                    if (!$absolutePath || !is_file($absolutePath)) {
                        $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'unreadable_file', 'تعذّر الوصول إلى محتوى الملف.');
                        continue;
                    }

                    $detectedMime = $this->detectUploadMime($absolutePath);
                    $extension = $this->resolveAttachmentExtension($detectedMime, $absolutePath);
                    if ($extension === null) {
                        $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'unsupported_type', 'نوع محتوى الملف غير مدعوم.');
                        continue;
                    }

                    // صفحة التسجيل العامة: صور فقط حتى لو تلاعب أحدهم بامتداد أو نوع الملف
                    if ($imagesOnly && !in_array($extension, self::IMAGE_EXTENSIONS, true)) {
                        $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'unsupported_type', 'يُسمح بالصور فقط في نموذج التسجيل العام.');
                        continue;
                    }

                    $fileSize = (int) @filesize($absolutePath);

                    // 🔒 بصمة محتوى الملف (SHA-1) — تُحسب على المحتوى الأصلي لتوافق السجلات السابقة
                    $fileHash = null;
                    try {
                        $fileHash = @hash_file('sha1', $absolutePath) ?: null;
                    } catch (\Throwable $hashError) {
                        $fileHash = null;
                    }

                    // 🛡️ (1) منع التكرار داخل نفس الطلب — قد تصل الواجهة بنفس الملف أكثر من مرة
                    $dedupKey = $realPersonId . '|' . $fileType . '|' . ($fileHash ?? ($storedFileName . '|' . $fileSize));
                    if (isset($seenAttachments[$dedupKey])) {
                        $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'duplicate_in_request', 'المرفق مكرر داخل الطلب نفسه.');
                        continue;
                    }

                    // 🛡️ (2) منع التكرار مع ما هو مسجل مسبقاً في قاعدة البيانات (طلبات مكررة/متداخلة)
                    if ($attachmentsHasFileHash && $fileHash && Attachment::where('person_identity_number', $realPersonId)
                            ->where('file_type', $fileType)
                            ->where('file_hash', $fileHash)
                            ->exists()) {
                        $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'duplicate_in_db', 'المرفق مسجّل مسبقاً في النظام.');
                        continue;
                    }

                    $seenAttachments[$dedupKey] = true;

                    // 🖼️ كل صورة غير JPEG تُحوَّل إلى JPG قبل الحفظ (GD ثم ImageMagick احتياطاً)
                    $convertedTempPath = null;
                    if (in_array($extension, self::JPEG_CONVERSION_EXTENSIONS, true)) {
                        $convertedTempPath = $this->convertImageToJpeg($absolutePath);
                        if ($convertedTempPath === null) {
                            $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'conversion_failed', 'تعذّر تحويل الصورة إلى JPG.');
                            continue;
                        }

                        $absolutePath = $convertedTempPath;
                        $extension = 'jpg';
                        $fileSize = (int) @filesize($convertedTempPath);
                    }

                    $newFileName = app(\App\Services\AttachmentFilenameGenerator::class)->generate(
                        $fileType,
                        $fileIdNumberAttach,
                        $realPersonId,
                        $extension
                    );
                    $folder = 'uploads/' . $fileIdNumberAttach;
                    if ($folder === 'public' || $folder === 'public/') {
                        throw new \Exception('خطأ في مسار التخزين: يجب تحديد مجلد فرعي داخل uploads');
                    }

                    // (2.3) لا نكتب الملف النهائي داخل المعاملة: نرحّل مصدره وننقله بعد commit
                    $finalPath = $folder . '/' . $newFileName;
                    $stagedStore = null;

                    if ($convertedTempPath) {
                        $fileSize = (int) @filesize($convertedTempPath);
                        $stagedStore = [
                            'type' => 'absolute',
                            'source' => $convertedTempPath,
                            'final_path' => $finalPath,
                            'folder' => $folder,
                            'file_name' => $newFileName,
                        ];

                        // المصدر المؤقت الأصلي لا يُحذف هنا (قبل الـ commit): لو تراجعت المعاملة أو أُعيدت
                        // المحاولة (Deadlock أو إعادة إرسال المستخدم) لوجد الطلب التالي الملف مفقوداً (invalid_temp_path).
                        // يُحذف بعد نجاح الحفظ النهائي.
                        if ($tempPath) {
                            $deferredTempCleanup[] = $tempPath;
                        }
                    } elseif ($file) {
                        $fileSize = (int) $file->getSize();
                        $stagedStore = [
                            'type' => 'uploaded',
                            'file' => $file,
                            'final_path' => $finalPath,
                            'folder' => $folder,
                            'file_name' => $newFileName,
                        ];
                    } else {
                        if (!\Storage::disk('public')->exists($tempPath)) {
                            $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'temp_file_missing', 'الملف المؤقت لم يعد موجوداً.');
                            continue;
                        }

                        try {
                            $fileSize = (int) \Storage::disk('public')->size($tempPath);
                        } catch (\Throwable $sizeError) {
                            $fileSize = 0;
                        }

                        $stagedStore = [
                            'type' => 'temp_path',
                            'source' => $tempPath,
                            'final_path' => $finalPath,
                            'folder' => $folder,
                            'file_name' => $newFileName,
                        ];
                    }

                    $attachmentPayload = [
                        'person_identity_number' => $realPersonId,
                        'stored_file_name' => $newFileName,
                        'file_path' => 'storage/' . $finalPath,
                        'file_type' => $fileType,
                        'file_size' => $fileSize,
                    ];
                    if ($attachmentsHasFileHash) {
                        $attachmentPayload['file_hash'] = $fileHash;
                    }
                    if ($attachmentsHasRecordNumber) {
                        $attachmentPayload['record_number'] = $fileIdNumber;
                    }

                    try {
                        $attachment = Attachment::create($attachmentPayload);
                    } catch (\Illuminate\Database\QueryException $queryException) {
                        // فهرس الفريدة uniq_person_type_hash رفض سجلاً مكرراً (سباق بين طلبين) — لا نُفشل التسجيل كاملاً
                        if ((string) $queryException->getCode() === '23000') {
                            $this->recordSkippedAttachment($skippedAttachments, $index, $data, 'duplicate_in_db', 'المرفق مسجّل مسبقاً في النظام.');
                            continue;
                        }
                        throw $queryException;
                    }

                    $stagedStore['attachment_id'] = $attachment->id;
                    $stagedStore['index'] = $index;
                    $stagedStore['data'] = $data;
                    $pendingStores[] = $stagedStore;

                    $coveredAttachments[(string) $realPersonId][strtolower(trim((string) $fileType))] = true;
                    Log::info('🟢 تم تسجيل مرفق بانتظار النقل بعد commit', [
                        'index' => $index,
                        'file_type' => $fileType,
                        'new_file_name' => $newFileName,
                        'file_hash' => $fileHash,
                        'file_size' => $fileSize,
                    ]);
                } else {
                    $this->recordSkippedAttachment(
                        $skippedAttachments,
                        $index,
                        $data,
                        'incomplete_attachment_data',
                        'بيانات المرفق غير مكتملة (نوع الوثيقة أو ربط الشخص).'
                    );
                }
            }

            if (!empty($skippedAttachments)) {
                // التكرار قرار تصميمي لا فقد: البصمة طابقت مرفقًا محفوظًا، والوثيقة موجودة.
                // يفصل عن الفعل الحقيقي (قرص/ملف غير مقروء/تحويل فاشل) حتى لا يُستدعى
                // موظف الجمعية لإرجاع المكفول لرفع ملفات هم عنده أصلًا.
                $reasonCounts = array_count_values(array_column($skippedAttachments, 'reason'));
                $dedupeKeys = ['duplicate_in_request' => 1, 'duplicate_in_db' => 1];
                $dedupeCounts = array_intersect_key($reasonCounts, $dedupeKeys);
                $lossCounts = array_diff_key($reasonCounts, $dedupeKeys);

                if ($dedupeCounts !== []) {
                    Log::notice('⚠️ مرفقات مكرّرة لم تُضف', [
                        'file_id_number' => $fileIdNumber,
                        'skipped_count' => array_sum($dedupeCounts),
                        'reasons' => $dedupeCounts,
                    ]);
                }
                if ($lossCounts !== []) {
                    Log::warning('⚠️ مرفقات لم تُحفظ في الطلب', [
                        'file_id_number' => $fileIdNumber,
                        'skipped_count' => array_sum($lossCounts),
                        'reasons' => $lossCounts,
                    ]);
                }
            }


            // 🛡️ (2.4) فحص الوثائق الإلزامية: تحذير + تسجيل افتراضياً،
            //      والحجب فقط عند تفعيل config('portal.strict_attachments') بقرار من مالك المشروع
            $missingRequiredAttachments = $this->collectMissingRequiredAttachments($request, $fileIdNumber, $coveredAttachments);
            if (!empty($missingRequiredAttachments)) {
                foreach ($missingRequiredAttachments as $missingAttachment) {
                    $skippedAttachments[] = $missingAttachment;
                }

                Log::warning('⚠️ وثائق إلزامية غير مرفوعة في الطلب', [
                    'file_id_number' => $fileIdNumber,
                    'missing_count' => count($missingRequiredAttachments),
                ]);

                if ($publicSubmission || config('portal.strict_attachments', false)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'attachments' => array_column($missingRequiredAttachments, 'message'),
                    ]);
                }
            }
            if ($publicSubmission) {
                $attachmentErrors = [];
                foreach ($skippedAttachments as $skipped) {
                    if (!in_array($skipped['reason'], ['duplicate_in_request', 'duplicate_in_db'], true)) {
                        $attachmentErrors['attachments.' . ($skipped['index'] ?? 0) . '.file'][] = $skipped['message'];
                    }
                }
                if ($attachmentErrors !== []) {
                    throw \Illuminate\Validation\ValidationException::withMessages($attachmentErrors);
                }
                $attachmentsSaved = $this->preparePublicAttachmentStores($pendingStores, $preparedFiles);
            }

            // إضافة مستخدم جديد عند التسجيل العام
            // توليد كلمة مرور عشوائية من 8 أحرف
            $randomPassword = substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 8);

            // (2.5) firstOrCreate يمنع فشل الاستمارة عند سباق إنشاء نفس المستخدم
            $user = \App\Models\User::firstOrCreate(
                ['email' => $request->input('data_id_number')],
                [
                    'name' => $request->input('data_first_name'),
                    'phone' => $request->input('data_phone_number') ?? $request->input('data_id_number'), // قيمة افتراضية = رقم الهوية
                    'password' => bcrypt($randomPassword),
                    'role' => 'user',
                ]
            );
            $userCreated = $user->wasRecentlyCreated;
            Log::info($userCreated ? 'ℹ️ تم إنشاء حساب مستخدم جديد' : 'ℹ️ المستخدم مسجل مسبقاً، تخطي إنشاء حساب جديد', [
                'file_id_number' => $fileIdNumber,
            ]);

            if ($promotion) {
                $snapshot = $promotion->member_snapshot;
                $snapshot['source_member'] = $promotionMember->getAttributes();
                $promotionMember->delete();
                $promotion->update([
                    'data_id' => $registrationDataId,
                    'file_id_number' => (int) $fileIdNumber,
                    'member_snapshot' => $snapshot,
                    'status' => MemberTransferRequest::STATUS_APPROVED,
                    'reason' => null,
                    'reviewed_by' => $reviewerId,
                    'reviewed_at' => now(),
                ]);
            }

            DB::commit();
            $preparedFiles = [];
            if ($publicSubmission) {
                app(\App\Services\DocumentEnhancementService::class)->enqueue(array_column($pendingStores, 'attachment_id'));
            }
            $this->progressUpdate(92, 'جاري نقل الملفات إلى مكانها النهائي...');

            // (3.3) انتهى استخدام الرقم المحجوز لهذه الجلسة
            if ($request->hasSession()) {
                $request->session()->forget(['reserved_code', 'reserved_code_at']);
            }

            // (2.3) اكتملت كتابة السجلات — ننقل ملفات المرفقات إلى مكانها النهائي الآن فقط
            if ($publicSubmission) {
                $this->cleanupPendingAttachmentTemps($pendingStores);
                foreach ($pendingStores as $pending) {
                    if ($pending['type'] === 'temp_path') {
                        $deferredTempCleanup[] = $pending['source'];
                    }
                }
            } else {
                $attachmentsSaved = $this->finalizePendingAttachmentStores($pendingStores, $skippedAttachments);
            }
            $pendingStores = [];

            // اكتمل الحفظ: نحذف الآن المصادر المؤقتة الأصلية التي حُوِّلت إلى JPG
            foreach (array_unique($deferredTempCleanup) as $deferredTemp) {
                $this->deleteTempUploadIfEmpty($deferredTemp);
            }
            $deferredTempCleanup = [];
            $this->progressUpdate(97, 'جاري إنهاء الطلب...');

            // 📋 ملخص التسجيل — للتأكد من دخول جميع الأقسام (قراءة فقط بعد الحفظ)
            try {
                $summaryFamilyMembers = RePeople::where('registration_id', $fileIdNumber)->count();
                $summaryBankAccounts = GuardianBankAccount::where('guardian_registration', $fileIdNumber)->count();
                $summaryHasDeadPeople = DeadPepole::where('re_file_id', $fileIdNumber)->exists();
                $summaryPendingTransfers = MemberTransferRequest::tableExists()
                    ? MemberTransferRequest::pending()->where('data_id', $registrationDataId)->count()
                    : 0;

                $emptySections = [];
                if ($summaryFamilyMembers === 0) {
                    $emptySections[] = 'family_members';
                }
                if ($summaryBankAccounts === 0) {
                    $emptySections[] = 'bank_accounts';
                }
                if (!$summaryHasDeadPeople) {
                    $emptySections[] = 'dead_people';
                }
                if ($attachmentsSaved === 0) {
                    $emptySections[] = 'attachments';
                }

                Log::info('📋 ملخص التسجيل العام', [
                    'file_id_number' => $fileIdNumber,
                    'mode' => $useExistingGuardian ? 'update' : 'create',
                    'guardian_identity_masked' => $this->maskTail((string) $guardianIdentity, 3),
                    'family_members_total' => $summaryFamilyMembers,
                    'bank_accounts_total' => $summaryBankAccounts,
                    'has_dead_people' => $summaryHasDeadPeople,
                    'attachments_saved_this_request' => $attachmentsSaved,
                    'pending_transfers_count' => $summaryPendingTransfers,
                    'user_created' => $userCreated,
                    'empty_sections' => $emptySections,
                ]);
            } catch (\Throwable $summaryError) {
                Log::warning('تعذر تسجيل ملخص التسجيل العام: ' . $summaryError->getMessage());
            }

            $pendingTransfersCount = MemberTransferRequest::tableExists()
                ? MemberTransferRequest::pending()->where('data_id', $registrationDataId)->count()
                : 0;
            $thankYouParameters = collect($pendingTransfers)->contains(
                fn (array $pending) => ($pending['request_type'] ?? null) === MemberTransferRequest::TYPE_GUARDIAN_AS_MEMBER
            ) ? ['guardian_as_member' => 'pending'] : [];

            if ($request->ajax() || $request->wantsJson()) {
                // (2.4) المرفقات غير المحفوظة تُعاد للواجهة كتحذيرات بدل إسقاطها بصمت
                return response()->json([
                    'success' => true,
                    'redirect' => route('user.thank.you.page', $thankYouParameters),
                    'warnings' => $skippedAttachments,
                    'skipped_attachments' => $skippedAttachments,
                    'bank_warnings' => $duplicateBankErrors,
                    'pending_transfers_count' => $pendingTransfersCount,
                ]);
            }

            $thankYouRedirect = redirect()->route('user.thank.you.page', $thankYouParameters);
            if (!empty($skippedAttachments)) {
                $thankYouRedirect->with('attachment_warnings', $skippedAttachments);
            }
            if (!empty($duplicateBankErrors)) {
                $thankYouRedirect->with('bank_warnings', $duplicateBankErrors);
            }
            return $thankYouRedirect;

            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->cleanupPreparedAttachmentFiles($preparedFiles);
                $preparedFiles = [];
                $this->cleanupPendingAttachmentTemps($pendingStores);
                $pendingStores = [];
                DB::rollBack();

                $errorFields = PortalErrorMessages::fieldsFromErrors($e->errors());
                $summary = count($errorFields) > 0
                    ? 'لم يتم حفظ الطلب: يرجى تصحيح الحقول التالية (' . count($errorFields) . ') ثم إعادة الإرسال.'
                    : 'لم يتم حفظ الطلب: البيانات المُدخلة غير مكتملة أو غير صحيحة. يرجى مراجعتها ثم إعادة الإرسال.';

                return $this->rejectRegistration($request, $summary, $errorFields, 422, $e->getMessage());
            } catch (\Throwable $e) {
                $this->cleanupPreparedAttachmentFiles($preparedFiles);
                $preparedFiles = [];
                $this->cleanupPendingAttachmentTemps($pendingStores);
                $pendingStores = [];
                DB::rollBack();

                // (2.5) أخطاء التكرار (SQLSTATE 23000 / MySQL 1062) تُعاد كطلب مكرر مفهوم بلا كشف SQL
                if ($e instanceof \Illuminate\Database\QueryException) {
                    $sqlState = (string) $e->getCode();
                    $driverCode = (int) ($e->errorInfo[1] ?? 0);

                    if ($sqlState === '23000' || $driverCode === 1062) {
                        return $this->rejectRegistration(
                            $request,
                            'لم يتم حفظ الطلب: إحدى البيانات مسجّلة مسبقاً في النظام (تكرار). يرجى مراجعة البيانات والمحاولة مرة أخرى، أو التواصل مع الإدارة.',
                            PortalErrorMessages::fieldsFromDuplicate($e->getMessage()),
                            409,
                            'sql_state=' . $sqlState . '; driver_code=' . $driverCode . '; ' . $e->getMessage()
                        );
                    }
                }

                // إعادة المحاولة في حالة Deadlock
                $isDeadlock = str_contains($e->getMessage(), 'Deadlock') ||
                              str_contains($e->getMessage(), 'deadlock') ||
                              str_contains($e->getMessage(), 'Lock wait timeout');

                if ($isDeadlock && $retryCount < $maxRetries) {
                    $retryCount++;
                    Log::warning("🔄 Deadlock detected, retrying transaction (attempt {$retryCount}/{$maxRetries})");
                    sleep(1); // انتظار ثانية قبل إعادة المحاولة
                    continue;
                }

                return $this->failUnexpected(
                    $request,
                    $e,
                    'تعذّر حفظ الطلب بسبب عطل مؤقت. يرجى المحاولة مرة أخرى، وإن تكرر العطل تواصل مع الإدارة وأخبرهم برمز المتابعة.'
                );
            }
        } // end while
        } finally {
            // (3.1) تحرير القفل دائماً — وإن فشل يتحرر تلقائياً بعد انتهاء مدته
            if ($storeLock !== null) {
                try {
                    $storeLock->release();
                } catch (\Throwable $releaseError) {
                    Log::warning('تعذر تحرير قفل الحفظ: ' . $releaseError->getMessage());
                }
            }
        }
    }
    // إضافة دالة الرفع المجزأ
    public function uploadChunk(Request $request)
    {
        try {
            $chunk = $request->file('chunk');
            $fileName = (string) $request->input('file_name');
            $fileId = (string) $request->input('file_id_number');
            $chunkIndex = $request->input('chunk_index');
            $totalChunks = $request->input('total_chunks');

            if (!$chunk || $fileName === '' || $fileId === '') {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::MISSING_CHUNK_DATA], 400);
            }

            // رقم الملف: 6 أرقام (أو الصيغة الاحتياطية TEMP التي تولّدها الواجهة)
            if (!preg_match('/^(?:\d{6}|TEMP-[A-Z0-9]{6})$/', $fileId)) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::BAD_FILE_NUMBER], 422);
            }

            // الصور فقط (تُحوَّل إلى JPG عند الحفظ) — لا PDF ولا فيديو ولا مستندات
            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'tif', 'tiff', 'ico', 'heic', 'heif', 'jfif'], true)) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::FILES_ONLY_IMAGES], 422);
            }

            if (!is_numeric($chunkIndex) || !is_numeric($totalChunks)) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::BAD_CHUNK_PLAN], 422);
            }

            $chunkIndex = (int) $chunkIndex;
            $totalChunks = (int) $totalChunks;

            if ($totalChunks < 1 || $totalChunks > 200) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::BAD_CHUNK_PLAN], 422);
            }

            if ($chunkIndex < 0 || $chunkIndex >= $totalChunks) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::BAD_CHUNK_PLAN], 422);
            }

            // حجم الجزء 1MB في الواجهة، ونسمح بهامش حتى 2MB
            if ($chunk->getSize() > 2 * 1024 * 1024) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::CHUNK_TOO_LARGE], 422);
            }

            // تنظيف اسم الملف لتجنب أي مشاكل أمنية
            $safeFileName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $fileName);
            if ($safeFileName === '' || $safeFileName === '.' || $safeFileName === '..') {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::BAD_FILE_NAME], 422);
            }

            // معرّف الرفعة يجعل الاسم المؤقت فريداً لكل عنصر، لأن الواجهة تُطلق
            // رفعات متعددة في نفس الميلي ثانية فيسبق بعضها بعضاً على نفس المسار.
            $safeFileName = $this->buildUniqueTempFileName($safeFileName, $request->input('upload_uid'));

            $tempDir = storage_path('app/public/temp_uploads/' . $fileId);
            // الأجزاء تُرفع بالتوازي: جزءان قد يمرّان من is_dir() معاً قبل اكتمال mkdir().
            // بلا كبت للتحذير يحوّله معالج Laravel إلى ErrorException فيسقط الطلب 500.
            if (!is_dir($tempDir) && !@mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::TEMP_DIR_FAILED], 500);
            }

            $finalPath = $tempDir . '/' . $safeFileName;
            $partPath = $finalPath . '.part' . $chunkIndex;

            // الجزء الأخير بعد استجابة مفقودة: الملف مجمّع مسبقاً بالفعل
            if ($chunkIndex === $totalChunks - 1 && empty(glob($finalPath . '.part*')) && is_file($finalPath)) {
                return response()->json([
                    'success' => true,
                    'complete' => true,
                    'path' => 'temp_uploads/' . $fileId . '/' . $safeFileName
                ]);
            }

            if ($chunkIndex === 0) {
                // بداية رفع جديد: احذف بقايا نفس الاسم
                foreach ((array) glob($finalPath . '.part*') as $stalePart) {
                    @unlink($stalePart);
                }
                @unlink($finalPath);
            }

            // اكتب كل جزء في ملف مستقل لتجنّب تداخل الأجزاء المتزامنة
            $chunkContents = file_get_contents($chunk->getRealPath());
            if ($chunkContents === false || file_put_contents($partPath, $chunkContents) === false) {
                @unlink($partPath);
                return response()->json(['success' => false, 'error' => PortalUploadMessages::WRITE_PART_FAILED], 500);
            }

            // إذا لم يكن هذا الجزء الأخير
            if ($chunkIndex !== $totalChunks - 1) {
                return response()->json(['success' => true, 'complete' => false]);
            }

            // الجزء الأخير: تأكد من اكتمال جميع الأجزاء ثم اجمعها بالترتيب
            $parts = [];
            for ($i = 0; $i < $totalChunks; $i++) {
                $candidate = $finalPath . '.part' . $i;
                if (!is_file($candidate)) {
                    return response()->json(['success' => false, 'error' => PortalUploadMessages::MISSING_PARTS], 409);
                }
                $parts[] = $candidate;
            }

            $out = fopen($finalPath, 'wb');
            if ($out === false) {
                return response()->json(['success' => false, 'error' => PortalUploadMessages::ASSEMBLE_FAILED], 500);
            }

            try {
                foreach ($parts as $part) {
                    $in = fopen($part, 'rb');
                    if ($in === false) {
                        throw new \RuntimeException(PortalUploadMessages::READ_PART_FAILED);
                    }
                    stream_copy_to_stream($in, $out);
                    fclose($in);
                }
            } finally {
                fclose($out);
            }

            foreach ($parts as $part) {
                @unlink($part);
            }

            return response()->json([
                'success' => true,
                'complete' => true,
                'path' => 'temp_uploads/' . $fileId . '/' . $safeFileName
            ]);
        } catch (\Exception $e) {
            Log::error('خطأ في الرفع المجزأ: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => PortalUploadMessages::REG_FINAL_FAILED], 500);
        }
    }

    // فحص وجود رقم الهوية في الجداول المختلفة
    public function check(Request $request)
    {
        $id = $request->input('id_number');
        $exists = false;

        // تحقق في جدول البيانات الأساسية
        if (Data::where('data_id_number', $id)->exists()) $exists = true;

        // تحقق في جدول الأفراد المتوفين (الأب أو الأم)
        if (
            DeadPepole::where('father_id', $id)->orWhere('mother_id', $id)->exists()
        ) $exists = true;

        // تحقق في جدول أفراد الأسرة
        if (RePeople::where('person_id', $id)->exists()) $exists = true;

        return response()->json(['exists' => $exists]);
    }

    /** امتدادات الصور فقط — تُستخدم لفرض «صور فقط» على صفحة التسجيل العامة. */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'heic', 'tif', 'ico'];

    /** كل صورة غير JPEG تُحوَّل إلى JPG قبل الحفظ. */
    private const JPEG_CONVERSION_EXTENSIONS = ['png', 'webp', 'gif', 'bmp', 'avif', 'heic', 'tif', 'ico'];

    /** الحد الأقصى لحجم المرفق بعد التحويل (5 ميغابايت). */
    private const MAX_ATTACHMENT_BYTES = 5242880;

    /**
     * يحوّل أي صورة مدعومة إلى JPEG على خلفية بيضاء ويُعيد مساراً مؤقتاً، أو null عند الفشل.
     */
    private function convertImageToJpeg(string $sourcePath): ?string
    {
        $base = @tempnam(sys_get_temp_dir(), 'attachment_');
        if ($base === false) {
            return null;
        }
        $destination = $base . '.jpg';
        @unlink($base);

        // الصور الضخمة تُترك لـ ImageMagick (يستخدم ذاكرة مؤقتة على القرص) تفادياً لاستنزاف ذاكرة PHP
        $probe = @getimagesize($sourcePath);
        $pixels = is_array($probe) ? ((int) $probe[0] * (int) $probe[1]) : 0;

        if (($pixels === 0 || $pixels <= 24000000) && function_exists('imagecreatefromstring')) {
            $contents = @file_get_contents($sourcePath);
            $image = $contents !== false ? @imagecreatefromstring($contents) : false;
            unset($contents);

            if ($image !== false) {
                $width = imagesx($image);
                $height = imagesy($image);
                $longest = max($width, $height);

                // حد أقصى 4096px للضلع الأطول: يحافظ على وضوح الوثائق ويضبط الحجم
                if ($longest > 4096) {
                    $ratio = 4096 / $longest;
                    $resized = imagescale(
                        $image,
                        max(1, (int) round($width * $ratio)),
                        max(1, (int) round($height * $ratio)),
                        IMG_BICUBIC
                    );
                    if ($resized !== false) {
                        imagedestroy($image);
                        $image = $resized;
                        $width = imagesx($image);
                        $height = imagesy($image);
                    }
                }

                $canvas = $width > 0 && $height > 0 ? imagecreatetruecolor($width, $height) : false;

                if ($canvas !== false) {
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
                    imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

                    // جودة تنازلية حتى يبقى الحجم ضمن الحد المسموح
                    foreach ([85, 70, 55] as $quality) {
                        if (@imagejpeg($canvas, $destination, $quality)
                            && is_file($destination)
                            && filesize($destination) > 0
                            && filesize($destination) <= self::MAX_ATTACHMENT_BYTES) {
                            imagedestroy($canvas);
                            imagedestroy($image);
                            return $destination;
                        }
                    }

                    imagedestroy($canvas);
                }

                imagedestroy($image);
            }
        }

        // محرك احتياطي: ImageMagick يقرأ HEIC/TIFF/ICO عند توفّر delegates
        if ($this->convertImageWithImageMagick($sourcePath, $destination)) {
            return $destination;
        }

        @unlink($destination);
        return null;
    }

    private function convertImageWithImageMagick(string $sourcePath, string $destination): bool
    {
        if (!function_exists('exec')) {
            return false;
        }

        static $available = null;
        if ($available === null) {
            $output = [];
            $exitCode = 1;
            @exec('magick -version 2>&1', $output, $exitCode);
            $available = $exitCode === 0;
        }

        if (!$available) {
            return false;
        }

        $command = 'magick ' . escapeshellarg($sourcePath)
            . ' -auto-orient -resize "4096x4096>" -background white -alpha remove -alpha off -quality 85 '
            . escapeshellarg($destination) . ' 2>&1';

        $output = [];
        $exitCode = 1;
        @exec($command, $output, $exitCode);

        return $exitCode === 0
            && is_file($destination)
            && filesize($destination) > 0
            && filesize($destination) <= self::MAX_ATTACHMENT_BYTES;
    }

    private function preparePublicAttachmentStores(array $pendingStores, array &$preparedFiles): int
    {
        $disk = \Storage::disk('public');
        foreach ($pendingStores as $pending) {
            $source = $pending['type'] === 'uploaded'
                ? $pending['file']->getRealPath()
                : ($pending['type'] === 'temp_path' ? $disk->path($pending['source']) : $pending['source']);
            $preparedFiles[] = $pending['final_path'];
            $handle = @fopen($source, 'rb');
            $stored = false;
            try {
                $stored = $handle !== false && $disk->put($pending['final_path'], $handle)
                    && $disk->size($pending['final_path']) === filesize($source);
            } catch (\Throwable $exception) {
                Log::warning('تعذر حفظ صورة التسجيل قبل اعتماد المعاملة', ['error' => PortalErrorMessages::maskTechnical($exception->getMessage())]);
            } finally {
                if (is_resource($handle)) {
                    fclose($handle);
                }
            }
            if (!$stored) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'attachments.' . $pending['index'] . '.file' => 'تعذر حفظ صورة المرفق. لم يتم حفظ الطلب؛ يرجى إعادة المحاولة، ولن تحتاج إلى إعادة تعبئة البيانات.',
                ]);
            }
        }
        return count($pendingStores);
    }

    private function cleanupPreparedAttachmentFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                \Storage::disk('public')->delete($path);
            } catch (\Throwable $exception) {
                Log::warning('تعذر تنظيف صورة طلب لم يُحفظ', ['error' => PortalErrorMessages::maskTechnical($exception->getMessage())]);
            }
        }
    }

    private function finalizePendingAttachmentStores(array $pendingStores, array &$skippedAttachments): int
    {
        $disk = \Storage::disk('public');
        $storedCount = 0;

        foreach ($pendingStores as $pending) {
            $stored = false;
            $failureReason = null;

            try {
                if ($pending['type'] === 'uploaded') {
                    $stored = $pending['file']->storeAs($pending['folder'], $pending['file_name'], 'public') !== false;
                } elseif ($pending['type'] === 'temp_path') {
                    $stored = $disk->exists($pending['source'])
                        && $disk->move($pending['source'], $pending['final_path']);
                } else {
                    $handle = @fopen($pending['source'], 'rb');
                    if ($handle !== false) {
                        $stored = $disk->put($pending['final_path'], $handle) !== false;
                        fclose($handle);
                    }
                }
            } catch (\Throwable $storeError) {
                $failureReason = $storeError->getMessage();
                $stored = false;
            }

            if ($pending['type'] === 'absolute') {
                @unlink($pending['source']);
            }

            if (!$stored) {
                // الملف لم يُحفظ فعلياً: إزالة السجل الذي أُنشئ في هذه العملية وعدم إبقاء ملف جزئي
                try {
                    Attachment::whereKey($pending['attachment_id'])->delete();
                } catch (\Throwable $cleanupError) {
                    // لا شيء إضافي: السجل سيظهر لاحقاً كمرفق بلا ملف ويُعالج يدوياً
                }

                try {
                    $disk->delete($pending['final_path']);
                } catch (\Throwable $cleanupError) {
                    // تجاهل
                }

                $this->recordSkippedAttachment(
                    $skippedAttachments,
                    $pending['index'] ?? null,
                    $pending['data'] ?? [],
                    'storage_failed',
                    'تعذّر نقل الملف إلى مكانه النهائي بعد حفظ السجل.'
                );

                Log::error('تعذر نقل ملف مرفق بعد commit', [
                    'attachment_id' => $pending['attachment_id'],
                    'error' => $failureReason,
                ]);
                continue;
            }

            if ($pending['type'] === 'temp_path') {
                $tempDir = dirname($pending['source']);
                if ($tempDir !== 'temp_uploads' && $tempDir !== '.') {
                    try {
                        if ($disk->exists($tempDir) && empty($disk->allFiles($tempDir))) {
                            $disk->deleteDirectory($tempDir);
                        }
                    } catch (\Throwable $cleanupError) {
                        // التنظيف غير حرج
                    }
                }
            }

            $storedCount++;
        }

        return $storedCount;
    }

    /**
     * (2.3) حذف الملفات المؤقتة الناتجة عن التحويل عند فشل/إعادة الطلب.
     */
    private function cleanupPendingAttachmentTemps(array $pendingStores): void
    {
        foreach ($pendingStores as $pending) {
            if (($pending['type'] ?? null) === 'absolute' && !empty($pending['source'])) {
                @unlink($pending['source']);
            }
        }
    }

    /**
     * (2.4) تسجيل مرفق لم يُحفظ مع سبب مفهوم، وإعادته للواجهة ضمن warnings.
     */
    private function recordSkippedAttachment(array &$skipped, $index, $data, string $reason, string $message, ?string $detail = null): void
    {
        $fileType = is_array($data) ? ($data['file_type'] ?? null) : null;
        $personIdentity = is_array($data) ? ($data['person_identity_number'] ?? null) : null;

        $skipped[] = [
            'index' => $index,
            'file_type' => $fileType,
            'person_identity_number' => $personIdentity,
            'reason' => $reason,
            'message' => $message,
        ];

        Log::warning('⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', [
            'index' => $index,
            'file_type' => $fileType,
            'person_identity_masked' => $this->maskTail((string) $personIdentity, 3),
            'reason' => $reason,
            'detail' => $detail,
        ]);
    }

    /**
     * (2.4) مفتاح بديل ثابت لفرد أسرة بلا رقم هوية: 9 + رقم الملف (6) + رقم الفرد (2).
     */
    private function buildFamilyFallbackIdentity(string $fileIdNumber, int $familyIndex): string
    {
        return '9'
            . str_pad($fileIdNumber, 6, '0', STR_PAD_LEFT)
            . str_pad((string) max(0, min($familyIndex, 99)), 2, '0', STR_PAD_LEFT);
    }

    private function publicDocumentGroups(Request $request, string $fileIdNumber): array
    {
        $groups = [
            'main' => ['identity' => $request->input('data_id_number'), 'label' => 'الوصي (المعيل)', 'context' => 'basic'],
        ];
        foreach ($request->input('family_members', []) as $index => $member) {
            $groups['family_' . $index] = [
                'identity' => $member['person_id'] ?? null ?: $this->buildFamilyFallbackIdentity($fileIdNumber, (int) $index),
                'label' => 'فرد الأسرة رقم ' . ((int) $index + 1), 'context' => 'family',
            ];
        }
        if ((string) $request->input('data_section_id') === '1') {
            $groups['deceased_father'] = ['identity' => $request->input('father_id'), 'label' => 'الأب المتوفى', 'context' => 'deceased'];
            if ($request->filled('deceased_mother_id') && !$this->motherDeclaredAlive($request)) {
                $groups['deceased_mother'] = ['identity' => $request->input('deceased_mother_id'), 'label' => 'الأم المتوفاة', 'context' => 'deceased'];
            }
            foreach ($request->input('additional_deceased', []) ?? [] as $index => $person) {
                $groups['additional_deceased_' . $index] = [
                    'identity' => $person['id_number'], 'label' => 'المتوفى الإضافي رقم ' . ((int) $index + 1), 'context' => 'deceased',
                ];
            }
        }
        return $groups;
    }

    private function publicDocumentTypes()
    {
        try {
            return \App\Models\DocumentType::query()->get([
                'pref', 'description', 'basic_enabled', 'basic_required',
                'family_enabled', 'family_required', 'deceased_enabled', 'deceased_required',
            ]);
        } catch (\Throwable $exception) {
            Log::warning('تعذر التحقق من قائمة الوثائق الإلزامية', ['error' => PortalErrorMessages::maskTechnical($exception->getMessage())]);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'attachments' => 'تعذر التحقق من قائمة الوثائق الإلزامية الآن. لم يتم حفظ الطلب؛ يرجى المحاولة لاحقاً أو التواصل مع الإدارة.',
            ]);
        }
    }

    private function validatePublicAttachmentSources(Request $request, string $fileIdNumber): void
    {
        $groups = $this->publicDocumentGroups($request, $fileIdNumber);
        $types = $this->publicDocumentTypes();
        $covered = [];
        $errors = [];
        foreach ($request->input('attachments', []) ?? [] as $index => $attachment) {
            $person = $attachment['person_identity_number'];
            $group = $groups[$person] ?? collect($groups)->first(fn ($group) => (string) $group['identity'] === $person);
            $type = $types->first(fn ($type) => (string) $type->pref === $attachment['file_type']);
            $field = 'attachments.' . $index . '.file';
            $label = 'المرفق رقم ' . ((int) $index + 1);
            if (!$group || !$type || !(int) $type->{$group['context'] . '_enabled'} || $type->description === 'Unknown') {
                $errors[$field] = $label . ': نوع الوثيقة أو الشخص المرتبط بها غير صالح. أعد اختيار المرفق من بطاقة الشخص الصحيح.';
                continue;
            }
            $file = $request->file('attachments.' . $index . '.file');
            $temp = $attachment['temp_path'] ?? '';
            $path = $file && $file->isValid() ? $file->getRealPath() : null;
            if (!$path && $temp !== '' && $this->isAllowedTempPath($temp)) {
                $allowedDirectories = array_filter([
                    $request->input('original_file_id_number'), $request->input('file_id_number'), $fileIdNumber,
                ]);
                if (in_array(basename(dirname($temp)), $allowedDirectories, true)) {
                    $path = storage_path('app/public/' . $temp);
                }
            }
            if (!$path || !is_file($path) || !is_readable($path)) {
                $errors[$field] = $label . ': لم يصل الملف أو انتهت صلاحية رفعه. يرجى إعادة إرفاق الصورة.';
                continue;
            }
            $size = filesize($path);
            $extension = $this->resolveAttachmentExtension($this->detectUploadMime($path), $path);
            if (!$size || $size > self::MAX_ATTACHMENT_BYTES || !in_array($extension, self::IMAGE_EXTENSIONS, true)) {
                $errors[$field] = $label . ': يجب إرفاق صورة صالحة لا تتجاوز خمسة ميغابايت.';
                continue;
            }
            if ($extension === 'jpg' && @getimagesize($path) === false) {
                $errors[$field] = $label . ': الصورة تالفة أو لم يكتمل رفعها، يرجى إعادة إرفاقها.';
                continue;
            }
            $covered[(string) $group['identity']][strtolower(trim($attachment['file_type']))] = true;
        }
        foreach ($this->missingPublicDocuments($request, $fileIdNumber, $covered) as $missing) {
            $errors['attachments'][] = $missing['message'];
        }
        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }

    private function missingPublicDocuments(Request $request, string $fileIdNumber, array $covered): array
    {
        $types = $this->publicDocumentTypes();
        $groups = $this->publicDocumentGroups($request, $fileIdNumber);
        $disk = \Storage::disk('public');
        $existing = Attachment::whereIn('person_identity_number', array_column($groups, 'identity'))->get();
        foreach ($existing as $attachment) {
            $path = preg_replace('#^/?storage/#', '', (string) $attachment->file_path);
            if (str_starts_with($path, 'uploads/') && !str_contains($path, '..') && $disk->exists($path) && $disk->size($path) > 0) {
                $covered[(string) $attachment->person_identity_number][strtolower(trim($attachment->file_type))] = true;
            }
        }
        $missing = [];
        foreach ($groups as $group) {
            foreach ($types as $type) {
                $context = $group['context'];
                if (!(int) $type->{$context . '_enabled'} || !(int) $type->{$context . '_required'} || $type->description === 'Unknown') {
                    continue;
                }
                $pref = strtolower(trim((string) $type->pref));
                if (!empty($covered[(string) $group['identity']][$pref])) {
                    continue;
                }
                $missing[] = [
                    'index' => null, 'file_type' => $type->pref, 'person_identity_number' => $group['identity'],
                    'reason' => 'missing_required_document',
                    'message' => $group['label'] . ': الوثيقة الإلزامية «' . ($type->description ?: 'الوثيقة المطلوبة') . '» غير مرفقة أو لم يكتمل حفظها.',
                ];
            }
        }
        return $missing;
    }

    private function collectMissingRequiredAttachments(Request $request, string $fileIdNumber, array $coveredAttachments): array
    {
        if ($request->route()?->getName() === 'store.generalRegistration') {
            return $this->missingPublicDocuments($request, $fileIdNumber, $coveredAttachments);
        }
        try {
            $documentTypes = \App\Models\DocumentType::query()
                ->get(['pref', 'description', 'basic_required', 'deceased_required', 'family_required']);
        } catch (\Throwable $exception) {
            Log::warning('تعذر جلب أنواع الوثائق لفحص المرفقات الإلزامية: ' . $exception->getMessage());
            return [];
        }

        $groups = [];

        $mainIdentity = trim((string) $request->input('data_id_number', ''));
        if ($mainIdentity !== '') {
            $groups[$mainIdentity] = ['label' => 'البيانات الأساسية', 'flag' => 'basic_required'];
        }

        $fatherIdentity = trim((string) $request->input('father_id', ''));
        if ($fatherIdentity !== '') {
            $groups[$fatherIdentity] = ['label' => 'الأب المتوفى', 'flag' => 'deceased_required'];
        }

        $motherIdentity = trim((string) ($request->input('deceased_mother_id') ?: $request->input('mother_id', '')));
        if ($motherIdentity !== '') {
            $groups[$motherIdentity] = ['label' => 'الأم المتوفاة', 'flag' => 'deceased_required'];
        }

        foreach ((array) $request->input('family_members', []) as $index => $member) {
            if (!is_array($member)) {
                continue;
            }

            $identity = trim((string) ($member['person_id'] ?? ''));
            if ($identity === '') {
                $identity = $this->buildFamilyFallbackIdentity($fileIdNumber, (int) $index);
            }

            $groups[$identity] = ['label' => 'فرد أسرة', 'flag' => 'family_required'];
        }

        $identities = array_keys($groups);
        if (empty($identities)) {
            return [];
        }

        $existingCoverage = [];
        Attachment::whereIn('person_identity_number', $identities)
            ->get(['person_identity_number', 'file_type'])
            ->each(function ($attachment) use (&$existingCoverage) {
                $existingCoverage[(string) $attachment->person_identity_number][strtolower(trim((string) $attachment->file_type))] = true;
            });

        $missing = [];
        foreach ($groups as $identity => $group) {
            $requiredFlag = $group['flag'];

            foreach ($documentTypes as $documentType) {
                if (!(int) $documentType->{$requiredFlag}) {
                    continue;
                }

                $pref = strtolower(trim((string) $documentType->pref));
                if ($pref === '') {
                    continue;
                }

                $isCovered = !empty($coveredAttachments[(string) $identity][$pref])
                    || !empty($existingCoverage[(string) $identity][$pref]);

                if ($isCovered) {
                    continue;
                }

                // الوصف العربي للوثيقة بدل رمزها التقني (pref)
                $documentLabel = trim((string) ($documentType->description ?? ''));

                $missing[] = [
                    'index' => null,
                    'file_type' => (string) $documentType->pref,
                    'person_identity_number' => (string) $identity,
                    'reason' => 'missing_required_document',
                    'message' => 'وثيقة إلزامية غير مرفوعة: ' . ($documentLabel !== '' ? $documentLabel : 'إحدى الوثائق المطلوبة') . ' — ' . $group['label'] . '.',
                ];
            }
        }

        return $missing;
    }

    /**
     * إخفاء جزء من القيمة وإبقاء آخر عدد من الخانات (هاتف/هوية/IBAN).
     */
    private function maskTail($value, int $keep): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $length = mb_strlen($value);

        if ($length <= $keep) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - $keep) . mb_substr($value, $length - $keep);
    }

    /**
     * تقليل بيانات الحساب البنكي قبل إرجاعه في الاستجابات العامة.
     */
    private function maskBankAccountForPublic(array $account): array
    {
        $account['iban_usd'] = $this->maskTail($account['iban_usd'] ?? '', 4);
        $account['iban_shekel'] = $this->maskTail($account['iban_shekel'] ?? '', 4);
        $account['person_owner_identity_number'] = $this->maskTail($account['person_owner_identity_number'] ?? '', 3);
        $account['re_phone_number'] = $this->maskTail($account['re_phone_number'] ?? '', 3);

        return $account;
    }

    /**
     * البحث الشامل في جميع الجداول - محسّن بـ NormalizedSearchService
     */
    public function searchAllTables(Request $request)
    {
        $startTime = microtime(true);

        try {
            $searchTerm = $request->input('search_term');

            if (empty($searchTerm)) {
                return response()->json([
                    'success' => false,
                    'message' => 'الرجاء إدخال كلمة البحث'
                ]);
            }

            $results = [
                'found' => false,
                'has_account' => false,
                'data' => [],
                'message' => '',
                'search_time' => 0
            ];

            // تحديد نوع البحث: رقم هوية (8-10 أرقام) أو اسم
            $isIdNumber = is_numeric($searchTerm) && strlen($searchTerm) >= 8 && strlen($searchTerm) <= 10;

            if ($isIdNumber) {
                // البحث برقم الهوية (9 أرقام) في الجداول: re_people, data, dead_people, persons (civil registry)

                // 1. البحث في جدول re_people
                $rePeopleResult = $this->searchInRePeopleOptimized($searchTerm);
                if ($rePeopleResult) {
                    $results['found'] = true;
                    $results['has_account'] = true;
                    $results['source'] = 're_people';
                    $results['data'] = $rePeopleResult;
                    $results['message'] = 'تم العثور على سجل موجود مسبقاً.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // 2. البحث في جدول data
                $dataResult = $this->searchInDataTableOptimized($searchTerm);
                if ($dataResult) {
                    $results['found'] = true;
                    $results['has_account'] = true;
                    $results['source'] = 'data';
                    $results['data'] = $dataResult;
                    $results['message'] = 'تم العثور على سجل موجود مسبقاً. يرجى تسجيل الدخول.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // 3. البحث في جدول dead_people
                $deadPeopleResult = $this->searchInDeadPeopleOptimized($searchTerm);
                if ($deadPeopleResult) {
                    $results['found'] = true;
                    $results['has_account'] = false;
                    $results['source'] = 'dead_people';
                    $results['data'] = $deadPeopleResult;
                    $results['message'] = 'تم العثور على سجل في قائمة المتوفين.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // 4. البحث في جدول persons في civilregistry
                $normalizedSearchService = app(\App\Services\NormalizedSearchService::class);
                $civilRegistryResults = $normalizedSearchService->searchCivilRegistry($searchTerm, 1);
            } else {
                // البحث بالاسم في الجداول: dead_people, data, re_people فقط

                // 1. البحث في جدول dead_people
                $deadPeopleResult = $this->searchInDeadPeopleOptimized($searchTerm);
                if ($deadPeopleResult) {
                    $results['found'] = true;
                    $results['has_account'] = false;
                    $results['source'] = 'dead_people';
                    $results['data'] = $deadPeopleResult;
                    $results['message'] = 'تم العثور على سجل في قائمة المتوفين.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // 2. البحث في جدول data
                $dataResult = $this->searchInDataTableOptimized($searchTerm);
                if ($dataResult) {
                    $results['found'] = true;
                    $results['has_account'] = true;
                    $results['source'] = 'data';
                    $results['data'] = $dataResult;
                    $results['message'] = 'تم العثور على سجل موجود مسبقاً. يرجى تسجيل الدخول.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // 3. البحث في جدول re_people
                $rePeopleResult = $this->searchInRePeopleOptimized($searchTerm);
                if ($rePeopleResult) {
                    $results['found'] = true;
                    $results['has_account'] = true;
                    $results['source'] = 're_people';
                    $results['data'] = $rePeopleResult;
                    $results['message'] = 'تم العثور على سجل موجود مسبقاً.';
                    $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                    return response()->json($results);
                }

                // لا نبحث في السجل المدني للأسماء
                $civilRegistryResults = null;
            }

            // معالجة نتائج السجل المدني (فقط لرقم الهوية)

            if ($civilRegistryResults && $civilRegistryResults->isNotEmpty()) {
                $personsResult = $civilRegistryResults->first();

                $results['found'] = true;
                $results['has_account'] = false;
                $results['source'] = 'civil_registry';

                // تحويل تاريخ الميلاد بشكل صحيح بالميلادي
                $birthDate = null;
                $birthDateDisplay = null;
                if ($personsResult->CI_BIRTH_DT) {
                    try {
                        $carbonDate = null;
                        if ($personsResult->CI_BIRTH_DT instanceof \Carbon\Carbon) {
                            $carbonDate = $personsResult->CI_BIRTH_DT;
                        } elseif (is_string($personsResult->CI_BIRTH_DT)) {
                            $carbonDate = \Carbon\Carbon::parse($personsResult->CI_BIRTH_DT);
                        }

                        if ($carbonDate) {
                            $birthDate = $carbonDate->format('Y-m-d');
                            $birthDateDisplay = $carbonDate->format('Y/m/d');
                        }
                    } catch (\Exception $e) {
                        Log::warning('خطأ في تحويل تاريخ الميلاد: ' . $e->getMessage());
                    }
                }

                // جلب اسم المدينة
                $cityName = null;
                if (isset($personsResult->CITY) && $personsResult->CITY) {
                    $city = \App\Models\City::find($personsResult->CITY);
                    $cityName = $city ? $city->city : null;
                }

                // جلب الحالة الاجتماعية
                $maritalStatusName = null;
                if (isset($personsResult->CI_PERSONAL_CD) && $personsResult->CI_PERSONAL_CD) {
                    $maritalStatus = \App\Models\CI_PERSONAL_CD::find($personsResult->CI_PERSONAL_CD);
                    $maritalStatusName = $maritalStatus ? $maritalStatus->CI_PERSONAL_CD : null;
                }

                $results['data'] = [
                    'id_number' => $personsResult->id_number ?? $personsResult->CI_ID_NUM,
                    'first_name' => $personsResult->CI_FIRST_ARB ?? null,
                    'father_name' => $personsResult->CI_FATHER_ARB ?? null,
                    'grand_father_name' => $personsResult->CI_GRAND_FATHER_ARB ?? null,
                    'family_name' => $personsResult->CI_FAMILY_ARB ?? null,
                    'mother_name' => $personsResult->MOTHER_NAME1 ?? null,
                    'birth_date' => $birthDate,
                    'birth_date_display' => $birthDateDisplay,
                    'birth_date_raw' => $personsResult->CI_BIRTH_DT ?? null,
                    'gender' => $personsResult->CI_SEX_CD ?? null,
                    'marital_status' => $personsResult->CI_PERSONAL_CD ?? null,
                    'marital_status_name' => $maritalStatusName,
                    'city' => $personsResult->CITY ?? null,
                    'city_name' => $cityName,
                    'street' => $personsResult->STREET ?? null,
                    'house_no' => $personsResult->HOUSE_NO ?? null,
                    'full_name' => trim(
                        ($personsResult->CI_FIRST_ARB ?? '') . ' ' .
                        ($personsResult->CI_FATHER_ARB ?? '') . ' ' .
                        ($personsResult->CI_GRAND_FATHER_ARB ?? '') . ' ' .
                        ($personsResult->CI_FAMILY_ARB ?? '')
                    ),
                    'type' => 'موجود في السجل المدني'
                ];
                $results['message'] = 'لا يوجد بيانات لهذه الأسرة. يمكنك المتابعة لإنشاء حساب جديد.';
                $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
                return response()->json($results);
            }

            // إذا لم يتم العثور على نتائج
            $results['message'] = 'لم يتم العثور على أي بيانات مطابقة. يرجى التأكد من رقم الهوية والمحاولة مرة أخرى.';
            $results['search_time'] = round((microtime(true) - $startTime) * 1000, 2) . ' ms';
            return response()->json($results);

        } catch (\Exception $e) {
            Log::error('خطأ في البحث: ' . PortalErrorMessages::maskTechnical($e->getMessage()));
            return response()->json([
                'success' => false,
                'message' => 'تعذّر إكمال البحث حالياً. يرجى المحاولة مرة أخرى.',
                'search_time' => round((microtime(true) - $startTime) * 1000, 2) . ' ms'
            ], 500);
        }
    }

    /**
     * البحث المحسّن في جدول data
     */
    private function searchInDataTableOptimized($searchTerm)
    {
        // إذا كان رقماً، ابحث في أرقام الهوية والملفات
        if (is_numeric($searchTerm)) {
            $result = \App\Models\Data::where('data_id_number', $searchTerm)
                ->orWhere('file_id_number', $searchTerm)
                ->first();

            if ($result) {
                return [
                    'id_number' => $result->data_id_number,
                    'full_name' => trim(
                        ($result->data_first_name ?? '') . ' ' .
                        ($result->data_father_name ?? '') . ' ' .
                        ($result->data_grand_father_name ?? '') . ' ' .
                        ($result->data_family_name ?? '')
                    ),
                    'phone' => $this->maskTail($result->data_phone_number, 3),
                    'type' => 'معيل أسرة'
                ];
            }
        }

        // البحث بالاسم باستخدام NormalizedSearchService
        $normalizedSearchService = app(\App\Services\NormalizedSearchService::class);
        $results = $normalizedSearchService->searchDataTable($searchTerm, 1);

        if ($results && $results->isNotEmpty()) {
            $result = $results->first();
            return [
                'id_number' => $result->data_id_number,
                'full_name' => trim(
                    ($result->data_first_name ?? '') . ' ' .
                    ($result->data_father_name ?? '') . ' ' .
                    ($result->data_grand_father_name ?? '') . ' ' .
                    ($result->data_family_name ?? '')
                ),
                'phone' => $this->maskTail($result->data_phone_number ?? null, 3),
                'type' => 'معيل أسرة'
            ];
        }

        return null;
    }

    /**
     * البحث المحسّن في جدول re_people
     */
    private function searchInRePeopleOptimized($searchTerm)
    {
        // البحث برقم الهوية أولاً (أسرع)
        if (is_numeric($searchTerm) && strlen($searchTerm) >= 9) {
            $result = \App\Models\RePeople::where('person_id', $searchTerm)->first();

            if ($result) {
                return [
                    'id_number' => $result->person_id,
                    'full_name' => trim(
                        ($result->first_name ?? '') . ' ' .
                        ($result->second_name ?? '') . ' ' .
                        ($result->third_name ?? '') . ' ' .
                        ($result->last_name ?? '')
                    ),
                    'type' => $result->person_type_id == 1 ? 'يتيم' : 'شخص مسجل'
                ];
            }
        }

        // البحث بالاسم
        $normalizedTerm = normalizeArabicText($searchTerm);
        $result = \App\Models\RePeople::where(function($query) use ($normalizedTerm) {
            $query->where('first_name', 'LIKE', $normalizedTerm . '%')
                  ->orWhere('last_name', 'LIKE', $normalizedTerm . '%');
        })->first();

        if ($result) {
            return [
                'id_number' => $result->person_id,
                'full_name' => trim(
                    ($result->first_name ?? '') . ' ' .
                    ($result->second_name ?? '') . ' ' .
                    ($result->third_name ?? '') . ' ' .
                    ($result->last_name ?? '')
                ),
                'type' => $result->person_type_id == 1 ? 'يتيم' : 'شخص مسجل'
            ];
        }

        return null;
    }

    /**
     * البحث المحسّن في جدول dead_people
     */
    private function searchInDeadPeopleOptimized($searchTerm)
    {
        // البحث برقم الهوية (الأب أو الأم)
        if (is_numeric($searchTerm) && strlen($searchTerm) >= 9) {
            $result = \App\Models\DeadPepole::where('father_id', $searchTerm)
                ->orWhere('mother_id', $searchTerm)
                ->first();

            if ($result) {
                $fullName = '';
                if ($result->father_id == $searchTerm) {
                    $fullName = trim(
                        ($result->father_first_name ?? '') . ' ' .
                        ($result->father_second_name ?? '') . ' ' .
                        ($result->father_third_name ?? '') . ' ' .
                        ($result->father_last_name ?? '')
                    );
                } else {
                    $fullName = trim(
                        ($result->mother_first_name ?? '') . ' ' .
                        ($result->mother_second_name ?? '') . ' ' .
                        ($result->mother_third_name ?? '') . ' ' .
                        ($result->mother_last_name ?? '')
                    );
                }

                return [
                    'id_number' => $searchTerm,
                    'full_name' => $fullName,
                    'type' => 'متوفى'
                ];
            }
        }

        // البحث بالاسم
        $normalizedTerm = normalizeArabicText($searchTerm);
        $result = \App\Models\DeadPepole::where(function($query) use ($normalizedTerm) {
            $query->where('father_first_name', 'LIKE', '%' . $normalizedTerm . '%')
                  ->orWhere('father_last_name', 'LIKE', '%' . $normalizedTerm . '%')
                  ->orWhere('mother_first_name', 'LIKE', '%' . $normalizedTerm . '%')
                  ->orWhere('mother_last_name', 'LIKE', '%' . $normalizedTerm . '%');
        })->first();

        if ($result) {
            $fullName = '';
            if (!empty($result->father_first_name)) {
                $fullName = trim(
                    ($result->father_first_name ?? '') . ' ' .
                    ($result->father_second_name ?? '') . ' ' .
                    ($result->father_third_name ?? '') . ' ' .
                    ($result->father_last_name ?? '')
                );
            } else {
                $fullName = trim(
                    ($result->mother_first_name ?? '') . ' ' .
                    ($result->mother_second_name ?? '') . ' ' .
                    ($result->mother_third_name ?? '') . ' ' .
                    ($result->mother_last_name ?? '')
                );
            }

            return [
                'id_number' => $result->father_id ?? $result->mother_id,
                'full_name' => $fullName,
                'type' => 'متوفى'
            ];
        }

        return null;
    }

    /**
     * ملف الحقول تلقائياً من السجل المدني
     */
    public function fillFromCivilRegistry(Request $request)
    {
        try {
            $idNumber = $request->input('id_number');

            if (empty($idNumber)) {
                return response()->json([
                    'success' => false,
                    'message' => 'الرجاء إدخال رقم الهوية'
                ]);
            }

            // البحث في السجل المدني باستخدام NormalizedSearchService (أسرع)
            $normalizedSearchService = app(\App\Services\NormalizedSearchService::class);
            $results = $normalizedSearchService->searchCivilRegistry($idNumber, 1);

            if ($results->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'لم يلا يوجد بيانات لهذه الأسرة'
                ]);
            }

            $person = $results->first();

            // تحويل تاريخ الميلاد بشكل صحيح بالميلادي
            $birthDate = null;
            if ($person->CI_BIRTH_DT) {
                try {
                    $carbonDate = null;
                    if ($person->CI_BIRTH_DT instanceof \Carbon\Carbon) {
                        $carbonDate = $person->CI_BIRTH_DT;
                    } elseif (is_string($person->CI_BIRTH_DT)) {
                        $carbonDate = \Carbon\Carbon::parse($person->CI_BIRTH_DT);
                    }

                    if ($carbonDate) {
                        $birthDate = $carbonDate->format('Y-m-d');
                    }
                } catch (\Exception $e) {
                    Log::warning('خطأ في تحويل تاريخ الميلاد: ' . $e->getMessage());
                }
            }

            // جلب اسم المدينة
            $cityName = null;
            if ($person->CITY) {
                $city = \App\Models\City::find($person->CITY);
                $cityName = $city ? $city->city : null;
            }

            // إرجاع البيانات
            return response()->json([
                'success' => true,
                'data' => [
                    'data_id_number' => $person->id_number ?? $person->CI_ID_NUM,
                    'data_first_name' => $person->CI_FIRST_ARB,
                    'data_father_name' => $person->CI_FATHER_ARB,
                    'data_grand_father_name' => $person->CI_GRAND_FATHER_ARB,
                    'data_family_name' => $person->CI_FAMILY_ARB,
                    'data_birth_date' => $birthDate,
                    'data_gender' => $person->CI_SEX_CD,
                    'data_marital_status' => $person->CI_PERSONAL_CD,
                    'data_city' => $person->CITY,
                    'data_city_name' => $cityName,
                    'data_current_address' => $person->STREET ?? null,
                    'mother_name' => $person->MOTHER_NAME1 ?? null,
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في جلب البيانات من السجل المدني: ' . PortalErrorMessages::maskTechnical($e->getMessage()));
            return response()->json([
                'success' => false,
                'message' => 'تعذّر جلب البيانات من السجل المدني حالياً. يرجى إدخال البيانات يدوياً أو المحاولة لاحقاً.'
            ], 500);
        }
    }

    /**
     * 🆕 التحقق من وجود المعيل وجلب بياناته من الجداول المختلفة
     * هذه الدالة تُستخدم عبر API لجلب بيانات المعيل الموجود مسبقاً
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkExistingGuardian(Request $request)
    {
        try {
            $identityNumber = $request->input('identity_number');

            if (empty($identityNumber) || strlen($identityNumber) != 9) {
                return response()->json([
                    'success' => false,
                    'exists' => false,
                    'message' => 'رقم الهوية يجب أن يكون 9 أرقام'
                ]);
            }

            $result = [
                'exists' => false,
                'source' => null,
                'file_id_number' => null,
                'guardian_data' => null,
                'bank_accounts' => [],
                'message' => ''
            ];

            // 1️⃣ البحث في جدول data (المعيلين) - أحدث سجل عند تكرار الهوية
            $dataRecord = app(GuardianFileService::class)->findLatestDataByIdentity($identityNumber);

            if ($dataRecord) {
                $result['exists'] = true;
                $result['source'] = 'data';
                $result['file_id_number'] = $dataRecord->file_id_number;
                $result['guardian_data'] = [
                    'file_id_number' => $dataRecord->file_id_number,
                    'identity_number' => $dataRecord->data_id_number,
                    'first_name' => $dataRecord->data_first_name,
                    'father_name' => $dataRecord->data_father_name,
                    'grand_father_name' => $dataRecord->data_grand_father_name,
                    'family_name' => $dataRecord->data_family_name,
                    'full_name' => trim(
                        ($dataRecord->data_first_name ?? '') . ' ' .
                        ($dataRecord->data_father_name ?? '') . ' ' .
                        ($dataRecord->data_grand_father_name ?? '') . ' ' .
                        ($dataRecord->data_family_name ?? '')
                    ),
                    'phone_number' => $this->maskTail($dataRecord->data_phone_number, 3),
                    'alt_phone_number' => $this->maskTail($dataRecord->data_alt_phone_number, 3),
                    'birth_date' => $dataRecord->data_birth_date,
                    'gender' => $dataRecord->data_gender,
                    'marital_status' => $dataRecord->data_marital_status,
                    'province' => $dataRecord->data_province,
                    'city' => $dataRecord->data_city,
                    'current_address' => $dataRecord->data_current_address,
                    'section_id' => $dataRecord->data_section_id,
                ];

                // جلب الحسابات البنكية
                $bankAccounts = GuardianBankAccount::whereIn(
                    'guardian_registration',
                    app(GuardianFileService::class)->fileCandidates((string) $dataRecord->file_id_number)
                )->get();
                $result['bank_accounts'] = $bankAccounts->map(function($account) {
                    return $this->maskBankAccountForPublic([
                        'id' => $account->id,
                        'bank_name' => $account->bank_name,
                        'iban_usd' => $account->iban_usd,
                        'iban_shekel' => $account->iban_shekel,
                        'person_owner_identity_number' => $account->person_owner_identity_number,
                        're_guardian_name' => $account->re_guardian_name,
                        're_phone_number' => $account->re_phone_number,
                        'check_account' => $account->check_account,
                    ]);
                })->toArray();

                $result['message'] = ''; // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة

                Log::info('✅ تم العثور على معيل موجود في جدول data', [
                    'identity' => $this->maskTail($identityNumber, 3),
                    'file_id_number' => $dataRecord->file_id_number,
                    'bank_accounts_count' => count($result['bank_accounts'])
                ]);

                return response()->json($result);
            }

            // 2️⃣ البحث في جدول dead_people (الأب أو الأم المتوفي)
            $deadRecord = DeadPepole::where('father_id', $identityNumber)
                ->orWhere('mother_id', $identityNumber)
                ->first();

            if ($deadRecord) {
                $isFather = ($deadRecord->father_id == $identityNumber);
                $result['exists'] = true;
                $result['source'] = $isFather ? 'dead_people_father' : 'dead_people_mother';
                $result['file_id_number'] = $deadRecord->re_file_id;

                $result['guardian_data'] = [
                    'file_id_number' => $deadRecord->re_file_id,
                    'identity_number' => $identityNumber,
                    'first_name' => $isFather ? $deadRecord->father_first_name : $deadRecord->mother_first_name,
                    'father_name' => $isFather ? $deadRecord->father_second_name : $deadRecord->mother_second_name,
                    'grand_father_name' => $isFather ? $deadRecord->father_third_name : $deadRecord->mother_third_name,
                    'family_name' => $isFather ? $deadRecord->father_last_name : $deadRecord->mother_last_name,
                    'full_name' => $isFather ?
                        trim(
                            ($deadRecord->father_first_name ?? '') . ' ' .
                            ($deadRecord->father_second_name ?? '') . ' ' .
                            ($deadRecord->father_third_name ?? '') . ' ' .
                            ($deadRecord->father_last_name ?? '')
                        ) :
                        trim(
                            ($deadRecord->mother_first_name ?? '') . ' ' .
                            ($deadRecord->mother_second_name ?? '') . ' ' .
                            ($deadRecord->mother_third_name ?? '') . ' ' .
                            ($deadRecord->mother_last_name ?? '')
                        ),
                    'death_date' => $isFather ? $deadRecord->father_death_date : $deadRecord->mother_death_date,
                    'death_reason' => $isFather ? $deadRecord->father_death_reason : $deadRecord->mother_death_reason,
                    'is_deceased' => true,
                    'deceased_type' => $isFather ? 'father' : 'mother',
                ];

                // جلب البيانات الإضافية من portal_general_registration_field_values
                $portalFields = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $deadRecord->re_file_id)
                    ->orWhere('identity_number', $identityNumber)
                    ->get()
                    ->keyBy('field_key');

                if ($portalFields->isNotEmpty()) {
                    $result['guardian_data']['phone_number'] = $this->maskTail($portalFields->get('phone_number')?->field_value, 3);
                    $result['guardian_data']['alt_phone_number'] = $this->maskTail($portalFields->get('alt_phone_number')?->field_value, 3);
                    $result['guardian_data']['current_address'] = $portalFields->get('current_address')?->field_value;
                    $result['guardian_data']['city'] = $portalFields->get('city')?->field_value;
                    $result['guardian_data']['province'] = $portalFields->get('province')?->field_value;
                }

                // جلب الحسابات البنكية
                $bankAccounts = GuardianBankAccount::where('guardian_registration', $deadRecord->re_file_id)->get();
                $result['bank_accounts'] = $bankAccounts->map(function($account) {
                    return $this->maskBankAccountForPublic([
                        'id' => $account->id,
                        'bank_name' => $account->bank_name,
                        'iban_usd' => $account->iban_usd,
                        'iban_shekel' => $account->iban_shekel,
                        'person_owner_identity_number' => $account->person_owner_identity_number,
                        're_guardian_name' => $account->re_guardian_name,
                        're_phone_number' => $account->re_phone_number,
                        'check_account' => $account->check_account,
                    ]);
                })->toArray();

                $result['message'] = ''; // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة

                Log::info('✅ تم العثور على شخص في جدول dead_people', [
                    'identity' => $this->maskTail($identityNumber, 3),
                    'file_id_number' => $deadRecord->re_file_id,
                    'type' => $isFather ? 'father' : 'mother',
                    'bank_accounts_count' => count($result['bank_accounts'])
                ]);

                return response()->json($result);
            }

            // 3️⃣ لم يتم العثور على الشخص
            $result['message'] = ''; // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة أو عدمها

            return response()->json($result);

        } catch (\Exception $e) {
            Log::error('❌ خطأ في التحقق من وجود المعيل', [
                'error' => PortalErrorMessages::maskTechnical($e->getMessage()),
                'at' => $e->getFile() . ':' . $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'exists' => false,
                'message' => 'تعذّر التحقق من البيانات حالياً. يرجى المحاولة مرة أخرى.'
            ], 500);
        }
    }

    /**
     * البحث الشامل عن المعيل: يجلب كل البيانات من كل الجداول المرتبطة
     */
    public function lookupGuardian(Request $request)
    {
        try {
            $identityNumber = $request->input('identity_number');

            if (empty($identityNumber) || strlen($identityNumber) < 9) {
                return response()->json([
                    'success' => false,
                    'message' => 'رقم الهوية يجب أن يكون 9 أرقام على الأقل'
                ]);
            }

            // 🆕 أولاً: البحث عن ملف المعيل في قاعدة البيانات المركزية (جدول data)
            $guardianFileService = app(GuardianFileService::class);
            $existingGuardian = $guardianFileService->findLatestDataByIdentity((string) $identityNumber);

            if ($existingGuardian) {
                $payload = $guardianFileService->buildGuardianPayload($existingGuardian);
                $payload['phone_number'] = $this->maskTail($payload['phone_number'] ?? '', 3);
                $payload['data_phone_number'] = $this->maskTail($payload['data_phone_number'] ?? '', 3);
                $payload['data_alt_phone_number'] = $this->maskTail($payload['data_alt_phone_number'] ?? '', 3);

                return response()->json([
                    'success' => true,
                    'source' => 'data',
                    'exists' => true,
                    'file_id_number' => str_pad((string) $existingGuardian->file_id_number, 6, '0', STR_PAD_LEFT),
                    'data' => $payload,
                    'message' => '', // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة
                ]);
            }

            // البحث في السجل المدني فقط
            $normalizedSearchService = app(\App\Services\NormalizedSearchService::class);
            $civilResults = $normalizedSearchService->searchCivilRegistry($identityNumber, 1);

            if ($civilResults && $civilResults->isNotEmpty()) {
                $person = $civilResults->first();
                $birthDate = null;
                if ($person->CI_BIRTH_DT) {
                    try {
                        $carbonDate = $person->CI_BIRTH_DT instanceof \Carbon\Carbon
                            ? $person->CI_BIRTH_DT
                            : \Carbon\Carbon::parse($person->CI_BIRTH_DT);
                        $birthDate = $carbonDate->format('Y-m-d');
                    } catch (\Exception $e) {}
                }
                return response()->json([
                    'success' => true,
                    'source' => 'civil_registry',
                    'data' => [
                        'data_id_number' => $person->id_number,
                        'data_first_name' => $person->CI_FIRST_ARB,
                        'data_father_name' => $person->CI_FATHER_ARB,
                        'data_grand_father_name' => $person->CI_GRAND_FATHER_ARB,
                        'data_family_name' => $person->CI_FAMILY_ARB,
                        'data_birth_date' => $birthDate,
                        'data_gender' => $person->CI_SEX_CD,
                        'is_alive' => empty($person->CI_DEAD_DT),
                    ],
                ]);
            }

            return response()->json([
                'success' => true,
                'source' => 'not_found',
                'exists' => false,
                'data' => null,
                'message' => 'لم يتم العثور على بيانات لهذا الرقم في السجل المدني.'
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في البحث عن المعيل: ' . PortalErrorMessages::maskTechnical($e->getMessage()));
            return response()->json([
                'success' => false,
                'message' => 'تعذّر البحث عن بيانات المعيل حالياً. يرجى المحاولة مرة أخرى.'
            ], 500);
        }
    }

    /**
     * البحث عن بيانات الأم برقم الهوية في السجل المدني
     */
    public function lookupMother(Request $request)
    {
        try {
            $identityNumber = $request->input('identity_number');

            if (empty($identityNumber) || strlen($identityNumber) < 9) {
                return response()->json([
                    'success' => false,
                    'message' => 'رقم الهوية يجب أن يكون 9 أرقام على الأقل'
                ]);
            }

            // البحث في السجل المدني
            $normalizedSearchService = app(\App\Services\NormalizedSearchService::class);
            $results = $normalizedSearchService->searchCivilRegistry($identityNumber, 1);

            if ($results && $results->isNotEmpty()) {
                $person = $results->first();
                $birthDate = null;
                if ($person->CI_BIRTH_DT) {
                    try {
                        $carbonDate = $person->CI_BIRTH_DT instanceof \Carbon\Carbon
                            ? $person->CI_BIRTH_DT
                            : \Carbon\Carbon::parse($person->CI_BIRTH_DT);
                        $birthDate = $carbonDate->format('Y-m-d');
                    } catch (\Exception $e) {}
                }
                return response()->json([
                    'success' => true,
                    'data' => [
                        'mother_id' => $person->id_number,
                        'mother_first_name' => $person->CI_FIRST_ARB,
                        'mother_second_name' => $person->CI_FATHER_ARB,
                        'mother_third_name' => $person->CI_GRAND_FATHER_ARB,
                        'mother_last_name' => $person->CI_FAMILY_ARB,
                        'mother_birth_date' => $birthDate,
                        'mother_gender' => $person->CI_SEX_CD,
                        'is_alive' => empty($person->CI_DEAD_DT),
                        'death_date' => !empty($person->CI_DEAD_DT) ? $person->CI_DEAD_DT : null,
                    ],
                    'message' => 'تم جلب بيانات الأم من السجل المدني.'
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => null,
                'message' => 'لم يتم العثور على بيانات لهذا الرقم في السجل المدني.'
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في البحث عن الأم: ' . PortalErrorMessages::maskTechnical($e->getMessage()));
            return response()->json([
                'success' => false,
                'message' => 'تعذّر البحث عن بيانات الأم حالياً. يرجى المحاولة مرة أخرى.'
            ], 500);
        }
    }

    /**
     * التحقق مما إذا كان الشخص مرتبطاً بمعيل آخر
     */
    public function checkPersonLinked(Request $request)
    {
        try {
            $identityNumber = $request->input('identity_number');
            $currentFileId = $request->input('current_file_id');

            if (empty($identityNumber)) {
                return response()->json([
                    'success' => false,
                    'message' => 'رقم الهوية مطلوب'
                ]);
            }

            // فحص في جدول data (هل هو معيل لملف آخر؟) - أحدث سجل عند تكرار الهوية
            $dataRecord = app(GuardianFileService::class)->findLatestDataByIdentity($identityNumber);
            if ($dataRecord && $dataRecord->file_id_number != $currentFileId) {
                return response()->json([
                    'success' => true,
                    'is_linked' => true,
                    'message' => 'هذا الشخص مسجل مسبقاً في النظام ومرتبط بمعيل آخر. لا يمكن ربطه بهذا الطلب. يرجى التواصل مع إدارة المؤسسة.'
                ]);
            }

            // فحص في جدول re_people (هل هو فرد أسرة في ملف آخر؟)
            $rePeopleRecord = RePeople::where('person_id', $identityNumber)
                ->where('registration_id', '!=', $currentFileId)
                ->first();
            if ($rePeopleRecord) {
                return response()->json([
                    'success' => true,
                    'is_linked' => true,
                    'message' => 'هذا الشخص مسجل مسبقاً في النظام ومرتبط بمعيل آخر. لا يمكن ربطه بهذا الطلب. يرجى التواصل مع إدارة المؤسسة.'
                ]);
            }

            return response()->json([
                'success' => true,
                'is_linked' => false,
                'message' => ''
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في التحقق من ربط الشخص: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء التحقق'
            ], 500);
        }
    }

    /**
     * جلب بيانات المعيل الموجود مع الحسابات البنكية لعرضها في النموذج
     */
    public function getGuardianWithBankAccounts(Request $request)
    {
        try {
            $fileIdNumber = $request->input('file_id_number');
            $identityNumber = $request->input('identity_number');

            if (empty($fileIdNumber) && empty($identityNumber)) {
                return response()->json([
                    'success' => false,
                    'message' => 'يجب توفير رقم الملف أو رقم الهوية'
                ]);
            }

            // البحث بالأولوية: رقم الملف ثم رقم الهوية
            $guardian = null;

            if (!empty($fileIdNumber)) {
                $guardian = Data::where('file_id_number', $fileIdNumber)->first();
            }

            if (!$guardian && !empty($identityNumber)) {
                $guardian = app(GuardianFileService::class)->findLatestDataByIdentity((string) $identityNumber);
            }

            if (!$guardian) {
                return response()->json([
                    'success' => false,
                    'message' => '', // سياسة العمل: لا نكشف للمستخدم وجود بيانات قديمة أو عدمها
                ]);
            }

            // جلب الحسابات البنكية
            $bankAccounts = GuardianBankAccount::whereIn(
                'guardian_registration',
                app(GuardianFileService::class)->fileCandidates((string) $guardian->file_id_number)
            )
                ->with(['bankNameRelation'])
                ->get();

            return response()->json([
                'success' => true,
                'guardian' => [
                    'file_id_number' => $guardian->file_id_number,
                    'identity_number' => $guardian->data_id_number,
                    'full_name' => trim(
                        ($guardian->data_first_name ?? '') . ' ' .
                        ($guardian->data_father_name ?? '') . ' ' .
                        ($guardian->data_grand_father_name ?? '') . ' ' .
                        ($guardian->data_family_name ?? '')
                    ),
                    'phone_number' => $this->maskTail($guardian->data_phone_number, 3),
                    'alt_phone_number' => $this->maskTail($guardian->data_alt_phone_number, 3),
                ],
                'bank_accounts' => $bankAccounts->map(function($account) {
                    return $this->maskBankAccountForPublic([
                        'id' => $account->id,
                        'bank_name' => $account->bank_name,
                        'bank_description' => $account->bankNameRelation?->description ?? '',
                        'iban_usd' => $account->iban_usd,
                        'iban_shekel' => $account->iban_shekel,
                        'person_owner_identity_number' => $account->person_owner_identity_number,
                        're_guardian_name' => $account->re_guardian_name,
                        're_phone_number' => $account->re_phone_number,
                        'check_account' => $account->check_account,
                    ]);
                })->toArray()
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في جلب بيانات المعيل مع الحسابات البنكية', [
                'error' => PortalErrorMessages::maskTechnical($e->getMessage())
            ]);

            return response()->json([
                'success' => false,
                'message' => 'تعذّر جلب بيانات المعيل حالياً. يرجى المحاولة مرة أخرى.'
            ], 500);
        }
    }

    /**
     * حفظ بيانات الأم الحية في portal_general_registration_field_values
     * 
     * @param Request $request
     * @param string $fileIdNumber رقم الملف
     * @param string|null $motherId رقم هوية الأم (إذا كانت المعيل ليست الأم)
     * @param bool $guardianIsMother هل المعيل هو الأم؟
     */
    private function saveLivingMotherToPortal(Request $request, string $fileIdNumber, ?string $motherId, bool $guardianIsMother = false): void
    {
        if ($guardianIsMother) {
            // ═══════════════════════════════════════════════════════════
            // الحالة 1: المعيل هو الأم — نسخ بيانات المعيل من جدول data
            // ═══════════════════════════════════════════════════════════
            $guardianData = \App\Models\Data::where('file_id_number', $fileIdNumber)->first();

            if ($guardianData) {
                $portalFields = [
                    'field_mother_status' => 'حية',
                    'field_living_mother_id' => $guardianData->data_id_number,
                    'field_living_mother_first_name' => $guardianData->data_first_name,
                    'field_living_mother_second_name' => $guardianData->data_father_name,
                    'field_living_mother_third_name' => $guardianData->data_grand_father_name,
                    'field_living_mother_last_name' => $guardianData->data_family_name,
                ];
                $guardianIdentity = $guardianData->data_id_number;
            } else {
                Log::warning('⚠️ لم يتم العثور على بيانات المعيل لنسخها كبيانات الأم', [
                    'file_id' => $fileIdNumber
                ]);
                return;
            }
        } else {
            // ═══════════════════════════════════════════════════════════
            // الحالة 2: المعيل ليس الأم — استخدام بيانات الأم من النموذج
            // ═══════════════════════════════════════════════════════════
            $portalFields = [
                'field_mother_status' => 'حية',
                'field_living_mother_id' => $motherId,
                'field_living_mother_first_name' => $request->input('mother_first_name'),
                'field_living_mother_second_name' => $request->input('mother_second_name'),
                'field_living_mother_third_name' => $request->input('mother_third_name'),
                'field_living_mother_last_name' => $request->input('mother_last_name'),
                'field_living_mother_birth_date' => $request->input('mother_birth_date'),
           //     'field_living_mother_phone' => $request->input('mother_phone'),
            ];

            $guardianIdentity = $request->input('data_id_number');
        }
        // جلب sponsorship_id من جدول sponsorships (أحدث كفالة عند التكرار)
        $sponsorship = \App\Models\Sponsorship::where('identity_number', $guardianIdentity)
            ->orderByDesc('id')
            ->first();
        $sponsorshipId = $sponsorship?->id;
        $fieldIdentityNumber = $guardianIsMother
            ? $guardianIdentity
            : ($motherId ?: $guardianIdentity);

        // بقايا بوابة الأم المتوفية من طلب سابق تُحذف، وإلا بقي تاريخ وفاة لأم حية
        try {
            \App\Models\PortalGeneralRegistrationFieldValue::query()
                ->where('file_id_number', $fileIdNumber)
                ->whereIn('field_key', self::DECEASED_MOTHER_PORTAL_KEYS)
                ->delete();
        } catch (\Throwable $exception) {
            Log::warning('تعذر تنظيف بقايا بوابة الأم المتوفية: '
                . PortalErrorMessages::maskTechnical($exception->getMessage()));
        }

        foreach ($portalFields as $fieldKey => $fieldValue) {
            if (is_null($fieldValue) || $fieldValue === '') {
                continue;
            }

            \App\Models\PortalGeneralRegistrationFieldValue::updateOrCreate(
                [
                    'identity_number' => $fieldIdentityNumber,
                    'field_key' => $fieldKey,
                ],
                [
                    'file_id_number' => $fileIdNumber,
                    'identity_number' => $fieldIdentityNumber,
                    'sponsorship_id' => $sponsorshipId,
                    'field_value' => $fieldValue,
                    'updated_by_user_id' => auth()->id(),
                ]
            );
        }

        Log::info('✅ تم حفظ بيانات الأم الحية في portal_general_registration_field_values', [
            'guardian_is_mother' => $guardianIsMother,
            'file_id' => $fileIdNumber,
            'fields_count' => count(array_filter($portalFields, fn($v) => !is_null($v) && $v !== ''))
        ]);
    }

    /**
     * حفظ بيانات الأم المتوفية في portal_general_registration_field_values
     */
    private function saveDeceasedMotherToPortal(Request $request, string $fileIdNumber, ?string $motherId): void
    {
        $guardianIdentity = $request->input('data_id_number');

        $portalFields = [
            'field_mother_status' => 'متوفية',
            'field_mother_id' => $motherId,
            'field_mother_first_name' => $request->input('deceased_mother_first_name'),
            'field_mother_second_name' => $request->input('deceased_mother_second_name'),
            'field_mother_third_name' => $request->input('deceased_mother_third_name'),
            'field_mother_last_name' => $request->input('deceased_mother_last_name'),
            'field_mother_death_date' => $request->input('mother_death_date'),
            'field_mother_death_reason' => $request->input('mother_death_reason'),
        ];

        $sponsorship = \App\Models\Sponsorship::where('identity_number', $guardianIdentity)
            ->orderByDesc('id')
            ->first();
        $sponsorshipId = $sponsorship?->id;
        $fieldIdentityNumber = $motherId ?: $guardianIdentity;

        foreach ($portalFields as $fieldKey => $fieldValue) {
            if (is_null($fieldValue) || $fieldValue === '') {
                continue;
            }

            \App\Models\PortalGeneralRegistrationFieldValue::updateOrCreate(
                [
                    'identity_number' => $fieldIdentityNumber,
                    'field_key' => $fieldKey,
                ],
                [
                    'file_id_number' => $fileIdNumber,
                    'identity_number' => $fieldIdentityNumber,
                    'sponsorship_id' => $sponsorshipId,
                    'field_value' => $fieldValue,
                    'updated_by_user_id' => auth()->id(),
                ]
            );
        }

        Log::info('✅ تم حفظ بيانات الأم المتوفية في portal_general_registration_field_values', [
            'file_id' => $fileIdNumber,
            'mother_id' => $motherId,
            'fields_count' => count(array_filter($portalFields, fn($v) => !is_null($v) && $v !== ''))
        ]);
    }
}
