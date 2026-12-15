    @php
    // الخريطة من create.blade.php (هويات هذه الصفحة فقط). الكلاسات تُلوّن الحاوية،
    // وwindow.DECEASED_LABELS + data-deceased-check يتكفّلان بالكتابة المباشرة.
    $deceasedLabels = $deceasedLabels ?? [];
    $guardianIdLabel = App\Support\DeceasedIdentityIndex::label(old('data_id_number'), $deceasedLabels);
    $livingMotherIdLabel = App\Support\DeceasedIdentityIndex::label(old('mother_id'), $deceasedLabels);
@endphp
<div class="row g-3">
        <div class="col-md-4">
            <label class="form-label">القسم الوصي (المعيل) <span class="text-danger">*</span></label>
            <select name="data_section_id" class="form-select" readonly disabled>
                @php
                    $activeSection = $generalSection->firstWhere('status', 1);
                @endphp
                @if($activeSection)
                    <option value="{{ $activeSection->id }}" selected>{{ $activeSection->description }}</option>
                @else
                    <option value="">لا يوجد قسم مفعل</option>
                @endif
            </select>
            <input type="hidden" name="data_section_id" value="{{ $activeSection->id ?? '' }}">
        </div>
        <div class="col-md-4 {{ $guardianIdLabel === null ? '' : 'is-deceased' }}" data-deceased-card>
            <label class="form-label">رقم الهوية الوصي (المعيل) <span class="text-danger">*</span> <span class="deceased-badge" data-deceased-badge @if($guardianIdLabel === null) hidden @endif>{{ $guardianIdLabel }}</span></label>
            <input type="text" name="data_id_number" id="data_id_number" data-deceased-check class="form-control" inputmode="numeric" minlength="9" maxlength="10" pattern="[0-9]{9,10}" value="{{ old('data_id_number') }}" oninput="this.value = this.value.replace(/[^0-9]/g, '');">
        </div>

        <div class="col-12">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">الاسم الأول الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="text" name="data_first_name" class="form-control" maxlength="30" value="{{ old('data_first_name') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">اسم الأب الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="text" name="data_father_name" class="form-control" maxlength="30" value="{{ old('data_father_name') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">اسم الجد الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="text" name="data_grand_father_name" class="form-control" maxlength="30" value="{{ old('data_grand_father_name') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">اسم العائلة الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="text" name="data_family_name" class="form-control" maxlength="30" value="{{ old('data_family_name') }}">
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label">صلة القرابة الوصي (المعيل) <span class="text-danger">*</span></label>
            <select name="data_relationship" id="data_relationship" class="form-select">
                <option value="">اختر صلة القرابة</option>
                @foreach ($category_of_relationship->where('attribute', '!=', 'Unknown') as $category)
                    <option value="{{ $category->id }}" @selected(old('data_relationship') == $category->id)>{{ $category->attribute }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">تاريخ الميلاد الوصي (المعيل) <span class="text-danger">*</span></label>
            <input type="date" name="data_birth_date" class="form-control" value="{{ old('data_birth_date') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label">الجنس الوصي (المعيل) <span class="text-danger">*</span></label>
            <select name="data_gender" class="form-select">
                <option value="">اختر الجنس</option>
                <option value="1" @selected(old('data_gender') == '1')>ذكر</option>
                <option value="2" @selected(old('data_gender') == '2')>أنثى</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">رقم الهاتف الوصي (المعيل) <span class="text-danger">*</span></label>
            <input type="number" name="data_phone_number" class="form-control" maxlength="10" value="{{ old('data_phone_number') }}"
                oninput="if(this.value.length>10)this.value=this.value.slice(0,10);"
                placeholder="مثال: 0599905588">
            <small class="text-muted">أدخل رقم الجوال بهذا الشكل: 0599905588</small>
        </div>
        <div class="col-md-4">
            <label class="form-label">رقم هاتف بديل الوصي (المعيل) <span class="text-primary">(اختياري)</span></label>
            <input type="number" name="data_alt_phone_number" class="form-control" maxlength="10" value="{{ old('data_alt_phone_number') }}"
                oninput="if(this.value.length>10)this.value=this.value.slice(0,10);"
                placeholder="مثال: 0599905588">
            <small class="text-muted">أدخل رقم الجوال بهذا الشكل: 0599905588</small>
        </div>
        <div class="col-md-4">
            <label class="form-label">المؤهل العلمي الوصي (المعيل) <span class="text-primary">(اختياري)</span></label>
            <select name="data_academic_qualification" class="form-select">
                <option value="">اختر المؤهل</option>
                @foreach ($academic_qualification->where('description', '!=', 'Unknown') as $qualification)
                    <option value="{{ $qualification->id }}" @selected(old('data_academic_qualification') == $qualification->id)>
                        {{ $qualification->description }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">الحالة الاجتماعية الوصي (المعيل) <span class="text-danger">*</span></label>
            <select name="data_marital_status" class="form-select">
                <option value="">اختر الحالة</option>
                @foreach ($ci_personal_cd as $status)
                    <option value="{{ $status->id }}" @selected(old('data_marital_status') == $status->id)>
                        {{ $status->CI_PERSONAL_CD }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">حالة النزوح الوصي (المعيل) <span class="text-danger">*</span></label>
            <select name="data_displacement_status" class="form-select">
                <option value="">اختر الحالة</option>
                @foreach ($displacement_status->where('description', '!=', 'Unknown') as $displacement_status_item)
                    <option value="{{ $displacement_status_item->id }}" @selected(old('data_displacement_status') == $displacement_status_item->id)>
                        {{ $displacement_status_item->description }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">العنوان قبل النزوح الوصي (المعيل) <span class="text-primary">(اختياري)</span></label>
                    <input type="text" name="data_address_before_displacement" class="form-control" maxlength="30" value="{{ old('data_address_before_displacement') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">العنوان الحالي الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="text" name="data_current_address" class="form-control" maxlength="30" value="{{ old('data_current_address') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">المدينة الوصي (المعيل) <span class="text-danger">*</span></label>
                    <select name="data_city" class="form-select">
                        <option value="">اختر المدينة</option>
                        @foreach ($city->where('city', '!=', 'Unknown') as $city_item)
                            <option value="{{ $city_item->id }}" @selected(old('data_city') == $city_item->id)>{{ $city_item->city }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 d-none">
                    <label class="form-label">المحافظة الوصي (المعيل) <span class="text-danger">*</span></label>
                    <input type="hidden" name="data_province" value="{{ old('data_province') }}">
                    <select name="data_province_visible" class="form-select" disabled aria-label="المحافظة" title="المحافظة يتم تحديدها تلقائياً">
                        <option value="">المحافظة تضاف تلقائياً</option>
                        @foreach ($province->where('description', '!=', 'Unknown') as $province_item)
                            <option value="{{ $province_item->id }}" @selected(old('data_province') == $province_item->id)>
                                {{ $province_item->description }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">الحالة الصحية الوصي (المعيل) <span class="text-danger">*</span></label>
                    <select name="data_health_status" class="form-select">
                        <option value="">اختر الحالة</option>
                        @foreach ($health_status->where('description', '!=', 'Unknown') as $health_status_item)
                            <option value="{{ $health_status_item->id }}" @selected(old('data_health_status') == $health_status_item->id)>
                                {{ $health_status_item->description }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label">وصف الإحتياجات الوصي (المعيل) <span class="text-primary">(اختياري)</span></label>
                    <textarea name="data_description_needs" class="form-control">{{ old('data_description_needs') }}</textarea>
                </div>
            </div>
        </div>
        <div class="col-12" style="display:none;">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <input type="hidden" name="data_number_mail" class="family-count-field" value="0">
                </div>
                <div class="col-md-3">
                    <input type="hidden" name="data_number_female" class="family-count-field" value="0">
                </div>
                <div class="col-md-3">
                    <input type="hidden" name="data_number_of_individuals_with_chronic_diseases" class="family-count-field" value="0">
                </div>
                <div class="col-md-3">
                    <input type="hidden" name="data_number_of_people_with_special_needs" class="family-count-field" value="0">
                </div>
                <div class="col-md-12">
                    <input type="hidden" name="data_number_of_individuals" class="family-total-field" value="0">
                </div>
            </div>
        </div>
        <div class="col-md-4 mt-3">

            <!-- قسم بيانات الأم (يظهر/يختفي حسب صلة القرابة) -->
            @php
                // صلة القرابة غير الأم تعني أن بيانات الأم مطلوبة، فيظهر القسم بعد الرفض كما كان
                $oldGuardianRelationship = (string) old('data_relationship', '');
            @endphp
            <div id="motherSection" class="mt-4 {{ $oldGuardianRelationship === '' || $oldGuardianRelationship === '1' ? 'd-none' : '' }}" style="border: 2px solid #6f42c1; border-radius: 10px; padding: 15px; background: #f8f0ff;">
                <h6 class="text-purple fw-bold mb-3"><i class="fas fa-female me-2"></i>بيانات الأم</h6>
                <div class="row g-3">
                    <div class="col-md-4 {{ $livingMotherIdLabel === null ? '' : 'is-deceased' }}" data-deceased-card>
                        <label class="form-label">رقم هوية الأم <span class="text-danger">*</span> <span class="deceased-badge" data-deceased-badge @if($livingMotherIdLabel === null) hidden @endif>{{ $livingMotherIdLabel }}</span></label>
                        <div class="input-group">
                            <input type="text" name="mother_id" id="mother_id" data-deceased-check class="form-control" inputmode="numeric" maxlength="9" pattern="[0-9]{9}" value="{{ old('mother_id') }}" oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                            <span class="input-group-text" id="motherLookupStatus" style="display:none;">
                                <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                            </span>
                        </div>
                        <small class="text-muted">سيتم جلب البيانات تلقائياً من السجل المدني</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">اسم الأم الأول <span class="text-danger">*</span></label>
                        <input type="text" name="mother_first_name" id="mother_first_name" class="form-control" maxlength="30" value="{{ old('mother_first_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">اسم الأب (اسم ثاني الأم) <span class="text-danger">*</span></label>
                        <input type="text" name="mother_second_name" id="mother_second_name" class="form-control" maxlength="30" value="{{ old('mother_second_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">اسم الجد (اسم ثالث الأم) <span class="text-danger">*</span></label>
                        <input type="text" name="mother_third_name" id="mother_third_name" class="form-control" maxlength="30" value="{{ old('mother_third_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">اسم عائلة الأم <span class="text-danger">*</span></label>
                        <input type="text" name="mother_last_name" id="mother_last_name" class="form-control" maxlength="30" value="{{ old('mother_last_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">هل الأم على قيد الحياة؟ <span class="text-danger">*</span></label>
                        <select name="mother_is_alive" id="mother_is_alive" class="form-select">
                            <option value="">اختر</option>
                            <option value="1" @selected(old('mother_is_alive') == '1')>نعم</option>
                            <option value="0" @selected(old('mother_is_alive') === '0')>لا</option>
                        </select>
                    </div>
                </div>
                <input type="hidden" name="mother_from_civil_registry" id="mother_from_civil_registry" value="{{ old('mother_from_civil_registry', '0') }}">
            </div>
            <!-- ملاحظة توضيحية لرفع الملفات -->
            <div class="alert alert-primary py-2 mb-2 mt-3" style="font-size: 0.97rem;">
                يرجى اختيار نوع الوثيقة أولاً، وسوف يتم تحويلك لرفع الصورة
                المطلوبة.
            </div>
            <!-- منطقة رفع الملفات للبيانات الأساسية -->
            <div data-upload-zone="main" data-person-id="{{ old('data_id_number', $data_id_number ?? '') }}">
                <label class="form-label fw-bold"> رفع الملفات <span class="text-danger">*</span></label>
                <div class="alert alert-warning py-2 mb-2" style="font-size: 0.9rem;">
                    <i class="fas fa-star text-danger me-1"></i>
                    <strong>الوثائق المميزة بعلامة <span class="text-danger">★</span> إجبارية ويجب إدخالها</strong>
                </div>
                <select class="form-select mainDocumentTypeSelect" id="mainDocumentTypeSelect_main">
                    <option value="">اختر نوع الوثيقة</option>
                    @foreach ($documentTypes->where('basic_enabled', 1)->where('description', '!=', 'Unknown') as $documentType)
                        <option value="{{ $documentType->pref }}" {{ $documentType->basic_required ? 'data-required=true' : '' }}>
                            {{ $documentType->basic_required ? '★ ' : '' }}{{ $documentType->description }}{{ $documentType->basic_required ? ' (إجباري)' : '' }}
                        </option>
                    @endforeach
                </select>
                <input type="file" class="mainDocumentFileInput" id="mainDocumentFileInput_main" tabindex="-1" aria-hidden="true"
                accept="image/*,.heic,.heif"
                style="
                position: absolute !important;
                width:1px !important;
                height:1px !important;
                opacity:0 !important;
                pointer-events:none !important;
                      ">
                <div class="mainDocumentPreview" id="mainDocumentPreview_main"></div>
                <div class="mainDocumentNames" id="mainDocumentNames_main"></div>
            </div>
        </div>
    </div>
<!-- زر التالي مع تباعد مناسب -->
<div class="mt-5 mb-5 text-end">
    <button type="button" class="btn btn-success px-5 py-2 fs-5" id="goToNextTabBtn" style="margin-top: 10rem; margin-bottom: 5rem;">
        التالي <i class="fas fa-arrow-left ms-2"></i>
    </button>
</div>

@include('user.generalRegistration.javascript.baseTapJavascript')

<!-- SweetAlert2 CDN -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const nextBtn = document.getElementById('goToNextTabBtn');
        if (nextBtn) {
            nextBtn.addEventListener('click', async function(e) {
                // جميع الحقول المطلوبة (input/select/textarea) التي عليها نجمة
                // تحقق من تطابق كلمة المرور
                        const password = document.querySelector('[name="user_password"]')?.value || '';
                        const passwordConfirm = document.querySelector('[name="user_password_confirmation"]')?.value || '';
                        if (password && passwordConfirm && password !== passwordConfirm) {
                            e.preventDefault();
                            Swal.fire({
                                icon: 'error',
                                title: 'تنبيه',
                                text: 'كلمة المرور وتأكيد كلمة المرور غير متطابقتين!'
                            });
                            return;
                        }
                const requiredFields = [
                    {
                        name: 'data_section_id',
                        label: 'القسم'
                    },
                    {
                        name: 'data_id_number',
                        label: 'رقم الهوية'
                    },
                    {
                        name: 'user_password',
                        label: 'كلمة المرور'
                    },
                    {
                        name: 'user_password_confirmation',
                        label: 'تأكيد كلمة المرور'
                    },
                    {
                        name: 'data_first_name',
                        label: 'الاسم الأول'
                    },
                    {
                        name: 'data_father_name',
                        label: 'اسم الأب'
                    },
                    {
                        name: 'data_grand_father_name',
                        label: 'اسم الجد'
                    },
                    {
                        name: 'data_family_name',
                        label: 'اسم العائلة'
                    },
                    {
                        name: 'data_relationship',
                        label: 'صلة القرابة'
                    },
                    {
                        name: 'data_birth_date',
                        label: 'تاريخ الميلاد'
                    },
                    {
                        name: 'data_gender',
                        label: 'الجنس'
                    },
                    {
                        name: 'data_phone_number',
                        label: 'رقم الهاتف'
                    },
                    {
                        name: 'data_marital_status',
                        label: 'الحالة الاجتماعية'
                    },
                    {
                        name: 'data_displacement_status',
                        label: 'حالة النزوح'
                    },
                    {
                        name: 'data_current_address',
                        label: 'العنوان الحالي'
                    },
                    {
                        name: 'data_city',
                        label: 'المدينة'
                    },
                    {
                        name: 'data_health_status',
                        label: 'الحالة الصحية'
                    },
                    {
                        name: 'data_number_of_individuals',
                        label: 'عدد افراد الاسرة'
                    },
                ];
                let firstInvalid = null;
                for (const field of requiredFields) {
                    const el = document.querySelector(`[name="${field.name}"]`);
                    if (el) {
                        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) {
                            firstInvalid = field;
                            break;
                        } else if ((el.tagName === 'SELECT' || el.tagName === 'INPUT' || el.tagName ===
                                'TEXTAREA') && !el.value) {
                            firstInvalid = field;
                            break;
                        }
                    }
                }
                if (firstInvalid) {
                    e.preventDefault();
                    Swal.fire({
                        icon: 'warning',
                        title: 'تنبيه',
                        text: `يرجى إدخال ${firstInvalid.label} قبل المتابعة!`,
                        confirmButtonText: 'حسنًا'
                    });
                    return;
                }

                // تحقق من بيانات الأم إذا كان القسم مرئياً
                const motherSection = document.getElementById('motherSection');
                if (motherSection && !motherSection.classList.contains('d-none')) {
                    const motherRequiredFields = [
                        { name: 'mother_id', label: 'رقم هوية الأم' },
                        { name: 'mother_first_name', label: 'اسم الأم الأول' },
                        { name: 'mother_second_name', label: 'اسم الأب (اسم ثاني الأم)' },
                        { name: 'mother_third_name', label: 'اسم الجد (اسم ثالث الأم)' },
                        { name: 'mother_last_name', label: 'اسم عائلة الأم' },
                        { name: 'mother_is_alive', label: 'حالة الأم' },
                    ];
                    let motherInvalid = null;
                    for (const field of motherRequiredFields) {
                        const el = document.querySelector(`[name="${field.name}"]`);
                        if (el && !el.value) {
                            motherInvalid = field;
                            break;
                        }
                    }
                    if (motherInvalid) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: `يرجى إدخال ${motherInvalid.label} قبل المتابعة!`,
                            confirmButtonText: 'حسنًا'
                        });
                        return;
                    }
                }

                // تحقق من أرقام الهوية (تكرار وقاعدة بيانات) قبل أي انتقال
                const valid = await validateAllIds(e);
                if (!valid) return;
                // منطق الانتقال حسب القسم
                const sectionSelect = document.querySelector('select[name="data_section_id"]');
                const selectedValue = sectionSelect ? sectionSelect.value : '';
                const orphansSectionId = '1'; // عدل هذا الرقم حسب قاعدة البيانات لديك إذا لزم الأمر
                if (selectedValue === orphansSectionId) {
                    const deceasedTab = document.getElementById('deceased-tab');
                    if (deceasedTab) deceasedTab.click();
                } else {
                    const familyTab = document.getElementById('family-members-tab');
                    if (familyTab) familyTab.click();
                }
            });
        }
    }); // نهاية document.addEventListener('DOMContentLoaded', ...)

    // عند الإرسال AJAX، أو عند الإرسال العادي، عالج مشكلة required مع الحقول المخفية أو غير القابلة للتركيز
    // الحل: إزالة required مؤقتاً من الحقول غير الظاهرة قبل الإرسال ثم إرجاعها بعد الإرسال
    document.addEventListener('DOMContentLoaded', function() {
        const mainForm = document.getElementById('main_form');
        if (!mainForm) return;
        mainForm.addEventListener('submit', function(e) {
            // إزالة required مؤقتاً من الحقول غير الظاهرة أو غير القابلة للتركيز
            mainForm.querySelectorAll('[required]').forEach(function(input) {
                const style = window.getComputedStyle(input);
                if ((style.display === 'none' || input.offsetParent === null || input.disabled) && input.required) {
                    input.removeAttribute('required');
                    input.setAttribute('data-temp-required', '1');
                }
            });
            // بعد الإرسال، أعد required للحقول التي أزلناها مؤقتاً
            setTimeout(function() {
                mainForm.querySelectorAll('[data-temp-required]').forEach(function(input) {
                    input.setAttribute('required', 'required');
                    input.removeAttribute('data-temp-required');
                });
            }, 100);
        }, true);

        // التحقق الفوري من رقم الهوية في البوابة الأساسية
        const mainIdInput = document.getElementById('data_id_number');
        if (mainIdInput) {
            mainIdInput.addEventListener('blur', function() {
                const value = this.value.trim();

                if (value === '') {
                    this.style.border = '2px solid red';
                    return;
                }

                if (!/^\d+$/.test(value)) {
                    this.style.border = '2px solid red';
                    Swal.fire({
                        icon: 'error',
                        title: 'رقم الهوية غير صحيح',
                        text: 'يجب أن يحتوي رقم الهوية على أرقام فقط',
                        confirmButtonText: 'حسناً'
                    });
                    return;
                }

                if (value.length !== 9) {
                    this.style.border = '2px solid red';
                    Swal.fire({
                        icon: 'error',
                        title: 'رقم الهوية غير مكتمل',
                        text: 'رقم الهوية يجب أن يكون 9 أرقام بالضبط. أنت أدخلت ' + value.length + ' رقم فقط',
                        confirmButtonText: 'حسناً'
                    });
                    return;
                }

                // رقم الهوية صحيح
                this.style.border = '2px solid green';

                // 🆕 التحقق من وجود المعيل في قاعدة البيانات
                checkExistingGuardian(value);
            });

            // إزالة التنسيق عند بدء الكتابة
            mainIdInput.addEventListener('input', function() {
                if (this.style.border) {
                    this.style.border = '';
                }
            });
        }
    });

    /**
     * جلب بيانات المعيل من السجل المدني وملء الحقول تلقائياً
     */
    async function checkExistingGuardian(identityNumber) {
        if (!identityNumber || identityNumber.length !== 9) return;

        try {
            const response = await fetch('{{ route("lookup.guardian") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ identity_number: identityNumber })
            });

            const result = await response.json();

            if (result.success && result.data && result.source === 'data') {
                // يوجد ملف سابق للمعيل: ملء الحقول + استخدام رقم ملفه الموجود
                // سياسة العمل: لا تُعرض أي رسالة تُخبر المستخدم بوجود بيانات قديمة
                fillFieldsFromCivilRegistry(result.data);
                setFormFileNumber(result.file_id_number);
                return;
            }

            // لا يوجد ملف سابق: استخدام رقم الملف المولَّد لهذه الصفحة
            restoreFormFileNumber();

            if (result.success && result.data && result.source === 'civil_registry') {
                fillFieldsFromCivilRegistry(result.data);
            }
        } catch (error) {
            console.error('خطأ في التحقق من المعيل:', error);
            Swal.close();
        }
    }

    /**
     * تعيين رقم الملف في الحقل المخفي وفي شاشة العرض
     */
    function setFormFileNumber(fileIdNumber) {
        if (!fileIdNumber) return;

        const hiddenInput = document.querySelector('[name="file_id_number"]');
        if (hiddenInput) hiddenInput.value = fileIdNumber;

        const displayInput = document.getElementById('display_file_id_number');
        if (displayInput) displayInput.value = fileIdNumber;
    }

    /**
     * إعادة رقم الملف إلى الرقم المولَّد لهذه الصفحة
     */
    function restoreFormFileNumber() {
        const originalInput = document.querySelector('[name="original_file_id_number"]');
        if (originalInput && originalInput.value) {
            setFormFileNumber(originalInput.value);
        }
    }

    /**
     * ملء الحقول من السجل المدني
     */
    function fillFieldsFromCivilRegistry(personData) {
        const fields = {
            'data_id_number': personData.data_id_number || personData.id_number,
            'data_first_name': personData.data_first_name || personData.first_name,
            'data_father_name': personData.data_father_name || personData.father_name,
            'data_grand_father_name': personData.data_grand_father_name || personData.grand_father_name,
            'data_family_name': personData.data_family_name || personData.family_name,
            'data_birth_date': personData.data_birth_date || personData.birth_date,
            'data_gender': personData.data_gender || personData.gender,
            'data_marital_status': personData.data_marital_status || personData.marital_status,
            'data_city': personData.data_city || personData.city,
            'data_current_address': personData.data_current_address || personData.street
        };

        Object.keys(fields).forEach(fieldName => {
            const field = document.querySelector('[name="' + fieldName + '"]');
            if (field && fields[fieldName]) {
                if (fieldName === 'data_birth_date') {
                    try {
                        let dateValue = fields[fieldName];
                        if (dateValue) {
                            const dateObj = new Date(dateValue);
                            if (!isNaN(dateObj.getTime())) {
                                const year = dateObj.getFullYear();
                                const month = String(dateObj.getMonth() + 1).padStart(2, '0');
                                const day = String(dateObj.getDate()).padStart(2, '0');
                                field.value = `${year}-${month}-${day}`;
                            } else {
                                field.value = dateValue;
                            }
                        }
                    } catch (e) {}
                } else {
                    field.value = fields[fieldName];
                }
                field.dispatchEvent(new Event('change', { bubbles: true }));
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });

    }

    // =====================================================
    // 🆕 قسم بيانات الأم حسب صلة القرابة
    // =====================================================
    document.addEventListener('DOMContentLoaded', function() {
        const relationshipSelect = document.getElementById('data_relationship');
        const motherSection = document.getElementById('motherSection');
        const motherIdInput = document.getElementById('mother_id');

        if (relationshipSelect) {
            relationshipSelect.addEventListener('change', function() {
                const selectedValue = this.value;
                // إذا كانت صلة القرابة = 1 (الأم)، لا تظهر قسم الأم
                if (selectedValue === '1' || selectedValue === '') {
                    motherSection.classList.add('d-none');
                    // مسح حقول الأم
                    clearMotherFields();
                } else {
                    motherSection.classList.remove('d-none');
                }
            });
        }

        // البحث عن الأم في السجل المدني عند إدخال رقم الهوية
        if (motherIdInput) {
            let motherDebounceTimer;
            motherIdInput.addEventListener('input', function() {
                clearTimeout(motherDebounceTimer);
                const value = this.value.trim();
                if (value.length >= 9) {
                    motherDebounceTimer = setTimeout(() => {
                        lookupMother(value);
                    }, 500);
                }
            });

            motherIdInput.addEventListener('blur', function() {
                const value = this.value.trim();
                if (value.length >= 9) {
                    lookupMother(value);
                }
            });
        }
    });

    function clearMotherFields() {
        const fields = ['mother_id', 'mother_first_name', 'mother_second_name', 'mother_third_name', 'mother_last_name', 'mother_is_alive'];
        fields.forEach(fieldName => {
            const field = document.getElementById(fieldName) || document.querySelector(`[name="${fieldName}"]`);
            if (field) field.value = '';
        });
    }

    async function lookupMother(idNumber) {
        if (!idNumber || idNumber.length < 9) return;

        const statusEl = document.getElementById('motherLookupStatus');
        if (statusEl) statusEl.style.display = 'flex';

        try {
            const response = await fetch('{{ route("lookup.mother") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ identity_number: idNumber })
            });

            const result = await response.json();

            if (statusEl) statusEl.style.display = 'none';

            if (result.success && result.data) {
                const data = result.data;
                setMotherField('mother_first_name', data.mother_first_name);
                setMotherField('mother_second_name', data.mother_second_name);
                setMotherField('mother_third_name', data.mother_third_name);
                setMotherField('mother_last_name', data.mother_last_name);

                // تحديد حالة الحياة تلقائياً من السجل المدني
                const isAliveSelect = document.getElementById('mother_is_alive');
                if (isAliveSelect) {
                    isAliveSelect.value = data.is_alive ? '1' : '0';
                }

                document.getElementById('mother_from_civil_registry').value = '1';

                // سياسة العمل: لا تُعرض أي رسالة — الحقول تُعبأ وتُظلَّل مباشرة
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'لم يتم العثور على بيانات',
                    text: 'يرجى إدخال بيانات الأم يدوياً',
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        } catch (error) {
            if (statusEl) statusEl.style.display = 'none';
            console.error('خطأ في البحث عن الأم:', error);
        }
    }

    function setMotherField(name, value) {
        const field = document.getElementById(name) || document.querySelector(`[name="${name}"]`);
        if (field && value) {
            field.value = value;
            field.style.backgroundColor = '#e8f5e9';
        }
    }

    // =====================================================
    // 🆕 التحقق من ربط الشخص بمعيل آخر
    // =====================================================
    async function checkPersonLinked(identityNumber, currentFileId) {
        if (!identityNumber || identityNumber.length < 9) return false;

        try {
            const response = await fetch('{{ route("check.person.linked") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    identity_number: identityNumber,
                    current_file_id: currentFileId
                })
            });

            const result = await response.json();

            if (result.is_linked) {
                Swal.fire({
                    icon: 'error',
                    title: 'الشخص مرتبط بمعيل آخر',
                    text: result.message,
                    confirmButtonText: 'حسناً'
                });
                return true;
            }

            return false;
        } catch (error) {
            console.error('خطأ في التحقق من ربط الشخص:', error);
            return false;
        }
    }</script>
