<?php
// rc4 candidate re-measurement (temporary mutation, restored after): does the narrowed
// volatile-name condition keep the isolated 19 Task-2 tests green, measured independently?
$root = 'E:/laragon/www/alhayahorphans55';
$target = $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = $root.'/lint/rc4-backup.php';
$pristine = file_get_contents($backup);

$old = <<<'TXT'
$volatile = strpbrk($match[0], '/\\') !== false || preg_match('#\d#', $match[0]) === 1;
TXT;
$new = <<<'TXT'
$volatile = strpbrk($match[0], '/\\') !== false || preg_match('#(?<![a-z])\d{2,}|_\d|\d{4,}#i', $match[0]) === 1;
TXT;
if (substr_count($pristine, $old) !== 1) {
    fwrite(STDERR, 'anchor not unique: '.substr_count($pristine, $old).PHP_EOL);
    exit(1);
}
file_put_contents($target, str_replace($old, $new, $pristine));
$lint = [];
exec('php -l '.escapeshellarg($target).' 2>&1', $lint, $lc);
echo 'php -l: '.implode(' ', $lint).' (exit '.$lc.')'.PHP_EOL;

$n = trim(file_get_contents($root.'/lint/rc3-task2-names.txt'));
$out = [];
exec('cd '.escapeshellarg($root).' && php artisan test "--filter=/('.$n.')/" 2>&1', $out);
file_put_contents($root.'/lint/rc4-candidate-run.txt', implode("\n", $out));
foreach ($out as $l) {
    if (strpos($l, 'Tests:') !== false || stripos($l, 'FAIL') !== false) {
        echo trim(preg_replace('/\s{2,}/', ' | ', $l)).PHP_EOL;
    }
}

require $target;
$cls = 'App\Support\PortalDiagnostics\ErrorSignature';
$pairs = [
    'V4' => ['تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php',
             'تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php'],
    'blade' => ['تعذر عرض index-2.blade.php', 'تعذر عرض index-3.blade.php'],
    'upload' => ['مرفق لم يُحفظ 3_029240_910356556_20261205_121744_6b1400e87dda6.jpg',
                 'مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg'],
    'stable' => ['تعذر عرض dashboard.blade.php', 'تعذر عرض payment.blade.php'],
];
foreach ($pairs as $label => [$a, $b]) {
    $na = $cls::normalize($a); $nb = $cls::normalize($b);
    printf("%-7s A=%s[%s] B=%s[%s] merged=%s%s", $label, $cls::code($na), $na, $cls::code($nb), $nb,
        $cls::code($na) === $cls::code($nb) ? 'YES' : 'no', PHP_EOL);
}

copy($backup, $target);
echo 'restored: '.(md5_file($target) === md5_file($backup) ? 'IDENTICAL' : 'MISMATCH').PHP_EOL;
