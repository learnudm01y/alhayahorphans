<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Tests\TestCase;

/**
 * أصول التلوين ملفات ثابتة في public/ تُحقن في layout الإدارة، والاختبار يقرأ النص
 * لأن ما يُلوَّن هو كلاسات يستعملها Blade وYajra معًا، فلا محلّ لاختبار متصفح هنا.
 */
class DeceasedHighlightAssetsTest extends TestCase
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

    public function test_css_defines_the_approved_tint_and_row_rules(): void
    {
        $css = file_get_contents(public_path('css/deceased-highlight.css'));
        $this->assertNotFalse($css, 'ملف التلوين غير موجود');
        foreach (['--deceased-tint: #FDE8E8', 'body .is-deceased', 'tr.is-deceased > td', '.deceased-badge', '.deceased-badge[hidden]', "\n.deceased-id {"] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_js_marks_the_row_that_carries_a_deceased_identity(): void
    {
        $js = file_get_contents(public_path('js/deceased-highlight.js'));
        $this->assertNotFalse($js, 'سكريبت الصف غير موجود');
        $this->assertStringContainsString('deceasedRowMarker', $js);
        $this->assertStringContainsString("querySelector('.deceased-id')", $js);
        $this->assertStringContainsString("classList.add('is-deceased')", $js);
    }

    public function test_admin_layout_loads_both_assets(): void
    {
        $blade = file_get_contents(resource_path('views/admin/dashboard/toolbars/index.blade.php'));
        $this->assertStringContainsString('css/deceased-highlight.css', $blade);
        $this->assertStringContainsString('js/deceased-highlight.js', $blade);
    }

    /** حزمة الجوال لا تخدم public/css، فقواعد التلوين منسوخة في admin.css للشجرتين. */
    public function test_bundle_css_defines_the_same_tint_in_both_trees(): void
    {
        foreach ($this->bundlePairs('css/admin.css') as $path) {
            $css = file_get_contents($path);
            $this->assertNotFalse($css, "الملف مفقود: {$path}");
            foreach (['--deceased-tint: #FDE8E8', 'table.data tr.is-deceased > td', '.detail-list.is-deceased', '.search-result.is-deceased', '.deceased-badge {', '.deceased-id {'] as $needle) {
                $this->assertStringContainsString($needle, $css, "ناقص في {$path}: {$needle}");
            }
            $this->assertStringNotContainsString('is_deceased', $css, 'الحزمة لا تعتمد حقل CI_DEAD_DT');
        }
    }

    public function test_bundle_helper_exposes_the_deceased_helpers(): void
    {
        foreach ($this->bundlePairs('js/crud-helper.js') as $path) {
            $js = file_get_contents($path);
            foreach (['function deceasedCell(value, row)', 'function deceasedBadge(row)', 'function deceasedRowClass(row)', 'options.rowClass(row)', 'deceasedBadge: deceasedBadge,'] as $needle) {
                $this->assertStringContainsString($needle, $js, "ناقص في {$path}: {$needle}");
            }
        }
    }

    public function test_bundle_screens_wire_the_helpers_to_identity_cells(): void
    {
        $expectations = [
            'admin/records.html' => ["key: 'data_id_number'", 'CrudHelper.deceasedCell(v, row)', 'rowClass: CrudHelper.deceasedRowClass'],
            'admin/sponsorships.html' => ['CrudHelper.deceasedRowClass(r)', 'CrudHelper.deceasedCell(r.identity_number || r.guardian_identity_number'],
            'admin/record-show.html' => ["obj.deceased_label ? ' is-deceased'", 'CrudHelper.deceasedCell(obj[k], obj)', 'CrudHelper.deceasedBadge(m)', 'CrudHelper.deceasedRowClass(m)'],
            'admin/search-records.html' => ['<div class="search-result \' + CrudHelper.deceasedRowClass(r)', 'CrudHelper.deceasedCell(idn, r)'],
            'admin/civil-registry.html' => ['CrudHelper.deceasedRowClass(r)', 'CrudHelper.deceasedCell(idn, r)'],
            'admin/duplicates.html' => ["CrudHelper.deceasedCell(r.identity_number || r.person_identity_number || '', r)"],
            'admin/user-requests.html' => ["key: 'data_id_number'", 'rowClass: CrudHelper.deceasedRowClass,'],
            'admin/attachment-audit.html' => ["key: 'identity_number'", "key: 'data_id_number'", 'rowClass: CrudHelper.deceasedRowClass,'],
            // فهرس المرفقات جدول محلي على الجهاز، فالصلة تُطلب من المسار الجديد عند الاتصال
            'admin/files.html' => ['function withDeceasedLabels(rows)', 'AdminAPI.getDeceasedLabels(ids)', "CrudHelper.deceasedCell(r.identity_number || '', r)", 'return withDeceasedLabels(rows).then(renderRows);'],
        ];

        foreach ($expectations as $file => $needles) {
            foreach ($this->bundlePairs($file) as $path) {
                $html = file_get_contents($path);
                foreach ($needles as $needle) {
                    $this->assertStringContainsString($needle, $html, "ناقص في {$path}: {$needle}");
                }
                $this->assertStringNotContainsString('is_deceased', $html);
            }
        }
    }

    /** شاشة الكفلاء تعرض بيانات جمعية لا رقم هوية: لا تلوين فيها ولاصلة بالسيرفر. */
    public function test_sponsors_screen_is_intentionally_not_tinted(): void
    {
        foreach ($this->bundlePairs('admin/sponsors.html') as $path) {
            $html = file_get_contents($path);
            $this->assertStringNotContainsString('deceased', $html, 'لا هوية في sponsors فلا وسم: ' . $path);
            $this->assertStringNotContainsString('identity_number', $html);
        }
    }

    public function test_bundle_api_exposes_the_labels_lookup_for_offline_device_tables(): void
    {
        foreach ($this->bundlePairs('js/admin-api.js') as $path) {
            $js = file_get_contents($path);
            foreach (['getDeceasedLabels: function (ids)', "'/mobile/v4/admin/deceased-labels'", '{ ids: ids || [] }'] as $needle) {
                $this->assertStringContainsString($needle, $js, "ناقص في {$path}: {$needle}");
            }
        }
    }

    /**
     * شجرة android-v4/app/src/main/assets/public نسخة يدوية لا يولّدها البناء هنا،
     * فكل انحراف يُقرأ شاشةً على الجهاز بشيفات قديمة: المقارنة بايت ببايت.
     */
    public function test_bundle_assets_mirror_is_byte_identical(): void
    {
        $files = [
            'css/admin.css', 'js/crud-helper.js', 'js/admin-api.js',
            'admin/records.html', 'admin/sponsorships.html', 'admin/record-show.html',
            'admin/files.html', 'admin/search-records.html', 'admin/civil-registry.html',
            'admin/duplicates.html', 'admin/user-requests.html', 'admin/attachment-audit.html',
        ];

        foreach ($files as $file) {
            [$source, $mirror] = $this->bundlePairs($file);
            $this->assertFileExists($mirror, 'نسخة الحزمة الأندرويد مفقودة: ' . $file);
            $this->assertSame(md5_file($source), md5_file($mirror), "النسخة القديمة في assets/public: {$file}");
        }
    }

    /** @return array{0: string, 1: string} src ثم نسخة الحزمة الأندرويد */
    private function bundlePairs(string $relative): array
    {
        return [
            base_path('mobile-app-v4/src/' . $relative),
            base_path('android-v4/app/src/main/assets/public/' . $relative),
        ];
    }
}
