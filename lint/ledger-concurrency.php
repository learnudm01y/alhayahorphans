<?php
// Ledger: record the concurrent-writer observation + the Task 3 dispatch ids.
$p = '.superpowers/sdd/2026-12-07-portal-diagnostics/progress.md';
$s = file_get_contents($p);
if (str_contains($s, 'Concurrency note (2026-12-08)')) {
    echo "ALREADY PRESENT\n";
    exit(0);
}
$anchor = 'run before dispatching the Task 3 implementer.';
$pos = strpos($s, $anchor);
if ($pos === false) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}
$note = "\n\n## Concurrency note (2026-12-08)\n"
    ."- **Pending edits applied:** `lint/fix-report3-cites.php` (report now cites all seven mutation"
    ."\n  evidence files, `es-mutate8-result.txt` included) and `lint/plan-task3-contract.php` (the Task 2 ->"
    ."\n  Task 3 contracts sit under Task 3 Interfaces, plan lines 912-918). Task 3 brief regenerated from the"
    ."\n  updated plan: 237 lines.\n"
    ."- **Two writers share this working tree right now.** The recheck-3 reviewer is mutating"
    ."\n  `app/Support/PortalDiagnostics/ErrorSignature.php` in place (md5 samples taken during this window:"
    ."\n  `2a7ad48caa6166d14ebaa79eb06ad608` at rest -> `e9ca14ea6a5a61789169e6e0976f3991` ->"
    ."\n  `4e7aa9d328c746928c00fce9875d312d` -> `1bd84a1f0081240516816a61414c4456`), and the Task 3"
    ."\n  implementer appended `prodSamples()` to the shared test file at line 450.\n"
    ."- **Consequence for adjudication:** a recheck-3 finding of plan/tree drift is expected to be an"
    ."\n  artifact of these two writers, not a defect. Re-measure only at rest (md5 == `2a7ad48c...`)."
    ."\n  `lint/verify-plan-sync3.php` was rewritten to be append-safe and now reports"
    ."\n  `tests verbatim-in-file: YES` / `tests identical: YES` while the class check is gated on the md5.\n"
    ."- **Scope discipline:** `MEMORY.md` records other uncommitted work in this tree (Drive folder"
    ."\n  unification, 2026-12-08). Whole-tree `git status` is therefore not a clean signal for this task;"
    ."\n  every review package stays path-scoped. HEAD must remain `b2fec362`.\n"
    ."- Task 3: implementer `a1bb891717d73a014` dispatched 2026-12-08 (model inherited — this harness"
    ."\n  exposes no per-dispatch model). Reviewer + package to follow once `task-3-report.md` lands.";
$at = $pos + strlen($anchor);
$s = substr($s, 0, $at).$note.substr($s, $at);
file_put_contents($p, $s);
printf("ledger updated md5=%s size=%d\n", md5_file($p), filesize($p));
