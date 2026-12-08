<?php
/**
 * Recheck-3 independent mutation harness (round 3). No commits. Backups in lint/, never /tmp.
 * Per mutation: write file -> php -l -> artisan test -> record literal FAILED test names ->
 * restore from lint/rc3-backup.php -> md5 compare (abort on mismatch).
 */
$root = 'E:/laragon/www/alhayahorphans55';
$target = $root.'/app/Support/PortalDiagnostics/ErrorSignature.php';
$backup = $root.'/lint/rc3-backup.php';
$outDir = $root.'/lint/rc3-mut2';

$pristine = file_get_contents($target);
if ($pristine !== file_get_contents($backup)) { fwrite(STDERR, "ABORT: backup != tree\n"); exit(1); }
$pristineMd5 = md5($pristine);

function swapLine(string $src, string $anchor, string $new, string $not = ''): string {
    $lines = explode("\n", $src); $hits = [];
    foreach ($lines as $i => $l) {
        if (strpos($l, $anchor) !== false && ($not === '' || strpos($l, $not) === false)) $hits[] = $i;
    }
    if (count($hits) !== 1) throw new RuntimeException("anchor matched ".count($hits)." lines");
    $indent = '';
    preg_match('/^[ \t]*/', $lines[$hits[0]], $m);
    $indent = $m[0];
    $lines[$hits[0]] = $indent.ltrim($new);
    return implode("\n", $lines);
}
function moveLine(string $src, string $anchor, string $beforeAnchor): string {
    $lines = explode("\n", $src); $from = null; $to = null;
    foreach ($lines as $i => $l) {
        if ($from === null && strpos($l, $anchor) !== false) $from = $i;
        if ($to === null && strpos($l, $beforeAnchor) !== false) $to = $i;
    }
    if ($from === null || $to === null) throw new RuntimeException('move anchors missing');
    $line = $lines[$from];
    unset($lines[$from]);
    $lines = array_values($lines);
    if ($from < $to) $to--;
    array_splice($lines, $to, 0, [$line]);
    return implode("\n", $lines);
}
function normalizeBody(string $src, array $body): string {
    $lines = explode("\n", $src); $start = null; $end = null;
    foreach ($lines as $i => $l) if (strpos($l, 'public static function normalize(') !== false) $start = $i;
    for ($i = $start + 1; $i < count($lines); $i++) {
        if (strpos($lines[$i], 'return rtrim(mb_strtolower') !== false) { $end = $i; break; }
    }
    if ($start === null || $end === null) throw new RuntimeException('normalize bounds missing');
    array_splice($lines, $start + 1, $end - $start, $body);
    return implode("\n", $lines);
}

// [anchor, replacement line, forbid-substring]
$lineMutations = [
    'json-object-off'      => ['{\\s*"[^{}]*\\}', '$text = (string) preg_replace(\'/[^\s\S]/u\', \' \', $text);', 'PREG_OFFSET'],
    'json-cut-off'         => ['PREG_OFFSET_CAPTURE', 'if (preg_match(\'/[^\s\S]/u\', $text, $json, PREG_OFFSET_CAPTURE) === 1) {', ''],
    'connection-tail-off'  => ['\\(Connection:', '$text = (string) preg_replace(\'/[^\s\S]/s\', \'…\', $text);', ''],
    'path-rule-off'        => ['[a-z]:[\\\\\\\\/]', '$text = (string) preg_replace(\'#[^\s\S]#i\', \'<path>\', $text);', ''],
    'url-guard-off'        => ['[a-z]:[\\\\\\\\/]', '$text = (string) preg_replace(\'#[a-z]:[\\\\\\\\/][^\\s"\\\']+|/(?:var|usr|www|home|tmp|root|proc)/[^\\s"\\\']+/#i\', \'<path>\', $text);', ''],
    'ip-rule-off'          => ['\\b\\d{1,3}(?:\\.\\d{1,3}){3}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<ip>\', $text);', ''],
    'iso8601-rule-off'     => ['[T ]\\d{2}:\\d{2}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<date>\', $text);', ''],
    'partial-date-rule-off'=> ['(?<!\\d)\\d{4}-\\d{2}-\\d{2}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<date>\', $text);', ''],
    'time-rule-off'        => ['(?<![\\d:])\\d{1,2}:\\d{2}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<time>\', $text);', ''],
    'uuid-rule-off'        => ['[0-9a-f]{8}-(?:', '$text = (string) preg_replace(\'#[^\s\S]#i\', \'<hash>\', $text);', ''],
    'hash-rule-off'        => ['(?=[a-f0-9]*[0-9])', '$text = (string) preg_replace(\'#[^\s\S]#i\', \'<hash>\', $text);', ''],
    'digits-rule-off'      => ['\\d{3,}', '$text = (string) preg_replace(\'#[^\s\S]#\', \'<n>\', $text);', ''],
    'placeholder-merge-off'=> ['<(path|ip|date|time|hash|n)>', '$text = (string) preg_replace(\'#[^\s\S]#i\', \'<x>\', $text);', ''],
    'space-collapse-off'   => ['\\s+/u', '$text = (string) preg_replace(\'/[^\s\S]/u\', \' \', $text);', ''],
    'filename-never-folds' => ['$volatile = strpbrk', '$volatile = false;', ''],
    'filename-always-folds'=> ['$volatile = strpbrk', '$volatile = true;', ''],
    'markers-empty'        => ['private const MARKERS =', 'private const MARKERS = [];', ''],
    'code-pad-off'         => ['str_pad(dechex(crc32', '$hex = dechex(crc32($normalized));', ''],
    'cap-rtrim-off'        => ['return rtrim(mb_strtolower', 'return mb_strtolower(mb_substr(trim($text), 0, 160));', ''],
    'cap-raised'           => ['return rtrim(mb_strtolower', 'return rtrim(mb_strtolower(mb_substr(trim($text), 0, 4000)));', ''],
    'lowercase-off'        => ['return rtrim(mb_strtolower', 'return rtrim(mb_substr(trim($text), 0, 160));', ''],
];

$rows = [];
$runSuite = function (string $name) use ($root): array {
    $out = []; $code = 0;
    exec('cd '.escapeshellarg($root).' && php artisan test "--filter=/(signature_code_is_stable|normalization_collapses_ids|pathological_message_is_cut|uuids_and_truncated|short_crc32|paths_and_file_names|dates_written_inside|marker_with_or_without|collapsing_a_token|unquoted_placeholders|message_that_is_only_context|iso_8601_timestamps|bare_clock_time|json_object_inside|stable_file_name|path_rules_apply|url_host_is_not_folded|normalization_is_idempotent|collapsing_leaves_no_adjacent)/" 2>&1', $out, $code);
    $text = implode("\n", $out);
    file_put_contents($GLOBALS['outDir'].'/'.$name.'.txt', $text);
    $failed = [];
    foreach ($out as $l) if (strpos($l, 'FAILED') !== false) $failed[] = trim(preg_replace('/\s{2,}/', ' | ', $l));
    $summary = '';
    foreach ($out as $l) if (strpos($l, 'Tests:') !== false) $summary = trim($l);
    if ($summary === '') $summary = '(no Tests: line; exit='.$code.') '.trim($out[count($out) - 1] ?? '');
    return [$summary, $failed];
};

foreach ($lineMutations as $name => [$anchor, $newLine, $not]) {
    try { $mutated = swapLine($pristine, $anchor, $newLine, $not); }
    catch (Throwable $e) { $rows[] = sprintf('%-24s DRIVER-ERROR %s', $name, $e->getMessage()); continue; }
    if ($mutated === $pristine) { $rows[] = sprintf('%-24s NO-OP (replacement identical to source)', $name); continue; }
    file_put_contents($target, $mutated);
    $lint = []; $lc = 0; exec('php -l '.escapeshellarg($target).' 2>&1', $lint, $lc);
    if ($lc !== 0) { restore($target, $backup, $pristineMd5); $rows[] = sprintf('%-24s INVALID-PHP %s', $name, implode(' ', $lint)); continue; }
    [$summary, $failed] = $runSuite($name);
    restore($target, $backup, $pristineMd5);
    $rows[] = sprintf('%-24s %s%s', $name, $failed ? '' : 'SURVIVED ', $summary).($failed ? "\n".implode("\n", array_map(fn($f) => str_repeat(' ', 25).$f, $failed)) : '');
}

// structural mutations
$structural = [
    'path-after-filename' => fn($s) => moveLine($s, '[a-z]:[\\\\\\\\/]', '\\b\\d{1,3}(?:\\.\\d{1,3}){3}'),
    'marker-order-swap' => fn($s) => strtr($s, [
        "['⛔', '💥', '⚠️', '⚠', '🚫'" => "['⛔', '💥', '⚠', '⚠️', '🚫'",
        "'ℹ️', 'ℹ', '📎'" => "'ℹ', 'ℹ️', '📎'",
    ]),
    'normalize-identity' => fn($s) => normalizeBody($s, ['{', '$text = trim($message);', '', 'return rtrim(mb_strtolower(mb_substr(trim($text), 0, 160)));']),
    'normalize-empty' => fn($s) => normalizeBody($s, ['{', "return '';",]),
];
foreach ($structural as $name => $mut) {
    try { $mutated = $mut($pristine); }
    catch (Throwable $e) { $rows[] = sprintf('%-24s DRIVER-ERROR %s', $name, $e->getMessage()); continue; }
    if ($mutated === $pristine) { $rows[] = sprintf('%-24s NO-OP (search did not match)', $name); continue; }
    file_put_contents($target, $mutated);
    $lint = []; $lc = 0; exec('php -l '.escapeshellarg($target).' 2>&1', $lint, $lc);
    if ($lc !== 0) { restore($target, $backup, $pristineMd5); $rows[] = sprintf('%-24s INVALID-PHP %s', $name, implode(' ', $lint)); continue; }
    [$summary, $failed] = $runSuite($name);
    restore($target, $backup, $pristineMd5);
    $rows[] = sprintf('%-24s %s%s', $name, $failed ? '' : 'SURVIVED ', $summary).($failed ? "\n".implode("\n", array_map(fn($f) => str_repeat(' ', 25).$f, $failed)) : '');
}

function restore(string $target, string $backup, string $expectMd5): void {
    copy($backup, $target);
    if (md5_file($target) !== $expectMd5) { fwrite(STDERR, "RESTORE FAILED\n"); exit(1); }
    echo "restored: IDENTICAL\n";
}

$body = implode("\n", $rows)."\n\nfinal tree md5: ".md5_file($target)." (expect ".$pristineMd5.")\n";
echo $body;
file_put_contents($root.'/lint/rc3-mut-result2.txt', $body);
