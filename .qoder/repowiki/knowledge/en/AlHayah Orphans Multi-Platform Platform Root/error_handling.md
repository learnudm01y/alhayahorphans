## System overview

The repository is a **Laravel** application (`composer.json`, `bootstrap/app.php`). PHP-side error handling follows Laravel conventions and extends them through a single global exception renderer plus a small number of custom HTTP middlewares.

There are **no domain-specific exception classes** under `app/Exceptions`; only `app/Exceptions/Handler.php` exists. Services/controllers propagate errors via `throw new \Exception(...)`, `return response()->json(['success'=>false,...])`, or Laravel-provided exceptions (`\Illuminate\Auth\AuthenticationException`, `\Illuminate\Validation\ValidationException`, `\Illuminate\Http\Exceptions\ThrottleRequestsException`, `Symfony\Component\HttpKernel\Exception\HttpExceptionInterface`).

## Key files

- `app/Exceptions/Handler.php` — global exception renderer. Declares `$dontFlash = ['current_password','password','password_confirmation']`, a `reportable()` callback for `AuthenticationException`, two `renderable()` closures, and a private `apiMessageFor(int $status, Throwable $e): string`. It is the central point where HTTP responses for API clients are shaped.
- `app/Http/Kernel.php` — registers the app-wide middleware stack (`$middleware`, `$middlewareGroups`, `$middlewareAliases`). Notably adds `'large.upload' => LargeFileUploadMiddleware::class` and `'search.rate.limit' => SearchRateLimiter::class`, plus aliases for Spatie `role` / `permission` and Sanctum `auth:sanctum`.
- `app/Http/Middleware/SearchRateLimiter.php` — per-user (or per-IP fallback) search throttle: counts attempts with cache key `search_rate_limit_{userId}`, returns `429` + JSON with `retry_after` once ≥ 60 attempts per minute.
- `app/Http/Middleware/LargeFileUploadMiddleware.php` — size guard applied to chunked-upload endpoints before controller execution.
- `config/logging.php` — Monolog config. Default channel is `stack` → `single` writing to `storage/logs/laravel.log` at level `debug`. Extra project-scoped channels: `face_check` (30 days), `client_errors` (14 days). Production notification goes to `slack` (webhook, critical) and `papertrail` (UDP syslog TLS). A `null` channel and an `emergency` channel also exist.
- Route definitions under `routes/` apply the `throttle` alias (`api` group uses `throttle:api`) and route-level `large.upload`, `search.rate.limit` on upload/search routes (`routes/api.php`, `routes/admin.php`, `routes/api_v4.php`, `routes/admin_backup.php`).
- Client-side guard: `tests/excel-gateway-error-handling.test.mjs` asserts that `resources/views/admin/file/sidebar-excel-gateway.blade.php` never renders `undefined` and escapes XSS payloads from `message`, validating the frontend error UI contract.

## Architecture and conventions

**Centralized API JSON envelope.** The broad catch-all `renderable` closure in `app/Exceptions/Handler.php` matches any `Throwable` for `expectsJson()` or `api/*` requests and returns:

```
{ success: false, error: true, message: <Arabic user-facing string>, [retry_after: <int>] }
```

It derives the status code from `Symfony\Component\HttpKernel\Exception\HttpExceptionInterface`; if debug is off, the raw `$e->getMessage()` is omitted entirely. The `default` case maps status ≥ 500 to `'خطأ في الخادم'` (server error) and everything else to `'تعذّر تنفيذ الطلب'`.

**Dedicated handlers for well-known exceptions.** Before the catch-all closure, two more specific renderables special-case:
- `\Illuminate\Auth\AuthenticationException` → `401` JSON `success:false` with Arabic text; reported via `$this->reportable()` to avoid double-reporting when caught elsewhere.
- `\Illuminate\Validation\ValidationException` → `422` JSON adding `errors: $e->errors()` so callers can map per-field errors back to form inputs.

A 429 path enriches the payload with `retry_after`, sourced from `ThrottleRequestsException->getHeaders()['Retry-After']` defaulting to 60 seconds.

**Rate-limiting strategy.** Two independent throttles coexist:
- Global `throttle:api` group middleware (from Kernel `'api'` group) applied to all `api` routes.
- Per-route `LargeFileUploadMiddleware` (`large.upload` alias) attached to chunked-upload endpoints across `routes/api.php`, `routes/api_v4.php`, `routes/admin.php`, and `routes/admin_backup.php`.
- Application-level `SearchRateLimiter` (`search.rate.limit` alias) applied to search routes under `routes/admin_backup.php`, implementing its own Redis/Cache-backed counter and a descriptive 429 response before reaching the throttling middleware.

**Log channels for diagnosis.** Errors flow into `storage/logs/*.log` via Monolog daily channels. Separate channels segregate face-check results (`face_check.log`, 30 days) and browser-reported client errors (`client_errors.log`, 14 days). Slack/Papertrail targets are configured but gated by env vars, which keeps production alerting optional.

**Service-layer error propagation pattern.** Across `app/Services/DesktopSync/*`, `app/Services/Excel*`, `app/Jobs/*` (roughly 45 files use `try/catch`), the observed pattern is: wrap external calls (filesystem, sync, Excel import, document enhancement, face matching) in `try/catch`, log locally, and surface a user-facing `['success'=>false,'message'=>...]` JSON. There is no central `App\Exceptions\*` hierarchy; services throw plain `\Exception`s.

**Frontend contract.** The Blade view `resources/views/admin/file/sidebar-excel-gateway.blade.php` expects `handleImportResponse(data)` payloads shaped `{ success, message }`. The Node test verifies two rules: (1) a failure without `message` shows `'تعذّر إكمال الاستيراد'` instead of `undefined`; (2) `message` is HTML-escaped, so injected `<img>`/`onerror` payloads are rendered as text, not executed.

## Conventions and constraints

- API error responses use the shape `{ success: false, error: true, message: string }` with an optional `errors` field (for validation) and `retry_after` (for 429). Status codes come from Symfony/Laravel exceptions rather than being set manually by controllers.
- Debug details (`$e->getMessage()`) are included in the API response only when `config('app.debug')` is truthy. In production deployments they are stripped automatically by `Handler::apiMessageFor`.
- Validation failures always return `422` with per-field `errors`. Auth failures return `401`. Path-not-found/forbidden go through the generic switch mapping to human-readable Arabic messages (`المسار غير موجود`, `غير مصرح بهذا الإجراء`).
- The `LargeFileUploadMiddleware` and `SearchRateLimiter` enforce request-rate/size guards *before* controller execution; these are registered in `Kernel::$middlewareAliases` and attached at route groups in `routes/api.php`, `routes/admin.php`, `routes/api_v4.php`, and `routes/admin_backup.php`.
- Logging is centralized through the Monolog channels declared in `config/logging.php`; there is no ad-hoc `file_put_contents` for logs inside application code beyond helpers.
- The client-side error presentation is covered by unit tests asserting escaping behavior and non-null fallbacks for missing fields.

### Verified scope
- The global exception renderer and JSON envelope cover `app/Http`, `app/Services`, `app/Jobs`, and `app/Controllers` because all inbound traffic flows through Laravel's kernel.
- The documented comment in `Handler.php` states the intent explicitly: Android clients parse the response as JSON, and previously HTML responses for 429/413/unhandled errors caused unknown-exception loops; the renderer fixes this while staying backward-compatible with older app versions. This intent is expressed in-source code comments.