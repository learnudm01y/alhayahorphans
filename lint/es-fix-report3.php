<?php
// تنقية تقرير الجولة 3: رموز غير عربية تسللت، ورمز E-D868 خلاف القياس (E-D86F).
$path = '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix3-report.md';
$src = (string) file_get_contents($path);
$pairs = [
    '测试 الاستقرار' => 'اختبار الاستقرار',
    'كانكشاف مقبول' => 'كانكشافًا مقبولًا',
    'الصحیح' => 'الصحيح',
    '**عoidpotent**' => '**وثابتًا على مخرجه**',
    'E-D868' => 'E-D86F',
];
foreach ($pairs as $from => $to) {
    $count = substr_count($src, $from);
    echo str_pad(mb_substr($from, 0, 24), 26).' hits='.$count."\n";
    $src = str_replace($from, $to, $src);
}
file_put_contents($path, $src);
$after = (string) file_get_contents($path);
echo 'residual-latin-cjk: '.(preg_match('/[\x{4e00}-\x{9fff}\x{3040}-\x{30ff}]/u', $after) ? 'FOUND' : 'none')."\n";
echo 'resloid: '.(strpos($after, 'عoid') !== false ? 'FOUND' : 'none')."\n";
echo 'E-D86F count: '.substr_count($after, 'E-D86F')."\n";
