<?php
// جراحة جولة 3 على ملف الاختبار: إعادة كتابة اختبارين، تعديل سطر، ثم إلحاق اختبارات جديدة.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$lines = file($path);
if ($lines === false) {
    exit("READ FAIL\n");
}

function methodBodyRange(array $lines, string $needle): array
{
    $start = null;
    foreach ($lines as $i => $line) {
        if (strpos($line, $needle) !== false) {
            $start = $i;
            break;
        }
    }
    if ($start === null) {
        exit("ANCHOR MISS: $needle\n");
    }
    for ($j = $start + 1; $j < count($lines); $j++) {
        if (rtrim($lines[$j]) === '    }') {
            return [$start + 1, $j];
        }
    }
    exit("NO END FOR: $needle\n");
}

$stability = <<<'PHP'
    {
        // النصّان الخامّان على normalize مباشرة، لا عبر LogTailer: الفصل الآلي للسياق كان يسوّي
        // المدخلين قبل أي قاعدة، فيبقى الاختبار أجوف لا يثبّت شيئًا (recheck-2 §N1/M5).
        $first = ErrorSignature::normalize('[2026-12-06 03:10:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}');
        $second = ErrorSignature::normalize('[2026-12-07 19:44:59] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-ZZZ999","status":500}');

        $this->assertSame($first, $second);
        $this->assertStringNotContainsString('2026-12-06', $first);
        $this->assertStringNotContainsString('R-A61F9F', $first);
        $this->assertMatchesRegularExpression('/^E-[0-9A-F]{4}$/', ErrorSignature::code($first));
        $this->assertSame(ErrorSignature::code($first), ErrorSignature::code($second));
    }
PHP;

$cap = <<<'PHP'
    {
        // القصّ عند 160 ثم trim: لو تُرك ذيل المخرجات بمسافة، أعادت تمريرها على normalize حذفَها
        // فتتغيّر الحرفة الأخيرة وينفصل الرمز — التوقيع يجب أن يكون نقطة تثبيت (recheck-2 §N7).
        $spaced = ErrorSignature::normalize(str_repeat('خطأ معروف ', 60));
        $solid = ErrorSignature::normalize(str_repeat('خ', 200));

        $this->assertSame(160, mb_strlen($solid));
        $this->assertLessThanOrEqual(160, mb_strlen($spaced));
        $this->assertSame($spaced, ErrorSignature::normalize($spaced));
        $this->assertSame(ErrorSignature::code($spaced), ErrorSignature::code(ErrorSignature::normalize($spaced)));
    }
PHP;

foreach ([
    'test_signature_code_is_stable_across_days_and_numbers' => $stability,
    'test_a_pathological_message_is_cut_to_the_signature_cap' => $cap,
] as $needle => $body) {
    [$from, $to] = methodBodyRange($lines, $needle);
    $replacement = array_map(fn ($l) => $l."\n", explode("\n", $body));
    $lines = array_merge(array_slice($lines, 0, $from), $replacement, array_slice($lines, $to + 1));
}

$fixed = false;
foreach ($lines as $i => $line) {
    if (strpos($line, "\$this->assertStringContainsString('<time>', \$nightOne);") !== false) {
        $lines[$i] = "        \$this->assertStringNotContainsString('2026-12-07', \$nightOne);\n".
            "        \$this->assertStringNotContainsString('03:00:01', \$nightOne);\n";
        $fixed = true;
    }
}
if (!$fixed) {
    exit("TIME ASSERT NOT FOUND\n");
}

$additions = <<<'PHP'

    public function test_iso_8601_timestamps_inside_a_message_collapse(): void
    {
        // `\b` لا ينطبق قبل `T` الحرفية: بلا قاعدة مخصّصة تنفصل الحادثة كل ثانية، وهو الداء
        // الذي أُضيفت قاعدة التاريخ لمنعه. الصيغتان (Z و+03:00) من Carbon وJWT.
        $one = ErrorSignature::normalize('انتهى الرمز في 2026-12-07T03:10:01Z');
        $two = ErrorSignature::normalize('انتهى الرمز في 2026-12-08T04:11:59Z');
        $offset = ErrorSignature::normalize('انتهى الرمز في 2026-12-07T03:10:01+03:00');

        $this->assertSame($one, $two);
        $this->assertSame($one, $offset);
        $this->assertStringContainsString('<date>', $one);
        $this->assertStringNotContainsString('03:10', $one);
    }

    public function test_a_bare_clock_time_in_a_message_still_collapses(): void
    {
        // قاعدة الوقت تُثبَت وحدها: التواريخ الكاملة صارت تبتلعها قاعدة ISO-8601، فبلا هذا
        // السطر يسقط تثبيت القاعدة دون أن يفشل أي اختبار آخر.
        $one = ErrorSignature::normalize('أُغلقت الجلسة 03:10:01 تمهيدًا');
        $two = ErrorSignature::normalize('أُغلقت الجلسة 04:11:59 تمهيدًا');

        $this->assertSame($one, $two);
        $this->assertStringContainsString('<time>', $one);
    }

    public function test_a_json_object_inside_a_message_keeps_the_text_after_it(): void
    {
        // الذيل المبتور يُقطع من فتحته، أما الجسم الكامل المتوسّط فيُزال في موضعه: لو مُدّ القصّ
        // لابتلع «حاول المستخدم لاحقًا» لذاب سببان مختلفان خلف نفس القوس (recheck-2 §N3).
        $retry = ErrorSignature::normalize('خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا');
        $expired = ErrorSignature::normalize('خطأ في الإرسال {"code":422} انتهت حصة المستفيد');

        $this->assertStringContainsString('حاول المستخدم', $retry);
        $this->assertStringNotContainsString('422', $retry);
        $this->assertNotSame(ErrorSignature::code($retry), ErrorSignature::code($expired));
    }

    public function test_a_stable_file_name_stays_while_an_upload_name_folds(): void
    {
        // ميزان الاسم: ما حمل رقمًا أو شرطة مسار متغيّر (اسم مرفقPROD)، وما كان اسم كلاس ثابتًا
        // دالّ — فصفحتان معطبتان حادثتان لا واحدة، ولو طويتا معًا أضلّ المدير سببه (recheck-2 §N4).
        $dashboard = ErrorSignature::normalize('تعذر عرض dashboard.blade.php');
        $payment = ErrorSignature::normalize('تعذر عرض payment.blade.php');
        $uploadOne = ErrorSignature::normalize('مرفق لم يُحفظ 400792495_20261207-031001_ab12cd34.jpg');
        $uploadTwo = ErrorSignature::normalize('مرفق لم يُحفظ 511122334_20261208-191500_9f8e7d6c.jpg');

        $this->assertStringContainsString('dashboard.blade.php', $dashboard);
        $this->assertNotSame(ErrorSignature::code($dashboard), ErrorSignature::code($payment));
        $this->assertStringContainsString('<path>', $uploadOne);
        $this->assertStringNotContainsString('400792495', $uploadOne);
        $this->assertSame(ErrorSignature::code($uploadOne), ErrorSignature::code($uploadTwo));
    }

    public function test_the_path_rules_apply_before_file_names_are_weighed(): void
    {
        // الترتيب حرج: قاعدة المسار تُطوى أولًا فيبتلع فرعُ الجذر ما بعد الاسم، ولو سبقتْه
        // قاعدةُ الأسماء بقي `:12` خارج `<path>` وتغيّر الرمز بتبديل السطحين (recheck-2 §N5).
        $windows = ErrorSignature::normalize('💥 عطل في E:\\laragon\\www\\x\\a.php:12 عند التحميل');

        $this->assertStringContainsString('<path>', $windows);
        $this->assertStringNotContainsString(':12', $windows);
        $this->assertStringNotContainsString('laragon', $windows);

        $linux = ErrorSignature::normalize('💥 عطل في /var/www/html/alhayahorphans/app/X.php:12 عند التحميل');
        $this->assertStringContainsString('<path>', $linux);
        $this->assertStringNotContainsString('alhayahorphans', $linux);
    }

    public function test_a_url_host_is_not_folded_into_a_path(): void
    {
        // شرطةٌ واحدة بعد النقطتين تحمي المخطط من فرع الجذر: لو ابُتلع `http://` لصارت نقطتا
        // نهاية مختلفتان `htt<path>` واحدة، وهو اندماج كان قائمًا في الجولتين السابقتين.
        $one = ErrorSignature::normalize('timeout http://api1.example.com/v1');
        $two = ErrorSignature::normalize('refused http://api2.example.com/v1');

        $this->assertStringContainsString('http://api1.example.com/v1', $one);
        $this->assertNotSame(ErrorSignature::code($one), ErrorSignature::code($two));
    }

    public function test_normalization_is_idempotent_over_every_measured_shape(): void
    {
        // التطبيع يُمرّى على مخرجه في صفحة التشخيص (الرمز يُحسب من النص المطبّع). لو كان أي
        // وسام مطبَّع يغيّر شكله عند التكرار، انفصل الرمز بين صف وآخر من نفس الحادثة.
        $shapes = [
            '⛔ رفض {"reference":"R-A61F9F","status":422} من /var/www/html/app/T.php',
            'فشل في 2026-12-07T03:10:01Z بعد 162.158.80.178 و E:\\laragon\\www\\x\\a.php:12',
            'مرفق 400792495_20261207-031001_ab12cd34.jpg فشل uid=3f2a1b8c9d4e5f6a',
            'فشل cron nightly 2026-12-07 03:00:01 و 9f2b1c3d-4e5f-6a7b-8c9d-0e1f2a3b4c5d',
            'SQLSTATE[42S22]: Column not found: 1054 (Connection: mysql, SQL: select * from data)',
            str_repeat('خطأ معروف ', 60),
        ];

        foreach ($shapes as $shape) {
            $once = ErrorSignature::normalize($shape);
            $this->assertSame($once, ErrorSignature::normalize($once), 'not idempotent: '.mb_substr($shape, 0, 30));
            $this->assertSame(ErrorSignature::code($once), ErrorSignature::code(ErrorSignature::normalize($once)));
        }
    }
PHP;

$last = count($lines) - 1;
while ($last >= 0 && rtrim($lines[$last]) === '') {
    $last--;
}
if (rtrim($lines[$last]) !== '}') {
    exit("FILE CLOSE BRACE NOT FOUND (got: ".trim($lines[$last]).")\n");
}
$append = array_map(fn ($l) => $l."\n", explode("\n", $additions));
$lines = array_merge(array_slice($lines, 0, $last), $append, [$lines[$last]]);

file_put_contents($path, implode('', $lines));
echo "spliced\n";
