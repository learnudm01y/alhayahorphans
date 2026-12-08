<?php
// Task-3 review round 1: edge probes — E1 forms, E3 hijack, mutation damage, UTF-8, level case.

$root = __DIR__ . '/..';
require $root . '/app/Support/PortalDiagnostics/ErrorCatalog.php';
require __DIR__ . '/t3rev1-var/revE3.php';
require __DIR__ . '/t3rev1-var/mutGreedyClient.php';
require __DIR__ . '/t3rev1-var/mutEmptyAlt.php';

use App\Support\PortalDiagnostics\ErrorCatalog as Real;

// ---- 1) E1: candidate pattern forms
$forms = [
    'brief-as-written' => '#تعذر إكمال رفع الملف#u|UPDATE_ATTACHMENT_CHUNK_FAILED',
    'applied-by-E1' => '#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u',
    'grouped-u' => '#(?:تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED)#u',
    'no-u' => '#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#',
];
foreach ($forms as $label => $p) {
    $w = null;
    set_error_handler(static function (int $n, string $m) use (&$w): bool { $w = $m; return true; });
    $a = @preg_match($p, 'تعذر إكمال رفع الملف');
    $b = @preg_match($p, 'UPDATE_ATTACHMENT_CHUNK_FAILED');
    $c = @preg_match($p, 'توقيع لم نره قط 42');
    restore_error_handler();
    printf("E1 form %-17s ar=%s token=%s random=%s warn=%s\n", $label,
        var_export($a, true), var_export($b, true), var_export($c, true), var_export($w, true));
}

// ---- 2) E3: what the pre-ruling pattern did to a generic ERROR line
$raw = '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف';
foreach (['real(E3 applied)' => Real::describe($raw, 'ERROR', 'server'),
          'revE3 (brief text)' => T3Rev1\Var\RevE3::describe($raw, 'ERROR', 'server')] as $label => $d) {
    printf("E3 %-18s known=%s fam=%-7s sev=%-12s title=%s\n", $label,
        var_export($d['known'], true), $d['family'], $d['severity'], $d['title']);
}
$portalWarn = '[2026-12-08 03:10:01] production.ERROR: 💥 شيء في البوابة {"reference":"R-77"}';
printf("E3 revE3 portal-ish ERROR line => known=%s fam=%s sev=%s title=%s\n",
    var_export(T3Rev1\Var\RevE3::describe($portalWarn, 'ERROR', 'portal')['known'], true),
    T3Rev1\Var\RevE3::describe($portalWarn, 'ERROR', 'portal')['family'],
    T3Rev1\Var\RevE3::describe($portalWarn, 'ERROR', 'portal')['severity'],
    T3Rev1\Var\RevE3::describe($portalWarn, 'ERROR', 'portal')['title']);

// ---- 3) mutation M2 damage: does #client:# swallow later rows?
$lines = [
    'client:window_error {"message":"Cannot read x"}',
    'client:promise_rejection {"message":"fetch failed"}',
    'RCLONE_TIMEOUT after a client tag: client:whatever RCLONE_TIMEOUT',
];
foreach ($lines as $l) {
    $r = Real::describe($l, 'WARNING', 'browser');
    $m = T3Rev1\Var\MutGreedyClient::describe($l, 'WARNING', 'browser');
    printf("M2 %-52s real=>%s|%s  mutant=>%s|%s\n", mb_substr($l, 0, 50), $r['severity'], mb_substr($r['title'], 0, 18), $m['severity'], mb_substr($m['title'], 0, 18));
}

// ---- 4) malformed UTF-8 subject: silent miss, or a PHP warning that Laravel turns into ErrorException?
$dirtyBytes = "⛔ رفض التسجيل العام \xC3\x28 tail";
foreach ([['row1 with u', '#رفض التسجيل العام#u'], ['row5 no u', '#MISSING_REQUIRED#']] as [$lbl, $p]) {
    $w = null;
    set_error_handler(static function (int $n, string $m) use (&$w): bool { $w = $m; return true; });
    $r = preg_match($p, $dirtyBytes);
    restore_error_handler();
    printf("utf8 %-12s result=%s warn=%s\n", $lbl, var_export($r, true), var_export($w, true));
}
$w = null;
set_error_handler(static function (int $n, string $m) use (&$w): bool { $w = $m; return true; });
$d = Real::describe($dirtyBytes, 'ERROR', 'portal');
restore_error_handler();
printf("utf8 describe() known=%s sev=%s warn=%s\n", var_export($d['known'], true), $d['severity'], var_export($w, true));

// ---- 5) level casing in the fallback branch
foreach (['ERROR', 'error', 'critical', 'CRITICAL', 'WARNING', 'warning', 'INFO', 'DEBUG', ''] as $lvl) {
    printf("level %-9s => sev=%s\n", "'$lvl'", Real::describe('توقيع لم نره قط 42', $lvl, 'portal')['severity']);
}

// ---- 6) fallback shape: keys, empty haystack, long line
$f = Real::describe('', 'ERROR', 'portal');
printf("empty-haystack keys=%s title-len=%d known=%s\n", implode(',', array_keys($f)), mb_strlen($f['title']), var_export($f['known'], true));
$m = Real::describe('توقيع لم نره قط 42', 'ERROR', 'portal');
printf("fallback has 'pattern' key? %s | matched has it? %s\n",
    var_export(array_key_exists('pattern', $m), true),
    var_export(array_key_exists('pattern', Real::describe('AUTO_LOGIN_FAILED', 'WARNING', 'portal')), true));
$long = Real::describe(str_repeat('خ', 500), 'ERROR', 'portal');
printf("long-line title-len=%d\n", mb_strlen($long['title']));

// ---- 7) M1 mutation: does empty-alternation row 5 swallow the whole catalog?
$e = T3Rev1\Var\MutEmptyAlt::describe('توقيع لم نره قط 42', 'ERROR', 'portal');
printf("M1 uncatalogued line => known=%s row-winner=%s title=%s\n", var_export($e['known'], true),
    (static function ($line) {
        foreach (T3Rev1\Var\MutEmptyAlt::entries() as $i => $r) {
            if (preg_match($r['pattern'], $line) === 1) { return $i + 1; }
        }
        return '-';
    })('توقيع لم نره قط 42'), $e['title']);
