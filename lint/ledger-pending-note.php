<?php
// Ledger note (read-only artifact change deferred until recheck 3 returns).
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);
$anchor = '- Recheck 3 reviewer: ';
$pos = strpos($s, $anchor);
if ($pos === false) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}
$eol = strpos($s, "\n", $pos);
$note = "\n- **Pending (deferred while the reviewer reads artifacts):** `task-2-fix3-report.md` listing six"
    ."\n  mutation evidence files while its prose relies on seven (`lint/es-mutate8-result.txt` omitted from"
    ."\n  both the citation line and the artifacts list). Driver staged at `lint/fix-report3-cites.php`;"
    ."\n  run it after `task-2-recheck-3.md` lands, then re-check `mutate8 citations after=2`."
    ."\n- **Staged plan edit:** `lint/plan-task3-contract.php` inserts the Task 2 -> Task 3 round-3 contracts"
    ."\n  (raw haystack only, never `normalize()` output; code is a grouping key not an identity; 1-2 digit"
    ."\n  numbers stay unfolded; `E-0000` labeled at the presentation layer) under Task 3 Interfaces."
    ."\n  Guarded by anchors and an idempotence check; run before dispatching the Task 3 implementer.";
$s = substr($s, 0, $eol).$note.substr($s, $eol);
file_put_contents($p, $s);
printf("ledger note inserted after offset %d\n", $eol);
printf("ledger md5: %s size=%d\n", md5_file($p), filesize($p));
