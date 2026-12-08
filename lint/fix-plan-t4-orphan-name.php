<?php
// Ruling R-T4a: `sponsorships` has no `sponsor_name` column (that column belongs to the
// `sponsors` table, 2025_05_01_124442_create_sponsors_table.php:22). The sponsorship branch
// must read `orphan_name`, which is the sponsored person and exists in
// 2025_12_04_000001_create_sponsorships_table.php.
$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$s = file_get_contents($plan);

$pairs = [
    "'identity_number' => '445952609', 'sponsor_name' => 'خالد محمد'"
        => "'identity_number' => '445952609', 'orphan_name' => 'خالد محمد'",
    "\$table->string('sponsor_name')->nullable();"
        => "\$table->string('orphan_name')->nullable();",
    "['id', 'identity_number', 'sponsor_name'], 'id'"
        => "['id', 'identity_number', 'orphan_name'], 'id'",
    "\$row['name'] = \$row['name'] ?: (\$sponsorship['sponsor_name'] ?: null);"
        => "\$row['name'] = \$row['name'] ?: (\$sponsorship['orphan_name'] ?: null);",
];

$report = [];
foreach ($pairs as $old => $new) {
    $hits = substr_count($s, $old);
    $report[] = sprintf('%d  %s', $hits, str_replace("\n", ' ', mb_substr(trim($old), 0, 60)));
    if ($hits === 0) {
        continue;
    }
    $s = str_replace($old, $new, $s);
}

file_put_contents($plan, $s);
echo implode("\n", $report), "\n";
printf("plan md5=%s size=%d\n", md5_file($plan), filesize($plan));
printf("remaining sponsor_name mentions in Task 4 region: %d\n",
    substr_count(substr($s, strpos($s, '### Task 4:'), strpos($s, '### Task 5:') - strpos($s, '### Task 4:')), 'sponsor_name'));
