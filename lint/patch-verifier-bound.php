<?php
// Make the §Task 2 parity check append-safe: bound the real test slice at the first
// line belonging to a later task (Task 3+ appends into the same shared file).
$path = 'lint/verify-plan-sync3.php';
$s = file_get_contents($path);

$old = '$last = count($tests) - 1;';
$new = "// Upper bound: first Task 3+ marker, so appending later tests never reads as drift.\n"
    ."\$cap = count($tests);\n"
    ."foreach (\$tests as \$x => \$line) {\n"
    ."    if (\$x > \$s && (strpos(\$line, 'prodSamples') !== false || strpos(\$line, 'ErrorCatalog') !== false\n"
    ."        || strpos(\$line, 'test_catalog') !== false || strpos(\$line, 'test_describe') !== false)) {\n"
    ."        \$cap = \$x;\n"
    ."        break;\n"
    ."    }\n"
    ."}\n"
    ."\$last = min(count(\$tests) - 1, \$cap - 1);";

if (strpos($s, $old) === false) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}
if (strpos($s, 'Upper bound: first Task 3+ marker') !== false) {
    echo "ALREADY PATCHED\n";
    exit(0);
}
$s = str_replace($old, $new, $s);
file_put_contents($path, $s);
printf("patched %s md5=%s\n", $path, md5_file($path));
