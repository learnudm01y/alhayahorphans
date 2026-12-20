<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RecordsManagementController;
use App\Http\Controllers\Admin\SponsorController;
use App\Services\ExportStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * عامل الطابور يبني الروابط من APP_URL، فموظف النطاق الآخر (reem.org.ps) كان يُرسَل
 * إلى نطاق لا جلسة له عليه فتظهر صفحة الدخول. رابط التحميل يجب أن يتبع نطاق الطلب.
 */
class BackgroundExportDownloadHostTest extends TestCase
{
    private const STORED_HOST = 'https://alhayahorphans.org';
    private const VISITOR_HOST = 'https://reem.org.ps';

    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $storage = sys_get_temp_dir() . '/export-host-test-' . bin2hex(random_bytes(8));
        foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
            (new Filesystem)->makeDirectory($storage . '/' . $directory, 0755, true);
        }
        $app->useStoragePath($storage);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set([
                'app.url' => self::STORED_HOST,
                'cache.default' => 'array', 'session.driver' => 'array', 'logging.default' => 'null',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function visit(string $path, array $query = []): Request
    {
        $request = Request::create(self::VISITOR_HOST . $path, 'GET', $query);
        $this->app->instance('request', $request);

        return $request;
    }

    public function test_records_export_link_follows_the_visitor_host(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);
        $file = 'all_records_20261220_101500.xlsx';
        ExportStatus::finish($key, [
            'file_name'    => $file,
            'download_url' => self::STORED_HOST . '/admin/records-management/export-records-download?file=' . $file,
        ]);

        $this->visit('/admin/records-management/export-records-status');
        $url = app(RecordsManagementController::class)->exportRecordsStatus()->getData(true)['status']['download_url'];

        $this->assertStringStartsWith(self::VISITOR_HOST . '/', $url);
        $this->assertStringContainsString('file=' . $file, $url);
    }

    public function test_sponsor_update_data_export_link_follows_the_visitor_host(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_UPDATE_DATA, 7);
        $file = 'update_data_7_20261220.xlsx';
        ExportStatus::finish($key, [
            'file_name'    => $file,
            'download_url' => self::STORED_HOST . '/admin/sponsors/export-update-data-excel/download?file=' . $file,
        ]);

        $request = $this->visit('/admin/sponsors/export-status', ['type' => ExportStatus::TYPE_UPDATE_DATA, 'sponsor_id' => 7]);
        $url = app(SponsorController::class)->exportStatus($request)->getData(true)['status']['download_url'];

        $this->assertStringStartsWith(self::VISITOR_HOST . '/', $url);
        $this->assertStringContainsString('file=' . $file, $url);
    }

    public function test_an_unfinished_export_gets_no_link(): void
    {
        $key = ExportStatus::key(ExportStatus::TYPE_RECORDS, 0);
        ExportStatus::start($key, ['total' => 6]);

        $this->visit('/admin/records-management/export-records-status');
        $status = app(RecordsManagementController::class)->exportRecordsStatus()->getData(true)['status'];

        $this->assertArrayNotHasKey('download_url', $status);
    }
}
