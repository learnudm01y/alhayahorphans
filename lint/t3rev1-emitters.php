<?php
// Task-3 review round 1: real-emitter probes (does each catalog literal exist in emitted logs?).

require __DIR__ . '/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$cases = [
    ['SPONSORSHIP NOT FOUND  (actual emitter, ShowGeneralRegisrationController:743)', '[2026-12-07 04:00:01] production.ERROR: SPONSORSHIP NOT FOUND {"identity":"4567890123"}', 'ERROR', 'portal'],
    ['SPONSORSHIP_NOT_FOUND  (catalog literal, row 13)', '[2026-12-07 04:00:02] production.ERROR: SPONSORSHIP_NOT_FOUND {"identity":"4567890123"}', 'ERROR', 'portal'],
    ['BulkExport: failed  (real job emitter, Log::error)', '[2026-12-07 04:00:03] production.ERROR: BulkExport: failed {"person_id":9}', 'ERROR', 'workers'],
    ['GenerateOrphanReportPdf: Sponsorship not found (real job emitter)', '[2026-12-07 04:00:04] production.ERROR: GenerateOrphanReportPdf: Sponsorship not found {"id":3}', 'ERROR', 'workers'],
    ['failed_jobs first exception line (Task 6 feeds this to describe)', 'Illuminate\\Database\\QueryException: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry', 'CRITICAL', 'workers'],
    ['RCLONE_TIMEOUT logged from a portal request (laravel.log, portal tab)', '[2026-12-07 04:00:05] production.ERROR: RCLONE_TIMEOUT {"file":"id.jpg"}', 'ERROR', 'portal'],
    ['client:upload-chunk carrying the server response text (browser tab)', '[2026-12-07 04:00:06] production.WARNING: client:upload-chunk {"message":"تعذر تجهيز مجلد الرفع"}', 'WARNING', 'browser'],
    ['UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE (real emitter, benign branch)', '[2026-12-07 04:00:07] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}', 'WARNING', 'portal'],
    ['TEMP_UPLOAD_SWEEP_FAILED logged by AttachmentIngest during a portal request', '[2026-12-07 04:00:08] production.WARNING: TEMP_UPLOAD_SWEEP_FAILED {"exception":"UnexpectedValueException"}', 'WARNING', 'portal'],
    ['Queue failure as Laravel actually reports it (no "QUEUE JOB FAILED" text)', '[2026-12-07 04:00:09] production.ERROR: Uncaught Throwable: App\\Jobs\\Sync2Drive {"exception":"RuntimeException"}', 'ERROR', 'workers'],
];

foreach ($cases as [$label, $line, $level, $family]) {
    $d = ErrorCatalog::describe($line, $level, $family);
    printf("%-84s input-fam=%-7s => known=%-5s row-fam=%-7s sev=%-13s title=%s\n",
        $label, $family, var_export($d['known'], true), $d['family'], $d['severity'], mb_substr($d['title'], 0, 46));
}
