# Google Customer Authentication — Implementation Plan

## 1. Objective

Add Google-based customer sign-up and sign-in to NextPlay while preserving its existing Laravel authentication, email verification, registration, referral, session, customer/admin separation, and storefront UI contracts.

This is an additive feature. It is not a replacement for email/password registration or login.

## 2. Existing implementation baseline

The following locations were found in the supplied archive. Verify every file and behavior in the live working tree before editing because the archive may be older than the developer's current checkout.

| Concern | Existing source / behavior | Integration rule |
|---|---|---|
| Customer login | `app/Http/Controllers/Storefront/Auth/AuthenticatedSessionController.php` | Keep existing password login and login side effects. |
| Customer registration | `RegisteredUserController.php` | Reuse the existing customer creation service; do not create a second user-creation path. |
| Email OTP | `RegistrationEmailCodeController.php` | Keep this flow unchanged and fully operational. Google provides a separate verified identity proof. |
| Registration validation | `app/Http/Requests/Storefront/Auth/RegisterRequest.php` | Do not weaken its local form validation or terms requirement. |
| Customer creation | `app/Services/Auth/CustomerRegistrationService.php` | Use this service for a genuinely new Google customer. |
| Referral | `app/Services/Referrals/ReferralOfferService.php` | Preserve the pending referral only for a genuinely new eligible customer. |
| Customer model | `app/Models/User.php` | Keep the `users` table, role model, `MustVerifyEmail`, hashed password cast, and existing account state. |
| Session redirect | `app/Support/StorefrontRedirect.php` | Capture and consume only safe same-origin storefront destinations. |
| Session hardening | `app/Http/Middleware/EnforceCustomerSessionVersion.php` | Regenerate the session and allow this middleware to bind the new customer session version. |
| Customer/admin separation | `config/auth.php`, `routes/web.php`, middleware | Use `web` only; never authenticate a customer with `admin`. |
| Verification lifecycle | `Verified` event and `SendWelcomeEmailAfterVerification` listener | Persist `email_verified_at`, then dispatch the event once for a newly verified account. |
| Guest cart | Existing login event listener / `CartService` | Use Laravel's normal `web` login event path so guest cart claiming remains active. |
| Login UI | `resources/views/storefront/auth/login.blade.php` | Add one reusable Google sign-in option without changing the existing form. |
| Registration UI | `resources/views/storefront/auth/register.blade.php` | Add Google registration only to the initial registration step. |
| Referral registration UI | `resources/views/storefront/referral/register.blade.php` | Add the same Google registration option while preserving the referral offer rules. |
| Auth routes | `routes/web.php` `guest:web`, `not.admin` group | Add narrowly scoped OAuth start/callback routes in the customer guest group. |
| Security headers | `app/Http/Middleware/SecurityHeaders.php` | Ensure OAuth auth endpoints remain private/no-store/noindex where appropriate. |
| Existing tests | Auth, verification, referral, suspension, OTP, and frontend regression suites | Extend tests; do not replace the existing suite with only OAuth tests. |

The supplied archive did not contain `laravel/socialite` or an existing Google OAuth implementation.

## 3. Authentication behavior decision

Do not use one ambiguous Google callback that silently creates accounts from both the login and register screens.

Implement two explicit intents:

1. **Google sign-in from `/login`:** authenticate an already-linked Google identity, or safely link to an already-verified, active local customer with the same verified Google email. If no eligible local account exists, do not create one from the login page; return the user to registration with a clear message.
2. **Google registration from `/register`:** require Terms and Conditions / Privacy Policy acceptance through a CSRF-protected POST start endpoint before redirecting to Google. After callback, create a new customer only when no local account exists and Google has provided a verified email. If an eligible verified customer already exists, link/sign them in rather than duplicating the account.

The referral registration page uses the registration intent. `ReferralOfferService::attachNewCustomer()` must only run after a genuinely new customer is created. Do not apply a new-customer referral benefit to a pre-existing account.

Suggested named route shape (adapt names to nearby conventions after inspecting the live tree):

| Method | Path | Name | Purpose |
|---|---|---|---|
| GET | `/auth/google/redirect` | `auth.google.redirect` | Start Google sign-in only; capture safe intended URL. |
| POST | `/auth/google/register` | `auth.google.register` | Validate `terms=accepted`, record short-lived registration intent/consent in session, then start Socialite. |
| GET | `/auth/google/callback` | `auth.google.callback` | Validate OAuth state and resolve a customer identity. |

Keep all three inside the existing `guest:web` and `not.admin` boundary. Use route throttles appropriate to the current rate-limiting conventions. The POST start endpoint must retain CSRF protection.

## 4. Phases and exit gates

### Phase 0 — Baseline audit (no code changes)

Tasks:

- Confirm repository root contains `artisan`, `composer.json`, and the current `AGENTS.md` / `CLAUDE.md`.
- Review `git status --short` and current diff; record unrelated changes and do not overwrite or stage them.
- Search current `composer.json`, lockfile, `config/services.php`, routes, controllers, models, migrations, views, middleware, event/listener registration, and tests for Socialite/OAuth/Google login work.
- Read the exact implementations listed in Section 2, plus current customer/admin guard configuration and `SecurityHeaders`.
- Check current users-table email uniqueness, role values, active/suspension behavior, password reset, `last_login_at`, referral session behavior, and the current `Verified` listener.
- Confirm the test harness enforces in-memory SQLite and bypasses cached config/routes/events as described in `CLAUDE.md`.

Deliverable: a short audit note in the PR/task report showing actual current paths and any deviations from this plan.

Exit gate: no implementation until the live tree is understood and protected.

### Phase 1 — Dependency and Google Cloud contract

Tasks:

- Verify current Laravel and PHP versions in the actual checkout.
- Check the current Socialite package metadata and Laravel 13 compatibility. Add the official `laravel/socialite` package only if compatible. Do not add `socialiteproviders/google` unless the official package genuinely lacks required support.
- Review the resolved dependency tree and run `composer audit` after installation. Commit both `composer.json` and `composer.lock` changes.
- Confirm the installed Google provider maps the OpenID Connect `sub` claim to `getId()` and preserves the raw `email_verified` claim in `getRaw()`.
- Add placeholder-only config mapping in `config/services.php` and `.env.example`:

```dotenv
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
```

- Never read or print the real `.env`. Do not invent credentials. Use an operator-approved secret manager or manual configuration procedure.
- Configure scopes narrowly: `openid`, `email`, `profile`. Do not request offline access or additional Google APIs.

Exit gate: dependency compatibility and Google claim mapping are verified against the installed version; no secrets are added to Git.

### Phase 2 — Provider identity persistence

Tasks:

- Add an additive migration for `social_accounts`.
- Add a `SocialAccount` model and a `User::socialAccounts()` relation, matching existing model conventions.
- Suggested columns:
  - `id`
  - `user_id` foreign key to `users`, cascade on user deletion
  - `provider` short string, initially `google`
  - `provider_user_id` string up to 255 characters containing the exact Google `sub`
  - timestamps
- Add unique constraint on `(provider, provider_user_id)` and unique constraint on `(user_id, provider)`; add indexes only where query plans require them.
- Do not add token columns. The feature is sign-in only and has no reason to retain access, refresh, or ID tokens.
- Ensure the provider subject comparison is exact/case-sensitive across supported databases. PostgreSQL and SQLite are case-sensitive by default; check the actual MySQL collation and explicitly use an appropriate binary/case-sensitive collation if required by the current schema conventions.
- Make rollback drop only the new table/objects. Never edit `users.email` uniqueness or alter existing customer data.

Exit gate: migration is additive/reversible and schema uniqueness is enforced by the database.

### Phase 3 — OAuth start and callback boundary

Tasks:

- Add a thin controller under `app/Http/Controllers/Storefront/Auth/` (or the current equivalent).
- Start sign-in: capture a safe intended URL with `StorefrontRedirect::capture($request)`, set a short-lived session intent of `login`, and call `Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect()`.
- Start registration: validate an explicit accepted terms value on a CSRF-protected POST endpoint; set a short-lived `register` intent and consent timestamp in session; capture the safe intended URL; then use the same Socialite redirect.
- Callback: use `Socialite::driver('google')->user()` and retain normal state validation. Do not use `stateless()`.
- Validate the callback intent is present, expected, and recent; consume it after processing. If the session intent is absent/expired, fail safely.
- Catch provider cancellation, invalid state, provider outage, and configuration errors at the route/controller boundary; show a safe message and never flash the provider payload, OAuth code, token, or exception detail.
- Require non-empty `getId()`, valid email, and raw `getRaw()['email_verified'] === true`. Confirm the actual provider response shape from the resolved package and tests; do not fall back to guessing based on email domain.
- Never accept identity claims or a return URL from callback query parameters as trusted data.

Exit gate: callback rejects missing/invalid state, missing intent, unverified email, missing subject, and provider failures without authenticating anyone.

### Phase 4 — Account resolution and customer creation

Implement resolution in a dedicated service, not in Blade or a large controller method. Suggested conceptual method: `resolveGoogleCustomer(ProviderIdentity $identity, string $intent, ?array $referral): User`.

Resolution order:

1. Query `social_accounts` by provider `google` and exact `provider_user_id` (`sub`).
2. If linked, load the associated user. Allow login only if it is an active `customer`; reject inactive/suspended, admin, deleted, or invalid role records. Never change role/status.
3. If no linked identity, normalize the provider email using the same normalization convention as current customer registration.
4. Query local `users` by normalized email.
5. If a local user exists, link only when all conditions hold:
   - Google raw `email_verified` is boolean `true`;
   - local `role === 'customer'`;
   - local `is_active === true`;
   - local `email_verified_at !== null`.
6. If local email exists but is admin, inactive/suspended, or locally unverified, do not link, do not authenticate, and do not create a duplicate. Return a generic safe resolution message that does not reveal account type or sensitive account status.
7. If no local user exists:
   - create only when intent is `register` and the session's terms consent is valid and recent;
   - if intent is `login`, do not create. Redirect the user to the registration screen with a generic explanation;
   - create through `CustomerRegistrationService` with sanitized provider name, normalized email, and a cryptographically random unusable local password;
   - immediately persist `email_verified_at = now()` because Google's verified email claim has established ownership even when the local email-verification feature is enabled;
   - preserve the referral offer by passing its valid referrer ID through the current registration service where supported and calling `ReferralOfferService::attachNewCustomer()` only after creation.
8. Persist the provider identity in the same transaction as the new user/link operation. Let database uniqueness constraints arbitrate concurrent callbacks. Catch a unique-constraint race and re-read the mapping; if it points to the same eligible local user, continue, otherwise fail safely.
9. Do not overwrite the user's local name, email, phone, password, role, active status, marketing preferences, referral data, or other profile fields on later Google logins. Google `sub` is the stable identity; email is not the provider key.

For a new account, dispatch Laravel's `Verified` event only after saving `email_verified_at`, and ensure it is dispatched once. For an already-verified local customer, do not dispatch another `Verified` event merely because a social identity was linked.

Exit gate: linked, new, existing, admin-collision, inactive, unverified, missing-claim, and race paths satisfy the architecture document and acceptance criteria.

### Phase 5 — Customer session and existing lifecycle integration

After resolving an eligible customer:

- Authenticate with `Auth::guard('web')->login($customer)` only.
- Call `Auth::shouldUse('web')` where required by existing conventions.
- Regenerate the session ID and CSRF token/session state as appropriate; preserve the Socialite flow's successful state validation before rotating session state.
- Update `last_login_at` using the same semantics as the existing customer login controller.
- Ensure the normal Laravel login event fires so guest-cart claiming remains active.
- Preserve `EnforceCustomerSessionVersion`; the middleware should bind the current `auth_session_version` on the response. Add a regression test for this.
- Resolve the destination only through `StorefrontRedirect::intended($request, $fallback)`. Never redirect to a raw callback query parameter or arbitrary external host.
- Clear the one-time Google intent/consent state after success or terminal failure.
- Do not modify password-reset, password hashing, email-change verification, customer session-version, or admin login behavior.

Exit gate: an authenticated customer has a regenerated session and correct version; a Google callback never establishes an admin session.

### Phase 6 — Auth UI integration

Tasks:

- Add a reusable Blade component/partial for the Google button. Match existing NextPlay `np-auth-proto` styles and referral design, typography, focus states, spacing, button dimensions, and mobile behavior.
- On login page: show a “Continue with Google” / “Sign in with Google” link to the sign-in start route.
- On standard registration page, step 1 only: show a Google registration action inside a POST form with CSRF token and a required Terms and Conditions / Privacy Policy acceptance checkbox. The Google action must not submit the local email OTP form accidentally.
- On referral registration page, step 1 only: show the same registration action and terms acceptance while preserving referral offer information.
- Keep the local email-code form and three-step progress exactly functional. Do not add Google button to step 2/3 unless the design explicitly warrants it.
- Use one source of truth for button markup. Use a local icon or inline SVG consistent with the project; no external Google JavaScript SDK.
- Use meaningful accessible text, keyboard focus, and a visible error/status region. Do not use a decorative image as the button's only accessible name.
- Keep styles scoped to auth page classes; do not alter global storefront typography, tokens, header/footer, or other form controls.

Exit gate: visual and keyboard QA confirms all three auth entry points and existing local registration continue to behave correctly.

### Phase 7 — Automated tests and QA

Add tests before declaring the feature complete. Use Socialite's fake provider or a deterministic provider mock. Tests must not reach Google's real endpoints.

Coverage should include:

- sign-in redirect and registration POST/terms validation;
- session state and intent enforcement;
- new Google customer registration only from registration intent;
- login intent does not create an account;
- verified existing local customer linking;
- locally unverified, admin, inactive/suspended, and duplicate-email handling;
- already-linked `sub` authentication;
- `sub` is authoritative even if provider email changes;
- provider missing `sub`, missing/false/non-boolean `email_verified`, invalid email;
- OAuth cancellation, state mismatch, provider/network exception, missing config;
- concurrent unique identity collision;
- token non-persistence and log redaction;
- terms acceptance; no marketing consent implied;
- referral attach only for a newly created account;
- `Verified` / welcome email event once;
- web guard login, session regeneration/version binding, intended URL sanitization, `last_login_at`, and guest-cart login event;
- existing local login, OTP registration, referral registration, password reset, email verification, account suspension, and admin/customer separation.

Run the safe test/build commands in `CLAUDE.md` and the full matrix in `GOOGLE_AUTH_QA_AND_GO_LIVE.md`. Distinguish automated mocks from real Google staging verification.

Exit gate: required automated checks pass and all unresolved external checks are clearly documented.

### Phase 8 — Staging rollout and operator handoff

- Owner creates a Google OAuth client and sets the exact authorized redirect URI for staging.
- Owner supplies `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` via secret manager/deployment process.
- Deploy additive schema migration only after a verified backup and explicit approval for that exact environment.
- Configure HTTPS, session cookies, trusted proxy/host behavior, and allowed Google test users.
- Perform a real sign-in and sign-up using a designated test account; test cancel, existing customer linking, and account role restrictions.
- Monitor safe aggregate outcomes and provider errors, never log tokens/claims/codes.
- Promote to production after acceptance sign-off; preserve rollback steps in the QA/go-live document.

Exit gate: named owner signs off the real-provider test and migration/deployment steps; no agent deploys automatically.

## 5. Expected code touch points

The final implementation may differ after the baseline audit. Keep additions close to existing project conventions and avoid large refactors.

Potential additions/updates:

```text
app/Http/Controllers/Storefront/Auth/GoogleAuthenticationController.php
app/Http/Requests/Storefront/Auth/GoogleRegistrationStartRequest.php
app/Models/SocialAccount.php
app/Services/Auth/GoogleCustomerAuthenticationService.php
app/Models/User.php                                      # socialAccounts relation
config/services.php                                      # google client config
routes/web.php                                           # scoped guest routes
resources/views/components/storefront/auth/google-button.blade.php
resources/views/storefront/auth/login.blade.php
resources/views/storefront/auth/register.blade.php
resources/views/storefront/referral/register.blade.php
resources/css/storefront.css                            # scoped styles if necessary
app/Http/Middleware/SecurityHeaders.php                 # auth cache/noindex rules if needed
.env.example                                             # placeholders only
database/migrations/*_create_social_accounts_table.php
 tests/Feature/Storefront/GoogleCustomerAuthenticationTest.php
 tests/Feature/Storefront/GoogleCustomerRegistrationTest.php
 tests/frontend/google-auth-button.test.mjs              # if useful for project conventions
```

Do not create every suggested file blindly. Reuse existing test fixtures, helpers, components, namespaces, naming, and conventions. Avoid an unnecessary frontend test file if feature tests and current source-level regression tests are the established path.

## 6. Definition of done

The work is complete only when every mandatory criterion in `GOOGLE_AUTH_ACCEPTANCE_CRITERIA.md` is satisfied, the automated QA matrix is run safely, browser checks are performed, real Google configuration is tested on staging, and the final diff contains no secrets or unrelated changes. A successful mocked Socialite test alone is not production readiness.
