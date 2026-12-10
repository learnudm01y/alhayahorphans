@push('scriptsCodeUserRegistration')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    {{-- نظام كشف الجهاز وتوجيه مستعرض الصور - مأخوذ من  --}}
        @include('user.generalRegistration.javascript.deviceTypeOpenButton')

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.querySelector('input[name="user_password"]');
            const screenshotBtn = document.getElementById('screenshotPasswordBtn');
            if (screenshotBtn && passwordInput) {
                screenshotBtn.addEventListener('click', function() {
                    html2canvas(passwordInput.closest('.position-relative')).then(function(canvas) {
                        const link = document.createElement('a');
                        link.download = 'password_screenshot.png';
                        link.href = canvas.toDataURL();
                        link.click();
                    });
                });
            }
        });
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.querySelector('input[name="user_password"]');
            const passwordConfirmInput = document.querySelector('input[name="user_password_confirmation"]');
            const screenshotBtn = document.getElementById('screenshotPasswordBtn');
            const pulseHint = document.querySelector('.screenshot-hint');
            let pulseActive = false;

            function checkPasswordMatch() {
                const pass = passwordInput.value;
                const passConfirm = passwordConfirmInput.value;
                if (/^\d{4}$/.test(pass) && pass === passConfirm) {
                    if (!pulseActive) {
                        screenshotBtn.classList.add('pulse-active');
                        if (pulseHint) pulseHint.classList.remove('d-none');
                        pulseActive = true;
                    }
                } else {
                    screenshotBtn.classList.remove('pulse-active');
                    if (pulseHint) pulseHint.classList.add('d-none');
                    pulseActive = false;
                }
            }

            if (passwordInput && passwordConfirmInput && screenshotBtn) {
                passwordInput.addEventListener('input', checkPasswordMatch);
                passwordConfirmInput.addEventListener('input', checkPasswordMatch);
                // عند الضغط على الكاميرا أخفِ النبض والتلميح
                screenshotBtn.addEventListener('click', function() {
                    screenshotBtn.classList.remove('pulse-active');
                    if (pulseHint) pulseHint.classList.add('d-none');
                });
            }
        });
    </script>



{{-- cropper modal - تم نقله إلى javascript.blade.php لتجنب التكرار --}}

@push('scriptsCodeUserRegistration')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // دعم جميع بوابات أفراد الأسرة بشكل ديناميكي
            // إزالة تعريف setupDocumentUploadHandlersForMember من هنا لأنه موجود في familyMember.blade.php

            // تفعيل رفع الملفات لكل فرد حالي عند تحميل الصفحة
            document.querySelectorAll('.family-member-form').forEach((form, idx) => {
                // حل مبتكر: اجعل كل نموذج يأخذ data-upload-zone فريد إذا لم يكن موجوداً
                let dataUploadZone = form.getAttribute('data-upload-zone');
                if (!dataUploadZone) {
                    // إذا كان هناك نموذج آخر بنفس data-upload-zone، أعطه index جديد
                    let usedZones = Array.from(document.querySelectorAll('.family-member-form'))
                        .map(f => f.getAttribute('data-upload-zone'))
                        .filter(Boolean);
                    let newZone = `family_${idx}`;
                    let tryIdx = idx;
                    while (usedZones.includes(newZone)) {
                        tryIdx++;
                        newZone = `family_${tryIdx}`;
                    }
                    form.setAttribute('data-upload-zone', newZone);
                }

                // استخدام الدالة المركزية فقط
                if (typeof window.setupDocumentUploadHandlersForMember === 'function') {
                    window.setupDocumentUploadHandlersForMember(form, idx);
                }
            });

            // عند إضافة فرد جديد، اربط الأحداث له فقط
            const addFamilyMemberBtn = document.getElementById('addFamilyMember');
            if (addFamilyMemberBtn) {
                addFamilyMemberBtn.addEventListener('click', function() {
                    setTimeout(() => {
                        const forms = document.querySelectorAll('.family-member-form');
                        // حل مبتكر: أعط كل نموذج جديد data-upload-zone فريد
                        let usedZones = Array.from(forms).map(f => f.getAttribute(
                            'data-upload-zone')).filter(Boolean);
                        forms.forEach((form, idx) => {
                            let dataUploadZone = form.getAttribute('data-upload-zone');
                            if (!dataUploadZone) {
                                let newZone = `family_${idx}`;
                                let tryIdx = idx;
                                while (usedZones.includes(newZone)) {
                                    tryIdx++;
                                    newZone = `family_${tryIdx}`;
                                }
                                form.setAttribute('data-upload-zone', newZone);
                                usedZones.push(newZone);
                            }

                            // استخدام الدالة المركزية فقط
                            if (typeof window.setupDocumentUploadHandlersForMember ===
                                'function') {
                                window.setupDocumentUploadHandlersForMember(form, idx);
                            }
                        });
                    }, 100);
                });
            }
        });
    </script>

    <script>
        // منع ظهور خطأ "input غير قابل للتركيز" عند التحقق من الحقول المطلوبة في تبويبات مخفية
        // وتفعيل التبويب تلقائياً عند وجود خطأ في أحد حقوله

        document.addEventListener('DOMContentLoaded', function() {
            // دالة مساعدة: تفعيل تبويب حسب id
            function activateTab(tabId) {
                const tabBtn = document.getElementById(tabId);
                if (tabBtn) tabBtn.click();
            }

            // دالة عامة للتحقق من الحقول المطلوبة في تبويب معين
            function validateTabFields(tabSelector, requiredFields) {
                let firstInvalid = null;
                requiredFields.forEach(field => {
                    const el = document.querySelector(`${tabSelector} [name="${field.name}"]`);
                    if (el && !el.value) {
                        firstInvalid = el;
                    }
                });
                return firstInvalid;
            }

            // مثال: عند الضغط على زر "التالي" في بوابة المتوفين
            const deceasedNextBtn = document.getElementById('goToFamilyTabBtn');
            if (deceasedNextBtn) {
                deceasedNextBtn.addEventListener('click', function(e) {
                    // تحقق من الأب
                    const fatherFields = [{
                            name: 'father_first_name'
                        },
                        {
                            name: 'father_last_name'
                        },
                        {
                            name: 'father_id'
                        },
                        {
                            name: 'father_death_date'
                        },
                        {
                            name: 'father_death_reason'
                        },
                    ];
                    let invalid = validateTabFields('#deceased', fatherFields);
                    if (invalid) {
                        // فعّل تبويب المتوفين
                        activateTab('deceased-tab');
                        setTimeout(() => invalid.focus(), 200);
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى تعبئة جميع الحقول المطلوبة للأب.'
                        });
                        return;
                    }
                    // تحقق من الأم إذا كانت ظاهرة
                    const motherSection = document.getElementById('motherInfoSection');
                    if (motherSection && motherSection.style.display !== 'none') {
                        const motherFields = [{
                                name: 'deceased_mother_first_name'
                            },
                            {
                                name: 'deceased_mother_last_name'
                            },
                            {
                                name: 'deceased_mother_id'
                            },
                            {
                                name: 'mother_death_date'
                            },
                            {
                                name: 'mother_death_reason'
                            },
                        ];
                        invalid = validateTabFields('#motherInfoSection', motherFields);
                        if (invalid) {
                            activateTab('deceased-tab');
                            setTimeout(() => invalid.focus(), 200);
                            e.preventDefault();
                            Swal.fire({
                                icon: 'warning',
                                title: 'تنبيه',
                                text: 'يرجى تعبئة جميع الحقول المطلوبة للأم.'
                            });
                            return;
                        }
                    }
                });
            }

            // مثال: عند التحقق من أفراد الأسرة
            const familyNextBtn = document.getElementById('goToReviewTabBtn');
            if (familyNextBtn) {
                familyNextBtn.addEventListener('click', function(e) {
                    let invalid = null;
                    window.getActiveFamilyMemberForms().forEach(function(form) {
                        if (invalid) return;
                        const requiredFields = [{
                            name: 'first_name'
                        }, ];
                        requiredFields.forEach(field => {
                            const el = form.querySelector(`[name*="[${field.name}]"]`);
                            if (el && !el.value) invalid = el;
                        });
                    });
                    if (invalid) {
                        activateTab('family-members-tab');
                        setTimeout(() => invalid.focus(), 200);
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى تعبئة جميع الحقول المطلوبة لأفراد الأسرة.'
                        });
                        return;
                    }
                });
            }

            // يمكن تكرار نفس المنطق لأي تبويب آخر

            // --- منطق التحقق من رفع الوثائق الإلزامية عبر window.allDocs ---
            // دالة: التحقق من رفع جميع الوثائق الإلزامية لشخص أو بوابة معينة
            function checkRequiredDocs(personKey, requiredDocTypes) {
                if (!window.allDocs || !(window.allDocs instanceof Map)) return requiredDocTypes;
                // ابحث عن جميع المرفقات في كل المناطق (وليس فقط personKey)
                let allDocsArr = [];
                window.allDocs.forEach((arr, key) => {
                    if (key === personKey || key === String(personKey)) {
                        allDocsArr = allDocsArr.concat(arr);
                    }
                });
                // إذا لم يوجد شيء، جرب fallback: جميع المرفقات في كل المناطق (حل أخير)
                if (allDocsArr.length === 0) {
                    window.allDocs.forEach((arr) => {
                        allDocsArr = allDocsArr.concat(arr);
                    });
                }
                // فقط المرفقات المعتمدة: processedFile موجود ونوعه ليس فارغاً
                const uploadedTypes = allDocsArr
                    .filter(doc => doc.processedFile && (doc.type || doc.docType))
                    .map(doc => (doc.type || doc.docType || '').toString().trim().toLowerCase());
                return requiredDocTypes.filter(type => {
                    const normType = (type || '').toString().trim().toLowerCase();
                    return !uploadedTypes.some(upType => upType === normType);
                });
            }

            // دالة: منع الانتقال بين التبويبات إذا لم تُرفع جميع الوثائق الإلزامية
            function preventTabSwitchIfDocsMissing(tabBtnId, personKey, requiredDocTypes, tabNameAr) {
                const tabBtn = document.getElementById(tabBtnId);
                if (!tabBtn) return;
                tabBtn.addEventListener('click', function(e) {
                    const missing = checkRequiredDocs(personKey, requiredDocTypes);
                    if (missing.length > 0) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            html: 'يجب رفع جميع الوثائق الإلزامية التالية قبل الانتقال من بوابة <b>' +
                                tabNameAr +
                                '</b>:<br><ul style="text-align:right;direction:rtl;">' + missing
                                .map(m => '<li>' + m + '</li>').join('') + '</ul>'
                        });
                        // طباعة الناقص في الكونسول للتشخيص
                        console.warn('[منع الانتقال] الوثائق الناقصة:', missing, 'لـ', personKey);
                    }
                });
            }

            // مثال: منع الانتقال من تبويب البيانات الأساسية إلا بعد رفع الوثائق المطلوبة
            // (يفترض أن أنواع الوثائق الإلزامية معروفة مسبقاً)
            const basicRequiredDocs = window.basicRequiredDocs || [];
            if (basicRequiredDocs.length > 0) {
                preventTabSwitchIfDocsMissing('basic-tab-next', 'main', basicRequiredDocs, 'بيانات الوصي (المعيل)');
            }

            // مثال: منع الانتقال من تبويب المتوفين (الأب/الأم) إلا بعد رفع الوثائق المطلوبة
            // (يفترض أن لكل متوفى personKey خاص به، مثل father_id أو mother_id)
            const deceasedFatherRequiredDocs = window.deceasedFatherRequiredDocs || [];
            const deceasedMotherRequiredDocs = window.deceasedMotherRequiredDocs || [];
            const fatherIdInput = document.querySelector('input[name="father_id"]');
            const motherIdInput = document.querySelector('input[name="deceased_mother_id"]');
            if (deceasedFatherRequiredDocs.length > 0 && fatherIdInput && fatherIdInput.value) {
                preventTabSwitchIfDocsMissing('deceased-tab-next', fatherIdInput.value, deceasedFatherRequiredDocs,
                    'المتوفى (الأب)');
            }
            if (deceasedMotherRequiredDocs.length > 0 && motherIdInput && motherIdInput.value) {
                preventTabSwitchIfDocsMissing('deceased-tab-next', motherIdInput.value, deceasedMotherRequiredDocs,
                    'المتوفى (الأم)');
            }

            // مثال: منع الانتقال من تبويب أفراد الأسرة إلا بعد رفع الوثائق المطلوبة لكل فرد
            // (يفترض أن لكل فرد personKey خاص به)
            const familyRequiredDocs = window.familyRequiredDocs || [];
            document.querySelectorAll('.family-member-form').forEach(function(form) {
                const personIdInput = form.querySelector(
                    'input[name^="family_members["][name$="[person_id]"]');
                if (personIdInput && personIdInput.value && familyRequiredDocs.length > 0) {
                    preventTabSwitchIfDocsMissing('family-members-tab-next', personIdInput.value,
                        familyRequiredDocs, 'أفراد الأسرة');
                }
            });

            // ملاحظة: يجب ضبط معرفات الأزرار/التبويبات (مثل basic-tab-next, deceased-tab-next, family-members-tab-next) حسب المشروع الفعلي
            // ويمكنك تكرار نفس المنطق لأي تبويب آخر حسب الحاجة

        });
    </script>
@endpush

@push('scriptsCodeUserRegistration')
    <script>
        // منع ظهور خطأ "input غير قابل للتركيز" عند التحقق من الحقول المطلوبة في تبويبات مخفية
        // وتفعيل التبويب تلقائياً عند وجود خطأ في أحد حقوله

        document.addEventListener('DOMContentLoaded', function() {
            // دالة مساعدة: تفعيل تبويب حسب id
            function activateTab(tabId) {
                const tabBtn = document.getElementById(tabId);
                if (tabBtn) tabBtn.click();
            }

            // دالة عامة للتحقق من الحقول المطلوبة في تبويب معين
            function validateTabFields(tabSelector, requiredFields) {
                let firstInvalid = null;
                requiredFields.forEach(field => {
                    const el = document.querySelector(`${tabSelector} [name="${field.name}"]`);
                    if (el && !el.value) {
                        firstInvalid = el;
                    }
                });
                return firstInvalid;
            }

            // مثال: عند الضغط على زر "التالي" في بوابة المتوفين
            const deceasedNextBtn = document.getElementById('goToFamilyTabBtn');
            if (deceasedNextBtn) {
                deceasedNextBtn.addEventListener('click', function(e) {
                    // تحقق من الأب
                    const fatherFields = [{
                            name: 'father_first_name'
                        },
                        {
                            name: 'father_last_name'
                        },
                        {
                            name: 'father_id'
                        },
                        {
                            name: 'father_death_date'
                        },
                        {
                            name: 'father_death_reason'
                        },
                    ];
                    let invalid = validateTabFields('#deceased', fatherFields);
                    if (invalid) {
                        // فعّل تبويب المتوفين
                        activateTab('deceased-tab');
                        setTimeout(() => invalid.focus(), 200);
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى تعبئة جميع الحقول المطلوبة للأب.'
                        });
                        return;
                    }
                    // تحقق من الأم إذا كانت ظاهرة
                    const motherSection = document.getElementById('motherInfoSection');
                    if (motherSection && motherSection.style.display !== 'none') {
                        const motherFields = [{
                                name: 'deceased_mother_first_name'
                            },
                            {
                                name: 'deceased_mother_last_name'
                            },
                            {
                                name: 'deceased_mother_id'
                            },
                            {
                                name: 'mother_death_date'
                            },
                            {
                                name: 'mother_death_reason'
                            },
                        ];
                        invalid = validateTabFields('#motherInfoSection', motherFields);
                        if (invalid) {
                            activateTab('deceased-tab');
                            setTimeout(() => invalid.focus(), 200);
                            e.preventDefault();
                            Swal.fire({
                                icon: 'warning',
                                title: 'تنبيه',
                                text: 'يرجى تعبئة جميع الحقول المطلوبة للأم.'
                            });
                            return;
                        }
                    }
                });
            }

            // مثال: عند التحقق من أفراد الأسرة
            const familyNextBtn = document.getElementById('goToReviewTabBtn');
            if (familyNextBtn) {
                familyNextBtn.addEventListener('click', function(e) {
                    let invalid = null;
                    window.getActiveFamilyMemberForms().forEach(function(form) {
                        if (invalid) return;
                        const requiredFields = [{
                            name: 'first_name'
                        }, ];
                        requiredFields.forEach(field => {
                            const el = form.querySelector(`[name*="[${field.name}]"]`);
                            if (el && !el.value) invalid = el;
                        });
                    });
                    if (invalid) {
                        activateTab('family-members-tab');
                        setTimeout(() => invalid.focus(), 200);
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى تعبئة جميع الحقول المطلوبة لأفراد الأسرة.'
                        });
                        return;
                    }
                });
            }

            // يمكن تكرار نفس المنطق لأي تبويب آخر

            // --- منطق التحقق من رفع الوثائق الإلزامية عبر window.allDocs ---
            // دالة: التحقق من رفع جميع الوثائق الإلزامية لشخص أو بوابة معينة
            function checkRequiredDocs(personKey, requiredDocTypes) {
                if (!window.allDocs || !(window.allDocs instanceof Map)) return requiredDocTypes;
                // ابحث عن جميع المرفقات في كل المناطق (وليس فقط personKey)
                let allDocsArr = [];
                window.allDocs.forEach((arr, key) => {
                    if (key === personKey || key === String(personKey)) {
                        allDocsArr = allDocsArr.concat(arr);
                    }
                });
                // إذا لم يوجد شيء، جرب fallback: جميع المرفقات في كل المناطق (حل أخير)
                if (allDocsArr.length === 0) {
                    window.allDocs.forEach((arr) => {
                        allDocsArr = allDocsArr.concat(arr);
                    });
                }
                // فقط المرفقات المعتمدة: processedFile موجود ونوعه ليس فارغاً
                const uploadedTypes = allDocsArr
                    .filter(doc => doc.processedFile && (doc.type || doc.docType))
                    .map(doc => (doc.type || doc.docType || '').toString().trim().toLowerCase());
                return requiredDocTypes.filter(type => {
                    const normType = (type || '').toString().trim().toLowerCase();
                    return !uploadedTypes.some(upType => upType === normType);
                });
            }

            // دالة: منع الانتقال بين التبويبات إذا لم تُرفع جميع الوثائق الإلزامية
            function preventTabSwitchIfDocsMissing(tabBtnId, personKey, requiredDocTypes, tabNameAr) {
                const tabBtn = document.getElementById(tabBtnId);
                if (!tabBtn) return;
                tabBtn.addEventListener('click', function(e) {
                    const missing = checkRequiredDocs(personKey, requiredDocTypes);
                    if (missing.length > 0) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            html: 'يجب رفع جميع الوثائق الإلزامية التالية قبل الانتقال من بوابة <b>' +
                                tabNameAr +
                                '</b>:<br><ul style="text-align:right;direction:rtl;">' + missing
                                .map(m => '<li>' + m + '</li>').join('') + '</ul>'
                        });
                        // طباعة الناقص في الكونسول للتشخيص
                        console.warn('[منع الانتقال] الوثائق الناقصة:', missing, 'لـ', personKey);
                    }
                });
            }

            // مثال: منع الانتقال من تبويب البيانات الأساسية إلا بعد رفع الوثائق المطلوبة
            // (يفترض أن أنواع الوثائق الإلزامية معروفة مسبقاً)
            const basicRequiredDocs = window.basicRequiredDocs || [];
            if (basicRequiredDocs.length > 0) {
                preventTabSwitchIfDocsMissing('basic-tab-next', 'main', basicRequiredDocs, 'بيانات الوصي (المعيل)');
            }

            // مثال: منع الانتقال من تبويب المتوفين (الأب/الأم) إلا بعد رفع الوثائق المطلوبة
            // (يفترض أن لكل متوفى personKey خاص به، مثل father_id أو mother_id)
            const deceasedFatherRequiredDocs = window.deceasedFatherRequiredDocs || [];
            const deceasedMotherRequiredDocs = window.deceasedMotherRequiredDocs || [];
            const fatherIdInput = document.querySelector('input[name="father_id"]');
            const motherIdInput = document.querySelector('input[name="deceased_mother_id"]');
            if (deceasedFatherRequiredDocs.length > 0 && fatherIdInput && fatherIdInput.value) {
                preventTabSwitchIfDocsMissing('deceased-tab-next', fatherIdInput.value, deceasedFatherRequiredDocs,
                    'المتوفى (الأب)');
            }
            if (deceasedMotherRequiredDocs.length > 0 && motherIdInput && motherIdInput.value) {
                preventTabSwitchIfDocsMissing('deceased-tab-next', motherIdInput.value, deceasedMotherRequiredDocs,
                    'المتوفى (الأم)');
            }

            // مثال: منع الانتقال من تبويب أفراد الأسرة إلا بعد رفع الوثائق المطلوبة لكل فرد
            // (يفترض أن لكل فرد personKey خاص به)
            const familyRequiredDocs = window.familyRequiredDocs || [];
            document.querySelectorAll('.family-member-form').forEach(function(form) {
                const personIdInput = form.querySelector(
                    'input[name^="family_members["][name$="[person_id]"]');
                if (personIdInput && personIdInput.value && familyRequiredDocs.length > 0) {
                    preventTabSwitchIfDocsMissing('family-members-tab-next', personIdInput.value,
                        familyRequiredDocs, 'أفراد الأسرة');
                }
            });

            // ملاحظة: يجب ضبط معرفات الأزرار/التبويبات (مثل basic-tab-next, deceased-tab-next, family-members-tab-next) حسب المشروع الفعلي
            // ويمكنك تكرار نفس المنطق لأي تبويب آخر حسب الحاجة

        });
    </script>
@endpush

{{-- cropper modal - تم نقله إلى javascript.blade.php لتجنب التكرار --}}

    <script>
        document.addEventListener('invalid', function(e) {
            // إذا كان الحقل غير ظاهر أو غير قابل للتركيز
            const input = e.target;
            if ((input.offsetParent === null || input.disabled) && input.name) {
                // تفعيل التبويب المناسب تلقائياً
                if (input.name === 'deceased_mother_id' || input.closest('#motherInfoSection')) {
                    const tabBtn = document.getElementById('deceased-tab');
                    if (tabBtn) tabBtn.click();
                } else if (input.name === 'father_id' || input.closest('#deceased')) {
                    const tabBtn = document.getElementById('deceased-tab');
                    if (tabBtn) tabBtn.click();
                } else if (input.name.startsWith('family_members') || input.closest('.family-member-form')) {
                    const tabBtn = document.getElementById('family-members-tab');
                    if (tabBtn) tabBtn.click();
                }
                setTimeout(() => {
                    input.focus && input.focus();
                }, 200);
            }
        }, true);
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            let passwordScreenshotTaken = false;
            const passwordInput = document.querySelector('input[name="user_password"]');
            const passwordConfirmInput = document.querySelector('input[name="user_password_confirmation"]');
            if (passwordInput && passwordConfirmInput) {
                passwordConfirmInput.addEventListener('blur', function() {
                    if (passwordScreenshotTaken) return;
                    const pass = passwordInput.value;
                    const passConfirm = passwordConfirmInput.value;
                    if (/^\d{4}$/.test(pass) && pass === passConfirm) {
                        passwordScreenshotTaken = true;
                        setTimeout(function() {
                            html2canvas(passwordInput.parentElement).then(function(canvas) {
                                const link = document.createElement('a');
                                link.download = 'password_screenshot.png';
                                link.href = canvas.toDataURL();
                                link.click();
                            });
                        }, 200);
                    }
                });
            }

            const saveBtn = document.getElementById('saveToGoogleBtn');
            const idInput = document.getElementById('data_id_number') || document.querySelector(
                'input[name="data_id_number"]');
            const passInput = document.querySelector('input[name="user_password"]');
            if (saveBtn && idInput && passInput) {
                saveBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (!idInput.value) {
                        idInput.focus();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى إدخال رقم الهوية أولاً قبل حفظ كلمة المرور في جوجل.'
                        });
                        return;
                    }
                    if (!passInput.value) {
                        passInput.focus();
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يرجى إدخال كلمة المرور أولاً قبل الحفظ.'
                        });
                        return;
                    }
                    if (window.PasswordCredential) {
                        Swal.fire({
                            title: 'تأكيد الحفظ',
                            text: 'سيتم حفظ رقم الهوية كاسم مستخدم وكلمة المرور في مدير كلمات المرور في جوجل. هل تريد المتابعة؟',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonText: 'نعم، احفظ',
                            cancelButtonText: 'إلغاء'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                const cred = new window.PasswordCredential({
                                    id: idInput.value,
                                    password: passInput.value,
                                    name: idInput.value
                                });
                                navigator.credentials.store(cred).then(function() {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'تم الحفظ',
                                        text: 'تم حفظ كلمة المرور في مدير كلمات المرور في المتصفح (جوجل).'
                                    });
                                });
                            }
                        });
                    } else {
                        Swal.fire({
                            icon: 'info',
                            title: 'غير مدعوم',
                            text: 'هذه الميزة مدعومة فقط في بعض المتصفحات مثل جوجل كروم.'
                        });
                    }
                });
            }
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // دعم جميع بوابات رفع الملفات (بما فيها المتوفين)
            const docTypeSelects = document.querySelectorAll('.mainDocumentTypeSelect');
            docTypeSelects.forEach(function(docTypeSelect) {
                docTypeSelect.addEventListener('change', function() {
                    // ابحث عن input[type="file"] القريب بعد الـ select مباشرة (DOM traversal)
                    let fileInput = null;
                    let next = docTypeSelect.nextElementSibling;
                    while (next) {
                        if (next.classList && next.classList.contains('mainDocumentFileInput')) {
                            fileInput = next;
                            break;
                        }
                        // إذا كان العنصر عبارة عن div أو مجموعة، ابحث داخله
                        if (next.querySelector) {
                            let innerInput = next.querySelector('.mainDocumentFileInput');
                            if (innerInput) {
                                fileInput = innerInput;
                                break;
                            }
                        }
                        next = next.nextElementSibling;
                    }
                    if (!fileInput) return;
                    if (docTypeSelect.value) {
                        fileInput.style.display = '';
                        fileInput.value = '';
                        // تم تعطيل النقر التلقائي لمنع فتح النافذة مرتين
                        // fileInput.click();
                    } else {
                        fileInput.style.display = 'none';
                    }
                });
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // إضافة مسافة أسفل تبويب عرض المعلومات المدخلة
            const reviewPane = document.getElementById('review');
            if (reviewPane && !reviewPane.querySelector('#didding')) {
                const diddingDiv = document.createElement('div');
                diddingDiv.id = 'didding';
                diddingDiv.style.paddingBottom = '80px';
                reviewPane.appendChild(diddingDiv);
            }
        });
    </script>

    <script>
        // معالجة مشكلة required مع الحقول المخفية أو غير القابلة للتركيز عند إرسال أي نموذج
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('form').forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    let invalid = false;
                    form.querySelectorAll('[required]').forEach(function(input) {
                        // إذا كان الحقل غير ظاهر أو غير قابل للتركيز
                        const style = window.getComputedStyle(input);
                        if ((style.display === 'none' || input.offsetParent === null ||
                                input.disabled) && input.required) {
                            input.removeAttribute('required');
                            input.setAttribute('data-temp-required', '1');
                            invalid = true;
                        }
                    });
                    // بعد الإرسال، أعد required للحقول التي أزلناها مؤقتاً
                    if (invalid) {
                        setTimeout(function() {
                            form.querySelectorAll('[data-temp-required]').forEach(function(
                                input) {
                                input.setAttribute('required', 'required');
                                input.removeAttribute('data-temp-required');
                            });
                        }, 100);
                    }
                }, true);
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const mainForm = document.getElementById('main_form');
            if (!mainForm || mainForm.dataset.finalValidationBound === '1') return;
            mainForm.dataset.finalValidationBound = '1';

            const isTemplate = el => !!el.closest('template, #familyMemberTemplate, [data-member-index="template"], [data-index="template"]');
            const field = name => Array.from(mainForm.querySelectorAll('[name]')).find(el => el.name === name && !el.disabled && !isTemplate(el)) || null;
            const value = el => String(el?.value ?? '').trim();
            const namedValue = name => value(field(name));
            const cardField = (card, name) => card.querySelector(`[name$="[${name}]"]`);
            const familyCards = () => Array.from(typeof window.getActiveFamilyMemberForms === 'function'
                ? window.getActiveFamilyMemberForms() : mainForm.querySelectorAll('.family-member-form'))
                .filter(card => mainForm.contains(card) && !isTemplate(card));
            const additionalCards = () => Array.from(mainForm.querySelectorAll('.additional-deceased-form')).filter(card => !isTemplate(card));
            const motherNames = ['deceased_mother_id', 'deceased_mother_first_name', 'deceased_mother_second_name',
                'deceased_mother_third_name', 'deceased_mother_last_name', 'mother_death_date', 'mother_death_reason'];
            const docsFor = key => {
                const docs = window.allDocs instanceof Map ? window.allDocs.get(key) : null;
                return Array.isArray(docs) ? docs : [];
            };
            const context = () => {
                const motherSection = document.getElementById('motherInfoSection');
                const motherShown = !!motherSection && !motherSection.hidden && !motherSection.classList.contains('d-none')
                    && window.getComputedStyle(motherSection).display !== 'none';
                const motherPopulated = motherNames.some(name => namedValue(name)) || docsFor('deceased_mother').length > 0;
                const guardianIsMother = namedValue('data_relationship') === '1';
                const motherAlive = namedValue('mother_is_alive');
                return {
                    deceased: namedValue('data_section_id') === '1',
                    guardianIsMother,
                    motherAlive,
                    motherShown,
                    motherPopulated,
                    // حالة الأم هي الحكم: الحية أو الوصية لا خانة متوفاة لها، فلا تُطلب حقولها ولا تُتحقق مرفقاتها
                    motherActive: !guardianIsMother && motherAlive !== '1'
                        && (motherAlive === '0' || motherShown || motherPopulated)
                };
            };
            const cardLabel = (card, index, deceased = false) => {
                const raw = card.getAttribute(deceased ? 'data-index' : 'data-member-index');
                const number = /^\d+$/.test(raw || '') ? Number(raw) + 1 : index + 1;
                return `${deceased ? 'المتوفى الإضافي' : 'فرد الأسرة'} رقم ${number}`;
            };

            window.collectRegistrationDuplicateErrors = function() {
                const state = context();
                const entries = [];
                const add = (el, label, role) => {
                    if (el && /^\d{9}$/.test(value(el))) entries.push({ field: el, label, role });
                };
                add(field('data_id_number'), 'الوصي (المعيل)', 'guardian');
                add(field('mother_id'), 'الأم في البيانات الأساسية', 'mother');
                if (state.deceased) {
                    add(field('father_id'), 'الأب المتوفى', 'father');
                    if (state.motherActive) add(field('deceased_mother_id'), 'الأم المتوفاة', 'deceasedMother');
                    additionalCards().forEach((card, index) => add(cardField(card, 'id_number'), cardLabel(card, index, true), 'additional'));
                }
                familyCards().forEach((card, index) => add(cardField(card, 'person_id'), cardLabel(card, index), 'family'));
                const errors = [];
                entries.forEach((entry, index) => entries.slice(0, index).forEach(previous => {
                    if (value(entry.field) !== value(previous.field)) return;
                    const roles = [entry.role, previous.role];
                    if (state.guardianIsMother && roles.includes('guardian') && roles.includes('mother')) return;
                    if (!state.guardianIsMother && state.motherAlive === '0' && roles.includes('mother') && roles.includes('deceasedMother')) return;
                    errors.push({ field: previous.field, fields: [previous.field, entry.field],
                        message: `رقم الهوية مكرر بين ${previous.label} و${entry.label}.` });
                }));
                return errors;
            };

            window.collectRegistrationErrors = function() {
                const errors = [];
                const state = context();
                // مرفقات جاهزة لم تُرفع بعد: لا تُعدّ خطأً، بل يرفعها منطق الحفظ النهائي قبل الإرسال
                const pendingUploads = [];
                const pendingUploadSeen = new Set();
                const add = (el, message) => errors.push({ field: el, message });
                const requireField = (el, label) => {
                    if (!value(el)) add(el, `يرجى استكمال ${label}.`);
                };
                const requireNamed = (name, label) => requireField(field(name), label);
                const checkId = (el, label) => {
                    if (value(el) && !/^\d{9}$/.test(value(el))) add(el, `${label} يجب أن يتكون من تسعة أرقام بالضبط.`);
                };
                const checkDate = (el, label) => {
                    const dateValue = value(el);
                    if (!dateValue) return;
                    const date = new Date(`${dateValue}T00:00:00`);
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    const parts = dateValue.split('-').map(Number);
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateValue) || Number.isNaN(date.getTime())
                        || date.getFullYear() !== parts[0] || date.getMonth() + 1 !== parts[1] || date.getDate() !== parts[2]) {
                        add(el, `${label} غير صحيح.`);
                    } else if (date > today) {
                        add(el, `${label} لا يمكن أن يكون في المستقبل.`);
                    }
                };
                const mainRequired = {
                    data_section_id: 'قسم الوصي (المعيل)', data_id_number: 'رقم هوية الوصي (المعيل)',
                    data_first_name: 'الاسم الأول للوصي (المعيل)', data_father_name: 'اسم الأب للوصي (المعيل)',
                    data_grand_father_name: 'اسم الجد للوصي (المعيل)', data_family_name: 'اسم العائلة للوصي (المعيل)',
                    data_relationship: 'صلة قرابة الوصي (المعيل)', data_birth_date: 'تاريخ ميلاد الوصي (المعيل)',
                    data_gender: 'جنس الوصي (المعيل)', data_phone_number: 'رقم هاتف الوصي (المعيل)',
                    data_marital_status: 'الحالة الاجتماعية للوصي (المعيل)', data_displacement_status: 'حالة النزوح للوصي (المعيل)',
                    data_current_address: 'العنوان الحالي للوصي (المعيل)', data_city: 'مدينة الوصي (المعيل)',
                    data_health_status: 'الحالة الصحية للوصي (المعيل)', data_province: 'محافظة الوصي (المعيل) باختيار المدينة'
                };
                Object.entries(mainRequired).forEach(([name, label]) => requireNamed(name, label));
                checkId(field('data_id_number'), 'رقم هوية الوصي (المعيل)');
                checkDate(field('data_birth_date'), 'تاريخ ميلاد الوصي (المعيل)');
                [['data_phone_number', 'رقم هاتف الوصي (المعيل)'], ['data_alt_phone_number', 'رقم الهاتف البديل']].forEach(([name, label]) => {
                    const el = field(name);
                    if ((value(el) && !/^05\d{8}$/.test(value(el))) || el?.validity?.badInput) {
                        add(el, `${label} يجب أن يتكون من عشرة أرقام ويبدأ بصفر ثم خمسة.`);
                    }
                });

                if (!state.guardianIsMother) {
                    Object.entries({ mother_id: 'رقم هوية الأم', mother_first_name: 'الاسم الأول للأم',
                        mother_second_name: 'اسم الأب للأم', mother_third_name: 'اسم الجد للأم',
                        mother_last_name: 'اسم عائلة الأم', mother_is_alive: 'حالة الأم على قيد الحياة' })
                        .forEach(([name, label]) => requireNamed(name, label));
                }
                checkId(field('mother_id'), 'رقم هوية الأم');
                if (state.guardianIsMother && namedValue('mother_id') && namedValue('data_id_number')
                    && namedValue('mother_id') !== namedValue('data_id_number')) {
                    add(field('data_id_number'), 'رقم هوية الأم في البيانات الأساسية يجب أن يطابق رقم هوية الوصي عندما تكون الوصية هي الأم.');
                }

                const family = familyCards();
                if (!family.length) add(document.getElementById('addFamilyMember'), 'يرجى إضافة فرد واحد على الأقل إلى أفراد الأسرة.');
                family.forEach((card, index) => {
                    const label = cardLabel(card, index);
                    Object.entries({ first_name: 'الاسم الأول', last_name: 'اسم العائلة', person_birth_date: 'تاريخ الميلاد', person_gender: 'الجنس' })
                        .forEach(([name, title]) => requireField(cardField(card, name), `${title} — ${label}`));
                    checkId(cardField(card, 'person_id'), `رقم الهوية — ${label}`);
                    checkDate(cardField(card, 'person_birth_date'), `تاريخ الميلاد — ${label}`);
                });

                if (state.deceased) {
                    Object.entries({ father_id: 'رقم هوية الأب المتوفى', father_first_name: 'الاسم الأول للأب المتوفى',
                        father_last_name: 'اسم عائلة الأب المتوفى', father_death_date: 'تاريخ وفاة الأب', father_death_reason: 'سبب وفاة الأب' })
                        .forEach(([name, label]) => requireNamed(name, label));
                    checkId(field('father_id'), 'رقم هوية الأب المتوفى');
                    checkDate(field('father_death_date'), 'تاريخ وفاة الأب');
                    if (state.motherShown && !state.guardianIsMother && state.motherPopulated && state.motherAlive === '1') {
                        // الاعتراض على الخانة نفسها لا على صلة القرابة، مطابقاً لرسالة الخادم
                        add(field('deceased_mother_id'), 'لا تُقبل خانة بيانات الأم المتوفاة لأن الأم قيد الحياة في البيانات الأساسية. صحّحي حالة الأم أو أفرغي الخانة.');
                    }
                    if (state.motherActive) {
                        Object.entries({ deceased_mother_id: 'رقم هوية الأم المتوفاة', deceased_mother_first_name: 'الاسم الأول للأم المتوفاة',
                            deceased_mother_last_name: 'اسم عائلة الأم المتوفاة', mother_death_date: 'تاريخ وفاة الأم', mother_death_reason: 'سبب وفاة الأم' })
                            .forEach(([name, label]) => requireNamed(name, label));
                        checkId(field('deceased_mother_id'), 'رقم هوية الأم المتوفاة');
                        checkDate(field('mother_death_date'), 'تاريخ وفاة الأم');
                        if (state.motherAlive === '0' && namedValue('mother_id') && namedValue('deceased_mother_id')
                            && namedValue('mother_id') !== namedValue('deceased_mother_id')) {
                            add(field('deceased_mother_id'), 'رقم هوية الأم المتوفاة يجب أن يطابق رقم هوية الأم في البيانات الأساسية.');
                        }
                    }
                    additionalCards().forEach((card, index) => {
                        const label = cardLabel(card, index, true);
                        Object.entries({ id_number: 'رقم الهوية', first_name: 'الاسم الأول', last_name: 'اسم العائلة',
                            relationship: 'صلة القرابة', death_date: 'تاريخ الوفاة', death_reason: 'سبب الوفاة' })
                            .forEach(([name, title]) => requireField(cardField(card, name), `${title} — ${label}`));
                        checkId(cardField(card, 'id_number'), `رقم الهوية — ${label}`);
                        checkDate(cardField(card, 'death_date'), `تاريخ الوفاة — ${label}`);
                    });
                }
                errors.push(...window.collectRegistrationDuplicateErrors());

                const validTempPath = path => typeof path === 'string' && path === path.trim()
                    && path.includes('/') && !/^[\/\\]|[:<>\x00-\x1f?#]/.test(path)
                    && path.split(/[\/\\]/).every(part => part && part !== '.' && part !== '..');
                // personId لا يُقارن عمداً: يُلتقط وقت الرفع ويتقادم عند تعديل رقم الهوية لاحقاً،
                // بينما يربط الخادم المرفق بمفتاح المنطقة (personKey) وليس بـ personId.
                // تُعاد «علة» كل مرفق لتمييز رسالة الانتظار عن الفشل عن عدم الصلاحية.
                const documentIssue = (doc, key) => {
                    if (!doc) return 'invalid';
                    if (doc.status === 'failed') return 'failed';
                    if (doc.status !== 'completed' || !doc.processedFile) return 'processing';
                    if (['pending', 'processing', 'uploading'].includes(doc.uploadStatus)) return 'uploading';
                    if (doc.personKey && doc.personKey !== key) return 'invalid';
                    if (doc.tempPath) return validTempPath(doc.tempPath) ? null : 'invalid';
                    return (doc.processedFile instanceof Blob && doc.processedFile.size > 0) ? null : 'invalid';
                };
                const people = new Map([['main', { label: 'الوصي (المعيل)', id: namedValue('data_id_number') }]]);
                family.forEach((card, index) => {
                    const zone = card.querySelector('[data-upload-zone]');
                    if (zone) people.set(zone.dataset.uploadZone, { label: cardLabel(card, index), id: value(cardField(card, 'person_id')) });
                });
                if (state.deceased) {
                    people.set('deceased_father', { label: 'الأب المتوفى', id: namedValue('father_id') });
                    if (state.motherActive) people.set('deceased_mother', { label: 'الأم المتوفاة', id: namedValue('deceased_mother_id') });
                    additionalCards().forEach((card, index) => {
                        const zone = card.querySelector('[data-upload-zone]');
                        if (zone) people.set(zone.dataset.uploadZone, { label: cardLabel(card, index, true), id: value(cardField(card, 'id_number')) });
                    });
                }
                mainForm.querySelectorAll('[data-upload-zone]').forEach(zone => {
                    if (isTemplate(zone)) return;
                    const key = zone.dataset.uploadZone;
                    const person = people.get(key);
                    const select = zone.querySelector('.mainDocumentTypeSelect');
                    if (!person || !select) return;
                    const options = Array.from(select.options).filter(option => option.value && !option.disabled
                        && !option.closest('optgroup[disabled]') && option.dataset.enabled !== 'false' && option.dataset.enabled !== '0');
                    const tasks = docsFor(key);
                    const enabledTasks = tasks.filter(doc => doc && options.some(option => option.value === String(doc.type || doc.docType || '')));
                    const issueGroups = { failed: 0, processing: 0, invalid: 0 };
                    const queuePendingUpload = doc => {
                        if (!doc || pendingUploadSeen.has(doc)) return;
                        pendingUploadSeen.add(doc);
                        pendingUploads.push({ doc, key, label: person.label });
                    };
                    tasks.forEach(doc => {
                        const issue = documentIssue(doc, key);
                        if (issue === 'uploading') {
                            // رفع جارٍ أو لم يبدأ: يُنتظر/يُستكمل عند الحفظ النهائي مع شريط تقدم
                            queuePendingUpload(doc);
                            return;
                        }
                        if (issue) {
                            issueGroups[issue]++;
                            return;
                        }
                        // مكتمل القصّ وبلا مسار مؤقت (كان يُرسل مضمّناً): يُرفع قبل الحفظ
                        if (doc && doc.status === 'completed' && doc.processedFile && !doc.tempPath) {
                            queuePendingUpload(doc);
                        }
                    });
                    if (issueGroups.failed) {
                        add(select, `مرفق فشلت معالجته — ${person.label}. استخدم زر «إعادة المحاولة» على بطاقته أو احذفه وأعد رفعه.`);
                    }
                    if (issueGroups.processing) {
                        add(select, `معالجة مرفق ما زالت جارية — ${person.label}. يرجى الانتظار ثم إعادة الحفظ.`);
                    }
                    if (issueGroups.invalid) {
                        add(select, `يرجى إكمال معالجة ورفع المرفقات أو حذف المرفق غير الصالح وإعادة رفعه — ${person.label}.`);
                    }
                    options.filter(option => option.dataset.required === 'true').forEach(option => {
                        const matching = enabledTasks.filter(doc => String(doc.type || doc.docType || '') === option.value);
                        if (matching.length) return;
                        const title = option.textContent.replace(/[★*]/g, '').replace(/\(إجباري\)/g, '').trim();
                        add(select, `يرجى رفع الوثيقة المطلوبة: ${title || 'وثيقة إلزامية'} — ${person.label}.`);
                    });
                });
                errors.pendingUploads = pendingUploads;
                return errors;
            };

            const markedFields = new Set();
            let validationModalOpen = false;
            const focusInvalidField = el => {
                if (!el || !el.isConnected) return;
                if (el.type === 'hidden' || el.disabled) el = field('data_city') || field('data_id_number');
                const motherSection = el.closest('#motherInfoSection, #motherSection');
                if (motherSection) {
                    motherSection.hidden = false;
                    motherSection.classList.remove('d-none');
                    motherSection.style.display = 'block';
                    motherSection.style.opacity = '1';
                }
                const focus = () => { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); el.focus({ preventScroll: true }); };
                const pane = el.closest('.tab-pane');
                const tab = pane && document.getElementById(pane.getAttribute('aria-labelledby'));
                if (pane && !pane.classList.contains('active') && tab && window.bootstrap?.Tab) {
                    tab.addEventListener('shown.bs.tab', focus, { once: true });
                    (window.bootstrap.Tab.getInstance(tab) || new window.bootstrap.Tab(tab)).show();
                } else {
                    focus();
                }
            };
            window.showRegistrationValidationErrors = function(errors) {
                if (!errors.length) return;
                errors.forEach(error => (error.fields || [error.field]).filter(Boolean).forEach(el => {
                    if (!el.classList.contains('is-invalid')) markedFields.add(el);
                    el.classList.add('is-invalid');
                    el.classList.remove('is-valid');
                }));
                if (validationModalOpen) return;
                const list = document.createElement('ul');
                list.dir = 'rtl';
                list.style.textAlign = 'right';
                errors.forEach(error => {
                    const item = document.createElement('li');
                    item.textContent = error.message;
                    list.appendChild(item);
                });
                validationModalOpen = true;
                Swal.fire({ icon: 'warning', title: 'يرجى استكمال التسجيل', html: list, confirmButtonText: 'حسناً',
                    returnFocus: false,
                    didClose: () => {
                        validationModalOpen = false;
                        focusInvalidField(errors.find(error => error.field)?.field);
                    }
                });
            };

            // نافذة استكمال رفع المرفقات قبل الحفظ النهائي:
            // تعرض كل مرفق غير مرفوع مع شريط تقدمه، ثم تكمل الحفظ تلقائياً بعد اكتمال الرفع.
            let pendingUploadFlowActive = false;
            window.runPendingAttachmentsUploadFlow = function(pending) {
                if (pendingUploadFlowActive) return;
                if (!pending || !pending.length || typeof window.startChunkUpload !== 'function') return;
                pendingUploadFlowActive = true;
                if (typeof window.isSubmitting !== 'undefined') window.isSubmitting = false;

                // بدء رفع المرفقات المتوقفة (قصّها مكتمل وبلا مسار مؤقت)
                pending.forEach(item => {
                    const doc = item.doc;
                    if (!doc || doc.status !== 'completed' || !doc.processedFile || doc.tempPath) return;
                    if (doc.uploadStatus === 'uploading') return;
                    try {
                        window.startChunkUpload(doc, item.key);
                    } catch (err) {
                        console.warn('[pendingUploads] تعذر بدء الرفع:', err);
                    }
                });

                const rows = [];
                let stopped = false;
                let intervalId = null;
                let timeoutId = null;

                const stateOf = doc => {
                    if (!doc) return { done: false, failed: false, pct: 0, text: 'غير متاح' };
                    if (doc.status === 'failed') return { done: false, failed: true, pct: 100, text: 'فشلت المعالجة' };
                    if (doc.tempPath) return { done: true, failed: false, pct: 100, text: 'تم الرفع' };
                    if (doc.uploadStatus === 'error') return { done: false, failed: true, pct: 100, text: 'فشل الرفع' };
                    if (doc.uploadStatus === 'uploading') {
                        const pct = Math.max(0, Math.min(100, doc.uploadProgress || 0));
                        return { done: false, failed: false, pct, text: `جارٍ الرفع ${pct}%` };
                    }
                    return { done: false, failed: false, pct: 0, text: 'بانتظار بدء الرفع' };
                };

                const stopTimers = () => {
                    if (intervalId) { clearInterval(intervalId); intervalId = null; }
                    if (timeoutId) { clearTimeout(timeoutId); timeoutId = null; }
                };

                const finish = result => {
                    if (stopped) return;
                    stopped = true;
                    pendingUploadFlowActive = false;
                    stopTimers();
                    if (result === 'done') {
                        Swal.close();
                        setTimeout(() => {
                            if (typeof mainForm.requestSubmit === 'function') {
                                mainForm.requestSubmit();
                            } else {
                                mainForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                            }
                        }, 150);
                        return;
                    }
                    Swal.update({
                        icon: 'error',
                        title: result === 'timeout' ? 'تعذّر إكمال الرفع' : 'تعذّر رفع بعض المرفقات',
                        showConfirmButton: true,
                        confirmButtonText: 'إغلاق',
                        allowOutsideClick: true,
                        allowEscapeKey: true
                    });
                };

                Swal.fire({
                    icon: 'info',
                    title: 'جارٍ استكمال رفع المرفقات',
                    html: '<div dir="rtl" style="text-align:right;"><div id="pendingUploadsSummary" class="fw-bold mb-2"></div><div id="pendingUploadsList"></div></div>',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        const list = document.getElementById('pendingUploadsList');
                        const summary = document.getElementById('pendingUploadsSummary');
                        if (!list || !summary) return;

                        pending.forEach(item => {
                            const row = document.createElement('div');
                            row.style.marginBottom = '10px';

                            const head = document.createElement('div');
                            head.className = 'd-flex justify-content-between small';
                            head.style.gap = '8px';

                            const nameEl = document.createElement('span');
                            nameEl.textContent = `${(item.doc && (item.doc.docTypeName || item.doc.docType)) || 'وثيقة'} — ${item.label || ''}`;

                            const percentEl = document.createElement('span');
                            percentEl.className = 'small text-muted';
                            percentEl.textContent = '...';

                            head.appendChild(nameEl);
                            head.appendChild(percentEl);

                            const bar = document.createElement('div');
                            bar.className = 'progress mt-1';
                            bar.style.height = '6px';

                            const barFill = document.createElement('div');
                            barFill.className = 'progress-bar bg-success progress-bar-striped progress-bar-animated';
                            barFill.style.width = '2%';
                            barFill.setAttribute('role', 'progressbar');

                            bar.appendChild(barFill);
                            row.appendChild(head);
                            row.appendChild(bar);
                            list.appendChild(row);
                            rows.push({ item, percentEl, barFill });
                        });

                        const update = () => {
                            let doneCount = 0;
                            let failed = false;
                            rows.forEach(row => {
                                const st = stateOf(row.item.doc);
                                if (st.done) doneCount++;
                                if (st.failed) failed = true;
                                row.percentEl.textContent = st.text;
                                row.percentEl.className = 'small ' + (st.failed ? 'text-danger' : 'text-muted');
                                row.barFill.style.width = (st.done ? 100 : Math.max(2, st.pct)) + '%';
                                row.barFill.classList.toggle('bg-success', !st.failed);
                                row.barFill.classList.toggle('bg-danger', st.failed);
                            });
                            summary.textContent = `تم رفع ${doneCount} من ${rows.length}`;
                            if (failed) { finish('failed'); return; }
                            if (doneCount === rows.length) finish('done');
                        };

                        update();
                        if (!stopped) intervalId = setInterval(update, 400);
                        if (!stopped) timeoutId = setTimeout(() => finish('timeout'), 180000);
                    },
                    willClose: () => {
                        pendingUploadFlowActive = false;
                        stopTimers();
                    }
                });
            };

            // تنبيهات لا تمنع الحفظ: الخادم يفرّغ خانة الأم المتوفاة ويكمل التسجيل
            window.collectRegistrationNotices = function() {
                const state = context();
                const notices = [];
                if (!state.deceased || !state.motherPopulated) return notices;
                if (state.guardianIsMother) {
                    notices.push('المعيل هو الأم نفسها: سيتم تجاهل بيانات خانة الأم المتوفاة ومرفقاتها.');
                } else if (state.motherAlive === '1' && !state.motherShown) {
                    notices.push('خانة بيانات الأم المتوفاة مخفية: سيتم تجاهل بياناتها ومرفقاتها.');
                }
                return notices;
            };
            let lastNoticeShownAt = 0;
            window.showRegistrationNotices = function(notices) {
                if (!Array.isArray(notices) || !notices.length || Date.now() - lastNoticeShownAt < 1500) return;
                lastNoticeShownAt = Date.now();
                const list = document.createElement('ul');
                list.dir = 'rtl';
                list.style.textAlign = 'right';
                notices.forEach(text => {
                    const item = document.createElement('li');
                    item.textContent = text;
                    list.appendChild(item);
                });
                Swal.fire({ toast: true, position: 'top-end', icon: 'info', title: 'تنبيه قبل الحفظ', html: list,
                    showConfirmButton: false, timer: 7000, timerProgressBar: true });
            };

            window.validateRegistrationBeforeSubmit = function() {
                markedFields.forEach(el => el.classList.remove('is-invalid'));
                markedFields.clear();
                const errors = window.collectRegistrationErrors();
                const pendingUploads = Array.isArray(errors.pendingUploads) ? errors.pendingUploads : [];
                if (!errors.length) {
                    window.showRegistrationNotices(window.collectRegistrationNotices());
                    if (pendingUploads.length && typeof window.runPendingAttachmentsUploadFlow === 'function') {
                        window.runPendingAttachmentsUploadFlow(pendingUploads);
                        return false;
                    }
                    return true;
                }
                if (mainForm.dataset.inflight !== '1') window.isSubmitting = false;
                window.showRegistrationValidationErrors(errors);
                return false;
            };

            // الالتقاط قبل معالجات الحفظ الأخرى، دون التدخل في حفظ المسودة.
            const guardFinalSubmit = e => {
                if (mainForm.dataset.inflight === '1' || !window.validateRegistrationBeforeSubmit()) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            };
            window.addEventListener('submit', e => {
                if (e.target === mainForm) guardFinalSubmit(e);
            }, true);
            window.addEventListener('click', e => {
                if (e.target instanceof Element && e.target.closest('#finalSaveBtn, #submitFormBtn')) guardFinalSubmit(e);
            }, true);

            // 🔒 تحرير قفل الإرسال — يُستدعى في جميع مسارات الخطأ للسماح بمحاولة جديدة
            const releaseSubmitLock = function() {
                mainForm.dataset.inflight = '';
                if (typeof window.isSubmitting !== 'undefined') {
                    window.isSubmitting = false;
                }
            };

            mainForm.addEventListener('submit', function(e) {
                // منع الإرسال الافتراضي
                e.preventDefault();
                if (!window.validateRegistrationBeforeSubmit()) {
                    e.stopImmediatePropagation();
                    return;
                }

                // 🛑 طلب سابق ما يزال قيد التنفيذ — تجاهل النقرات المتكررة (منع الإرسال المزدوج)
                if (mainForm.dataset.inflight === '1') {
                    console.warn('⛔ تجاهل محاولة إرسال مكررة: يوجد طلب قيد التنفيذ');
                    return;
                }
                mainForm.dataset.inflight = '1';
                // جمع جميع البيانات في FormData
                const formData = new FormData(mainForm);

                // حذف أي بيانات أفراد أسرة قديمة من FormData
                Array.from(formData.keys()).forEach(key => {
                    if (key.startsWith('family_members')) {
                        formData.delete(key);
                    }
                });

                // جمع بيانات أفراد الأسرة من الصفوف الفعّالة (مصدر الحالة: window.activeFamilyMemberIndexes)
                window.getActiveFamilyMemberForms().forEach(function(form, idx) {
                    form.querySelectorAll('[name]').forEach(function(input) {
                        const name = input.name;
                        const value = input.value;
                        if (name.startsWith('family_members[')) {
                            formData.append(name, value);
                        }
                    });
                });

                // 🆕 حذف أي بيانات متوفين إضافيين قديمة من FormData
                Array.from(formData.keys()).forEach(key => {
                    if (key.startsWith('additional_deceased')) {
                        formData.delete(key);
                    }
                });

                // 🆕 جمع بيانات المتوفين الإضافيين من النماذج المولدة ديناميكياً
                let additionalDeceasedDebug = [];
                document.querySelectorAll('.additional-deceased-form').forEach(function(form, idx) {
                    console.log(`🔵 [manageForm] جمع بيانات متوفي إضافي #${idx}:`, form);
                    form.querySelectorAll('[name]').forEach(function(input) {
                        const name = input.name;
                        const value = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
                        if (name.startsWith('additional_deceased[')) {
                            formData.append(name, value);
                            console.log(`   📋 ${name} = ${value}`);
                            additionalDeceasedDebug.push({ name, value });
                        }
                    });
                });
                console.log('🟢 [manageForm] جميع بيانات المتوفين الإضافيين:', additionalDeceasedDebug);

                // حذف أي مرفقات قديمة من FormData
                Array.from(formData.keys()).forEach(key => {
                    if (key.startsWith('attachments')) {
                        formData.delete(key);
                    }
                });

                // جمع جميع المرفقات من window.allDocs بشكل ديناميكي لأي شخص أو بوابة
                let attachIndex = 0;
                let attachmentsDebug = [];
                // 🛡️ منع التكرار: نفس المستند قد يظهر في أكثر من مفتاح (بوابة + رقم الهوية)
                // أو يتكرر بعد عمليات الحفظ/الاسترجاع بين التبويبات.
                const seenAttachments = new Set();
                if (window.allDocs && window.allDocs instanceof Map) {
                    window.allDocs.forEach((docsArr, personKey) => {
                        docsArr.forEach(doc => {
                            if (!doc || typeof doc !== 'object' || !doc.processedFile) {
                                return;
                            }
                            // استخدم doc.type أو doc.docType
                            const docTypeVal = doc.type || doc.docType;
                            if (!docTypeVal || docTypeVal === 'undefined') {
                                console.error('❌ مرفق بدون نوع وثيقة (type):', doc);
                            }

                            const processedFile = doc.processedFile;
                            const isRealFile = (typeof Blob !== 'undefined' && processedFile instanceof Blob);

                            // تجاهل أي مرفق ليس ملفاً فعلياً ولا يملك مساراً مؤقتاً (قيمة منطقية مثل true)
                            if (!doc.tempPath && !isRealFile) {
                                console.warn('⚠️ تجاهل مرفق غير صالح (ليس ملفاً فعلياً):', doc);
                                return;
                            }

                            // مفتاح التوقيع: الشخص + نوع الوثيقة + هوية الملف (الاسم + الحجم) أو المسار المؤقت
                            const dupFileName = (doc.originalFile && doc.originalFile.name) || (isRealFile && processedFile.name) || '';
                            const dupFileSize = (isRealFile && processedFile.size) || 0;
                            const dedupKey = `${doc.personId || ''}|${docTypeVal}|${dupFileName}|${dupFileSize}|${doc.tempPath || ''}`;
                            if (seenAttachments.has(dedupKey)) {
                                console.warn('⛔ تم استبعاد مرفق مكرر قبل الإرسال:', { personKey, dedupKey });
                                return;
                            }
                            seenAttachments.add(dedupKey);

                            if (doc.tempPath) {
                                formData.append(`attachments[${attachIndex}][temp_path]`, doc.tempPath);
                                const originalName = (doc.originalFile && doc.originalFile.name) || (doc.processedFile && doc.processedFile.name) || 'file';
                                formData.append(`attachments[${attachIndex}][stored_file_name]`, originalName);
                            } else {
                                formData.append(`attachments[${attachIndex}][file]`, doc.processedFile);
                                formData.append(`attachments[${attachIndex}][stored_file_name]`, doc.processedFile.name);
                            }
                            formData.append(`attachments[${attachIndex}][person_identity_number]`, personKey);
                            formData.append(`attachments[${attachIndex}][file_type]`, docTypeVal);
                            formData.append(`attachments[${attachIndex}][file_id_number]`, doc.fileId || '');
                            attachmentsDebug.push({
                                idx: attachIndex,
                                name: doc.processedFile.name,
                                type: docTypeVal,
                                personId: doc.personId,
                                fileId: doc.fileId,
                                isImage: doc.processedFile.type && doc
                                    .processedFile.type.startsWith('image/')
                            });
                            console.log('🟡 سيتم إرسال هذا المرفق:', {
                                idx: attachIndex,
                                name: doc.processedFile.name,
                                type: docTypeVal,
                                personId: doc.personId,
                                fileId: doc.fileId,
                                isImage: doc.processedFile.type && doc
                                    .processedFile.type.startsWith('image/')
                            });
                            attachIndex++;
                        });
                    });
                }
                // طباعة جميع المرفقات قبل الإرسال النهائي
                console.log('🟢 جميع المرفقات المرسلة فعلياً (window.allDocs):', Array.from(window.allDocs
                    .entries()));


                // تم تعطيل التحقق من وجود مرفق واحد على الأقل قبل الحفظ نهائيًا بناءً على طلب التعديلات.

                // طباعة جميع المرفقات التي ستُرسل (للتأكد من محتوى FormData)
                console.log('🟠 جميع المرفقات التي ستُرسل (attachmentsDebug):', attachmentsDebug);

                // طباعة جميع المفاتيح في FormData (للتأكد النهائي)
                for (let pair of formData.entries()) {
                    if (pair[0].startsWith('attachments')) {
                        console.log('🟣 FormData attachment:', pair[0], pair[1]);
                    }
                }

                const escapeResponseText = text => {
                    const element = document.createElement('span');
                    element.textContent = window.portalSafeMessage(text, 'تعذر حفظ الطلب. يرجى مراجعة البيانات وإعادة المحاولة.');
                    return element.innerHTML;
                };
                fetch(mainForm.action, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                            'Accept': 'application/json'
                        }
                    })
                    .then(async response => {
                        let data;
                        const contentType = response.headers.get('content-type');

                        try {
                            // محاولة قراءة JSON
                            data = await response.clone().json();
                        } catch {
                            // إذا فشل، اقرأ كنص
                            data = await response.text();
                        }

                        return {
                            data,
                            status: response.status,
                            ok: response.ok
                        };
                    })
                    .then(({ data, status, ok }) => {
                        // إغلاق رسالة الانتظار
                        Swal.close();

                        // معالجة أخطاء المرفقات الإجبارية (missing_documents)
                        if (typeof data === 'object' && data && data.success === false && data.missing_documents && data.missing_documents.length > 0) {
                            let docsList = data.missing_documents.map(doc => `<li style="margin: 5px 0; padding: 4px 8px; background: #fff3cd; border-radius: 4px; border-right: 3px solid #ffc107;">${escapeResponseText(doc)}</li>`).join('');
                            Swal.fire({
                                icon: 'warning',
                                title: 'مرفقات ناقصة',
                                html: `<div style="text-align: right;">
                                    <p style="margin-bottom: 10px; font-weight: bold;">${escapeResponseText(data.message || 'يجب رفع ملف واحد على الأقل لكل نوع وثيقة:')}</p>
                                    <ul style="list-style: none; padding: 0; margin: 0;">${docsList}</ul>
                                </div>`,
                                footer: data.error_reference
                                    ? `<small>رمز المتابعة: <b>${escapeResponseText(data.error_reference)}</b> — اذكره للإدارة عند التواصل.</small>`
                                    : '',
                                confirmButtonText: 'حسناً',
                                customClass: {
                                    htmlContainer: 'text-start'
                                }
                            });

                            releaseSubmitLock();
                            return;
                        }

                        // معالجة أخطاء الـ validation (422)
                        if (status === 422) {
                            const structured = (typeof data === 'object' && data) ? data : {};
                            const fieldReasons = Array.isArray(structured.error_fields) ? structured.error_fields : [];

                            // الأسباب توضع في صفحة النموذج (مع زر «اذهب إلى الحقل» ورمز المتابعة)
                            // بدل نافذة تُغلق فينسى المستخدم أي حقل يقصد.
                            if (fieldReasons.length > 0 && typeof window.portalRejectionShow === 'function') {
                                window.portalRejectionShow({
                                    message: structured.message || '',
                                    fields: fieldReasons,
                                    reference: structured.error_reference || ''
                                });

                                releaseSubmitLock();
                                return;
                            }

                            let errorMessage = 'يوجد أخطاء في البيانات المدخلة:';
                            let errorDetails = '';

                            if (typeof data === 'object' && data.errors) {
                                // Laravel validation errors
                                const errors = Object.values(data.errors);
                                errorDetails = '<ul style="text-align: right; margin: 10px 0;">';
                                errors.forEach(errorArray => {
                                    if (Array.isArray(errorArray)) {
                                        errorArray.forEach(error => {
                                            errorDetails += `<li>${escapeResponseText(error)}</li>`;
                                        });
                                    }
                                });
                                errorDetails += '</ul>';
                            } else if (typeof data === 'object' && data.message) {
                                errorDetails = escapeResponseText(data.message);
                            } else if (typeof data === 'object' && data.error) {
                                errorDetails = escapeResponseText(data.error);
                            }

                            Swal.fire({
                                icon: 'error',
                                title: 'لم يتم حفظ الطلب',
                                html: errorMessage + errorDetails,
                                footer: structured.error_reference
                                    ? `<small>رمز المتابعة: <b>${escapeResponseText(structured.error_reference)}</b> — اذكره للإدارة عند التواصل.</small>`
                                    : '',
                                confirmButtonText: 'حسناً',
                                customClass: {
                                    htmlContainer: 'text-start'
                                }
                            });

                            // إعادة تعيين isSubmitting للسماح بإعادة المحاولة
                            releaseSubmitLock();
                            return;
                        }

                        // معالجة أخطاء السيرفر (500)
                        if (status === 500) {
                            let errorMsg = 'حدث خطأ أثناء الحفظ';
                            if (typeof data === 'object' && data.error) {
                                errorMsg = data.error;
                            } else if (typeof data === 'object' && data.message) {
                                errorMsg = data.message;
                            }

                            const safeMsg = window.portalSafeMessage(errorMsg, 'تعذر حفظ الطلب الآن. يرجى إعادة المحاولة لاحقاً.');
                            const reference = (typeof data === 'object' && data.error_reference) ? data.error_reference : '';

                            if (typeof window.portalRejectionShow === 'function') {
                                window.portalRejectionShow({ message: safeMsg, fields: [], reference: reference });
                            }

                            Swal.fire({
                                icon: 'error',
                                title: 'لم يتم حفظ الطلب',
                                text: safeMsg,
                                footer: reference
                                    ? `<small>رمز المتابعة: <b>${escapeResponseText(reference)}</b> — اذكره للإدارة عند التواصل.</small>`
                                    : '',
                                confirmButtonText: 'حسناً'
                            });

                            // إعادة تعيين isSubmitting للسماح بإعادة المحاولة
                            releaseSubmitLock();
                            return;
                        }

                        // إذا كانت الاستجابة JSON وبها success=true
                        if (typeof data === 'object' && data && data.success === true && ok) {
                            window.registrationSavedSuccessfully = true;
                            if (window.RegDraft) {
                                window.RegDraft.markSubmitting();
                                window.RegDraft.forget(window.RegDraft.pageKey());
                            }
                            if (data.redirect) {
                                window.location.href = data.redirect;
                                return;
                            }
                            window.location.reload();
                        }
                        // إذا كانت الاستجابة نصية والكود 200 فقط
                        else if (status === 200 && ok && typeof data === 'string') {
                            window.location.reload();
                        }
                        // انتهاء الجلسة (419): رسالة واضحة بدل الخطأ العام
                        else if (status === 419) {
                            Swal.fire({
                                icon: 'error',
                                title: 'انتهت الجلسة',
                                text: 'انتهت صلاحية الجلسة. حدّث الصفحة ثم أعد المحاولة؛ قد يلزم إعادة إرفاق الوثائق.'
                            });
                            releaseSubmitLock();
                            return;
                        }
                        // إذا كانت هناك أخطاء أخرى
                        else if (!ok) {
                            console.error('استجابة غير ناجحة من السيرفر:', { status, data });
                            const otherRef = (typeof data === 'object' && data && data.error_reference) ? data.error_reference : '';
                            const otherMsg = window.portalSafeMessage(data?.error || data?.message, 'لم يحفظ الموقع طلبك. بياناتك باقية في الصفحة، أعد المحاولة.');

                            if (typeof window.portalRejectionShow === 'function') {
                                window.portalRejectionShow({ message: otherMsg, fields: [], reference: otherRef });
                            }

                            Swal.fire({
                                icon: 'error',
                                title: 'لم يتم حفظ الطلب',
                                text: otherMsg,
                                footer: otherRef
                                    ? `<small>رمز المتابعة: <b>${escapeResponseText(otherRef)}</b> — اذكره للإدارة عند التواصل.</small>`
                                    : '',
                                confirmButtonText: 'حسناً'
                            });

                            // إعادة تعيين isSubmitting للسماح بإعادة المحاولة
                            releaseSubmitLock();
                        } else {
                            // اطبع الاستجابة في الـ console لتسهيل التشخيص
                            console.error('استجابة غير متوقعة من السيرفر:', data);
                            Swal.fire({
                                icon: 'error',
                                title: 'لم يتأكد الموقع من الحفظ',
                                text: 'لم يستطع الموقع تأكيد حفظ الطلب. انتظر لحظة ثم أعد المحاولة؛ إن ظهر رقم ملف فطلبك محفوظ ولا تحتاج لإعادة إرساله.',
                                confirmButtonText: 'تحققت، سأعيد المحاولة'
                            });

                            // إعادة تعيين isSubmitting للسماح بإعادة المحاولة
                            releaseSubmitLock();
                        }
                    })
                    .catch(err => {
                        console.error('خطأ أثناء الاتصال أو المعالجة:', err);
                        Swal.close();

                        const netMsg = 'تعذّر الاتصال بالموقع، فلم يُحفظ طلبك. تحقّق من الإنترنت ثم أعد المحاولة.';
                        if (typeof window.portalRejectionShow === 'function') {
                            window.portalRejectionShow({ message: netMsg, fields: [], reference: '' });
                        }

                        Swal.fire({
                            icon: 'error',
                            title: 'تعذّر الاتصال بالموقع',
                            text: netMsg,
                            confirmButtonText: 'حسناً'
                        });

                        // إعادة تعيين isSubmitting للسماح بإعادة المحاولة
                        releaseSubmitLock();
                    });
            });
        });
    </script>

    <script>
        // دالة: هل تم رفع وثيقة إلزامية معينة (حسب النوع)
        function isRequiredDocUploaded(requiredType) {
            if (!window.allDocs || !(window.allDocs instanceof Map)) return false;
            let found = false;
            const normType = (requiredType || '').toString().trim().toLowerCase();
            window.allDocs.forEach(arr => {
                arr.forEach(doc => {
                    const docType = (doc.type || doc.docType || '').toString().trim().toLowerCase();
                    if (
                        docType === normType &&
                        (doc.processedFile === true || doc.processedFile === 1 || ((doc
                                .processedFile instanceof File || doc.processedFile instanceof Blob) &&
                            doc.status === 'completed'))
                    ) {
                        found = true;
                    }
                });
            });
            return found;
        }

        // دالة: جلب تفاصيل أول وثيقة مطابقة لنوع معين (مع processedFile)
        function getUploadedDocByType(requiredType) {
            if (!window.allDocs || !(window.allDocs instanceof Map)) return null;
            let result = null;
            const normType = (requiredType || '').toString().trim().toLowerCase();
            window.allDocs.forEach(arr => {
                arr.forEach(doc => {
                    const docType = (doc.type || doc.docType || '').toString().trim().toLowerCase();
                    if (
                        docType === normType &&
                        (doc.processedFile === true || doc.processedFile === 1 || ((doc
                                .processedFile instanceof File || doc.processedFile instanceof Blob) &&
                            doc.status === 'completed'))
                    ) {
                        result = doc;
                    }
                });
            });
            return result;
        }

        // --- تمييز الوثائق المرفوعة في قوائم select ---
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.mainDocumentTypeSelect').forEach(function(select) {
                function updateSelectOptionsHighlight() {
                    for (let i = 0; i < select.options.length; i++) {
                        const opt = select.options[i];
                        const typeVal = opt.value;
                        if (!typeVal) continue;
                        if (isRequiredDocUploaded(typeVal)) {
                            opt.classList.add('uploaded-doc-option');
                            opt.style.backgroundColor = '#e0ffe0';
                            opt.style.fontWeight = 'bold';
                        } else {
                            opt.classList.remove('uploaded-doc-option');
                            opt.style.backgroundColor = '';
                            opt.style.fontWeight = '';
                        }
                    }
                }
                select.addEventListener('focus', updateSelectOptionsHighlight);
                select.addEventListener('mousedown', updateSelectOptionsHighlight);
                select.addEventListener('change', updateSelectOptionsHighlight);
                updateSelectOptionsHighlight();
                window.addEventListener('allDocsUpdated', updateSelectOptionsHighlight);
            });
        });

        // --- منع الانتقال بين التبويبات إلا بعد رفع جميع الوثائق المطلوبة ---
        document.addEventListener('DOMContentLoaded', function() {
            window.canSwitchTab = function(requiredDocTypes) {
                if (!requiredDocTypes || !requiredDocTypes.length) return true;
                return requiredDocTypes.every(type => isRequiredDocUploaded(type));
            };

            // مثال: ربط أزرار "التالي" بمنع الانتقال إذا لم تُرفع جميع الوثائق المطلوبة
            // يجب ضبط معرفات الأزرار وقوائم الوثائق المطلوبة حسب كل تبويب
            const tabNextButtons = [{
                    btnId: 'basic-tab-next',
                    requiredDocs: window.basicRequiredDocs || [],
                    tabName: 'بيانات الوصي (المعيل)'
                },
                {
                    btnId: 'deceased-tab-next',
                    requiredDocs: (window.deceasedFatherRequiredDocs || []).concat(window
                        .deceasedMotherRequiredDocs || []),
                    tabName: 'المتوفين'
                },
                {
                    btnId: 'family-members-tab-next',
                    requiredDocs: window.familyRequiredDocs || [],
                    tabName: 'أفراد الأسرة'
                },
            ];
            tabNextButtons.forEach(function(tab) {
                const btn = document.getElementById(tab.btnId);
                if (btn && tab.requiredDocs.length > 0) {
                    btn.addEventListener('click', function(e) {
                        if (!window.canSwitchTab(tab.requiredDocs)) {
                            e.preventDefault();
                            Swal.fire({
                                icon: 'warning',
                                title: 'تنبيه',
                                html: 'يجب رفع جميع الوثائق الإلزامية التالية قبل الانتقال من بوابة <b>' +
                                    tab.tabName +
                                    '</b>:<br><ul style="text-align:right;direction:rtl;">' +
                                    tab.requiredDocs.map(m => '<li>' + m + '</li>').join(
                                        '') + '</ul>'
                            });
                        }
                    });
                }
            });
        });
    </script>
@endpush
