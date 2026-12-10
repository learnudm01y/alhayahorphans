## Build overview
The AlHayah Orphans platform compiles into several independent artifacts through three parallel build subsystems that are manually orchestrated rather than wired by a single entrypoint:

- **PHP / Laravel backend** — `composer.json` declares PHP ^8.1 plus Laravel 10 (+ Sanctum, Scout, Breeze, DataTables, mpdf, Intervention Image, etc.). Production installs via `composer install`, which runs Laravel's `post-autoload-dump` → `artisan package:discover` and `post-update-cmd` → `vendor:publish --tag=laravel-assets`. Autoloading registers `App\` (PSR-4) plus two global helper files under `app/Helpers/` (`global_helper.php`, `SearchHelper.php`).
- **Frontend asset compilation** — `package.json` (private ESM module) exposes only `dev` (`vite`) and `build` (`vite build`). Input entries are defined in `vite.config.js` as `resources/css/app.css` and `resources/js/app.js`, served to Capacitor from `webDir: mobile-app/dist` (`capacitor.config.json`). Runtime deps include `@capacitor/*` 8.x, `@tensorflow/tfjs`, `onnxruntime-node`, `puppeteer`, `sharp`, `ws`, `xlsx`, `alpinejs`, `tailwindcss`, and `laravel-vite-plugin`; dev deps include vite ^5, tailwindcss ^3, postcss/autoprefixer, @tailwindcss/forms.
- **Android native clients** — Four sibling directories (`android`, `android-v2`, `android-v3`, `android-v4`) each contain a full Gradle-based Android shell. Version numbers live inside each module (`app/build.gradle`: v1/v2 use `versionCode 109` / `versionName "3.1"`; v3 uses `versionCode 110` / `versionName "3.2"`; v4 uses `versionCode 200` / `versionName "4.0"`) and compile/target SDKs come from `variables.gradle` (minSdk 24, compile/target 36). All targets Java 21 (`sourceCompatibility = JavaVersion.VERSION_21`).

## Key files and packages

- Root PHP/Frontend
  - `composer.json` — PHP dependency graph & Composer scripts (`post-autoload-dump`, `post-update-cmd`, `post-root-package-install`, `post-create-project-cmd`).
  - `composer.lock` — deterministic PHP lockfile committed.
  - `package.json` — node tooling & Capacitor JS client deps; `type: module`.
  - `package-lock.json` — deterministic npm lockfile committed.
  - `vite.config.js` — Vite entry points (`resources/css/app.css`, `resources/js/app.js`) via `laravel-vite-plugin`.
  - `capacitor.config.json` — Capacitor app id `com.aso.app`, web dir `mobile-app/dist`, plugin defaults (SplashScreen, Camera, Filesystem, LocalNotifications, BackgroundTask), clearText server mode.
  - `phpunit.xml` — PHPUnit config for `tests/Unit` and `tests/Feature`, bootstrapped on `vendor/autoload.php`, forces test DB `aso_testing` and array backends.

- Android builds (identical shape across `android`, `android-v2`, `android-v3`, `android-v4`)
  - `settings.gradle`, `gradle.properties` — Gradle daemon JVM args (`org.gradle.jvmargs=-Xmx4096m -XX:+HeapDumpOnOutOfMemoryError -Dfile.encoding=UTF-8 -XX:MaxMetaspaceSize=512m`), parallel/caching enabled, Java 21 home at `C:\Program Files\Java\\jdk-21.0.10`.
  - `variables.gradle` — shared sdk & library versions (`compileSdkVersion`, `minSdkVersion`, `targetSdkVersion`).
  - `app/build.gradle` — `namespace com.aso.app`, MultiDex enabled, release shrink+ProGuard, debug without minify; adds OkHttp 4.12, WorkManager 2.8.1, applies `capacitor.build.gradle`; conditionally applies Google Play Services if `google-services.json` exists. v3 and v4 additionally pull `androidx.media3:media3-transformer:1.7.1` and `com.google.mlkit:barcode-scanning:17.3.0` (bundled, no Play Services needed).
  - `gradlew` / `gradlew.bat` / `gradlew.cmd` — Gradle wrapper per variant.
  - `build-oom-fix.sh` — bash helper that calls `./gradlew clean` then `./gradlew assembleDebug`, prints APK path `app/build/outputs/apk/debug/app-debug.apk` and suggests `adb install -r ...`.

## Architecture and conventions

- **Per-variant Android trees.** Each `android*` directory is an independently buildable Gradle project with its own `versionCode`/`versionName`, and `capacitor.config.json`. There is no top-level aggregator; you build each version separately.
- **Versioning is manual per-APK.** `app/build.gradle` hard-codes `versionCode` and `versionName`; there is no manifest or `variables.gradle` field driving it. The `.env.example` copy happens during `composer create-project` (`post-root-package-install`), not from a build artifact.
- **Deterministic dep graphs.** Both `composer.lock` and `package-lock.json` are committed, pinning transitive versions for PHP and Node respectively. Composer opts for `preferred-install: dist` and sorts packages.
- **No monolithic orchestrator.** There is no top-level `Makefile`, no `build.sh`, no Dockerfile, and no `.github/workflows` CI. The closest thing to orchestration is per-project bash helpers like `android*/build-oom-fix.sh` and Windows batch launchers (`run_worker.bat`, `start-ws.bat`, `start-soketi.bat`, `android/INSTALL.bat`).
- **Laravel runtime helpers live under `public/`.** `php.ini` (for server PHP settings) and diagnostic pages (`php-diagnostic.php`) sit next to the application root `index.php`. Blade views under `resources/views/` are rendered directly by the Laravel runtime; the public HTML docs under `public/` (e.g. `openspeedtest-*.html`) are static assets copied through `vendor:publish laravel-assets`.
- **v4-specific extra artifacts**: `android-v4/Doc/` holds PDF documentation bundled with that client tree; `android-v4/local.properties` pins a JDK path.
- **Vite dev metadata kept under `.vite/deps/`** (pre-bundled cache produced by `vite`); `temp_idb/` holds an ad-hoc Node test harness with its own `package.json`.

## Conventions and constraints observed

- **PHP stack**: run on PHP ^8.1 via Composer; tests run through `phpunit.xml` (PHPUnit ^10.1); lint via Larastan/Pint declared in dev dependencies.
- **Frontend stack**: Vite (^5) with `laravel-vite-plugin`; inputs fixed to `resources/js/app.js` and `resources/css/app.css`; production output goes to `mobile-app/dist` consumed by Capacitor.
- **Node runtime**: ESM (`"type": "module"`), Puppeteer and `onnxruntime-node` pinned in `dependencies` for face/document processing scripts under `scripts/`.
- **Android**: every variant requires JDK 21 (`org.gradle.java.home=C:\Program Files\Java\\jdk-21.0.10`) and allocates 4 GB heap to the Gradle daemon (`org.gradle.jvmargs=-Xmx4096m`). Release builds enable code shrinking (`minifyEnabled true`, `shrinkResources true`) with ProGuard rules; debug builds skip both.
- **Build outputs**: `./gradlew assembleDebug` produces `app/build/outputs/apk/debug/app-debug.apk` in each Android variant — this path is hard-coded in `build-oom-fix.sh`.
- **Capacitor web-dir contract**: `capacitor.config.json` expects the built bundle at `mobile-app/dist`, so Vite must be run before `npx cap sync` / `cap open android`.
- **Google services integration is opt-in**: `app/build.gradle` wraps the `com.google.gms.google-services` plugin in a `try/catch` and logs `'google-services.json not found...'` when absent.
- **No CI / containerization defined at repo level.** Only Laravel Sail runtime definitions exist under `vendor/laravel/sail/runtimes/` (vendored third-party), and there are no `.github/`, `.gitlab-ci.yml`, `Jenkinsfile`, or root `Dockerfile`.
- **Testing command surface**: Composer-script hooks (`post-update-cmd`) handle vendor publish; explicit test invocation is via `phpunit` through `phpunit.xml`, not via a dedicated Composer alias.