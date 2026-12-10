## Logging System Overview

The AlHayah Orphans platform uses Laravel's built-in logging subsystem, backed by **Monolog**. The backend (PHP/Laravel) writes structured logs to files via dedicated channels, while the Android native clients rely on `adb logcat` to capture runtime output from Activity, Java plugin, JavaScript bridge, and Chromium engine.

## Backend (Laravel / PHP)

### Framework and initialization
- Default channel: `LOG_CHANNEL=stack` (env), whose default target is the `single` channel.
- Deprecation warnings go to `null` by default (`LOG_DEPRECATIONS_CHANNEL`).

### Channel design in `config/logging.php`
The file defines several channels grouped by purpose:

| Channel | Driver | Purpose / Notes |
|---|---|---|
| `stack` | stack | Fan-out; currently fans out only to `single`. |
| `single` | single | Writes to `storage/logs/laravel.log`; level from `LOG_LEVEL`, placeholder replacement enabled. |
| `daily` | daily | Same path as `single`, 14-day retention; also level from `LOG_LEVEL`. |
| `face_check` | daily | `storage/logs/face_check.log`; level from `FACE_LOG_LEVEL`; 30-day retention; comments indicate it holds face-check diagnostics (server + browser reports). |
| `client_errors` | daily | `storage/logs/client_errors.log`; level from `CLIENT_LOG_LEVEL`; 14-day retention; used for larger client-side diagnosis dumps (crop/upload failures). |
| `slack` | slack | `LOG_SLACK_WEBHOOK_URL`; level `critical`; username `Laravel Log`, emoji `:boom:`. |
| `papertrail` | monolog (SyslogUdpHandler) | `PAPERTRAIL_URL` / `PAPERTRAIL_PORT`; applies `PsrLogMessageProcessor`. |
| `stderr` | monolog (StreamHandler → `php://stderr`) | Applies `PsrLogMessageProcessor` and a formatter via `LOG_STDERR_FORMATTER`. |
| `syslog` | syslog | Facility `LOG_USER`. |
| `errorlog` | errorlog | Level driven by `LOG_LEVEL`. |
| `null` | monolog (NullHandler) | No-op sink used for disabling channels (e.g. deprecations). |
| `emergency` | — | Fallback to `storage/logs/laravel.log`. |

All channels that write to files set `replace_placeholders => true`, so Laravel's `\Illuminate\\Support\\Facades::Log::info("... {name} ...", ['name' => 'x'])` style placeholders are resolved at write time.

### Where logs are emitted
Across `app/`, logging is invoked mainly through the `Log` facade (~1826 occurrences across ~135 files, including controllers, services, jobs, commands, helpers, observers, middleware, and exports). There is no single central logger wrapper — usage is spread throughout the application code.

Notable areas using logging heavily: controller actions (upload, registration, search, duplicate management), streaming export classes, backup/restore commands, WhatsApp integration services, face scanning/verification/embedding services, DesktopSync credentials/conflict services, and background jobs (Google Drive upload, bulk export, portrait PDF generation).

### Specialized diagnostic logger
There is an explicit service class `app/Services/V4/AuditLoggerV4.php` which performs sensitive-field-aware create/update/blocked_sensitive operations and a history query for `ConflictDetectionServiceV4`, writing into the `record_audit_log_v4` table (created by migration `database/migrations/2026_09_23_000003_create_record_audit_log_v4_table.php`).

### Environments covered in config
Beyond the local `storage/logs/` file sinks, the config anticipates remote/syslog destinations via `slack`, `papertrail`, `stderr`, `syslog`, and `errorlog` channels — each controlled purely through env variables.

## Android Client Logging

Android clients (present under `android/`, `android-v2/`, `android-v3/`, `android-v4/`) do not ship a standalone Android logging framework in this repo snapshot. Instead, diagnosis is achieved through the captured scripts and documentation:

- `android/LOGGING_README.md` documents the supported capture flow: connect device via USB, enable debug mode, install the APK, then run one of the provided scripts.
- Scripts referenced include `START_LOGGING.ps1`, `START_LOGGING.bat`, and `START_LOGGING.txt` (a manual command reference). The README says PowerShell (`START_LOGGING.ps1`) is preferred because it colors the output and auto-saves with a timestamped filename (`aso_app_logs_YYYY-MM-DD_HH-MM-SS.txt` in the script directory).

The documented filter pattern selects specific sources:
- Components: `MainActivity:E`, `UploadServicePlugin:E`, `AutoUploadApp:E`, `UploadTaskScheduler:E`, `BackgroundUploadWorker:E`, `UploadDatabaseHelper:E`, `UploadBootReceiver:E`, plus `chromium:I` for JS bridge output.
- Format: `adb logcat -v threadtime …`.
- Reset buffer: `adb logcat -c` before capture.

Example recorded log entries show a convention of prefixing lines with severity markers and step numbers (for example `[1/6]`, `🔥🔥🔥 APPLICATION STARTING`, `✅ UPLOAD SUCCESS ✅✅✅`, `❌❌❌ ERROR OCCURRED ❌❌❌`), flowing from JavaScript (`photography.html` / `sync-service.js`) through `JavaScriptBridgeV4` into Java (`UploadServicePlugin.addFileToQueue`) and back.

Key observation: there is no `StartLogging*` file present in the repository tree searched (the glob returned none), so the scripts themselves appear to be maintained outside version control or are excluded from the snapshot; only the README documenting them survives here.

## Conventions and Constraints Observed

- **Channel selection**: production-like deployments switch behavior via env (`LOG_CHANNEL`, `LOG_LEVEL`, `FACE_LOG_LEVEL`, `CLIENT_LOG_LEVEL`, `LOG_SLACK_WEBHOOK_URL`, `PAPERTRAIL_*`, `LOG_STDERR_FORMATTER`) rather than editing the config file.
- **Retention policy per domain**: file channels use 14 days (`daily`, `client_errors`) versus 30 days (`face_check`); large client diagnostic dumps get a shorter retention explicitly commented as being "larger than business logs".
- **Placeholder replacement**: all file-based channels enable `replace_placeholders => true`, making associative-array contextual fields safe to use in messages.
- **Structured processors**: `papertrail` and `stderr` channels opt into `PsrLogMessageProcessor`; `slack` does not.
- **Stack fan-out**: `stack` is configured to pipe only into `single`; adding/removing targets requires changing `config/logging.php`.
- **Frontend/Android**: logging on mobile devices is performed externally via `adb logcat` filters, with the documented source set as the canonical capture scope.
- **Usage is ad-hoc**: there is no single application-level logger abstraction wrapping `Log` everywhere — logging statements are scattered across controllers, services, jobs, and helpers.

## Key Files

- `config/logging.php` — monolog channel definitions, drivers, levels, and processors.
- `android/LOGGING_README.md` — adb logcat capture guide and source filter contract for Android clients.
- `android/LOGS.bat`, `android/START_LOGGING.bat`, `android/START_LOGGING.txt` — companion batch/manual entries for Android log collection (also mirrored in `android-v2`, `android-v3`, `android-v4`).
- `app/Services/V4/AuditLoggerV4.php` — v4-oriented audit logging helper writing to `record_audit_log_v4` (sensitive-field-aware create/update/`blocked_sensitive` operations, history query for `ConflictDetectionServiceV4`).
- `database/migrations/2026_09_23_000003_create_record_audit_log_v4_table.php` — schema backing the v4 audit log entries written by `AuditLoggerV4`.
- `app/Console/Kernel.php` — console entry point where scheduled jobs may emit logs.
- `public/php-diagnostic.php` — diagnostic page surface associated with frontend log collection.