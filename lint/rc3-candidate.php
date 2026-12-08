<?php
// Scratch experiment (NOT a fix): does a narrower "volatile name" rule keep the 19 Task-2 tests green?
// Mutates the tree file, runs the suite, restores from lint/rc3-backup.php, verifies md5.
$root = 'E:/laragon/www/alhayahorphans55';
$target = $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = $root.'/lint/rc3-backup.php';
$pristine = file_get_contents($backup);

$old = "                \$volatile = strpbrk(\$match[0], '/\\\\\\\\') !== false || preg_match('#\\d#', \$match[0]) === 1;";
if (strpos($pristine, $old) === false) {
    // fall back to a regex-based line replacement
    $new = preg_replace('/\$volatile = strpbrk.*$/m',
        "\$volatile = strpbrk(\$match[0], '/\\\\\\\\') !== false || preg_match('#(?<![a-z])\\d{2,}|_\\d|\\d{4,}#i', \$match[0]) === 1;",
        $pristine, 1, $count);
    if ($count !== 1) { fwrite(STDERR, "anchor for volatile line not unique\n"); exit(1); }
} else {
    $new = str_replace($old,
        "                \$volatile = strpbrk(\$match[0], '/\\\\\\\\') !== false || preg_match('#(?<![a-z])\\d{2,}|_\\d|\\d{4,}#i', \$match[0]) === 1;", $pristine);
}
file_put_contents($target, $new);
$lint = []; exec('php -l '.escapeshellarg($target).' 2>&1', $lint, $lc);
echo implode(' ', $lint)."\n";
if ($lc === 0) {
    $out = []; exec('cd '.escapeshellarg($root).' && php artisan test "--filter=/(signature_code_is_stable|normalization_collapses_ids|pathological_message_is_cut|uuids_and_truncated|short_crc32|paths_and_file_names|dates_written_inside|marker_with_or_without|collapsing_a_token|unquoted_placeholders|message_that_is_only_context|iso_8601_timestamps|bare_clock_time|json_object_inside|stable_file_name|path_rules_apply|url_host_is_not_folded|normalization_is_idempotent|collapsing_leaves_no_adjacent)/" 2>&1', $out);
    file_put_contents($root.'/lint/rc3-candidate-run.txt', implode("\n", $out));
    foreach ($out as $l) if (strpos($l, 'Tests:') !== false || strpos($l, 'FAILED') !== false) echo trim(preg_replace('/\s{2,}/', ' | ', $l))."\n";
    require $target;
    echo 'V4 pair under candidate rule: ';
    $a = App\Support\PortalDiagnostics\ErrorSignature::normalize('تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php');
    $b = App\Support\PortalDiagnostics\ErrorSignature::normalize('تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php');
    echo var_export(App\Support\PortalDiagnostics\ErrorSignature::code($a) === App\Support\PortalDiagnostics\ErrorSignature::code($b), true)."  A=[$a] B=[$b]\n";
}
copy($backup, $target);
echo 'restored: '.(md5_file($target) === md5($pristine) ? 'IDENTICAL' : 'MISMATCH')."\n";
