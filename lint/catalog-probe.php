<?php
// Validate every catalog pattern by actually compiling it, so dead rows surface with evidence.
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$rows = ErrorCatalog::entries();
printf("entries: %d\n", count($rows));

$bad = 0;
$seenTitles = [];
foreach ($rows as $i => $row) {
    $p = $row['pattern'];
    $err = null;
    set_error_handler(static function (int $no, string $msg) use (&$err) {
        $err = $msg;
        return true;
    });
    $r = @preg_match($p, 'probe');
    restore_error_handler();
    if ($r === false || $err !== null) {
        $bad++;
        printf("BAD #%d: %s | err: %s | title: %s\n", $i, json_encode($p, JSON_UNESCAPED_UNICODE),
            json_encode($err), json_encode($row['title'], JSON_UNESCAPED_UNICODE));
    }
    $key = $row['title'];
    if (isset($seenTitles[$key])) {
        printf("DUP TITLE: %s (#%d and #%d)\n", json_encode($key, JSON_UNESCAPED_UNICODE), $seenTitles[$key], $i);
    }
    $seenTitles[$key] = $i;
}
printf("invalid patterns: %d\n", $bad);

// Does the chunk-failure sample classify as the provider expects?
$cases = [
    ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج'],
    ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال'],
    ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج'],
    ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج'],
    ['client:cropper-callback-error', 'browser', 'يمنع المستخدم'],
    ['client:image-processing-timeout', 'browser', 'يمنع المستخدم'],
    ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج'],
];
foreach ($cases as [$msg, $family, $want]) {
    $d = ErrorCatalog::describe($msg, 'WARNING', $family);
    printf("%s %-62s => %s (want %s) known=%s\n",
        (($d['severity'] ?? '') === $want && ($d['known'] ?? false)) ? 'OK  ' : 'FAIL',
        json_encode(mb_substr($msg, 0, 58), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        json_encode($d['severity'] ?? '-', JSON_UNESCAPED_UNICODE), json_encode($want, JSON_UNESCAPED_UNICODE),
        var_export($d['known'] ?? null, true));
}
