<?php
// Read-only probe: requires ONLY ErrorSignature.php, never mutates it.
require __DIR__.'/../app/Support/PortalDiagnostics/ErrorSignature.php';

use App\Support\PortalDiagnostics\ErrorSignature as ES;

function show(string $label, string $msg): void
{
    $n = ES::normalize($msg);
    printf("%-34s | in=%s\n%-34s | out=[%s] len=%d code=%s\n", $label, mb_substr($msg, 0, 90), '', $n, mb_strlen($n), ES::code($n));
}

echo "=== A) I1 closure + hunt for merges caused by the JSON cut ===\n";
$g = 'فشل في المرحلة {step}: تعذر الاتصال بالخادم';
$h = 'فشل في المرحلة {step}: الترخيص منتهي الصلاحية';
show('G (timeout)', $g);
show('H (license)', $h);
echo 'A1 G/H merged? '.var_export(ES::normalize($g) === ES::normalize($h), true)."\n";

// 1) JSON tail followed by more text
$t1 = 'خطأ في الإرسال {"code":422} حاول المستخدم لاحقًا';
$t2 = 'خطأ في الإرسال {"code":422} انتهت حصة المستفيد';
show('T1 json-then-text', $t1);
show('T2 json-then-text', $t2);
echo 'B1 T1/T2 merged? '.var_export(ES::normalize($t1) === ES::normalize($t2), true)."\n";

// 2) identical except number INSIDE json tail (want merged=true)
$n1 = 'فشل الدفع {"amount":120}';
$n2 = 'فشل الدفع {"amount":980}';
echo 'B2 differ-in-json merged? '.var_export(ES::normalize($n1) === ES::normalize($n2), true)."\n";

// 3) URL containing {
$u1 = 'تعذر استدعاء https://api.example.com/v1/{id}/status مهلة';
$u2 = 'تعذر استدعاء https://api.example.com/v1/{id}/status مرفوض';
show('U1 url-brace', $u1);
show('U2 url-brace', $u2);
echo 'B3 U1/U2 merged? '.var_export(ES::normalize($u1) === ES::normalize($u2), true)."\n";

// 4) two JSON-ish cuts: first one wins
$c1 = 'بداية {"a":1} وسط {"b":2} ذيل مختلف واحد';
$c2 = 'بداية {"a":1} وسط {"b":2} ذيل مختلف اثنين';
echo 'B4 double-json merged? '.var_export(ES::normalize($c1) === ES::normalize($c2), true)."\n";

// 5) brace with newline-ish space inside: {  "k":1 }
$sp = 'عطل قبل {  "k":1 } سبب-أ';
$sp2 = 'عطل قبل {  "k":1 } سبب-ب';
echo 'B5 spaced-brace merged? '.var_export(ES::normalize($sp) === ES::normalize($sp2), true)."\n";

echo "\n=== B) M1 glued JSON ===\n";
show('M1a starts with brace', '{"a":1} فشل');
show('M1b glued mid-text', 'فشل{"a":1} السبب-أ');
$gl1 = 'فشل{"a":1} السبب-أ';
$gl2 = 'فشل{"a":1} السبب-ب';
echo 'M1b two reasons merged? '.var_export(ES::normalize($gl1) === ES::normalize($gl2), true)."\n";
echo 'M1a code-of-empty? ['.ES::normalize('{"a":1}')."]\n";

echo "\n=== C) M4 empty signature ===\n";
echo 'normalize("")=['.ES::normalize('') . "] code=".ES::code('')."\n";
echo 'normalize("⛔")=['.ES::normalize('⛔')."] code=".ES::code(ES::normalize('⛔'))."\n";
echo 'normalize("   ")=['.ES::normalize('   ')."] code=".ES::code(ES::normalize('   '))."\n";

echo "\n=== D) filename rule attacks ===\n";
show('D1 arabic-word-dot-php', 'الملف.php');
show('D2 arabic prose then .log', 'انتهى السجل.log تم');
show('D3 uppercase .PHP', 'فشل في config.PHP هنا');
show('D4 php5', 'فشل في legacy.php5 هنا');
show('D5 quoted filename', 'فشل في "app/Foo.php" هنا');
show('D6 blade merge', 'تعذر عرض dashboard.blade.php');
show('D7 blade merge2', 'تعذر عرض payment.blade.php');
echo 'D6/D7 merged? '.var_export(ES::normalize('تعذر عرض dashboard.blade.php') === ES::normalize('تعذر عرض payment.blade.php'), true)."\n";
show('D8 upload name', 'رفع مرفق 55_1023_9999_بطاقة_20261207-031009_b1a2c3d4.jpg فشل');
show('D9 upload name other', 'رفع مرفق 61_1099_1234_بطاقة_20261208-221055_99887766.png فشل');
echo 'D8/D9 merged? '.var_export(ES::normalize('رفع مرفق 55_1023_9999_بطاقة_20261207-031009_b1a2c3d4.jpg فشل') === ES::normalize('رفع مرفق 61_1099_1234_بطاقة_20261208-221055_99887766.png فشل'), true)."\n";
show('D10 js inside word', 'خطأ في javascript.txt هنا');
show('D11 md falsepositive', 'الحالة md: غير معروف');
echo 'D12 file.PHPX eaten? '.ES::normalize('فشل file.PHPX ذيل')."\n";

echo "\n=== E) date/time rule attacks ===\n";
show('E1 iso8601 date', 'انتهى في 2026-12-07T03:10:01Z السبب');
$iso1 = 'انتهى الرمز في 2026-12-07T03:10:01Z';
$iso2 = 'انتهى الرمز في 2026-12-08T04:11:59Z';
echo 'E1/E2 iso split? '.var_export(ES::normalize($iso1) === ES::normalize($iso2), true)."\n";
show('E2 http fragment', 'HTTP/1.1 404 Not Found');
show('E3 ratio', 'النسبة 12:1 في disk');
show('E4 ratio2', 'النسبة 12:34 في disk');
echo 'E3/E4 merged? '.var_export(ES::normalize('النسبة 12:1 في disk') === ES::normalize('النسبة 12:34 في disk'), true)."\n";
show('E5 version port', 'منفذ 80:8080 مغلق');
show('E6 semver colons', 'الإصدار 1.2:3.4 غير متوافق');
show('E7 ymd-his bare', 'نسخة 20261207-031009 نجحت');

echo "\n=== F) hash rule attacks ===\n";
show('F1 letters-only hex id', 'جلسة deadbeefcafe منتهية');
$f1 = 'جلسة deadbeefcafe منتهية';
$f2 = 'جلسة feedfaceb00b منتهية'; // has digits? b00b yes
$f3 = 'جلسة cafebabecafe منتهية';
echo 'F1/F3 letters-only split? '.var_export(ES::normalize($f1) === ES::normalize($f3), true)."\n";
show('F4 mixedcase a1B2c3D4e5', 'token a1B2c3D4e5 خام');
show('F5 stable word cafe1234', 'الحالة cafe1234 معروفة');
show('F6 base64-ish', 'key Xk9gHq2ZpLm4Wx7R مرفوض');
show('F7 upload suffix all-letters', 'ملف 55_9_1_بطاقة_20261207-031009_abcdefab.jpg');
show('F8 upload suffix digit', 'ملف 55_9_1_بطاقة_20261207-031009_abcde1ab.jpg');
echo 'F7/F8 merged? '.var_export(ES::normalize('ملف 55_9_1_بطاقة_20261207-031009_abcdefab.jpg') === ES::normalize('ملف 55_9_1_بطاقة_20261207-031009_abcde1ab.jpg'), true)."\n";

echo "\n=== G) scheme/path swallow ===\n";
$s1 = 'فشل اتصال http://162.158.80.178:8080/api/v1';
$s2 = 'فشل اتصال https://cdn.example.com/v1/users';
show('G1 scheme-url', $s1);
show('G2 scheme-url2', $s2);
$g3 = 'فشل اتصال http://api1.example.com/v1';
$g4 = 'fشل اتصال http://api2.example.com/v1';
echo 'G3/G4 hosts merged? '.var_export(ES::normalize('فشل اتصال http://api1.example.com/v1') === ES::normalize('فشل اتصال http://api2.example.com/v1'), true)."\n";

echo "\n=== H) ordering proof (ip vs filename) ===\n";
show('H1 ip-dot-log', 'دوران 162.158.80.178.log تم');
show('H2 file named by ip', 'رفع 111.222.333.444.log فشل');

echo "\n=== I) idempotence across all probe inputs ===\n";
$probes = [$g,$h,$t1,$t2,$u1,$c1,$sp,$gl1,'{"a":1} فشل','انتهى في 2026-12-07T03:10:01Z','جلسة deadbeefcafe','فشل اتصال http://api.example.com/v1','دوران 162.158.80.178.log تم','الملف.php','app/SupportPortalDiagnosticsFoo.php(123): ->method()','فشل cron nightly 2026-12-07 03:00:01 تعطلت المهمة',str_repeat('خطأ معروف ',60),'⛔ فشل الرفع {"blob":"'.str_repeat('ك',200),'⚠ تحذير بلا معنى'];
$bad = 0;
foreach ($probes as $i => $p) {
    $once = ES::normalize($p);
    $twice = ES::normalize($once);
    if ($once !== $twice) {
        $bad++;
        echo "NOT IDEMPOTENT #$i: [".mb_substr($once,0,60)."] vs [".mb_substr($twice,0,60)."]\n";
    }
}
echo "idempotence failures: $bad / ".count($probes)."\n";
