<?php
// Task-3 review round 1: independent audit of ErrorCatalog (compile, vocab, dead rows, sweep).
// Read-only: never writes to the deliverable.

require __DIR__ . '/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

function matchProbe(string $pattern, string $subject): array
{
    $warning = null;
    set_error_handler(static function (int $no, string $msg) use (&$warning): bool {
        $warning = $msg;
        return true;
    });
    $r = @preg_match($pattern, $subject);
    restore_error_handler();
    return ['result' => $r, 'warning' => $warning];
}

$rows = ErrorCatalog::entries();
printf("rows: %d\n", count($rows));
printf("SEVERITIES: %s\n", implode('|', ErrorCatalog::SEVERITIES));

// ---- 1) structural vocabulary + compile audit
$badCompile = 0;
$badFamily = 0;
$badSeverity = 0;
$titles = [];
foreach ($rows as $i => $row) {
    $n = $i + 1;
    $m = matchProbe($row['pattern'], 'probe');
    if ($m['result'] === false || $m['warning'] !== null) {
        $badCompile++;
        printf("COMPILE-BAD row %d: %s warn=%s\n", $n, $row['pattern'], var_export($m['warning'], true));
    }
    $e = matchProbe($row['pattern'], '');
    $rnd = matchProbe($row['pattern'], 'توقيع لم نره قط 42');
    $rawErr = matchProbe($row['pattern'], '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف');
    if (!in_array($row['family'], ['portal', 'browser', 'workers', 'server'], true)) {
        $badFamily++;
        printf("FAMILY-VOCAB row %d: %s\n", $n, $row['family']);
    }
    if (!in_array($row['severity'], ErrorCatalog::SEVERITIES, true)) {
        $badSeverity++;
        printf("SEVERITY-VOCAB row %d: %s\n", $n, $row['severity']);
    }
    if (isset($titles[$row['title']])) {
        printf("DUP-TITLE row %d and %d: %s\n", $titles[$row['title']], $n, $row['title']);
    }
    $titles[$row['title']] = $n;
    printf("row %2d | compile=%s empty=%s random=%s rawERRORline=%s | fam=%-7s sev=%-13s | %s\n",
        $n,
        var_export($m['result'], true),
        var_export($e['result'], true),
        var_export($rnd['result'], true),
        var_export($rawErr['result'], true),
        $row['family'],
        $row['severity'],
        $row['title']);
}
printf("SUMMARY compile-bad=%d family-bad=%d severity-bad=%d distinct-titles=%d\n", $badCompile, $badFamily, $badSeverity, count($titles));

// ---- 2) sweep: one realistic raw line per row (10 uncovered + alternatives + ordering pairs)
$cases = [
    [1, '[2026-12-07 03:10:09] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-BBBBBB","status":422}'],
    [2, '[2026-12-07 03:10:01] production.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-AAAAAA","exception":"Illuminate\\View\\ViewException"}'],
    [3, '[2026-12-07 03:11:00] production.WARNING: ⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings {"file":"id.jpg","reason":"duplicate_in_db"}'],
    [4, '[2026-12-07 03:12:00] production.WARNING: ⚠️ مرفقات لم تُحفظ في الطلب {"reference":"R-CCCC"}'],
    [5, '[2026-12-07 03:13:00] production.WARNING: MISSING_REQUIRED_ATTACHMENTS {"missing":["birth_certificate"]}'],
    [6, '[2026-12-07 03:14:01] production.ERROR: تعذر تجهيز مجلد الرفع {"path":"storage/app/public/temp_uploads"}'],
    [7, '[2026-12-07 03:15:01] production.WARNING: أجزاء ناقصة، أعد المحاولة {"chunk":"3/10","upload_uid":"u-77"}'],
    [8, '[2026-12-07 03:16:01] production.ERROR: تعذر إكمال الرفع المجزأ {"exception":"mkdir(): File exists"}'],
    [9, '[2026-12-07 03:16:30] production.ERROR: UPDATE_ATTACHMENT_CHUNK_FAILED {"sponsorship_id":812}'],
    [9, '[2026-12-07 03:16:31] production.ERROR: ⚠️ تعذر إكمال رفع الملف — انقطع الاتصال {"file":"hviya.pdf"}'],
    [10, '[2026-12-07 03:17:01] production.ERROR: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED {"user_id":9,"sponsorship_id":812}'],
    [11, '[2026-12-07 03:17:30] production.WARNING: NO APPROVED BANK ACCOUNT FOUND {"sponsorship_id":812}'],
    [12, '[2026-12-07 03:17:45] production.WARNING: AUTO_LOGIN_FAILED {"token":"abc","ip":"162.158.80.178"}'],
    [13, '[2026-12-07 03:18:01] production.WARNING: SPONSORSHIP_NOT_FOUND {"id_number":"4567890123"}'],
    [14, '[2026-12-07 03:18:10] production.WARNING: client:cropper-callback-error {"message":"__cancel__","file_name":"id.jpg"}'],
    [15, '[2026-12-07 03:18:20] production.WARNING: client:cropper-callback-error {"message":"Cannot create bitmap from file"}'],
    [16, '[2026-12-07 03:18:30] production.WARNING: client:image-processing-timeout {"file_name":"huge.heic"}'],
    [16, '[2026-12-07 03:18:31] production.WARNING: client:image-processing-error {"message":"Invalid image data"}'],
    [17, '[2026-12-07 03:18:40] production.WARNING: client:upload-chunk {"message":"network","chunk":"4/9"}'],
    [18, '[2026-12-07 03:19:01] production.WARNING: client:window_error {"message":"Cannot read properties of undefined"}'],
    [18, '[2026-12-07 03:19:02] production.WARNING: client:promise_rejection {"message":"fetch failed"}'],
    [19, '[2026-12-07 03:19:10] production.ERROR: RCLONE_UPLOAD_FAILED {"file":"id.jpg","rc":1}'],
    [19, '[2026-12-07 03:19:11] production.ERROR: RCLONE_EXECUTION_ERROR {"stderr":"token expired"}'],
    [20, '[2026-12-07 03:20:01] production.ERROR: RCLONE_TIMEOUT {"file":"id.jpg","secs":300}'],
    [21, '[2026-12-07 03:21:01] production.ERROR: QUEUE JOB FAILED {"job":"App\\Jobs\\Sync2Drive","attempts":3}'],
    [22, '[2026-12-07 03:22:01] production.WARNING: TEMP_UPLOAD_SWEEP_FAILED {"exception":"UnexpectedValueException"}'],
    [23, '[07-Dec-2026 03:22:40] PHP Deprecated:  Yajra\\DataTables\\Html\\HtmlBuilder::image(): Implicitly marking parameter as nullable is deprecated in /var/www/html/alhayahorphans/vendor/yajra/laravel-datatables-html/src/HtmlBuilder.php on line 412'],
    [24, '[07-Dec-2026 03:23:01 Europe/Amsterdam] PHP Warning:  fopen(/var/www/html/alhayahorphans/storage/logs/x.log): Failed to open stream: Permission denied in /var/www/html/alhayahorphans/public/index.php on line 21'],
    [24, 'PHP Fatal error:  Uncaught Error: Call to a member function get() on null in /var/www/html/alhayahorphans/bootstrap/cache/services.php:42'],
    // real emitter variants / collision probes
    [10, '[2026-12-07 03:24:01] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}'],
    // browser line carrying a portal Arabic literal (family override probe)
    [6, '[2026-12-07 03:25:01] production.WARNING: client:upload-chunk {"message":"تعذر تجهيز مجلد الرفع","chunk":"1/9"}'],
    [9, '[2026-12-07 03:25:02] production.WARNING: client:upload-chunk {"message":"تعذر إكمال رفع الملف — انقطع الاتصال"}'],
    // ordering pairs required by the brief
    [15, 'client:cropper-callback-error'],
    [3, '⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings'],
    [4, '⚠️ مرفقات لم تُحفظ في الطلب'],
    // uncatalogued fallback control
    [-1, 'توقيع لم نره قط 42'],
    [-1, '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف'],
];

$providerRows = [1, 2, 3, 4, 5, 14, 15, 16, 17, 9, 11, 12, 19, 23];
foreach ($cases as [$want, $line]) {
    $d = ErrorCatalog::describe($line, str_contains($line, '.ERROR:') || str_contains($line, 'Fatal') ? 'ERROR' : 'WARNING', 'portal');
    $winner = -1;
    foreach ($rows as $i => $row) {
        if (matchProbe($row['pattern'], $line)['result'] === 1) {
            $winner = $i + 1;
            break;
        }
    }
    printf("%s want=%-3s winner=%-3s known=%-5s fam=%-7s sev=%-13s title=%s\n  line: %s\n",
        ($winner === $want || ($want === -1 && $winner === -1)) ? 'OK  ' : 'MISS',
        $want, $winner,
        var_export($d['known'], true), $d['family'], $d['severity'],
        $d['title'], mb_substr($line, 0, 110));
}

// ---- 3) mixed `u` modifier behaviour on a subject with one stray non-UTF-8 byte
$dirty = "تعذر تجهيز \xC3 مجلد الرفع";
printf("\nstray-byte subject: row6(u)=%s row5(no-u latin)=%s row1(u)=%s\n",
    var_export(matchProbe($rows[5]['pattern'], $dirty)['result'], true),
    var_export(matchProbe($rows[4]['pattern'], 'MISSING_REQUIRED_ATTACHMENTS '.$dirty)['result'], true),
    var_export(matchProbe($rows[0]['pattern'], 'رفض التسجيل العام '.$dirty)['result'], true));
printf("row9(u) with latin token + bad byte: %s\n",
    var_export(matchProbe($rows[8]['pattern'], "UPDATE_ATTACHMENT_CHUNK_FAILED \xC3\x28")['result'], true));
