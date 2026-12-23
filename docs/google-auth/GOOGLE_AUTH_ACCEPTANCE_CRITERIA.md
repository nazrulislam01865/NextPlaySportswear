# Google Customer Authentication — Acceptance Criteria

Use this document as the feature sign-off checklist. A task is not complete because the Google button is visible or a mocked callback returns HTTP 200. Every applicable security, persistence, regression, UI, and deployment criterion must be evidenced.

## 1. Authentication entry points

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| AUTH-001 | Must | Login page displays a clearly labelled Google sign-in option consistent with NextPlay auth styling. | Browser desktop/mobile + view regression. |
| AUTH-002 | Must | Standard registration page displays Google registration only on the initial step. | Browser + view regression. |
| AUTH-003 | Must | Referral registration displays Google registration only on the initial step and preserves referral offer content. | Browser + referral regression. |
| AUTH-004 | Must | Google sign-in from the login page cannot silently create a new account. | Feature test: login intent with unknown email creates no user. |
| AUTH-005 | Must | Google registration uses a CSRF-protected POST start step and requires Terms and Conditions / Privacy Policy acceptance. | Feature test for missing, false, and accepted terms. |
| AUTH-006 | Must | The local email/OTP/password registration remains available and retains all three steps. | Existing registration tests + browser QA. |
| AUTH-007 | Must | Referral Google registration uses the same registration consent gate and does not allow a pre-existing account to claim the new-customer referral benefit. | Referral feature tests. |
| AUTH-008 | Must | Google registration does not imply or set marketing consent. | Persisted user field assertion. |
| AUTH-009 | Should | A single reusable Blade Google button is used across the three entry points. | Source inspection + rendered UI. |

## 2. OAuth protocol and provider data

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| OAUTH-001 | Must | Only the official `laravel/socialite` package is used unless an audited compatibility reason requires otherwise. | Composer files / dependency review. |
| OAUTH-002 | Must | Resolved Socialite version supports the live Laravel/PHP version and `composer audit` has no unresolved applicable advisory. | Composer show + audit output. |
| OAUTH-003 | Must | OAuth uses session-backed state validation. No call to `stateless()` exists in the browser flow. | Source search + invalid-state test. |
| OAUTH-004 | Must | Requested scopes are limited to `openid`, `email`, and `profile`. | Source inspection / mocked redirect assertion. |
| OAUTH-005 | Must | Callback requires non-empty Google `sub`, a syntactically valid email, and raw `email_verified === true`. | Provider fake tests for valid and invalid claim types. |
| OAUTH-006 | Must | Identity lookup is based on `(provider, provider_user_id)`; email is used only for safe first-link matching. | Service tests/source review. |
| OAUTH-007 | Must | Callback rejects missing/expired session intent and invalid OAuth state. | Feature tests. |
| OAUTH-008 | Must | User cancellation, provider downtime, invalid state, and configuration errors show safe user messages. | Feature tests and browser behavior. |
| OAUTH-009 | Must | No access, refresh, or ID token is stored in the database or logs. | Schema inspection + database/log assertions. |
| OAUTH-010 | Should | Provider claims, OAuth code, raw callback query, tokens, and session identifiers are excluded from logs and user-facing messages. | Log assertions / code review. |

## 3. Database and account resolution

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| DATA-001 | Must | A separate `social_accounts` table maps one provider identity to one local user. | Migration/schema assertions. |
| DATA-002 | Must | Database enforces unique `(provider, provider_user_id)`. | Schema inspection + duplicate insert test. |
| DATA-003 | Must | Database enforces unique `(user_id, provider)`. | Schema inspection + duplicate insert test. |
| DATA-004 | Must | `social_accounts.user_id` has a foreign key to `users` with intended delete behavior. | Schema assertion. |
| DATA-005 | Must | Google subject is stored as its exact opaque string and compared case-sensitively where the database requires it. | Migration review + targeted test. |
| DATA-006 | Must | No modification is made to the existing users email uniqueness constraint. | Migration/diff review. |
| DATA-007 | Must | New customers are created through `CustomerRegistrationService` or a carefully extended equivalent. | Service spy/feature test + source review. |
| DATA-008 | Must | A new customer receives `role=customer`, `is_active=true`, normalized email, hashed random local password, and persisted `email_verified_at`. | Database assertions. |
| DATA-009 | Must | New account and provider identity mapping are persisted atomically. | Transaction/failure-path test. |
| DATA-010 | Must | Concurrent callbacks cannot create duplicate local users or provider mappings. | Unique constraint and race recovery test. |
| DATA-011 | Must | Subsequent Google login by an existing `sub` does not overwrite local profile, password, role, status, referral, or consent fields. | Snapshot before/after assertion. |
| DATA-012 | Must | No OAuth tokens or raw provider payloads are persisted. | Schema and database assertions. |

## 4. Safe account-linking and role policy

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| LINK-001 | Must | An already-linked `sub` authenticates only an active local customer. | Feature tests. |
| LINK-002 | Must | An unlinked identity matches an existing customer only if local `email_verified_at` is non-null and `is_active=true`. | Feature tests. |
| LINK-003 | Must | Existing admin account email is never linked or authenticated by the customer Google flow. | Admin collision test. |
| LINK-004 | Must | Existing locally unverified account is not auto-linked, authenticated, or duplicated. | Pre-hijacking test. |
| LINK-005 | Must | Suspended/inactive customers are not linked, activated, or authenticated. | Feature tests. |
| LINK-006 | Must | No branch promotes a user to customer or modifies their role/status. | Source review + role assertions. |
| LINK-007 | Must | Account existence/status is not exposed in pre-verification errors or logs. | Message and log assertions. |
| LINK-008 | Must | Login intent never creates a new user. | Feature test. |
| LINK-009 | Must | Registration intent can create a new user only after valid server-side consent and verified Google email. | Feature test. |
| LINK-010 | Should | If an existing verified user is linked during registration intent, it logs in as the existing user and does not attach a new-customer referral. | Referral test. |

## 5. Session, redirect, and lifecycle integration

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| SESSION-001 | Must | Successful authentication uses `Auth::guard('web')` only. | Auth facade assertions/source review. |
| SESSION-002 | Must | `Auth::shouldUse('web')` follows local conventions. | Source review / test. |
| SESSION-003 | Must | Session ID rotates after successful callback. | Feature test. |
| SESSION-004 | Must | `auth_session_version` is bound to the authenticated customer's current version after callback. | Follow-up protected request test. |
| SESSION-005 | Must | `last_login_at` follows the same semantics as the existing customer login flow. | Database assertion. |
| SESSION-006 | Must | Normal Laravel login event fires so guest cart claim behavior remains active. | Event/listener integration test. |
| SESSION-007 | Must | Safe intended URL is preserved through the OAuth round trip. | Feature test. |
| SESSION-008 | Must | External, protocol-relative, admin, and auth-page redirect targets are rejected by `StorefrontRedirect`. | Redirect sanitization tests. |
| SESSION-009 | Must | One-time Google intent and consent state are consumed/cleared after success or terminal failure. | Session assertions. |
| SESSION-010 | Must | Admin guard state, admin login, RBAC, and admin sessions are unchanged. | AuthenticationSeparationTest plus Google admin-collision tests. |

## 6. Email verification and referrals

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| LIFE-001 | Must | Newly created Google customer has `email_verified_at` persisted even when local email verification is configured as enabled. | Config-on feature test. |
| LIFE-002 | Must | `Verified` event fires once for a new Google customer after timestamp persistence. | Event fake/order assertion. |
| LIFE-003 | Must | Existing verified customer's social link does not fire another `Verified` event. | Event assertion. |
| LIFE-004 | Must | Existing welcome-email listener remains idempotent. | Listener/welcome email test. |
| LIFE-005 | Must | New Google registration within a valid referral session attaches the referrer only to the new customer. | Referral database assertions. |
| LIFE-006 | Must | Existing Google customer cannot receive the new-customer referral offer. | Referral eligibility tests. |
| LIFE-007 | Must | Local OTP registration and legacy email verification continue to work. | Existing test suites. |

## 7. User interface and accessibility

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| UI-001 | Must | Google control uses current NextPlay fonts, theme, spacing, and auth layout. | Browser visual comparison. |
| UI-002 | Must | All existing email/password fields, OTP controls, terms, errors, empty states, and links remain present. | Browser inspection + view tests. |
| UI-003 | Must | Google control has a meaningful accessible name and is keyboard operable. | Keyboard/manual accessibility QA. |
| UI-004 | Must | Visible focus indicator and sufficient contrast remain present. | Browser/manual QA. |
| UI-005 | Must | Separate Google form/link does not accidentally submit local OTP/password forms. | Browser interaction test. |
| UI-006 | Must | At narrow mobile widths there is no horizontal overflow or clipped button/error text. | Responsive QA. |
| UI-007 | Should | Button has appropriate pending/disabled feedback without creating duplicate callback requests. | Browser interaction test. |
| UI-008 | Must | Auth endpoints do not cause external Google scripts to be added to the CSP. | Header/source review. |

## 8. Regression and delivery

| ID | Priority | Acceptance criterion | Verification |
|---|---|---|---|
| REG-001 | Must | Existing email/password login and remember-me behavior pass. | Existing tests. |
| REG-002 | Must | Existing three-step registration and OTP throttling pass. | Existing tests. |
| REG-003 | Must | Existing referral registration and checkout eligibility tests pass. | Existing tests. |
| REG-004 | Must | Password reset, email verification, account suspension, and customer/admin separation tests pass. | Existing tests. |
| REG-005 | Must | Relevant PHP formatting/syntax checks and frontend build pass. | Command output. |
| REG-006 | Must | Relevant Node frontend regression checks pass. | Command output. |
| REG-007 | Must | Full diff contains no secrets, environment values, unrelated modifications, generated files, or accidental route/middleware changes. | Diff review. |
| REG-008 | Must | Real Google login and registration have been tested on reachable HTTPS staging with an authorized test account. | Operator QA record. |
| REG-009 | Must | Production migration/deployment is approved by the owner after backup verification. | Deployment approval/record. |
| REG-010 | Must | Final implementation report separates passed, failed, blocked, skipped, and not-run checks. | PR/task report. |

## 9. Sign-off

Before marking complete, record:

- [ ] Technical owner reviewed account-linking policy and consent flow.
- [ ] Security reviewer inspected OAuth state, raw claims, DB uniqueness, session rotation, role boundaries, and logging.
- [ ] QA verified all automated tests and browser scenarios.
- [ ] Product owner approved the Google button labels and terms presentation.
- [ ] Deployment owner approved the exact callback URL, secrets configuration, schema migration, and rollback procedure.
- [ ] Real staging Google sign-in and sign-up completed successfully.
- [ ] No unresolved critical/high findings remain.
