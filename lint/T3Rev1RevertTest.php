<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use T3Rev1\ErrorCatalog;
use Tests\TestCase;

final class T3Rev1RevertTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $v = getenv('T3REV1_VARIANT') ?: 'real';
        require_once __DIR__ . '/t3rev1-var/' . $v . '.php';
        if (!class_exists('T3Rev1\\ErrorCatalog', false)) {
            class_alias('T3Rev1\\Var\\' . ucfirst($v), 'T3Rev1\\ErrorCatalog');
        }
    }

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__) . '/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
            $connections = array_fill_keys(array_keys($app['config']->get('database.connections', [])), $sqlite);
            $connections['sqlite'] = $sqlite;
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => $connections,
                'cache.default' => 'array',
                'session.driver' => 'array',
                'logging.default' => 'null',
                'queue.default' => 'sync',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
    /** عيّنات حرفية من لوغ الإنتاج بتاريخ 2026-12-06/07. */
    public static function prodSamples(): array
    {
        return [
            ['⛔ رفض التسجيل العام {"reference":"R-A61F9F","status":422}', 'portal', 'يمنع المستخدم', 'refusal'],
            ['💥 عطل أثناء التسجيل العام {"reference":"R-11AABB"}', 'portal', 'حرج', 'crash'],
            ['⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings', 'portal', 'تنبيه أعمال', 'attachment_skipped'],
            ['⚠️ مرفقات لم تُحفظ في الطلب', 'portal', 'حرج', 'attachments_lost'],
            ['MISSING_REQUIRED_ATTACHMENTS', 'portal', 'يمنع المستخدم', 'missing_docs'],
            ['client:cropper-callback-error {"message":"__cancel__"}', 'browser', 'ضجيج', 'cropper_cancel'],
            ['client:cropper-callback-error', 'browser', 'يمنع المستخدم', 'cropper_failed'],
            ['client:image-processing-timeout', 'browser', 'يمنع المستخدم', 'image_timeout'],
            ['client:upload-chunk', 'browser', 'يمنع المستخدم', 'upload_chunk'],
            ['UPDATE_ATTACHMENT_CHUNK_FAILED', 'portal', 'حرج', 'update_chunk'],
            ['NO APPROVED BANK ACCOUNT FOUND', 'portal', 'تنبيه أعمال', 'no_bank'],
            ['AUTO_LOGIN_FAILED', 'portal', 'يمنع المستخدم', 'auto_login'],
            ['RCLONE_UPLOAD_FAILED', 'workers', 'حرج', 'drive_upload'],
            ['PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image()', 'server', 'ضجيج', 'deprecated'],
            ['⚠️ تعذر إكمال رفع الملف — انقطع الاتصال', 'portal', 'حرج', 'update_chunk_alt'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prodSamples')]
    public function test_real_prod_lines_map_to_catalog(string $message, string $source, string $severity, string $needle): void
    {
        $described = ErrorCatalog::describe($message, 'WARNING', $source);

        $this->assertTrue($described['known'], $needle.' غير مصنّف');
        $this->assertSame($severity, $described['severity'], $needle);
        $this->assertNotSame('', $described['title'], $needle);
        $this->assertNotSame('', $described['action'], $needle);
    }

    public function test_uncatalogued_error_still_surfaces_with_own_code(): void
    {
        $described = ErrorCatalog::describe('توقيع لم نره قط 42', 'ERROR', 'portal');

        $this->assertFalse($described['known']);
        $this->assertSame('حرج', $described['severity'], 'مستوى ERROR يجب أن يبقى ظاهرًا');
        $this->assertSame('portal', $described['family']);
        $this->assertStringContainsString('توقيع لم نره قط', $described['title']);
    }

    public function test_no_catalog_pattern_is_ill_formed_or_matches_everything(): void
    {
        foreach (ErrorCatalog::entries() as $row) {
            $pattern = $row['pattern'];
            $warning = null;
            set_error_handler(static function (int $no, string $msg) use (&$warning): bool {
                $warning = $msg;

                return true;
            });
            $empty = @preg_match($pattern, '');
            $random = @preg_match($pattern, 'توقيع لم نره قط 42');
            restore_error_handler();

            $this->assertNull($warning, 'تحذير أثناء تصريف النمط: '.$pattern);
            $this->assertSame(0, $empty, 'نمط بفرع بديل فارغ يطابق كل شيء: '.$pattern);
            $this->assertSame(0, $random, 'نمط يبتلع سطرًا عشوائيًا: '.$pattern);
        }
    }

    public function test_a_raw_error_line_is_not_hijacked_by_a_level_pattern(): void
    {
        $raw = '[2026-12-08 03:10:01] production.ERROR: شيء غريب لم يُصنَّف';
        $described = ErrorCatalog::describe($raw, 'ERROR', 'server');

        $this->assertFalse($described['known'], 'قاعدة مستوى ابتلعت سطرًا غير مصنّف');
        $this->assertSame('حرج', $described['severity']);
        $this->assertSame('server', $described['family']);
        $this->assertSame('غير مصنّف بعد — أضِفه إلى الكتالوج إن تكرر.', $described['cause']);
    }
}
