<?php
// Task 5: add the two raw diagnostic fields to the ⛔ and 💥 log lines, plus the two
// private helpers. Anchors are ASCII-only and each must occur exactly once.
$path = 'app/Http/Controllers/Users/GeneralRegistrationController.php';
$s = file_get_contents($path);

$ops = [];

// 1) warning payload: insert the two raw keys before the reference key.
$ops[] = [
    'old' => "            'reference' => \$payload['reference'],",
    'new' => "            // حقلان خامان للتشخيص الإداري فقط: لا يدخلان أي استجابة، ويبقى\n"
        ."            // reason/technical محجوبين كما هو الحال قبل إضافتهما.\n"
        ."            'identity_raw' => \$this->rawIdentityFor(\$request),\n"
        ."            'file_id_number_raw' => \$this->rawFileNumberFor(\$request),\n"
        ."            'reference' => \$payload['reference'],",
];

// 2) crash payload: replace the unvalidated file number with the two raw keys.
$ops[] = [
    'old' => "            'file_id_number' => \$request->input('file_id_number'),",
    'new' => "            'identity_raw' => \$this->rawIdentityFor(\$request),\n"
        ."            'file_id_number_raw' => \$this->rawFileNumberFor(\$request),",
];

// 3) the two helpers, right after failUnexpected().
$helpers = <<<'PHP'

    /**
     * أول هوية صالحة في الطلب، بالأوثق: المكفول، ثم الوالد/الوالدة/الأم،
     * ثم أفراد الأسرة والمتوفون الإضافيون، ثم بريد المستخدم الداخل.
     */
    private function rawIdentityFor(Request $request): ?string
    {
        foreach (['data_id_number', 'identity_number', 'identity', 'id_number'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['father_id', 'deceased_mother_id', 'mother_id', 'field_living_mother_id'] as $key) {
            $value = trim((string) $request->input($key));
            if (preg_match('/^\d{9,10}$/', $value) === 1) {
                return $value;
            }
        }

        foreach (['family_members', 'additional_deceased'] as $group) {
            foreach ((array) $request->input($group, []) as $member) {
                foreach (['person_id', 'identity_number', 'id_number'] as $key) {
                    $value = trim((string) (is_array($member) ? ($member[$key] ?? '') : ''));
                    if (preg_match('/^\d{9,10}$/', $value) === 1) {
                        return $value;
                    }
                }
            }
        }

        $email = trim((string) optional($request->user())->email);

        return preg_match('/^\d{9,10}$/', $email) === 1 ? $email : null;
    }

    /** رقم الملف إن وُجد في الطلب — للربط المباشر بسجل المكفول. */
    private function rawFileNumberFor(Request $request): ?string
    {
        foreach (['file_id_number', 'source_file_id_number', 'file_id'] as $key) {
            $value = trim((string) $request->input($key));
            if ($value !== '' && preg_match('/^[A-Za-z0-9._-]{1,20}$/', $value) === 1) {
                return $value;
            }
        }

        return null;
    }
PHP;

$ops[] = [
    'old' => "        return \$this->rejectRegistration(\$request, \$message, [], 500, \$e->getMessage(), \$reference);\n    }",
    'new' => "        return \$this->rejectRegistration(\$request, \$message, [], 500, \$e->getMessage(), \$reference);\n    }".$helpers,
];

foreach ($ops as $n => $op) {
    $hits = substr_count($s, $op['old']);
    if ($hits !== 1) {
        fwrite(STDERR, sprintf("ANCHOR %d HIT COUNT = %d (expected 1)\n", $n + 1, $hits));
        exit(1);
    }
    $s = str_replace($op['old'], $op['new'], $s);
}

file_put_contents($path, $s);
printf("controller md5=%s lines=%d\n", md5_file($path), substr_count($s, "\n") + 1);
