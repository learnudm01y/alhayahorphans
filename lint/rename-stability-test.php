<?php
// يعيد تسمية اختبار الثبات ويصوّب بلوكته الوثائقية (المراجع: الاسم يعد بـ«hosts» ولا مضيف في المعطيات).
$f = 'tests/Feature/PortalDiagnosticsTest.php';
$lines = file($f);
$hit = null;
foreach ($lines as $i => $line) {
    if (strpos($line, 'test_signature_code_is_stable_across_dates_hosts_and_numbers') !== false) {
        $hit = $i;
        break;
    }
}
if ($hit === null) {
    fwrite(STDERR, "method not found\n");
    exit(1);
}
// سطر الوثائق هو السابق لسطر التوقيع مباشرة (بعد مسافة فارغة واحدة).
$doc = $hit - 1;
echo "method line ".($hit + 1)."\n";
echo "doc line    ".($doc + 1).": ".$lines[$doc];
echo "prev line   ".($doc).": ".($lines[$doc - 1] ?? '');
$lines[$hit] = "    public function test_signature_code_is_stable_across_days_and_numbers(): void\n";
file_put_contents($f, implode('', $lines));
