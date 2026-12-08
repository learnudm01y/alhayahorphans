<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;

$user = User::where('email', 'diag-verify@local.test')->first();

if ($user === null) {
    echo "no temp user\n";
    exit;
}

$user->tokens()->delete();
$user->delete();

echo 'deleted=' . (User::where('email', 'diag-verify@local.test')->exists() ? 'no' : 'yes') . PHP_EOL;
