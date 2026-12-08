<?php
$s = file_get_contents('lint/es-mutate8-backup.php');
$lines = explode("\n", $s);
$hit = array();
foreach ($lines as $i => $line) {
    if (strpos($line, ');') !== false) {
        $hit[] = ($i + 1).':'.json_encode(rtrim($line));
    }
}
echo "lines containing );\n".implode("\n", array_slice($hit, 0, 12))."\n";
var_dump(rtrim('        );') === ');');
echo 'equality-test: '.(rtrim($lines[47]) === ');' ? 'MATCH' : 'NO')."\n";
echo 'is-string: '.gettype($lines[47]).' len='.strlen($lines[47])."\n";
