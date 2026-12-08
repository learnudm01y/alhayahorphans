<?php
// Task 3 fix round 2 tests: per-row winner pinning (kills greedy-swallow mutations),
// the benign branch, the removed dead pattern, the closed vocabulary, and level casing.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$s = file_get_contents($path);

if (strpos($s, 'test_every_catalog_row_wins_on_its_own_sample') !== false) {
    echo "ALREADY PRESENT\n";
    exit(0);
}

$block = <<<'PHP'

    /**
     * عيّنة لكل صفّ: يجب أن يفوز بها صفّها، لا صفّ أسبق يبتلعها.
     * هذه هي الشبكة التي لا يراها حارس «لا يطابق كل شيء».
     */
    public static function catalogRowSamples(): array
    {
        return [
            [1, '[2026-12-07 03:00:01] production.WARNING: ⛔ رفض التسجيل العام {"reference":"R-A1B2C3","status":422}'],
            [2, '[2026-12-07 03:00:02] production.ERROR: 💥 عطل أثناء التسجيل العام {"reference":"R-D4E5F6"}'],
            [3, '⚠️ مرفق لم يُحفظ — سيُعاد للمستخدم في warnings'],
            [4, '⚠️ مرفقات لم تُحفظ في الطلب'],
            [5, '[2026-12-07 03:05:01] production.ERROR: MISSING_REQUIRED_ATTACHMENTS {"missing":["id_card"]}'],
            [6, 'client:upload-chunk {"message":"تعذر تجهيز مجلد الرفع","chunk":"1/9"}'],
            [7, 'أجزاء ناقصة، أعد المحاولة'],
            [8, 'تعذر إكمال الرفع المجزأ'],
            [9, 'UPDATE_ATTACHMENT_CHUNK_FAILED {"chunk":3}'],
            [10, '[2026-12-07 03:24:00] production.ERROR: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED {"sponsor_id":3,"fields_count":0}'],
            [11, '[2026-12-07 03:24:01] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}'],
            [12, '[2026-12-07 03:10:01] production.WARNING: NO APPROVED BANK ACCOUNT FOUND {"sponsorship_id":771}'],
            [13, '[2026-12-07 03:11:01] production.WARNING: AUTO_LOGIN_FAILED {"user_id":251}'],
            [14, '[2026-12-07 04:00:01] production.ERROR: SPONSORSHIP NOT FOUND {"identity":"470107871"}'],
            [15, 'client:cropper-callback-error {"reason":"__cancel__"}'],
            [16, 'client:cropper-callback-error {"reason":"timeout"}'],
            [17, 'client:image-processing-timeout {"message":"Image processing timed out after 2 minutes"}'],
            [18, 'client:upload-chunk {"message":"فشل جزء من رفع مجزأ","status":409}'],
            [19, 'client:window_error {"message":"Cannot read x"}'],
            [20, '[2026-12-07 03:19:11] production.ERROR: RCLONE_EXECUTION_ERROR {"stderr":"token expired"}'],
            [21, '[2026-12-07 03:20:01] production.ERROR: RCLONE_TIMEOUT {"file":"id.jpg","secs":300}'],
            [22, '[2026-12-07 03:21:01] production.ERROR: Illuminate\Queue\MaxAttemptsExceededException: App\Jobs\Sync2Drive has been attempted too many times.'],
            [23, '[2026-12-07 03:22:01] production.WARNING: TEMP_UPLOAD_SWEEP_FAILED {"exception":"UnexpectedValueException"}'],
            [24, '[07-Dec-2026 03:22:40] PHP Deprecated:  Yajra\DataTables\Html\HtmlBuilder::image(): Implicitly marking parameter as nullable is deprecated'],
            [25, 'PHP Warning:  fopen(/var/www/html/alhayahorphans/storage/logs/x.log): Failed to open stream: Permission denied'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('catalogRowSamples')]
    public function test_every_catalog_row_wins_on_its_own_sample(int $want, string $line): void
    {
        $rows = ErrorCatalog::entries();
        $this->assertArrayHasKey($want - 1, $rows, 'رقم صفّ خارج الكتالوج: '.$want);
        $described = ErrorCatalog::describe($line, 'ERROR', 'portal');

        $this->assertTrue($described['known'], 'السطر لم يُصنَّف: '.$line);
        $this->assertSame($rows[$want - 1]['title'], $described['title'], 'صفّ أسبق ابتلع العيّنة: '.$line);
    }

    public function test_the_benign_no_fields_branch_is_not_reported_as_blocking(): void
    {
        $line = '[2026-12-07 03:24:01] production.WARNING: UPDATE_SPONSORSHIP_NO_FIELDS_RECEIVED_SPONSOR_HAS_NONE {"sponsor_id":3,"fields_count":0}';
        $described = ErrorCatalog::describe($line, 'WARNING', 'portal');

        $this->assertTrue($described['known']);
        $this->assertSame('ضجيج', $described['severity']);
    }

    public function test_a_pattern_without_an_emitter_cannot_win(): void
    {
        $line = '[2026-12-07 03:21:01] production.ERROR: QUEUE JOB FAILED {"job":"App\Jobs\Sync2Drive","attempts":3}';
        $described = ErrorCatalog::describe($line, 'ERROR', 'workers');

        $this->assertFalse($described['known'], 'نمط بلا مُصدِر ما زال يفوز');
    }

    public function test_catalog_vocabulary_is_closed_and_titles_are_unique(): void
    {
        $rows = ErrorCatalog::entries();
        $this->assertCount(25, $rows);

        $titles = [];
        foreach ($rows as $row) {
            $this->assertContains($row['family'], ['portal', 'browser', 'workers', 'server']);
            $this->assertContains($row['severity'], ErrorCatalog::SEVERITIES);
            $titles[] = $row['title'];
        }

        $this->assertSame(count($titles), count(array_unique($titles)), 'عنوانان متطابقان يدمجان حادثتين');
    }

    public function test_describe_normalizes_the_level_case(): void
    {
        $line = 'توقيع لم نره قط 42';

        $this->assertSame('حرج', ErrorCatalog::describe($line, 'error', 'server')['severity']);
        $this->assertSame('حرج', ErrorCatalog::describe($line, 'critical', 'server')['severity']);
        $this->assertSame('تنبيه أعمال', ErrorCatalog::describe($line, 'warning', 'server')['severity']);
    }
PHP;

$end = strrpos($s, "\n}");
if ($end === false) {
    fwrite(STDERR, "CLASS CLOSING BRACE NOT FOUND\n");
    exit(1);
}
$s = substr($s, 0, $end).$block.substr($s, $end);

file_put_contents($path, $s);
printf("test file md5=%s lines=%d\n", md5_file($path), substr_count($s, "\n") + 1);
