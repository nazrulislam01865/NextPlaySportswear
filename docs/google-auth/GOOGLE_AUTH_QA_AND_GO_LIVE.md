# Google Customer Authentication — QA and Go-Live Runbook

## 1. Safety rules before QA

The supplied `CLAUDE.md` identifies a real local MySQL risk: the cached `bootstrap/cache/config.php` may point to persistent developer data, while tests use `RefreshDatabase`. The project's test base also contains a safety check intended to require in-memory SQLite.

Therefore:

- Never run plain `php artisan test` without the cache-bypass prefix below.
- Never run `composer test`; its script calls `artisan config:clear` and may delete the developer's cached config.
- Never read or print `.env` or `.env.*`.
- Never point PHPUnit, Artisan, or a database client at local persistent, staging, or production data.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `schema:drop`, destructive seeders, raw `DROP`, `TRUNCATE`, or bulk `DELETE`.
- Never execute the production migration or deploy from the coding-agent session. A named operator must verify backup, target, approval, and change window.
- Keep any existing `.claude`/Codex permission guard enabled. The supplied archive did not contain a `.claude/` directory, so inspect the live repository rather than assuming its hook/settings are active.

## 2. Local prerequisites and safe command pattern

Use a PHP binary that is actually installed and satisfies PHP `^8.3`. Earlier project guidance identified Homebrew PHP 8.3 at:

```bash
PHP=/opt/homebrew/opt/php@8.3/bin/php
```

Check that exact path without printing environment values:

```bash
"$PHP" -v
composer --version
node --version
npm --version
```

Do not use the XAMPP PHP 8.1 binary for Laravel 13. If the Homebrew path is unavailable, locate a supported PHP 8.3+ binary and document which one was selected.

For every Artisan test command use:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php \
APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php \
APP_EVENTS_CACHE=/tmp/nextplay-none-events.php \
$PHP -d memory_limit=2G artisan test
```

The environment overrides intentionally force Laravel to ignore potentially stale cached bootstrap files so `phpunit.xml` and the test environment can select SQLite `:memory:`. The test base is expected to abort unless the database is isolated. If the safety guard fails, stop; do not work around it.

## 3. Automated QA matrix

Run in stages and keep the raw command output for the task report. Never claim a check passed unless it was actually executed.

### 3.1 Dependency/config validation

```bash
composer validate --strict
composer show laravel/socialite
composer audit
```

Expected:

- `laravel/socialite` is installed and its resolved version supports the live Laravel/PHP version.
- No unresolved applicable security advisory remains.
- `composer.lock` is updated and committed alongside `composer.json`.
- `.env.example` contains placeholders only.
- `config/services.php` maps Google config without embedding credentials.

If composer audit reports advisories, assess whether they apply to the installed version and transitive dependencies. Do not suppress the audit or claim it is clean without recording the actual result.

### 3.2 New Google auth feature tests

Use the test class names actually created in the implementation; example:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php APP_EVENTS_CACHE=/tmp/nextplay-none-events.php $PHP -d memory_limit=2G artisan test --filter=GoogleCustomerAuthenticationTest
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php APP_EVENTS_CACHE=/tmp/nextplay-none-events.php $PHP -d memory_limit=2G artisan test --filter=GoogleCustomerRegistrationTest
```

All Google tests must fake Socialite or inject a deterministic provider response. They must not contact real Google endpoints.

Minimum scenarios:

- sign-in redirect route uses Google and requests only required scopes;
- registration POST requires CSRF and accepted terms;
- missing/expired intent is rejected;
- invalid/missing state is rejected;
- valid verified `sub` maps to existing linked customer;
- login intent with unknown Google identity creates no local user;
- registration intent creates a new active customer;
- missing/invalid email or missing/false/non-boolean `email_verified` is rejected;
- missing/empty `sub` is rejected;
- matching verified active customer is linked once;
- matching locally unverified customer is not linked;
- matching admin or suspended/inactive customer is never authenticated;
- a provider identity already linked to another local user cannot be reassigned;
- provider email changes do not change the local account mapped to an existing `sub`;
- duplicate email/identity and simulated concurrent unique conflicts do not create duplicates;
- `email_verified_at` is persisted even when the email-verification config is enabled;
- `Verified` is dispatched once for a newly created customer and not for an already verified customer link;
- `last_login_at`, web guard, session ID rotation, session-version binding, intended redirect, and guest-cart event work;
- referral attaches only to a newly created account;
- random password is hashed; no provider token is stored;
- no token, OAuth code, raw claims, session ID, or email is written to application logs;
- cancellation, provider error, missing config, and invalid state return safe messages.

### 3.3 Existing auth regression tests

Run the existing authentication tests and Google tests together. The exact command below uses files present in the supplied archive; confirm names still exist in the current working tree before running.

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php APP_EVENTS_CACHE=/tmp/nextplay-none-events.php $PHP -d memory_limit=2G artisan test \
  tests/Feature/AuthenticationSeparationTest.php \
  tests/Feature/CustomerEmailVerificationTest.php \
  tests/Feature/CustomerSuspensionTest.php \
  tests/Feature/Storefront/CustomerRememberMeTest.php \
  tests/Feature/Storefront/PreRegistrationEmailCodeTest.php \
  tests/Feature/Storefront/RegistrationFinalPasswordAndThrottleTest.php \
  tests/Feature/Storefront/RegistrationOtpRateLimitTest.php
```

Also run relevant password reset feature tests if they are present in the live tree. Confirm the full auth behavior remains intact:

- password login and remember-me;
- OTP send/verify/change/resend/throttle;
- local registration and terms acceptance;
- referral registration and first-customer referral eligibility;
- email verification and welcome email idempotency;
- password reset and password-change session invalidation;
- inactive/suspended customer denial;
- customer/admin guard separation and RBAC.

### 3.4 PHP lint and formatting

```bash
$PHP -l app/Http/Controllers/Storefront/Auth/GoogleAuthenticationController.php
$PHP -l app/Services/Auth/GoogleCustomerAuthenticationService.php
$PHP -l app/Models/SocialAccount.php
vendor/bin/pint --test app/Http/Controllers/Storefront/Auth app/Services/Auth app/Models
```

Adjust paths to the actual files added. Run Pint only in `--test` mode for QA; format only files touched by this task if required.

### 3.5 Frontend regression and build

```bash
node --test tests/frontend/customer-registration.test.mjs
node --test tests/frontend/customer-auth-inline-validation.test.mjs
node --test tests/frontend/auth-visual-consistency.test.mjs
npm run build
```

Run `npm run build` once after final UI changes. Confirm no generated static files or unrelated compiled bundles are committed unless the repository's deployment convention requires them.

### 3.6 Full suite

After the focused tests pass, run the complete PHPUnit suite using the same safe cache-bypass prefix:

```bash
APP_CONFIG_CACHE=/tmp/nextplay-none.php APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php APP_EVENTS_CACHE=/tmp/nextplay-none-events.php $PHP -d memory_limit=2G artisan test
```

If the suite is too long or an environmental dependency is missing, record exactly what ran and what did not. Do not imply the entire test suite passed based on a focused subset.

## 4. Browser QA (mocked and real-provider are different gates)

### 4.1 Local/mock browser QA

Run the app against the isolated local test/development setup approved for browser testing. Do not point it at live customer data. Use provider mocks or a dedicated test provider mode that cannot be enabled in production.

Check at desktop, tablet, and narrow mobile widths:

- Login: Google button, local email/password form, remember me, reset link, errors, registration link.
- Standard registration step 1: email OTP form remains intact; Google registration form is separate; terms checkbox blocks Google redirect when unchecked.
- Registration steps 2 and 3: Google button is absent; OTP resend, change email, name/password, terms, and submit actions still work.
- Referral registration step 1: Google option is visible and terms-gated; referral offer and conditions remain visible.
- Referral registration steps 2 and 3: existing referral and local form behavior remains unchanged.
- Google cancellation/error: clear recovery message; local login/register remains usable.
- Keyboard-only navigation: logical tab order, visible focus, accessible name, no nested forms, no accidental local form submission.
- Browser console/network: no client secret, access token, ID token, raw provider response, or unexpected third-party SDK request.
- Responsive behavior: no horizontal overflow, clipped labels, hidden consent text, or inaccessible error messages.

A mocked callback proves controller/service behavior only. It does not prove the Google Console configuration, OAuth state round trip, HTTPS callback, DNS, cookie policy, trusted proxy, or real provider consent page.

### 4.2 Real Google staging QA

Perform only after staging is reachable over HTTPS and the owner has configured a Google OAuth client. Use a designated test Google account, not an employee's primary account.

Required real-provider checks:

1. Start sign-in from `/login`; consent/account selection opens at Google.
2. Return to the exact configured callback URI; state is accepted and the active customer is signed in.
3. Cancel at Google; user returns safely and remains a guest.
4. Start registration with terms unchecked; the app blocks the redirect.
5. Start registration with terms accepted; callback creates exactly one customer and one social-account mapping.
6. Sign out and sign in again; the same `sub` maps to the same local user without creating another account.
7. Test a known eligible existing verified customer using a separate test record; mapping attaches once and local profile/password remain unchanged.
8. Test an unknown Google identity from the login page; it does not create an account.
9. Confirm referral registration attaches only to a genuinely new customer and is not applied to an existing account.
10. Verify the session cookie is secure/appropriate for HTTPS, session ID rotates, customer account pages work, and guest cart behavior remains correct.
11. Verify provider and application logs contain no codes, tokens, session IDs, raw claims, or unnecessary personal data.
12. Confirm OAuth errors and user cancellation do not leave stale registration intent/consent in the session.

Record environment, date, test-account alias (never its email), scenario, result, and issue link. Do not store test credentials or user tokens in the QA record.

## 5. Google Cloud Console setup (operator-owned)

The coding agent must not invent or access client secrets. The owner/operator performs these steps:

1. Select or create the correct Google Cloud project owned by the business.
2. Configure the OAuth consent screen/app branding and user support information.
3. Configure the publishing/test-user status appropriate to the staging test. Add only designated test users while the app remains in testing.
4. Create an OAuth 2.0 client of the appropriate web application type.
5. Add the exact staging callback URI as an authorized redirect URI. Example shape only:

   ```text
   https://YOUR-STAGING-HOST/auth/google/callback
   ```

6. Add the required authorized domain(s) and verify domain ownership where Google requires it.
7. Do not request broad Google API scopes. The app only needs OpenID identity, email, and profile for sign-in.
8. Store client ID and secret in the deployment secret manager or approved environment configuration process. Do not paste them into chat, source code, screenshots, Git, or issue trackers.
9. Set `GOOGLE_REDIRECT_URI` to the exact deployed callback URI and confirm the app's `APP_URL`, HTTPS/proxy configuration, session cookie security, and route host behavior are correct.
10. Verify that staging is not inadvertently using a production client secret or production callback URI.

Placeholder keys for `.env.example` only:

```dotenv
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
```

## 6. Staging deployment sequence

The coding agent prepares code and migration files only. A deployment operator performs persistent-environment operations after approval.

1. Review the release commit and full diff; confirm no secrets or unrelated work.
2. Confirm a verified, restorable database backup for the exact staging target.
3. Confirm the migration is additive and reversible, and that it creates only `social_accounts` and its indexes/constraints.
4. Confirm the current application and database engine versions support the migration.
5. Apply the migration in staging using the team's standard deployment process. Do not use destructive migration commands.
6. Provide Google OAuth config through the secret manager/environment process; do not print values.
7. Deploy the application code and clear only approved application caches using the normal release process.
8. Run health checks and the real-provider test list in Section 4.2.
9. Review application logs and failed OAuth outcome counts without exposing personal data.
10. Obtain technical, security, QA, and product sign-off before production.

## 7. Production release checklist

- [ ] Exact production callback URI registered in Google Cloud Console.
- [ ] Production client ID/secret stored in the approved secret manager.
- [ ] `GOOGLE_REDIRECT_URI` matches the authorized URI exactly.
- [ ] HTTPS and secure session cookie behavior confirmed.
- [ ] Production database backup verified and restore owner named.
- [ ] Additive migration reviewed and approved.
- [ ] Migration run by deployment operator, not the coding agent.
- [ ] New OAuth routes remain under `guest:web` / `not.admin`.
- [ ] Production `composer.lock` contains the reviewed Socialite version.
- [ ] `composer audit` result reviewed.
- [ ] No development/test provider mocking enabled.
- [ ] A designated production smoke test completed without creating unintended customer data.
- [ ] Monitoring/logging does not capture secrets, callback query strings, tokens, or raw claims.
- [ ] Rollback owner and steps are confirmed.

## 8. Rollback strategy

Rollback must be a controlled release operation, not an improvised database reset.

Preferred order:

1. If a provider configuration issue occurs, disable the Google entry buttons and OAuth start routes through an approved feature/config switch while leaving local email/password login and registration operational.
2. Keep existing `social_accounts` rows intact while investigating unless there is a documented data-retention reason to remove them.
3. Revert the application code to the previous release if required.
4. Do not immediately drop the `social_accounts` table in production. First verify no live code version depends on it and confirm the data-retention and rollback implications with the database owner.
5. If a schema rollback is approved, take/verify backup and use the migration rollback specifically for the new migration under operator control. Never use `migrate:refresh`, `migrate:reset`, or `db:wipe`.
6. If local email/password authentication or registration is affected, disable the Google feature first and restore the last known good application release. Do not alter customer credentials or accounts to work around the issue.

Because Google sign-in is additive, the existing local authentication path must remain usable during a provider outage or feature rollback.

## 9. Monitoring after release

Monitor only aggregate or minimally identifying events:

- OAuth start count and completion rate;
- user cancellations;
- invalid state / expired intent counts;
- missing or unverified email rejection counts;
- provider/network errors;
- new customer creation count;
- existing customer linking count;
- duplicate identity/unique conflict count;
- inactive/suspended account rejection count.

Do not log raw callback URLs/query strings, authorization codes, access/refresh/ID tokens, provider payloads, email addresses, Google `sub`, session identifiers, or client secrets. Define alert thresholds with the operations team; do not invent a threshold in code without product/operations agreement.

## 10. Final implementation report template

The coding agent must finish with a report in this shape:

```text
Feature: Google customer sign-up/sign-in

Files changed:
- ...

Routes:
- ...

Database:
- Migration: ...
- Constraints: ...

Security decisions:
- ...

Automated checks:
- PASSED: ...
- FAILED: ...
- BLOCKED: ...
- SKIPPED: ...
- NOT RUN: ...

Browser QA:
- Local/mock: ...
- Real Google staging: ...

Deployment handoff:
- Required variables: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI
- Google Console owner: ...
- Migration operator/approval: ...
- Backup verified: yes/no/not applicable

Remaining risks or blockers:
- ...
```
