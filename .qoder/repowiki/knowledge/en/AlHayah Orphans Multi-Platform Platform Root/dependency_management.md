## Systems and Approaches

This repository is a polyglot platform that uses **four independent dependency managers**, each owning its own layer:

| Layer | Manager | Declaration File | Lockfile | Notes |
|---|---|---|---|---|
| PHP / Laravel backend | Composer (`composer.json`) | `composer.json` + `composer.lock` | Version pinned in lockfile only; some packages use bare `*` versioning which defers to Packagist resolution at install time |
| Node.js frontend & scripts (Vite/Alpine/Capacitor/TensorFace) | npm / `package.json` | `package.json` + `package-lock.json` v3 | Uses `^` caret ranges for all packages |
| Python face/document enhancement scripts | pip | `scripts/requirements-documents.txt` | Uses `>=X,<Y` upper-bounded pinning on NumPy, OpenCV-Python-headless, Pillow |
| Android native clients (4 parallel variants: `android`, `android-v2`, `android-v3`, `android-v4`) | Gradle | `android/app/build.gradle` + `android/variables.gradle` | Version strings live in the shared `ext { }` block of `variables.gradle` and are referenced as `${...Version}` placeholders; no Gradle version catalog or `libs.versions.toml` is used |
| WPF Desktop App | MSBuild / NuGet | `DesktopApp/DesktopApp.sln` + per-project `.csproj` files | Not inspected here but follows standard Visual Studio conventions |

A small one-off Node helper lives under `temp_idb/package.json` with its own `package-lock.json`; this is a development/debug utility using `fake-indexeddb ^6.2.5`, not part of the main app pipeline.

## Key Files and Packages

**Laravel / PHP (`composer.json`, `composer.lock`)**
- Base package: `laravel/framework ^10.10`, requiring `php ^8.1`.
- Major runtime dependencies include `doctrine/dbal ^3.10`, `guzzlehttp/guzzle ^7.2`, `intervention/image ^3.11`, `laravel-lang/lang ^15.2`, `laravel/breeze ^1.29`, `laravel/sanctum ^3.3`, `laravel/scout ^10.17`, `mpdf/mpdf ^8.2`, `phpoffice/phpspreadsheet ^1.29`, `pusher/pusher-php-server ^7.2`, `spatie/laravel-permission ^6.17`, `yajra/laravel-datatables ^10.1`, `barryvdh/laravel-snappy *`, `google/apiclient *`, `maatwebsite/excel *`, `laravelcollective/html 6.4`, `spatie/browsershot 5.0`, `laravel/tinker ^2.8`.
- Development-only: `fakerphp/faker`, `laravel/pint`, `laravel/sail`, `mockery/mockery`, `nunomaduro/collision`, `phpunit/phpunit ^10.1`, `spatie/laravel-ignition`.
- Autoload: PSR-4 namespaces `App\\` → `app/`, `Database\\Factories\\` → `database/factories`, `Database\\Seeders\\` → `database/seeders`, plus two manually listed files under `app/Helpers/global_helper.php` and `app/Helpers/SearchHelper.php`. Dev autoload maps `Tests\\` → `tests/`.
- Scripts hook into `post-autoload-dump`, `post-update-cmd`, `post-root-package-install`, and `post-create-project-cmd` (`.env` copy, `artisan key:generate`).
- Composer config enables `optimize-autoloader`, `preferred-install = "dist"`, `sort-packages = true`, `minimum-stability = "stable"`, `prefer-stable = true`, and permits `pestphp/pest-plugin` and `php-http/discovery` via `allow-plugins`.

**Node.js (`package.json`, `package-lock.json`, `.vite/deps/`)**
- Marked `"private": true`, `"type": "module"` — ESM.
- Build script aliases: `dev` → `vite`, `build` → `vite build`.
- Production dependencies: `@capacitor-community/sqlite ^7.0.3`, `@capacitor/{android,app,camera,cli,core,filesystem,haptics,keyboard,local-notifications,network,preferences,status-bar} ^8.x`, `@capawesome/capacitor-background-task ^8.0.0`, `@capawesome/capacitor-file-picker ^8.0.0`, `@tensorflow/tfjs ^4.22.0` (+ `-backend-wasm`, `-core`), `@vladmandic/face-api ^1.7.15`, `node-fetch ^3.3.2`, `onnxruntime-node ^1.30.0`, `puppeteer ^24.37.5`, `sharp ^0.35.4`, `ws ^8.21.0`, `xlsx ^0.18.5`.
- DevDependencies: `@tailwindcss/forms ^0.5.2`, `alpinejs ^3.4.2`, `autoprefixer ^10.4.2`, `axios ^1.6.4`, `laravel-vite-plugin ^1.0.0`, `postcss ^8.4.31`, `tailwindcss ^3.1.0`, `vite ^5.0.0`.
- Vite resolves peer/runtime deps from `.vite/deps/` cache (e.g., `alpinejs.js`, `axios.js`, `chunk-PZ5AY32C.js`); these are generated artifacts, not tracked source.

**Python (`scripts/requirements-documents.txt`)**
- Three tightly pinned-but-upgradeable requirements: `numpy>=2.2,<3`, `opencv-python-headless>=4.12,<6`, `Pillow>=11.3,<14`.

**Android / Gradle (`android*/build.gradle`, `android*/variables.gradle`)**
- Four identical variant trees (`android`, `android-v2`, `android-v3`, `android-v4`) each applying `com.android.application` with namespace `com.aso.app`, compileSdk/targetSdk 36, minSdk 24, Java 21 toolchain.
- Shared version constants centralised in `variables.gradle` (`compileSdkVersion`, `minSdkVersion`, target SDK, `androidxAppCompatVersion`, `androidxCoordinatorLayoutVersion`, `androidxCoreVersion`, `androidxActivityVersion`, `androidxFragmentVersion`, `coreSplashScreenVersion`, `androidxWebkitVersion`, `junitVersion`, `androidxJunitVersion`, `androidxEspressoCoreVersion`, `cordovaAndroidVersion`).
- Dependencies declared with Maven coordinates and `${...Version}` variables, e.g. `implementation "androidx.appcompat:appcompat:$androidxAppCompatVersion"`.
- Flat directory repo pointing at local JARs alongside `libs/` and `../capacitor-cordova-android-plugins/src/main/libs`.
- Direct project references to `capacitor-android` and `capacitor-cordova-android-plugins` modules, plus `work-runtime:2.8.1` and `com.squareup.okhttp3:okhttp:4.12.0`.
- Proguard/R8 shrink enabled for `release`, disabled for `debug`.
- Optional `google-services.json` plugin applied dynamically via try/catch (silent skip when absent).

**Windows/WPF (`DesktopApp/DesktopApp.sln`)** — manifests solution structure but individual `.csproj` files were not inspected.

## Architecture and Conventions

1. **Layered isolation.** Each language subsystem owns its own manifest and lockfile; there is no top-level aggregator. Cross-language composition happens at deployment time (Capacitor wrapping the web build, Gradle bundling Capacitor output).
2. **Lockfiles committed everywhere they exist** — `composer.lock`, `package-lock.json`, `temp_idb/package-lock.json` are all present, so installations are reproducible without re-resolving semver ranges.
3. **Centralised versions where practical.** Android uses the single `variables.gradle` `ext { }` block as an ad-hoc version catalog; nothing similar is done for Composer or npm (those rely on the lockfile).
4. **Strictness varies by ecosystem.** `composer.json` sets `preferred-stable = true` and `minimum-stability = "stable"`, preventing accidental beta installs — while several key packages still declare `*` as their constraint, trading strictness for flexibility. Python explicitly bounds major versions with upper `<N` clauses to guard against ABI-breaking releases. NPM relies entirely on caret ranges.
5. **Post-hooks automate bootstrap.** Composer hooks copy `.env`, generate keys, discover packages, and publish assets. No equivalent npm lifecycle hooks are defined.
6. **Parallel Android variants keep copies in sync.** The `android-v2/v3/v4` directories duplicate `build.gradle` and `variables.gradle`, meaning any dependency change must be propagated manually across variants — a real maintenance risk evident in the code.

## Conventions and Constraints

Observed conventions (descriptive):
- Backend PHP dependencies are declared through Composer in `composer.json` with `sort-packages = true` and `preferred-stable`; the resulting tree lives in a `vendor/` directory managed by `composer install`, locked by `composer.lock`.
- Frontend Node dependencies use npm with `package.json` + `package-lock.json` v3, resolved through `.vite/deps/`.
- Python CLI tools are installed via `pip install -r scripts/requirements-documents.txt`.
- Android Kotlin/JVM dependencies are pulled from Maven Central and a flat `libs/` directory, with all numeric versions stored in `variables.gradle` and interpolated in `build.gradle`.
- Capacitor-native dependencies (`@capacitor/*`, `@capawesome/*`) stay pinned to the same major `^8.0.0` series across every Cap package.
- Tensor/face stack pins TFJS, `onnxruntime-node`, and `@vladmandic/face-api` together so they can load ONNX models from disk.

Enforced or documented constraints:
- `composer.json` declares `"minimum-stability": "stable"` and `"prefer-stable": true`, so unstable/alpha packages cannot be installed unless explicitly required and allowed.
- `composer.json` lists `"allow-plugins": { "pestphp/pest-plugin": true, "php-http/discovery": true }`, blocking all other Composer plugins by default (Composer 2.4+ enforcement point).
- `package.json` sets `"private": true`, which instructs npm/yarn to refuse publishing.
- `composer.json` runs `post-autoload-dump` and `post-update-cmd` scripts automatically; the latter forcibly republishes Laravel assets so compiled JS/CSS are always available at runtime.
- Android `android/app/build.gradle` applies `minifyEnabled true` + `shrinkResources true` only for the `release` build type, keeping debug builds unobfuscated.
- Google Services plugin application is opt-in guarded by a try/catch around `file('google-services.json')`, ensuring builds succeed in environments without the JSON.
- Python requirements deliberately cap major-version ceilings (`<3`, `<6`, `<14`) to reject incompatible upstream releases — see `scripts/requirements-documents.txt`.

There is no `.npmrc` private registry configuration and no Composer `repositories:` block observed in the inspected files; both ecosystems resolve against public registries (npm Registry, Packagist). Private/artifact proxying would need to be configured outside these checked files if required.