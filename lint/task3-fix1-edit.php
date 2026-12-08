<?php
/**
 * Task 3 fix-round 1 driver (scratch, never required by the app).
 *
 * Applies / reverts the three ruled regex edits (E1, E2, E3) byte-exactly in
 *   - app/Support/PortalDiagnostics/ErrorCatalog.php
 *   - the §Task 3 fenced class block of docs/superpowers/plans/2026-12-07-portal-diagnostics.md
 * and appends the three pinning test pieces to tests/Feature/PortalDiagnosticsTest.php.
 *
 * Every SEARCH anchor is pure ASCII (the Arabic prose is never matched), so this file is
 * safe to write and read back on Windows. Replacement payloads are ASCII too except the
 * appended test block, which is inserted verbatim from a nowdoc.
 *
 * Usage:
 *   php lint/task3-fix1-edit.php backup
 *   php lint/task3-fix1-edit.php apply
 *   php lint/task3-fix1-edit.php status
 *   php lint/task3-fix1-edit.php revert E1|E2|E3      (ErrorCatalog.php only, for the load-bearing gate)
 *   php lint/task3-fix1-edit.php redo  E1|E2|E3      (re-apply that single edit in both files)
 */

$src = 'app/Support/PortalDiagnostics/ErrorCatalog.php';
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$tests = 'tests/Feature/PortalDiagnosticsTest.php';
$backup = 'lint/task3-fix1-backup.php';
$testsBackup = 'lint/task3-fix1-backup-test.php';
$planBackup = 'lint/task3-fix1-backup-plan.md';

// key => [bad (as shipped in the plan text), good (as ruled)]
$edits = [
    'E1' => [
        'bad' => "#u|UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal'",
        'good' => "|UPDATE_ATTACHMENT_CHUNK_FAILED#u', 'portal'",
        'why' => 'second # closed the pattern; u|TOKEN parsed as modifiers',
    ],
    'E2' => [
        'bad' => "'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#'",
        'good' => "'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#'",
        'why' => 'trailing | left an empty alternative matching every string',
    ],
    'E3' => [
        'bad' => "'#QUEUE JOB FAILED|production\\.ERROR#'",
        'good' => "'#QUEUE JOB FAILED#'",
        'why' => 'production.ERROR is a level marker, not an error kind',
    ],
];

$providerRow = "            ['⚠️ تعذر إكمال رفع الملف — انقطع الاتصال', 'portal', 'حرج', 'update_chunk_alt'],\n";
$providerAnchor = "'deprecated'],\n        ];";

$methods = <<<'PHP'

    public function test_no_catalog_pattern_is_ill_formed_or_matches_everything(): void
    {
        foreach (ErrorCatalog::entries() as $row) {
            $pattern = $row['pattern'];
            $warning = null;
            set_error_handler(static function (int $no, string $msg) use (&$warning): bool {
                $warning = $msg;

                return true;
            });
            $empty = @preg_match($pattern, '');
            $random = @preg_match($pattern, 'توقيع لم نره قط 42');
            restore_error_handler();

            $this->assertNull($warning, 'تحذير أثناء تصريف النمط: '.$pattern);
            $this->assertSame(0, $empty, 'نمط بفرع بديل فارغ يطابق كل شيء: '.$pattern);
            $this->assertSame(0, $random, 'نمط يبتلع سطرًا عشوائيًا: '.$pattern);
        }
    }

    public function test_a_raw_error_line_is_not_hijacked_by_a_level_pattern(): void
    {
        $raw = '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف';
        $described = ErrorCatalog::describe($raw, 'ERROR', 'server');

        $this->assertFalse($described['known'], 'قاعدة مستوى ابتلعت سطرًا غير مصنّف');
        $this->assertSame('حرج', $described['severity']);
        $this->assertSame('server', $described['family']);
        $this->assertSame('غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.', $described['cause']);
    }
PHP;

$cmd = $argv[1] ?? 'status';

function slurp(string $p): string
{
    $s = file_get_contents($p);
    if ($s === false) {
        fwrite(STDERR, "READ FAILED: $p\n");
        exit(1);
    }

    return $s;
}

function emit(string $p, string $s): void
{
    if (file_put_contents($p, $s) === false) {
        fwrite(STDERR, "WRITE FAILED: $p\n");
        exit(1);
    }
}

/** @return array{0:int,1:int} counts of [bad, good] after the call */
function substitute(string $path, string $bad, string $good, int $expectBad): array
{
    $s = slurp($path);
    $beforeBad = substr_count($s, $bad);
    $beforeGood = substr_count($s, $good);
    if ($beforeBad !== $expectBad) {
        fwrite(STDERR, "ABORT $path: anchor count $beforeBad != expected $expectBad for "
            .json_encode($bad, JSON_UNESCAPED_UNICODE)."\n");
        exit(1);
    }
    emit($path, str_replace($bad, $good, $s));
    $after = slurp($path);
    $afterBad = substr_count($after, $bad);
    $afterGood = substr_count($after, $good);
    printf("  %-58s bad %d->%d | good %d->%d\n", basename($path), $beforeBad, $afterBad, $beforeGood, $afterGood);
    if ($afterBad !== 0) {
        fwrite(STDERR, "ABORT $path: bad anchor still present\n");
        exit(1);
    }
    if ($afterGood !== $beforeGood + $expectBad) {
        fwrite(STDERR, "ABORT $path: good anchor count did not grow as expected\n");
        exit(1);
    }

    return [$afterBad, $afterGood];
}

switch ($cmd) {
    case 'backup':
        copy($src, $backup);
        copy($tests, $testsBackup);
        copy($plan, $planBackup);
        printf("backup src   : %s\n", md5_file($backup));
        printf("backup tests : %s\n", md5_file($testsBackup));
        printf("backup plan  : %s\n", md5_file($planBackup));
        break;

    case 'apply':
        foreach ($edits as $k => $e) {
            echo "$k ({$e['why']})\n";
            substitute($src, $e['bad'], $e['good'], 1);
            substitute($plan, $e['bad'], $e['good'], 1);
        }
        // provider row (idempotent)
        $t = slurp($tests);
        if (strpos($t, "'update_chunk_alt'") !== false) {
            echo "provider row : already present, skipped\n";
        } else {
            if (substr_count($t, $providerAnchor) !== 1) {
                fwrite(STDERR, "ABORT: provider anchor not unique\n");
                exit(1);
            }
            $t = str_replace($providerAnchor, "'deprecated'],\n".$providerRow.'        ];', $t);
            emit($tests, $t);
            echo "provider row : inserted (anchor 1 -> 1, needle 0 -> 1)\n";
        }
        // test methods (idempotent)
        $t = slurp($tests);
        if (strpos($t, 'test_no_catalog_pattern_is_ill_formed_or_matches_everything') !== false) {
            echo "test methods : already present, skipped\n";
        } else {
            $pos = strrpos($t, "\n}\n");
            if ($pos === false || substr($t, 0, $pos) === false || !str_ends_with(substr($t, 0, $pos), '    }')) {
                fwrite(STDERR, "ABORT: class-closing brace anchor not found\n");
                exit(1);
            }
            $t = substr($t, 0, $pos)."\n".$methods.substr($t, $pos);
            emit($tests, $t);
            echo "test methods : appended before final class brace\n";
        }
        echo "APPLY DONE\n";
        break;

    case 'status':
        foreach ($edits as $k => $e) {
            printf(
                "%s  src bad=%d good=%d | plan bad=%d good=%d\n",
                $k,
                substr_count(slurp($src), $e['bad']),
                substr_count(slurp($src), $e['good']),
                substr_count(slurp($plan), $e['bad']),
                substr_count(slurp($plan), $e['good'])
            );
        }
        printf(
            "tests  update_chunk_alt=%d illformed=%d rawline=%d\n",
            substr_count(slurp($tests), "'update_chunk_alt'"),
            substr_count(slurp($tests), 'test_no_catalog_pattern_is_ill_formed_or_matches_everything'),
            substr_count(slurp($tests), 'test_a_raw_error_line_is_not_hijacked_by_a_level_pattern')
        );
        printf("src md5: %s\n", md5_file($src));
        break;

    case 'revert':
    case 'redo':
        $k = strtoupper((string) ($argv[2] ?? ''));
        if (!isset($edits[$k])) {
            fwrite(STDERR, "need E1|E2|E3\n");
            exit(1);
        }
        $e = $edits[$k];
        if ($cmd === 'revert') {
            // the load-bearing experiment mutates ONLY the shipped class; docs stay fixed
            echo "revert $k in ErrorCatalog.php only\n";
            substitute($src, $e['good'], $e['bad'], 1);
        } else {
            echo "redo $k in both files\n";
            substitute($src, $e['bad'], $e['good'], 1);
            if (substr_count(slurp($plan), $e['bad']) === 1) {
                substitute($plan, $e['bad'], $e['good'], 1);
            } else {
                echo "  plan: already fixed, skipped\n";
            }
        }
        printf("src md5 now: %s\n", md5_file($src));
        break;

    default:
        fwrite(STDERR, "unknown command $cmd\n");
        exit(1);
}
