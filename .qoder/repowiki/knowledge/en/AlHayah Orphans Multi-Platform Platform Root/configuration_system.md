## Approach

The application uses the standard Laravel 10 configuration mechanism: PHP-array config files under `config/` with values resolved at runtime via the `env()` helper from `.env`. Environment-specific overrides follow Laravel's convention of `.env.local`, `.env.production`, etc. Composer scripts in `composer.json` copy `.env.example` → `.env` on install and run `php artisan key:generate` on project creation.

No dedicated secrets manager, YAML/TOML config parser, or feature-flag library is used; everything flows through environment variables and `config()` arrays.

## Key Files and Packages

- **Config directory**: `config/` holds per-concern PHP array configs — `app.php`, `auth.php`, `database.php`, `cache.php`, `queue.php`, `session.php`, `mail.php`, `filesystems.php`, `broadcasting.php`, `sanctum.php`, plus business-scoped ones (`backup.php`, `code_generation.php`, `document_enhancement.php`, `duplicate_detection.php`, `face_matching.php`, `folder_duplicate_detection.php`, `large-file-config.php`, `permission.php`, `portal.php`, `scout.php`, `search.php`, `services.php`, `snappy.php`, `speedtest.php`, `sponsor_fields.php`).
- **Environment templates**: `.env.example` is the source template; a single `.env` exists on the working tree. Several keys appear duplicated/mirrored inside it (e.g. `APP_ENV`, `APP_DEBUG`, `APP_URL` appear twice). Additional files `*.env.bak` and `.env.speedtest` exist on disk but are not part of the standard resolution chain.
- **Composer hooks** (`composer.json`): `post-root-package-install` copies `.env.example` → `.env`; `post-create-project-cmd` runs `artisan key:generate`; `post-update-cmd` publishes assets; `post-autoload-dump` triggers package discovery.
- **Capacitor config**: `capacitor.config.json` (plus `vite.config.js`) supplies build/runtime settings for the Android shells — `appId`, `webDir`, plugin switches — which is independent from Laravel config but part of the same deployment surface.
- **Providers**: `App\Providers\*ServiceProvider` classes register facades/observers; they are declared as class names in `config/app.php` `'providers'` rather than registered dynamically.

## Architecture and Conventions

### Layered precedence
Configuration values resolve in this order (as per Laravel's default behavior, driven by `env()`):
1. Process environment variables (exported shell vars)
2. `.env` file
3. Default fallback value supplied to `env($key, $default)`

Every config array entry reads its setting through `env()`, so defaults live directly in `config/*.php` — there are no separate "defaults" files.

### Environment variable naming conventions observed
- Application-level: `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `ASSET_URL`, `APP_KEY`
- Databases: `DB_*` (connection, host, port, database, username, password) and a second named connection `civilregistry` using `CIVIL_DB_*`, plus optional `MYSQL_ATTR_SSL_CA`, `DATABASE_URL`.
- Redis: `REDIS_CLIENT`, `REDIS_PREFIX`, `REDIS_HOST/PORT/USERNAME/PASSWORD/DB`, `CACHE_DRIVER`, `CACHE_PREFIX`
- Queue/cache/session/mail/broadcasting/services use the same `*_DRIVER` / `*_KEY` / `*_URL` pattern (e.g. `QUEUE_CONNECTION`, `BROADCAST_DRIVER`, `MAIL_*`, `SESSION_DRIVER`, `FILESYSTEM_DISK`).
- Business-domain variables are prefixed by subsystem: `BACKUP_*`, `CODE_*`, `GOOGLE_DRIVE_*`, `RCLONE_*`, `USE_RCLONE_FOR_UPLOADS`, `USE_LOCAL_STORAGE_FOR_UPLOADS`, `LEGACY_SYNC_ENABLED`, `NSMS_*`, `WHATSAPP_*`, `GEMINI_*`.
- `config/services.php` is the de-facto location for third-party credentials, including a special `sync_v4.legacy_sync_enabled` flag for staged cut-over.

### Feature flags
Feature toggles are plain env booleans wired into `config/*.php` arrays and consumed through `Config::get()` / `config()`. Examples: `backups.backup.enabled`, `services.sync_v4.legacy_sync_enabled`, `services.rclone.enabled`, `config/code_generation.fill_gaps`, `config/large-file-config` entries. There is no structured feature-flag service — each toggle is an explicit `env('FLAG', default)` call. The `backup` config additionally derives its enabled state from whether `BACKUP_ONEDRIVE_PATH` is non-empty, turning off media archive targets gracefully when no destination is configured.

### Database configuration detail
`config/database.php` defines multiple named connections — `sqlite`, `mysql`, `pgsql`, `sqlsrv` (default `mysql`) plus a custom `civilregistry` MySQL connection with extra PDO options (`EMULATE_PREPARES = false`, `STRINGIFY_FETCHES = false`, `BUFFERED_QUERY = true`). The two databases correspond to the `DB_*` and `CIVIL_DB_*` environment variable groups.

### Queue configuration detail
`config/queue.php` sets `'default' => env('QUEUE_CONNECTION', 'sync')`, and defines `sync`/`database`/`beanstalkd`/... drivers. The `database` driver has a hard-coded `retry_after => 3900` (with inline Arabic comments explaining why), because long-running upload jobs need `retry_after` > `$timeout`.

### Front-end & native-layer config
- `vite.config.js` controls the JS/CSS build.
- `capacitor.config.json` provides `appId`, `appName`, `webDir`, and per-plugin overrides (`SplashScreen`, `Camera`, `Filesystem`, `LocalNotifications`, `BackgroundTask`) plus `android.*` WebView settings. This is loaded by Capacitor at app-launch time, not by Laravel.

## Conventions and Constraints

- All runtime configuration lives in `env()` calls inside `config/*.php`; values are never hard-coded in controllers/models (confirmed by scanning `config/database.php`, `config/app.php`, `config/services.php`, `config/cache.php`, `config/broadcasting.php`, `config/queue.php`, `config/filesystems.php`).
- Defaults for every config key are supplied as the second argument to `env()`, so `.env` contains only changed values. See `config/backup.php` where nearly every field reads `env(... , <default>)`.
- Secrets (DB passwords, API keys, tokens, `APP_KEY`) must come from the environment; `config/services.php` documents mailgun/postmark/SES/rclone/google credentials as the central place for third-party secrets.
- Composer script `post-root-package-install` enforces that `.env` exists after install by copying `.env.example` → `.env`;
- Multi-database usage is handled via the explicitly named `civilregistry` connection and its own `CIVIL_DB_*` env group in `config/database.php`.
- Per-environment files (`.env.local`, `.env.production`) are supported by Laravel convention but are not present in the repo; currently only `.env` and `.env.example` exist.
- The `sync_v4.legacy_sync_enabled` flag in `config/services.php` is documented in comments as append-only — existing keys should not be touched when adding new flags.