<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\DeceasedIdentityIndex;
use App\Support\PersonReferenceGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Data;
use App\Models\GeneralCategory;
use App\Models\CategoryOfRelation;
use App\Models\CI_PERSONAL_CD;
use App\Models\AcademicDegree;
use App\Models\DisplacementStatus;
use App\Models\City;
use App\Models\Province;
use App\Models\HealthStatus;
use App\Models\Employment;
use App\Models\HousingStatus;
use App\Models\TypeOfAccommodation;
use App\Models\DocumentType;
use App\Models\SponsorshipStatus;
use App\Models\TypeOfGuarantee;
use App\Models\DeathReason;
use App\Models\Attachment;
use App\Models\RePeople;
use App\Models\BankName;
use App\Models\GuardianBankAccount;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Jobs\GenerateFamilyReportPdfJob;
use App\Services\CivilRegistryScoutSearchService;
use App\Services\ExportStatus;
use App\Support\FamilyReportExport;
use Barryvdh\Snappy\Facades\SnappyPdf as PDF;

class RecordsManagementEditController extends Controller
{
    /**
     * عرض تقرير نشاط الموظفين (admins) مع كروت إحصائية
     */
    public function adminActivityReport()
    {
        // جلب جميع المستخدمين من نوع admin
        $admins = \App\Models\User::where('role', 'admin')->get();

        // جلب جميع السجلات من جدول Data لمطابقة الإدخالات
        $allData = Data::select('id', 'data_user_insert_data', 'created_at')
            ->get();

        // اليوم الحالي
        $today = now()->format('Y-m-d');
        $month = now()->format('Y-m');
        $year = now()->format('Y');

        $adminsStats = $admins->map(function($admin) use ($allData, $today, $month, $year) {
            $userName = $admin->name;
            // جميع السجلات التي أدخلها هذا المستخدم
            $userData = $allData->where('data_user_insert_data', $userName);

            // عدد السجلات اليوم
            $countToday = $userData->filter(function($row) use ($today) {
                return optional($row->created_at)->format('Y-m-d') === $today;
            })->count();
            // عدد السجلات هذا الشهر
            $countMonth = $userData->filter(function($row) use ($month) {
                return optional($row->created_at)->format('Y-m') === $month;
            })->count();
            // عدد السجلات هذه السنة
            $countYear = $userData->filter(function($row) use ($year) {
                return optional($row->created_at)->format('Y') === $year;
            })->count();

            return [
                'user' => $admin,
                'count_today' => $countToday,
                'count_month' => $countMonth,
                'count_year' => $countYear,
            ];
        });

        return view('admin.dashboard.admin_activity_report', [
            'adminsStats' => $adminsStats
        ]);
    }
    public function edit($id)
    {
        $data = Data::findOrFail($id);
        // جلب نفس البيانات المساعدة كما في create
        $generalSection = GeneralCategory::all();
        $category_of_relationship = CategoryOfRelation::all();
        $ci_personal_cd = CI_PERSONAL_CD::all(); // الحالة الاجتماعية
        $academic_qualification = AcademicDegree::all();
        $displacement_status = DisplacementStatus::all();
        $city = City::all();
        $province = Province::all();
        $health_status = HealthStatus::all();
        $employment_status_breadwinner = Employment::all();
        $housing_status = HousingStatus::all();
        $TypeOfAccommodation = TypeOfAccommodation::all();
        $documentTypes = DocumentType::all();
        $sponsorship_status = SponsorshipStatus::all();
        $guarantee_types = TypeOfGuarantee::all();
        $death_reasons = DeathReason::all();

        // 🏦 جلب البيانات البنكية
        $bank_name = BankName::all();
        $bankAccounts = GuardianBankAccount::where('guardian_registration', $data->file_id_number)->get();

        // 🪦 جلب المتوفين الإضافيين
        $additionalDeceased = \App\Models\AdditionalDeceased::with('attachments')
            ->where('re_file_id', $data->file_id_number)
            ->get();

        return view('admin.dashboard.records_management.edit', compact(
            'data',
            'generalSection',
            'category_of_relationship',
            'ci_personal_cd',
            'academic_qualification',
            'displacement_status',
            'city',
            'province',
            'health_status',
            'employment_status_breadwinner',
            'housing_status',
            'TypeOfAccommodation',
            'documentTypes',
            'sponsorship_status',
            'guarantee_types',
            'death_reasons',
            'bank_name',
            'bankAccounts',
            'additionalDeceased'
        ));
    }

    public function show($id)
    {
        // جلب البيانات الأساسية فقط لتقليل الضغط على قاعدة البيانات
        $data = Data::with([
            'section',
            'requestStatus',
            'categoryOfRelation',
            'healthStatus',
            'maritalStatus',
            'academicQualification',
            'city',
            'employmentStatusBreadwinner',
            'province',
            'housingStatus',
            'currentHousingType',
            'attachments',
            'rePeople.healthStatus', // البيانات الأساسية لأفراد الأسرة فقط
            'rePeople.guaranteeType',
            'rePeople.sponsorshipStatus',
            'rePeople.attachments', // إضافة المرفقات لأفراد الأسرة
            'deadPepole.fatherAttachments',
            'deadPepole.motherAttachments',
        ])->findOrFail($id);

        // جلب معلومات الكفالة لولي الأمر
        $guardianSponsorships = \App\Models\Sponsorship::with(['sponsorshipType', 'sponsorshipStatus', 'sponsors'])
            ->where('identity_number', $data->data_id_number)
            ->get();

        // جلب البيانات الإضافية للمعيل من portal_general_registration_field_values
        $guardianPortalFields = \App\Models\PortalGeneralRegistrationFieldValue::where('identity_number', $data->data_id_number)
            ->whereNotNull('field_value')
            ->where('field_value', '!=', '')
            ->get()
            ->map(function($field) {
                return [
                    'record_id'    => $field->id,
                    'key'          => $this->translateFieldKey($field->field_key),
                    'original_key' => $field->field_key,
                    'value'        => $field->field_value,
                ];
            });

        // معلومات الأم الحية من جدول portal_general_registration_field_values
        $liveMother = null;
        $motherPortalFields = collect([]);
        $livingMotherFields  = collect([]);  // مهيأة دائماً حتى لا تسبب خطأ في الـ view

        // التحقق من حالة الأم
        $motherStatus = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $data->file_id_number)
            ->where('field_key', 'field_mother_status')
            ->value('field_value');

        // التحقق من عدم وجود الأم في جدول المتوفين
        $deadMother = $data->deadPepole ? $data->deadPepole->mother_id : null;

        // إذا لم تكن الأم متوفية، جلب بياناتها من portal_general_registration_field_values
        if (!$deadMother && ($motherStatus === 'حية' || $motherStatus === 'على قيد الحياة')) {
            // جلب حقول الأم الحية من portal_general_registration_field_values
            $livingMotherFields = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $data->file_id_number)
                ->whereIn('field_key', [
                    'field_living_mother_id',
                    'field_living_mother_first_name',
                    'field_living_mother_second_name',
                    'field_living_mother_third_name',
                    'field_living_mother_last_name',
                    'field_living_mother_birth_date',
                    'field_living_mother_health_status',
                    'field_living_mother_phone'
                ])
                ->get()
                ->keyBy('field_key');

            // إذا وُجدت بيانات للأم الحية
            if ($livingMotherFields->isNotEmpty()) {
                $liveMother = (object)[
                    'person_id' => $livingMotherFields->get('field_living_mother_id')?->field_value,
                    'first_name' => $livingMotherFields->get('field_living_mother_first_name')?->field_value,
                    'second_name' => $livingMotherFields->get('field_living_mother_second_name')?->field_value,
                    'third_name' => $livingMotherFields->get('field_living_mother_third_name')?->field_value,
                    'last_name' => $livingMotherFields->get('field_living_mother_last_name')?->field_value,
                    'person_birth_date' => $livingMotherFields->get('field_living_mother_birth_date')?->field_value,
                    'person_age' => null, // يمكن حسابه من تاريخ الميلاد إذا لزم
                    'person_gender' => 2, // أنثى
                    'healthStatus' => null, // يمكن ربطه إذا كان field_value يحتوي على ID
                ];

                // حساب العمر إذا كان تاريخ الميلاد متوفراً
                if ($liveMother->person_birth_date) {
                    try {
                        $birthDate = new \DateTime($liveMother->person_birth_date);
                        $today = new \DateTime();
                        $liveMother->person_age = $today->diff($birthDate)->y;
                    } catch (\Exception $e) {
                        $liveMother->person_age = null;
                    }
                }

                // جلب جميع البيانات الإضافية للأم من portal (بخلاف الحقول الأساسية)
                $motherPortalFields = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $data->file_id_number)
                    ->where('field_key', 'LIKE', '%mother%')
                    ->whereNotIn('field_key', [
                        'field_living_mother_id',
                        'field_living_mother_first_name',
                        'field_living_mother_second_name',
                        'field_living_mother_third_name',
                        'field_living_mother_last_name',
                        'field_living_mother_birth_date',
                        'field_mother_status'
                    ])
                    ->whereNotNull('field_value')
                    ->where('field_value', '!=', '')
                    ->get()
                    ->map(function($field) {
                        return [
                            'record_id'    => $field->id,
                            'key'          => $this->translateFieldKey($field->field_key),
                            'original_key' => $field->field_key,
                            'value'        => $field->field_value,
                        ];
                    });
            }
        }

        // 🪦 جلب المتوفين الإضافيين
        $additionalDeceased = \App\Models\AdditionalDeceased::with('attachments')
            ->where('re_file_id', $data->file_id_number)
            ->get();

        // الجمعيات الكافلة للمعيل والأفراد والأب والأم والمتوفين الإضافيين في استعلام واحد
        $cardIdentities = collect([
            $data->data_id_number,
            $data->deadPepole->father_id ?? null,
            $data->deadPepole->mother_id ?? null,
        ])->merge($data->rePeople->pluck('person_id'))
            ->merge($additionalDeceased->pluck('person_id'))
            ->filter(fn($identity) => trim((string) $identity) !== '')
            ->unique()
            ->values();

        $personSponsors = collect();
        $cardSponsorOrgs = collect();
        if ($cardIdentities->isNotEmpty()) {
            $sponsorRows = DB::table('sponsorships')
                ->join('sponsors', 'sponsorships.sponsor_id', '=', 'sponsors.id')
                ->whereIn('sponsorships.identity_number', $cardIdentities)
                ->select('sponsorships.identity_number', 'sponsors.id', 'sponsors.sponsor_name')
                ->distinct()
                ->get();

            foreach ($cardIdentities as $identity) {
                $personSponsors->put($identity, $sponsorRows->where('identity_number', $identity)->values());
            }

            $sponsorStatusRows = DB::table('sponsorships')
                ->leftJoin('sponsors', 'sponsorships.sponsor_id', '=', 'sponsors.id')
                ->leftJoin('sponsorship_statuses', 'sponsorships.sponsorship_status_id', '=', 'sponsorship_statuses.id')
                ->whereIn('sponsorships.identity_number', $cardIdentities)
                ->orderBy('sponsorships.id')
                ->get([
                    'sponsorships.identity_number',
                    'sponsors.sponsor_name',
                    'sponsorships.sponsoring_organization',
                    'sponsorship_statuses.description as status_description',
                ]);

            foreach ($cardIdentities as $identity) {
                $entries = collect();
                foreach ($sponsorStatusRows->where('identity_number', $identity) as $row) {
                    $orgName = trim((string) ($row->sponsor_name ?: $row->sponsoring_organization));
                    if ($orgName === '') {
                        continue;
                    }
                    $statusText = trim((string) ($row->status_description ?? ''));
                    $key = $orgName . '|' . $statusText;
                    if ($entries->has($key)) {
                        continue;
                    }
                    $entries->put($key, [
                        'display' => $statusText !== '' ? $orgName . ' (' . $statusText . ')' : $orgName,
                        'isCancelled' => $statusText === 'ملغي',
                    ]);
                }
                $cardSponsorOrgs->put((string) $identity, $entries->values());
            }
        }

        // تصنيف أنواع الوثائق مرة واحدة لعرض زر التحسين على المرفقات المؤهلة فقط
        $documentKind = [];
        if (\Illuminate\Support\Facades\Schema::hasColumns('document_types', ['pref', 'file_type'])) {
            foreach (DocumentType::get(['id', 'pref', 'file_type']) as $type) {
                $documentKind[(string) $type->id] = $type->file_type === 'document';
                $documentKind[(string) $type->pref] = $type->file_type === 'document';
            }
        }

        $recordTimestamps = $this->buildRecordTimestamps($data);

        $deceasedLabels = $this->deceasedLabelsFor(
            $data,
            $additionalDeceased->pluck('person_id')
                ->push($livingMotherFields->get('field_living_mother_id')?->field_value)
        );

        return view('admin.dashboard.records_management.show', compact('data', 'guardianSponsorships', 'guardianPortalFields', 'liveMother', 'motherPortalFields', 'livingMotherFields', 'additionalDeceased', 'personSponsors', 'cardSponsorOrgs', 'documentKind', 'recordTimestamps', 'deceasedLabels'));
    }

    /**
     * وسوم هويات المتوفين لكل بطاقات صفحة العرض: المعيل، الأب، الأم، أفراد الأسرة،
     * والمتوفَّون الإضافيون والأم الحيّة — فالتناقض بين «حيّة» و«قائمة الوفيات»
     * هو المقصود بالكشف.
     *
     * `rePeople` و`deadPepole` محمّلتان سلفًا في show()، فلا استعلام إضافي هنا.
     *
     * @param iterable<mixed> $extraIdentities
     * @return array<string, string>
     */
    public function deceasedLabelsFor(Data $data, iterable $extraIdentities = []): array
    {
        $identities = collect([$data->data_id_number])
            ->push($data->deadPepole?->father_id)
            ->push($data->deadPepole?->mother_id)
            ->merge($data->rePeople?->pluck('person_id') ?? [])
            ->merge($extraIdentities)
            ->filter(fn ($identity) => trim((string) $identity) !== '')
            ->unique()
            ->values()
            ->all();

        return DeceasedIdentityIndex::index($identities);
    }

    /**
     * تواريخ السجل للقراءة فقط في صفحة العرض: تاريخ التسجيل، تاريخ آخر تعديل لصف البيانات،
     * وتاريخ آخر نشاط على الملف بجميع جداوله (أفراد الأسرة، المتوفون، المرفقات، الحقول الإضافية).
     *
     * @return array<string, string>
     */
    private function buildRecordTimestamps(Data $data): array
    {
        // أرقام الملف مخزّنة نصاً المنسّق (004048) في كل الجداول related، فلا يجوز تحويلها إلى عدد هنا.
        $fileIdNumber = (string) $data->file_id_number;
        $identities = collect([$data->data_id_number]);
        $stamps = [$data->created_at, $data->updated_at];

        if (Schema::hasColumns('re_people', ['registration_id', 'person_id', 'created_at', 'updated_at'])) {
            $people = DB::table('re_people')->where('registration_id', $fileIdNumber)
                ->get(['person_id', 'created_at', 'updated_at']);
            foreach ($people as $person) {
                $identities->push($person->person_id);
                $stamps[] = $person->created_at;
                $stamps[] = $person->updated_at;
            }
        }

        if (Schema::hasColumns('dead_people', ['re_file_id', 'father_id', 'mother_id', 'created_at', 'updated_at'])) {
            $deceased = DB::table('dead_people')->where('re_file_id', $fileIdNumber)
                ->get(['father_id', 'mother_id', 'created_at', 'updated_at']);
            foreach ($deceased as $row) {
                $identities->push($row->father_id)->push($row->mother_id);
                $stamps[] = $row->created_at;
                $stamps[] = $row->updated_at;
            }
        }

        if (Schema::hasColumns('additional_deceased', ['re_file_id', 'person_id', 'created_at', 'updated_at'])) {
            $rows = DB::table('additional_deceased')->where('re_file_id', $fileIdNumber)
                ->get(['person_id', 'created_at', 'updated_at']);
            foreach ($rows as $row) {
                $identities->push($row->person_id);
                $stamps[] = $row->created_at;
                $stamps[] = $row->updated_at;
            }
        }

        // المرفقات مرتبطة بأصحابها برقم الهوية، لا برقم الملف، لذلك تُجمع الهويات أولاً.
        $identities = $identities->map(fn($identity) => trim((string) $identity))
            ->filter(fn(string $identity) => $identity !== '')
            ->unique()
            ->values();
        if ($identities->isNotEmpty() && Schema::hasColumns('attachments', ['person_identity_number', 'created_at', 'updated_at'])) {
            $latest = DB::table('attachments')->whereIn('person_identity_number', $identities->all())
                ->selectRaw('max(created_at) as inserted_at, max(updated_at) as modified_at')->first();
            $stamps[] = $latest?->inserted_at;
            $stamps[] = $latest?->modified_at;
        }

        if (Schema::hasColumns('portal_general_registration_field_values', ['file_id_number', 'created_at', 'updated_at'])) {
            $latest = DB::table('portal_general_registration_field_values')->where('file_id_number', $fileIdNumber)
                ->selectRaw('max(created_at) as inserted_at, max(updated_at) as modified_at')->first();
            $stamps[] = $latest?->inserted_at;
            $stamps[] = $latest?->modified_at;
        }

        $formatted = array_values(array_filter(array_map(
            fn($stamp) => $this->formatRecordTimestamp($stamp), $stamps
        )));

        return [
            'تاريخ التسجيل' => $this->formatRecordTimestamp($data->created_at) ?? '-',
            'تاريخ آخر تعديل للسجل' => $this->formatRecordTimestamp($data->updated_at) ?? '-',
            'تاريخ آخر نشاط على الملف' => $formatted === [] ? '-' : max($formatted),
        ];
    }

    /**
     * تنسيق تاريخ للقراءة فقط، بصيغة YYYY-MM-DD HH:MM، مع تجاهل القيم غير الصالحة بدل كسر الصفحة.
     */
    private function formatRecordTimestamp($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            $moment = $value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse((string) $value);
        } catch (\Throwable $exception) {
            return null;
        }

        return $moment->format('Y-m-d H:i');
    }

    /**
     * جلب البيانات الإضافية ومعلومات الكفالة عبر AJAX
     */
    /**
     * AJAX: تحديث قيمة حقل في portal_general_registration_field_values
     */
    public function updatePortalFieldValue(Request $request)
    {
        try {
            $recordId    = $request->input('record_id');
            $newValue    = $request->input('new_value');

            if (!$recordId) {
                return response()->json(['success' => false, 'message' => 'معرّف السجل مطلوب'], 400);
            }

            $field = \App\Models\PortalGeneralRegistrationFieldValue::findOrFail($recordId);
            $field->field_value     = $newValue;
            $field->updated_by_user_id = auth()->id();
            $field->save();

            Log::info('✏️ تم تحديث قيمة الحقل', [
                'record_id'  => $recordId,
                'field_key'  => $field->field_key,
                'new_value'  => $newValue,
                'updated_by' => auth()->id(),
            ]);

            return response()->json([
                'success'  => true,
                'message'  => 'تم التحديث بنجاح',
                'new_value' => $newValue,
            ]);
        } catch (\Exception $e) {
            Log::error('❌ خطأ في تحديث الحقل: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function getAdditionalInfo(Request $request)
    {
        $type = $request->input('type');
        $personId = $request->input('person_id');
        $fileId = $request->input('file_id');

        $response = [
            'portal_fields' => [],
            'sponsorships' => []
        ];

        // كل الأنواع تُجلب بالهوية نفسها؛ الاختلاف في مصدر البطاقة فقط
        $allowedTypes = ['family_member', 'guardian', 'father', 'mother', 'additional_deceased'];

        if (in_array($type, $allowedTypes, true) && trim((string) $personId) !== '') {
            // جلب البيانات الإضافية للشخص
            $portalFields = \App\Models\PortalGeneralRegistrationFieldValue::where('identity_number', $personId)->get();
            foreach ($portalFields as $field) {
                $response['portal_fields'][] = [
                    'key'          => $this->translateFieldKey($field->field_key),
                    'original_key' => $field->field_key,
                    'record_id'    => $field->id,
                    'value'        => $field->field_value,
                    'lookup_by'    => 'identity_number',
                    'lookup_value' => $personId,
                ];
            }

            // جلب معلومات الكفالة للشخص
            $sponsorships = \App\Models\Sponsorship::with(['sponsorshipType', 'sponsorshipStatus', 'sponsors'])
                ->where('identity_number', $personId)
                ->get();

            foreach ($sponsorships as $sponsorship) {
                $response['sponsorships'][] = $this->formatSponsorshipData($sponsorship, $personId);
            }
        }

        return response()->json($response);
    }

    /**
     * تحويل مفاتيح الحقول من الإنجليزية إلى العربية
     * الجدول يخزن المفاتيح بصيغة field_xxx لذلك التوحيد هنا هو المفتاح كاملاً
     */
    private function translateFieldKey($key)
    {
        $translations = [
            // ======= معلومات السكن =======
            'field_housing_status'         => 'الحالة السكنية',
            'field_housing_type'           => 'نوع السكن',
            'field_housing_address_detail' => 'تفاصيل عنوان السكن',
            'field_house_demolition'       => 'حالة هدم المنزل',
            'field_house_repair_need'      => 'حاجة المنزل للترميم',
            // بدون بادئة (للتوافق مع أي بيانات قديمة)
            'housing_status'               => 'الحالة السكنية',
            'housing_type'                 => 'نوع السكن',
            'housing_address_detail'       => 'تفاصيل عنوان السكن',
            'current_housing_type'         => 'نوع السكن الحالي',

            // ======= معلومات المعيل (data_xxx) =======
            'field_data_first_name'        => 'الاسم الأول للمعيل',
            'field_data_father_name'       => 'اسم أب المعيل',
            'field_data_grand_father_name' => 'اسم جد المعيل',
            'field_data_family_name'       => 'لقب المعيل',
            'field_data_id_number'         => 'رقم هوية المعيل',
            'field_data_birth_date'        => 'تاريخ ميلاد المعيل',
            'field_data_phone_number'      => 'رقم هاتف المعيل',
            'field_data_alt_phone_number'  => 'رقم الهاتف البديل للمعيل',
            'field_data_relationship'      => 'صلة القرابة',
            'field_data_city'              => 'المدينة',
            'field_data_update_date'       => 'تاريخ تحديث البيانات',

            // ======= بيانات الهوية / الاتصال =======
            'field_identity_number'        => 'رقم الهوية',
            'field_person_birth_date'      => 'تاريخ الميلاد',
            'field_guardian_relationship'  => 'صلة المعيل بالأيتام',
            'field_guardian_job'           => 'مهنة المعيل',
            'field_guardian_job_text'      => 'وظيفة المعيل (نص)',
            'field_guardian_health'        => 'الحالة الصحية للمعيل',
            'field_guardian_phone_number'  => 'رقم هاتف المعيل',
            'field_guardian_detailed_address' => 'العنوان التفصيلي للمعيل',
            'guardian_detailed_address'    => 'العنوان التفصيلي',
            'guardian_phone'               => 'هاتف المعيل',
            'guardian_phone2'              => 'هاتف المعيل البديل',

            // ======= المعيل البديل =======
            'field_re_guardian_name'       => 'اسم المعيل البديل',
            'field_re_guardian_id'         => 'رقم هوية المعيل البديل',
            'field_re_guardian_phone'      => 'هاتف المعيل البديل',

            // ======= المعالون =======
            'field_dependents_male'        => 'عدد المعالين ذكور',
            'field_dependents_female'      => 'عدد المعالين إناث',
            'field_family_members_count'   => 'عدد أفراد الأسرة',
            'field_family_sick_member'     => 'وجود فرد مريض في الأسرة',
            'field_family_disease_cost'    => 'تكلفة علاج الأسرة',
            // بدون بادئة
            'number_of_males'              => 'عدد الذكور',
            'number_of_females'            => 'عدد الإناث',
            'number_of_individuals'        => 'عدد أفراد الأسرة',
            'chronic_diseases_count'       => 'عدد المصابين بأمراض مزمنة',
            'special_needs_count'          => 'عدد ذوي الاحتياجات الخاصة',

            // ======= الحسابات البنكية =======
            'field_guardian_bank_name'         => 'اسم البنك',
            'field_guardian_account_owner_name'=> 'اسم صاحب الحساب البنكي',
            'field_guardian_id_owner'          => 'رقم هوية صاحب الحساب',
            'field_guardian_iban_shekel'        => 'رقم الآيبان بالشيكل',
            'field_guardian_iban_usd'           => 'رقم الآيبان بالدولار',

            // ======= الأب =======
            'field_father_id'              => 'رقم هوية الأب',
            'field_father_death_date'      => 'تاريخ وفاة الأب',
            'field_father_death_reason'    => 'سبب وفاة الأب',

            // ======= الأم =======
            'field_mother_status'          => 'حالة الأم',
            'field_mother_id'              => 'رقم هوية الأم المتوفية',
            'field_mother_death_date'      => 'تاريخ وفاة الأم',
            'field_mother_death_reason'    => 'سبب وفاة الأم',
            'field_mother_first_name'      => 'الاسم الأول للأم المتوفية',
            // الأم الحية
            'field_living_mother_first_name'    => 'الاسم الأول للأم',
            'field_living_mother_second_name'   => 'اسم الأب للأم',
            'field_living_mother_third_name'    => 'اسم الجد للأم',
            'field_living_mother_last_name'     => 'اسم العائلة للأم',
            'field_living_mother_id'            => 'رقم هوية الأم',
            'field_living_mother_birth_date'    => 'تاريخ ميلاد الأم',
            'field_living_mother_health_status' => 'الحالة الصحية للأم',
            'field_living_mother_phone'         => 'رقم هاتف الأم',
            'field_living_mother_age'           => 'عمر الأم',
            'field_living_mother_education'     => 'مستوى تعليم الأم',
            'field_living_mother_work'          => 'عمل الأم',

            // ======= الصحة =======
            'field_health_status'          => 'الحالة الصحية',
            'field_orphan_health'          => 'الحالة الصحية للمكفول',
            'field_receives_treatment'     => 'يتلقى علاجاً',
            'field_treatment_cost'         => 'تكلفة العلاج',
            'health_status'                => 'الحالة الصحية',

            // ======= المدرسة والدراسة =======
            'field_school_name'            => 'اسم المدرسة',
            'field_school_address'         => 'عنوان المدرسة',
            'field_grade'                  => 'المرحلة الدراسية',
            'field_student_level'          => 'مستوى الطالب',
            'field_weakness_reason'        => 'سبب الضعف الدراسي',
            'field_tent_school'            => 'مدرسة خيمة',

            // ======= المكفول =======
            'field_orphan_ambition'        => 'طموح المكفول',
            'field_orphan_behavior'        => 'سلوك المكفول',
            'field_orphan_needs'           => 'احتياجات المكفول',
            'field_psychological_state'    => 'الحالة النفسية',
            'field_behavioral_state'       => 'الحالة السلوكية',
            'field_religious_commitment'   => 'الالتزام الديني',
            'field_commitment'             => 'الالتزام',
            'field_quran_memorization'     => 'حفظ القرآن',
            'field_prayer_commitment'      => 'الالتزام بالصلاة',
            'field_creativity_aspects'     => 'جوانب الإبداع والمواهب',

            // ======= الكفالة =======
            'field_sponsorship_impact'     => 'أثر الكفالة',
            'sponsorship_type'             => 'نوع الكفالة',
            'sponsorship_status'           => 'حالة الكفالة',
            'sponsor_name'                 => 'اسم الكفيل',
            'guardian_name'                => 'اسم المعيل',
            'guardian_relationship'        => 'صلة القرابة مع المعيل',

            // ======= إدارية =======
            'field_important_events'       => 'الأحداث المهمة',
            'field_supervisor_notes'       => 'ملاحظات المشرف',
            'field_supervisor_name'        => 'اسم المشرف',
            'field_data_update_date'       => 'تاريخ تحديث البيانات',

            // ======= عامة (بدون بادئة) =======
            'city'                         => 'المدينة',
            'province'                     => 'المحافظة',
            'description_needs'            => 'وصف الاحتياج',
            'needs_description'            => 'وصف الاحتياج',
            'marital_status'               => 'الحالة الاجتماعية',
            'academic_qualification'       => 'المؤهل العلمي',
            'birth_date'                   => 'تاريخ الميلاد',
            'gender'                       => 'الجنس',
            'age'                          => 'العمر',
            'phone_number'                 => 'رقم الهاتف',
            'alt_phone_number'             => 'رقم هاتف بديل',
            'displacement_status'          => 'حالة النزوح',
            'previous_address'             => 'العنوان قبل النزوح',
            'current_address'              => 'العنوان الحالي',
            'employment_status'            => 'حالة العمل',
            'monthly_income'               => 'الدخل الشهري',
            'income'                       => 'الدخل',
        ];

        // 1) مطابقة تامة
        if (isset($translations[$key])) {
            return $translations[$key];
        }

        // 2) إذا لم تُجَد مطابقة، جرّب بعد إزالة بادئة field_ الواحدة
        $stripped = preg_replace('/^field_/', '', $key);
        if ($stripped !== $key && isset($translations[$stripped])) {
            return $translations[$stripped];
        }

        // 3) إذا المفتاح عربي أصلاً أعده كما هو
        if (preg_match('/\p{Arabic}/u', $key)) {
            return $key;
        }

        // 4) تنسيق أخير: أزل field_ واستبدل _ بمسافة
        return ucwords(str_replace('_', ' ', $stripped));
    }

    /**
     * تنسيق بيانات الكفالة للعرض
     */
    private function formatSponsorshipData($sponsorship, $personId)
    {
        $isGuardian = (string) $sponsorship->guardian_identity_number === (string) $personId;
        $role = $isGuardian ? 'معيل' : 'مكفول';

        return [
            'role' => $role,
            'internal_file_number' => $sponsorship->internal_file_number,
            'external_file_number' => $sponsorship->external_file_number,
            'orphan_name' => $sponsorship->orphan_name,
            'guardian_name' => $sponsorship->guardian_name,
            'guardian_identity' => $sponsorship->guardian_identity_number,
            'birth_date' => $sponsorship->sponsored_birth_date ? $sponsorship->sponsored_birth_date->format('Y-m-d') : null,
            'sponsorship_type' => optional($sponsorship->sponsorshipType)->description,
            'sponsorship_status' => optional($sponsorship->sponsorshipStatus)->description,
            'start_date' => $sponsorship->sponsorship_start_date ? $sponsorship->sponsorship_start_date->format('Y-m-d') : null,
            'end_date' => $sponsorship->sponsorship_end_date ? $sponsorship->sponsorship_end_date->format('Y-m-d') : null,
            'duration_months' => $sponsorship->sponsorship_duration_months,
            'sponsors' => $sponsorship->sponsors ? $sponsorship->sponsors->pluck('sponsor_name')->toArray() : [],
            'notes' => $sponsorship->notes,
        ];
    }

 public function update(Request $request, $id)
    {
        try {
            Log::info('--- Start update with nested attachmentsByPerson ---');
            Log::info('Request all:', $request->all());
            Log::info('Request files:', $request->allFiles());

            // معالجة file_id لأفراد الأسرة إذا كان فارغاً
            if ($request->has('family_members')) {
                $familyMembers = $request->input('family_members');
                $fileIdNumber = str_pad($request->input('file_id_number'), 6, '0', STR_PAD_LEFT);
                foreach ($familyMembers as $idx => $member) {
                    if (empty($member['file_id'])) {
                        $familyMembers[$idx]['file_id'] = $fileIdNumber;
                    }
                }
                $request->merge(['family_members' => $familyMembers]);
            }

            // 1. فلترة attachments_to_delete وتحويلها إلى أرقام صحيحة
            if ($request->has('attachments_to_delete')) {
                $filtered = array_filter((array)$request->input('attachments_to_delete'), function($v){
                    // دعم القيم النصية الرقمية
                    return is_numeric($v) && intval($v) == $v;
                });
                // تحويل كل عنصر إلى int فعلياً
                $filtered = array_map('intval', $filtered);
                $request->merge(['attachments_to_delete' => array_values($filtered)]);
            }

            // 2. Validation للحقلات الأساسية + attachmentsByPerson
            $validationRules = [
                'file_id_number' => 'required|string',
                'data_section_id' => 'required|integer',
                'data_id_number' => 'required|string',
                'data_first_name' => 'required|string|max:255',
                'data_father_name' => 'nullable|string|max:255',
                'data_grand_father_name' => 'nullable|string|max:255',
                'data_family_name' => 'nullable|string|max:255',
                'data_relationship' => 'nullable|string|max:255',
                'data_birth_date' => 'nullable|date',
                'data_gender' => 'required|in:1,2',
                'data_phone_number' => 'nullable|string|max:20',
                'data_alt_phone_number' => 'nullable|string|max:20',
                'data_number_of_individuals' => 'nullable|integer',
                'data_marital_status' => 'nullable|integer',
                'data_academic_qualification' => 'nullable|integer',
                'data_displacement_status' => 'nullable|integer',
                'data_address_before_displacement' => 'nullable|string',
                'data_current_address' => 'required|string|max:500',
                'data_city' => 'nullable|integer',
                'data_province' => 'nullable|integer',
                'data_health_status' => 'nullable|integer',
                'data_description_needs' => 'nullable|string',
                'data_number_mail' => 'nullable|string',
                'data_number_female' => 'nullable|integer',
                'data_number_of_individuals_with_chronic_diseases' => 'nullable|integer',
                'data_number_of_people_with_special_needs' => 'nullable|integer',
                'data_employment_status_breadwinner' => 'nullable|integer',
                'data_housing_status' => 'nullable|integer',
                'data_current_housing_type' => 'nullable|string',
                'data_user_insert_data' => 'nullable|string',
                'data_request_status' => 'nullable|integer',
                'attachments_to_delete' => 'sometimes|array',
                'attachments_to_delete.*' => 'integer|exists:attachments,id',
                'attachmentsByPerson.*.person_identity_number' => 'nullable',
                'attachmentsByPerson.*.file_id_number' => 'nullable',
                'attachmentsByPerson.*.documents.*.file_type' => 'nullable|string',
                'attachmentsByPerson.*.documents.*.stored_file_name' => 'nullable|string',
                'family_members.*.file_id' => 'required|string',
            ];
            $validationMessages = [
                'data_gender.required' => 'الجنس مطلوب.',
                'data_gender.in' => 'قيمة الجنس غير صحيحة.',
                'data_current_address.required' => 'العنوان الحالي مطلوب.',
                'data_first_name.required' => 'الاسم الأول مطلوب.',
                'attachmentsByPerson.*.documents.*.file.required' => 'ملف الوثيقة مطلوب.',
                'attachmentsByPerson.*.documents.*.file.mimes' => 'صيغة الملف غير مدعومة.',
                'attachmentsByPerson.*.documents.*.file.max' => 'حجم الملف لا يتجاوز 5 ميغابايت.',
                'attachmentsByPerson.*.documents.*.file_type.required' => 'نوع الوثيقة مطلوب.',
                'attachmentsByPerson.*.person_identity_number.required' => 'رقم هوية الشخص مطلوب.',
                'attachmentsByPerson.*.file_id_number.required' => 'رقم الملف العام مطلوب.',
            ];
            $request->validate($validationRules, $validationMessages);


            DB::beginTransaction();

            // جلب السجل الرئيسي
            $data = Data::where('id', $id)->lockForUpdate()->findOrFail($id);
            Log::info('Loaded Data for update:', $data->toArray());

            $newDataIdNumber = trim((string) $request->input('data_id_number'));
            $guardianDuplicates = Data::where('data_id_number', $newDataIdNumber)
                ->where('id', '!=', $data->id)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();
            $guardianMergeKeepFile = null;

            if ($guardianDuplicates->isNotEmpty() && (string) $data->data_id_number !== $newDataIdNumber) {
                $conflict = $this->guardianMergeConflictPayload($data, $guardianDuplicates, $newDataIdNumber);
                $mergeConfirmed = $request->boolean('guardian_merge_confirmed');
                $expectedIds = json_decode((string) $request->input('guardian_merge_expected_ids', ''), true);
                $currentIds = $conflict['expected_record_ids'];
                if (is_array($expectedIds)) {
                    $expectedIds = array_map('intval', $expectedIds);
                    sort($expectedIds);
                }

                $keepFile = (string) $request->input('guardian_merge_keep_file', '');
                $validKeepFile = collect($conflict['files'])->contains(
                    fn ($file) => (string) $file['file_id_number'] === $keepFile
                );

                if (!$mergeConfirmed
                    || (string) $request->input('guardian_merge_identity') !== $newDataIdNumber
                    || $expectedIds !== $currentIds
                    || !$validKeepFile) {
                    DB::rollBack();
                    if ($mergeConfirmed) {
                        $conflict['message'] = 'تغيرت بيانات أحد الملفين بعد ظهور رسالة الدمج. راجع البيانات وأكد من جديد.';
                    }
                    return response()->json($conflict, 409);
                }

                $guardianMergeKeepFile = $keepFile;
            }

            // 3. حذف المرفقات المطلوبة (existing attachments_to_delete)
            $attachmentsToDelete = $request->input('attachments_to_delete', []);
            Log::info('Attachments to delete:', $attachmentsToDelete);
            foreach ($attachmentsToDelete as $attId) {
                $attachment = Attachment::find($attId);
                if ($attachment) {
                    $storagePath = str_replace('storage/', '', $attachment->file_path);
                    if (Storage::disk('public')->exists($storagePath)) {
                        Storage::disk('public')->delete($storagePath);
                    }
                    $attachment->delete();
                    Log::info("Deleted existing attachment ID {$attId}");
                }
            }

            // 4. تحديث البيانات الأساسية
            $fileIdNumberRaw = $request->input('file_id_number');
            $fileIdNumber = str_pad($fileIdNumberRaw, 6, '0', STR_PAD_LEFT);
            $oldDataIdNumber = $data->getOriginal('data_id_number');

            // التحقق من عدم تكرار رقم الملف إذا تم تغييره
            if ($fileIdNumber !== $data->getOriginal('file_id_number')) {
                $existingFile = Data::where('file_id_number', $fileIdNumber)
                    ->where('id', '!=', $data->id)
                    ->first();

                if ($existingFile) {
                    return redirect()->back()->with('error', "رقم الملف {$fileIdNumber} مستخدم بالفعل لشخص آخر. الرجاء استخدام رقم مختلف.");
                }
            }

            $data->update([
                'file_id_number' => $fileIdNumber,
                'data_section_id' => $request->input('data_section_id'),
                'data_id_number' => $newDataIdNumber,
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
                'data_user_insert_data' => $request->input('data_user_insert_data'),
                'data_request_status' => 2,
            ]);

            Log::info('Updated Data basic info');

            // 5. معالجة نقل/إعادة تسمية مرفقات قديمة عند تغيير رقم الهوية الرئيسي
            $duplicateAttachmentFilesToDelete = [];
            if ($oldDataIdNumber && (string) $oldDataIdNumber !== (string) $newDataIdNumber) {
                Log::info('Updating attachments for changed data_id_number', ['old'=>$oldDataIdNumber,'new'=>$newDataIdNumber]);
                $fileService = app(\App\Services\GuardianFileService::class);
                $fileCandidates = collect([$data->getOriginal('file_id_number'), $fileIdNumber])
                    ->filter()
                    ->flatMap(fn ($fileNumber) => $fileService->fileCandidates((string) $fileNumber))
                    ->unique()
                    ->values();
                $oldAttachments = Attachment::where('person_identity_number', $oldDataIdNumber)->get();
                foreach ($oldAttachments as $attachment) {
                    $storedName = basename((string) $attachment->stored_file_name);
                    $normalizedPath = str_replace('\\', '/', (string) $attachment->file_path);
                    $belongsToCurrentFile = $fileCandidates->contains(function ($candidate) use ($storedName, $normalizedPath, $oldDataIdNumber) {
                        $candidate = (string) $candidate;
                        return str_contains($storedName, "_{$candidate}_{$oldDataIdNumber}")
                            || str_contains($normalizedPath, "/uploads/{$candidate}/")
                            || str_contains($normalizedPath, "/attachments/{$candidate}/")
                            || str_starts_with($normalizedPath, "uploads/{$candidate}/")
                            || str_starts_with($normalizedPath, "attachments/{$candidate}/");
                    });
                    if (!$belongsToCurrentFile) {
                        continue;
                    }

                    $extension = pathinfo($storedName, PATHINFO_EXTENSION);
                    $parts = explode('_', $storedName);
                    $docType = $parts[0] ?? 'doc';
                    $newFileName = app(\App\Services\AttachmentFilenameGenerator::class)->generate(
                        $docType,
                        $fileIdNumber,
                        (string) $newDataIdNumber,
                        $extension
                    );
                    $oldStoragePath = str_replace('storage/', '', $attachment->file_path);
                    $newRelativePath = "uploads/{$fileIdNumber}/{$newFileName}";
                    $sourceFileExists = $oldStoragePath !== '' && Storage::disk('public')->exists($oldStoragePath);
                    $duplicateAttachment = $attachment->file_hash !== null
                        ? Attachment::where('person_identity_number', $newDataIdNumber)
                            ->where('file_type', $attachment->file_type)
                            ->where('file_hash', $attachment->file_hash)
                            ->where('id', '!=', $attachment->id)
                            ->lockForUpdate()
                            ->first()
                        : null;

                    if ($duplicateAttachment) {
                        $duplicateStoragePath = str_replace('storage/', '', (string) $duplicateAttachment->file_path);
                        $duplicateFileExists = $duplicateStoragePath !== ''
                            && Storage::disk('public')->exists($duplicateStoragePath);

                        if (!$duplicateFileExists && $sourceFileExists) {
                            $duplicateAttachment->delete();
                        } else {
                            if ($duplicateFileExists && $oldStoragePath !== $duplicateStoragePath) {
                                $duplicateAttachmentFilesToDelete[] = [
                                    'source_path' => $oldStoragePath,
                                    'stored_file_name' => $storedName,
                                    'keep_attachment_id' => $duplicateAttachment->id,
                                ];
                            }
                            $attachment->delete();
                            Log::info('Skipped duplicate guardian attachment during identity merge', [
                                'attachment_id' => $attachment->id,
                                'keep_attachment_id' => $duplicateAttachment->id,
                            ]);
                            continue;
                        }
                    }

                    $updates = ['person_identity_number' => $newDataIdNumber];

                    if ($sourceFileExists) {
                        Storage::disk('public')->move($oldStoragePath, $newRelativePath);
                        $updates['stored_file_name'] = $newFileName;
                        $updates['file_path'] = "storage/{$newRelativePath}";
                    }
                    $attachment->update($updates);
                    Log::info("Updated guardian attachment identity to {$newDataIdNumber}");
                }
            }

            // 7. معالجة أفراد الأسرة (حذف القدامى ثم إضافة الجدد)
            if ($request->has('family_members')) {
                // حذف جميع أفراد الأسرة المرتبطين بهذا السجل
                $oldFamilyMembers = $data->rePeople()->get()->keyBy('id');
                $data->rePeople()->delete();

                $familyMembers = $request->input('family_members');
                $fileIdNumber = str_pad($request->input('file_id_number'), 6, '0', STR_PAD_LEFT);
                foreach ($familyMembers as $member) {
                    // إذا كان هناك id قديم، تحقق من تغيير رقم الهوية
                    $oldMember = isset($member['id']) ? $oldFamilyMembers->get($member['id']) : null;
                    $oldPersonId = $oldMember ? $oldMember->person_id : null;
                    $newPersonId = $member['person_id'] ?? null;

                    // إضافة فرد الأسرة الجديد
                    $newRePeople = \App\Models\RePeople::create([
                        'file_id' => $member['file_id'] ?? $fileIdNumber,
                        'registration_id' => $member['registration_id'] ?? $fileIdNumber,
                        'sponsorship_status' => $member['sponsorship_status'] ?? null,
                        'first_name' => $member['first_name'] ?? null,
                        'second_name' => $member['second_name'] ?? null,
                        'third_name' => $member['third_name'] ?? null,
                        'last_name' => $member['last_name'] ?? null,
                        'person_id' => $newPersonId,
                        'person_birth_date' => $member['person_birth_date'] ?? null,
                        'person_age' => $member['person_age'] ?? null,
                        'person_gender' => $member['person_gender'] ?? null,
                        'person_health_status' => $member['person_health_status'] ?? null,
                        'person_type_of_guarantee' => $member['person_type_of_guarantee'] ?? null,
                        'person_note' => $member['person_note'] ?? null,
                    ]);

                    // إذا تغير رقم الهوية، عدل المرفقات المرتبطة
                    if ($oldPersonId && $newPersonId && $oldPersonId != $newPersonId) {
                        $attachments = \App\Models\Attachment::where('person_identity_number', $oldPersonId)->get();
                        foreach ($attachments as $attachment) {
                            $folder = dirname(str_replace('storage/', '', $attachment->file_path));
                            $extension = pathinfo($attachment->stored_file_name, PATHINFO_EXTENSION);
                            $parts = explode('_', $attachment->stored_file_name);
                            $docType = $parts[0] ?? 'doc';
                            $newFileName = "{$docType}_{$fileIdNumber}_{$newPersonId}.{$extension}";
                            $oldStoragePath = str_replace('storage/', '', $attachment->file_path);
                            $newStoragePath = $folder . '/' . $newFileName;

                            // إعادة تسمية الملف في نفس المجلد
                            if (Storage::disk('public')->exists($oldStoragePath)) {
                                Storage::disk('public')->move($oldStoragePath, $newStoragePath);
                            }

                            $attachment->update([
                                'person_identity_number' => $newPersonId,
                                'stored_file_name' => $newFileName,
                                'file_path' => "storage/{$newStoragePath}",
                            ]);
                        }
                    }
                }
            }

            // 6. معالجة المتوفين وتحديث مرفقاتهم إذا تغيرت الهويات (كما في السابق)
            if ($request->input('data_section_id') == 1) {
                $dead = $data->deadPepole()->first();
                $fatherFilled = $request->filled('father_first_name') || $request->filled('father_last_name') || $request->filled('father_id');
                $motherFilled = $request->filled('mother_first_name') || $request->filled('mother_last_name') || $request->filled('mother_id');
                if ($fatherFilled || $motherFilled) {
                    $deadData = [
                        're_file_id' => $fileIdNumber,
                        // بيانات الأب
                        'father_first_name' => $request->input('father_first_name'),
                        'father_second_name' => $request->input('father_second_name'),
                        'father_third_name' => $request->input('father_third_name'),
                        'father_last_name' => $request->input('father_last_name'),
                        'father_id' => $request->input('father_id'),
                        'father_death_date' => $request->input('father_death_date'),
                        'father_death_reason' => $request->input('father_death_reason'),
                        // بيانات الأم
                        'mother_first_name' => $request->input('mother_first_name'),
                        'mother_second_name' => $request->input('mother_second_name'),
                        'mother_third_name' => $request->input('mother_third_name'),
                        'mother_last_name' => $request->input('mother_last_name'),
                        'mother_id' => $request->input('mother_id'),
                        'mother_death_date' => $request->input('mother_death_date'),
                        'mother_death_reason' => $request->input('mother_death_reason'),
                    ];
                    $oldFatherId = $dead ? $dead->father_id : null;
                    $oldMotherId = $dead ? $dead->mother_id : null;
                    $newFatherId = $request->input('father_id');
                    $newMotherId = $request->input('mother_id');

                    if ($dead) {
                        $dead->update($deadData);
                    } else {
                        \App\Models\DeadPepole::create($deadData);
                    }

                    // إذا تغير رقم هوية الأب، عدل المرفقات المرتبطة
                    if ($oldFatherId && $newFatherId && $oldFatherId != $newFatherId) {
                        $attachments = \App\Models\Attachment::where('person_identity_number', $oldFatherId)->get();
                        foreach ($attachments as $attachment) {
                            $folder = dirname(str_replace('storage/', '', $attachment->file_path));
                            $extension = pathinfo($attachment->stored_file_name, PATHINFO_EXTENSION);
                            $parts = explode('_', $attachment->stored_file_name);
                            $docType = $parts[0] ?? 'doc';
                            $newFileName = "{$docType}_{$fileIdNumber}_{$newFatherId}.{$extension}";
                            $oldStoragePath = str_replace('storage/', '', $attachment->file_path);
                            $newStoragePath = $folder . '/' . $newFileName;

                            if (Storage::disk('public')->exists($oldStoragePath)) {
                                Storage::disk('public')->move($oldStoragePath, $newStoragePath);
                            }

                            $attachment->update([
                                'person_identity_number' => $newFatherId,
                                'stored_file_name' => $newFileName,
                                'file_path' => "storage/{$newStoragePath}",
                            ]);
                        }
                    }
                    // إذا تغير رقم هوية الأم، عدل المرفقات المرتبطة
                    if ($oldMotherId && $newMotherId && $oldMotherId != $newMotherId) {
                        $attachments = \App\Models\Attachment::where('person_identity_number', $oldMotherId)->get();
                        foreach ($attachments as $attachment) {
                            $folder = dirname(str_replace('storage/', '', $attachment->file_path));
                            $extension = pathinfo($attachment->stored_file_name, PATHINFO_EXTENSION);
                            $parts = explode('_', $attachment->stored_file_name);
                            $docType = $parts[0] ?? 'doc';
                            $newFileName = "{$docType}_{$fileIdNumber}_{$newMotherId}.{$extension}";
                            $oldStoragePath = str_replace('storage/', '', $attachment->file_path);
                            $newStoragePath = $folder . '/' . $newFileName;

                            if (Storage::disk('public')->exists($oldStoragePath)) {
                                Storage::disk('public')->move($oldStoragePath, $newStoragePath);
                            }

                            $attachment->update([
                                'person_identity_number' => $newMotherId,
                                'stored_file_name' => $newFileName,
                                'file_path' => "storage/{$newStoragePath}",
                            ]);
                        }
                    }
                }
            }

            // حفظ المتوفين الإضافيين (additional_deceased)
            if ($request->input('additional_deceased_submitted') == '1' || $request->has('additional_deceased')) {
                $oldAdditionalDeceased = \App\Models\AdditionalDeceased::where('re_file_id', $fileIdNumber)
                    ->get()
                    ->keyBy('id');
                \App\Models\AdditionalDeceased::where('re_file_id', $fileIdNumber)->delete();

                foreach ($request->input('additional_deceased', []) as $adDeceased) {
                    $personId = $adDeceased['id_number'] ?? $adDeceased['person_id'] ?? null;
                    if (empty($adDeceased['first_name']) && empty($adDeceased['last_name']) && empty($personId)) {
                        continue;
                    }

                    $existingId = $adDeceased['existing_id'] ?? null;
                    $oldPersonId = $existingId ? $oldAdditionalDeceased->get($existingId)?->person_id : null;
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

                    if ($oldPersonId && $personId && (string) $oldPersonId !== (string) $personId) {
                        Attachment::where('person_identity_number', $oldPersonId)
                            ->where(function ($query) use ($fileIdNumber) {
                                $query->where('file_path', 'LIKE', "%/uploads/{$fileIdNumber}/%")
                                    ->orWhere('file_path', 'LIKE', "uploads/{$fileIdNumber}/%")
                                    ->orWhere('file_path', 'LIKE', "%/attachments/{$fileIdNumber}/%")
                                    ->orWhere('file_path', 'LIKE', "attachments/{$fileIdNumber}/%")
                                    ->orWhere('stored_file_name', 'LIKE', "%_{$fileIdNumber}_%");
                            })
                            ->update(['person_identity_number' => $personId]);
                    }
                }
            }

            // 8. معالجة المرفقات الجديدة المتداخلة من attachmentsByPerson
            if ($request->has('attachmentsByPerson')) {
                foreach ($request->input('attachmentsByPerson') as $pIndex => $personData) {
                    $personKey = $personData['person_key'] ?? null;
                    $personIdentityNumber = $personData['person_identity_number'];
                    if (preg_match('/^additional_deceased_(\d+)$/', (string) $personKey, $matches)) {
                        $personIdentityNumber = $request->input("additional_deceased.{$matches[1]}.id_number");
                        if (!$personIdentityNumber) {
                            continue;
                        }
                    }
                    // استخدم دومًا رقم الملف الحالي للمجلد
                    $fileIdNumberPadded = $fileIdNumber;

                    if (!isset($personData['documents']) || !is_array($personData['documents'])) {
                        continue;
                    }
                    foreach ($personData['documents'] as $dIndex => $docMeta) {
                        // جلب UploadedFile
                        $uploadedFile = $request->file("attachmentsByPerson.{$pIndex}.documents.{$dIndex}.file");
                        if ($uploadedFile instanceof \Illuminate\Http\UploadedFile && $uploadedFile->isValid()) {
                            $allowed = ['jpeg', 'jpg', 'png', 'pdf'];
                            $ext = strtolower($uploadedFile->getClientOriginalExtension());
                            if (!in_array($ext, $allowed)) {
                                throw new \Exception("صيغة الملف غير مدعومة ({$ext})");
                            }
                            $fileType = $docMeta['file_type'];
                            $storedFileName = app(\App\Services\AttachmentFilenameGenerator::class)->generate(
                                $fileType,
                                $fileIdNumberPadded,
                                $personIdentityNumber,
                                $ext
                            );
                            // استخدم مجلد uploads وليس attachments
                            $folder = "uploads/{$fileIdNumberPadded}";
                            $path = $uploadedFile->storeAs("public/{$folder}", $storedFileName);
                            $filePath = "storage/{$folder}/{$storedFileName}";
                            Attachment::create([
                                'person_identity_number' => $personIdentityNumber,
                                'stored_file_name' => $storedFileName,
                                'file_path' => $filePath,
                                'file_type' => $fileType,
                                'file_size' => $uploadedFile->getSize(),
                            ]);
                            Log::info("Created new attachment for person {$personIdentityNumber}", [
                                'file_type' => $fileType,
                                'file_path' => $filePath
                            ]);
                        }
                    }
                }
            }

            // 🏦 تحديث الحسابات البنكية
            if ($request->has('bank_accounts') && !empty($request->bank_accounts)) {
                $guardianRegistration = $data->file_id_number;

                Log::info('🏦 البدء في تحديث الحسابات البنكية', [
                    'data_id' => $data->id,
                    'guardian_registration' => $guardianRegistration,
                    'accounts_count' => count($request->bank_accounts)
                ]);

                // احتفاظ بـ IDs الحسابات المحدثة
                $processedIds = [];

                foreach ($request->bank_accounts as $index => $account) {
                    // التحقق من أن هناك حقل واحد على الأقل مملوء
                    $hasData = !empty($account['bank_name']) ||
                               !empty($account['re_guardian_name']) ||
                               !empty($account['person_owner_identity_number']) ||
                               !empty($account['re_phone_number']) ||
                               !empty($account['iban_usd']) ||
                               !empty($account['iban_shekel']);

                    if ($hasData) {
                        // 🆕 التحقق إذا كان هذا أول حساب بنكي للشخص (يُعتمد تلقائياً)
                        $existingAccountsCount = GuardianBankAccount::where('guardian_registration', $guardianRegistration)->count();
                        $isFirstAccount = ($existingAccountsCount == 0);

                        $bankAccountData = [
                            'guardian_registration' => $guardianRegistration,
                            're_id_number' => $data->data_id_number,
                            'bank_name' => $account['bank_name'] ?? null,
                            're_guardian_name' => $account['re_guardian_name'] ?? null,
                            'person_owner_identity_number' => $account['person_owner_identity_number'] ?? null,
                            're_phone_number' => $account['re_phone_number'] ?? null,
                            'iban_usd' => $account['iban_usd'] ?? null,
                            'iban_shekel' => $account['iban_shekel'] ?? null,
                            'check_account' => $isFirstAccount ? 1 : 0, // ✅ الحساب الأول يُعتمد تلقائياً
                        ];

                        if (!empty($account['id'])) {
                            // تحديث حساب موجود
                            GuardianBankAccount::where('id', $account['id'])->update($bankAccountData);
                            $processedIds[] = $account['id'];
                            Log::info('✅ تم تحديث الحساب البنكي', ['account_id' => $account['id']]);
                        } else {
                            // إنشاء حساب جديد
                            $newAccount = GuardianBankAccount::create($bankAccountData);
                            $processedIds[] = $newAccount->id;
                            Log::info('🟢 تم إنشاء حساب بنكي جديد', $bankAccountData);
                        }
                    }
                }
            }

            $guardianMergeReport = null;
            if ($guardianMergeKeepFile !== null) {
                $guardianMergeReport = app(\App\Services\GuardianDuplicateMergeService::class)
                    ->mergeGroup($newDataIdNumber, $guardianMergeKeepFile);
                if (empty($guardianMergeReport['merged'])) {
                    throw new \RuntimeException($guardianMergeReport['message'] ?? 'فشل دمج ملفي المعيل.');
                }
                $data = Data::where('file_id_number', $guardianMergeReport['keep_file'])->firstOrFail();
            }

            DB::commit();

            foreach ($duplicateAttachmentFilesToDelete as $duplicateFile) {
                try {
                    $keepAttachment = Attachment::find($duplicateFile['keep_attachment_id']);
                    $keepPath = $keepAttachment
                        ? ltrim(str_replace('storage/', '', (string) $keepAttachment->file_path), '/')
                        : '';
                    if ($keepPath === '' || !Storage::disk('public')->exists($keepPath)) {
                        continue;
                    }

                    $sourcePaths = collect([
                        $duplicateFile['source_path'],
                        'uploads/' . $data->file_id_number . '/' . $duplicateFile['stored_file_name'],
                    ])->map(fn ($path) => ltrim(str_replace('storage/', '', (string) $path), '/'))
                        ->filter()
                        ->unique();

                    foreach ($sourcePaths as $sourcePath) {
                        if ($sourcePath === $keepPath || !Storage::disk('public')->exists($sourcePath)) {
                            continue;
                        }

                        $stillReferenced = Attachment::whereIn('file_path', [
                            $sourcePath,
                            'storage/' . $sourcePath,
                            '/' . $sourcePath,
                            '/storage/' . $sourcePath,
                        ])->exists();
                        if (!$stillReferenced) {
                            Storage::disk('public')->delete($sourcePath);
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('Unable to remove duplicate attachment file after guardian merge', [
                        'keep_attachment_id' => $duplicateFile['keep_attachment_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('--- Update success ---');
            $successMessage = $guardianMergeReport
                ? 'تم تحديث السجل ودمج ملفي المعيل بنجاح'
                : 'تم تحديث السجل والمرفقات بنجاح';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessage,
                    'merged' => (bool) $guardianMergeReport,
                    'keep_file_id_number' => $guardianMergeReport['keep_file'] ?? $data->file_id_number,
                    'redirect_url' => route('admin.records.management.edit', $data->id),
                    'warnings' => $guardianMergeReport['warnings'] ?? [],
                ]);
            }
            return redirect()->route('admin.records.management.edit', $data->id)
                             ->with('success', $successMessage);
        } catch (\Exception $e) {
            Log::error('Exception in update:', ['message'=>$e->getMessage(), 'trace'=>$e->getTraceAsString()]);
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'حدث خطأ أثناء تحديث السجل: ' . $e->getMessage()
                ], 500);
            }
            return redirect()->back()->withInput()->with('error', 'حدث خطأ أثناء تحديث السجل: ' . $e->getMessage());
        }
    }
    private function guardianMergeConflictPayload(Data $current, $duplicates, string $identity): array
    {
        $mergeService = app(\App\Services\GuardianDuplicateMergeService::class);
        $fileService = app(\App\Services\GuardianFileService::class);
        $files = collect([$current])->merge($duplicates)->map(function ($record) use ($current, $mergeService, $fileService) {
            $candidates = $fileService->fileCandidates((string) $record->file_id_number);

            return [
                'id' => (int) $record->id,
                'is_current' => $record->id === $current->id,
                'file_id_number' => (string) $record->file_id_number,
                'data_id_number' => (string) $record->data_id_number,
                'full_name' => trim(implode(' ', array_filter([
                    $record->data_first_name,
                    $record->data_father_name,
                    $record->data_grand_father_name,
                    $record->data_family_name,
                ]))),
                'phone' => $record->data_phone_number ? (string) $record->data_phone_number : null,
                'created_at' => $record->created_at?->toDateTimeString(),
                'source' => $record->data_user_insert_data,
                'counts' => $mergeService->countReferences($candidates),
            ];
        })->values();
        $expectedIds = $files->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        return [
            'success' => false,
            'code' => 'guardian_duplicate',
            'message' => 'رقم هوية المعيل مستخدم في ملف آخر. راجع البيانات واختر ما إذا كنت تريد دمج الملفين.',
            'identity' => $identity,
            'files' => $files->all(),
            'expected_record_ids' => $expectedIds,
        ];
    }

    /**
     * توجيه بيانات المعيل إلى السجل المدني: نموذج إضافة عند غيابه، وتسجيله القائم عند وجوده.
     * القراءة فقط هنا — الكتابة تبقى داخل نموذج السجل المدني بعد مراجعة المشرف.
     */
    public function guardianToCivilRegistry($id)
    {
        $data = Data::find($id);
        if (!$data) {
            return redirect()->back()->with('error', 'السجل غير موجود');
        }

        $identity = $this->normalizeIdentity($data->data_id_number);
        if (!preg_match('/^\d{1,20}$/', $identity)) {
            return redirect()->back()->with('error', 'رقم هوية المعيل غير صالح للإرسال إلى السجل المدني');
        }

        // الحقل الفارغ يبقى فارغاً: لا يخترع النموذج اسماً نيابة عن المشرف
        $maritalCode = \App\Support\GuardianRegistryPrefill::maritalCode(
            optional($data->maritalStatus)->CI_PERSONAL_CD
        );

        $prefill = array_filter([
            'CI_FIRST_ARB' => trim((string) $data->data_first_name),
            'CI_FATHER_ARB' => trim((string) $data->data_father_name),
            'CI_GRAND_FATHER_ARB' => trim((string) $data->data_grand_father_name),
            'CI_FAMILY_ARB' => trim((string) $data->data_family_name),
            'CI_BIRTH_DT' => $this->normalizeCivilDate($data->data_birth_date),
            'CI_SEX_CD' => in_array((int) $data->data_gender, [1, 2], true) ? (string) (int) $data->data_gender : null,
            'CI_PERSONAL_CD' => $maritalCode !== null ? (string) $maritalCode : null,
        ], static function ($value): bool {
            return $value !== null && $value !== '';
        });

        $person = DB::connection('civilregistry')->table('persons')
            ->where('CI_ID_NUM', (int) $identity)
            ->first();

        if ($person) {
            return redirect()
                ->route('civil-registry.edit', array_merge(['id' => $person->ID], $prefill));
        }

        return redirect()
            ->route('civil-registry.create', array_merge($prefill, ['CI_ID_NUM' => $identity]));
    }

    /**
     * معاينة ما سيحدث لمرفقات الفرد قبل حذفه: نفس قرار الحارس المستعمل في الحذف نفسه.
     */
    public function familyMemberDeletePreview($id)
    {
        $member = RePeople::find($id);
        if (!$member) {
            return response()->json(['success' => false, 'message' => 'فرد الأسرة غير موجود'], 404);
        }

        $identity = $this->normalizeIdentity($member->person_id);
        $attachments = $identity !== ''
            ? Attachment::where('person_identity_number', $member->person_id)->count()
            : 0;
        $reasons = $identity !== ''
            ? PersonReferenceGuard::protectReasons(
                $identity,
                trim((string) $member->registration_id),
                true,
                (int) $member->id
            )
            : [];

        return response()->json([
            'success' => true,
            'attachments' => $attachments,
            'keep_attachments' => $attachments > 0 && $reasons !== [],
            'reasons' => array_column($reasons, 'reason'),
            'files' => PersonReferenceGuard::referencedFiles($reasons),
        ]);
    }

    /**
     * حذف فرد الأسرة عبر AJAX
     */
    public function deleteFamilyMember(Request $request, $id)
    {
        try {
            Log::info("🗑️ Starting family member deletion for ID: {$id}");

            // حاول إيجاد العضو
            $member = RePeople::find($id);
            if (!$member) {
                Log::warning("⚠️ Family member not found", ['id' => $id]);
                // إذا لم يُعثر على العضو
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'فرد الأسرة غير موجود'
                    ], 404);
                }
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'فرد الأسرة غير موجود');
            }

            Log::info("👤 Family member found", [
                'person_id' => $member->person_id,
                'registration_id' => $member->registration_id
            ]);

            // المرفقات ملك الهوية لا صفّ الفرد: تبقى ما دامت الهوية تلعب دوراً في هذا الملف أو في غيره
            $identity = $this->normalizeIdentity($member->person_id);
            $memberFile = trim((string) $member->registration_id);
            $attachments = $identity !== ''
                ? Attachment::where('person_identity_number', $member->person_id)->get()
                : collect();
            $reasons = $identity !== ''
                ? PersonReferenceGuard::protectReasons($identity, $memberFile, true, (int) $member->id)
                : [];
            $keepAttachments = $attachments->isNotEmpty() && $reasons !== [];
            $keptPaths = [];
            $deletedFiles = 0;

            if ($attachments->isNotEmpty() && !$keepAttachments) {
                $candidates = $attachments
                    ->flatMap(fn ($attachment) => PersonReferenceGuard::candidatePaths($attachment))
                    ->unique()
                    ->values()
                    ->all();
                $keptPaths = PersonReferenceGuard::keptPaths($attachments->pluck('id')->all(), $candidates);
            }

            Log::info('Family member deletion attachment protection', [
                'member_id' => $member->id,
                'identity' => $identity,
                'file' => $memberFile,
                'attachments' => $attachments->count(),
                'kept' => $keepAttachments ? $attachments->count() : 0,
                'shared_paths_kept' => count($keptPaths),
                'reasons' => array_column($reasons, 'reason'),
            ]);

            DB::beginTransaction();

            if (!$keepAttachments && $attachments->isNotEmpty()) {
                Attachment::whereIn('id', $attachments->pluck('id')->all())->delete();
            }

            $member->delete();
            DB::commit();

            // الملفات بعد نجاح الكتابة في القاعدة، ولا يُزال مسارٌ يشير إليه صفٌّ باقٍ
            if (!$keepAttachments) {
                foreach ($attachments as $attachment) {
                    try {
                        foreach (PersonReferenceGuard::candidatePaths($attachment) as $path) {
                            if (in_array($path, $keptPaths, true)) {
                                continue;
                            }
                            if (Storage::disk('public')->exists($path)) {
                                Storage::disk('public')->delete($path);
                                $deletedFiles++;
                                break;
                            }
                        }
                    } catch (\Exception $e) {
                        Log::warning('Could not delete family member attachment file', [
                            'attachment_id' => $attachment->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                $memberFolderPath = 'uploads/' . $identity;
                try {
                    if ($identity !== '' && Storage::disk('public')->exists($memberFolderPath)
                        && empty(Storage::disk('public')->allFiles($memberFolderPath))) {
                        Storage::disk('public')->deleteDirectory($memberFolderPath);
                    }
                } catch (\Exception $e) {
                    Log::warning('Could not remove the emptied member folder', [
                        'folder' => $memberFolderPath,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $keptCount = $keepAttachments ? $attachments->count() : 0;
            $summary = 'تم حذف فرد الأسرة.';
            if ($keptCount > 0) {
                $summary .= ' حُفِظت '.$keptCount.' مرفقات لأن هويته '.PersonReferenceGuard::reasonSummary($reasons).'.';
            } elseif ($attachments->isNotEmpty()) {
                $summary .= ' حُذفت مرفقاته ('.$attachments->count().') لعدم ارتباط هويته بأي ملف آخر.';
            }

            // الرد بنجاح
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $summary,
                    'attachments_kept' => $keptCount,
                    'attachments_deleted' => $keepAttachments ? 0 : $attachments->count(),
                    'deleted_files' => $deletedFiles,
                    'reasons' => array_column($reasons, 'reason'),
                    'files' => PersonReferenceGuard::referencedFiles($reasons),
                ]);
            }
            return redirect()->back()
                ->with('success', $summary);

        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error("❌ Error deleting family member: " . $e->getMessage());
            Log::error("📍 Error trace: " . $e->getTraceAsString());

            // في حال حدوث استثناء أثناء الحذف
            $message = 'حدث خطأ أثناء حذف فرد الأسرة: ' . $e->getMessage();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message
                ], 500);
            }
            return redirect()->back()
                ->withInput()
                ->with('error', $message);
        }
    }
    /**
     * البحث عن معيل برقم الهوية لعرض اسمه قبل نقل فرد الأسرة
     */
    public function lookupGuardian(Request $request)
    {
        $identity = $this->normalizeIdentity($request->input('identity'));

        if (strlen($identity) < 6) {
            return response()->json([
                'success' => false,
                'message' => 'أدخل رقم هوية صحيح للمعيل'
            ], 422);
        }

        $guardians = Data::where('data_id_number', (int) $identity)
            ->get(['id', 'file_id_number', 'data_first_name', 'data_father_name', 'data_grand_father_name', 'data_family_name']);

        if ($guardians->count() > 1) {
            return response()->json([
                'success' => true,
                'status' => 'duplicate',
                'message' => 'رقم الهوية مرتبط بأكثر من ملف، لا يمكن النقل تلقائياً.',
                'files' => $guardians->map(function ($guardian) {
                    return [
                        'file_id_number' => str_pad($guardian->file_id_number, 6, '0', STR_PAD_LEFT),
                        'name' => $this->guardianFullName($guardian),
                    ];
                })->values(),
            ]);
        }

        if ($guardians->count() === 1) {
            $guardian = $guardians->first();

            return response()->json([
                'success' => true,
                'status' => 'found',
                'guardian' => [
                    'name' => $this->guardianFullName($guardian),
                    'file_id_number' => str_pad($guardian->file_id_number, 6, '0', STR_PAD_LEFT),
                ],
            ]);
        }

        $civil = $this->findCivilRegistryPerson($identity);

        return response()->json([
            'success' => true,
            'status' => 'not_found',
            'guardian' => null,
            'civil' => $civil ? [
                'first_name' => (string) ($civil->CI_FIRST_ARB ?? ''),
                'father_name' => (string) ($civil->CI_FATHER_ARB ?? ''),
                'grand_father_name' => (string) ($civil->CI_GRAND_FATHER_ARB ?? ''),
                'family_name' => (string) ($civil->CI_FAMILY_ARB ?? ''),
                'full_name' => trim(implode(' ', array_filter([
                    (string) ($civil->CI_FIRST_ARB ?? ''),
                    (string) ($civil->CI_FATHER_ARB ?? ''),
                    (string) ($civil->CI_GRAND_FATHER_ARB ?? ''),
                    (string) ($civil->CI_FAMILY_ARB ?? ''),
                ]))),
            ] : null,
        ]);
    }

    /**
     * نقل فرد الأسرة إلى ملف معيل آخر (وإنشاء سجل المعيل عند الحاجة)
     */
    public function transferFamilyMember(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'member_id' => 'required|integer|exists:re_people,id',
            'guardian_identity' => 'required|string|max:20',
            'create_guardian' => 'nullable|boolean',
            'first_name' => 'nullable|string|max:255',
            'father_name' => 'nullable|string|max:255',
            'grand_father_name' => 'nullable|string|max:255',
            'family_name' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|in:1,2',
        ], [
            'member_id.required' => 'فرد الأسرة مطلوب',
            'member_id.exists' => 'فرد الأسرة غير موجود',
            'guardian_identity.required' => 'رقم هوية المعيل مطلوب',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $identity = $this->normalizeIdentity($request->input('guardian_identity'));

        if (strlen($identity) < 6) {
            return response()->json([
                'success' => false,
                'message' => 'أدخل رقم هوية صحيح للمعيل'
            ], 422);
        }

        try {
            $result = DB::transaction(function () use ($request, $identity) {
                $member = RePeople::whereKey($request->input('member_id'))->lockForUpdate()->first();

                if (!$member) {
                    throw new \RuntimeException('فرد الأسرة غير موجود');
                }

                $source = Data::where('file_id_number', (int) $member->registration_id)->lockForUpdate()->first();

                if (!$source) {
                    throw new \RuntimeException('ملف المعيل الحالي غير موجود');
                }

                $targets = Data::where('data_id_number', (int) $identity)->lockForUpdate()->get();

                if ($targets->count() > 1) {
                    $files = $targets
                        ->map(fn ($target) => str_pad($target->file_id_number, 6, '0', STR_PAD_LEFT))
                        ->implode('، ');
                    throw new \RuntimeException('رقم الهوية مرتبط بأكثر من ملف (' . $files . ')، لا يمكن النقل تلقائياً.');
                }

                $target = $targets->first();
                $created = false;

                if (!$target) {
                    if (!$request->boolean('create_guardian')) {
                        throw new \RuntimeException('المعيل غير موجود، يلزم تأكيد إنشاء سجل جديد أولاً');
                    }

                    $civil = $this->findCivilRegistryPerson($identity);

                    $firstName = trim((string) ($request->input('first_name') ?: ($civil->CI_FIRST_ARB ?? '')));
                    $fatherName = trim((string) ($request->input('father_name') ?: ($civil->CI_FATHER_ARB ?? '')));
                    $grandFatherName = trim((string) ($request->input('grand_father_name') ?: ($civil->CI_GRAND_FATHER_ARB ?? '')));
                    $familyName = trim((string) ($request->input('family_name') ?: ($civil->CI_FAMILY_ARB ?? '')));

                    if ($firstName === '' || $familyName === '') {
                        throw new \RuntimeException('يلزم إدخال الاسم الأول واسم العائلة للمعيل الجديد');
                    }

                    $birthDate = $request->input('birth_date')
                        ?: $this->normalizeCivilDate($civil ? ($civil->CI_BIRTH_DT ?? null) : null)
                        ?: $source->data_birth_date;

                    $gender = (int) $request->input('gender')
                        ?: $this->mapCivilGender($civil ? ($civil->CI_SEX_CD ?? null) : null)
                        ?: (int) $source->data_gender;

                    $fileCode = generateUniqueReservedCode('data', 'file_id_number');

                    if (!$fileCode) {
                        throw new \RuntimeException('تعذر توليد رقم ملف جديد، حاول مرة أخرى');
                    }

                    $target = Data::forceCreate([
                        'file_id_number' => $fileCode,
                        'data_section_id' => $source->data_section_id,
                        'data_id_number' => (int) $identity,
                        'data_first_name' => $firstName,
                        'data_father_name' => $fatherName !== '' ? $fatherName : $firstName,
                        'data_grand_father_name' => $grandFatherName !== '' ? $grandFatherName : ($fatherName !== '' ? $fatherName : $firstName),
                        'data_family_name' => $familyName,
                        'data_relationship' => $source->data_relationship,
                        'data_birth_date' => $birthDate,
                        'data_gender' => in_array($gender, [1, 2], true) ? $gender : 1,
                        'data_phone_number' => 0,
                        'data_alt_phone_number' => 0,
                        'data_number_of_individuals' => 0,
                        'data_marital_status' => $source->data_marital_status,
                        'data_academic_qualification' => $source->data_academic_qualification,
                        'data_displacement_status' => $source->data_displacement_status,
                        'data_address_before_displacement' => '',
                        'data_current_address' => '',
                        'data_city' => $source->data_city,
                        'data_province' => $source->data_province,
                        'data_health_status' => $source->data_health_status,
                        'data_description_needs' => '',
                        'data_number_mail' => 0,
                        'data_number_female' => 0,
                        'data_number_of_individuals_with_chronic_diseases' => 0,
                        'data_number_of_people_with_special_needs' => 0,
                        'data_employment_status_breadwinner' => $source->data_employment_status_breadwinner,
                        'data_housing_status' => $source->data_housing_status,
                        'data_current_housing_type' => $source->data_current_housing_type,
                        'data_user_insert_data' => optional(auth()->user())->name ?? 'admin',
                        'data_request_status' => $source->data_request_status,
                        // سجل منشأ تلقائياً بفعل النقل: بلا تاريخ إضافة/تحديث حتى لا يُحتسب كسجل جديد
                        'created_at' => null,
                        'updated_at' => null,
                    ]);

                    markCodeAsUsed($fileCode);
                    $created = true;
                }

                // النقل ينقل الرابط فقط (registration_id) — التفاصيل في الخدمة المشتركة
                $moved = app(\App\Services\FamilyMemberTransferService::class)
                    ->moveMemberToGuardian($member, $target);

                Log::info('نقل فرد الأسرة إلى معيل آخر', [
                    'member_id' => $moved['member_id'],
                    'person_id' => $moved['person_id'],
                    'from_file' => $moved['from_file'],
                    'to_file' => $moved['to_file'],
                    'guardian_created' => $created,
                    'user_id' => auth()->id(),
                ]);

                return [
                    'member_id' => $moved['member_id'],
                    'guardian_file_id' => $moved['to_file'],
                    'guardian_name' => $this->guardianFullName($target),
                    'created' => $created,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'تم نقل الفرد بنجاح',
                'data' => $result,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 422);
        } catch (\Throwable $e) {
            Log::error('خطأ في نقل فرد الأسرة: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء نقل الفرد: ' . $e->getMessage()
            ], 500);
        }
    }

    private function normalizeIdentity($value): string
    {
        return (string) preg_replace('/\D+/', '', (string) $value);
    }

    private function guardianFullName($guardian): string
    {
        return trim(implode(' ', array_filter([
            (string) ($guardian->data_first_name ?? ''),
            (string) ($guardian->data_father_name ?? ''),
            (string) ($guardian->data_grand_father_name ?? ''),
            (string) ($guardian->data_family_name ?? ''),
        ], fn ($part) => $part !== '')));
    }

    private function findCivilRegistryPerson(string $identity)
    {
        try {
            $service = app(CivilRegistryScoutSearchService::class);
            $result = $service->searchByIdNumber($identity);
            $person = $result['data'][0] ?? null;

            if (!$person && $identity !== ltrim($identity, '0')) {
                $result = $service->searchByIdNumber(ltrim($identity, '0'));
                $person = $result['data'][0] ?? null;
            }

            return $person;
        } catch (\Throwable $e) {
            Log::warning('تعذر البحث في السجل المدني: ' . $e->getMessage());

            return null;
        }
    }

    private function normalizeCivilDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            $value = trim((string) $value);

            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
                return \Carbon\Carbon::createFromFormat('d/m/Y', $value)->format('Y-m-d');
            }

            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function mapCivilGender($value): ?int
    {
        $value = strtoupper(trim((string) $value));

        if (in_array($value, ['1', 'M', 'MALE', 'ذكر'], true)) {
            return 1;
        }

        if (in_array($value, ['2', 'F', 'FEMALE', 'أنثى'], true)) {
            return 2;
        }

        return null;
    }

    /**
     * حذف مرفق عبر AJAX
     */
    public function deleteAttachment(Request $request, $id)
    {
        try {
            $attachment = \App\Models\Attachment::find($id);
            if (!$attachment) {
                return response()->json([
                    'success' => false,
                    'message' => 'المرفق غير موجود'
                ], 404);
            }

            // حذف الملف من التخزين إذا كان موجوداً
            // تأكد أن المسار يبدأ بـ uploads أو attachments حسب تخزينك
            $storagePath = str_replace('storage/', '', $attachment->file_path);
            if ($storagePath && Storage::disk('public')->exists($storagePath)) {
                Storage::disk('public')->delete($storagePath);
            }

            $attachment->delete();

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء حذف المرفق: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * تحسين مستند المرفق: يستبدل الملف نفسه في مكانه دون إنشاء نسخة جديدة.
     */
    public function enhanceAttachment($id)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('تعديل سجل')) {
            return response()->json(['success' => false, 'status' => 'forbidden', 'message' => 'غير مصرح لك بتحسين المرفقات.'], 403);
        }

        $result = app(\App\Services\DocumentEnhancementService::class)->requestEnhancement((int) $id);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * حالة تحسين المرفق لمتابعة إتمام المهمة من الواجهة.
     */
    public function enhancementStatus($id)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('تعديل سجل')) {
            return response()->json(['success' => false, 'status' => 'forbidden', 'message' => 'غير مصرح لك بعرض حالة التحسين.'], 403);
        }

        $status = app(\App\Services\DocumentEnhancementService::class)->status((int) $id);
        if ($status === null) {
            return response()->json(['success' => false, 'status' => 'missing', 'message' => 'المرفق غير موجود.'], 404);
        }

        return response()->json($status + [
            'success' => true,
            'file_url' => route('admin.file.show', ['filename' => $status['file_name']]),
            'version' => now()->getTimestampMs(),
        ]);
    }

    /**
     * تدوير صورة المرفق 90° مع عقارب الساعة وحفظها فوق الملف الأصلي.
     */
    public function rotateAttachment($id)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('تعديل سجل')) {
            return response()->json(['success' => false, 'status' => 'forbidden', 'message' => 'غير مصرح لك بتدوير المرفقات.'], 403);
        }

        $result = app(\App\Services\AttachmentRotationService::class)->rotate((int) $id);

        return response()->json($result + ['version' => now()->getTimestampMs()], $result['success'] ? 200 : 422);
    }

    public function delete($id)
    {
        try {
            $record = \App\Models\Data::findOrFail($id);
            $fileIdNumber = (string) $record->file_id_number;
            $personIdentityNumbers = collect([$record->data_id_number])
                ->merge(\App\Models\RePeople::where('registration_id', $fileIdNumber)->pluck('person_id'));
            $deadRecords = \App\Models\DeadPepole::where('re_file_id', $fileIdNumber)->get();
            foreach ($deadRecords as $dead) {
                $personIdentityNumbers->push($dead->father_id, $dead->mother_id);
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('additional_deceased')) {
                $personIdentityNumbers = $personIdentityNumbers->merge(
                    \App\Models\AdditionalDeceased::where('re_file_id', $fileIdNumber)->pluck('person_id')
                );
            }

            $personIdentityNumbers = $personIdentityNumbers
                ->map(fn ($identity) => trim((string) $identity))
                ->filter(fn ($identity) => preg_match('/^\d+$/', $identity))
                ->unique()
                ->values();

            // نفس القرار المستعمل في حذف فرد الأسرة، بلا حساب أدوار الملف المحذوف نفسه
            $protectedIdentities = $personIdentityNumbers->filter(function ($identity) use ($fileIdNumber) {
                return PersonReferenceGuard::protectReasons((string) $identity, $fileIdNumber, false) !== [];
            })->values()->all();

            $attachmentIdentities = $personIdentityNumbers
                ->push($fileIdNumber)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $attachments = collect();
            if (!empty($attachmentIdentities)) {
                $attachments = Attachment::whereIn('person_identity_number', $attachmentIdentities)->get();
            }

            $attachments = $attachments->merge(
                Attachment::where(function ($query) use ($fileIdNumber) {
                    $query->where('file_path', 'LIKE', "%/uploads/{$fileIdNumber}/%")
                        ->orWhere('file_path', 'LIKE', "uploads/{$fileIdNumber}/%")
                        ->orWhere('file_path', 'LIKE', "%/attachments/{$fileIdNumber}/%")
                        ->orWhere('file_path', 'LIKE', "attachments/{$fileIdNumber}/%")
                        ->orWhere('stored_file_name', 'LIKE', "%_{$fileIdNumber}_%");
                })->get()
            )->unique('id')->values();

            [$protectedAttachments, $attachmentsToDelete] = $attachments->partition(
                fn ($attachment) => in_array((string) $attachment->person_identity_number, $protectedIdentities, true)
            );

            Log::info('Record deletion attachment protection', [
                'record_id' => $record->id,
                'file_id' => $fileIdNumber,
                'protected_identities' => $protectedIdentities,
                'protected_attachments' => $protectedAttachments->count(),
                'deletable_attachments' => $attachmentsToDelete->count(),
            ]);

            // حساب المسارات المحفوظة قبل الكتابة، والحذف الفعلي للنسخ بعد نجاحها
            $attachmentIdsToDelete = $attachmentsToDelete->pluck('id')->all();
            $candidatePaths = $attachmentsToDelete
                ->flatMap(fn ($attachment) => PersonReferenceGuard::candidatePaths($attachment, ['uploads/' . $fileIdNumber]))
                ->unique()
                ->values()
                ->all();
            $keptPaths = PersonReferenceGuard::keptPaths($attachmentIdsToDelete, $candidatePaths);
            $deletedFiles = 0;
            $failedFiles = 0;

            DB::beginTransaction();

            if (!empty($attachmentIdsToDelete)) {
                Attachment::whereIn('id', $attachmentIdsToDelete)->delete();
            }

            \App\Models\RePeople::where('registration_id', $fileIdNumber)->delete();
            \App\Models\DeadPepole::where('re_file_id', $fileIdNumber)->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('additional_deceased')) {
                \App\Models\AdditionalDeceased::where('re_file_id', $fileIdNumber)->delete();
            }
            DB::table('portal_general_registration_field_values')
                ->where('file_id_number', $fileIdNumber)
                ->delete();
            $record->delete();

            DB::commit();

            foreach ($attachmentsToDelete as $attachment) {
                try {
                    $fileDeleted = false;
                    foreach (PersonReferenceGuard::candidatePaths($attachment, ['uploads/' . $fileIdNumber]) as $path) {
                        if (in_array($path, $keptPaths, true)) {
                            Log::info('Preserving shared attachment file during record deletion', [
                                'attachment_id' => $attachment->id,
                                'path' => $path,
                            ]);
                            continue;
                        }

                        if (Storage::disk('public')->exists($path)) {
                            Storage::disk('public')->delete($path);
                            $deletedFiles++;
                            $fileDeleted = true;
                            break;
                        }
                    }

                    if (!$fileDeleted) {
                        $failedFiles++;
                    }
                } catch (\Exception $e) {
                    $failedFiles++;
                    Log::error('Error deleting attachment file during record deletion', [
                        'attachment_id' => $attachment->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $mainFolderPath = 'uploads/' . $fileIdNumber;
            if (Storage::disk('public')->exists($mainFolderPath)
                && empty(Storage::disk('public')->allFiles($mainFolderPath))) {
                Storage::disk('public')->deleteDirectory($mainFolderPath);
            }

            $message = "تم حذف السجل والبيانات المرتبطة به. تم حذف {$deletedFiles} ملف من التخزين.";
            if ($protectedAttachments->isNotEmpty()) {
                $message .= ' تم الحفاظ على ' . $protectedAttachments->count() . ' مرفق مرتبط بأشخاص موجودين في ملفات أخرى.';
            }

            return redirect()->route('admin.records.management')->with('success', $message);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('Error during record deletion', [
                'record_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('admin.records.management')
                ->with('error', 'حدث خطأ أثناء حذف السجل: ' . $e->getMessage());
        }
    }

    /**
     * AJAX: جلب سجلات موظف مع pagination
     */
    public function ajaxAdminRecords($adminId)
    {
        $admin = \App\Models\User::findOrFail($adminId);
        $perPage = 15;
        $page = request('page', 1);
        $records = \App\Models\Data::where('data_user_insert_data', $admin->name)
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        // بناء جدول HTML
        if ($records->count()) {
            $html = view('admin.dashboard.component._admin_records_table', [
                'records' => $records,
                'admin' => $admin
            ])->render();
            return response()->json(['success' => true, 'html' => $html]);
        } else {
            return response()->json(['success' => false, 'message' => 'لا توجد سجلات مدخلة لهذا الموظف.']);
        }
    }

    /**
     * AJAX: جلب الحسابات البنكية لشخص معين بناءً على رقم هوية المعيل
     */
    public function getBankAccounts(Request $request)
    {
        try {
            $guardianIdentity = $request->input('guardian_identity');

            if (!$guardianIdentity) {
                return response()->json([
                    'success' => false,
                    'message' => 'رقم هوية المعيل مطلوب'
                ], 400);
            }

            // البحث عن file_id_number من جدول data باستخدام identity_number
            $guardianFileId = Data::where('data_id_number', $guardianIdentity)
                                 ->value('file_id_number');

            if (!$guardianFileId) {
                // محاولة أخيرة: البحث في جدول data باستخدام file_id_number مباشرة
                $existsInData = Data::where('file_id_number', $guardianIdentity)->exists();
                if ($existsInData) {
                    $guardianFileId = $guardianIdentity;
                }
            }

            // 🆕 إذا لم نجد في data، نبحث في dead_people (للمتوفين)
            if (!$guardianFileId) {
                $deadPeopleRecord = DB::table('dead_people')
                    ->where('father_id', $guardianIdentity)
                    ->orWhere('mother_id', $guardianIdentity)
                    ->first();

                if ($deadPeopleRecord) {
                    $guardianFileId = $deadPeopleRecord->re_file_id;
                    Log::info('🏦 تم العثور على file_id من dead_people', [
                        'guardian_identity' => $guardianIdentity,
                        'guardian_file_id' => $guardianFileId
                    ]);
                }
            }

            // 🆕 محاولة إضافية: البحث مباشرة في guardian_bank_accounts باستخدام re_id_number
            if (!$guardianFileId) {
                $directAccount = GuardianBankAccount::where('re_id_number', $guardianIdentity)->first();
                if ($directAccount) {
                    $guardianFileId = $directAccount->guardian_registration;
                    Log::info('🏦 تم العثور على file_id من guardian_bank_accounts مباشرة', [
                        'guardian_identity' => $guardianIdentity,
                        'guardian_file_id' => $guardianFileId
                    ]);
                }
            }

            if (!$guardianFileId) {
                return response()->json([
                    'success' => true,
                    'accounts' => [],
                    'message' => 'لا توجد حسابات بنكية'
                ]);
            }

            // جلب الحسابات البنكية
            $bankAccounts = GuardianBankAccount::with('bank')
                ->where('guardian_registration', $guardianFileId)
                ->get();

            Log::info('🏦 تم جلب الحسابات البنكية', [
                'guardian_identity' => $guardianIdentity,
                'guardian_file_id' => $guardianFileId,
                'accounts_count' => $bankAccounts->count()
            ]);

            return response()->json([
                'success' => true,
                'accounts' => $bankAccounts,
                'guardian_file_id' => $guardianFileId
            ]);

        } catch (\Exception $e) {
            Log::error('❌ خطأ في جلب الحسابات البنكية:', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء جلب الحسابات البنكية'
            ], 500);
        }
    }

    /**
     * جلب الحسابات البنكية باستخدام رقم الملف مباشرة (file_id)
     */
    public function getBankAccountsByFileId(Request $request)
    {
        try {
            $fileId = $request->input('file_id');

            if (!$fileId) {
                return response()->json([
                    'success' => false,
                    'message' => 'رقم الملف مطلوب'
                ], 400);
            }

            // جلب الحسابات البنكية مباشرة باستخدام file_id
            $bankAccounts = GuardianBankAccount::with('bank')
                ->where('guardian_registration', $fileId)
                ->get();

            Log::info('🏦 تم جلب الحسابات البنكية برقم الملف', [
                'file_id' => $fileId,
                'accounts_count' => $bankAccounts->count()
            ]);

            return response()->json([
                'success' => true,
                'accounts' => $bankAccounts,
                'guardian_file_id' => $fileId
            ]);

        } catch (\Exception $e) {
            Log::error('❌ خطأ في جلب الحسابات البنكية برقم الملف:', [
                'message' => $e->getMessage(),
                'line' => $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء جلب الحسابات البنكية'
            ], 500);
        }
    }

    /**
     * اعتماد حساب بنكي معين للمعيل
     */
    public function approveBankAccount(Request $request)
    {
        try {
            $accountId = $request->input('account_id');
            $guardianFileId = $request->input('guardian_file_id');

            if (!$accountId) {
                return response()->json([
                    'success' => false,
                    'message' => 'معرف الحساب البنكي مطلوب'
                ], 400);
            }

            // جلب الحساب المطلوب اعتماده
            $account = GuardianBankAccount::findOrFail($accountId);

            // إلغاء اعتماد جميع الحسابات الأخرى لنفس المعيل
            GuardianBankAccount::where('guardian_registration', $account->guardian_registration)
                ->where('id', '!=', $accountId)
                ->update(['check_account' => 0]);

            // اعتماد الحساب المحدد
            $account->check_account = 1;
            $account->save();

            Log::info('✅ تم اعتماد الحساب البنكي', [
                'account_id' => $accountId,
                'guardian_registration' => $account->guardian_registration,
                'user_id' => auth()->id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم اعتماد الحساب البنكي بنجاح',
                'account_id' => $accountId
            ]);

        } catch (\Exception $e) {
            Log::error('❌ خطأ في اعتماد الحساب البنكي:', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'account_id' => $request->input('account_id')
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء اعتماد الحساب البنكي'
            ], 500);
        }
    }

    /**
     * بناء شخص غير فرد أسرة (معيل/أب/أم/متوفى إضافي) بنفس شكل الفرد ليقرأه قالب التقرير
     */
    private function buildExportPerson(string $personType, Data $data, $deadPeople, $additionalId): ?object
    {
        if ($personType === 'guardian') {
            $person = (object) [
                'id' => 'guardian_' . $data->id,
                'first_name' => $data->data_first_name,
                'second_name' => $data->data_father_name,
                'third_name' => $data->data_grand_father_name,
                'last_name' => $data->data_family_name,
                'person_id' => $data->data_id_number,
                'person_birth_date' => $data->data_birth_date,
                'person_gender' => $data->data_gender,
                'healthStatus' => $data->healthStatus,
                'acadimic_degree' => optional($data->academicQualification)->description,
                'attachments' => $data->attachments ?? collect(),
            ];
        } elseif (in_array($personType, ['father', 'mother'], true)) {
            if (!$deadPeople) {
                return null;
            }

            $person = (object) [
                'id' => $personType . '_' . $data->id,
                'first_name' => $deadPeople->{$personType . '_first_name'},
                'second_name' => $deadPeople->{$personType . '_second_name'},
                'third_name' => $deadPeople->{$personType . '_third_name'},
                'last_name' => $deadPeople->{$personType . '_last_name'},
                'person_id' => $deadPeople->{$personType . '_id'},
                'person_birth_date' => null,
                'person_gender' => $personType === 'father' ? 1 : 2,
                'healthStatus' => null,
                'acadimic_degree' => null,
                'attachments' => collect(),
            ];
        } elseif ($personType === 'additional_deceased') {
            $deceased = \App\Models\AdditionalDeceased::where('re_file_id', $data->file_id_number)
                ->where('id', $additionalId)
                ->first();

            if (!$deceased) {
                return null;
            }

            $person = (object) [
                'id' => 'ad_' . $deceased->id,
                'first_name' => $deceased->first_name,
                'second_name' => $deceased->second_name,
                'third_name' => $deceased->third_name,
                'last_name' => $deceased->last_name,
                'person_id' => $deceased->person_id,
                'person_birth_date' => null,
                'person_gender' => null,
                'healthStatus' => null,
                'acadimic_degree' => null,
                'attachments' => collect(),
            ];
        } else {
            return null;
        }

        if (trim((string) $person->person_id) === '') {
            return null;
        }

        if ($personType !== 'guardian') {
            $person->attachments = \App\Models\Attachment::where('person_identity_number', $person->person_id)->get();
        }

        $person->is_sponsored = \App\Models\Sponsorship::where('identity_number', $person->person_id)->exists();

        return $person;
    }

    /**
     * بدء بناء «تقرير العائلة» في الخلفية — يرد خلال أقل من ثانية.
     *
     * البناء كان يحدث داخل الطلب نفسه (4–7 ثوانٍ + ~11 ميغابايت)، فيبقى التبويب
     * فارغاً عبر Cloudflare حتى يظن الموظف أن الزر لا يعمل.
     */
    public function startFamilyReportExport(Request $request, $id)
    {
        $recordId = (int) $id;
        if (!Data::where('id', $recordId)->exists()) {
            abort(404, 'السجل غير موجود');
        }

        $params = FamilyReportExport::paramsFrom($request->all());
        $statusKey = FamilyReportExport::statusKey($recordId, $params);
        $userId = (int) $request->user()->id;

        $existing = ExportStatus::get($statusKey);
        if ($existing && in_array($existing['stage'] ?? '', [ExportStatus::STAGE_QUEUED, ExportStatus::STAGE_RUNNING], true)) {
            return response()->json([
                'success'    => false,
                'message'    => 'يوجد بناء تقرير جارٍ لهذا الشخص بالفعل.',
                'status_key' => $statusKey,
                'status'     => $existing['stage'],
            ], 409);
        }

        FamilyReportExport::prune(6 * 3600);

        ExportStatus::start($statusKey, [
            'label'     => 'تقرير عائلة',
            'message'   => 'في انتظار عامل الطابور...',
            'total'     => 1,
            'user_id'   => $userId,
            'record_id' => $recordId,
        ]);

        GenerateFamilyReportPdfJob::dispatch($recordId, $params, $statusKey, $userId);

        return response()->json([
            'success'    => true,
            'message'    => 'تم بدء بناء التقرير في الخلفية',
            'status_key' => $statusKey,
            'status'     => ExportStatus::STAGE_QUEUED,
        ]);
    }

    /**
     * حالة بناء تقرير (تستطلعها الواجهة كل ثانيتين).
     */
    public function familyReportExportStatus(Request $request)
    {
        $statusKey = (string) $request->query('key', '');
        if (!FamilyReportExport::isValidStatusKey($statusKey)) {
            return response()->json(['success' => false, 'message' => 'مفتاح حالة غير صالح'], 400);
        }

        $status = ExportStatus::get($statusKey);
        if (!$status) {
            return response()->json([
                'success' => false,
                'message' => 'لا يوجد بناء تقرير لهذا المفتاح',
                'status'  => null,
            ], 404);
        }

        return response()->json([
            'success'       => true,
            'status_key'    => $statusKey,
            'status'        => $status,
            // الرابط يُبنى من طلب الموظف الحالي لا من APP_URL المخزن، لأن بعض الموظفين
            // يستخدمون النطاق الآخر (reem.org.ps) وجلساتهم لا تُقبل على النطاق المخزن.
            'download_url'  => ($status['stage'] ?? '') === ExportStatus::STAGE_COMPLETED
                ? FamilyReportExport::downloadUrl($statusKey)
                : null,
        ]);
    }

    /**
     * تنزيل التقرير الجاهز — الملف ملك الموظف الذي بدأ البناء فقط.
     */
    public function downloadFamilyReportExport(Request $request)
    {
        $statusKey = (string) $request->query('key', '');
        if (!FamilyReportExport::isValidStatusKey($statusKey)) {
            abort(400, 'مفتاح حالة غير صالح');
        }

        $status = ExportStatus::get($statusKey);
        if (!$status) {
            abort(404, 'الملف غير موجود أو انتهت صلاحيته');
        }

        if (($status['stage'] ?? '') !== ExportStatus::STAGE_COMPLETED) {
            abort(409, 'التقرير لم يكتمل بعد');
        }

        if ((int) ($status['user_id'] ?? 0) !== (int) $request->user()->id) {
            abort(403, 'لا يمكن تنزيل تقرير بدأه موظف آخر');
        }

        $path = FamilyReportExport::pathFor($statusKey);
        if (!is_file($path)) {
            abort(404, 'الملف غير موجود أو انتهت صلاحيته');
        }

        $safeName = preg_replace('/[^\w.\-]/', '_', (string) ($status['download_name'] ?? basename($path)));

        return response()->download($path, $safeName, ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    /**
     * تصدير تقرير الأسرة بصيغة PDF
     */
    public function exportFamilyReport($id, Request $request)
    {
        $engine = strtolower((string) $request->query('engine', 'chromium'));
        if (!in_array($engine, ['snappy', 'chromium'], true)) {
            $engine = 'chromium';
        }

        // جلب معرف الفرد المحدد
        $memberId = $request->query('member_id');

        // جلب معرف الجمعية إن وجد
        $sponsorId = $request->query('sponsor_id');

        // تحميل تصميم التقرير للجمعية إن وجد
        $reportDesign = null;
        if ($sponsorId) {
            $reportDesign = \App\Models\SponsorReportDesign::where('sponsor_id', $sponsorId)->first();
        }

        // جلب البيانات الأساسية للمعيل
        $data = Data::with([
            'section',
            'requestStatus',
            'categoryOfRelation',
            'healthStatus',
            'academicQualification',
            'city',
            'province',
            'attachments',
            'rePeople.healthStatus',
            'rePeople.academicDegree',
            'rePeople.guaranteeType',
            'rePeople.sponsorshipStatus',
            'rePeople.attachments',
        ])->findOrFail($id);

        // جلب أفراد الأسرة
        $allFamilyMembers = $data->rePeople;

        // جلب بيانات المتوفين (الأب/الأم) مع أسباب الوفاة
        $deadPeople = \App\Models\DeadPepole::with(['fatherDeathReason', 'motherDeathReason'])
            ->where('re_file_id', $data->file_id_number)
            ->first();

        $personType = (string) $request->query('person_type', 'family_member');
        $nonMemberTypes = ['guardian', 'father', 'mother', 'additional_deceased'];
        $isNonMemberExport = in_array($personType, $nonMemberTypes, true);

        if ($isNonMemberExport) {
            // هوية الشخص تُؤخذ من السجل نفسه لا من الرابط، فلا يمكن تصدير شخص من ملف آخر
            $selectedMember = $this->buildExportPerson($personType, $data, $deadPeople, $request->query('additional_id'));

            if (!$selectedMember) {
                abort(404, 'الشخص المحدد غير موجود في هذا الملف أو لا يملك رقم هوية');
            }

            // لا يُضاف الشخص إلى قائمة الأفراد حتى يبقى «عدد من يعيلهم» صحيحاً
            $familyMembers = $allFamilyMembers;
        } else {
            // البحث عن الفرد المحدد
            $selectedMember = $allFamilyMembers->firstWhere('id', $memberId);

            if (!$selectedMember) {
                abort(404, 'الفرد المحدد غير موجود');
            }

            // ترتيب الأفراد: الفرد المحدد أولاً، ثم الباقي
            $familyMembers = collect([$selectedMember])->merge(
                $allFamilyMembers->filter(function($member) use ($memberId) {
                    return $member->id != $memberId;
                })
            );
        }

        // حساب عدد الأفراد الذين يعيلهم المعيل عندما تكون القيمة غير متوفرة
        // يتضمن العدد اليتيم الأساسي والموجودين في جدول الإخوة المعروض
        $computedDependents = $familyMembers->count();

        // التحقق من حالة الكفالة لكل فرد
        foreach ($familyMembers as $member) {
            $hasSponsorship = \App\Models\Sponsorship::where('identity_number', $member->person_id)->exists();
            $member->is_sponsored = $hasSponsorship;
        }

        // جلب حالة كفالة المعيل
        $guardianHasSponsorship = \App\Models\Sponsorship::where('identity_number', $data->data_id_number)->exists();
        $data->is_sponsored = $guardianHasSponsorship;

        // يُستبعد الشخص المُصدَّر من الإخوة بالمعرّف أو بالهوية (قد يكون المعيل/المتوفى مدرجاً ضمن الأفراد أيضاً)
        $siblingMembers = $familyMembers->filter(function ($member) use ($selectedMember) {
            return $member->id != $selectedMember->id
                && (string) $member->person_id !== (string) $selectedMember->person_id;
        })->values();

        // جلب بيانات الأم الحية من portal_general_registration_field_values (عند توفرها فقط)
        $liveMother = null;
        $motherStatus = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $data->file_id_number)
            ->where('field_key', 'field_mother_status')
            ->value('field_value');

        $deadMotherId = $deadPeople?->mother_id;
        if (!$deadMotherId && in_array(trim((string) $motherStatus), ['حية', 'على قيد الحياة'], true)) {
            $livingMotherFields = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $data->file_id_number)
                ->whereIn('field_key', [
                    'field_living_mother_id',
                    'field_living_mother_first_name',
                    'field_living_mother_second_name',
                    'field_living_mother_third_name',
                    'field_living_mother_last_name',
                    'field_living_mother_birth_date',
                    'field_living_mother_health_status',
                    'field_living_mother_phone',
                ])
                ->get()
                ->keyBy('field_key');

            if ($livingMotherFields->isNotEmpty()) {
                $liveMother = (object) [
                    'person_id' => $livingMotherFields->get('field_living_mother_id')?->field_value,
                    'first_name' => $livingMotherFields->get('field_living_mother_first_name')?->field_value,
                    'second_name' => $livingMotherFields->get('field_living_mother_second_name')?->field_value,
                    'third_name' => $livingMotherFields->get('field_living_mother_third_name')?->field_value,
                    'last_name' => $livingMotherFields->get('field_living_mother_last_name')?->field_value,
                    'person_birth_date' => $livingMotherFields->get('field_living_mother_birth_date')?->field_value,
                    'phone' => $livingMotherFields->get('field_living_mother_phone')?->field_value,
                    'health_status' => $livingMotherFields->get('field_living_mother_health_status')?->field_value,
                ];
            }
        }

        // جلب جميع صور الملف من المرفقات
        $allAttachments = collect();

        // إضافة مرفقات المعيل
        if ($data->attachments) {
            $allAttachments = $allAttachments->merge($data->attachments);
        }

        // إضافة مرفقات أفراد الأسرة
        foreach ($familyMembers as $member) {
            if ($member->attachments) {
                $allAttachments = $allAttachments->merge($member->attachments);
            }
        }

        // إضافة مرفقات الأب/الأم المتوفيين إن وجدت
        if ($deadPeople) {
            $deceasedIdentityNumbers = collect([
                $deadPeople->father_id,
                $deadPeople->mother_id,
            ])->filter()->unique()->values();

            if ($deceasedIdentityNumbers->isNotEmpty()) {
                $deceasedAttachments = \App\Models\Attachment::whereIn('person_identity_number', $deceasedIdentityNumbers)->get();
                $allAttachments = $allAttachments->merge($deceasedAttachments);
            }
        }

        // مرفقات الشخص المُصدَّر عندما لا يكون فرد أسرة (المتوفى الإضافي غير مشمول أعلاه)
        if ($isNonMemberExport && $selectedMember->attachments) {
            $allAttachments = $allAttachments->merge($selectedMember->attachments)->unique('id')->values();
        }

        // تنظيم الوثائق حسب نوعها
        $personalPhotos = collect();
        $otherDocuments = collect();

        // جلب أنواع الوثائق من قاعدة البيانات
        $documentTypes = DB::table('document_types')->get()->keyBy('pref');

        foreach ($allAttachments as $attachment) {

            // التحقق من نوع الوثيقة
            $isPersonalPhoto = false;
            $isFullBodyPhoto = false;

            // البحث عن نوع الوثيقة في document_types
            $docType = $documentTypes->get($attachment->file_type);
            if ($docType) {
                $description = strtolower($docType->description ?? '');
                // النوع 12 فقط = صور شخصية (صورة الهوية النوع 3 تُعتبر وثيقة عادية)
                $isPersonalPhoto = str_contains($description, 'صور شخصية') ||
                                  $attachment->file_type == '12';
                $isFullBodyPhoto = str_contains($description, 'صورة طولية') ||
                                  str_contains($description, 'full body') ||
                                  $attachment->file_type == '19';
            }

            // يمكن أيضاً الفحص من اسم الملف
            if (!$isPersonalPhoto && $attachment->stored_file_name) {
                $fileName = strtolower($attachment->stored_file_name);
                // الملفات التي تبدأ بـ 12_ فقط هي صور شخصية
                $isPersonalPhoto = str_starts_with($fileName, '12_') ||
                                  str_contains($fileName, 'personal_photo');
            }

            if (!$isFullBodyPhoto && $attachment->stored_file_name) {
                $fileName = strtolower($attachment->stored_file_name);
                // الملفات التي تبدأ بـ 19_ هي صور طولية
                $isFullBodyPhoto = str_starts_with($fileName, '19_') ||
                                  str_contains($fileName, 'full_body');
            }

            // تصنيف الوثيقة
            if ($isPersonalPhoto && !$isFullBodyPhoto) {
                $personalPhotos->push($attachment);
            } elseif (!$isFullBodyPhoto) {
                // استبعاد الصور الطولية
                $otherDocuments->push($attachment);
            }
        }

        // فلترة الصور فقط (استبعاد PDF)
        $documentImages = $allAttachments->filter(function($attachment) {
            return Str::endsWith(strtolower($attachment->stored_file_name), ['jpg', 'jpeg', 'png', 'gif']);
        });

        // المسار الكامل لصورة الخلفية
        $backgroundPath = public_path('background102.jpg');

        // تحويل صورة الخلفية إلى base64
        $backgroundBase64 = '';
        if (file_exists($backgroundPath)) {
            $backgroundBase64 = base64_encode(file_get_contents($backgroundPath));
        }

        // إعداد بيانات التصميم المخصص
        $customDesign = null;
        if ($reportDesign) {
            Log::info('Loading report design', [
                'sponsor_id' => $sponsorId,
                'design_id' => $reportDesign->id,
                'background_type' => $reportDesign->background_type,
                'has_single_image' => !empty($reportDesign->single_image),
                'has_header_image' => !empty($reportDesign->header_image),
                'has_main_image' => !empty($reportDesign->main_image),
                'has_footer_image' => !empty($reportDesign->footer_image),
            ]);

            $customDesign = [
                'background_type' => $reportDesign->background_type,
                'theme_colors' => $reportDesign->theme_colors ?? [
                    'primary' => '#1a1a1a',
                    'secondary' => '#4a4a4a',
                    'accent' => '#007bff'
                ],
                'single_image' => $reportDesign->single_image_base64,
                'header_image' => $reportDesign->header_image_base64,
                'main_image' => $reportDesign->main_image_base64,
                'footer_image' => $reportDesign->footer_image_base64,
            ];

            Log::info('Custom design prepared', [
                'has_single_image_base64' => !empty($customDesign['single_image']),
                'has_header_image_base64' => !empty($customDesign['header_image']),
                'has_main_image_base64' => !empty($customDesign['main_image']),
                'has_footer_image_base64' => !empty($customDesign['footer_image']),
                'single_image_length' => $customDesign['single_image'] ? strlen($customDesign['single_image']) : 0,
                'header_image_length' => $customDesign['header_image'] ? strlen($customDesign['header_image']) : 0,
                'main_image_length' => $customDesign['main_image'] ? strlen($customDesign['main_image']) : 0,
                'footer_image_length' => $customDesign['footer_image'] ? strlen($customDesign['footer_image']) : 0,
                'header_starts_with' => $customDesign['header_image'] ? substr($customDesign['header_image'], 0, 30) : 'null',
                'main_starts_with' => $customDesign['main_image'] ? substr($customDesign['main_image'], 0, 30) : 'null',
                'footer_starts_with' => $customDesign['footer_image'] ? substr($customDesign['footer_image'], 0, 30) : 'null',
            ]);
        } else {
            Log::warning('No report design found for sponsor', ['sponsor_id' => $sponsorId]);
        }

        $reportLabels = [
            'family_member' => 'بيانات اليتيم',
            'guardian' => 'بيانات المعيل',
            'father' => 'بيانات الأب المتوفى',
            'mother' => 'بيانات الأم المتوفية',
            'additional_deceased' => 'بيانات المتوفى',
        ];

        $viewData = [
            'guardian' => $data,
            'selectedMember' => $selectedMember,
            'familyMembers' => $familyMembers,
            'siblingMembers' => $siblingMembers,
            'deadPeople' => $deadPeople,
            'liveMother' => $liveMother,
            'documentImages' => $documentImages,
            'personalPhotos' => $personalPhotos,
            'otherDocuments' => $otherDocuments,
            'computedDependents' => $computedDependents,
            'backgroundBase64' => $backgroundBase64,
            'customDesign' => $customDesign,
            'additionalDeceased' => \App\Models\AdditionalDeceased::where('re_file_id', $data->file_id_number)->get(),
            'reportLabel' => $reportLabels[$isNonMemberExport ? $personType : 'family_member'],
            'isGuardianExport' => $personType === 'guardian',
        ];

        $fileName = 'family_report_' . $selectedMember->person_id . '.pdf';

        if ($engine === 'chromium') {
            $browsershotClass = 'Spatie\\Browsershot\\Browsershot';

            if (class_exists($browsershotClass)) {
                try {
                    $browserHome = storage_path('app/chromium-home');
                    $puppeteerCache = storage_path('app/puppeteer-cache');

                    if (!is_dir($browserHome)) {
                        @mkdir($browserHome, 0775, true);
                    }
                    if (!is_dir($puppeteerCache)) {
                        @mkdir($puppeteerCache, 0775, true);
                    }

                    putenv('HOME=' . $browserHome);
                    putenv('PUPPETEER_CACHE_DIR=' . $puppeteerCache);

                    $html = view('admin.dashboard.reports.family_report', $viewData)->render();
                    $browsershot = $browsershotClass::html($html)
                        ->format('A4')
                        ->margins(0, 0, 0, 0)
                        ->showBackground()
                        ->emulateMedia('print');

                    if (is_executable('/usr/bin/node')) {
                        $browsershot->setNodeBinary('/usr/bin/node');
                    }

                    if (is_executable('/usr/bin/npm')) {
                        $browsershot->setNpmBinary('/usr/bin/npm');
                    }

                    if (config('app.env') === 'production' || env('BROWSERSHOT_NO_SANDBOX', false)) {
                        $browsershot->noSandbox();
                    }

                    $configuredChromePath = (string) env('BROWSERSHOT_CHROME_PATH', '');
                    $configuredPuppeteerPath = (string) env('PUPPETEER_EXECUTABLE_PATH', '');

                    $chromeCandidates = array_filter([
                        $configuredChromePath,
                        $configuredPuppeteerPath,
                        '/usr/bin/google-chrome-stable',
                        '/usr/bin/chromium-browser',
                        '/usr/bin/chromium',
                    ]);

                    $resolvedChromePath = null;
                    foreach ($chromeCandidates as $candidate) {
                        if (str_contains($candidate, '/snap/bin/chromium')) {
                            continue;
                        }

                        if (is_executable($candidate)) {
                            $resolvedChromePath = $candidate;
                            break;
                        }
                    }

                    if ($resolvedChromePath) {
                        $browsershot->setChromePath($resolvedChromePath);
                    } else {
                        Log::warning('No non-snap chromium executable resolved for Browsershot; using Puppeteer default', [
                            'configured_chrome_path' => $configuredChromePath,
                            'configured_puppeteer_path' => $configuredPuppeteerPath,
                            'file_id' => $id,
                            'member_id' => $memberId,
                        ]);
                    }

                    $pdfContent = $browsershot->pdf();

                    return response($pdfContent, 200, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="' . $fileName . '"',
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Chromium PDF export failed, fallback to Snappy', [
                        'message' => $e->getMessage(),
                        'line' => $e->getLine(),
                        'file_id' => $id,
                        'member_id' => $memberId,
                    ]);
                }
            } else {
                Log::warning('Browsershot class is not installed, fallback to Snappy', [
                    'file_id' => $id,
                    'member_id' => $memberId,
                ]);
            }
        }

        // توليد PDF بمحرك Snappy (الافتراضي / fallback)
        $pdf = PDF::loadView('admin.dashboard.reports.family_report', $viewData);

        // تحسين إعدادات PDF
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption('enable-local-file-access', true);
        $pdf->setOption('encoding', 'UTF-8');
        $pdf->setOption('background', true);
        $pdf->setOption('images', true);
        $pdf->setOption('print-media-type', true);
        $pdf->setOption('disable-smart-shrinking', true);
        $pdf->setOption('zoom', 1);
        $pdf->setOption('margin-top', 0);
        $pdf->setOption('margin-bottom', 0);
        $pdf->setOption('margin-left', 0);
        $pdf->setOption('margin-right', 0);

        return $pdf->stream($fileName);
    }
}
