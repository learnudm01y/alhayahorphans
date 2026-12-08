<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Models\Attachment;
use App\Models\GoogleDriveUpload;
use App\Models\ServerSyncAction;
use App\Services\RcloneGoogleDriveService;
use App\Support\DriveAttachmentName;
use App\Support\DriveOwnerName;

class ProcessRcloneUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5; // Retry up to 5 times on failure
    public $timeout = 3600; // Allow 1 hour for huge files
    private ?string $remoteBaseName = null;

    /**
     * ⚠️ بدون $backoff كانت المحاولات الخمس تنطلق متتالية بلا أي تأخير، فأي
     * عطل عابر في Drive أو الشبكة يحرقها كلها في ثوانٍ ويقتل الملف نهائياً.
     * الآن تراجع تصاعدي: دقيقة، ٥، ١٥، ٣٠ دقيقة.
     */
    public $backoff = [60, 300, 900, 1800];

    /** لا نُهدر كل المحاولات على استثناء واحد متكرّر. */
    public $maxExceptions = 3;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(
        public int $attachmentId,
        public int $googleDriveUploadId,
        public string $finalPath,
        public string $associationName,
        public string $orphanName,
        public string $documentTypeName,
        public string $extension,
        public bool $keepLocalFile = false,
        // اسم صاحب الوثيقة فعلياً (المعيل/المتوفى/فرد الأسرة). وسيط أخير اختياري
        // حتى تبقى المهام المُسلسلة القديمة بثمانية وسائط صالحة للتفكيك.
        public ?string $ownerName = null,
        // قطاع مجلد المكفول الموحَّد {الاسم}_{الهوية}. يبقى وسيطاً منفصلاً عن
        // $orphanName لأن هذا يدخل اسم الملف أيضاً عبر driveOwnerName()، فلو حمل
        // الهوية لتكررت في اسم النسخة (اسم_هوية_رقم_هوية_…).
        public ?string $orphanFolder = null
    ) {
        $this->remoteBaseName = $this->driveAttachmentBaseName();
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(RcloneGoogleDriveService $rcloneService)
    {
        Log::info("🚀 Starting async Rclone upload for attachment ID: {$this->attachmentId}");

        // حارس ضد التكرار: مهمة سابقة أنهت الرفع بالفعل — لا نعيد rclone
        // لنفس الملف (كان ينتج نسختين على Drive عند إعادة الجدولة المتزامنة).
        $guard = GoogleDriveUpload::find($this->googleDriveUploadId);
        if ($guard && $guard->upload_status === 'completed') {
            Log::info("⏭️ GoogleDriveUpload #{$this->googleDriveUploadId} already completed — skip duplicate job");
            $this->notifyCompletedIfMissing($guard->file_name, $guard->google_drive_file_id, $guard->uploaded_by);
            return;
        }

        if (!file_exists($this->finalPath)) {
            Log::error("❌ Local file not found for async Rclone upload: {$this->finalPath}");
            GoogleDriveUpload::where('id', $this->googleDriveUploadId)->update([
                'upload_status' => 'failed',
            ]);

            $uploadRecord = GoogleDriveUpload::find($this->googleDriveUploadId);
            $fileName = $uploadRecord ? $uploadRecord->file_name : ($this->documentTypeName . '.' . $this->extension);

            // [NEW] Insert into offline_upload_statuses (Inbox) for FAILURE due to missing file
            \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                'user_id' => $uploadRecord ? ($uploadRecord->uploaded_by ?? null) : null,
                'file_name' => $fileName,
                'status' => 'failed',
                'error_message' => 'Local file lost on server',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Broadcast real-time update for failure
            try {
                $payload = json_encode([
                    'event' => 'UploadStatusUpdated',
                    'file_name' => $fileName,
                    'status' => 'failed'
                ]);
                \Illuminate\Support\Facades\Http::withBody($payload, 'application/json')->post('http://127.0.0.1:6001/broadcast');
            } catch (\Exception $broadcastEx) {
            }

            return;
        }

        try {
            $result = $rcloneService->uploadFile(
                $this->finalPath,
                $this->associationName,
                // ?? لا ?: : المهام المُسلسلة قبل هذا التغيير لا تحمل الخاصية أصلاً.
                $this->orphanFolder ?? $this->orphanName,
                $this->remoteBaseName ??= $this->driveAttachmentBaseName(),
                $this->extension,
                1
            );

            if (!$result['success']) {
                throw new \Exception("Failed to upload via Rclone: " . ($result['message'] ?? 'Unknown error'));
            }

            $remotePath = $result['remote_path'];
            $fileId = 'rclone_' . uniqid(); 

            if (!$this->keepLocalFile) {
                Attachment::where('id', $this->attachmentId)->update([
                    'file_path' => $remotePath
                ]);
            }

            // Update Google Drive Upload Record
            GoogleDriveUpload::where('id', $this->googleDriveUploadId)->update([
                'google_drive_file_id' => $fileId,
                'google_drive_path' => $remotePath,
                'upload_status' => 'completed',
                'upload_progress' => 100,
                'synced_to_server' => true,
            ]);

            Log::info("✅ Async Rclone upload successful to path: {$remotePath}");

            $uploadRecord = GoogleDriveUpload::find($this->googleDriveUploadId);
            $fileName = $uploadRecord ? $uploadRecord->file_name : ($this->documentTypeName . '.' . $this->extension);

            // [NEW] Insert into offline_upload_statuses (Inbox)
            \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                'user_id' => $uploadRecord ? ($uploadRecord->uploaded_by ?? null) : null,
                'file_name' => $fileName,
                'status' => 'completed',
                'google_drive_file_id' => $fileId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Broadcast real-time update to Mobile App (Fallback/Optimistic update)
            try {
                $payload = json_encode([
                    'event' => 'UploadStatusUpdated',
                    'file_name' => $fileName,
                    'status' => 'completed'
                ]);
                
                \Illuminate\Support\Facades\Http::withBody($payload, 'application/json')->post('http://127.0.0.1:6001/broadcast');
            } catch (\Exception $e) {
                Log::error("❌ Failed to broadcast UploadStatusUpdated: " . $e->getMessage());
            }

            if (!$this->keepLocalFile) {
                @unlink($this->finalPath);
            }

        } catch (\Exception $e) {
            Log::error("❌ Rclone async upload failed: " . $e->getMessage());
            
            // Allow Laravel to retry it if tries < max. If it fails ultimately, the failed_jobs table catches it.
            // But we should also mark it failed in our table if it reaches the end of its retries.
            if ($this->attempts() >= $this->tries) {
                GoogleDriveUpload::where('id', $this->googleDriveUploadId)->update([
                    'upload_status' => 'failed',
                ]);
                
                $uploadRecord = GoogleDriveUpload::find($this->googleDriveUploadId);
                $fileName = $uploadRecord ? $uploadRecord->file_name : ($this->documentTypeName . '.' . $this->extension);

                // [NEW] Insert into offline_upload_statuses (Inbox) for FAILURE
                \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                    'user_id' => $uploadRecord ? ($uploadRecord->uploaded_by ?? null) : null,
                    'file_name' => $fileName,
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                // Broadcast real-time update for failure
                try {
                    $payload = json_encode([
                        'event' => 'UploadStatusUpdated',
                        'file_name' => $fileName,
                        'status' => 'failed'
                    ]);
                    
                    \Illuminate\Support\Facades\Http::withBody($payload, 'application/json')->post('http://127.0.0.1:6001/broadcast');
                } catch (\Exception $broadcastEx) {
                    Log::error("❌ Failed to broadcast UploadStatusUpdated (failed): " . $broadcastEx->getMessage());
                }
            }
            
            throw $e;
        }
    }

    /**
     * اسم النسخة على Drive فقط. اسم التخزين المحلي (stored_file_name/file_path)
     * لا يُمَسّ: كشف «الصورة الشخصية» في تقارير الـPDF يقرأ بادئة اسمه، ومسار
     * storage/uploads/xxxxxx/ هو هوية الرفع لدى تحسين المستندات وفحص الوجه.
     */
    private function driveAttachmentBaseName(): string
    {
        try {
            $attachment = Attachment::find($this->attachmentId);
            $upload = GoogleDriveUpload::find($this->googleDriveUploadId);

            // رقم الملف = اسم المجلد المكوّن من ٦ أرقام في مسار التخزين.
            $storagePath = (string) ($attachment?->file_path ?: $this->finalPath);
            preg_match('#uploads[/\\\\]+(\d{6})[/\\\\]#', $storagePath, $matches);

            return DriveAttachmentName::make(
                $this->driveOwnerName($attachment),
                $matches[1] ?? null,
                $attachment?->person_identity_number,
                $this->driveTypeLabel($attachment, $upload)
            );
        } catch (\Throwable $exception) {
            // الاسم رفاهية: لا يجوز أن يُسقط الرفع أو يحرق المحاولات الخمس.
            Log::warning('RCLONE_DRIVE_NAME_FALLBACK: ' . $exception->getMessage());

            return DriveAttachmentName::make(
                trim((string) ($this->ownerName ?? '')) ?: $this->orphanName,
                null,
                null,
                $this->documentTypeName
            );
        }
    }

    /**
     * صاحب الوثيقة لا المكفول: شهادة وفاة الأب ليست وثيقة اليتيم. المجلد يبقى
     * باسم المكفول (مجلد أسرة واحد)، أما الاسم فيحمل صاحب الملف حين نعرفه —
     * من صفحة التحديث مباشرة، أو من هوية المرفق في بقية المسارات.
     */
    private function driveOwnerName(?Attachment $attachment): string
    {
        $explicit = trim((string) ($this->ownerName ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }

        $resolved = DriveOwnerName::resolve($attachment?->person_identity_number);

        return $resolved !== null && trim($resolved) !== '' ? trim($resolved) : (string) $this->orphanName;
    }

    /**
     * نوع الوثيقة بالعربية. صفحة التحديث ترسل الوصف جاهزاً، أما بقية المسارات
     * فتحفظ file_type كمعرّف النوع (pref) أو كرقمه، فنرجع إليه.
     */
    private function driveTypeLabel(?Attachment $attachment, ?GoogleDriveUpload $upload): string
    {
        $description = trim((string) ($upload?->attachment_description ?: ''));
        if ($description !== '') {
            return $description;
        }

        $fileType = trim((string) ($attachment?->file_type ?: ''));
        if ($fileType !== '') {
            $documentType = ctype_digit($fileType)
                ? \App\Models\DocumentType::find((int) $fileType)
                : \App\Models\DocumentType::where('pref', $fileType)->first();
            $resolved = trim((string) ($documentType?->description ?: $documentType?->pref ?: ''));
            if ($resolved !== '') {
                return $resolved;
            }
        }

        return (string) $this->documentTypeName;
    }

    /**
     * ⚠️ هذه الدالة كانت غائبة تماماً — وهي السبب الجذري لبقاء الملفات في
     * حالة "processing_server" إلى الأبد على الجهاز.
     *
     * handle() تكتب حالة الفشل فقط داخل catch. لكن أكثر أسباب موت المهمة
     * شيوعاً لا تمرّ بـ catch إطلاقاً:
     *   • قتل المهمة عند تجاوز $timeout (إشارة SIGALRM)
     *   • استنفاد المحاولات عبر إعادة توزيع الطابور (لا استثناء أصلاً)
     *   • إعادة تشغيل عامل الطابور أو نفاد الذاكرة
     * في كل هذه الحالات لم يكن يُكتب أي شيء: لا حالة فشل في قاعدة البيانات،
     * ولا إشعار في صندوق وارد الجهاز. فيبقى الهاتف ينتظر خبراً لن يصل أبداً.
     *
     * failed() يستدعيها Laravel في كل مسارات الموت النهائي، فهي الضمانة
     * الوحيدة لإبلاغ الجهاز.
     */
    public function failed(?\Throwable $exception): void
    {
        $reason = $exception ? $exception->getMessage() : 'انتهت مهلة المهمة أو استُنفدت محاولاتها';

        Log::error("💀 ProcessRcloneUploadJob failed terminally", [
            'google_drive_upload_id' => $this->googleDriveUploadId,
            'attachment_id' => $this->attachmentId,
            'reason' => $reason,
        ]);

        try {
            $uploadRecord = GoogleDriveUpload::find($this->googleDriveUploadId);
            $fileName = $uploadRecord
                ? $uploadRecord->file_name
                : ($this->documentTypeName . '.' . $this->extension);

            if ($uploadRecord && $uploadRecord->upload_status !== 'completed') {
                $uploadRecord->update([
                    'upload_status' => 'failed',
                    'error_message' => mb_substr($reason, 0, 1000),
                ]);
            }

            // إبلاغ الجهاز: بدون هذا السطر يظل الملف معلقاً على الهاتف للأبد.
            // نتجنّب التكرار إن كان catch قد سجّل الإشعار بالفعل.
            $alreadyNotified = \Illuminate\Support\Facades\DB::table('offline_upload_statuses')
                ->where('file_name', $fileName)
                ->where('status', 'failed')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if (!$alreadyNotified) {
                \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                    'user_id' => $uploadRecord ? ($uploadRecord->uploaded_by ?? null) : null,
                    'file_name' => $fileName,
                    'status' => 'failed',
                    'error_message' => mb_substr($reason, 0, 500),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            try {
                \Illuminate\Support\Facades\Http::withBody(
                    json_encode([
                        'event' => 'UploadStatusUpdated',
                        'file_name' => $fileName,
                        'status' => 'failed',
                    ]),
                    'application/json'
                )->post('http://127.0.0.1:6001/broadcast');
            } catch (\Throwable $ignored) {
                // البث اختياري؛ صندوق الوارد هو القناة الموثوقة.
            }
        } catch (\Throwable $t) {
            Log::error("❌ failed() handler itself failed: " . $t->getMessage());
        }
    }

    /**
     * يضمن وجود إشعار «مكتمل» في صندوق الوارد إن كان الرفع انتهى
     * لكن الإشعار فُقد (أو أُقرّ من قبل عامل آخر قبل التحديث).
     */
    private function notifyCompletedIfMissing(?string $fileName, ?string $fileId, ?int $userId): void
    {
        if (!$fileName) {
            return;
        }

        try {
            $already = \Illuminate\Support\Facades\DB::table('offline_upload_statuses')
                ->where('file_name', $fileName)
                ->where('status', 'completed')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if ($already) {
                return;
            }

            \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                'user_id' => $userId,
                'file_name' => $fileName,
                'status' => 'completed',
                'google_drive_file_id' => $fileId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $t) {
            Log::warning('notifyCompletedIfMissing failed: ' . $t->getMessage());
        }
    }
}
