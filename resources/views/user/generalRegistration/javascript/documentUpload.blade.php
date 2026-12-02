@push('scriptsCodeUserRegistration')
    <!-- تحسينات CSS للمعاينة السلسة -->
    <style>
        /* تأثيرات سلسة للصور أثناء المعالجة */
        .attachment-preview-container {
            position: relative;
            display: inline-block;
            transition: all 0.3s ease;
        }

        .attachment-preview-container img {
            transition: all 0.3s ease;
            border-radius: 8px;
        }

        .attachment-preview-container.processing img {
            opacity: 0.7;
            filter: blur(1px);
        }

        .attachment-preview-container.completed img {
            opacity: 1;
            filter: none;
        }

        /* overlay للمعالجة */
        .processing-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.3);
            border-radius: 8px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.3s ease;
        }

        .processing-overlay.fade-out {
            opacity: 0;
        }

        /* تحسينات للموبايل */
        @media (max-width: 768px) {
            .attachment-preview-container img {
                max-width: 80px;
                max-height: 80px;
            }

            .processing-overlay .spinner-border {
                width: 1.2rem;
                height: 1.2rem;
            }

            .processing-overlay .small {
                font-size: 0.6rem;
            }

            .upload-progress-overlay .upload-percent {
                font-size: 0.65rem;
            }

            .upload-progress-overlay .upload-bar {
                width: 85%;
                height: 5px;
            }

            .upload-success-mark {
                width: 20px;
                height: 20px;
                font-size: 0.8rem;
            }
        }

        /* تأثير النجاح */
        .attachment-card.success-flash {
            animation: successFlash 0.6s ease;
        }

        @keyframes successFlash {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); background-color: #d4edda; }
            100% { transform: scale(1); background-color: white; }
        }

        /* طبقة تقدم الرفع فوق الصورة */
        .upload-progress-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.45);
            border-radius: 8px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            z-index: 2;
        }

        .upload-progress-overlay .upload-percent {
            color: #fff;
            font-size: 0.85rem;
            font-weight: 700;
        }

        .upload-progress-overlay .upload-bar {
            width: 70%;
            height: 7px;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 4px;
            overflow: hidden;
        }

        .upload-progress-overlay .upload-bar-fill {
            height: 100%;
            background: #28a745;
            transition: width 0.2s ease;
        }

        /* علامة زاوية دائمة على الصورة: ✔ نجاح / ✕ فشل */
        .upload-success-mark {
            position: absolute;
            top: 4px;
            left: 4px;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #28a745;
            color: #fff;
            font-size: 1rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35);
            z-index: 3;
        }

        .upload-success-mark.error {
            background: #dc3545;
        }

        .attachment-card.upload-done {
            border: 2px solid #28a745;
        }

        .attachment-card.upload-error {
            border: 2px solid #dc3545;
        }

        /* تحسين شارات الحالة */
        .status-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-weight: 500;
        }

        .status-badge.pending {
            background-color: #cce7ff;
            color: #0066cc;
        }

        .status-badge.processing {
            background-color: #fff3cd;
            color: #856404;
            animation: pulse 1.5s infinite;
        }

        .status-badge.completed {
            background-color: #d4edda;
            color: #155724;
        }

        .status-badge.failed {
            background-color: #f8d7da;
            color: #721c24;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
    </style>
    <script>
        const docFileTypeMap = @json($documentTypes->pluck('file_type', 'pref')->toArray());

        function isHeicFile(file) {
            if (!file) return false;
            const name = (file.name || '').toLowerCase();
            return file.type === 'image/heic' || file.type === 'image/heif'
                || name.endsWith('.heic') || name.endsWith('.heif');
        }

        function isImageAttachmentFile(file) {
            if (!file) return false;
            const name = (file.name || '').toLowerCase();
            return (file.type && file.type.startsWith('image/'))
                || isHeicFile(file)
                || /\.(jpe?g|png|webp|gif|bmp|avif|tiff?|ico|jfif)$/.test(name);
        }

        document.addEventListener('DOMContentLoaded', function() {

            // معرّف لكل رفعة: الخادم يبني به اسماً مؤقتاً فريداً. نافذة استكمال
            // الرفع قبل الحفظ تُطلق كل المهام في نفس الميلي ثانية، فاسم الملف
            // وحده (أو مع Date.now()) كان يجعل رفعتين تتقاطعان على نفس الملف المؤقت.
            function makeUploadUid() {
                if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
                    return crypto.randomUUID().replace(/-/g, '').slice(0, 24);
                }
                return String(Date.now()) + Math.random().toString(36).slice(2, 10);
            }

            // دالة رفع الملف بنظام الأجزاء (Chunks) مع إعادة المحاولة
            window.uploadFileInChunks = async function(file, fileIdNumber, onProgress, uploadUid) {
                const chunkSize = 1024 * 1024; // 1 ميغابايت
                const totalChunks = Math.ceil(file.size / chunkSize);
                const safeName = file.name ? file.name.replace(/[^a-zA-Z0-9.-]/g, '_') : 'file';
                const fileName = Date.now() + '_' + safeName;
                const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

                for (let i = 0; i < totalChunks; i++) {
                    const start = i * chunkSize;
                    const end = Math.min(start + chunkSize, file.size);
                    const chunk = file.slice(start, end);

                    const chunkFormData = new FormData();
                    chunkFormData.append('chunk', chunk);
                    chunkFormData.append('file_name', fileName);
                    chunkFormData.append('file_id_number', fileIdNumber);
                    if (uploadUid) {
                        chunkFormData.append('upload_uid', uploadUid);
                    }
                    chunkFormData.append('chunk_index', i);
                    chunkFormData.append('total_chunks', totalChunks);

                    let retries = 3;
                    while (retries > 0) {
                        try {
                            const response = await fetch('{{ route("upload.chunk.generalRegistration") }}', {
                                method: 'POST',
                                body: chunkFormData,
                                headers: {
                                    'X-CSRF-TOKEN': csrfToken
                                }
                            });
                            if (!response.ok) {
                                let serverMsg = '';
                                try {
                                    const body = await response.clone().json();
                                    serverMsg = body.error || body.message || '';
                                } catch (_) {}
                                const err = new Error(serverMsg || ('فشل الرفع، رمز الخطأ: ' + response.status));
                                if (response.status === 419) {
                                    err.message = 'انتهت صلاحية الجلسة. حدّث الصفحة ثم أعد المحاولة.';
                                    err.noRetry = true;
                                } else if (response.status === 400 || response.status === 413 || response.status === 422) {
                                    // رفض قاطع من الخادم (بيانات/نوع/حجم) — تكرار المحاولة لن يفيد
                                    err.noRetry = true;
                                }
                                throw err;
                            }
                            const result = await response.json();
                            if (result.complete) {
                                if (onProgress) onProgress(100);
                                return result.path || ('temp_uploads/' + fileIdNumber + '/' + fileName); // المسار المؤقت للملف المكتمل
                            } else {
                                if (onProgress) onProgress(Math.round(((i + 1) / totalChunks) * 100));
                            }
                            break; // تم الرفع بنجاح، انتقل للجزء التالي
                        } catch (e) {
                            if (e && e.noRetry) throw e;
                            retries--;
                            console.error('حدث خطأ أثناء رفع الجزء ' + i + ' من الملف ' + fileName + '، محاولات متبقية: ' + retries, e);
                            if (retries === 0) throw e;
                            await new Promise(r => setTimeout(r, 2000)); // انتظر ثانيتين قبل المحاولة مجدداً
                        }
                    }
                }
                return 'temp_uploads/' + fileIdNumber + '/' + fileName;
            };

            // فحص تشخيصي لحالة أداة القص
            console.log('[documentUpload] فحص حالة أداة القص...');
            console.log('[documentUpload] window.showCropperModal:', typeof window.showCropperModal);
            console.log('[documentUpload] window.showCropper:', typeof window.showCropper);
            console.log('[documentUpload] window.cropperReady:', window.cropperReady);

            // متغير عام لتتبع حالة المعالجة
            window.isProcessingAttachment = false;
            let processingAlert = null;

            // دالة لعرض رسالة الانتظار
            function showProcessingAlert() {
                if (processingAlert) return; // تجنب العرض المزدوج

                processingAlert = Swal.fire({
                    title: 'جاري المعالجة...',
                    html: 'الرجاء الانتظار حتى تكتمل معالجة الملف',
                    // allowOutsideClick: false,
                    // allowEscapeKey: false,
                    // allowEnterKey: false,
                    // showConfirmButton: false,
                    // didOpen: () => {
                    //     Swal.showLoading();
                    // },
                    // لا نغلق تلقائياً - سيتم إغلاقها من خلال hideProcessingAlert
                });

                // window.isProcessingAttachment = true;
                console.log('[Processing] ⏳ بدء عملية المعالجة، تم عرض تنبيه الانتظار');
            }

            // دالة لإخفاء رسالة الانتظار
            window.hideProcessingAlert = function()  {
                try { Swal.close(); } catch(e) {}
                window.isProcessingAttachment = false;
                console.log('[Processing] ✅ انتهت عملية المعالجة، تم إغلاق تنبيه الانتظار');
            }
            // الاستماع لإشارة جاهزية أداة القص
            window.addEventListener('cropperReady', function(event) {
                console.log('[documentUpload] ✅ تم استلام إشارة جاهزية أداة القص:', event.detail);

                // إعادة تهيئة مناطق الرفع للتأكد من ربطها بأداة القص
                setTimeout(() => {
                    console.log('[documentUpload] إعادة تهيئة مناطق الرفع بعد جاهزية أداة القص...');
                    initializeAllUploadZones();
                }, 100);
            });

            // انتظار تحميل أداة القص إذا لم تكن متوفرة
            if (!window.showCropperModal && !window.showCropper && !window.cropperReady) {
                console.warn('[documentUpload] أداة القص غير متوفرة عند تحميل الصفحة، انتظار التحميل...');
                let checkCount = 0;
                const checkCropper = () => {
                    if (window.showCropperModal || window.showCropper || window.cropperReady) {
                        console.log('[documentUpload] ✅ تم تحميل أداة القص بنجاح');
                        // إعادة تهيئة مناطق الرفع
                        setTimeout(() => {
                            initializeAllUploadZones();
                        }, 100);
                    } else if (checkCount < 50) { // انتظار 10 ثواني
                        checkCount++;
                        setTimeout(checkCropper, 200);
                    } else {
                        console.error('[documentUpload] ❌ فشل في تحميل أداة القص بعد 10 ثواني');
                    }
                };
                checkCropper();
            } else {
                console.log('[documentUpload] ✅ أداة القص متوفرة ومجهزة');
            }

            // --- Enhanced Attachment State Engine ---
            const allDocs = new Map();
            window.allDocs = allDocs;

            function generateTaskId() {
                return 'att_' + Date.now() + '_' + Math.floor(Math.random() * 100000);
            }

            window.addAttachmentTask = function addAttachmentTask(personKey, file, docType, personId, fileIdNumber, docTypeName) {
                // التحقق الصارم من صحة البيانات المدخلة
                if (!personKey || personKey === 'template' || personKey.includes('template')) {
                    console.warn('[addAttachmentTask] محاولة إضافة مرفق بـ personKey غير صالح:', {personKey, personId, file, docType, fileIdNumber});
                    return null;
                }

                // اسمح بـ personId فارغ لبوابات معينة (البيانات الأساسية والمتوفين)
                const allowEmptyPersonId = ['main', 'deceased_father', 'deceased_mother'].includes(personKey) || /^family_\d+$/.test(personKey);

                // يبقى مفتاح البطاقة صالحاً للشخص الذي لم يُدخل رقم هوية اختياريًا.
                if ((!personId || personId.trim() === '') && allowEmptyPersonId) {
                    personId = personKey;
                    console.log('[addAttachmentTask] استخدام قيمة افتراضية لـ personId:', personId, 'للبوابة:', personKey);
                }
                // لا تسمح بـ personId فارغ للبوابات الأخرى
                else if (!personId || personId === 'template' || personId.trim() === '') {
                    console.warn('[addAttachmentTask] محاولة إضافة مرفق بـ personId غير صالح:', {personKey, personId, file, docType, fileIdNumber});
                    return null;
                }

                if (!file || !docType || docType === '' || docType === 'undefined') {
                    console.warn('[addAttachmentTask] محاولة إضافة مرفق بدون ملف أو نوع وثيقة صالح:', {personKey, personId, file, docType, fileIdNumber});
                    return null;
                }

                // 📷 صور فقط: رفض المستندات وملفات PDF والفيديو حتى عند الاستدعاء المباشر
                if (!isImageAttachmentFile(file)) {
                    console.warn('[addAttachmentTask] نوع ملف غير مسموح (صور فقط):', file.name);
                    Swal.fire({
                        icon: 'error',
                        title: 'نوع الملف غير مدعوم',
                        text: 'يُسمح بالصور فقط (JPG، PNG، WEBP، HEIC...). لا تُقبل ملفات PDF أو الفيديو أو المستندات.',
                        confirmButtonText: 'حسناً'
                    });
                    return null;
                }

                // التأكد من أن منطقة الرفع موجودة فعلياً في الصفحة
                const uploadZone = document.querySelector(`[data-upload-zone="${personKey}"]`);
                if (!uploadZone) {
                    console.warn('[addAttachmentTask] منطقة الرفع غير موجودة في الصفحة:', {personKey, personId, file, docType});
                    return null;
                }

                const id = generateTaskId();
                const isImage = file.type && file.type.startsWith('image/');
                const task = {
                    id,
                    personKey,
                    originalFile: file,
                    // ⭐ CRITICAL FIX: تعيين الملف فوراً للعرض الفوري
                    processedFile: file,
                    docType: docType,
                    docTypeName: docTypeName || docType, // اسم الوثيقة للعرض
                    fileType: docFileTypeMap[docType] || 'image',
                    personId: personId.toString().trim(),
                    fileIdNumber: fileIdNumber || '',
                    status: 'pending', // دائماً pending في البداية للعرض الفوري
                    errorMessage: null,
                    timestamp: Date.now(),
                    timer: null,
                    createdAt: Date.now(),
                    updatedAt: Date.now(),
                    // علامة للتمييز بين الملف الأصلي والمعالج
                    isProcessed: false // دائماً false في البداية
                };

                // إدارة محسنة للتكرار - امنع المهام المكررة بنفس الملف ونوع الوثيقة للشخص نفسه
                if (!allDocs.has(personKey)) allDocs.set(personKey, []);

                const tasks = allDocs.get(personKey);
                const duplicateTask = tasks.find(t =>
                    t.originalFile.name === file.name &&
                    t.docType === docType &&
                    t.personId === task.personId
                );

                if (duplicateTask) {
                    if (duplicateTask.status === 'failed') {
                        // استبدال المهمة الفاشلة بمهمة جديدة
                        console.log('[addAttachmentTask] استبدال مهمة فاشلة بمهمة جديدة:', duplicateTask.id, '→', id);
                        removeAttachmentTask(personKey, duplicateTask.id);
                    } else if (duplicateTask.status === 'completed') {
                        // السماح بإعادة رفع ملف مكتمل (استبدال)
                        console.log('[addAttachmentTask] استبدال مهمة مكتملة بمهمة جديدة:', duplicateTask.id, '→', id);
                        removeAttachmentTask(personKey, duplicateTask.id);
                    } else {
                        // رفض المهمة المكررة إذا كانت قيد التنفيذ
                        console.warn('[addAttachmentTask] مهمة مكررة قيد التنفيذ، لن تتم الإضافة:', {
                            existing: duplicateTask.id,
                            newTask: id,
                            status: duplicateTask.status
                        });
                        return duplicateTask.id; // إرجاع معرف المهمة الموجودة
                    }
                }

                // إضافة المهمة الجديدة
                tasks.push(task);

                console.log('🟡 إضافة مرفق جديد:', {
                    id,
                    personKey,
                    personId: task.personId,
                    fileName: file.name,
                    docType,
                    isImage,
                    processedFile: task.processedFile ? 'موجود' : 'null',
                    status: task.status
                });

                // ⭐ CRITICAL: عرض فوري للصورة قبل أي معالجة
                console.log('📸 عرض فوري للصورة قبل المعالجة:', {
                    fileName: file.name,
                    personKey: personKey,
                    isImage: isImage,
                    hasProcessedFile: !!task.processedFile,
                    taskStatus: task.status
                });

                // تحديث الواجهة فوراً - هذا سيعرض الصورة قبل modal القص
                window.renderAttachmentTasksUI(personKey);

                // انتظار قصير للتأكد من عرض الصورة قبل بدء المعالجة
                setTimeout(() => {
                    console.log('🔄 بدء معالجة المرفق بعد العرض الفوري:', id);

                    // للملفات غير الصور، أكمل فوراً
                    if (!isImage) {
                        updateAttachmentTaskStatus(id, 'completed', task.originalFile, null);
                    } else {
                        // للصور، ابدأ المعالجة
                        processAttachment(id);
                    }
                }, 100); // انتظار 100ms لضمان عرض الصورة

                return id;
            }

            // بدء/إعادة الرفع المجزأ لمهمة مكتملة المعالجة — يُستخدم تلقائياً بعد القص ومن زر إعادة المحاولة
            function startChunkUpload(task, personKey) {
                if (!task.processedFile || !(task.processedFile instanceof File || task.processedFile instanceof Blob)) return;
                if (typeof window.uploadFileInChunks !== 'function') {
                    task.uploadStatus = 'error';
                    task.errorMessage = 'فشل الرفع: أداة الرفع غير متوفرة، حدّث الصفحة.';
                    window.renderAttachmentTasksUI(personKey);
                    return;
                }

                task.uploadStatus = 'uploading';
                task.uploadProgress = 0;
                task.errorMessage = null;

                let currentFileId = 'temp';
                const idInput = document.querySelector('input[name="file_id_number"]');
                if (idInput && idInput.value) {
                    currentFileId = idInput.value;
                }

                // معرّف ثابت للمهمة: إعادة المحاولة تُستأنف على نفس الاسم المؤقت
                task.uploadUid = task.uploadUid || makeUploadUid();

                window.renderAttachmentTasksUI(personKey);

                // تأخير بسيط لإعطاء الواجهة فرصة للتحديث قبل الرفع
                setTimeout(() => {
                    window.uploadFileInChunks(task.processedFile, currentFileId, (progress) => {
                        task.uploadProgress = progress;
                        window.renderAttachmentTasksUI(personKey);
                    }, task.uploadUid).then(tempPath => {
                        task.uploadStatus = 'done';
                        task.tempPath = tempPath;
                        window.renderAttachmentTasksUI(personKey);
                    }).catch(err => {
                        task.uploadStatus = 'error';
                        task.errorMessage = 'فشل الرفع: ' + err.message;
                        window.renderAttachmentTasksUI(personKey);
                    });
                }, 500);
            }
            // لإتاحة بدء الرفع من منطق الحفظ النهائي في manageForm
            window.startChunkUpload = startChunkUpload;

            function retryFailedTask(task, personKey) {
                task.status = 'pending';
                task.errorMessage = null;
                window.renderAttachmentTasksUI(personKey);
                window.processAttachment(task.id);
            }

            // عند فشل المعالجة لا تُترك المهمة صامتة: خيار فوري بإعادة المحاولة أو الحذف
            function promptFailedAttachmentAction(id, personKey) {
                const arr = allDocs.get(personKey) || [];
                const task = arr.find(t => t.id === id);
                if (!task || task.status !== 'failed') return;

                Swal.fire({
                    icon: 'warning',
                    title: 'تعذّرت معالجة المرفق',
                    text: task.errorMessage || 'حدث خطأ أثناء معالجة المرفق.',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonText: 'إعادة المحاولة',
                    denyButtonText: 'حذف المرفق',
                    cancelButtonText: 'لاحقاً'
                }).then(result => {
                    if (result.isConfirmed) {
                        retryFailedTask(task, personKey);
                    } else if (result.isDenied) {
                        removeAttachmentTask(personKey, id);
                    }
                });
            }

            window.updateAttachmentTaskStatus = function updateAttachmentTaskStatus(id, status, processedFile = null, errorMessage = null) {
                // عند اكتمال مهمة بنجاح (قص صورة)، احذف أي مهمة سابقة (فشلت أو قيد التنفيذ) لنفس الملف ولنفس الشخص ولنفس نوع الوثيقة
                if (status === 'completed') {
                    for (let [personKey, arr] of allDocs.entries()) {
                        const task = arr.find(t => t.id === id);
                        if (task) {
                            // ابحث عن أي مهمة أخرى (غير الحالية) بنفس الملف/الشخص/النوع (سواء كانت failed أو pending أو processing)
                            const duplicateTasks = arr.filter(t => t.id !== id && t.originalFile.name === task.originalFile.name && t.docType === task.docType && t.personId === task.personId);
                            duplicateTasks.forEach(dupTask => {
                                removeAttachmentTask(personKey, dupTask.id);
                            });
                        }
                    }
                }
                for (let [personKey, arr] of allDocs.entries()) {
                    const task = arr.find(t => t.id === id);
                    if (task) {
                        const previousStatus = task.status; // حفظ الحالة السابقة
                        task.status = status;
                        // لا تعيّن processedFile إلا إذا كان فعلاً من نوع File
                        if (processedFile !== undefined) {
                            if (status === 'completed') {
                                if (processedFile instanceof File || processedFile instanceof Blob) {
                                    task.processedFile = processedFile;
                                    task.isProcessed = true; // علامة أن الملف تم معالجته
                                } else if (!processedFile && task.originalFile instanceof File) {
                                    // fallback: استخدم الملف الأصلي إذا لم يتم تمرير processedFile
                                    task.processedFile = task.originalFile;
                                    task.isProcessed = false; // لم يتم معالجة الملف فعلياً
                                } else {
                                    // إذا لم يكن هناك ملف صالح، لا تغيّر processedFile أبداً
                                    console.error('[updateAttachmentTaskStatus] محاولة تعيين processedFile غير صالحة عند الاكتمال. سيتم تجاهلها ولن يتم تغيير الملف الحالي.', {id, status, processedFile, task});
                                }

                                // ------ الرفع التلقائي في الخلفية ------
                                startChunkUpload(task, personKey);
                                // ---------------------------------------
                            } else {
                                // في الحالات الأخرى (processing/pending/failed) لا تفرض أي حماية على processedFile
                                if (processedFile instanceof File || processedFile instanceof Blob) {
                                    task.processedFile = processedFile;
                                } // لا تعيّن null أو true أو أي قيمة أخرى أبداً
                            }
                        }
                        if (errorMessage !== undefined) task.errorMessage = errorMessage;

                        task.updatedAt = Date.now();
                        console.log(`[updateAttachmentTaskStatus] ✅ تحديث حالة المهمة ${id}:`, {
                            من: previousStatus,
                            إلى: status,
                            ملف_معالج: processedFile ? 'موجود' : 'لا يوجد',
                            معالج: task.isProcessed,
                            رسالة_خطأ: errorMessage
                        });

                        // تنبيه فوري عند الانتقال إلى الفشل فقط (لا يتكرر عند تحديث فاشل لاحق)
                        if (status === 'failed' && previousStatus !== 'failed') {
                            setTimeout(() => promptFailedAttachmentAction(id, personKey), 0);
                        }

                        // تحديث فوري للواجهة مع تأثيرات انتقالية سلسة
                        requestAnimationFrame(() => {
                            window.renderAttachmentTasksUI(personKey);

                            // ⭐ تأثيرات خاصة عند اكتمال المعالجة
                            if (status === 'completed') {
                                setTimeout(() => {
                                    const taskCard = document.getElementById('preview_att_' + id);
                                    if (taskCard) {
                                        console.log(`[updateAttachmentTaskStatus] 🎉 إضافة تأثيرات النجاح للمهمة ${id}`);

                                        // إزالة تأثيرات المعالجة
                                        const imgContainer = taskCard.querySelector('.attachment-preview-container');
                                        if (imgContainer) {
                                            imgContainer.classList.remove('pending', 'processing');
                                            imgContainer.classList.add('completed');

                                            // تحسين الصورة (إزالة التشويش)
                                            const img = imgContainer.querySelector('img');
                                            if (img) {
                                                img.style.opacity = '1';
                                                img.style.filter = 'none';
                                            }
                                        }

                                        // إزالة overlay مع تأثير fade
                                        const overlay = taskCard.querySelector('.processing-overlay');
                                        if (overlay) {
                                            overlay.classList.add('fade-out');
                                            setTimeout(() => {
                                                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                                            }, 300);
                                        }

                                        // إضافة تأثير نجاح واضح للبطاقة
                                        taskCard.classList.add('success-flash');
                                        setTimeout(() => {
                                            taskCard.classList.remove('success-flash');
                                        }, 600);

                                        // تحديث شارة الحالة لتأكيد النجاح
                                        const statusBadge = taskCard.querySelector('.status-badge');
                                        if (statusBadge) {
                                            statusBadge.innerHTML = '✅ تم بنجاح';
                                            statusBadge.className = 'status-badge completed';
                                        }
                                    }
                                }, 100);
                            }
                        });

                        // إذا كانت صورة، حدث صورة المعاينة العامة
                        if (task.status === 'completed' && task.originalFile && task.originalFile.type && task.originalFile.type.startsWith('image/')) {
                            const reader = new FileReader();
                            reader.onload = function(e) {
                                window.lastPreviewImage = e.target.result;
                                // تحديث جميع المعاينات في الصفحة
                                document.querySelectorAll('#preview img').forEach(img => {
                                    img.src = window.lastPreviewImage;
                                    img.parentElement.classList.remove('d-none');
                                });
                            };
                            reader.readAsDataURL(task.originalFile);
                        }
                        // --- إعادة تهيئة القائمة المنسدلة فقط (دون حذف أي خيار) ---
                        if (task.status === 'completed') {
                            // تم إلغاء أي تهيئة تلقائية للقائمة المنسدلة بعد رفع الملفات
                            // لا تغيّر selectedIndex ولا تفرض أي تغيير على select
                            console.log('[updateAttachmentTaskStatus] تم رفع الملف بنجاح بدون تهيئة تلقائية للقائمة المنسدلة:', task.docType);
                            // إعادة تهيئة القائمة المنسدلة الخاصة برفع الملفات بعد رفع الملف بنجاح
                            const zone = document.querySelector(`[data-upload-zone="${personKey}"]`);
                            if (zone) {
                                const docTypeSelect = zone.querySelector('select');
                                if (docTypeSelect) {
                                    let foundDefault = false;
                                    for (let i = 0; i < docTypeSelect.options.length; i++) {
                                        let val = docTypeSelect.options[i].value;
                                        let txt = docTypeSelect.options[i].text.trim();
                                        if (val === '' || val === '0' || txt === 'اختر نوع الوثيقة') {
                                            docTypeSelect.selectedIndex = i;
                                            foundDefault = true;
                                            break;
                                        }
                                    }
                                    if (!foundDefault) {
                                        let option = document.createElement('option');
                                        option.value = '';
                                        option.text = 'اختر نوع الوثيقة';
                                        docTypeSelect.insertBefore(option, docTypeSelect.options[0]);
                                        docTypeSelect.selectedIndex = 0;
                                    }
                                    // إطلاق حدث التغيير
                                    if (typeof $ !== 'undefined') {
                                        $(docTypeSelect).trigger('change');
                                    } else if (typeof Event === 'function') {
                                        docTypeSelect.dispatchEvent(new Event('change'));
                                    }
                                }
                            }
                        }
                        task.updatedAt = Date.now();
                        console.log(`[Attachment] Task ${id} status updated:`, status, errorMessage);
                        window.renderAttachmentTasksUI(personKey);
                        return;
                    }
                }
            }

            const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

            // المستندات تُرفع كما هي؛ الخادم يرفض ما يتجاوز 5 ميغابايت، فيُضغط هنا فقط عند تجاوز الحد
            async function fitDocumentToUploadLimit(file) {
                const bitmap = await createImageBitmap(file);
                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d');
                let scale = Math.min(1, Math.sqrt(MAX_UPLOAD_BYTES / file.size));
                try {
                    for (let step = 0; step < 6; step++) {
                        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                        for (const quality of [0.92, 0.85]) {
                            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
                            if (blob && blob.size <= MAX_UPLOAD_BYTES) {
                                return new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' });
                            }
                        }
                        scale *= 0.8;
                    }
                } finally {
                    if (bitmap.close) bitmap.close();
                }
                throw new Error('document-compression-failed');
            }

            // سقف ما بعد القص: 250KB للمستند والصورة معاً. التقليص أفضل جهد — إن كان بلوغ
            // السقف يلزم دقة غير مقروءة تُرفع أصغر نسخة متحققة بدل إسقاط المرفق.
            const CROPPED_MAX_BYTES = 250 * 1024;

            function jpegCroppedFile(blob, name) {
                return new File([blob], (name || 'attachment').replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' });
            }

            async function fitCroppedFileToLimit(file) {
                if (!file || file.size <= CROPPED_MAX_BYTES) return file;

                let bitmap;
                try {
                    bitmap = await createImageBitmap(file);
                } catch (error) {
                    console.warn('[fitCroppedFileToLimit] تعذر فك ترميز الملف، سيُرفع كما هو:', error);
                    return file;
                }

                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d');
                if (!context) {
                    if (bitmap.close) bitmap.close();
                    return file;
                }
                context.imageSmoothingQuality = 'high';

                let smallest = null;
                try {
                    // الجودة تُخفَض أولاً عند الدقة الكاملة، ثم يُنتقل للتصغير: المستند يمر
                    // بعدها على مسار التحسين، والدقة أهم من كل بايت إضافي تحت السقف.
                    let scale = 1;
                    for (let step = 0; step < 6; step++) {
                        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                        // تحت هذا الحد تفقد الوثيقة قابليتها للقراءة، فيتوقف التقليص
                        if (Math.min(canvas.width, canvas.height) < 420) break;
                        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                        for (const quality of [0.8, 0.68, 0.56, 0.45]) {
                            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
                            if (!blob) continue;
                            if (!smallest || blob.size < smallest.size) smallest = blob;
                            if (blob.size <= CROPPED_MAX_BYTES) return jpegCroppedFile(blob, file.name);
                        }
                        scale *= 0.75;
                    }
                } finally {
                    if (bitmap.close) bitmap.close();
                }

                console.warn('[fitCroppedFileToLimit] 250KB يلزم دقة أقل من المسموح، فيُرفع الأصغر:',
                    smallest ? smallest.size : file.size);
                return smallest ? jpegCroppedFile(smallest, file.name) : file;
            }

            async function processAttachmentInternal(id) {
                let task;
                let personKey;
                for (let [pk, arr] of allDocs.entries()) {
                    task = arr.find(t => t.id === id);
                    if (task) {
                        personKey = pk;
                        break;
                    }
                }

                if (!task) {
                    console.error('[processAttachment] لم يتم العثور على المهمة:', id);
                    return;
                }

                if (task.status !== 'pending') {
                    console.log('[processAttachment] حالة المهمة ليست pending، لن تتم المعالجة:', id, task.status);
                    return;
                }

                console.log(`[processAttachment] 🚀 بدء معالجة المهمة ${id}:`, {
                    fileName: task.originalFile.name,
                    fileType: task.originalFile.type,
                    isImage: task.originalFile.type.startsWith('image/')
                });

                // التحقق من وجود منطقة الرفع قبل المعالجة
                const uploadZone = document.querySelector(`[data-upload-zone="${task.personKey}"]`);
                if (!uploadZone) {
                    console.error('[processAttachment] منطقة الرفع غير موجودة، المهمة ستفشل:', task.personKey);
                    updateAttachmentTaskStatus(id, 'failed', null, 'منطقة الرفع غير موجودة في الصفحة');
                    return;
                }

                // تحديث الحالة إلى "processing"
                updateAttachmentTaskStatus(id, 'processing');

                // بطاقة «وثيقة» تُقص مثلها مثل «صورة»؛ التخطّي فقط لما لا يمكن قصه أصلاً.
                // فحص الوجه يبقى متخطّياً للوثيقة عبر file._fileType أدناه.
                if (task.fileType === 'document' && !(task.originalFile.type && task.originalFile.type.startsWith('image/'))) {
                    let uploadFile = task.originalFile;
                    if (uploadFile.size > MAX_UPLOAD_BYTES && uploadFile.type && uploadFile.type.startsWith('image/')) {
                        try {
                            uploadFile = await fitDocumentToUploadLimit(uploadFile);
                        } catch (error) {
                            console.error('[processAttachment] تعذر ضغط المستند الكبير:', id, error);
                            hideProcessingAlert();
                            updateAttachmentTaskStatus(id, 'failed', null, 'حجم الصورة يتجاوز الحد المسموح ولم يتمكّن النظام من ضغطها. يرجى إعادة التصوير بشكل أصغر.');
                            return;
                        }
                    }
                    hideProcessingAlert();
                    updateAttachmentTaskStatus(id, 'completed', uploadFile, null);
                    return;
                }

                if (task.originalFile.type && task.originalFile.type.startsWith('image/')) {
                    console.log('[processAttachment] 📸 بدء معالجة الصورة:', id, task.originalFile.name);

                    // التحقق السريع من توفر أداة القص
                    const showCropper = window.showCropperModal || window.showCropper;
                    if (!showCropper) {
                        console.error('[processAttachment] أداة القص غير متوفرة');
                        updateAttachmentTaskStatus(id, 'failed', null, 'أداة قص الصور غير متوفرة. يرجى تحديث الصفحة.');
                        return;
                    }

                    // مهلة الأداة نفسها 300 ثانية، فأي أقل منها يقصف حواراً صالحاً
                    // ويترك النتيجة تُرمى بعد finished (كانت دقيقتان هنا).
                    const timeoutMs = 300000;
                    task.timer = setTimeout(() => {
                        console.error('[processAttachment] انتهى الوقت المحدد لمعالجة الصورة:', id, task.originalFile.name);
                        updateAttachmentTaskStatus(id, 'failed', null, 'انتهى الوقت المحدد لمعالجة الصورة (خمس دقائق). يرجى المحاولة مرة أخرى.');
                        hideProcessingAlert(); // إغلاق التنبيه عند انتهاء المهلة

                        if (window.ErrorTracker && window.ErrorTracker.log) {
                            window.ErrorTracker.log('error', 'image-processing-timeout', 'Image processing timed out after 2 minutes', {
                                taskId: id,
                                personKey: task.personKey,
                                fileName: task.originalFile.name
                            });
                        }
                    }, timeoutMs);

                    showCropperModalPromise(task.originalFile, timeoutMs, task.fileType)
                        .then(async croppedFile => {
                            // تنظيف المؤقت عند النجاح
                            if (task.timer) {
                                clearTimeout(task.timer);
                                task.timer = null;
                            }

                            // إخفاء تنبيه الانتظار
                            hideProcessingAlert();

                            if (croppedFile && (croppedFile instanceof File || croppedFile instanceof Blob)) {
                                console.log('[processAttachment] تم قص الصورة بنجاح:', id, croppedFile.name || 'cropped-image');

                                let finalFile = croppedFile;
                                try {
                                    finalFile = await fitCroppedFileToLimit(croppedFile);
                                } catch (fitError) {
                                    console.warn('[processAttachment] تعذر تقليص الملف المقصوص، يُرفع كما هو:', fitError);
                                }
                                if (finalFile !== croppedFile) {
                                    console.log('[processAttachment] حجم الملف بعد التقليص:', finalFile.size, 'بايت');
                                }

                                updateAttachmentTaskStatus(id, 'completed', finalFile, null);
                            } else {
                                console.warn('[processAttachment] فشل في قص الصورة أو تم الإلغاء:', id);
                                updateAttachmentTaskStatus(id, 'failed', null, 'فشل في قص الصورة أو تم إلغاء العملية');
                            }
                        })
                        .catch(error => {
                            // تنظيف المؤقت عند حدوث خطأ
                            if (task.timer) {
                                clearTimeout(task.timer);
                                task.timer = null;
                            }

                            // إخفاء تنبيه الانتظار حتى في حالة الخطأ
                            hideProcessingAlert();

                            // إلغاء المستخدم حوارَ القص قرارٌ لا عطل: المستند يُرفع بأصله كما كان قبل التفعيل.
                            // الأداة حذفته من allDocs ومن الواجهة (handleAttachmentCancelAndCleanup)،
                            // فتُعاد للخريطة أولاً وإلا تجاهلها الإكمال ولم يُرفع شيء.
                            if (error && error.userCancelled && task.fileType === 'document'
                                && task.originalFile instanceof File) {
                                console.log('[processAttachment] أُلغي القص، يُرفع المستند بلا قص:', id);
                                const bucket = allDocs.get(personKey) || [];
                                if (!bucket.some(t => t.id === id)) bucket.push(task);
                                allDocs.set(personKey, bucket);
                                updateAttachmentTaskStatus(id, 'completed', task.originalFile, null);
                                return;
                            }

                            console.error('[processAttachment] خطأ أثناء معالجة الصورة:', id, error);
                            const errorMessage = error && error.message ? error.message : 'خطأ غير معروف أثناء معالجة الصورة';
                            updateAttachmentTaskStatus(id, 'failed', null, errorMessage);

                            if (window.ErrorTracker && window.ErrorTracker.log) {
                                window.ErrorTracker.log('error', 'image-processing-error', errorMessage, {
                                    taskId: id,
                                    personKey: task.personKey,
                                    fileName: task.originalFile.name,
                                    error: error
                                });
                            }
                        });
                } else {
                    // الملفات غير الصورة (PDF، إلخ)
                    if (task.originalFile instanceof File) {
                        console.log('[processAttachment] معالجة ملف غير صورة:', id, task.originalFile.name);
                        updateAttachmentTaskStatus(id, 'completed', task.originalFile, null);
                    } else {
                        console.error('[processAttachment] الملف الأصلي غير صالح:', id, task.originalFile);
                        updateAttachmentTaskStatus(id, 'failed', null, 'الملف الأصلي غير صالح');
                    }
                }
            }

            // طابور معالجة تسلسلي: الصور المتعددة من المعرض تُقص واحدة تلو الأخرى على نفس
            // المودال المشترك، فلا ينتهي مؤقت صورة وهي ما زالت تنتظر قص سابقتها.
            let attachmentProcessingChain = Promise.resolve();
            window.processAttachment = function processAttachment(id) {
                attachmentProcessingChain = attachmentProcessingChain
                    .catch(() => {})
                    .then(() => processAttachmentInternal(id));
                return attachmentProcessingChain;
            };

            function showCropperModalPromise(file, timeoutMs = 300000, fileType = 'image') {
                return new Promise((resolve, reject) => {
                    let finished = false;
                    let cropperStarted = false;

                    console.log('[showCropperModalPromise] بدء معالجة ملف:', file.name, 'الحجم:', file.size);

                    // البحث عن دالة أداة القص مع انتظار قصير
                    function findCropperFunction() {
                        let showCropper = window.showCropperModal || window.showCropper;

                        if (!showCropper) {
                            // البحث في جميع الدوال المتاحة
                            for (let key in window) {
                                if (typeof window[key] === 'function' && /cropper/i.test(key)) {
                                    showCropper = window[key];
                                    console.log('[showCropperModalPromise] تم العثور على دالة القص:', key);
                                    break;
                                }
                            }
                        }

                        return showCropper;
                    }

                    function startCropperProcess() {
                        if (finished) return;

                        const showCropper = findCropperFunction();

                        if (!showCropper) {
                            finished = true;
                            const errorMsg = 'أداة قص الصور غير متوفرة';
                            console.error('[showCropperModalPromise]', errorMsg);

                            // إظهار رسالة خطأ للمستخدم
                            hideProcessingAlert(); // إخفاء تنبيه الانتظار

                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ في أداة القص',
                                text: 'أداة قص الصور غير متوفرة. يرجى تحديث الصفحة والمحاولة مرة أخرى.',
                                confirmButtonText: 'حسناً'
                            });

                            if (window.ErrorTracker && window.ErrorTracker.log) {
                                window.ErrorTracker.log('error', 'cropper-missing', errorMsg, { file: file.name });
                            }
                            reject(new Error('أداة قص الصور غير متوفرة. يرجى تحديث الصفحة.'));
                            return;
                        }

                        console.log('[showCropperModalPromise] بدء عملية القص للملف:', file.name);

                        // مؤقت رئيسي لعملية القص
                        let mainTimer = setTimeout(() => {
                            if (!finished) {
                                finished = true;
                                const errorMsg = `انتهت مهلة معالجة الصورة (${timeoutMs/1000} ثانية)`;
                                console.error('[showCropperModalPromise]', errorMsg);

                                hideProcessingAlert(); // إخفاء تنبيه الانتظار عند انتهاء المهلة

                                Swal.fire({
                                    icon: 'warning',
                                    title: 'انتهت المهلة الزمنية',
                                    text: 'انتهت مهلة معالجة الصورة. يرجى المحاولة مرة أخرى.',
                                    confirmButtonText: 'حسناً'
                                });

                                if (window.ErrorTracker && window.ErrorTracker.log) {
                                    window.ErrorTracker.log('error', 'cropper-timeout', errorMsg, { file: file.name });
                                }
                                reject(new Error('انتهت مهلة معالجة الصورة. يرجى المحاولة مرة أخرى.'));
                            }
                        }, timeoutMs);

                        try {
                            console.log('[showCropperModalPromise] 🎯 استدعاء أداة القص للملف:', file.name);
                            console.log('[showCropperModalPromise] 📊 تفاصيل الملف:', {
                                name: file.name,
                                type: file.type,
                                size: file.size,
                                fileType: fileType
                            });

                            // ⭐ CRITICAL: تمرير fileType على كائن الملف لتمكين تخطي فحص الوجه للوثائق
                            file._fileType = fileType;
                            showCropper(file, function(croppedFile, error) {
                                // ⭐ أضف هنا: إظهار رسالة الانتظار بعد الضغط على زر "قص وحفظ"
                                showProcessingAlert();

                                cropperStarted = true;

                                if (finished) {
                                    console.log('[showCropperModalPromise] تم تجاهل النتيجة - العملية منتهية مسبقاً');
                                    return;
                                }

                                finished = true;
                                clearTimeout(mainTimer);

                                if (error) {
                                    console.error('[showCropperModalPromise] خطأ من أداة القص:', error);

                                    // إخفاء تنبيه الانتظار عند حدوث خطأ
                                    hideProcessingAlert();

                                    if (window.ErrorTracker && window.ErrorTracker.log) {
                                        window.ErrorTracker.log('error', 'cropper-callback-error', error, { file: file.name });
                                    }
                                    // '__cancel__' رمز داخلي من الأداة، فلا يصلح نصاً لصاحب البوابة
                                    const cancelled = error === '__cancel__';
                                    const friendly = cancelled ? 'تم إلغاء القص' : error;
                                    const rejection = friendly instanceof Error ? friendly : new Error(String(friendly));
                                    rejection.userCancelled = cancelled;
                                    reject(rejection);
                                    return;
                                }

                                if (!croppedFile) {
                                    console.warn('[showCropperModalPromise] لم يتم إرجاع ملف مقصوص');

                                    // إخفاء تنبيه الانتظار عند الإلغاء
                                    hideProcessingAlert();

                                    reject(new Error('لم يتم قص الصورة أو تم إلغاء العملية'));
                                    return;
                                }

                                console.log('[showCropperModalPromise] ✅ تم القص بنجاح:', {
                                    originalName: file.name,
                                    croppedSize: croppedFile.size,
                                    croppedType: croppedFile.type || 'unknown'
                                });

                                // تحويل Blob إلى File إذا لزم الأمر
                                let resultFile = croppedFile;
                                if (!(croppedFile instanceof File) && croppedFile instanceof Blob) {
                                    try {
                                        resultFile = new File([croppedFile], file.name, {
                                            type: croppedFile.type || file.type
                                        });
                                    } catch (e) {
                                        console.warn('[showCropperModalPromise] فشل في تحويل Blob إلى File، سيتم استخدام Blob');
                                        resultFile = croppedFile;
                                    }
                                }

                                console.log('[showCropperModalPromise] تم قص الصورة بنجاح:', resultFile.name || 'unnamed');

                                // إخفاء تنبيه الانتظار بعد النجاح
                                hideProcessingAlert();

                                resolve(resultFile);
                            });

                            cropperStarted = true;

                        } catch (error) {
                            clearTimeout(mainTimer);
                            finished = true;
                            console.error('[showCropperModalPromise] استثناء أثناء استدعاء أداة القص:', error);

                            // إخفاء تنبيه الانتظار عند حدوث خطأ
                            hideProcessingAlert();

                            Swal.fire({
                                icon: 'error',
                                title: 'خطأ في فتح أداة القص',
                                text: 'حدث خطأ أثناء فتح أداة قص الصور. يرجى المحاولة مرة أخرى.',
                                confirmButtonText: 'حسناً'
                            });

                            if (window.ErrorTracker && window.ErrorTracker.log) {
                                window.ErrorTracker.log('error', 'cropper-exception', error, { file: file.name });
                            }
                            reject(new Error('حدث خطأ أثناء فتح أداة قص الصور'));
                        }
                    }

                    // التحقق الفوري من وجود أداة القص، إذا لم توجد انتظار قصير
                    const showCropper = findCropperFunction();
                    if (showCropper) {
                        startCropperProcess();
                    } else {
                        console.warn('[showCropperModalPromise] أداة القص غير متوفرة فوراً، انتظار قصير...');
                        // انتظار قصير (ثانية واحدة فقط) ثم المحاولة
                        setTimeout(() => {
                            if (!finished) {
                                startCropperProcess();
                            }
                        }, 1000);
                    }
                });
            }

            window.removeAttachmentTask = function removeAttachmentTask(personKey, taskId) {
                if (!allDocs.has(personKey)) return;
                const arr = allDocs.get(personKey);
                const idx = arr.findIndex(t => t.id === taskId);
                if (idx !== -1) {
                    const task = arr[idx];
                    // تنظيف المؤقتات
                    if (task.timer) {
                        clearTimeout(task.timer);
                        task.timer = null;
                        console.log('[removeAttachmentTask] تم إلغاء المؤقت للمهمة:', taskId);
                    }
                    // تنظيف URLs
                    if (task.processedFile && task.processedFile.previewUrl) {
                        try { URL.revokeObjectURL(task.processedFile.previewUrl); } catch {}
                    }
                    arr.splice(idx, 1);
                    if (arr.length === 0) allDocs.delete(personKey);
                    window.renderAttachmentTasksUI(personKey);
                    console.log('[removeAttachmentTask] تم حذف المهمة بنجاح:', taskId);
                }
            }

            // حذف جميع المهام المرتبطة ببوابة معينة (مثلاً عند حذف فرد أسرة)
            window.removeAllAttachmentTasksForPersonKey = function removeAllAttachmentTasksForPersonKey(personKey) {
                if (window.allDocs && window.allDocs.has(personKey)) {
                    const tasks = window.allDocs.get(personKey);
                    // تنظيف جميع المؤقتات
                    tasks.forEach(task => {
                        if (task.timer) {
                            clearTimeout(task.timer);
                            task.timer = null;
                        }
                        // تنظيف URLs
                        if (task.processedFile && task.processedFile.previewUrl) {
                            try { URL.revokeObjectURL(task.processedFile.previewUrl); } catch {}
                        }
                    });
                    window.allDocs.delete(personKey);
                    console.log('[removeAllAttachmentTasksForPersonKey] تم حذف جميع المهام للشخص:', personKey);
                }
            }

           window.handleAttachmentCancelAndCleanup = function(fileOrTaskId) {
            // 1. حذف المهمة من allDocs (يدعم تمرير الملف أو taskId)
            let found = false;
            if (typeof window.allDocs === 'object' && window.allDocs instanceof Map) {
                for (let [personKey, arr] of window.allDocs.entries()) {
                    let idx = -1;
                    // إذا كان fileOrTaskId نصاً، اعتبره taskId
                    if (typeof fileOrTaskId === 'string') {
                        idx = arr.findIndex(t => t.id === fileOrTaskId);
                    } else if (fileOrTaskId && typeof fileOrTaskId === 'object') {
                        // مقارنة بالملف أو خصائصه
                        idx = arr.findIndex(t =>
                            t.originalFile === fileOrTaskId ||
                            (t.originalFile &&
                                t.originalFile.name === fileOrTaskId.name &&
                                t.originalFile.size === fileOrTaskId.size &&
                                t.originalFile.type === fileOrTaskId.type)
                        );
                    }
                    if (idx !== -1) {
                        const task = arr[idx];
                        // تنظيف المؤقتات وURLs
                        if (task.timer) {
                            clearTimeout(task.timer);
                            task.timer = null;
                        }
                        if (task.processedFile && task.processedFile.previewUrl) {
                            try { URL.revokeObjectURL(task.processedFile.previewUrl); } catch {}
                        }
                        // حذف الكارد من الواجهة مباشرة
                        const card = document.getElementById('preview_att_' + task.id);
                        if (card && card.parentNode) {
                            card.parentNode.removeChild(card);
                        }
                        arr.splice(idx, 1);
                        if (arr.length === 0) window.allDocs.delete(personKey);
                        // تحديث الواجهة
                        if (typeof renderAttachmentTasksUI === 'function') {
                            window.renderAttachmentTasksUI(personKey);
                        }
                        console.log('[handleAttachmentCancelAndCleanup] تم حذف المهمة والكارد:', task.id, personKey);
                        found = true;
                        break;
                    }
                }
            }
            if (!found) {
                console.warn('[handleAttachmentCancelAndCleanup] لم يتم العثور على المهمة للحذف!');
            }
        }

            // علامة زاوية دائمة (✔ نجاح / ✕ فشل) تُلصق على صورة المرفق
            function appendUploadMark(target, isError) {
                if (!target) return;
                target.querySelectorAll('.upload-success-mark').forEach(mark => mark.remove());
                const mark = document.createElement('div');
                mark.className = 'upload-success-mark' + (isError ? ' error' : '');
                mark.textContent = isError ? '✕' : '✔';
                target.appendChild(mark);
            }

            // تحسين renderAttachmentTasksUI للعرض الفوري المحسن
            window.renderAttachmentTasksUI = function(personKey) {
                console.log(`[renderAttachmentTasksUI] 🎨 تحديث واجهة البوابة: ${personKey}`);

                // تحقق أن البوابة موجودة فعلياً في الصفحة
                let previewDiv = null;
                const zone = document.querySelector(`[data-upload-zone="${personKey}"]`);
                if (zone) {
                    previewDiv = zone.querySelector('.mainDocumentPreview');
                }

                // إذا لم توجد البوابة في الصفحة، لا تعرض شيئاً واحذف المرفقات من allDocs
                if (!previewDiv) {
                    console.warn(`[renderAttachmentTasksUI] بوابة ${personKey} غير موجودة في الصفحة`);
                    removeAllAttachmentTasksForPersonKey(personKey);
                    return;
                }

                // تحرير روابط الصور القديمة قبل إعادة البناء (منع تسرّب الذاكرة عند تحديث التقدم)
                previewDiv.querySelectorAll('.attachment-card[data-object-url]').forEach(oldCard => {
                    URL.revokeObjectURL(oldCard.dataset.objectUrl);
                });
                previewDiv.innerHTML = '';
                const arr = allDocs.get(personKey) || [];

                console.log(`[renderAttachmentTasksUI] عدد المهام للعرض: ${arr.length}`);

                arr.forEach((task, index) => {
                    // حماية ضد undefined/null في status
                    let safeStatus = (typeof task.status === 'string' && task.status.trim() !== '') ? task.status : 'unknown';
                    if (safeStatus === 'unknown') {
                        console.warn('[renderAttachmentTasksUI] حالة مهمة غير معروفة: undefined أو غير معرفة', task);
                    }
                    console.log(`[renderAttachmentTasksUI] معالجة مهمة ${index + 1}/${arr.length}:`, {
                        id: task.id,
                        status: safeStatus,
                        fileName: task.originalFile ? task.originalFile.name : 'مجهول',
                        isImage: task.originalFile ? task.originalFile.type.startsWith('image/') : false
                    });

                    const card = document.createElement('div');
                    card.className = 'card mb-2 attachment-card';
                    card.id = 'preview_att_' + task.id; // معرف فريد لكل بطاقة
                    card.style.width = '170px';
                    card.style.display = 'inline-block';
                    card.style.marginRight = '8px';

                    const cardBody = document.createElement('div');
                    cardBody.className = 'card-body p-2 text-center';

                    // عنوان نوع الوثيقة
                    const docType = document.createElement('div');
                    docType.className = 'fw-bold mb-1';
                    docType.textContent = task.docTypeName || task.docType || '';
                    cardBody.appendChild(docType);

                    // لا نعرض اسم الملف للمستخدم - فقط نوع الوثيقة والصورة

                    // ⭐ منطق العرض الفوري المحسن
                    let previewFile = null;
                    let showProcessingOverlay = false;
                    let uploadOverlayTarget = null;

                    // أولوية العرض: دائماً اعرض ملف صالح (بما في HEIC)
                    if (task.originalFile && (
                        (task.originalFile.type && task.originalFile.type.startsWith('image/')) ||
                        isHeicFile(task.originalFile)
                    )) {
                        previewFile = task.originalFile; // العرض الفوري للملف الأصلي
                        console.log(`[renderAttachmentTasksUI] ✅ استخدام الملف الأصلي للعرض الفوري: ${task.originalFile.name}`);

                        // استبدال بالملف المعالج إذا اكتمل القص فعلياً
                        if (safeStatus === 'completed' &&
                            task.isProcessed &&
                            task.processedFile &&
                            task.processedFile !== task.originalFile &&
                            task.processedFile.type &&
                            task.processedFile.type.startsWith('image/')) {
                            previewFile = task.processedFile;
                            console.log(`[renderAttachmentTasksUI] 🔄 استبدال بالملف المعالج: ${task.processedFile.name}`);
                        }

                        // إظهار overlay المعالجة أثناء pending/processing فقط
                        if (safeStatus === 'pending' || safeStatus === 'processing') {
                            showProcessingOverlay = true;
                            console.log(`[renderAttachmentTasksUI] 🔄 إظهار overlay للحالة: ${safeStatus}`);
                        }
                    }

                    if (previewFile) {
                        const imgContainer = document.createElement('div');
                        imgContainer.className = 'position-relative mb-1 attachment-preview-container';
                        imgContainer.style.display = 'inline-block';
                        uploadOverlayTarget = imgContainer;

                        const img = document.createElement('img');
                        const objectUrl = URL.createObjectURL(previewFile);
                        img.src = objectUrl;
                        img.style.maxWidth = '100px';
                        img.style.maxHeight = '100px';
                        img.className = 'rounded border';

                        // إضافة تأثير المعالجة إذا لزم الأمر
                        if (showProcessingOverlay) {
                            // تطبيق تأثير شفافية على الصورة أثناء المعالجة
                            img.style.opacity = '0.7';
                            img.style.filter = 'blur(1px)';

                            // إضافة spinner فوق الصورة
                            const overlay = document.createElement('div');
                            overlay.className = 'position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center processing-overlay';
                            overlay.style.background = 'rgba(0,0,0,0.3)';
                            overlay.style.borderRadius = '8px';

                            const spinner = document.createElement('div');
                            spinner.className = 'spinner-border spinner-border-sm text-light';
                            spinner.style.width = '1.5rem';
                            spinner.style.height = '1.5rem';

                            const processingText = document.createElement('div');
                            processingText.className = 'small text-light mt-1 text-center';
                            processingText.style.fontSize = '0.7rem';
                            processingText.textContent = safeStatus === 'pending' ? 'انتظار...' : 'معالجة...';

                            overlay.appendChild(spinner);
                            overlay.appendChild(processingText);
                            imgContainer.appendChild(img);
                            imgContainer.appendChild(overlay);
                        } else {
                            imgContainer.appendChild(img);
                        }

                        cardBody.appendChild(imgContainer);
                        card.dataset.objectUrl = objectUrl;
                    }

                    const statusDiv = document.createElement('div');
                    statusDiv.className = 'mt-1';

                    // تحسين عرض الحالات مع رسائل واضحة ومناسبة للموبايل
                    switch (safeStatus) {
                        case 'pending':
                            statusDiv.innerHTML = '<span class="status-badge pending">🔄 تحضير...</span>';
                            break;
                        case 'processing':
                            statusDiv.innerHTML = '<span class="status-badge processing">⚙️ جاري القص...</span>';
                            break;
                        case 'completed':
                            if (task.uploadStatus === 'uploading') {
                                statusDiv.innerHTML = `<span class="status-badge processing" style="font-size: 0.75rem;">⏳ جاري الرفع (${task.uploadProgress || 0}%)</span>
                                <div class="progress mt-1 mx-auto" style="height: 5px; width: 80%;">
                                  <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: ${task.uploadProgress || 0}%"></div>
                                </div>`;
                                // طبقة تقدم فوق الصورة نفسها
                                if (uploadOverlayTarget) {
                                    const progressOverlay = document.createElement('div');
                                    progressOverlay.className = 'upload-progress-overlay';

                                    const percentLabel = document.createElement('div');
                                    percentLabel.className = 'upload-percent';
                                    percentLabel.textContent = `جاري الرفع ${task.uploadProgress || 0}%`;

                                    const bar = document.createElement('div');
                                    bar.className = 'upload-bar';
                                    const barFill = document.createElement('div');
                                    barFill.className = 'upload-bar-fill';
                                    barFill.style.width = `${task.uploadProgress || 0}%`;
                                    bar.appendChild(barFill);

                                    progressOverlay.appendChild(percentLabel);
                                    progressOverlay.appendChild(bar);
                                    uploadOverlayTarget.appendChild(progressOverlay);
                                }
                            } else if (task.uploadStatus === 'error') {
                                statusDiv.innerHTML = `<span class="status-badge failed">❌ فشل الرفع</span><br><span class="text-danger small" style="font-size: 0.65rem;">${task.errorMessage || 'خطأ في الشبكة'}</span>`;
                                card.classList.add('upload-error');
                                appendUploadMark(uploadOverlayTarget, true);
                            } else {
                                statusDiv.innerHTML = '<span class="status-badge completed">✅ تم الرفع بنجاح</span>';
                                card.classList.add('upload-done');
                                appendUploadMark(uploadOverlayTarget, false);
                            }
                            // إضافة تأثير نجاح للبطاقة
                            card.classList.add('attachment-card');
                            setTimeout(() => {
                                card.classList.add('success-flash');
                            }, 100);
                            break;
                        case 'failed':
                            const errorMsg = task.errorMessage || 'خطأ غير معروف';
                            // تجنب إظهار "timeout" كرسالة خطأ غامضة
                            const displayMsg = errorMsg.includes('timeout') || errorMsg.includes('انتهى')
                                ? 'انتهت المهلة'
                                : errorMsg.length > 25 ? errorMsg.substring(0, 25) + '...' : errorMsg;
                            statusDiv.innerHTML = `<span class="status-badge failed">❌ فشل</span><br><span class="text-danger small" style="font-size: 0.65rem;">${displayMsg}</span>`;
                            card.classList.add('upload-error');
                            appendUploadMark(uploadOverlayTarget, true);
                            break;
                        default:
                            statusDiv.innerHTML = '<span class="status-badge">❓ غير معروف</span>';
                            // سجل تحذير فقط أول مرة لكل حالة غير معروفة
                            if (safeStatus === 'unknown') {
                                // تم تسجيل التحذير أعلاه
                            } else {
                                console.warn('[renderAttachmentTasksUI] حالة مهمة غير معروفة (غير unknown):', safeStatus, task);
                            }
                    }
                    // إعادة المحاولة: فشل الرفع المجزأ يعيد الرفع، وفشل المعالجة يعيد القص
                    if (safeStatus === 'completed' && task.uploadStatus === 'error') {
                        const retryUploadBtn = document.createElement('button');
                        retryUploadBtn.type = 'button';
                        retryUploadBtn.className = 'btn btn-warning btn-sm mt-2';
                        retryUploadBtn.textContent = 'إعادة محاولة الرفع';
                        retryUploadBtn.onclick = function() { startChunkUpload(task, personKey); };
                        cardBody.appendChild(retryUploadBtn);
                    }
                    if (safeStatus === 'failed') {
                        const retryProcessBtn = document.createElement('button');
                        retryProcessBtn.type = 'button';
                        retryProcessBtn.className = 'btn btn-warning btn-sm mt-2';
                        retryProcessBtn.textContent = 'إعادة المحاولة';
                        retryProcessBtn.onclick = function() { retryFailedTask(task, personKey); };
                        cardBody.appendChild(retryProcessBtn);
                    }
                    // delete feature from window.allDocs
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'btn btn-danger btn-sm mt-2';
                    delBtn.textContent = 'حذف';
                    delBtn.onclick = function() {
                        Swal.fire({
                            title: 'تأكيد الحذف',
                            text: 'هل أنت متأكد أنك تريد حذف هذا المرفق؟',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'نعم، احذف',
                            cancelButtonText: 'إلغاء'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                // اجمع كل البوابات التي سيتم تحديثها
                                const updatedKeys = [];
                                if (window.allDocs && window.allDocs instanceof Map) {
                                    for (let [key, arr] of window.allDocs.entries()) {
                                        const idx = arr.findIndex(t => t.id === task.id);
                                        if (idx !== -1) {
                                            // تنظيف objectUrl إذا كان موجوداً
                                            if (arr[idx].processedFile && arr[idx].processedFile.previewUrl) {
                                                try { URL.revokeObjectURL(arr[idx].processedFile.previewUrl); } catch {}
                                            }
                                            arr.splice(idx, 1);
                                            if (arr.length === 0) window.allDocs.delete(key);
                                            updatedKeys.push(key);
                                        }
                                    }
                                    if (window._preservedAttachments) {
                                    for (let [key, arr] of Object.entries(window._preservedAttachments)) {
                                        const idx = arr.findIndex(t => t.id === task.id);
                                        if (idx !== -1) {
                                            arr.splice(idx, 1);
                                            // إذا أصبحت المصفوفة فارغة، احذف المفتاح
                                            if (arr.length === 0) delete window._preservedAttachments[key];
                                        }
                                    }
                                }
                                }
                                // تحديث الواجهة بعد الحذف دفعة واحدة
                                if (typeof window.renderAttachmentTasksUI === 'function') {
                                    updatedKeys.forEach(key => window.renderAttachmentTasksUI(key));
                                }
                                // حذف الكارد من الواجهة مباشرة (احتياطي)
                                const card = document.getElementById('preview_att_' + task.id);
                                if (card && card.parentNode) {
                                    card.parentNode.removeChild(card);
                                }
                                console.log('[حذف المرفق] تم حذف المرفق من جميع البوابات:', task.id);
                            }
                        });
                    };
                    cardBody.appendChild(delBtn);
                    card.appendChild(cardBody);
                    previewDiv.appendChild(card);
                });

                // عدم إخفاء عناصر input[type="file"]؛ تركها طبيعية للسماح بفتح منتقي الملفات بشكل صحيح
            }

            function initUploadZone(zone) {
                const personKey = zone.getAttribute('data-upload-zone');
                if (!personKey || personKey === 'template' || personKey.includes('template')) {
                    console.warn('[initUploadZone] تجاهل تهيئة منطقة رفع بقيمة template أو فارغة:', {zone, personKey});
                    return;
                }
                const fileInput = zone.querySelector('input[type="file"]');
                const docTypeSelect = zone.querySelector('select');
                if (!fileInput || !docTypeSelect) {
                    console.error('[initUploadZone] عناصر الرفع مفقودة في المنطقة:', personKey, {fileInput, docTypeSelect});
                    return;
                }
                // التأكد من أن المنطقة لم يتم تهيئتها مسبقاً
                if (zone.dataset.initialized === 'true') {
                    console.log('[initUploadZone] المنطقة مهيأة مسبقاً:', personKey);
                    return;
                }

                // وضع علامة التهيئة
                zone.dataset.initialized = 'true';

                console.log(`[initUploadZone] تهيئة منطقة رفع الملفات: personKey=${personKey}`, {zone, fileInput, docTypeSelect});

                // دعم رفع ملفات متعددة
                fileInput.setAttribute('multiple', 'multiple');

                // إزالة مستمعي الأحداث السابقين لتجنب التكرار
                const newFileInput = fileInput.cloneNode(true);
                fileInput.parentNode.replaceChild(newFileInput, fileInput);

                // ⭐ التكامل المحسن مع مودال اختيار مصدر الصورة
                newFileInput.addEventListener('click', function(e) {
                    // على الكمبيوتر: السماح للمتصفح بفتح منتقي الملفات بشكل طبيعي.
                    const deviceInfo = window.DeviceImageSource ? window.DeviceImageSource.detectDevice() : null;

                    if (deviceInfo && (deviceInfo.isMobile || deviceInfo.isTablet) && window.DeviceImageSource) {
                        // على الهاتف/التابلت: منع المنتقي الافتراضي؛ الاختيار يتم عبر مودال المصدر فقط
                        e.preventDefault();
                        e.stopPropagation();

                        window.DeviceImageSource.showModal(async function(selectedFile) {
                            if (selectedFile) {
                                console.log('📱 [DeviceIntegration] تم استلام ملف من مودال اختيار المصدر:', selectedFile.name);
                                await handleFileSelection(selectedFile, personKey, docTypeSelect, newFileInput);
                            }
                        });

                        return;
                    }

                    console.log('💻 [DeviceIntegration] كمبيوتر أو مودال غير متوفر، استخدام الطريقة العادية');
                });

                // دالة معالجة اختيار الملف (منفصلة للاستخدام المشترك)
                async function handleFileSelection(file, personKey, docTypeSelect, fileInput) {
                    console.log('🟠 محاولة رفع ملف، قيمة نوع الوثيقة:', docTypeSelect.value, 'في المنطقة:', personKey);

                    // منع المستخدم من الرفع إذا كانت هناك معالجة جارية
                    if (window.isProcessingAttachment) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'جاري معالجة ملف آخر',
                            text: 'الرجاء الانتظار حتى تنتهي معالجة الملف الحالي قبل رفع ملف جديد.',
                            confirmButtonText: 'حسناً'
                        });
                        return;
                    }

                    if (!docTypeSelect.value || docTypeSelect.value === 'undefined' || docTypeSelect.value === '') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'تنبيه',
                            text: 'يجب اختيار نوع الوثيقة أولاً قبل رفع الملف.',
                            confirmButtonText: 'حسناً'
                        });
                        return;
                    }

                    // 📷 صور فقط: منع أي مستند أو PDF أو فيديو قبل إضافته للمهمة
                    if (!isImageAttachmentFile(file)) {
                        Swal.fire({
                            icon: 'error',
                            title: 'نوع الملف غير مدعوم',
                            text: 'يُسمح بالصور فقط (JPG، PNG، WEBP، HEIC...). لا تُقبل ملفات PDF أو الفيديو أو المستندات.',
                            confirmButtonText: 'حسناً'
                        });
                        if (fileInput && fileInput.value) {
                            fileInput.value = '';
                        }
                        return;
                    }

                    // استخراج رقم الهوية والبيانات الأخرى
                    let personId = '';

                    if (personKey === 'main') {
                        const idInput = document.getElementById('data_id_number');
                        personId = idInput ? idInput.value.trim() : '';
                        if (!personId) {
                            personId = 'default_main';
                            console.log('[handleFileSelection] استخدام قيمة افتراضية للبيانات الأساسية:', personId);
                        }
                    } else if (personKey === 'deceased_father') {
                        const fatherIdInput = document.querySelector('input[name="father_id"]');
                        personId = fatherIdInput ? fatherIdInput.value.trim() : '';
                        if (!personId) {
                            personId = 'default_father';
                            console.log('[handleFileSelection] استخدام قيمة افتراضية للأب المتوفى:', personId);
                        }
                    } else if (personKey === 'deceased_mother') {
                        const motherIdInput = document.querySelector('input[name="deceased_mother_id"]');
                        personId = motherIdInput ? motherIdInput.value.trim() : '';
                        if (!personId) {
                            personId = 'default_mother';
                            console.log('[handleFileSelection] استخدام قيمة افتراضية للأم المتوفية:', personId);
                        }
                    } else if (/^additional_deceased_\d+$/.test(personKey)) {
                        const form = zone.closest('.additional-deceased-form');
                        const personIdInput = form ? form.querySelector('input[name$="[id_number]"]') : null;
                        personId = personIdInput ? personIdInput.value.trim() : '';
                        if (!/^[0-9]{9}$/.test(personId)) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'تنبيه',
                                text: 'أدخل رقم هوية المتوفى المكوّن من تسعة أرقام قبل رفع الوثيقة.',
                                confirmButtonText: 'حسناً'
                            });
                            return;
                        }
                    } else if (personKey.startsWith('family_')) {
                        const form = zone.closest('.family-member-form');
                        if (form) {
                            const personIdInput = form.querySelector('input[name$="[person_id]"]');
                            personId = personIdInput ? personIdInput.value.trim() : '';

                            if (personId && !/^[0-9]{9}$/.test(personId)) {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'تنبيه',
                                    text: 'رقم الهوية يجب أن يكون مكوناً من تسعة أرقام فقط.',
                                    confirmButtonText: 'حسناً'
                                });
                                return;
                            }
                        }
                    }

                    const docTypeValue = docTypeSelect.value;
                    // الحصول على اسم الوثيقة من النص المعروض في القائمة
                    const docTypeName = docTypeSelect.options[docTypeSelect.selectedIndex]?.text || docTypeValue;
                    const fileIdNumber = document.querySelector('input[name="file_id_number"]')?.value || '';

                    // تحويل HEIC إلى JPEG قبل إنشاء المهمة حتى يظهر التحويل في المعاينة فوراً
                    if (isHeicFile(file)) {
                        console.log('🔄 تحويل HEIC إلى JPEG قبل إضافة المهمة:', file.name);
                        try {
                            const convertFn = window.convertHeicToJpeg;
                            if (!convertFn) {
                                Swal.fire({ icon: 'error', title: 'خطأ', text: 'مكتبة تحويل HEIC غير متوفرة. يرجى تحديث الصفحة.', confirmButtonText: 'حسناً' });
                                return;
                            }
                            file = await convertFn(file);
                            console.log('✅ تم تحويل HEIC بنجاح:', file.name);
                        } catch (e) {
                            console.error('خطأ في تحويل HEIC:', e);
                            Swal.fire({ icon: 'error', title: 'خطأ', text: 'فشل في تحويل صورة HEIC', confirmButtonText: 'حسناً' });
                            return;
                        }
                    }

                    console.log('📋 تفاصيل الرفع:', {
                        personKey: personKey,
                        personId: personId,
                        docTypeValue: docTypeValue,
                        docTypeName: docTypeName,
                        fileIdNumber: fileIdNumber,
                        fileName: file.name
                    });

                    // إضافة المهمة إلى النظام
                    console.log('🟢 رفع ملف جديد:', file.name, 'نوع الوثيقة:', docTypeName, 'في المنطقة:', personKey);
                    window.addAttachmentTask(personKey, file, docTypeValue, personId, fileIdNumber, docTypeName);

                    // تنظيف input إذا كان من النوع العادي
                    if (fileInput && fileInput.value) {
                        setTimeout(() => { fileInput.value = ''; }, 10);
                    }
                }

                newFileInput.addEventListener('change', function(e) {
                    if (e.target.files && e.target.files.length > 0) {
                        // معالجة كل ملف منفصل
                        Array.from(e.target.files).forEach(async file => {
                            await handleFileSelection(file, personKey, docTypeSelect, newFileInput);
                        });
                    }
                });

                // تعطيل القائمة المنسدلة أثناء المعالجة
                docTypeSelect.addEventListener('mousedown', function(e) {
                    if (window.isProcessingAttachment) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'جاري معالجة ملف',
                            text: 'الرجاء الانتظار حتى تنتهي معالجة الملف الحالي.',
                            confirmButtonText: 'حسناً'
                        });
                        return false;
                    }
                });

                // لا تعيد تعيين select إلا بعد رفع الملفات فعليًا (يمكنك التعليق على السطر التالي إذا أردت إبقاء الاختيار)
                // docTypeSelect.value = '';
                docTypeSelect.addEventListener('change', function() {
                    if (this.value && !this.disabled) {
                        setTimeout(() => {
                            try {
                                if (document.body.contains(newFileInput)) {
                                    newFileInput.click();
                                }
                            } catch (err) {
                                console.warn('[initUploadZone] فشل فتح منتقي الملفات بعد تغيير نوع الوثيقة:', err);
                            }
                        }, 50);
                    }

                    if (!allDocs.has(personKey)) return;
                    // تحديث نوع الوثيقة فقط للمهام التي لم تكتمل بعد (pending/processing)
                    allDocs.get(personKey).forEach(task => {
                        if (task.status === 'pending' || task.status === 'processing') {
                            task.docType = docTypeSelect.value;
                        }
                    });
                    window.renderAttachmentTasksUI(personKey);
                });
            }

            window.initUploadZone = initUploadZone;

            // تهيئة جميع مناطق الرفع الموجودة عند تحميل الصفحة
            function initializeAllUploadZones() {
                console.log('[initializeAllUploadZones] بدء تهيئة جميع مناطق الرفع...');

                // تهيئة المناطق الرئيسية أولاً
                document.querySelectorAll('[data-upload-zone]:not([data-upload-zone*="family_"])').forEach(zone => {
                    console.log('[initializeAllUploadZones] تهيئة منطقة رئيسية:', zone.getAttribute('data-upload-zone'));
                    // التحقق من توفر الدالة قبل الاستدعاء
                    if (typeof window.initUploadZone === 'function') {
                        window.initUploadZone(zone);
                    } else if (typeof initUploadZone === 'function') {
                        initUploadZone(zone);
                    } else {
                        console.warn('[initializeAllUploadZones] ⚠️ initUploadZone غير متوفرة للمنطقة الرئيسية');
                    }
                });

                // ثم تهيئة مناطق أفراد الأسرة
                document.querySelectorAll('[data-upload-zone*="family_"]').forEach(zone => {
                    const personKey = zone.getAttribute('data-upload-zone');
                    if (personKey && !personKey.includes('template')) {
                        console.log('[initializeAllUploadZones] تهيئة منطقة أفراد الأسرة:', personKey);
                        // التحقق من توفر الدالة قبل الاستدعاء
                        if (typeof window.initUploadZone === 'function') {
                            window.initUploadZone(zone);
                        } else if (typeof initUploadZone === 'function') {
                            initUploadZone(zone);
                        } else {
                            console.warn('[initializeAllUploadZones] ⚠️ initUploadZone غير متوفرة لأفراد الأسرة:', personKey);
                        }
                    }
                });

                console.log('[initializeAllUploadZones] تمت تهيئة جميع مناطق الرفع');
            }

            // تهيئة فورية
            initializeAllUploadZones();

            // تهيئة إضافية بعد تحميل كامل للصفحة للتأكد
            setTimeout(initializeAllUploadZones, 1000);

            // مراقبة محسنة لحذف وإضافة أفراد الأسرة
            const familyContainer = document.getElementById('familyMembersContainer');
            if (familyContainer) {
                const observer = new MutationObserver(function(mutations) {
                    let shouldCleanup = false;
                    let shouldInitialize = false;

                    // حفظ مرفقات البوابات الأساسية والمتوفين قبل أي تغييرات
                    preserveMainAndDeceasedAttachments();

                    // جمع جميع personKey الحاليين في الصفحة
                    const currentKeys = Array.from(document.querySelectorAll('[data-upload-zone]'))
                        .map(zone => zone.getAttribute('data-upload-zone'))
                        .filter(key => key && key !== 'template');

                    mutations.forEach(function(mutation) {
                        // التعامل مع العقد المحذوفة
                        mutation.removedNodes.forEach(function(node) {
                            if (node.nodeType === 1 && node.querySelector) {
                                const removedZones = node.querySelectorAll('[data-upload-zone]');
                                if (removedZones.length > 0) {
                                    shouldCleanup = true;
                                }
                            }
                        });

                        // التعامل مع العقد المضافة
                        mutation.addedNodes.forEach(function(node) {
                            if (node.nodeType === 1 && node.querySelector) {
                                const addedZones = node.querySelectorAll('[data-upload-zone]');
                                if (addedZones.length > 0) {
                                    shouldInitialize = true;
                                }
                            }
                        });
                    });

                    // تنظيف المرفقات للمناطق المحذوفة
                    if (shouldCleanup && window.allDocs) {
                        Array.from(window.allDocs.keys()).forEach(personKey => {
                            if (personKey.startsWith('family_') && !currentKeys.includes(personKey)) {
                                console.log('[Observer] حذف مرفقات منطقة محذوفة:', personKey);
                                removeAllAttachmentTasksForPersonKey(personKey);
                            }
                        });
                    }

                    // تهيئة مناطق الرفع الجديدة
                    if (shouldInitialize) {
                        setTimeout(() => {
                            document.querySelectorAll('[data-upload-zone]').forEach(zone => {
                                const personKey = zone.getAttribute('data-upload-zone');
                                if (personKey && !personKey.includes('template') && zone.dataset.initialized !== 'true') {
                                    console.log('[Observer] تهيئة منطقة رفع جديدة:', personKey);
                                    // التحقق من توفر الدالة قبل الاستدعاء
                                    if (typeof window.initUploadZone === 'function') {
                                        window.initUploadZone(zone);
                                    } else if (typeof initUploadZone === 'function') {
                                        initUploadZone(zone);
                                    } else {
                                        console.warn('[Observer] ⚠️ initUploadZone غير متوفرة، تأجيل التهيئة:', personKey);
                                    }
                                }
                            });

                            // استعادة المرفقات المحمية بعد التحديثات
                            setTimeout(() => {
                                window.restoreMainAndDeceasedAttachments();
                            }, 100);
                        }, 100);
                    }
                });

                observer.observe(familyContainer, {
                    childList: true,
                    subtree: true,
                    attributes: false,
                    characterData: false
                });

                console.log('[documentUpload] تم تهيئة مراقب أفراد الأسرة مع حماية المرفقات');
            }

            document.querySelectorAll('.family-member-form input[name$="[person_id]"]').forEach(function(input) {
                input.addEventListener('input', function(e) {
                    const form = input.closest('.family-member-form');
                    const match = input.name.match(/family_members\[(\d+)\]/);
                    if (!match) return;
                    const index = match[1];
                    const personKey = `family_${index}`;
                    if (window.allDocs && window.allDocs.has(personKey)) {
                        window.allDocs.get(personKey).forEach(task => {
                            task.personId = input.value;
                        });
                        window.renderAttachmentTasksUI(personKey);
                        console.log('🟢 تم تحديث رقم هوية فرد الأسرة في جميع مهامه:', personKey, input.value, window.allDocs.get(personKey));
                    }
                });
            });
        });

        // 🔑 مفتاح فريد للمرفق — يعتمد على id إن وُجد، وإلا على بصمة محتوى الملف
        // كثير من الأصناف المضافة عبر manageForm ليس لها id، فكان الاعتماد على id وحده
        // يجعل مجموعة currentIds تجاهلها خطأً أو تسمح بإعادة إضافتها مكررة.
        function attachmentDocKey(doc) {
            if (doc && doc.id) return 'id:' + doc.id;
            // بعض الأصناف تحمل processedFile=true (بلا كائن ملف) والملف في حقل file
            const candidates = [doc && doc.originalFile, doc && doc.processedFile, doc && doc.file];
            let f = null;
            for (let i = 0; i < candidates.length; i++) {
                const c = candidates[i];
                if (c && typeof c === 'object' && (c.name || typeof c.size === 'number')) { f = c; break; }
            }
            const name = (f && f.name) || '';
            const size = (f && typeof f.size === 'number') ? f.size : 0;
            return ['c', (doc && doc.personId) || (doc && doc.personKey) || '', (doc && (doc.type || doc.docType)) || '', name, size, (doc && doc.tempPath) || ''].join('|');
        }

        // إضافة دالة خاصة للتأكد من حفظ مرفقات البوابات الأساسية والمتوفين
        function preserveMainAndDeceasedAttachments() {
            if (!window.allDocs) return;

            // نسخ البيانات الحالية بطريقة عميقة (deep copy)
            const currentState = {};
            const protectedKeys = ['main', 'deceased_father', 'deceased_mother', 'default_main', 'default_father', 'default_mother'];

            window.allDocs.forEach((value, key) => {
                // حفظ المرفقات للبوابات الأساسية والمتوفين وأي مفتاح غير خاص بأفراد الأسرة
                if (protectedKeys.includes(key) || key.startsWith('default_') || (!key.startsWith('family_'))) {
                    // عمل نسخة عميقة من المصفوفة مع الاحتفاظ بالخصائص المهمة
                    const deepCopy = value.map(task => ({
                        id: task.id,
                        // type مطلوب: بعض الأصناف تحمل type فقط وليس docType، وفقدانه يجعل
                        // المرفق يُرسل بدون نوع وثيقة فيُرفض في الخادم
                        type: task.type || task.docType,
                        personKey: task.personKey,
                        docType: task.docType,
                        personId: task.personId,
                        fileId: task.fileId,
                        fileIdNumber: task.fileIdNumber || '',
                        status: task.status,
                        // نسخ الملفات ومراجع البيانات المهمة
                        originalFile: task.originalFile,
                        processedFile: task.processedFile,
                        isProcessed: task.isProcessed, uploadStatus: task.uploadStatus, tempPath: task.tempPath, errorMessage: task.errorMessage, uploadProgress: task.uploadProgress, timestamp: task.timestamp
                    }));

                    currentState[key] = deepCopy;
                    console.log(`🛡️ حفظ ${deepCopy.length} مرفق للبوابة: ${key}`);
                }
            });

            if (Object.keys(currentState).length > 0) {
                // تخزين النسخة في متغير عام مع طابع زمني
                window._preservedAttachments = currentState;
                window._preservedAttachmentsTimestamp = Date.now();
                console.log('🔒 تم حفظ نسخة من مرفقات البوابات الرئيسية:', Object.keys(currentState).join(', '));
            }
        }

        // تحسين دالة استرجاع المرفقات لتعمل بشكل أكثر ذكاءً
        window.restoreMainAndDeceasedAttachments = function(forceRestore = false) {
            if (!window.allDocs || !window._preservedAttachments) return false;

            // التحقق من المرفقات الحالية وما إذا كانت مفقودة
            const currentKeys = Array.from(window.allDocs.keys());
            const preservedKeys = Object.keys(window._preservedAttachments);
            let needsRestore = forceRestore;

            // التحقق مما إذا كانت البوابات الرئيسية مفقودة
            preservedKeys.forEach(key => {
                if (!currentKeys.includes(key) && window._preservedAttachments[key].length > 0) {
                    needsRestore = true;
                    console.log(`⚠️ اكتشاف فقدان البوابة: ${key} (${window._preservedAttachments[key].length} مرفق)`);
                }
            });

            if (!needsRestore) {
                // فحص إضافي: هل تم تقليل عدد المرفقات في أي بوابة؟
                preservedKeys.forEach(key => {
                    if (currentKeys.includes(key)) {
                        const currentCount = window.allDocs.get(key).length;
                        const preservedCount = window._preservedAttachments[key].length;

                        if (currentCount < preservedCount) {
                            console.log(`⚠️ اكتشاف نقص في المرفقات: ${key} (${currentCount}/${preservedCount})`);
                            needsRestore = true;
                        }
                    }
                });
            }

            if (needsRestore) {
                let restoredCount = 0;

                preservedKeys.forEach(key => {
                    const preservedDocs = window._preservedAttachments[key];

                    if (!preservedDocs || !preservedDocs.length) return;

                    // إذا لم تكن البوابة موجودة، أنشئها
                    if (!window.allDocs.has(key)) {
                        window.allDocs.set(key, [...preservedDocs]);
                        restoredCount += preservedDocs.length;
                        console.log(`🔄 استعادة البوابة المفقودة بالكامل: ${key} (${preservedDocs.length} مرفق)`);
                    } else {
                        // إذا كانت البوابة موجودة، أضف المرفقات المفقودة فقط
                        // المقارنة بمفتاح المحتوى (attachmentDocKey) وليس id وحده،
                        // لأن كثيراً من الأصناف ليس لها id فكان التحقق يُخفي التكرار أو يسمح به.
                        const currentDocs = window.allDocs.get(key);
                        const currentKeys = new Set(currentDocs.map(attachmentDocKey));

                        let addedCount = 0;
                        preservedDocs.forEach(doc => {
                            const docKey = attachmentDocKey(doc);
                            if (!currentKeys.has(docKey)) {
                                currentKeys.add(docKey);
                                currentDocs.push(doc);
                                addedCount++;
                                restoredCount++;
                            }
                        });

                        if (addedCount > 0) {
                            console.log(`🔄 استعادة ${addedCount} مرفق مفقود للبوابة: ${key}`);
                        }
                    }
                });

                if (restoredCount > 0) {
                    console.log(`✅ تمت استعادة ${restoredCount} مرفق للبوابات الرئيسية`);

                    // تحديث الواجهة لعرض المرفقات المستعادة
                    preservedKeys.forEach(key => {
                        if (window.allDocs.has(key)) {
                            // تأكد من وجود البوابة في الصفحة قبل تحديث الواجهة
                            const zone = document.querySelector(`[data-upload-zone="${key}"]`);
                            if (zone) {
                                window.renderAttachmentTasksUI(key);
                            }
                        }
                    });

                    return true;
                }
            }

            return false;
        };

        // تعزيز مراقبة الانتقال بين التبويبات لاستعادة المرفقات
        document.addEventListener('DOMContentLoaded', function() {
            // مراقبة الانتقال بين التبويبات
            document.querySelectorAll('.nav-link[data-bs-toggle="tab"]').forEach(tabLink => {
                tabLink.addEventListener('shown.bs.tab', function(e) {
                    const targetId = e.target.getAttribute('data-bs-target');

                    // الحفظ والاسترجاع عند التنقل بين التبويبات
                    preserveMainAndDeceasedAttachments();
                    setTimeout(() => {
                        window.restoreMainAndDeceasedAttachments();
                    }, 200);

                    // استرجاع إضافي عند الدخول إلى تبويبات محددة
                    if (targetId === '#basic' || targetId === '#deceased' || targetId === '#family-members') {
                        setTimeout(() => {
                            if (window.restoreMainAndDeceasedAttachments(true)) {
                                console.log(`🔎 استرجاع استباقي للمرفقات عند الدخول إلى التبويب: ${targetId}`);
                            }
                        }, 500);
                    }

                    // استعادة المرفقات بعد تحديث التبويب
                    setTimeout(() => {
                        if (targetId === '#review') {
                            console.log('📋 التبويب: المراجعة - فحص المرفقات قبل الإرسال');
                            window.restoreMainAndDeceasedAttachments(true);
                        }
                    }, 300);
                });
            });

            // حفظ المرفقات دوريًا
            setInterval(preserveMainAndDeceasedAttachments, 10000); // كل 10 ثوانِ

            // استرجاع المرفقات عند تحميل الصفحة
            setTimeout(() => {
                preserveMainAndDeceasedAttachments();
            }, 1000);
        });

</script>
@endpush
