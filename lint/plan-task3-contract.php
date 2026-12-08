<?php
// Staged plan edit for Task 3 (run AFTER recheck 3 lands, so the reviewer never reads a mutating file).
// Inserts the round-3 Task 2 -> Task 3 contract bullets under Task 3's Interfaces block.

$plan = 'docs/superpowers/plans/2026-12-07-portal-diagnostics.md';
$marker = 'قيود مأخوذة من التاسك 2 (جولة 3)';

$lines = file($plan);
if ($lines === false) {
    fwrite(STDERR, "READ FAILED\n");
    exit(1);
}

foreach ($lines as $line) {
    if (str_contains($line, $marker)) {
        echo "ALREADY PRESENT\n";
        exit(0);
    }
}

$anchor = -1;
foreach ($lines as $i => $line) {
    if (str_contains($line, '- Produces: `ErrorCatalog::entries(): array`')) {
        $anchor = $i;
        break;
    }
}
if ($anchor < 0) {
    fwrite(STDERR, "ANCHOR NOT FOUND\n");
    exit(1);
}

// The Task 3 heading must be above the anchor and Task 4 below it.
$task3 = -1;
$task4 = -1;
foreach ($lines as $i => $line) {
    if ($task3 < 0 && str_contains($line, '### Task 3:')) {
        $task3 = $i;
    }
    if ($task4 < 0 && str_contains($line, '### Task 4:')) {
        $task4 = $i;
    }
}
if ($task3 < 0 || $task4 < 0 || $anchor <= $task3 || $anchor >= $task4) {
    fwrite(STDERR, "ANCHOR OUTSIDE TASK 3 (task3=".($task3 + 1)." anchor=".($anchor + 1)." task4=".($task4 + 1).")\n");
    exit(1);
}

$block = <<<'TXT'

**قيود مأخوذة من التاسك 2 (جولة 3) — مُثبَتة بطفرة، لا رأي:**
- `$haystack` هو **سطر اللوغ الخام** مضافًا إليه `context.message` لسطور المتصفح. **ممنوع** تمرير
  مخرج `ErrorSignature::normalize()` إلى `describe()`: نواشره (`<path>` `<date>` `<time>` `<hash>`
  `<n>` `<ip>`) تُلغي مطابقة أي نمط حرفي مثل `#رفض التسجيل العام#` أو اسم جدول/عمق استثناء.
- الرمز `E-xxxx` أداة تجميع وعرض فقط؛ التفريق بين عائلتَي خطأ متشابهتين مسؤوليّة **الكتالوج** الطبقة
  الأولى، فلا يُبنى قرار على الرمز وحده.
- الأرقام من خانة وخانتين تبقى كما هي عمدًا في التوقيع (`404` ≠ `422`)، لذلك لا تفترض أن الأنماط
  ستُطابق أرقامًا مطويّة؛ اكتب النمط على النص كما يظهر في اللوغ.
- السطر الذي توقيعُه فارغ (`E-0000`) يُسمّى «بلا نص رسالة» في طبقة العرض (التاسك 6)، لا في الكتالوج.
TXT;

$out = array_slice($lines, 0, $anchor + 1);
foreach (explode("\n", $block) as $b) {
    $out[] = $b."\n";
}
$out = array_merge($out, array_slice($lines, $anchor + 1));

file_put_contents($plan, implode('', $out));
echo "inserted after line ".($anchor + 1)." (".count(explode("\n", $block))." lines)\n";
echo 'plan md5: '.md5_file($plan).' size='.filesize($plan)."\n";
