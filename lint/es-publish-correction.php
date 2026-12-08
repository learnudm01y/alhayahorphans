<?php
// تصحيح منشور داخل تقرير الجولة 2: سطر المصفوفة كان كاذبًا، والاعتذار لا يغيّر السطر — الدليل يغيّره.
$path = '.superpowers/sdd/2026-12-07-portal-diagnostics/task-2-fix2-report.md';
$src = (string) file_get_contents($path);

$banner = "<!-- تصحيح (جولة 3، 2026-12-07): سطر `json-cut` في المصفوفة أدناه كان كاذبًا، والسطر 17 -->\n".
    "<!-- يستند إليه. إعادة قياس بطفرات الجولة 3 (المصدر: recheck-2 §N1 ثم `lint/es-mutate4.php`) -->\n".
    "<!-- تُظهر أن حذف القصّ لا يُفشل `signature code is stable across days and numbers` لأن -->\n".
    "<!-- `LogTailer:211-218` يفصل السياق الصالح قبل normalize، فيصل المدخلان متطابقين. الاختبار -->\n".
    "<!-- أُعيدت كتابته في الجولة 3 ليمرّ على normalize مباشرة، والخرج المقيس حرفيًا في -->\n".
    "<!-- `task-2-fix3-report.md`. ما لم يُعَد قياسه من هذا الملف يبقى غير موثوق. -->\n\n";

if (strpos($src, '<!-- تصحيح (جولة 3') === false) {
    $src = $banner.$src;
}

$from = 'json-cut         FAILED signature_code_is_stable_across_days_and_numbers (+2 others)';
$to = 'json-cut         (خطأ — انظر التصحيح أعلاه: القياس الحقيقي لا يفشل هذا الاختبار)';
$hits = substr_count($src, $from);

$from17 = 'طفرات `json-cut` تفشل 3 اختبارات (أسفل)';
$to17 = 'طفرات `json-cut` تفشل اختبارين من ثلاثة مقيسين (تصحيح الجولة 3: `a json object inside a message…` أُضيف في الجولة 3، والاستقرار لا يسقط إلا بعد إعادة كتابة الاختبار)';
$hits17 = substr_count($src, $from17);

$src = str_replace([$from, $from17], [$to, $to17], $src);
file_put_contents($path, $src);

echo "banner inserted, matrix hits=$hits, row17 hits=$hits17\n";
echo 'verify-absent: '.(strpos(file_get_contents($path), 'FAILED signature_code_is_stable_across_days_and_numbers (+2 others)') === false ? 'yes' : 'NO')."\n";
echo 'verify-present: '.(strpos(file_get_contents($path), 'طفرات `json-cut` تفشل اختبارين') !== false ? 'yes' : 'NO')."\n";
