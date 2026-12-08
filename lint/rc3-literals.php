<?php
require "vendor/autoload.php";
use App\Support\PortalDiagnostics\ErrorSignature as S;

function show(string $label, string $raw): void {
    $n = S::normalize($raw);
    printf("%-22s | %-72s | %s\n", $label, $n, S::code($n));
}
echo "== N1 as quoted in the report (Arabic prefix kept) ==\n";
show('SyncV4', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/SyncControllerV4.php على الخادم.');
show('DeviceRegistryV4', 'تعذر تحميل /var/www/html/app/Http/Controllers/Api/DeviceRegistryControllerV4.php على الخادم.');
show('V2Donation', 'تعذر تحميل /var/www/html/app/Services/V2DonationService.php على الخادم.');
show('V3Donation', 'تعذر تحميل /var/www/html/app/Services/V3DonationService.php على الخادم.');
show('index-2.blade', 'تعذر تحميل resources/views/portal/sponsorship/index-2.blade.php على الخادم.');
show('index-3.blade', 'تعذر تحميل resources/views/portal/sponsorship/index-3.blade.php على الخادم.');
show('DonationService(no digit)', 'تعذر تحميل /var/www/html/app/Services/DonationService.php على الخادم.');
show('SponsorService(no digit)', 'تعذر تحميل /var/www/html/app/Services/SponsorService.php على الخادم.');

echo "\n== N4 line-number width split (same file) ==\n";
foreach ([12, 120, 135] as $ln) {
    show("line:$ln", 'Unexpected exit code: 1 /var/www/html/x.php:' . $ln);
}
show('placeholder', 'Unexpected exit code: 1 /var/www/html/x.php:<n>');
echo "\n== win vs linux for same failure ==\n";
show('win-path', 'خطأ في E:\\laragon\\www\\alhayahorphans55\\vendor\\autoload.php:576');
show('linux-path', 'خطأ في /var/www/html/vendor/autoload.php:576');
show('vite-win', 'Uncaught vite: Unexpected end of JSON input while parsing near "...ork\\www\\alhayahorphans55\\" in C:\\app\\vendor\\laravel\\vite\\js\\dev-server.js:14:1046');
show('vite-linux', 'Uncaught vite: Unexpected end of JSON input while parsing near "...work/www/alhayahorphans55/" in /var/www/html/vendor/laravel/vite/js/dev-server.js:14:1046');
echo "\n== dashboard/payment names (N4 recheck-2 closure) ==\n";
show('dashboard', 'PHP Compile Include: Failed opening required resources/views/portal/dashboard.blade.php (include_path=.) in C:\\app\\public\\index.php:20');
show('payment', 'PHP Compile Include: Failed opening required resources/views/portal/payment.blade.php (include_path=.) in C:\\app\\public\\index.php:20');
echo "\n== json semantic tail (N3) ==\n";
show('json-later', 'فشل الطلب {"reference":"R-A61F9F","status":422} حاول المستخدم لاحقًا.');
show('json-session', 'فشل الطلب {"reference":"R-B72A00","status":419} انتهت حصة المستفيد.');
echo "\n== iso family (N2) ==\n";
show('iso-a', '[2026-11-24T03:10:01.356867+00:00] local.ERROR: Unexpected exit code: 1 C:\\laragon\\www\\alhayahorphans55\\public\\index.php:20');
show('iso-b', '[2026-11-24T04:11:59.999999+03:00] local.ERROR: Unexpected exit code: 1 C:\\laragon\\www\\alhayahorphans55\\public\\index.php:20');
echo "\n== hash edges (N6) ==\n";
show('token-10alpha', 'الحالة deadbeefcafe رفعت خطأ');
show('token-12', 'الحالة deadbeefcafe11 رفعت خطأ');
show('cafemixed', 'الحالة cafe1234 رفعت خطأ');
show('zerosmixed', 'الحالة 0d0d0d01 رفعت خطأ');
echo "\n== url guard (legacy) ==\n";
show('url1', 'تعذر الاتصال بـ http://api1.example.com/v1 بعد 3 محاولات');
show('url2', 'تعذر الاتصال بـ http://api2.example.com/v1 بعد 3 محاولات');
