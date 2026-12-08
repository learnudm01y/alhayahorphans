<?php
// تجربة محسوبة على نسخة منسوخة، لا على الملف المسلَّم: ما الذي يُصلح العيبين؟
$src = (string) file_get_contents(__DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php');

$fix9 = '#تعذر إكمال رفع الملف#u|UPDATE_ATTACHMENT_CHUNK_FAILED';
$fix19 = '#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#';
$var9 = '#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u';
$var19 = '#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#';
if (substr_count($src, $fix9) !== 1 || substr_count($src, $fix19) !== 1) {
    fwrite(STDERR, "لم يُعثر على النمطين حرفيًا\n");
    exit(1);
}

foreach ([
    'P0_as_briefed' => [$fix9, $fix19],
    'P1_row9_only' => [$var9, $fix19],
    'P2_row19_only' => [$fix9, $var19],
    'P3_both' => [$var9, $var19],
] as $label => [$p9, $p19]) {
    $code = strtr($src, [
        'namespace App\Support\PortalDiagnostics;' => 'namespace Probe\\'.$label.';',
        'final class ErrorCatalog' => 'final class Catalog',
        $fix9 => $p9,
        $fix19 => $p19,
    ]);
    $dir = sys_get_temp_dir().'/t3-'.$label;
    @mkdir($dir, 0777, true);
    file_put_contents($dir.'/Catalog.php', $code);
    require $dir.'/Catalog.php';
    $cls = 'Probe\\'.$label.'\\Catalog';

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
    ];
    $bad = 0;
    $warn = 0;
    foreach ($samples as [$m, $f, $want, $needle]) {
        $d = @$cls::describe($m, 'WARNING', $f);
        if (! $d['known'] || $d['severity'] !== $want) {
            $bad++;
            echo '   ', $label, ' MISS ', $needle, ' got=', $d['severity'], ' want=', $want, "\n";
        }
        if (@error_get_last()['message'] ?? '' !== '') {
            $warn = 1;
        }
    }
    $fb = @$cls::describe('توقيع لم نره قط 42', 'ERROR', 'portal');
    $fbOk = (! $fb['known'] && $fb['severity'] === 'حرج' && $fb['family'] === 'portal');
    if (! $fbOk) {
        $bad++;
        echo '   ', $label, ' FALLBACK known=', var_export($fb['known'], true), " sev=", $fb['severity'], "\n";
    }
    echo str_pad($label, 16), "provider+fallback failures = ", $bad, " / 15\n";
}
