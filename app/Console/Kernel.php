<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // مزامنة احتياطية شاملة لحالة الكفالة مرة واحدة يومياً (الـ Observer يعمل بشكل لحظي عند كل تغيير)
        $schedule->job(new \App\Jobs\SyncSponsorshipStatusJob())
                 ->dailyAt('03:00')
                 ->withoutOverlapping(120)
                 ->name('sync-sponsorship-status-daily')
                 ->onFailure(function () {
                     \Illuminate\Support\Facades\Log::error('SyncSponsorshipStatusJob: فشل التنفيذ اليومي');
                 });

        // تنظيف نهائي لعناصر سلة فحص الوجوه المتجاوزة مدة الاسترجاع (محلي فقط)
        $schedule->command('attachments:face-trash-purge')
                 ->dailyAt('04:00')
                 ->withoutOverlapping()
                 ->name('face-trash-purge');

        // تنظيف الأكواد القديمة غير المستخدمة كل 5 دقائق (تقليل التنافس مع طلبات الويب)
        // ⏳ عتبة الاحتفاظ: 24 ساعة بدل 5 دقائق — الأكواد المحجوزة لصفحات
        //    مفتوحة قد لا تُحفظ خلال دقائق، وحذفها المبكر يسمح بإعادة إصدار
        //    رقم محجوز لطلب آخر فيتكرر الرقم عند الحفظ.
        $schedule->call(function () {
            if (function_exists('cleanupOldReservedCodes')) {
                cleanupOldReservedCodes(1440);
            }
        })->everyFiveMinutes()
          ->name('cleanup-old-reserved-codes')
          ->withoutOverlapping();

        // مزامنة جدول reserved_codes مع جدول data كل 5 دقائق
        $schedule->call(function () {
            if (function_exists('syncReservedCodesWithData')) {
                syncReservedCodesWithData();
            }
        })->everyFiveMinutes()
          ->name('sync-reserved-codes-with-data');

        // ═══════════════════════════════════════════════════════════════
        // 🧹 كنس منظومة الرفع
        //
        // لم يكن هناك أي مهمة مجدولة تلمس مسار الرفع إطلاقاً. النتيجة:
        //  • storage/app/chunks و temp_uploads ينموان بلا حد من الرفعات
        //    المهجورة (رُصد ١٧٨ ملفاً مسرّباً).
        //  • سجلات عالقة في 'uploading' لا يُعيد أحد تشغيلها.
        // ═══════════════════════════════════════════════════════════════
        $schedule->call(function () {
            $this->sweepAbandonedChunks();
        })->hourly()
          ->name('sweep-abandoned-chunks')
          ->withoutOverlapping();

        $schedule->call(function () {
            $this->redriveStuckDriveUploads();
        })->everyThirtyMinutes()
          ->name('redrive-stuck-drive-uploads')
          ->withoutOverlapping();

        // مهمة اختبارية للتأكد من عمل الجدولة
        $schedule->call(function () {
            file_put_contents(storage_path('logs/scheduler-test.log'), now() . "\n", FILE_APPEND);
        })->everyMinute();

        // تنظيف ملفات استيراد Excel المؤقتة (sms_imports/*.json) الأقدم من يوم
        $schedule->call(function () {
            $dir = storage_path('app/sms_imports');
            if (!is_dir($dir)) {
                return;
            }
            $cutoff = now()->subDay()->getTimestamp();
            foreach ((array) glob($dir . '/*.json') as $file) {
                if (@filemtime($file) !== false && filemtime($file) < $cutoff) {
                    @unlink($file);
                }
            }
        })->dailyAt('03:30')
          ->name('cleanup-sms-imports')
          ->withoutOverlapping();

        // النسخ الاحتياطي اليومي (مطفأ افتراضياً — فعّله بـ BACKUP_SCHEDULE_ENABLED=true)
        // يستخدم نفس backup:run مع قفل يمنع التشغيل المتزامن
        if (config('backup.schedule_enabled')) {
            $schedule->command('backup:run')
                ->dailyAt(config('backup.schedule_time', '02:00'))
                ->withoutOverlapping(180)
                ->name('backup-run');
        }
    }

    /**
     * حذف مجلدات الأجزاء وعلامات الاكتمال والملفات المؤقتة المهجورة.
     * المهلة كريمة عمداً: جهاز على شبكة ضعيفة قد يحتاج ساعات لإكمال فيديو،
     * والحذف المبكر يعني إجباره على البدء من الصفر.
     */
    private function sweepAbandonedChunks(): void
    {
        $cutoff = now()->subHours(48)->getTimestamp();
        $removed = 0;

        foreach ([storage_path('app/chunks')] as $root) {
            if (!is_dir($root)) {
                continue;
            }
            foreach ((array) glob($root . '/*', GLOB_ONLYDIR) as $dir) {
                if (basename($dir) === '_done') {
                    continue;
                }
                if (@filemtime($dir) !== false && filemtime($dir) < $cutoff) {
                    foreach ((array) glob($dir . '/*') as $f) {
                        @unlink($f);
                    }
                    @rmdir($dir);
                    $removed++;
                }
            }

            // علامات الاكتمال تُحفظ أطول: هي ما يمنع إعادة رفع ملف اكتمل فعلاً.
            $markerCutoff = now()->subDays(14)->getTimestamp();
            foreach ((array) glob($root . '/_done/*.json') as $marker) {
                if (@filemtime($marker) !== false && filemtime($marker) < $markerCutoff) {
                    @unlink($marker);
                    $removed++;
                }
            }
        }

        // ملفات مُجمَّعة لم تلتقطها أي مهمة rclone.
        $tempDir = storage_path('app/temp_uploads');
        if (is_dir($tempDir)) {
            foreach ((array) glob($tempDir . '/*') as $file) {
                if (!is_file($file) || @filemtime($file) === false || filemtime($file) >= $cutoff) {
                    continue;
                }
                $stillReferenced = \App\Models\GoogleDriveUpload::where('local_file_path', $file)
                    ->whereIn('upload_status', ['pending', 'uploading'])
                    ->exists();
                if (!$stillReferenced) {
                    @unlink($file);
                    $removed++;
                }
            }

            // مجلدات الرفع المجزأ للبوابة (temp_uploads/{fileId}) الأقدم من 24 ساعة
            $dirCutoff = now()->subHours(24)->getTimestamp();
            foreach ((array) glob($tempDir . '/*', GLOB_ONLYDIR) as $dir) {
                if (@filemtime($dir) === false || filemtime($dir) >= $dirCutoff) {
                    continue;
                }
                foreach ((array) glob($dir . '/*') as $stale) {
                    if (is_file($stale)) {
                        @unlink($stale);
                    }
                }
                @rmdir($dir);
                $removed++;
            }
        }

        $removed += $this->sweepPortalTempUploads();

        if ($removed > 0) {
            \Illuminate\Support\Facades\Log::info("🧹 كنس الرفع: أُزيل {$removed} عنصر مهجور");
        }
    }

    private function sweepPortalTempUploads(?string $rootPath = null): int
    {
        $root = $rootPath ?: storage_path('app/public/temp_uploads');
        if (!is_dir($root)) {
            return 0;
        }

        $cutoff = now()->subHours(48)->getTimestamp();
        $removed = 0;

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $name = $item->getFilename();
            if ($name === '' || str_starts_with($name, '.') || $item->isLink()) {
                continue;
            }

            if ($item->isDir()) {
                $remaining = @scandir($item->getPathname());
                if (is_array($remaining) && count($remaining) <= 2 && @rmdir($item->getPathname())) {
                    $removed++;
                }

                continue;
            }

            if ($item->isFile() && $item->getMTime() < $cutoff && @unlink($item->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * إعادة تشغيل السجلات العالقة في 'uploading' على الخادم.
     *
     * إن مات عامل الطابور أو أُعيد تشغيل الخادم أثناء رفع rclone، يبقى السجل
     * 'uploading' بلا مهمة في الطابور — والجهاز ينتظر خبراً لن يأتي أبداً.
     */
    private function redriveStuckDriveUploads(): void
    {
        // pending أيضاً: فشل توزيع المهمة بعد حفظ صفحة التحديث يترك الصف بلا
        // مهمة أصلاً، فلا يلتقطه شرط uploading وحده ويضيع مرفق درايڤ بصمت.
        // التضييق بالمرفق الحقيقي: صفّات البوابة تحمل server_attachment_id، أما
        // صفّات الموبايل القديمة فتبقى بلا مرفق (131 على الإنتاج من 2026-01 إلى
        // 2026-07)، وإعادة قيادتها ترفع وسائط عمرها أشهر إلى درايڤ الأسر بلا صاحب.
        // المقارنة بـ>0 تستبعد NULL أصلاً، فشرط uploading يبقى بعمومه السابق.
        $stuck = \App\Models\GoogleDriveUpload::where(function ($query) {
                $query->where('upload_status', 'uploading')
                    ->orWhere(function ($pending) {
                        $pending->where('upload_status', 'pending')
                            ->where('server_attachment_id', '>', 0);
                    });
            })
            ->where('updated_at', '<', now()->subHours(2))
            ->where('retry_count', '<', 5)
            ->limit(25)
            ->get();

        foreach ($stuck as $record) {
            if (!$record->local_file_path || !file_exists($record->local_file_path)) {
                // الملف المصدر اختفى: أعلِن الفشل ليعرف الجهاز أنه يجب أن يُعيد الرفع.
                $record->update([
                    'upload_status' => 'failed',
                    'error_message' => 'الملف المؤقت على الخادم لم يعد موجوداً',
                ]);
                \Illuminate\Support\Facades\DB::table('offline_upload_statuses')->insert([
                    'user_id' => $record->uploaded_by,
                    'file_name' => $record->file_name,
                    'status' => 'failed',
                    'error_message' => 'الملف المؤقت على الخادم لم يعد موجوداً',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                continue;
            }

            // صف pending لم تبدأ مهمته: نستحوذ عليه ذرّياً قبل التوزيع حتى لا
            // تتكرر المهمة لو تقاطعت دورتا كنس، ويتحدث updated_at فلا تلتقطه
            // الدورة التالية وهو ما زال في انتظار عامل الطابور.
            if ($record->upload_status === 'pending') {
                $claimed = \App\Models\GoogleDriveUpload::where('id', $record->id)
                    ->where('upload_status', 'pending')
                    ->update(['upload_status' => 'uploading', 'updated_at' => now()]);

                if (!$claimed) {
                    continue;
                }
            }

            $record->increment('retry_count');

            [$associationName, $orphanName, $orphanFolder] = $this->driveUploadContext($record);

            \App\Jobs\ProcessRcloneUploadJob::dispatch(
                (int) $record->server_attachment_id,
                (int) $record->id,
                $record->local_file_path,
                $associationName,
                $orphanName,
                pathinfo($record->file_name, PATHINFO_FILENAME),
                pathinfo($record->file_name, PATHINFO_EXTENSION),
                false,
                null,
                $orphanFolder
            );

            \Illuminate\Support\Facades\Log::warning(
                "♻️ أُعيد تشغيل رفع عالق إلى Drive: سجل #{$record->id}"
            );
        }
    }

    /**
     * اسم الجهة واسم المكفول وقطاع مجلده لسجل رفع عالق.
     *
     * كان الكنس يرسل 'General' و'Unknown_{entity_id}'، فينشئ على درايڤ مجلدات
     * لا تنتمي لأي أسرة (وأرقامها توحي بتكرار الأسماء) ثم يكرر نفس الملف تحت
     * اسم مختلف لو أعيدت المهمة لاحقاً بمسار صحيح. الآن يقرأ من الدالة الوحيدة
     * DriveOrphanName، فيعطي القطاع نفسه الذي يعطيه مسار الرفع الحيّ.
     *
     * entity_type = 'sponsorship' يحمل رقم الكفالة، وبقية الأدوار تحمل هوية
     * الشخص؛ ونسخة الموبايل لا تملك أيهما موثوقاً، لذلك تُقرأ الهوية من صف
     * المرفق نفسه. كل هذا اختياري: الفشل يرجع للقيم القديمة ولا يوقف الكنس.
     *
     * @return array{0: string, 1: string, 2: string} [الجهة، اسم الملف، قطاع المجلد]
     */
    private function driveUploadContext($record): array
    {
        $unknown = 'Unknown_' . $record->entity_id;
        $associationName = $unknown;
        $orphanName = $unknown;
        $orphanFolder = $unknown;

        try {
            $attachment = $record->server_attachment_id
                ? \App\Models\Attachment::find($record->server_attachment_id)
                : null;
            $identity = trim((string) ($attachment?->person_identity_number ?? ''));

            // sponsors.sponsor_name داخل نفس الاستعلام: orgName() تقرأ خاصية
            // join، واستعلام إضافي لكل سجل في دورة نصف ساعة ليس ضرورياً.
            $sponsorship = null;

            if ($record->entity_type === 'sponsorship' && ctype_digit((string) $record->entity_id)) {
                $sponsorship = \Illuminate\Support\Facades\DB::table('sponsorships')
                    ->leftJoin('sponsors', 'sponsorships.sponsor_id', '=', 'sponsors.id')
                    ->select('sponsorships.*', 'sponsors.sponsor_name')
                    ->where('sponsorships.id', (int) $record->entity_id)
                    ->first();
            }

            if (!$sponsorship && $identity !== '') {
                $sponsorship = \Illuminate\Support\Facades\DB::table('sponsorships')
                    ->leftJoin('sponsors', 'sponsorships.sponsor_id', '=', 'sponsors.id')
                    ->select('sponsorships.*', 'sponsors.sponsor_name')
                    ->where('identity_number', $identity)
                    ->orWhere('guardian_identity_number', $identity)
                    ->first();
            }

            if ($sponsorship) {
                $associationName = \App\Support\DriveOrphanName::orgName($sponsorship);
                $orphanFolder = \App\Support\DriveOrphanName::folderName($sponsorship);
                $orphanName = \App\Support\DriveOrphanName::resolve($sponsorship) ?: $orphanFolder;
            } else {
                // لا كفالة: يبقى صاحب الوثيقة من الهوية إن عُرف، وإلا أثر الرقم.
                $orphanName = trim((string) \App\Support\DriveOwnerName::resolve($identity)) ?: $unknown;
            }
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('DRIVE_REDRIVE_CONTEXT_FALLBACK: ' . $exception->getMessage(), [
                'google_drive_upload_id' => $record->id,
            ]);
        }

        return [$associationName, $orphanName, $orphanFolder];
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

