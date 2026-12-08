<?php
// Task 3 fix round 2 — rulings on review-1 findings N1, N2, N6, N7, N8.
$path = 'app/Support/PortalDiagnostics/ErrorCatalog.php';
$s = file_get_contents($path);
$before = md5_file($path);

$ops = [
    // N6: row 10 must not swallow the benign branch that the emitter logs separately
    // (ShowGeneralRegisrationController.php:2240) and that continues successfully.
    ["'#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED#'", "'#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED(?!_)#u'"],

    // N1: the real emitter writes spaces, not underscores
    // (ShowGeneralRegisrationController.php:743 → Log::error('SPONSORSHIP NOT FOUND', …)).
    ["'#SPONSORSHIP_NOT_FOUND#'", "'#SPONSORSHIP[ _]NOT[ _]FOUND#u'"],

    // N2: no emitter anywhere writes 'QUEUE JOB FAILED'; the framework's real failure text is
    // MaxAttemptsExceededException / "has been attempted too many times".
    ["self::row('#QUEUE JOB FAILED#', 'workers', 'حرج',\n                'وظيفة صفّ فشلت',\n                'ملف مفقود، صلاحيات، أو استثناء في المُنفِّذ.',",
        "self::row('#MaxAttemptsExceededException|has been attempted too many times#u', 'workers', 'حرج',\n                'وظيفة صفّ تجاوزت حدّ المحاولات أو الزمن',\n                'استثناء في المُنفِّذ، أو تجاوز حدّ المحاولات/الزمن قبل الإكمال.',"],
];

foreach ($ops as [$old, $new]) {
    if (substr_count($s, $old) !== 1) {
        fwrite(STDERR, 'ANCHOR MISSING OR AMBIGUOUS: '.mb_substr($old, 0, 60)."\n");
        exit(1);
    }
    $s = str_replace($old, $new, $s);
}

// New benign row, immediately after row 10 (which no longer matches it).
$benignAnchor = "                'اطلب إعادة تحميل الصفحة ثم الإرسال.'),\n";
if (substr_count($s, $benignAnchor) !== 1) {
    fwrite(STDERR, "BENIGN ANCHOR MISSING\n");
    exit(1);
}
$benignRow = $benignAnchor
    ."            self::row('#UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE#u', 'portal', 'ضجيج',\n"
    ."                'طلب تحديث بلا حقول لأن الكفيل لا يدير أي حقل',\n"
    ."                'الجمعية لا تدير أي حقل لهذا الكفيل؛ المسار يكمل بنجاح.',\n"
    ."                'لا إجراء — يُطوى افتراضيًا.'),\n";
$s = str_replace($benignAnchor, $benignRow, $s);

// N7: every remaining pattern gets the `u` modifier so an Arabic line carrying one stray
// byte classifies the same way a Latin line does.
$plain = [
    "'#MISSING_REQUIRED_ATTACHMENTS#'",
    "'#NO APPROVED BANK ACCOUNT FOUND#'",
    "'#AUTO_LOGIN_FAILED#'",
    "'#client:cropper-callback-error.*__cancel__#'",
    "'#client:cropper-callback-error#'",
    "'#client:image-processing-(error|timeout)#'",
    "'#client:upload-chunk#'",
    "'#client:window_error|client:promise_rejection#'",
    "'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#'",
    "'#RCLONE_TIMEOUT#'",
    "'#TEMP_UPLOAD_SWEEP_FAILED#'",
    "'#PHP Deprecated#'",
    "'#PHP Warning|PHP Fatal#'",
];
$added = 0;
foreach ($plain as $p) {
    $withU = substr($p, 0, -2)."#u'";
    if (substr_count($s, $p) === 1) {
        $s = str_replace($p, $withU, $s);
        $added++;
    }
}

// N8: describe() normalizes the level itself instead of trusting the caller.
$levelOld = "in_array(\$level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true)";
$levelNew = "in_array(strtoupper(\$level), ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true)";
if (substr_count($s, $levelOld) !== 1) {
    fwrite(STDERR, "LEVEL ANCHOR MISSING\n");
    exit(1);
}
$s = str_replace($levelOld, $levelNew, $s);

file_put_contents($path, $s);
printf("catalog %s -> %s | u added=%d | rows now=%d\n", $before, md5_file($path), $added,
    substr_count($s, "self::row('#"));
