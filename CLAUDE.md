# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository. Read it together with `AGENTS.md` before changing code. `AGENTS.md` defines the mandatory guardrails for every coding agent.

## Commands

### PHP binary

The project requires PHP `^8.3`. The previous project guidance identified Homebrew's PHP binary as:

```bash
PHP=/opt/homebrew/opt/php@8.3/bin/php   # php@8.4 may also be installed
```

First inspect the current machine and working tree. Do not assume this absolute path exists in another environment. Do not use XAMPP PHP 8.1 for this Laravel 13 project.

### Tests — safety requirement

The project's `tests/TestCase.php` refuses to run tests unless the active test database is in-memory SQLite. It deliberately bypasses cached config/routes/events. The repository's `bootstrap/cache/config.php` may contain a developer's real local MySQL configuration. A plain test command or a cached bootstrap can cause `RefreshDatabase` to touch the wrong database.

Use the safe command pattern below from the repository root, after verifying the PHP binary:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php \
APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php \
APP_EVENTS_CACHE=/tmp/nextplay-none-events.php \
$PHP -d memory_limit=2G artisan test --filter=GoogleCustomerAuthenticationTest
```

Run the relevant existing test classes with the same cache-bypass prefix:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php APP_EVENTS_CACHE=/tmp/nextplay-none-events.php $PHP -d memory_limit=2G artisan test tests/Feature/AuthenticationSeparationTest.php tests/Feature/CustomerEmailVerificationTest.php tests/Feature/CustomerPasswordResetTest.php tests/Feature/CustomerSuspensionTest.php tests/Feature/Storefront/RegistrationFinalPasswordAndThrottleTest.php tests/Feature/Storefront/CustomerRememberMeTest.php
```

Do **not** use `composer test`. Its script runs `artisan config:clear`, which removes the developer's cached configuration. Never point PHPUnit or a database client at a persistent local, staging, or production database.

### Dev server and other checks

`composer dev` runs `artisan serve`, the queue listener, pail, and Vite together. `tests/frontend/` mixes `node --test` files (`*.test.mjs`) with Python browser QA scripts (`*-browser*.py`); run a single one by path.

```bash
npm run build
node --test tests/frontend/customer-registration.test.mjs
node --test tests/frontend/customer-auth-inline-validation.test.mjs
vendor/bin/pint --test app/Http/Controllers/Storefront/Auth app/Services/Auth app/Models
$PHP -l path/to/changed.php
composer audit
```

Run only checks relevant to the final changed files. If a dependency or browser is unavailable, report that exact blocker rather than claiming success.

## Architecture reference

### Request boundaries

- `routes/web.php` separates admin routes from storefront routes.
- Customer login uses the `web` session guard. Admin login uses the `admin` session guard. Both use the `User` model/table but must remain independent.
- Customer account and checkout routes are protected by `not.admin`, `auth:web`, `customer`, and `verified` middleware.
- `EnforceCustomerSessionVersion` is appended to the web middleware stack. New customer login flows must regenerate the session and allow this middleware to bind `auth_session_version` on the response.
- `StorefrontRedirect` captures and sanitizes same-origin storefront destinations. Never use a raw callback query value as a post-login redirect.

### Registration and verification

- `RegisteredUserController` renders and stores regular/referral registration.
- `RegistrationEmailCodeController` owns the session-bound six-digit email-code challenge used before local account creation.
- `RegisterRequest` normalizes/validates local registration fields.
- `CustomerRegistrationService` persists customer users and referral attribution inputs.
- `User` implements `MustVerifyEmail`. `EmailVerificationController` verifies signed links for the legacy/ongoing email-change flow.
- `Verified` is listened to by `SendWelcomeEmailAfterVerification`, which sends the welcome message once using `welcome_email_sent_at`.
- `Login` events are used to claim the current guest cart through `CartService`.

### Frontend

- Customer login and registration are Blade views at `resources/views/storefront/auth/login.blade.php` and `register.blade.php`.
- Referral signup is a separate Blade view at `resources/views/storefront/referral/register.blade.php` but shares the email-code and registration services.
- Auth styling is project-authored. Preserve `np-auth-proto`, the referral page layout, existing fonts/theme, and the current email/OTP/password UX.
- Do not add a browser-side Google Identity Services SDK for this server-side Socialite flow.

## Google customer authentication (implemented)

Google sign-up/sign-in is already built; extend it, don't re-create it. `README.md` still describes it as unbuilt and points to `docs/google-auth/*`, but that directory does not exist and `laravel/socialite` is already in `composer.json`/`composer.lock`.

- Routes (`routes/web.php`, `throttle:google-auth`, prefix `auth/google`): `GET redirect` (sign-in only), `POST register` (CSRF; Terms/Privacy validated by `GoogleRegistrationStartRequest`), `GET callback`.
- Code: `Storefront/Auth/GoogleAuthenticationController`; `app/Services/Auth/{GoogleCustomerAuthenticationService,GoogleIdentity,GoogleAuthenticationFlow,GoogleAuthenticationException}`; migration `2026_12_23_000001_create_social_accounts_table`; `CaptureCartSessionForLogin` middleware for guest-cart handling.
- Tests: `tests/Feature/Storefront/GoogleCustomer{Authentication,Registration}Test.php` using `tests/Support/InteractsWithGoogleOAuth.php` (fake Socialite; never call Google).
- Config: the `google` block in `config/services.php` reads `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` (exact callback URL, e.g. `https://HOST/auth/google/callback`). Google auth is off while any is empty. Only placeholders belong in `.env.example`; the operator supplies real values.

Invariants to preserve:

- Server-side Socialite with session state verification: no `stateless()`, no browser-side Google SDK. Customer-only; never touch the `admin` guard.
- Match linked accounts by Google `sub` (`getId()`), never by email alone. Require raw `email_verified === true`. Store no OAuth tokens.
- First-time email linking only to an active, locally verified `customer`. Never link admin, suspended, or unverified accounts; never overwrite the local profile from Google.
- Login intent must not create accounts. Registration intent is a CSRF POST with server-side stored consent, re-validated after the callback. Never trust callback query params for intent, consent, or redirects (use `StorefrontRedirect`).
- New accounts go through `CustomerRegistrationService`: customer role only, random unusable password, `email_verified_at` set, `Verified` dispatched once, referral attribution kept. Local email-code registration stays intact.
- Sign in via `Auth::guard('web')` with session regeneration and `last_login_at` update.
- Real Google callback verification needs an HTTPS host and an OAuth client created in Google Cloud Console; it cannot be verified locally.

## Database and secret protection

- Never read, print, copy, log, edit, upload, or commit `.env`, `.env.*`, credentials, client secrets, private keys, database dumps, or production configuration.
- Do not run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `schema:drop`, destructive seeders, raw `DROP`, `TRUNCATE`, bulk `DELETE`, or remove database files.
- New migrations must be additive and reversible. Tests must use the enforced in-memory SQLite database only.
- Before any migration against a persistent database, stop and provide the migration command for the operator. Require their verified backup and explicit approval for that exact environment before execution.
- Do not weaken existing `.claude`/Codex permission protections. A `PreToolUse` Bash guard (`.claude/hooks/security_guard.py`) is active and blocks commands whose text matches destructive or config-clearing patterns, including merely mentioning them in a heredoc. Don't work around it; use the Edit/Write tools for file changes.


## Internal order lifecycle email redesign (active task)
NPS-EMAIL-02: ALL four designs for order team and configured forwarding addresses only, never customers. Read root AGENTS.md Section 9 and every document in docs/order-lifecycle-email-redesign/README.md. Prior customer email redesign is historical. Keep existing customer mail delivery and data projections unchanged; preserve unrelated quote/contact forwards and all security/test protections. Use immutable four reference images and offline gallery. The screenshot artwork/dispatch customer copy must receive owner-approved staff-safe wording/destinations before release; do not implement customer receipt/ratings or mutate state via link. Follow integration contract, forwarding security, acceptance checklist and Codex prompt. Staff-only payment requires authoritative verified full settlement, proof must be current pending and dispatch first confirmed shipment. After-commit idempotency per event and recipient, no customer marker reuse. Do not modify the prototype. Test with fake mail and isolated in-memory SQLite, no production deployment.
