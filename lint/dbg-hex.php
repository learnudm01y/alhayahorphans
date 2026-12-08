<?php
$s = file_get_contents('lint/es-mutate9-backup.php');
$lines = explode("\n", $s);
echo 'line48 hex: '.bin2hex($lines[47]).' json: '.json_encode($lines[47])."\n";
echo 'literal hex: '.bin2hex(');')."\n";
echo 'rtrim equal: '.(rtrim($lines[47]) === ');' ? 'YES' : 'NO')."\n";
$probe = '        );';
echo 'probe equal: '.(rtrim($probe) === ');' ? 'YES' : 'NO')." / ".bin2hex($probe)."\n";
