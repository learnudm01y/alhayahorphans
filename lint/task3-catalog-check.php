<?php
// فحص مؤقت: عدد صفوف الكتالوج + أي نمط ترفضه PCRE + أول صنف يطابق كل عيّنة.
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$entries = ErrorCatalog::entries();
echo 'rows = ', count($entries), "\n";
echo 'severities = ', implode(',', ErrorCatalog::SEVERITIES), "\n";

foreach ($entries as $i => $entry) {
    $ok = @preg_match($entry['pattern'], 'probe');
    if ($ok === false) {
        echo 'BAD PATTERN #', $i + 1, ': ', $entry['pattern'], ' -> ', error_get_last()['message'] ?? '?', "\n";
    }
}

$samples = [
    ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'portal', 'يمنع المستخدم', 'refusal'],
    ['💥 عطل أثناء التسجيل العام {"reference":"R-11AABB"}', 'portal', 'حرج', 'crash'],
    ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال', 'attachment_skipped'],
    ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج', 'attachments_lost'],
    ['MISSING_REQUIRED_ATTACHMENTS', 'portal', 'يمنع المستخدم', 'missing_docs'],
    ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج', 'cropper_cancel'],
    ['client:cropper-callback-error', 'browser', 'يمنع المستخدم', 'cropper_failed'],
    ['client:image-processing-timeout', 'browser', 'يمنع المستخدم', 'image_timeout'],
    ['client:upload-chunk', 'browser', 'يمنع المستخدم', 'upload_chunk'],
    ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج', 'update_chunk'],
    ['NO APPROVED BANK ACCOUNT FOUND', 'portal', 'تنبيه أعمال', 'no_bank'],
    ['AUTO_LOGIN_FAILED', 'portal', 'يمنع المستخدم', 'auto_login'],
    ['RCLONE_UPLOAD_FAILED', 'workers', 'حرج', 'drive_upload'],
    ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج', 'deprecated'],
    ['توقيع لم نره قط 42', 'portal', 'حرج', 'fallback'],
];

foreach ($samples as [$message, $family, $want, $needle]) {
    $described = ErrorCatalog::describe($message, 'WARNING', $family);
    $hit = 'FALLBACK';
    foreach ($entries as $i => $entry) {
        if (@preg_match($entry['pattern'], $message) === 1) {
            $hit = 'row '.($i + 1);
            break;
        }
    }
    printf(
        "%-18s known=%d row=%-9s got=%-14s want=%-14s %s\n",
        $needle,
        (int) $described['known'],
        $hit,
        $described['severity'],
        $want,
        ($described['severity'] === $want) ? 'OK' : 'MISMATCH'
    );
}
