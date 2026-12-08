<?php
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$src = (string) file_get_contents($path);
$pairs = [
    'متغيّر (اسم مرفقPROD)' => 'متغيّر كاسم مرفق',
    'التطبيع يُمرّى على مخرجه' => 'يُمرَّر التطبيع على مخرجه',
    'لو ابُتلع' => 'لو ابتُلع',
];
foreach ($pairs as $from => $to) {
    if (strpos($src, $from) === false) {
        echo "MISS: $from\n";
        continue;
    }
    $src = str_replace($from, $to, $src);
    echo "FIXED: $from\n";
}
file_put_contents($path, $src);
