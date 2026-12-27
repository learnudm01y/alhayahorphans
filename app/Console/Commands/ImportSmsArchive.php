<?php

namespace App\Console\Commands;

use App\Models\SmsLog;
use App\Models\SmsLogRecipient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportSmsArchive extends Command
{
    protected $signature = 'sms:archive-import {file : Excel archive path} {--commit : Write rows instead of dry-running}';

    protected $description = 'Import legacy SMS Excel archive rows into sms_logs';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (!is_file($path)) {
            $this->error("File not found: {$path}");
            return self::FAILURE;
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        array_shift($rows);

        $valid = 0;
        $invalid = [];
        foreach ($rows as $index => $row) {
            $excelRow = $index + 2;
            $sender = trim((string) ($row[1] ?? ''));
            $mobile = preg_replace('/\D+/', '', (string) ($row[2] ?? ''));
            $message = (string) ($row[3] ?? '');
            $date = trim((string) ($row[4] ?? ''));
            $time = trim((string) ($row[5] ?? ''));
            $dlr = trim((string) ($row[6] ?? ''));

            if ($sender === '' || $mobile === '' || $message === '' || $date === '' || $time === '') {
                $invalid[] = $excelRow;
                continue;
            }
            $valid++;
        }

        $this->info("Rows: ".count($rows)."; valid: {$valid}; invalid: ".count($invalid).".");
        if ($invalid) {
            $this->warn('Invalid Excel rows: '.implode(', ', array_slice($invalid, 0, 20)).(count($invalid) > 20 ? '...' : ''));
        }

        if (!$this->option('commit')) {
            $this->warn('Dry run only. Re-run with --commit to import.');
            return self::SUCCESS;
        }

        $imported = 0;
        DB::transaction(function () use (&$imported, $rows) {
            foreach ($rows as $index => $row) {
                $sender = trim((string) ($row[1] ?? ''));
                $mobile = preg_replace('/\D+/', '', (string) ($row[2] ?? ''));
                $message = (string) ($row[3] ?? '');
                $date = trim((string) ($row[4] ?? ''));
                $time = trim((string) ($row[5] ?? ''));
                $dlr = trim((string) ($row[6] ?? ''));
                if ($sender === '' || $mobile === '' || $message === '' || $date === '' || $time === '') {
                    continue;
                }

                $createdAt = $this->parseArchiveTimestamp($date, $time);
                $dlrStatus = strtoupper(substr(preg_replace('/\d{4}-\d{2}-\d{2}.*/', '', $dlr), 0, 20));
                $dlrAt = preg_match('/(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $dlr, $matches)
                    ? $matches[1]
                    : null;

                $archiveKey = 'ARCHIVE:'.hash('sha256', implode('|', [$index + 2, $sender, $mobile, $message, $date, $time]));
                if (SmsLog::where('request_id', substr($archiveKey, 0, 64))->exists()) {
                    continue;
                }

                $log = SmsLog::create([
                    'type' => 'excel',
                    'sender' => substr($sender, 0, 50),
                    'mobile' => substr($mobile, 0, 20),
                    'recipients' => 1,
                    'message' => $message,
                    'status' => str_starts_with(strtoupper($dlr), 'DELIVRD') ? 'sent' : 'failed',
                    'dlr_status' => $dlrStatus ?: null,
                    'dlr_at' => $dlrAt ? Carbon::parse($dlrAt) : null,
                    'request_id' => substr($archiveKey, 0, 64),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                SmsLogRecipient::create([
                    'sms_log_id' => $log->id,
                    'mobile' => substr($mobile, 0, 20),
                    'message' => $message,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
                $imported++;
            }
        });

        $this->info("Imported {$imported} archive rows.");
        return self::SUCCESS;
    }

    private function parseArchiveTimestamp(string $date, string $time)
    {
        $date = preg_replace('/\s+/', ' ', trim($date));
        $time = trim($time);
        try {
            return Carbon::parse($date.' '.$time);
        } catch (\Throwable) {
            return Carbon::now();
        }
    }
}
