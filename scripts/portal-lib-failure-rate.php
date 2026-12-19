<?php
/**
 * قياس «قبل/بعد» لمسار بوابة التسجيل — للقراءة فقط: لا يكتب ولا يقرأ قاعدة البيانات.
 *
 * كل صف في storage/logs/client_errors-*.log برسالة «is not defined» يعني أن زائرًا
 * فتح البوابة وسقطت عليها الصفحة لأن حزمة JavaScript لم تصل كاملة (شبكات الجوال
 * تقطّع التنزيل فيُسجَّل 499 في nginx). الرقم المطلق لا يعني شيئًا وحده لأن الزيارات
 * نفسها تتغيّر، لذلك تُحسب النسبة: صفوف الفشل لكل زيارة للبوابة.
 *
 * المصدران يُقرآن معًا:
 *   1) /var/log/nginx/access.log*        → زيارات «/» الناتجة 200، التنزيلات المقطوعة (499)، والميغابايت
 *      المنسوبة للبوابة وحدها بوساطة referer، لأن لوحة الإدارة تشترك في نفس الحِزم
 *   2) <app>/storage/logs/client_errors-*.log → صفوف المتصفح ورسائلها
 *
 * الاستعمال على الخادم:
 *   php scripts/portal-lib-failure-rate.php --days=14
 *   php scripts/portal-lib-failure-rate.php --days=7 --json    (للمقارنة الآلية بعد النشر)
 *   php scripts/portal-lib-failure-rate.php --app=/var/www/html/alhayahorphans --nginx=/var/log/nginx/access.log
 *
 * العمود vendor/visit هو مقياس Phase 1 وحده: صفوف «is not defined» لعولمة مكتبة
 * (jQuery/$ وbootstrap وSwal وCropper…) لا لغيرها من الأسماء مثل WebViewJavascriptBridge
 * القادم من غلاف Android ولا تمسّه البدائل المحلية.
 *
 * الأساس المقيس 2026-12-19 قبل النشر (14 يومًا، 15,713 زيارة portal 200):
 *   vendor/visit = 1.67% (263 صفًا) — lib/visit = 1.9% (298) — أعلى يوم 12-16: 1.99% على 6,982 زيارة.
 *   العولمة: bootstrap=132، $=112، WebViewJavascriptBridge=22 (ليست مكتبة بوابة)، Swal=19.
 *   زبائن حقيقيون: Chrome Android 153–159 وSafari iOS وSamsung Internet؛ بلا بوتات وبلا Capacitor WebView.
 *   الصفحة الحيّة تطلب 12.99MB من أصول نفس النطاق؛ 6.11MB منها حذفها Phase 2 أو أجّلها.
 *   nginx: لا 499 على مسارات الحِزم ولا 200 ناقص Bytes — أغلب تنزيلات الأصول لا يصل الأصل أصلًا
 *   لأن Cloudflare يخدمها من الحافة (cf-cache-status: HIT، max-age=14400)، فلا تُقرأ سبب الفشل من سجل nginx.
 */

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([^=]+)(?:=(.*))?$/', $arg, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}

$days = max(1, (int) ($opts['days'] ?? 14));
$appRoot = (string) ($opts['app'] ?? dirname(__DIR__));
$nginxPrimary = (string) ($opts['nginx'] ?? '/var/log/nginx/access.log');
$asJson = isset($opts['json']);

// الأساس الزمني: آخر $days يومًا بحسب تاريخ الخادم.
$window = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $window[gmdate('Y-m-d', time() - $i * 86400)] = true;
}

/** الأصول الثقيلة التي كانت البوابة تطلبها في كل زيارة. بعد حِمية الصفحة يجب أن تنهار أرقامها. */
$heavyAssets = [
    '/admin/assets/plugins/global/plugins.bundle.js',
    '/admin/assets/js/scripts.bundle.js',
    '/admin/assets/plugins/custom/datatables/datatables.bundle.js',
    '/admin/assets/plugins/custom/fullcalendar/fullcalendar.bundle.js',
    '/admin/assets/plugins/custom/cropper/cropper.bundle.js',
    '/js/heic2any.min.js',
    '/js/face-api.js',
];
$heavyLookup = array_fill_keys($heavyAssets, true);

$stats = [];
$monthMap = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
    'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];

$line = '/^(\S+) \S+ \S+ \[(\d{2})\/(\w{3})\/(\d{4}):(\d{2}):(\d{2}):(\d{2}) [^\]]*\] "(\S+) (\S+)[^"]*" (\d{3}) (\d+|-) "([^"]*)"/';

foreach (glob($nginxPrimary . '*') ?: [] as $file) {
    $handle = str_ends_with($file, '.gz') ? @gzopen($file, 'rb') : @fopen($file, 'rb');
    if (!$handle) {
        continue;
    }
    $read = str_ends_with($file, '.gz') ? 'gzgets' : 'fgets';
    $eof = str_ends_with($file, '.gz') ? 'gzeof' : 'feof';
    while (!$eof($handle)) {
        $raw = $read($handle);
        if (!preg_match($line, (string) $raw, $m)) {
            continue;
        }
        $date = sprintf('%04d-%02d-%02d', (int) $m[4], $monthMap[$m[3]] ?? 0, (int) $m[2]);
        if (!isset($window[$date])) {
            continue;
        }
        $method = strtoupper($m[8]);
        $path = (string) parse_url($m[9], PHP_URL_PATH);
        $status = (int) $m[10];
        $bytes = ($m[11] === '-' || $m[11] === '') ? 0 : (int) $m[11];

        if ($method === 'GET' && $path === '/' && $status === 200) {
            $stats[$date]['visits200'] = ($stats[$date]['visits200'] ?? 0) + 1;
        }
        if (isset($heavyLookup[$path])) {
            // النسبة المهمّة هي ما طلبته البوابة: referer «/» يعني صفحة التسجيل،
            // وإلا فالحاسبة تحسب طلبات لوحة الإدارة التي تشترك في نفس الحِزم.
            $referer = $m[12];
            $fromPortal = $referer !== '-' && (bool) preg_match('#^https?://[^/]+/(\?|$)#i', $referer);
            $key = $fromPortal ? 'portal' : 'other';

            $stats[$date]['assets'][$key][$path]['hits'] = ($stats[$date]['assets'][$key][$path]['hits'] ?? 0) + 1;
            $stats[$date]['assets'][$key][$path]['bytes'] = ($stats[$date]['assets'][$key][$path]['bytes'] ?? 0) + $bytes;
            if ($status === 499) {
                $stats[$date]['assets'][$key][$path]['aborts'] = ($stats[$date]['assets'][$key][$path]['aborts'] ?? 0) + 1;
                if ($fromPortal) {
                    $stats[$date]['aborts'] = ($stats[$date]['aborts'] ?? 0) + 1;
                }
            }
        }
    }
    fclose($handle);
}

/** عولمة المكتبات التي تعوّدها Phase 1: قياس تحسّن البوابة يعتمد عليها وحدها. */
$vendorGlobals = ['$', 'jQuery', 'Swal', 'bootstrap', 'Cropper', 'moment', 'heic2any', 'Select2', 'DataTables', 'faceapi', 'tf'];

/** صفوف المتصفح: «is not defined» و«Can't find variable» وجهان لعطل واحد (Safari مقابل Chrome). */
$entry = '/^\[(\d{4}-\d{2}-\d{2}) \d{2}:\d{2}:\d{2}\]\s+\w+\.(\w+):\s+(\S+)\s+(\{.*\})\s*$/';
$clientFiles = glob($appRoot . '/storage/logs/client_errors-*.log') ?: [];

foreach ($clientFiles as $file) {
    $handle = fopen($file, 'rb');
    if (!$handle) {
        continue;
    }
    while (($raw = fgets($handle)) !== false) {
        if (!preg_match($entry, $raw, $m)) {
            continue;
        }
        $date = $m[1];
        if (!isset($window[$date])) {
            continue;
        }
        $ctx = json_decode($m[4], true);
        $message = is_array($ctx) ? (string) ($ctx['message'] ?? '') : '';

        $stats[$date]['clientRows'] = ($stats[$date]['clientRows'] ?? 0) + 1;
        if (preg_match('/is not defined|Can\'t find variable|is not a function|undefined is not/u', $message)) {
            $stats[$date]['libRows'] = ($stats[$date]['libRows'] ?? 0) + 1;
            // الرسالة تصل بصيغتين: «$ is not defined» و«ReferenceError: $ is not defined»
            // و«Can't find variable: $» في Safari — لذا يُستخرج الاسم من حولها لا من أولها.
            if (preg_match('/([\w$.]+)\s+is not defined/i', $message, $g)
                || preg_match('/Can\'t find variable:\s*([\w$.]+)/i', $message, $g)) {
                $name = (string) preg_replace('/^window\./', '', $g[1]);
                $stats[$date]['globals'][$name] = ($stats[$date]['globals'][$name] ?? 0) + 1;
                if (in_array($name, $vendorGlobals, true)) {
                    $stats[$date]['vendorRows'] = ($stats[$date]['vendorRows'] ?? 0) + 1;
                }
            }
            if (is_array($ctx) && !empty($ctx['ip'])) {
                $stats[$date]['libIps'][(string) $ctx['ip']] = true;
            }
        }
        $stage = $m[3];
        $stats[$date]['stages'][$stage] = ($stats[$date]['stages'][$stage] ?? 0) + 1;
    }
    fclose($handle);
}

ksort($stats);

/** ما طلبته البوابة فعلًا لكل يوم: زيارات «/» بترميز الأصول تحت referer «/». */
function portalAssetSum(array $assets): array
{
    $mb = 0.0;
    $hits = 0;
    foreach ($assets['portal'] ?? [] as $path => $row) {
        $mb += ($row['bytes'] ?? 0) / 1048576;
        $hits += $row['hits'] ?? 0;
    }
    return ['mb' => round($mb, 1), 'hits' => $hits];
}

$rows = [];
foreach ($stats as $date => $s) {
    $visits = (int) ($s['visits200'] ?? 0);
    $lib = (int) ($s['libRows'] ?? 0);
    $assets = portalAssetSum($s['assets'] ?? []);
    $rows[$date] = [
        'date' => $date,
        'visits' => $visits,
        'clientRows' => (int) ($s['clientRows'] ?? 0),
        'libRows' => $lib,
        'vendorRows' => (int) ($s['vendorRows'] ?? 0),
        'libIps' => count($s['libIps'] ?? []),
        'failureRate' => $visits > 0 ? round($lib / $visits * 100, 2) : null,
        'vendorRate' => $visits > 0 ? round((int) ($s['vendorRows'] ?? 0) / $visits * 100, 2) : null,
        'aborts499' => (int) ($s['aborts'] ?? 0),
        'portalAssetMb' => $assets['mb'],
        'portalAssetHits' => $assets['hits'],
        'globals' => $s['globals'] ?? [],
    ];
}

$totals = ['visits' => 0, 'clientRows' => 0, 'libRows' => 0, 'vendorRows' => 0, 'libIps' => 0, 'aborts499' => 0, 'portalAssetMb' => 0, 'portalAssetHits' => 0];
$globalTotals = [];
$assetTotals = [];
$stageTotals = [];
foreach ($rows as $r) {
    foreach (['visits', 'clientRows', 'libRows', 'vendorRows', 'libIps', 'aborts499', 'portalAssetHits'] as $k) {
        $totals[$k] += $r[$k];
    }
    $totals['portalAssetMb'] += $r['portalAssetMb'];
    foreach ($r['globals'] as $g => $n) {
        $globalTotals[$g] = ($globalTotals[$g] ?? 0) + $n;
    }
}
foreach ($stats as $date => $s) {
    foreach ($s['assets']['portal'] ?? [] as $path => $row) {
        $assetTotals[$path]['hits'] = ($assetTotals[$path]['hits'] ?? 0) + ($row['hits'] ?? 0);
        $assetTotals[$path]['aborts'] = ($assetTotals[$path]['aborts'] ?? 0) + ($row['aborts'] ?? 0);
    }
    foreach ($s['stages'] ?? [] as $stage => $n) {
        $stageTotals[$stage] = ($stageTotals[$stage] ?? 0) + $n;
    }
}
arsort($stageTotals);
$totals['portalAssetMb'] = round($totals['portalAssetMb'], 1);
$totals['failureRate'] = $totals['visits'] > 0 ? round($totals['libRows'] / $totals['visits'] * 100, 2) : null;
$totals['vendorRate'] = $totals['visits'] > 0 ? round($totals['vendorRows'] / $totals['visits'] * 100, 2) : null;

if ($asJson) {
    echo json_encode([
        'generatedAt' => gmdate('c'),
        'windowDays' => $days,
        'denominator' => 'nginx GET / requests answered 200',
        'nginxLogs' => array_map('basename', glob($nginxPrimary . '*') ?: []),
        'clientLogFiles' => count($clientFiles),
        'days' => array_values($rows),
        'totals' => $totals,
        'portalAssetHits' => $assetTotals,
        'stages' => $stageTotals,
        'globals' => $globalTotals,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

if (!$rows) {
    fwrite(STDERR, "لا بيانات في النافذة: تحقق من --nginx و--app ومن أن الملفات تغطي آخر {$days} يومًا.\n");
    exit(1);
}

printf("%-11s %8s %11s %9s %8s %8s %11s %7s %10s\n", 'date', 'visits', 'clientRows', 'libRows', 'vendor', 'lib/visit', 'vendor/visit', '499', 'portalMB');
foreach ($rows as $r) {
    printf(
        "%-11s %8d %11d %9d %8d %8s %11s %7d %10.1f\n",
        $r['date'],
        $r['visits'],
        $r['clientRows'],
        $r['libRows'],
        $r['vendorRows'],
        $r['failureRate'] === null ? 'n/a' : $r['failureRate'] . '%',
        $r['vendorRate'] === null ? 'n/a' : $r['vendorRate'] . '%',
        $r['aborts499'],
        $r['portalAssetMb']
    );
}
printf(
    "%-11s %8d %11d %9d %8d %8s %11s %7d %10.1f\n\n",
    'TOTAL',
    $totals['visits'],
    $totals['clientRows'],
    $totals['libRows'],
    $totals['vendorRows'],
    $totals['failureRate'] === null ? 'n/a' : $totals['failureRate'] . '%',
    $totals['vendorRate'] === null ? 'n/a' : $totals['vendorRate'] . '%',
    $totals['aborts499'],
    $totals['portalAssetMb']
);

if ($assetTotals) {
    arsort($assetTotals);
    echo "أصول ثقيلة طلبتها البوابة (آخر {$days} يومًا، referer = /):\n";
    foreach ($assetTotals as $path => $row) {
        printf("  %-64s hits=%-7d 499=%d\n", $path, $row['hits'], $row['aborts']);
    }
    echo "\n";
}
if ($globalTotals) {
    arsort($globalTotals);
    echo 'العولمة المفقودة: ';
    foreach ($globalTotals as $g => $n) {
        echo $g . '=' . $n . '  ';
    }
    echo "\n";
}
if ($stageTotals) {
    echo 'مراحل صفوف المتصفح: ';
    $shown = 0;
    foreach ($stageTotals as $stage => $n) {
        echo $stage . '=' . $n . '  ';
        if (++$shown >= 8) {
            break;
        }
    }
    echo "\n";
}
echo "\nالمقارنة: سجّل هذا الخرج قبل النشر (--json > portal-before.json) ثم أعد تشغيله بعد النشر وقارن lib/visit وportalMB لكل يوم.\n";

