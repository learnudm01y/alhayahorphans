<?php
// Task 5 tests. Ruling R-T5a: the brief's technical string ('Unknown column data_id_number')
// contains no 9+ digit run, so maskTechnical() could never emit '[رقم محجوب]' and the
// masking assertion would fail for the wrong reason. The technical text now carries the
// identity, which is exactly the case the mask exists for.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$s = file_get_contents($path);

if (strpos($s, 'test_rejection_line_logs_raw_identity') !== false) {
    echo "ALREADY PRESENT\n";
    exit(0);
}

$anchor = "use Illuminate\\Contracts\\Console\\Kernel;\n";
if (substr_count($s, $anchor) !== 1) {
    fwrite(STDERR, "IMPORT ANCHOR MISSING\n");
    exit(1);
}
$s = str_replace($anchor, "use Illuminate\\Contracts\\Console\\Kernel;\nuse Illuminate\\Http\\Request;\n", $s);

$block = <<<'PHP'

    public function test_rejection_line_logs_raw_identity_while_user_message_stays_masked(): void
    {
        $sink = $this->isolatedStorage.'/logs/diag-sink.log';
        config([
            'logging.default' => 'diagsink',
            'logging.channels.diagsink' => ['driver' => 'single', 'path' => $sink, 'level' => 'debug'],
        ]);
        app('log')->forgetChannel('diagsink');

        $request = Request::create('/user/general-registration', 'POST', [
            'file_id_number' => '004048',
            'data_id_number' => '470545310',
            'family_members' => [['person_id' => '445952609']],
        ]);
        $controller = new \App\Http\Controllers\Users\GeneralRegistrationController;
        $method = new \ReflectionMethod($controller, 'rejectRegistration');
        $method->setAccessible(true);
        $response = $method->invoke(
            $controller,
            $request,
            'لم يتم حفظ الطلب: يرجى تصحيح الحقول التالية (2).',
            [],
            422,
            'Unknown column data_id_number for 470545310'
        );

        $logged = (string) file_get_contents($sink);
        $this->assertStringContainsString('"identity_raw":"470545310"', $logged);
        $this->assertStringContainsString('"file_id_number_raw":"004048"', $logged);
        $this->assertStringContainsString('[رقم محجوب]', $logged, 'reason/technical يبقيان محجوبين');
        $this->assertStringNotContainsString('470545310', (string) $response->getContent());
    }

    public function test_nested_identity_is_used_when_top_level_is_absent(): void
    {
        $controller = new \App\Http\Controllers\Users\GeneralRegistrationController;
        $method = new \ReflectionMethod($controller, 'rawIdentityFor');
        $method->setAccessible(true);

        $request = Request::create('/', 'POST', ['family_members' => [['person_id' => ''], ['person_id' => '445881477']]]);
        $this->assertSame('445881477', $method->invoke($controller, $request));

        $empty = Request::create('/', 'POST', []);
        $this->assertNull($method->invoke($controller, $empty));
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
