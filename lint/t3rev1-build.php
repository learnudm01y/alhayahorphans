<?php
// Task-3 review round 1: build isolated mutant copies of ErrorCatalog + a scratch PHPUnit
// mirror of the four catalog tests. Never writes to the deliverable or the plan.

$src = (string) file_get_contents(__DIR__ . '/../app/Support/PortalDiagnostics/ErrorCatalog.php');
$test = (string) file_get_contents(__DIR__ . '/../tests/Feature/PortalDiagnosticsTest.php');

$outDir = __DIR__ . '/t3rev1-var';
@mkdir($outDir, 0777, true);

$E1bad = "'#تعذر إكمال رفع الملف#u|UPDATE_ATTACHMENT_CHUNK_FAILED'";
$E1good = "'#تعذر إكمال رفع الملف|UPDATE_ATTACHMENT_CHUNK_FAILED#u'";
$E2bad = "'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR|#'";
$E2good = "'#RCLONE_UPLOAD_FAILED|RCLONE_EXECUTION_ERROR#'";
$E3bad = "'#QUEUE JOB FAILED|production\\.ERROR#'";
$E3good = "'#QUEUE JOB FAILED#'";

$variants = [
    'real' => [],
    'revE1' => [[$E1good, $E1bad]],
    'revE2' => [[$E2good, $E2bad]],
    'revE3' => [[$E3good, $E3bad]],
    'allReverted' => [[$E1good, $E1bad], [$E2good, $E2bad], [$E3good, $E3bad]],
    // mutation M1: empty alternation injected into a row that has none (row 5)
    'mutEmptyAlt' => [["'#MISSING_REQUIRED_ATTACHMENTS#'", "'#MISSING_REQUIRED_ATTACHMENTS|#'"]],
    // mutation M2: greedy-but-not-universal alternation injected into row 17
    'mutGreedyClient' => [["'#client:upload-chunk#'", "'#client:#'"]],
    // mutation M3: severity label outside SEVERITIES (row 21)
    'mutNewSeverity' => [["'#QUEUE JOB FAILED#', 'workers', 'حرج'", "'#QUEUE JOB FAILED#', 'workers', 'تحذير'"]],
    // mutation M4: family label outside the four-tab vocabulary (row 22)
    'mutNewFamily' => [["'#TEMP_UPLOAD_SWEEP_FAILED#', 'workers'", "'#TEMP_UPLOAD_SWEEP_FAILED#', 'queue'"]],
];

foreach ($variants as $name => $edits) {
    $code = $src;
    foreach ($edits as [$from, $to]) {
        $hits = substr_count($code, $from);
        if ($hits !== 1) {
            fwrite(STDERR, "ABORT $name: needle found $hits times: $from\n");
            exit(1);
        }
        $code = str_replace($from, $to, $code);
    }
    $code = str_replace('namespace App\\Support\\PortalDiagnostics;', 'namespace T3Rev1\\Var;', $code);
    $code = str_replace('final class ErrorCatalog', 'final class ' . ucfirst($name), $code);
    file_put_contents($outDir . '/' . $name . '.php', $code);
    printf("variant %-16s md5 %s\n", $name, md5($code));
}

// ---- scratch test: byte-identical bodies of the four catalog tests, run against a chosen variant
$start = strpos($test, "    /** عيّنات حرفية من لوغ الإنتاج");
$end = strrpos($test, "}");
if ($start === false || $end === false) {
    fwrite(STDERR, "ABORT: provider/test block not located in the deliverable test file\n");
    exit(1);
}
$block = substr($test, $start, $end - $start);

$scratch = <<<'PHP'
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

PHP;
$scratch .= $block . "}\n";
file_put_contents(__DIR__ . '/t3rev1-revertTest.php', $scratch);
printf("scratch test written: %d bytes, block %d bytes\n", strlen($scratch), strlen($block));
