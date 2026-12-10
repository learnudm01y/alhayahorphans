## System overview

The repository is a **Laravel** application (`composer.json`, `bootstrap/app.php`). PHP-side error handling follows Laravel conventions and extends them through a single global exception renderer plus two purpose-built HTTP middlewares.

There are **no domain-specific exception classes** under `app/Exceptions`; only `app/Exceptions/Handler.php` exists. Services/controllers propagate errors via `throw new \Exception(...)`, `return response()->json(['success'=>false,...])`, or Laravel-provided exceptions (`\Illuminate\Auth\AuthenticationException`, `\Illuminate\Validation\ValidationException`, `\Illuminate\Http\Exceptions\ThrottleRequestsException`, Symfony `HttpExceptionInterface`).

## Key files

- `app/Exceptions/Handler.php` — global exception renderer. Declares `$dontFlash = ['current_password','password','password_confirmation']`. In `register()`: a `reportable()` callback for `AuthenticationException` returning `401` JSON directly; a `renderable()` closure for `AuthenticationException` returning `401` JSON when `expectsJson()` or `api/*` (note: this is separate from `reportable()`); a `renderable()` closure for `\Illuminate\Validation\ValidationException` returning `422` JSON with `errors: $e->errors()`; and a catch-all renderable that handles every other `Throwable` via `apiMessageFor(int $status, Throwable $e): string`. It is the central point where HTTP responses for API clients are shaped.
- `config/logging.php` — Monolog config. Default channel `stack` → `single` writing to `storage/logs/laravel.log` at level `debug`. Project-scoped channels: `face_check` (30 days), `client_errors` (14 days). Production notification targets: `slack` (webhook, critical) and `papertrail` (UDP syslog TLS via `PsrLogMessageProcessor`). A `null` channel, `stderr`, `syslog`, `errorlog`, `emergency` channels also exist. The `deprecations` channel defaults to `null`.
- `app/Http/Middleware/SearchRateLimiter.php` — per-user (or per-IP fallback) search throttle keyed by `search_rate_limit_{userId}`; returns `429` + JSON `{ success:false, message:'تم تجاوز حد البحث المسموح. يرجى المحاولة لاحقاً.', retry_after:60 }` once ≥ 60 attempts/min; logs each attempt via Monolog `Log::info` with `user_id`, `ip`, `search_type`, `attempts`.
- `app/Http/Middleware/LargeFileUploadMiddleware.php` — sets PHP upload/memory/time settings (`upload_max_filesize=1024M`, `post_max_size=1024M`, `max_execution_time=3600`, `max_input_time=3600`, `memory_limit=2048M`, `max_file_uploads=100`, `max_input_vars=10000`) before the request reaches the upload endpoint. Intentionally omits all logging because it runs on the hot chunked-upload path — a comment explains a single 200-part video would write ~400 lines per chunk and multiple concurrent devices would fill the disk.
- Route definitions under `routes/` apply the `throttle` alias (`api` group uses `throttle:api`) and route-level `large.upload`, `search.rate.limit` on upload/search routes.
- Client-side guard: `tests/excel-gateway-error-handling.test.mjs` asserts that `resources/views/admin/file/sidebar-excel-gateway.blade.php` never renders `undefined` and escapes XSS payloads from `message`, validating the frontend error UI contract.

## Architecture and conventions

**Centralized API JSON envelope.** The broad catch-all `renderable` closure in `app/Exceptions/Handler.php` matches any `Throwable` for `expectsJson()` or `api/*` requests and returns:

```
{ success: false, error: true, message: <Arabic user-facing string>, [retry_after: <int>] }
```

It derives the status code from `Symfony\Component\HttpKernel\Exception\HttpExceptionInterface`; if debug is off, the raw `$e->getMessage()` is omitted entirely (only attached when `config('app.debug')`). The private `apiMessageFor()` maps 401→'يرجى تسجيل الدخول أولاً', 403→'غير مصرح بهذا الإجراء', 404→'المسار غير موجود', 413→'حجم الطلب أكبر من المسموح', 429→'تجاوزت الحد المسموح من الطلبات، حاول بعد قليل', 503→'الخدمة غير متاحة مؤقتاً'; default maps ≥ 500 to 'خطأ في الخادم' and everything else to 'تعذّر تنفيذ الطلب'.

A documented Arabic comment in the file states the intent explicitly: Android clients parse the response as JSON, and previously HTML responses for 429/413/unhandled errors caused unknown-exception loops; the renderer fixes this while staying backward-compatible with older app versions.

**Dedicated handlers for well-known exceptions.** Before the catch-all closure, two more specific renderables special-case:
- `\Illuminate\Auth\AuthenticationException` is handled twice: first by `reportable()` which returns `401` JSON directly, and second by a `renderable()` which returns `401` JSON `'يرجى تسجيل الدخول أولاً'` when `expectsJson()` or `api/*`. This means both authenticated and unauthenticated cases produce `401` JSON regardless of entry point.
- `\Illuminate\Validation\ValidationException` → `422` JSON adding `errors: $e->errors()` so callers can map per-field errors back to form inputs.

A 429 path enriches the payload with `retry_after`, sourced from `ThrottleRequestsException->getHeaders()['Retry-After']` defaulting to 60 seconds.

**Rate-limiting strategy.** Two independent throttles coexist:
- Global `throttle:api` group middleware (`$middlewareGroups['api']` includes `\Illuminate\Routing\Middleware\ThrottleRequests::class.':api'`) applied to all `api` routes.
- Application-level `SearchRateLimiter` (`search.rate.limit` alias) applied to search routes under `routes/admin_backup.php`, implementing its own Cache-backed counter (keyed on `auth()->id() ?? $request->ip()`) and returning `429` before reaching the core throttling middleware.

**Log channels for diagnosis.** Errors flow into `storage/logs/*.log` via Monolog daily channels. Separate channels segregate face-check results (`face_check.log`, 30 days) and browser-reported client errors (`client_errors.log`, 14 days). Slack/Papertrail targets are configured but gated by env vars, which keeps production alerting optional.

**Service-layer error propagation pattern.** Across `app/Services/DesktopSync/*`, `app/Services/Excel*`, `app/Jobs/*` (roughly 45 files use `try/catch`), the observed pattern is: wrap external calls (filesystem, sync, Excel import, document enhancement, face matching) in `try/catch`, log locally, and surface a user-facing `['success'=>false,'message'=>...]` JSON. There is no central `App\Exceptions\*` hierarchy; services throw plain `\Exception`s.

**Frontend contract.** The Blade view `resources/views/admin/file/sidebar-excel-gateway.blade.php` expects `handleImportResponse(data)` payloads shaped `{ success, message }`. The Node test verifies two rules: (1) a failure without `message` shows `'تعذّر إكمال الاستيراد'` instead of `undefined`; (2) `message` is HTML-escaped, so injected `<img>`/`onerror` payloads are rendered as text, not executed.

## Conventions and constraints

- API error responses use the shape `{ success: false, error: true, message: string }` with an optional `errors` field (for validation) and `retry_after` (for 429). Status codes come from Symfony/Laravel exceptions rather than being set manually by controllers.
- Debug details (`$e->getMessage()`) are included in the API response only when `config('app.debug')` is truthy. In production deployments they are stripped automatically by `Handler::register()`'s catch-all branch.
- Validation failures always return `422` with per-field `errors`. Auth failures return `401`. Path-not-found/forbidden go through the generic switch mapping to human-readable Arabic messages (`المسار غير موجود`, `غير مصرح بهذا الإجراء`).
- The `LargeFileUploadMiddleware` and `SearchRateLimiter` enforce request-size/rate guards *before* controller execution; these are registered in `Kernel::$middlewareAliases` and attached at route groups in `routes/api.php`, `routes/admin.php`, `routes/api_v4.php`, and `routes/admin_backup.php`.
- Logging is centralized through the Monolog channels declared in `config/logging.php`; there is no ad-hoc `file_put_contents` for logs inside application code beyond helpers.
- The client-side error presentation is covered by unit tests asserting escaping behavior and non-null fallbacks for missing fields.

### Verified scope
- The global exception renderer and JSON envelope cover `app/Http`, `app/Services`, `app/Jobs`, and `app/Controllers` because all inbound traffic flows through Laravel's kernel.
- The documented comment in `Handler.php` states the intent explicitly: Android clients parse the response as JSON, and previously HTML responses for 429/413/unhandled errors caused unknown-exception loops; the renderer fixes this while staying backward-compatible with older app versions.
- `LargeFileUploadMiddleware` intentionally omits logging (comment explicitly notes per-chunk logging was removed because a single 200-part video would write ~400 lines per chunk); error handling for oversized uploads then falls through to the generic handler, which returns the Arabic `'حجم الطلب أكبر من المسموح'`.