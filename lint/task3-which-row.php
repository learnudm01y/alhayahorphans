<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorCatalog.php';

use App\Support\PortalDiagnostics\ErrorCatalog;

$entries = ErrorCatalog::entries();
$targets = [
    'UPDATE_ATTACHMENT_CHUNK_FAILED',
    'PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()',
    'RCLONE_UPLOAD_FAILED',
    'توقيع لم نره قط 42',
];

foreach ($targets as $msg) {
    echo '== ', $msg, "\n";
    foreach ($entries as $i => $entry) {
        $r = @preg_match($entry['pattern'], $msg);
        if ($r === 1) {
            echo '   match row ', $i + 1, ' pattern=', $entry['pattern'], ' sev=', $entry['severity'], "\n";
        } elseif ($r === false) {
            echo '   INVALID row ', $i + 1, ' pattern=', $entry['pattern'], "\n";
        }
    }
}
