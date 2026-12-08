<?php
// أي الأشكال تنتج وسامات متجاورة فعلًا؟ (لتثبيت قاعدة الدمج بشكل لا يختبر فرعًا ميتًا)
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$shapes = [
    'ip-pair' => 'رُفض من 162.158.80.178 162.158.80.179 ثلاث مرات',
    'ymd-pair' => 'نسخ 20261207-031001 20261208-031002 فشلت',
    'path-class' => 'فشل في /var/www/html/alhayahorphans/app/Jobs/Sync2Drive.php',
    'path-class-2' => 'فشل في /home/deploy/releases/app/Jobs/Sync2Drive.php',
    'hash-pair' => 'رفع 9f2b1c3d4e5f6a7b 8a7b6c5d4e3f2a1b تم',
    'json-then-text' => 'خطأ في الإرسال {"code":422} حاول المستخدم',
];
foreach ($shapes as $k => $v) {
    echo str_pad($k, 14).ES::code(ES::normalize($v)).' '.json_encode(ES::normalize($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
}
