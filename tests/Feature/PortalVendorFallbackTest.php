<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * بوابة التسجيل تنشر ≈9.4MB من JavaScript، و≈1.4% من زياراتها تنتهي بـ
 * «ReferenceError: $ / Swal / bootstrap is not defined» لأن التنزيل يتقطّع
 * على شبكات الجوال (HTTP 499 في nginx). الاختبار هنا بنّي على النص لا على متصفح:
 * ما يُختبر هو أن بدائل الأصول موجودة، وأنها تُطلب عند الحاجة فقط، وأن لا وسوم
 * مكتبات ميتة بقيت في الصفحة.
 */
class PortalVendorFallbackTest extends TestCase
{
    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set(['logging.default' => 'null', 'cache.default' => 'array']);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** البدائل يجب أن تكون نسخة سليمة ومعروفة الإصدار، لا ملفات فارغة. */
    public function test_local_vendor_files_are_present_and_versioned(): void
    {
        $expect = [
            'js/vendor/jquery-3.7.1.min.js' => 'jQuery v3.7.1',
            'js/vendor/bootstrap.bundle-5.3.3.min.js' => 'Bootstrap v5.3.3',
            'js/vendor/sweetalert2.all.min.js' => 'sweetalert2 v11',
        ];

        foreach ($expect as $file => $needle) {
            $path = public_path($file);
            $this->assertFileExists($path, 'بديل مفقود: ' . $file);
            $this->assertGreaterThan(40000, filesize($path), 'الملف أصغر من أن يكون النسخة الكاملة: ' . $file);
            $this->assertStringContainsString($needle, substr((string) file_get_contents($path), 0, 400), 'إصدار غير متوقع في ' . $file);
        }
    }

    /** jquery-3.7.1.min.js الرسمي من code.jquery.com — تحقّق من عدم التلف أو الاستبدال. */
    public function test_jquery_fallback_matches_official_sri_hash(): void
    {
        $sri = 'sha256-' . base64_encode((string) hash('sha256', (string) file_get_contents(public_path('js/vendor/jquery-3.7.1.min.js')), true));
        $this->assertSame('sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=', $sri);
    }

    public function test_portal_page_wires_the_fallback_after_the_theme_bundles(): void
    {
        $blade = (string) file_get_contents(resource_path('views/user/generalRegistration/index.blade.php'));

        $this->assertStringContainsString('vendorFallback', $blade);
        $this->assertStringContainsString('plugins.bundle.js', $blade);

        $fallbackAt = strpos($blade, 'javascript.vendorFallback');
        $bundleAt = strpos($blade, 'global/plugins.bundle.js');
        $this->assertGreaterThan($bundleAt, $fallbackAt, 'البديل يجب أن يأتي بعد الحِزمة حتى يقيس غيابها فعلًا');
    }

    /** ما يُحمَّل فعلًا هو الوسوم وحدها: التعليق يشرح الحذف ولا يعيد المكتبة. */
    private function tagsOnly(string $blade): string
    {
        return (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $blade);
    }

    /** الحِزم التي لا تستدعيها البوابة كانت تُحمَّل في كل زيارة. */
    public function test_dead_library_tags_are_gone_from_the_portal_page(): void
    {
        $html = $this->tagsOnly((string) file_get_contents(resource_path('views/user/generalRegistration/index.blade.php')));

        foreach (['cdn.amcharts.com', 'datatables.bundle.js', 'fullcalendar.bundle.js', 'toastr.min.js', 'toastr.min.css'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, 'بقي ما لا تحتاجه البوابة: ' . $needle);
        }
    }

    /** لا خارجية في مسار القصّ: jsdelivr كان سبب «Cropper is not defined» عند انقطاعه. */
    public function test_crop_assets_come_from_this_origin(): void
    {
        $js = (string) file_get_contents(resource_path('views/user/generalRegistration/javascript/baseTapJavascript.blade.php'));
        $this->assertStringContainsString('asset("js/cropper.min.js")', $js);
        $this->assertStringContainsString('asset("css/cropper.min.css")', $js);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $js);

        foreach (['user/generalRegistration/component/deceased.blade.php',
                  'user/dashboard/component/generalRegisrationIndex.blade.php'] as $view) {
            $blade = (string) file_get_contents(resource_path('views/' . $view));
            $this->assertStringContainsString('js/vendor/sweetalert2.all.min.js', $blade, 'SweetAlert2 ما زال خارجيًا في ' . $view);
            $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/sweetalert', $blade, 'سويت أليرت ما زال خارجيًا في ' . $view);
        }
    }

    /** 2.6MB تُطلب مع كل فتح الصفحة: يجب أن تُحمَّل عند أول صورة تحتاجها فقط. */
    public function test_heavy_image_libraries_load_on_demand(): void
    {
        $cropper = (string) file_get_contents(resource_path('views/user/generalRegistration/javascript/cropper.blade.php'));

        $this->assertStringNotContainsString("<script src=\"{{ asset('js/face-api.js') }}\"></script>", $cropper);
        $this->assertStringNotContainsString("<script src=\"{{ asset('js/heic2any.min.js') }}\"></script>", $cropper);
        $this->assertStringContainsString('window.loadPortalScript = function', $cropper);
        $this->assertStringContainsString("loadPortalScript(@json(asset('js/face-api.js')))", $cropper);
        $this->assertStringContainsString("loadPortalScript(@json(asset('js/heic2any.min.js')))", $cropper);
        $this->assertMatchesRegularExpression('/browser-image-compression\.js/', $cropper, 'الضغط يبقى فوريًا: كل صورة تحتاجه');
    }

    /** أداة التشخيص نفسها كانت تموت مع jQuery، ورسائلها كانت تتعطل مع Swal. */
    public function test_error_tracker_survives_missing_jquery_and_sweetalert(): void
    {
        $tracker = (string) file_get_contents(resource_path('views/user/generalRegistration/javascript/errorTracker.blade.php'));
        $this->assertMatchesRegularExpression("/if \(typeof jQuery !== 'undefined'\) \\\$\(document\)\.ready\(/", $tracker);
        $this->assertStringNotContainsString('Swal.fire(', $tracker, 'كل حوار يجب أن يمرّ بportalAlert');

        $safe = (string) file_get_contents(resource_path('views/user/generalRegistration/javascript/safeMessage.blade.php'));
        $this->assertStringContainsString('window.portalAlert = function', $safe);
        $this->assertStringContainsString("typeof Swal !== 'undefined'", $safe);
        $this->assertStringContainsString('textContent', $safe, 'البديل يكتب نصًا آمنًا لا HTML');
    }

    /** أحداث blur/input المصطنعة في WebView تمرّر هدفًا ليس عنصرًا (E-2FC6). */
    public function test_delegated_listeners_check_the_event_target(): void
    {
        $js = (string) file_get_contents(resource_path('views/user/generalRegistration/javascript.blade.php'));
        $this->assertSame(2, substr_count($js, 'if (!(e.target instanceof Element)) return;'), 'مستمعا الهوية كلاهما يحتاج الحارس');

        $create = (string) file_get_contents(resource_path('views/user/generalRegistration/create.blade.php'));
        $this->assertStringContainsString('event.target instanceof Element && event.target.matches', $create);
    }

    /**
     * الترجمة ثم فحص الصياغة: وسم script مكسور في Blade لا يظهر إلا عند أول زيارة.
     */
    public function test_rendered_inline_scripts_are_valid_javascript(): void
    {
        $node = trim((string) shell_exec('node --version'));
        if ($node === '') {
            $this->markTestSkipped('Node غير متاح لفحص صياغة JavaScript');
        }

        $views = [
            'user/generalRegistration/javascript/vendorFallback.blade.php' => [],
            'user/generalRegistration/javascript/safeMessage.blade.php' => [],
            'user/generalRegistration/javascript/errorTracker.blade.php' => ['documentTypes' => []],
            'user/generalRegistration/javascript/cropper.blade.php' => [],
            'user/generalRegistration/javascript/baseTapJavascript.blade.php' => [],
        ];

        foreach ($views as $view => $data) {
            // الملف وحده يُدفَع إلى كومة ولا يطبع شيئًا: لا بد من @stack ليظهر المضمّن.
            $html = Blade::render(
                (string) file_get_contents(resource_path('views/' . $view))
                . "@stack('scriptsCodeUserRegistration')"
                . "@stack('UserScriptsGeneralRegistration')",
                $data
            );
            $blocks = [];
            preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#is', $html, $blocks);

            $this->assertNotEmpty($blocks[1], 'لا سكريبت مضمّن في ' . $view);
            foreach ($blocks[1] as $index => $body) {
                $file = sys_get_temp_dir() . '/portal-script-' . $index . '.js';
                file_put_contents($file, $body);
                exec('node --check ' . escapeshellarg($file) . ' 2>&1', $out, $code);
                $this->assertSame(0, $code, 'JavaScript غير صالح في ' . $view . ' block#' . $index . ": " . implode(' ', $out));
                $out = [];
                @unlink($file);
            }
        }
    }
}
