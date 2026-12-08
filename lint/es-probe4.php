<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$checks = [
    'truncated-tail' => ['⛔ فشل الرفع {"blob":"'.str_repeat('ك', 40), '⛔ فشل الرفع'],
    'complete-tail' => ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', '⛔ رفض التسجيل العام {"reference":"R-ZZZ999","status":500}'],
    'glued-head' => ['{"blob":"كككك', 'مرفق'],
    'unquoted-G' => ['فشل في المرحلة {step}: تعذر الاتصال بالخادم', 'فشل في المرحلة {step}: الترخيص منتهي الصلاحية'],
    'blade-A' => ['Failed to render {"view":"dashboard"} in E:\\laragon\\www\\x\\resources\\views\\profile.blade.php', 'Failed to render {"view":"payment"} in E:\\laragon\\www\\x\\resources\\views\\profile.blade.php'],
    'brace-word' => ['القناة {ch} غير معروفة', 'القناة {ch2} غير معروفة'],
];

foreach ($checks as $name => $lines) {
    $outs = [];
    foreach ($lines as $line) {
        $n = ES::normalize($line);
        $outs[] = ES::code($n).' '.json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $same = count(array_unique(array_map(fn ($o) => explode(' ', $o)[0], $outs))) === 1 ? 'SAME ' : 'DIFF ';
    echo str_pad($name, 15).$same.implode('   |   ', $outs)."\n";
}
