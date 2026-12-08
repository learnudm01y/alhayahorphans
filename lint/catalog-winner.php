<?php
// Which catalog row wins the deprecated sample, and in what order?
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$msg = 'PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()';
foreach (ErrorCatalog::entries() as $i => $row) {
    $err = null;
    set_error_handler(static function ($no, $m) use (&$err) {
        $err = $m;
        return true;
    });
    $hit = @preg_match($row['pattern'], $msg);
    restore_error_handler();
    if ($hit === 1) {
        printf("FIRST MATCH #%d sev=%s pattern=%s title=%s\n", $i,
            json_encode($row['severity'], JSON_UNESCAPED_UNICODE),
            json_encode($row['pattern'], JSON_UNESCAPED_UNICODE),
            json_encode($row['title'], JSON_UNESCAPED_UNICODE));
        break;
    }
    if ($hit === false) {
        printf("COMPILE-FAIL #%d pattern=%s err=%s\n", $i,
            json_encode($row['pattern'], JSON_UNESCAPED_UNICODE), json_encode($err));
    }
}

// Full provider sweep, in file order, with the winning row index for each sample.
$samples = [
    ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'portal', 'يمنع المستخدم'],
    ['💥 عطل أثناء التسجيل العام {"reference":"R-11AABB"}', 'portal', 'حرج'],
    ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال'],
    ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج'],
    ['MISSING_REQUIRED_ATTACHMENTS', 'portal', 'يمنع المستخدم'],
    ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج'],
    ['client:cropper-callback-error', 'browser', 'يمنع المستخدم'],
    ['client:image-processing-timeout', 'browser', 'يمنع المستخدم'],
    ['client:upload-chunk', 'browser', 'يمنع المستخدم'],
    ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج'],
    ['NO APPROVED BANK ACCOUNT FOUND', 'portal', 'تنبيه أعمال'],
    ['AUTO_LOGIN_FAILED', 'portal', 'يمنع المستخدم'],
    ['RCLONE_UPLOAD_FAILED', 'workers', 'حرج'],
    ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج'],
];
$entries = ErrorCatalog::entries();
foreach ($samples as $s) {
    $d = ErrorCatalog::describe($s[0], 'WARNING', $s[1]);
    $win = '-';
    foreach ($entries as $i => $row) {
        if (@preg_match($row['pattern'], $s[0]) === 1) {
            $win = '#'.$i.' '.$row['pattern'];
            break;
        }
    }
    printf("%s want=%-14s got=%-14s win=%s\n", json_encode(mb_substr($s[0], 0, 34), JSON_UNESCAPED_UNICODE),
        $s[2], $d['severity'] ?? '-', json_encode(mb_substr($win, 0, 52), JSON_UNESCAPED_UNICODE));
}
