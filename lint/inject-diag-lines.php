<?php

$path = __DIR__ . '/../storage/logs/laravel.log';
$size = filesize($path);
file_put_contents(__DIR__ . '/laravel.log.size', (string) $size);

$now = date('Y-m-d H:i:s');
$lines = [
    '[' . $now . '] local.WARNING: ⛔ رفض التسجيل العام {"identity_raw":"400008207","file_id_number_raw":"000123","reference":"R-A1B2C3","status":422,"reason":"رقم الهوية غير مطابق","field_keys":["identity_number"],"technical":null}',
    '[' . $now . '] local.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-D4E5F6","exception":"RuntimeException","detail":"boom","at":"x.php:1","identity_raw":"400008207","file_id_number_raw":"000123"}',
    '[' . $now . '] local.ERROR: PHP Deprecated: Creation of dynamic property Foo::$bar is deprecated in vendor/x.php on line 12',
    '[' . $now . '] local.ERROR: سطر مكسور {"identity_raw":"43017',
];

$fh = fopen($path, 'ab');
foreach ($lines as $line) {
    fwrite($fh, $line . "\n");
}
fclose($fh);

echo 'original_size=' . $size . PHP_EOL;
echo 'new_size=' . filesize($path) . PHP_EOL;
