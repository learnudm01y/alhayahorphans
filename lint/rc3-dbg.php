<?php
// Dump the mutated variants to lint/rc3-dbg/ for inspection (tree untouched).
$root = 'E:/laragon/www/alhayahorphans55';
$src = file_get_contents($root.'/lint/rc3-backup.php');
@mkdir($root.'/lint/rc3-dbg');

function swapLine(string $src, string $anchor, string $new, string $not = ''): string {
    $lines = explode("\n", $src); $hits = [];
    foreach ($lines as $i => $l) {
        if (strpos($l, $anchor) !== false && ($not === '' || strpos($l, $not) === false)) $hits[] = $i;
    }
    if (count($hits) !== 1) throw new RuntimeException("anchor matched ".count($hits)." lines");
    preg_match('/^[ \t]*/', $lines[$hits[0]], $m);
    $lines[$hits[0]] = $m[0].ltrim($new);
    return implode("\n", $lines);
}
$cases = [
    'json-object-off' => ['{\\s*"[^{}]*\\}', '$text = (string) preg_replace(\'/[^\s\S]/u\', \' \', $text)', 'PREG_OFFSET'],
    'ip-rule-off' => ['\\b\\d{1,3}(?:\\.\\d{1,3}){3}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<ip>\', $text)', ''],
    'connection-tail-off' => ['\\(Connection:', '$text = (string) preg_replace(\'/[^\s\S]/s\', \'…\', $text)', ''],
];
foreach ($cases as $name => [$a, $n, $not]) {
    try {
        $out = swapLine($src, $a, $n, $not);
    } catch (Throwable $e) { echo "$name DRIVER-ERROR ".$e->getMessage()."\n"; continue; }
    file_put_contents($root.'/lint/rc3-dbg/'.$name.'.php', $out);
    $lines = explode("\n", $out);
    echo "$name -> ".trim($lines[array_search(true, array_map(fn($l) => strpos($l, '(?!') !== false, $lines)) ?? 0] ?? '?')."\n";
    $lint = []; $c = 0; exec('php -l '.escapeshellarg($root.'/lint/rc3-dbg/'.$name.'.php').' 2>&1', $lint, $c);
    echo "   lint(".($c === 0 ? 'OK' : 'FAIL')."): ".implode(' | ', $lint)."\n";
}
