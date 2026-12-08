<?php
// Task 4: append the three IdentityResolver tests + their schema helper to the shared
// PHPUnit class, and add the imports they need.
$path = 'tests/Feature/PortalDiagnosticsTest.php';
$s = file_get_contents($path);

if (strpos($s, 'test_identity_ladder_prefers_log_identity') !== false) {
    echo "ALREADY PRESENT\n";
    exit(0);
}

$imports = [
    "use App\\Support\\PortalDiagnostics\\LogTailer;\n"
        => "use App\\Support\\PortalDiagnostics\\IdentityResolver;\nuse App\\Support\\PortalDiagnostics\\LogTailer;\n",
    "use Illuminate\\Foundation\\Bootstrap\\LoadConfiguration;\n"
        => "use Illuminate\\Foundation\\Bootstrap\\LoadConfiguration;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n",
];
foreach ($imports as $old => $new) {
    if (strpos($s, $old) === false) {
        fwrite(STDERR, "IMPORT ANCHOR MISSING: ".$old);
        exit(1);
    }
    $s = str_replace($old, $new, $s);
}

$block = <<<'PHP'

    public function test_identity_ladder_prefers_log_identity_then_user_then_sponsorship_then_file(): void
    {
        $this->createIdentitySchema();
        DB::table('users')->insert(['id' => 5792, 'name' => 'مستخدم البوابة', 'email' => '470545310']);
        DB::table('sponsorships')->insert(['id' => 771, 'identity_number' => '445952609', 'orphan_name' => 'خالد محمد']);
        DB::table('data')->insert([
            'file_id_number' => '004048', 'data_id_number' => '445881477',
            'data_first_name' => 'سارة', 'data_father_name' => 'أحمد',
            'data_grand_father_name' => 'محمود', 'data_family_name' => 'العلي',
        ]);
        $resolver = new IdentityResolver;
        $resolver->collect([
            ['context' => ['identity_raw' => '470107871']],
            ['context' => ['userId' => 5792]],
            ['context' => ['sponsorship_id' => 771]],
            ['context' => ['file_id_number' => '004048']],
        ]);
        $resolver->load();

        $this->assertSame('log', $resolver->resolve(['identity_raw' => '470107871'])['source']);
        $this->assertSame('470107871', $resolver->resolve(['identity_raw' => '470107871'])['identity']);
        $this->assertSame('470545310', $resolver->resolve(['userId' => 5792])['identity']);
        $this->assertSame('user_id', $resolver->resolve(['userId' => 5792])['source']);
        $this->assertSame('445952609', $resolver->resolve(['sponsorship_id' => 771])['identity']);
        $this->assertSame('خالد محمد', $resolver->resolve(['sponsorship_id' => 771])['name']);
        $this->assertSame('سارة أحمد محمود العلي', $resolver->resolve(['file_id_number' => '004048'])['name']);
        $this->assertSame('445881477', $resolver->resolve(['file_id_number' => '004048'])['identity']);
        $this->assertSame('file_id', $resolver->resolve(['file_id_number' => '004048'])['source']);
    }

    public function test_masked_values_never_leak_and_unknown_is_explicit(): void
    {
        $this->createIdentitySchema();
        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['person_identity_masked' => '*****y_0', 'identity_number' => '******921']]]);
        $resolver->load();
        $resolved = $resolver->resolve(['person_identity_masked' => '*****y_0', 'identity_number' => '******921']);

        $this->assertSame('unknown', $resolved['source']);
        $this->assertNull($resolved['identity']);
        $this->assertStringNotContainsString('*', (string) $resolved['name']);
    }

    public function test_missing_tables_degrade_to_unknown_instead_of_throwing(): void
    {
        // لا جداول إطلاقًا: انحراف مخطط الإنتاج يجب ألا يكسر الصفحة.
        $resolver = new IdentityResolver;
        $resolver->collect([['context' => ['userId' => 1, 'sponsorship_id' => 2, 'file_id_number' => '9']]]);
        $resolver->load();

        $this->assertSame('unknown', $resolver->resolve(['userId' => 1])['source']);
    }

    private function createIdentitySchema(): void
    {
        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
        });
        Schema::create('sponsorships', function ($table) {
            $table->increments('id');
            $table->string('identity_number')->nullable();
            $table->string('orphan_name')->nullable();
        });
        Schema::create('data', function ($table) {
            $table->increments('id');
            $table->string('file_id_number')->nullable();
            $table->string('data_id_number')->nullable();
            $table->string('data_first_name')->nullable();
            $table->string('data_father_name')->nullable();
            $table->string('data_grand_father_name')->nullable();
            $table->string('data_family_name')->nullable();
        });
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
