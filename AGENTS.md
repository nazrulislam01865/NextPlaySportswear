# NextPlay — Agent Instructions

These are the repository-level instructions for Codex and other coding agents. Read this file before editing code. For the active internal order-lifecycle email redesign, follow Section 9 and read `docs/order-lifecycle-email-redesign/README.md` plus every required specification it links. `CLAUDE.md` is a Claude Code companion file; Codex must not depend on it for task instructions. The Google OAuth sections below are historical feature-specific guardrails and apply only when modifying that authentication feature.

## 1. Verified project conventions

- Backend: Laravel 13, PHP `^8.3`, Eloquent, Form Requests, policies, named routes, services, and Blade components.
- Frontend: Blade + Alpine.js + Tailwind CSS + project-authored CSS; Vite builds the storefront bundle.
- The application has two session guards sharing the `users` model/table: `web` for customers and `admin` for staff. They must remain independent.
- Customer routes are grouped under `not.admin`, `auth:web`, `customer`, and, for account/checkout, `verified` middleware. Admin routes use their own admin middleware and RBAC.
- Customer registration is email-first and session-bound. It uses `RegistrationEmailCodeController`, `RegisterRequest`, `RegisteredUserController`, and `CustomerRegistrationService`. Referral registration reuses the same email-code lifecycle.
- `User` implements `MustVerifyEmail`; `EnforceCustomerSessionVersion` is appended to web requests and binds successful customer sessions to `auth_session_version`.
- `Verified` is listened to by `SendWelcomeEmailAfterVerification`; login events also trigger guest-cart claiming through `CartService`.
- Follow the nearest existing code style and keep controllers thin. Put provider mapping and account-resolution logic in a service, not in Blade or a large controller method.

## 2. Google OAuth-specific scope and safety boundaries (only when modifying Google authentication)

- Implement Google authentication for **storefront customers only**. Never authenticate an administrator through Google, the `admin` guard, or a customer route.
- Do not change admin login, admin RBAC, customer suspension rules, password-reset behavior, email-change verification, session-version enforcement, checkout eligibility, or existing customer ownership policies.
- Do not replace the current email/password registration, email-code verification, login, or password-reset flows. Google is an additional route, not a migration away from them.
- Do not create a parallel users table or custom session system.
- Do not expose credentials, OAuth access/refresh tokens, ID tokens, authorization codes, session IDs, raw provider payloads, `.env` values, or customer data in logs, URLs, test output, screenshots, or documentation.
- Never read, print, copy, upload, edit, or commit `.env`, `.env.*`, credentials, private keys, production configuration, database dumps, or live customer information. Use placeholders only.
- Never connect to production or a database containing real customer/order/payment data.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `schema:drop`, destructive seeders, raw `DROP`, `TRUNCATE`, bulk `DELETE`, or equivalent operations.
- Before any schema/data operation outside the isolated test database, require a verified backup and explicit authorization for the exact target. If that is not available, stop and provide the manual step.
- Do not disable, weaken, bypass, or work around repository or system permission guards. Do not use `sudo`, `chmod`, `chflags`, alternate shells, or wrapper scripts to defeat protections.

## 3. Google OAuth implementation rules (only when modifying Google authentication)

- Use the official `laravel/socialite` package and its built-in `google` driver after verifying the resolved version supports Laravel 13 and passes `composer audit`.
- Use the browser-session OAuth flow: `Socialite::driver('google')->redirect()` and `->user()`. **Do not call `stateless()`** for this web/session-based application; keep Socialite state verification enabled.
- Keep sign-in and registration intents separate. The Google option on the login page must be sign-in-only and must never silently create an account. Google registration must begin through a CSRF-protected POST endpoint that validates Terms and Conditions / Privacy Policy acceptance before redirecting to Google. Store the intent/consent marker server-side for a short period; never trust a callback query parameter for intent or consent.
- Request only `openid`, `email`, and `profile`. Do not request offline access or extra Google APIs for sign-up/sign-in.
- Identify a linked Google account by Google OpenID Connect `sub` (Socialite `getId()`), not by email. Email is only a first-link matching attribute and must be normalized consistently.
- Require a non-empty provider subject, a valid email, and the provider-supplied raw `email_verified === true`. Inspect the installed Socialite Google provider mapping and use its raw provider claims (`getRaw()`); do not infer verification from a non-empty email, Gmail domain, avatar, or display name.
- Never use `User::updateOrCreate(['email' => ...])` for social login. Never overwrite an existing user's name, email, role, active status, password, marketing consent, or other profile data merely because Google returned different profile details.
- Prefer an additive `social_accounts` table with unique `(provider, provider_user_id)` and `(user_id, provider)` constraints. Store the Google subject and provider name only; do not persist access tokens, refresh tokens, or ID tokens for sign-in-only use.
- If automatically linking a first Google identity to an existing customer by matching email, allow it only when the provider email is verified and the existing row is an active customer whose local `email_verified_at` is already non-null. Never link to admin, inactive, suspended, or locally unverified accounts. Never create a duplicate account when an email uniqueness conflict occurs.
- New Google users may be created only when the server-side intent is `register`, the registration consent marker is valid, and Google returned a verified email. Create them through `CustomerRegistrationService` (or a carefully extended equivalent), assign `role=customer`, `is_active=true`, a cryptographically random unusable local password, and a persisted `email_verified_at` timestamp. A `login` intent must never create a user. Preserve referral attribution only for genuinely new referral registrations.
- Dispatch Laravel's `Verified` event only after persisting the verified timestamp and only once for the first successful verification lifecycle. Preserve the idempotent welcome-email listener.
- Authenticate only with `Auth::guard('web')->login($customer)`, call `Auth::shouldUse('web')`, and regenerate the session ID. Preserve `StorefrontRedirect` sanitization and the `auth_session_version` middleware behavior.
- Update `last_login_at` consistently with the existing customer login path. Ensure login events continue to claim the guest cart.
- Return safe, user-facing errors for denied consent, cancelled login, provider outage, missing configuration, unverified email, duplicate identity, and suspended accounts. Do not leak account existence or provider exception detail unnecessarily.
- Do not accept provider IDs, email addresses, redirect destinations, or roles from request parameters as proof of identity. The callback's provider response is the sole source of Google identity claims.

## 4. Google OAuth UI, accessibility, and frontend rules (only when modifying Google authentication)

- Keep the existing Blade auth pages and `np-auth-proto` / referral design. Do not introduce React, Vue, another CSS framework, or an external Google JavaScript SDK.
- Use a reusable Blade component/partial for the Google button so login, standard registration, and referral registration stay visually consistent.
- Add the option without removing or weakening the email/OTP/password paths. Do not change the three-step progress behavior of normal registration.
- The control must be a real link or form-safe navigation control with a meaningful accessible name, visible focus, keyboard access, readable contrast, and a clear loading/disabled treatment if one is added.
- Use a local/inline Google mark asset only if it follows the project's asset conventions; do not load a third-party script for the button.
- Do not widen the Content Security Policy merely for redirect-based Socialite. Add only the OAuth paths to private/no-store/noindex handling where appropriate; do not add Google to script, frame, or connect sources unless a separately approved browser-side integration genuinely requires it.
- Keep styles scoped to the existing auth component/page classes. Do not modify global typography, storefront theme tokens, header/footer, or unrelated forms.

## 5. Google OAuth database and migration rules (only when modifying Google authentication)

- Schema changes must be additive, reversible, and compatible with the supported MySQL/PostgreSQL and SQLite test environments.
- Add database uniqueness constraints for provider identity and one provider identity per local user. Application-level checks alone are not sufficient for concurrent callbacks.
- Keep the provider subject exact and case-sensitive where the selected database collation requires an explicit binary/case-sensitive configuration.
- Do not make `users.password` nullable; the current schema and password-reset code expect a password value.
- Do not change the existing `users.email` unique constraint or rewrite existing customer identities.

## 6. Google OAuth test and delivery rules (only when modifying Google authentication)

- Add feature tests for redirects, callbacks, new customer creation, existing verified-customer linking, already-linked login, duplicate/racing identity, missing/unverified Google email, suspended/inactive user, admin-role collision, provider cancellation/failure, session rotation, intended redirects, referral preservation, and welcome-email idempotency.
- Add regression coverage proving the existing email/OTP registration, password login, reset, email verification, referral registration, customer/admin separation, cart-claim event, and session-version protection still work.
- Use Socialite's fake provider support or a deterministic mock. Unit/feature tests must never contact real Google endpoints.
- Add tests proving access/refresh/ID tokens are not persisted and are not written to application logs.
- Run focused PHPUnit tests, relevant existing auth tests, PHP syntax/Pint checks, Node auth regression tests, and `npm run build`.
- Perform real browser QA against a running HTTPS-like staging/local-tunnel environment with a Google test account. A mocked callback is not proof that Google Console settings, real state round-trip, TLS, or callback host are correct.
- Report passed, failed, skipped, blocked, and not-run checks separately. Never claim visual or real-provider QA passed without performing it.

## 7. Storefront styling and generated assets

- Reuse `resources/css/storefront-theme.css` and `resources/css/storefront-typography.css` tokens.
- `resources/css/storefront-typography.css` is the authored source for the separately published `public/css/storefront-typography.css`; regenerate with `python3 deploy/build-storefront-typography.py` if and only if the authored typography source changes. Never hand-edit the generated file.
- Directly served files under `public/css/` and `public/js/` may have hand-maintained `?v=` query values. Change them only when those files actually change and the page uses that asset convention.
- Do not leave generated build output, temporary screenshots, debug dumps, credentials, or unrelated formatting changes in the final diff.


## 8. Codex execution and test safety

- Start by confirming the repository root and reviewing `git status --short`. Preserve all pre-existing user changes. Never reset, stash, discard, overwrite, or reformat unrelated work.
- Read the email-redesign task documents before editing. Audit the live working tree; the uploaded archive map is a starting point, not proof that the current working tree is identical.
- Implement the task end-to-end when it is safe. Do not stop after producing a plan unless a concrete blocker prevents implementation. Record blockers and continue with safe, independent work.
- Do not disable permission prompts, sandboxing, repository hooks, or security guards. Do not use approval-bypass or unrestricted execution modes to make the task easier.
- Before running PHP tests, locate the PHP executable and verify `php -v`; this project requires PHP 8.3 or newer. If the default `php` is older, locate an installed PHP 8.3+ binary and set `PHP_BIN` to that exact path. Do not use XAMPP PHP 8.1.
- The test bootstrap must bypass cached developer configuration and the repository test suite must use its enforced in-memory SQLite database. After verifying `PHP_BIN`, run focused tests with this pattern:

  ```bash
  PHP_BIN="$(command -v php)"
  "$PHP_BIN" -v
  APP_CONFIG_CACHE=/tmp/nextplay-none.php \
  APP_ROUTES_CACHE=/tmp/nextplay-none-routes.php \
  APP_EVENTS_CACHE=/tmp/nextplay-none-events.php \
  "$PHP_BIN" -d memory_limit=2G artisan test tests/Feature/Mail
  ```
- Do not use `composer test`; its script may clear developer config. Never run the test suite against a persistent local, staging, or production database. Never execute migrations against a persistent database. Do not run config/cache-clearing commands as part of testing.
- Run focused mail tests first, then relevant regression tests, PHP syntax/Pint checks for changed PHP files, and the frontend build only when the changed assets or project workflow require it. Report passed, failed, blocked, skipped, and not-run checks separately.
- Do not claim visual parity without rendering and inspecting the emails at the reference widths in actual email-client-compatible HTML previews. State which clients were tested and which were not.


## 9. NPS-EMAIL-02 — order team and forwarding email redesign (active)

- ALL four redesigns are exclusively internal order team and authorized order forwarding recipients. Never change customer-facing templates, mail mapping, recipients, event triggers, account routes, subject, body or customization. Prior customer redesign is historical. Do not modify quote/contact forwarding or other notifications.
- Read every numbered document, four immutable images, SHA256SUMS and local gallery in docs/order-lifecycle-email-redesign before editing. Match visual reference exactly; don't modify screenshots or original prototype, create new design, or use screenshot as rendered email. Preview chrome is not HTML.
- Reuse centralized TransactionalEmailManager, CentralEmailService, TransactionalEmail, EmailMessage, existing ForwardingSettings and ConfirmationForwarder. Audit current code before introducing events. Preserve order.internal-placed; add staff/forwarding verified settlement, current published proof-ready and first shipment dispatch, with independent after-commit business dedupe and no customer delivery changes. Do not reimplement existing customer payment receipt.
- Only authorized admin recipients and configured private forwarding addresses, no hardcoded email or leaked recipient lists. Preserve manual/auto forward note, attachment metadata, text part, provider limits, fallback notices, and reply-to behavior. Deduplicate overlapping addresses for automatic sends.
- 03/04 screenshots use customer wording and buttons. They remain unchanged as design references; ask owner to approve staff-safe copy and admin CTA as documented. No unauthorized customer-side functionality, fake confirm/review button or state mutation on GET. Do not release conflicting variants until approved.
- Use persisted order snapshots and actual currency, quantities, amounts and states; verify full settlement, current proof and first dispatch; omit truly unavailable values, do not hardcode demo data or fabricate flags. Render every actual product/file, and split shipment allocations only.
- Safe table email layout, inline CSS, fluid width, MSO fallback, safe brand URL, text alternative; no JS, global CSS, new frameworks or customer component output changes. Protect private files and admin links, escape all user data. No secrets, persistent DB, real send/provider activity, security bypass or destructive migration. Follow Section 8 test safeguards.
- Implement end-to-end safe portions, run automated and actual mail-render QA, compare four immutable references for both audiences; report all findings, blocked owner decisions, exact failures and tests not run. No deployment without approval.
