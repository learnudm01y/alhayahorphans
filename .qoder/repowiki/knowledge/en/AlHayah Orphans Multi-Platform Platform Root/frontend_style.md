## What system / approach is used

The AlHayah Orphans platform combines a minimal **Tailwind CSS v3** utility layer with a large amount of **hand-written vanilla CSS**. The two pipelines are intentionally separate:

- **Build-time Tailwind pipeline:** `tailwindcss@^3.1.0` (plus `@tailwindcss/forms ^0.5.2`) runs through **Vite v5** (`laravel-vite-plugin`). Only three directives live in `resources/css/app.css`: `@tailwind base; @tailwind components; @tailwind utilities;`. There is no project-owned `tailwind.config.js`; all design tokens (colors, spacing scale, breakpoints, font family) therefore come from Tailwind's defaults shipped inside the installed `vendor/laravel/breeze/stubs/default/tailwind.config.js`, which was committed as part of Breeze during `composer install`. PostCSS and Autoprefixer are configured (`postcss@^8.4.31`, `autoprefixer@^10.4.2`).
- **Runtime CSS pipeline:** Plain `*.css` files under `public/css/` (16 files including nested `css/css/*.css` duplicates such as `custom-select.css` and `sync-monitor.css`) plus `mobile-app-v4/src/css/admin.css` are served directly — they are never processed by Tailwind or PostCSS. This is where the visual identity, component layouts, and responsive logic actually live.
- **AlpineJS v3** (`alpinejs@^3.4.2`) provides lightweight reactivity inside Blade views but contributes no styling framework.
- No SCSS/Sass, no CSS-in-JS, no CSS Modules, and no component library (Chakra/MUI/Tailwind UI) are present. Iconography ships as Google Material Icons (`material-icons.css`) plus an `icons-fallback.css` for missing glyphs. Arabic typography uses Tajawal via `tajawal-fonts.css`. A vendored `cropper.min.css` sits alongside application styles.

## Key files and packages

| Path | Role |
|---|---|
| `package.json` | Declares `tailwindcss ^3.1.0`, `@tailwindcss/forms ^0.5.2`, `alpinejs ^3.4.2`, `autoprefixer`, `postcss`, `vite ^5` |
| `vite.config.js` | `laravel-vite-plugin` inputs `resources/css/app.css` + `resources/js/app.js` only |
| `resources/css/app.css` | Three-line Tailwind directive entrypoint |
| `resources/js/app.js` | Boots Alpine (no extra styles) |
| `public/css/style.css` | Master mobile PWA stylesheet — `:root` variables + reset/layout (495 lines) |
| `public/css/safe-area.css` | Safe-area top/bottom bars for Capacitor status/navigation bars |
| `public/css/material-icons.css` | Material Icons icon sheet |
| `public/css/icons-fallback.css` | Fallback glyphs for missing Material icons |
| `public/css/tajawal-fonts.css` | Loads Tajawal Arabic font family |
| `public/css/person-search.css` / `report.css` / `duplicate-files-enhanced.css` / `folder-management-enhanced.css` / `profile-search-suggestions.css` / `scout-search.css` / `scout-search-isolated.css` / `pagination.css` / `custom-select.css` / `sync-monitor.css` | Feature-scoped sheets linked per page HTML |
| `public/css/css/style.css` / `public/css/css/custom-select.css` / `public/css/css/sync-monitor.css` | Nested duplicate copies of runtime sheets under `public/css/css/` |
| `mobile-app-v4/src/css/admin.css` | Separate admin panel theme (teal brand palette, ~340 lines) |

## Architecture and conventions

1. **Two parallel styling pipelines.**
   Build-time Tailwind outputs through Vite into `public/build/` and contributes only global resets, form helpers, and the utility class vocabulary. Runtime CSS lives unprocessed under `public/css/` and is linked directly from pages. Because runtime sheets are not transformed, they rely on explicit CSS custom properties instead of utilities.

2. **Design tokens are declared once via `:root` CSS variables.**
   `public/css/style.css` owns the primary/secondary colors, text, shadow, and border-radius tokens:
   ```css
   :root {
       --primary-color: #6b4c9a;
       --primary-dark: #5a3d87;
       --secondary-color: #2a8b8b;
       --secondary-dark: #1f7070;
       --white: #ffffff;
       --light-gray: #f5f5f5;
       --border-color: #2a8b8b;
       --text-dark: #333333;
       --text-light: #666666;
       --shadow: 0 2px 8px rgba(0,0,0,0.1);
       --radius: 8px;
       --radius-lg: 12px;
   }
   ```
   All subsequent rules reference these variables rather than hard-coded hex literals, so adding a theme variant means editing this single block.

3. **Global reset pattern shared across files.**
   Every major stylesheet begins with an identical reset header comment followed by `* { margin:0; padding:0; box-sizing:border-box }`, making each file self-contained and safe to include anywhere in the page.

4. **Mobile-first container convention.**
   `public/css/style.css` enforces a single-column mobile layout with a fixed-width `.container { max-width: 480px }` and applies `direction: rtl` to `body` for the Arabic locale. Larger screens are handled through `@media (min-width: ...)` blocks in feature sheets such as `person-search.css`, `scout-search.css`, `sync-monitor.css`, `report.css`, `duplicate-files-enhanced.css`, `folder-management-enhanced.css`, and `profile-search-suggestions.css`.

5. **Safe-area paddings for mobile shells.**
   `safe-area.css` declares `--safe-area-top-height` / `--safe-area-bottom-height` and renders a fixed green bar at the top; `style.css` applies them to `body` padding so Capacitor status/navigation bars never overlap content. A `keyboard-visible` modifier toggles bottom spacing when the virtual keyboard appears.

6. **Third-party dependencies kept separate.**
   Vendored minified CSS such as `cropper.min.css` sits alongside application styles. Iconography uses `material-icons.css` with `icons-fallback.css` for missing glyphs; Arabic fonts load Tajawal through `tajawal-fonts.css`.

7. **Admin vs. public separation.**
   General public pages consume `public/css/style.css` plus the feature sheets. The admin portal bundle (`mobile-app-v4/src/`) uses its own `admin.css` with a distinct teal brand palette (`--brand`, `--brand-600`, `--brand-700`, `--brand-050`, `--brand-100`, `--ok`, `--warn`, `--err`, `--info`, `--violet`, `--ink`, …) to keep admin visuals distinct from field-facing screens. Admin uses Tajawal first (`'Tajawal', 'Segoe UI', Tahoma, sans-serif`).

## Conventions and constraints

- **Utility-class surface is deliberately tiny.** Only the three Tailwind directives in `resources/css/app.css` are ever imported; `tailwind.config.js` is not authored here. Any change to Tailwind's default palette, spacing scale, breakpoints, or plugin set must be made via the vendor Breeze config and rebuilt. (Source: `vite.config.js` + `resources/css/app.css`)
- **Custom CSS is additive and scoped per feature file**, not merged through Sass/Less; naming is flat (simple `.header`, `.container`, `.form-row` classes — no BEM or modifier schemes observed beyond those).
- **Colors and radii should come from the `:root` variable blocks** in `style.css` (and `admin.css` for the admin pane); hard-coded color literals are discouraged by the centralized token structure. (Observed from `public/css/style.css`)
- **RTL direction is declared once** via `direction: rtl` on `body` in `style.css`, matching the app's primary Arabic audience (`lang="ar"` in layouts).
- **Font families**: body text uses `'Segoe UI', Tahoma, Geneva, Verdana, sans-serif`; headings can use the Tailwind/Breeze default `Figtree` (from the style block in `welcome.blade.php`) or the Tajawal family for Arabic text.
- **No enforced lint rules for CSS** were found in this repository — consistency is maintained informally via the repeated reset-header-comment pattern and the centralized `:root` variable blocks.
- **Build artifacts**: Tailwind outputs go through Vite into `public/build/`; hand-written CSS is copied untouched under `public/css/`. Both sets ship together at runtime. Note that some runtime sheets have duplicate copies under `public/css/css/` alongside their canonical location under `public/css/`.