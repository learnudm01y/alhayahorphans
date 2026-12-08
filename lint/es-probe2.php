<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$cases = [
    'vs16-warning' => '⚠️ تحذير بلا معنى',
    'bare-warning' => '⚠ تحذير بلا معنى',
    'vs16-info' => 'ℹ️ معلومات إضافية',
    'bare-info' => 'ℹ معلومات إضافية',
    'prod-php-path' => 'Failed: /var/www/html/alhayahorphans/app/Http/Controllers/Foo.php on line 4705',
    'prod-php-path-noline' => 'Failed: /var/www/html/alhayahorphans/app/Http/Controllers/Foo.php',
    'raw-rel-path' => 'app/SupportPortalDiagnosticsFoo.php(123): ->method()',
    'vite-asset' => 'Uncaught TypeError at /build/assets/index-DkQ2vXbA.js:14:8823',
    'upper-hex-word' => 'رمز الجلسة DEADBEEFCAFE انتهى',
    'lower-hex-uid' => 'فشل الرفع uid=3f2a1b8c9d4e5f6a',
    'general-reg' => 'GENERALREGISTRATION route failed',
    'rclone-path' => 'rclone: Failed to copy "remote:alhayah/2026/12/07/IMG_4705.jpg" to "/var/www/html/x.jpg"',
];

foreach ($cases as $name => $raw) {
    $norm = ES::normalize($raw);
    $hasVs = strpos($norm, "\u{FE0F}") !== false ? ' VS16-LEFT' : '';
    printf("%-20s %s  ->  %s%s\n", $name, ErrorSigCode($norm), json_encode($norm, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), $hasVs);
}

function ErrorSigCode(string $n): string { return ES::code($n); }
