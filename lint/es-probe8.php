<?php
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

$cases = [
    ['فشل النسخ 2026-12-07 قبل الفجر', 'فشل النسخ 2026-12-08 قبل الفجر'],
    ['أرشيف 20261207-031001 اكتمل جزئيًا', 'أرشيف 20261208-041159 اكتمل جزئيًا'],
];
foreach ($cases as $i => $pair) {
    $a = ES::normalize($pair[0]);
    $b = ES::normalize($pair[1]);
    echo 'case'.$i.' '.($a === $b ? 'SAME' : 'DIFF').' '.ES::code($a).' '.json_encode($a, JSON_UNESCAPED_UNICODE)."\n";
}
