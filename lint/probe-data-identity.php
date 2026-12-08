<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$row = DB::table('data')
    ->whereNotNull('data_id_number')
    ->where('data_id_number', '>', 0)
    ->orderBy('id')
    ->first(['id', 'file_id_number', 'data_id_number', 'data_first_name', 'data_father_name', 'data_grand_father_name', 'data_family_name']);

echo json_encode($row, JSON_UNESCAPED_UNICODE) . PHP_EOL;
