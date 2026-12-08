<?php
$s = file_get_contents('lint/es-mutate7-backup.php');
$l = explode("\n", $s);
echo 'lines: '.count($l)."\n";
for ($i = 40; $i < 50; $i++) {
    echo ($i + 1).': '.json_encode($l[$i])."\n";
}
$close = null;
foreach ($l as $i => $line) {
    if (rtrim($line) === ');') {
        $close = $i;
        break;
    }
}
echo 'first ); at: '.var_export($close, true)."\n";
echo 'trailing-bytes-of-file: '.json_encode(substr($s, -40))."\n";
