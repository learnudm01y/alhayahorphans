<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * حارس استقبال المرفقات المشترك بين صفحة التسجيل وصفحة تحديث البيانات:
 * كشف نوع المحتوى الحقيقي، ومسار الرفع المؤقت المسموح، وامتدادات الفيديو المسموحة.
 */
trait AttachmentIngest
{
    /**
     * مسارات الرفع المؤقت المسموحة: رفع البوابة المجزأ ورفع واتساب.
     * ملف واحد فقط تحت مجلد معروف، بلا شرطات مائلة داخل الاسم.
     */
    private const TEMP_ATTACHMENT_PATH_PATTERN = '#^temp_uploads/(?:(?:\d{6}|TEMP-[A-Z0-9]{6})|whatsapp/\d{6,20})/[^/\\\\]+$#';

    /** أنواع المحتوى المسموحة للمرفقات، مشتقة من فحص finfo الحقيقي فقط. */
    private const ATTACHMENT_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/bmp' => 'bmp',
        'image/x-bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/avif' => 'avif',
        'image/heic' => 'heic',
        'image/heif' => 'heic',
        'image/tiff' => 'tif',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'application/pdf' => 'pdf',
    ];

    /**
     * نوع المحتوى الحقيقي للملف عبر finfo (وليس امتداد الاسم).
     */
    private function detectUploadMime(string $absolutePath): ?string
    {
        try {
            if (!is_file($absolutePath)) {
                return null;
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($absolutePath);
            if (!is_string($mime) || $mime === '') {
                return null;
            }

            return strtolower(trim(explode(';', $mime)[0]));
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * يعيد الامتداد المسموح المقابل للنوع الحقيقي، أو null إذا كان النوع مرفوضاً.
     *
     * @param array<string, string> $additionalMimes أنواع مسموحة إضافية خارج قائمة الصور وPDF
     */
    private function resolveAttachmentExtension(?string $mime, string $absolutePath, array $additionalMimes = []): ?string
    {
        if ($mime !== null && isset(self::ATTACHMENT_MIME_EXTENSIONS[$mime])) {
            return self::ATTACHMENT_MIME_EXTENSIONS[$mime];
        }
        if ($mime !== null && isset($additionalMimes[$mime])) {
            return $additionalMimes[$mime];
        }

        // بعض إصدارات libmagic تُرجع application/octet-stream لصور HEIC — نتحقق من ترويسة ftyp
        if (($mime === null || $mime === 'application/octet-stream') && $this->looksLikeHeic($absolutePath)) {
            return 'heic';
        }

        return null;
    }

    /** امتداد النوع الحقيقي بخطوة واحدة (finfo ثم قائمة السماح ثم نفش ترويسة HEIC). */
    private function detectAttachmentExtension(string $absolutePath, array $additionalMimes = []): ?string
    {
        return $this->resolveAttachmentExtension($this->detectUploadMime($absolutePath), $absolutePath, $additionalMimes);
    }

    private function looksLikeHeic(string $absolutePath): bool
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return false;
        }
        $header = fread($handle, 12);
        fclose($handle);

        if (!is_string($header) || strlen($header) < 12 || substr($header, 4, 4) !== 'ftyp') {
            return false;
        }

        return in_array(substr($header, 8, 4), ['heic', 'heix', 'hevc', 'hevx', 'mif1', 'msf1'], true);
    }

    /**
     * مسار الرفع المؤقت يجب أن يطابق temp_uploads/{ملف}/اسم وأن يبقى فعلياً داخل temp_uploads.
     */
    private function isAllowedTempPath(string $tempPath): bool
    {
        return $this->tempPathRejection($tempPath) === null;
    }

    /**
     * سبب رفض مسار الرفع المؤقت بصيغة بوابة التسجيل (null = مقبول).
     */
    private function tempPathRejection(string $tempPath): ?string
    {
        return $this->tempPathRejectionWith($tempPath, self::TEMP_ATTACHMENT_PATH_PATTERN);
    }

    /**
     * سبب رفض مسار الرفع المؤقت، مع صيغة قابلة للتبديل: صفحة التحديث تسمح بأرقام ملفات
     * بطول مختلف عن بوابة التسجيل، لكنها تشترك معها في فحص الاحتواء الفعلي.
     *  pattern_mismatch | temp_root_missing | file_not_found | not_a_file | outside_temp_root
     *
     * لا حاجة لفحص «..» نصياً: الصيغة تمنع الشرطات في اسم الملف، وأي مسار يخرج من المجلد
     * يُرفض بفحص realpath والاحتواء. (اسم مثل «scan..jpg» آمن ولا يُرفض.)
     */
    private function tempPathRejectionWith(string $tempPath, string $pattern): ?string
    {
        if (!preg_match($pattern, $tempPath)) {
            return 'pattern_mismatch';
        }

        $tempRoot = realpath(storage_path('app/public/temp_uploads'));
        if ($tempRoot === false) {
            return 'temp_root_missing';
        }

        // ذاكرة realpath تبقى بين الطلبات في php-fpm؛ نمسحها لئلا يُرفض ملف أُنشئ للتوّ
        $absolute = storage_path('app/public/' . $tempPath);
        clearstatcache(true, $absolute);
        $resolved = realpath($absolute);

        if ($resolved === false) {
            return 'file_not_found';
        }
        if (!is_file($resolved)) {
            return 'not_a_file';
        }
        if (strpos($resolved, $tempRoot . DIRECTORY_SEPARATOR) !== 0) {
            return 'outside_temp_root';
        }

        return null;
    }

    /**
     * حذف الملف المؤقت (بعد التحويل أو التخطي) ومجلده إن أصبح فارغاً.
     */
    private function deleteTempUploadIfEmpty(string $tempPath): void
    {
        try {
            $disk = Storage::disk('public');
            $disk->delete($tempPath);

            $dir = dirname($tempPath);
            if ($dir === 'temp_uploads' || $dir === '.') {
                return;
            }

            if ($disk->exists($dir) && empty($disk->allFiles($dir)) && empty($disk->directories($dir))) {
                $disk->deleteDirectory($dir);
            }
        } catch (\Throwable $exception) {
            // التنظيف ليس حرجاً — الكنس الدوري يتكفل بالبقايا
        }
    }

    /**
     * كنس مجلدات الرفع المؤقت الخاملة (مضت عليها مهلة بلا كتابة) بعد الحفظ.
     * مجلدات واتساب تُدار من رحلتها الخاصة فلا تُمسّ.
     *
     * @return int عدد المجلدات المحذوفة
     */
    private function sweepEmptyTempUploadDirs(int $idleSeconds = 3600): int
    {
        $removed = 0;

        try {
            $disk = Storage::disk('public');
            if (!$disk->exists('temp_uploads')) {
                return 0;
            }

            foreach ($disk->directories('temp_uploads') as $dir) {
                if (str_starts_with($dir, 'temp_uploads/whatsapp')) {
                    continue;
                }
                if (time() - (int) $disk->lastModified($dir) < max(0, $idleSeconds)) {
                    continue;
                }
                if (!empty($disk->allFiles($dir)) || !empty($disk->directories($dir))) {
                    continue;
                }
                $disk->deleteDirectory($dir);
                $removed++;
            }
        } catch (\Throwable $exception) {
            Log::warning('TEMP_UPLOAD_SWEEP_FAILED', ['exception' => $exception::class]);
        }

        return $removed;
    }

    /**
     * معرّف الرفعة الذي تولّده الواجهة: أحرف اسمية فقط بطول 6..40.
     * أي قيمة غير مطابقة تُهمل فيعود السلوك القديم بدل أن يُرفض الرفع.
     */
    private function sanitizeUploadUid($uploadUid): string
    {
        $uid = trim((string) $uploadUid);

        return preg_match('/^[A-Za-z0-9_-]{6,40}$/', $uid) ? $uid : '';
    }

    /**
     * اسم الملف المؤقت المشتق من اسم الواجهة: كل محرف خارج مجموعة ASCII الآمنة
     * يصبح «_»، ثم تندمج توالى الشرطات السفلية في واحدة. الاسم العربي يتحول كله
     * إلى شرطات، فالدّمج يبقيه قصيراً بدل «____________-____________».
     */
    private function sanitizeChunkFileName(string $fileName): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $fileName);

        return (string) preg_replace('/_{2,}/', '_', $safe);
    }

    /**
     * هل الاسم صالح للكتابة داخل مجلد الرفع؟ كان الشرط القديم يبدأ بحرف لاتيني،
     * فرفض كل ملف باسم عربي لأن أول محارفه يتحول إلى «_». الحماية من تجاوز
     * المسار باقية: لا شرطة مائلة (استُبدلت)، لا «..»، ولا بداية بنقطة.
     */
    private function isSafeChunkFileName(string $safeFileName): bool
    {
        return $safeFileName !== ''
            && !str_starts_with($safeFileName, '.')
            && strpos($safeFileName, '..') === false
            && preg_match('/^[A-Za-z0-9._-]+$/', $safeFileName) === 1;
    }

    /**
     * اسم ملف مؤقت فريد لكل رفعة. بلا ذلك يكتب ملفان بنفس الاسم — وهو الغالب في
     * صور الهاتف مثل IMG_1234.JPG — على نفس المسار المؤقت، فتتطابق المسارات
     * ويرفض الحفظ أحدهما («نفس الملف مستخدم في أكثر من خانة») أو تُفقد نسخة.
     * المعرّف ثابت طوال أجزاء الرفعة الواحدة، فتبقى إعادة المحاولة بلا ملفات بقايا.
     */
    private function buildUniqueTempFileName(string $safeFileName, $uploadUid): string
    {
        $uploadUid = $this->sanitizeUploadUid($uploadUid);
        $extension = pathinfo($safeFileName, PATHINFO_EXTENSION);
        $base = $extension !== '' ? substr($safeFileName, 0, -strlen($extension) - 1) : $safeFileName;
        $base = substr($base, 0, 120);
        // الأسماء التي تبدأ بشرطة سفلى ترفضها بوابة فحص المسار عند الحفظ.
        $base = ltrim($base, '._-');
        if ($base === '') {
            $base = 'upload';
        }
        $suffix = $extension !== '' ? '.' . $extension : '';

        return $base . ($uploadUid !== '' ? '.' . $uploadUid : '') . $suffix;
    }
}
