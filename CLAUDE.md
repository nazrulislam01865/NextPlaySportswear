# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> Read it together with `AGENTS.md` (conventions, scope, accessibility, and safety rules for all agents) before changing any code. The "Current task" section further down is the active work item; the Commands and Architecture sections apply to all work.

## Commands

### PHP binary

The project needs PHP `^8.3`. Plain `php` is **not** on PATH in the Bash tool's non-interactive shell, and XAMPP's `/Applications/XAMPP/xamppfiles/bin/php` is 8.1 (too old). Use Homebrew's binary explicitly:

```bash
PHP=/opt/homebrew/opt/php@8.3/bin/php   # php@8.4 is also installed
```

### Tests — read before running anything

`bootstrap/cache/config.php` exists and points at the developer's real local MySQL database. Tests use `RefreshDatabase`, so a plain `php artisan test` loads the cached config and **wipes the real database** (this has already happened once). Always bypass the cached config and route cache:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-r.php $PHP -d memory_limit=2G artisan test --filter=OrderManagementTest
```

With the overrides, `phpunit.xml` applies (sqlite `:memory:`, array cache/mail/session, sync queue). Do not use `composer test` (its `config:clear` deletes the developer's cached config).

Other test layers:

- `tests/Unit`, `tests/Feature`: PHPUnit suites (`--testsuite=Unit` / `--testsuite=Feature`).
- `tests/Regression/*.php` and `tests/Support/*_check.php`: standalone PHP scripts that read source/Blade/CSS files and assert on markup. They do not boot Laravel; run each one directly: `$PHP tests/Regression/AccountIssuesSourceTest.php`. A non-zero exit means failure.
- `tests/frontend/*.test.mjs`, `tests/js/*.test.mjs`: Node built-in test runner (`node --test tests/frontend/<file>.test.mjs`). These are also source-level assertions.
- `tests/frontend/*.py`: browser QA scripts that need a running app.

### Build, format, lint

```bash
npm run build                                   # Vite production build (public/build)
npm run dev                                     # Vite dev server
python3 deploy/build-storefront-typography.py   # regenerate public/css/storefront-typography.css
vendor/bin/pint path/to/File.php                # Laravel Pint formatter
$PHP -l path/to/File.php                        # syntax check
```

## Architecture

### Request boundaries (`routes/web.php`, `routes/api.php`, `bootstrap/app.php`)

- **Two auth guards.** `web` is for customers and `admin` is for staff. Admin routes are under `/admin` (`admin.` names) behind `admin.hidden`, `auth:admin`, `admin`, `admin.permission` (RBAC through `AdminRole`/`AdminPermission`), and `admin.activity`. Customer account routes are under `/account` (`account.` names) behind `not.admin`, `auth:web`, `customer`, and `verified`.
- **Checkout** (`/checkout`) is also gated by `EnsureCheckoutIsOpen`. It reads `STOREFRONT_CHECKOUT_ENABLED` and fails closed. It runs before auth through the middleware priority list.
- `EnforceCustomerSessionVersion` is appended to every web request. A password reset bumps the user's security version and kills older sessions.
- `routes/api.php` holds only the inbound **FlowTrack** integration endpoints (`VerifyFlowTrackIntegration` middleware). Outbound sync lives in `app/Services/Integrations/FlowTrack/` (order/inquiry payload factories and sync managers), with artisan diagnostics in `app/Console/Commands/FlowTrack*`.
- Stripe webhooks are CSRF-exempt at `webhooks/stripe`.

### Backend layering

- Controllers are thin and grouped by area: `Admin/`, `Storefront/` (with `Account/`, `Auth/`, `Checkout/`), `Api/`, `Payments/`, and `Webhooks/`. Validation goes in `app/Http/Requests`. Business logic goes in `app/Services/<Domain>/` (Artwork, BulkQuote, Cart, Catalog, Checkout, Order, Payments, Referrals, Rewards, Shipping, Storefront, …).
- `CustomerAccountService` builds the My Account page data, including counts and summaries. Blade should not compute these.
- Payments: `app/Payments/PaymentGatewayManager` with `Gateways/StripeGateway` and `ManualGateway`. Orchestration, audit, and refund sync are in `app/Services/Payments/`. Server-side services always recalculate prices; never trust browser pricing.
- Customer files (artwork, proofs, invoices, return evidence) are private. Downloads go through authenticated controllers plus `app/Policies/Order*Policy`, never public storage URLs.

### Frontend

- Blade + Alpine.js + Tailwind 3. There are two Vite entry pairs: `resources/{css,js}/storefront.*` and `resources/{css,js}/admin.*`.
- Besides Vite, `resources/views/components/layouts/storefront.blade.php` loads many **directly served** files from `public/css/` and `public/js/` on specific pages, each with a hand-maintained `?v=` cache-busting query. Change a `?v=` value only when the file itself changes.
- `public/css/storefront-typography.css` is generated from `resources/css/storefront-typography.css` by the Python script above. Never hand-edit it.
- Blade components live under `resources/views/components/{storefront,admin,admin-modern,shared,layouts,emails}`. My Account pages are composed from `components/storefront/account/` (`page`, `frame`, `shell`, `sidebar`, …) and the views in `resources/views/storefront/account/`.

### Docs

`docs/` has one dated implementation note per past change, for example `CHECKOUT_FOUR_STAGE_CORRECTIONS_2026_10_31.md`. Search it for the feature you are touching before changing behavior. These notes are history, not specs to re-apply.

---

# Current task

## 1. Task

Implement the five My Account issues documented in the user-supplied **`nextplay Issue list.docx`**. The issue document is an external task reference and may not exist inside the repository. Its screenshots are part of the requirements:

- **Page 1, issue 1:** show uploaded artwork in the customer's order-item details; offer a download when it cannot be previewed.
- **Page 1, issue 2:** add show/hide password controls to the Profile & Security password form.
- **Page 1, issue 3:** make My Account metric/counter cards consistent with the Bulk Quotes counter-card design.
- **Page 2, issue 4:** prevent the Artwork Approvals status dropdown from changing width/height when a multi-word status is selected; keep options on one line.
- **Page 2, issue 5:** stop rendering Refer a Friend section headings in all capitals; use the normal casing of the other account sections.

Do not expand this task into a general My Account redesign. Implement only what is required to resolve these issues and preserve existing page structure, theme, font, navigation, behavior, and backend contracts.

## 2. Required reading

Read in this order:

1. `AGENTS.md`
2. `docs/implementation/NEXTPLAY_ACCOUNT_ISSUES_IMPLEMENTATION_PLAN.md`
3. `docs/implementation/NEXTPLAY_ACCOUNT_ISSUES_ACCEPTANCE_CRITERIA.md`
4. `docs/implementation/NEXTPLAY_ACCOUNT_ISSUES_REFERENCE_MAP.md`
5. `docs/implementation/NEXTPLAY_ACCOUNT_ISSUES_QA.md`

Also inspect the existing project documents referenced in the Reference Map. They are historical implementation context and design constraints, not permission to reintroduce old layouts.

## 3. Repository facts already verified

The supplied archive is a Laravel 13 application using PHP `^8.3`, Blade views, Alpine.js `^3.15`, Tailwind CSS `^3.4`, and Vite `^8`. Customer My Account pages are Blade-based; do not introduce a React/Vue rewrite.

The storefront entry points include:

- Shared page/frame: `resources/views/components/storefront/account/`
- Customer account pages: `resources/views/storefront/account/`
- Storefront styles: `resources/css/storefront.css`, `resources/css/storefront-theme.css`, and `resources/css/storefront-typography.css`
- Storefront JavaScript: `resources/js/storefront.js`
- Vite entry: `resources/js/app.js` and the `@vite` declarations in the storefront layout
- Account dropdown enhancement: `public/js/bulk-quote-selects.js` and `public/css/nextplay-select-ui.css`
- Typography generation: `deploy/build-storefront-typography.py`

This working copy has `vendor/` and `node_modules/` installed and a local `.env` (never read it). The local database is real developer data, not disposable; see the test warning under Commands. A running app and browser session are not guaranteed. Do not claim runtime or browser checks passed unless you actually executed them.

## 4. Execution requirements

1. Start by checking the actual working tree and current source. Do not assume the uploaded archive is identical to the developer's current working copy.
2. Make a concise baseline inventory of the five issue areas and existing tests before editing.
3. Follow the implementation phases in the Plan in order. Keep each change scoped and preserve the existing route names, middleware, validation, ownership policies, and service-layer responsibilities.
4. Implement the fixes; do not stop after writing another plan or merely describing the solution.
5. Add or update regression tests with the code. Update old assertions that explicitly require the incorrect all-uppercase referral title.
6. Run the checks in the QA document. Distinguish checks that ran and passed from checks that could not run because dependencies or services were unavailable.
7. Review the final diff for unintended files, generated artifacts, secrets, route changes, migrations, and styling leaks into non-account pages.
8. Finish with a concise implementation report: files changed, behavior fixed per issue, tests run and results, and anything not verified.

## 5. Start in Claude Code desktop

Open the actual NextPlay repository folder in the Claude Code desktop app. Confirm the project root is the folder containing `artisan`, `composer.json`, and this `CLAUDE.md`. Before implementation, confirm that `.claude/settings.json` is loaded and that the protection hook is active. Use the task prompt from the user in the Claude Code chat; do not require a terminal-launch command.

Do not switch to Auto or bypass-permissions mode for this task. Keep normal permission prompts enabled. Never choose “Yes, and don't ask again” for database, shell, environment, deployment, or file-cleanup operations.

## 6. Completion rule

The task is complete only when all five issue groups satisfy the acceptance criteria, all relevant existing and new tests pass (or a specific environment blocker is documented), the production frontend build succeeds, and desktop/mobile visual checks have been performed in a running authenticated application. A source-only static check is not a substitute for verifying the user-visible dropdown, image preview fallback, password toggles, and card layouts in a browser.


## 7. Database and secret-file protection (mandatory)

Read `docs/security/NEXTPLAY_CLAUDE_DATABASE_AND_ENV_SECURITY.md` before running any command that could touch application data or environment files.

- The project-level `.claude/settings.json` deny rules and `PreToolUse` guard are mandatory. Do not remove, weaken, bypass, or disable them to make a command run.
- Never read, print, copy, log, upload, edit, or commit `.env`, `.env.*`, credentials, private keys, database dumps, or production configuration. Use `.env.example` only as a schema reference if the file permission rules permit it; never infer or reveal secret values.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `schema:drop`, destructive seeders, raw `DROP`, `TRUNCATE`, bulk `DELETE`, or remove SQLite/database files.
- Do not connect to production or a database containing real customer/order/payment data. Use a disposable local database or a sanitised development clone with a restricted database account.
- Before any schema migration, data migration, seeder, cleanup, or database test that is not isolated, stop and ask the user to run/approve it manually after confirming the target database and a verified backup. Do not treat a Claude approval click as a backup.
- Never run `chmod`, `chflags`, `sudo`, or other commands to weaken file protection or change environment-file permissions.
- If a task cannot be completed without a blocked database or `.env` operation, stop, explain the exact blocker, and provide the safe manual step. Do not work around the guard.

