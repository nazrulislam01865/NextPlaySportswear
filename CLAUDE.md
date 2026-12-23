# CLAUDE.md

This file provides guidance to Claude Code when working in this repository. Read it together with `AGENTS.md` before changing code. `AGENTS.md` defines the mandatory guardrails for every coding agent.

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

### Other checks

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

## Current task — Google-based customer signup and sign-in

### Required reading order

1. `AGENTS.md`
2. `docs/google-auth/GOOGLE_AUTH_IMPLEMENTATION_PLAN.md`
3. `docs/google-auth/GOOGLE_AUTH_SECURITY_AND_ARCHITECTURE.md`
4. `docs/google-auth/GOOGLE_AUTH_ACCEPTANCE_CRITERIA.md`
5. `docs/google-auth/GOOGLE_AUTH_QA_AND_GO_LIVE.md`

These documents were drafted from the supplied project archive. The archive is a snapshot, not proof that the developer's current working tree is identical. Start by confirming the actual repository root (`artisan`, `composer.json`, `routes/web.php`) and auditing current source before editing.

### Execution requirements

1. Create a concise baseline inventory of auth routes, controllers, services, views, middleware, provider packages, migrations, and tests. Search the current tree for existing Socialite/OAuth work before adding anything.
2. Confirm the working tree and existing unrelated changes. Do not overwrite or stage unrelated work.
3. Add the official `laravel/socialite` package only after checking its Laravel 13 compatibility and reviewing the resolved dependency tree/advisories. The archive currently has no Socialite package.
4. Implement the additive provider-identity schema and service/controller integration in the phases in the Plan. Keep all provider logic server-side.
5. Keep Google authentication customer-only. Preserve customer/admin guard isolation, active/suspension checks, session rotation/versioning, safe redirects, referrals, guest-cart claiming, and the welcome-email event lifecycle. Keep login and registration intents separate: the login-page Google action must not create accounts; registration must be a CSRF-protected POST with accepted Terms/Privacy consent stored server-side for a short period.
6. Do not remove or bypass local email-code registration. A trusted Google identity with `email_verified=true` is a separate, valid proof of ownership; persist `email_verified_at` and run the existing verified-user event once.
7. Add focused automated tests before considering implementation complete. Use fake Socialite responses; never make Google network calls from tests.
8. Run the complete QA matrix and inspect the final diff. Record which checks genuinely ran and which require a real Google Console account or HTTPS deployment.
9. Finish with a report: files changed, migration name, OAuth routes, UI entry points, security decisions, tests run/results, browser/real-provider results, deployment variables required, and anything blocked or unverified.

### Expected architecture (decision baseline)

- Use Laravel Socialite's built-in Google driver with the browser session's OAuth state verification enabled. Do not use `stateless()` for these web routes.
- Resolve linked accounts by Google's stable OpenID Connect `sub` (`Socialite` `getId()`), never by email alone.
- Require an email address and the raw Google `email_verified === true` claim. The current Socialite Google provider maps the Google subject to the user ID and exposes the raw claim through its raw user data; verify this mapping in the installed lockfile version.
- Add a `social_accounts` table with provider/subject uniqueness and one-provider-per-user uniqueness. Do not store access, refresh, or ID tokens when the only purpose is authentication.
- For first-time email matching, only link to a pre-existing, active `customer` with a locally verified email. Never link to admin, suspended/inactive, or locally unverified accounts. Do not overwrite the local profile from Google on subsequent logins.
- Keep sign-in and registration intents distinct. Login intent may authenticate/link an eligible existing customer but must not create a new account. Registration intent must be initiated by a CSRF-protected POST that validates accepted Terms and Conditions / Privacy Policy consent. Validate the short-lived server-side intent after the OAuth callback; never trust callback query parameters for intent or consent.
- Create new accounts through `CustomerRegistrationService` or a carefully extended equivalent; assign only the customer role; generate a cryptographically random unusable local password; persist `email_verified_at`; dispatch `Verified` once; and retain referral attribution for new referral customers.
- Authenticate through `Auth::guard('web')`, regenerate the session, update `last_login_at`, and preserve `StorefrontRedirect` handling.

### Google configuration

Add only placeholders to `.env.example` and add the corresponding mapping to `config/services.php`:

```dotenv
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
```

The redirect URI is an operator-provided exact callback URL, for example:

```text
https://YOUR-PUBLIC-HOST/auth/google/callback
```

Never read or print the real `.env`. The operator creates the OAuth client in Google Cloud Console, adds the exact authorized redirect URI, configures the consent screen/test users, and supplies the values through the deployment secret manager or an approved manual secret process.

## Database and secret protection

- Never read, print, copy, log, edit, upload, or commit `.env`, `.env.*`, credentials, client secrets, private keys, database dumps, or production configuration.
- Do not run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `schema:drop`, destructive seeders, raw `DROP`, `TRUNCATE`, bulk `DELETE`, or remove database files.
- New migrations must be additive and reversible. Tests must use the enforced in-memory SQLite database only.
- Before any migration against a persistent database, stop and provide the migration command for the operator. Require their verified backup and explicit approval for that exact environment before execution.
- Do not weaken existing `.claude`/Codex permission protections. The supplied archive did not contain a `.claude/` configuration directory or hook; verify the developer's actual working tree rather than assuming a protection hook is active. Never claim a hook is loaded unless you have verified it.
