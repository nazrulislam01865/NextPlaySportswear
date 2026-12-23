# Google Customer Authentication — Security and Architecture

## 1. Security objectives

The integration must establish that the person returning from Google controls a Google account whose email Google marks as verified, then map that identity to exactly one eligible NextPlay customer account.

The project remains the authority for:

- local customer identity and profile data;
- customer/admin role separation;
- account active/suspended state;
- local permissions, order ownership, checkout eligibility, and referral eligibility;
- password recovery and customer session versioning.

Google proves an external identity. It does not grant a role, activate an account, verify a local admin, or override any NextPlay security decision.

## 2. Identity claims and trust rules

Request only the OpenID Connect scopes required for authentication:

- `openid`
- `email`
- `profile`

Treat claims as follows:

| Claim | Use | Trust boundary |
|---|---|---|
| `sub` | Stable provider identity key | Primary identity key. Must be present, non-empty, and stored exactly. Never replace it with email. |
| `email` | First-link matching and a new customer's initial email | Validate syntax, normalize using the project's current registration convention, and require verified status. Do not use as the stable provider identity key. |
| `email_verified` | Proof the provider asserts ownership/verification of the email | Require the raw claim to be boolean `true`. Do not infer it from the presence of an email, `@gmail.com`, or profile content. |
| `name` | Initial display name for a newly created customer | Optional display/profile input only. Sanitize it and never use as identity proof. |
| `picture` | Optional profile image | Do not store or render automatically in this feature. Avoid trusting remote image URLs. |
| OAuth access/refresh/ID tokens | Not required for sign-in-only operation | Do not persist them. Never log, expose, flash, or store them in session/database. |

The installed Socialite Google provider must be inspected to confirm `getId()` maps to Google `sub` and `getRaw()` exposes `email_verified` in the resolved version. Fail closed if the expected raw boolean claim is missing.

## 3. Why the identity table is separate

Do not add `google_id` directly to `users` or match accounts by email on every login. A provider identity is a separate external credential and should have a constrained one-to-one mapping to a local user for each provider.

### Suggested `social_accounts` schema

| Column | Type / rule | Purpose |
|---|---|---|
| `id` | Primary key | Local row ID. |
| `user_id` | FK to `users.id`, indexed, cascade on user deletion | Local NextPlay account. |
| `provider` | `varchar(32)` or project-equivalent | Start with `google`; retain extensibility for future providers only if needed. |
| `provider_user_id` | `varchar(255)` | Exact Google `sub`; opaque, case-sensitive provider identifier. |
| `created_at`, `updated_at` | Timestamps | Audit/lifecycle metadata. |

Required database constraints:

1. Unique `(provider, provider_user_id)`: one Google identity cannot link to multiple local users.
2. Unique `(user_id, provider)`: one Google identity of this provider per local user.
3. Foreign key `user_id` to the existing users table.

Do not add `access_token`, `refresh_token`, `id_token`, `expires_at`, raw user JSON, or profile snapshots. If a future feature needs Google APIs, scope and review that feature separately with encryption, retention, revocation, and least-privilege controls.

### Collation and portability

Google `sub` must be treated as an exact opaque string. Check the live database's column collation and target database engine. PostgreSQL and SQLite compare strings case-sensitively by default; common MySQL collations may be case-insensitive. Apply a narrowly scoped binary/case-sensitive collation to `provider_user_id` on MySQL if the project's supported engine and schema conventions require it. Keep the migration compatible with the project's MySQL/PostgreSQL deployment and SQLite in-memory tests. Do not change global database collation.

## 4. Flow boundaries

### 4.1 Sign-in path from the login page

```mermaid
sequenceDiagram
    participant B as Browser
    participant A as NextPlay
    participant G as Google
    participant D as Database

    B->>A: GET /auth/google/redirect
    A->>A: Capture safe storefront destination; set intent=login
    A->>G: Socialite redirect with state + openid/email/profile
    G-->>B: Google consent / account selection
    B->>A: GET /auth/google/callback?code=...&state=...
    A->>A: Socialite validates state and exchanges code server-side
    A->>A: Validate sub, email, raw email_verified=true, intent=login
    A->>D: Resolve linked social_accounts by provider + sub
    alt Linked to active customer
        D-->>A: Eligible customer
    else Not linked
        A->>D: Find local user by normalized email
        alt Existing locally verified active customer
            A->>D: Insert constrained social_accounts mapping
        else No eligible customer
            A-->>B: Safe sign-in error; do not create account
        end
    end
    A->>A: web guard login + session rotation + last_login_at
    A->>B: Redirect through StorefrontRedirect::intended()
```

### 4.2 Registration path from standard/referral registration

```mermaid
sequenceDiagram
    participant B as Browser
    participant A as NextPlay
    participant G as Google
    participant D as Database

    B->>A: POST /auth/google/register (CSRF + accepted terms)
    A->>A: Validate consent; set short-lived intent=register
    A->>A: Capture safe storefront destination; retain referral session
    A->>G: Socialite redirect with state + openid/email/profile
    G-->>B: Google consent / account selection
    B->>A: GET /auth/google/callback?code=...&state=...
    A->>A: Socialite validates state; consume recent registration intent
    A->>A: Validate sub, valid email, raw email_verified=true
    A->>D: Resolve existing provider mapping, then normalized email
    alt Existing linked identity or eligible existing customer
        A->>A: Login eligible customer; do not create duplicate
    else No local account with this email
        A->>D: CustomerRegistrationService creates active customer
        A->>D: Persist email_verified_at and social_accounts mapping atomically
        A->>A: Attach referral to new customer only
        A->>A: Dispatch Verified once after persisted timestamp
    else Admin, inactive, suspended, or locally unverified email collision
        A-->>B: Safe error; no link, login, or duplicate account
    end
    A->>A: web guard login + session rotation + last_login_at
    A->>B: Redirect to safe intended destination
```

The sign-in and registration routes share the Google callback but use a server-side session intent. Never trust an `intent=register` or `terms=1` query parameter on the callback.

## 5. Consent and registration intent

The existing local registration flow requires agreement to the Terms and Conditions and acknowledgment of the Privacy Policy. Google registration must preserve the same requirement.

Recommended design:

- Login-page button: ordinary GET link to the sign-in start route; no new registration can be created from this intent.
- Registration-page button: a separate POST form with CSRF token and required accepted terms checkbox. The controller validates it before starting Socialite.
- Store a minimal server-side session marker containing the registration intent and consent timestamp. Do not store the full checkbox payload or provider claims.
- Enforce a short lifetime (for example, ten minutes) for the registration intent; choose and test a value consistent with the expected OAuth round trip.
- Consume the marker on callback success, denial, state failure, and timeout. Do not leave stale `register` intent for a later sign-in attempt.
- Do not infer marketing consent from Google scopes or Terms acceptance. Leave `marketing_consent` false/default unless the user separately opts in through a clearly explained consent control.
- Use a separate Google start form so clicking the Google button cannot submit the local email-code form.

## 6. Customer resolution matrix

Resolve a Google identity in this exact order: (1) provider + `sub` mapping, (2) validated and verified email match, (3) new account only when registration intent and consent are present.

| Provider identity | Matching local account | Required outcome |
|---|---|---|
| Already linked `sub` | Active `customer` | Sign in to that customer. Do not rewrite local profile fields. |
| Already linked `sub` | Inactive/suspended or non-customer/admin | Deny sign-in. Do not change role or status. |
| Not linked; verified Google email | Active customer with non-null local `email_verified_at` | Create mapping under a transaction/unique constraints and sign in. |
| Not linked; verified Google email | Customer with null local `email_verified_at` | Do not auto-link. Do not sign in or create duplicate. Return generic safe guidance. |
| Not linked; verified Google email | Admin account | Do not link or authenticate. Do not disclose that an admin row exists. |
| Not linked; verified Google email | Inactive/suspended customer | Do not link, activate, or authenticate. |
| Not linked; verified Google email | No local row + `intent=register` + valid terms consent | Create customer through `CustomerRegistrationService`, mark verified, persist mapping, and sign in. |
| Not linked; verified Google email | No local row + `intent=login` | Do not create. Return to registration with a generic prompt. |
| Any intent | Google email missing, invalid, or not verified boolean true | Reject before local matching or account creation. |
| Any intent | Missing `sub`, invalid OAuth state, missing/expired intent | Reject and clear transient OAuth flow state. |
| Unique constraint race | Mapping created by a concurrent callback | Re-query; continue only if the mapping resolves to the same eligible user. Otherwise fail safely. |

### Why local verification is required for automatic linking

Google's verified email claim proves control of the Google mailbox at callback time. It does not prove that an unverified local account with that email was legitimately created by the same person. A malicious party could create a pre-existing local account with another person's email and a password they control. Automatically linking that unverified row risks account pre-hijacking. Therefore, automatic email matching is restricted to an already locally verified active customer. This is intentionally conservative.

If the project later needs a self-service recovery/linking route for unverified local email collisions, design it as a separate authenticated account-recovery/linking feature with reauthentication or a verified reset flow. Do not weaken this automatic-linking rule to remove a support edge case.

## 7. Account creation transaction

For a genuinely new Google registrant:

1. Re-check that no `users.email` row exists for the normalized email inside the transaction.
2. Capture only safe fields from Google: verified email and a sanitized display name.
3. Generate a cryptographically random local password (for example with Laravel `Str::random()` using sufficient entropy). The `User` password cast must hash it. Do not store a plain password or return it to the browser.
4. Call `CustomerRegistrationService::register()` with `name`, normalized `email`, and the random password. Supply the currently valid referral referrer ID only if the referral service says the session is eligible.
5. The existing registration service may set `email_verified_at` to null when the email-verification feature is enabled. For the Google path, persist `email_verified_at = now()` after the verified Google claim is validated, regardless of that feature toggle.
6. Insert the provider identity mapping in the same DB transaction as the new customer. Enforce unique constraints.
7. If a referral offer is active, call `ReferralOfferService::attachNewCustomer()` only after the user exists and only for a newly created customer. Existing accounts do not receive the new-customer referral.
8. After successful persistence, dispatch `Illuminate\Auth\Events\Verified` once for this newly verified account so the existing idempotent welcome listener runs. Do not dispatch it repeatedly for every login or existing-account link.
9. Complete the normal Laravel web-guard login/session lifecycle.

If `CustomerRegistrationService` is extended for this use case, retain its transaction, validation, name sanitization, role assignment, active status, referral integrity, and hashed-password behavior. Do not move this logic into the controller.

## 8. Session, guard, and redirect security

- The routes belong inside the existing `guest:web` and `not.admin` middleware group.
- Authenticate only with `Auth::guard('web')->login($user)`.
- Call `Auth::shouldUse('web')` if consistent with the adjacent login/registration flows.
- Regenerate the session ID after OAuth state has been successfully validated and the account has been resolved.
- Regenerate or rotate the CSRF token according to the existing login/session convention; verify that session-version middleware can still bind `auth_session_version`.
- Do not touch `Auth::guard('admin')`, admin session, or RBAC.
- Trigger the normal login event so the `CartService` guest-cart claim listener remains active.
- Update `last_login_at` using the existing customer login semantics.
- Use `StorefrontRedirect::capture()` before leaving the site and `StorefrontRedirect::intended()` after login. Never redirect to unvalidated `redirect`, `return`, or callback parameters.
- Clear stale intended URLs and one-time intent/consent data on terminal flow errors.
- A provider error or denied consent must leave the visitor unauthenticated.

## 9. OAuth protocol and endpoint controls

- Use the authorization-code flow handled by Laravel Socialite. Google redirects back to the registered HTTPS callback; the server exchanges the code.
- Keep Socialite's session-backed `state` validation enabled. Do not call `stateless()`.
- Require HTTPS in staging and production. Use the exact configured callback URI and avoid deriving it from an untrusted `Host` header.
- Keep client secret server-side only. Do not place it in Blade, JS, HTML attributes, route parameters, or frontend bundles.
- Request only `openid email profile`; no offline access, drive, calendar, contacts, or other scopes.
- Add rate limits to OAuth initiation and callback consistent with current auth throttles without blocking legitimate provider retries.
- Keep OAuth endpoints `private, no-store`, `noindex, nofollow`, and avoid caching callback responses.
- Do not widen CSP script/frame/connect sources for redirect-based Socialite. Google is a navigation redirect, not an embedded script.
- Validate callback errors, state, provider ID, email, and email verification before account writes.
- Never log callback query strings, authorization codes, OAuth tokens, provider raw payloads, user email, or full exception dumps. Log only a non-sensitive outcome category/request correlation ID where necessary.
- Do not render provider-supplied avatar URLs automatically.

## 10. Error handling and user experience

Use concise, generic messages that do not disclose whether an email belongs to an admin, inactive customer, or unverified account.

| Condition | Suggested user-facing handling |
|---|---|
| User cancels Google consent | Return to originating auth page with “Google sign-in was cancelled. You can try again or use email and password.” |
| Provider temporarily unavailable | “Google sign-in is temporarily unavailable. Please try again or use email and password.” |
| Invalid/expired OAuth state | Reject the flow and ask the user to start again. Do not reuse callback data. |
| No verified email from Google | “We couldn't verify the email address from Google. Choose a Google account with a verified email or use email registration.” |
| Google login from login page, no local customer | “No eligible account was found for this sign-in. Create an account or use your existing email sign-in.” |
| Existing local account cannot be safely matched | Generic support/recovery guidance. Do not identify account role/status. |
| Account suspended/inactive | Use the existing safe suspended-account messaging pattern; do not activate it. |
| Missing server configuration | Safe generic error; operator logs may record only a non-secret configuration status. Never show environment key names or exception details to visitors. |

Avoid exposing email existence through distinct messages before the user has proven email ownership. Because the OAuth callback is already a verified Google identity, messages can direct the user to account recovery without naming the underlying local account category.

## 11. Logging, privacy, and retention

Permitted logging should be minimal and outcome-oriented, such as:

- `google_oauth_started`
- `google_oauth_cancelled`
- `google_oauth_state_rejected`
- `google_oauth_email_unverified`
- `google_oauth_existing_customer_linked`
- `google_oauth_customer_created`
- `google_oauth_account_rejected`
- `google_oauth_provider_error`

Do not include email, `sub`, code, token, raw claims, session ID, client secret, or personal profile data. Consider whether even outcome events should be aggregated or kept at info/warning level under the project's existing logging policy.

Persist only provider name, provider subject, local user foreign key, and timestamps. Deleting a local account should cascade-delete its provider mapping. A future unlink feature must require an authenticated active customer, reauthentication or an alternative sign-in method, and must prevent locking the user out if Google is their only login method.

## 12. Threat model and controls

| Threat | Primary control | Required test/evidence |
|---|---|---|
| OAuth login CSRF / session swapping | Socialite state validation; no `stateless()`; same browser session | Callback with invalid/missing state rejected. |
| Callback replay/stale intent | One-time, short-lived server-side intent/consent marker | Missing/expired/reused intent rejected. |
| Account pre-hijacking | Link only local already-verified active customer | Unverified local email collision rejected. |
| Email-based account confusion | Link by Google `sub`, not by email after first mapping | Existing `sub` remains same account even if Google email changes. |
| Unverified email takeover | Raw `email_verified === true` required | Missing, false, string, or null value rejected. |
| Admin privilege escalation | `web` guard only; customer role check; admin email collision rejected | Admin account never receives web/customer session. |
| Suspended customer login | Check active customer state on linked and unlinked paths | Inactive user rejected, no activation. |
| Duplicate customer accounts | User email unique constraint + transaction + local existence check | Concurrent callbacks create at most one user. |
| Duplicate provider mapping | Composite database unique constraints | Race test and unique violation recovery. |
| Open redirect | `StorefrontRedirect` allow-list and session intent | External/`//`/admin URLs ignored. |
| Session fixation | Rotate session after successful callback | Session ID changes, session version matches. |
| Token/secret leakage | No token persistence; no secrets or raw claims in logs/UI | Database schema and log assertions. |
| Consent bypass | CSRF-protected POST start + accepted terms validation | Google register start without accepted terms fails. |
| Unwanted marketing consent | Do not derive marketing consent from scopes/terms | New account default remains false. |
| Referral abuse | Attach referral only for new account; current referral service eligibility | Existing social customer does not claim new-customer offer. |
| UI phishing/confusion | Reusable clearly labelled Google button; no external JS | Keyboard, visual, and accessible-name QA. |
| Provider outage | Safe exception handling and local auth fallback | Mocked provider failure and staging outage behavior. |

## 13. Operational configuration

Placeholder configuration only:

```dotenv
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=
```

`GOOGLE_REDIRECT_URI` must be an exact, stable, absolute HTTPS URL that matches the Google Cloud OAuth client configuration. A typical route shape is:

```text
https://YOUR-PUBLIC-HOST/auth/google/callback
```

Do not derive it from query parameters or trust arbitrary incoming host headers. Use the configured URL and verify the Laravel URL/proxy configuration in staging.

## 14. External references

- [Google OpenID Connect: identity claims and `sub`](https://developers.google.com/identity/openid-connect/openid-connect)
- [Google OpenID Connect reference](https://developers.google.com/identity/openid-connect/reference)
- [Laravel Socialite](https://laravel.com/docs/13.x/socialite)
- [OWASP Email Validation and Verification Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Email_Validation_and_Verification_Cheat_Sheet.html)
- [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html)
- [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html)
