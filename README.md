# NextPlay — Google Customer Authentication

This package gives Codex and Claude Code a source-grounded implementation and QA specification for adding Google-based customer sign-up and sign-in to the supplied NextPlay Laravel project.

## Package contents

| File | Purpose |
|---|---|
| `AGENTS.md` | Repository-wide rules for Codex, Claude Code, and other agents. |
| `CLAUDE.md` | Claude Code entry point, safe commands, architecture notes, active task, and execution rules. |
| `docs/google-auth/GOOGLE_AUTH_IMPLEMENTATION_PLAN.md` | Phased implementation plan and expected source-file touch points. |
| `docs/google-auth/GOOGLE_AUTH_SECURITY_AND_ARCHITECTURE.md` | OAuth flow, identity resolution, database design, threat controls, and edge-case policy. |
| `docs/google-auth/GOOGLE_AUTH_ACCEPTANCE_CRITERIA.md` | Functional, security, compatibility, accessibility, and regression acceptance criteria. |
| `docs/google-auth/GOOGLE_AUTH_QA_AND_GO_LIVE.md` | Test matrix, safe local QA, Google Cloud setup, staging checklist, deployment, monitoring, and rollback. |

## Required reading order

1. `AGENTS.md`
2. `CLAUDE.md`
3. `docs/google-auth/GOOGLE_AUTH_IMPLEMENTATION_PLAN.md`
4. `docs/google-auth/GOOGLE_AUTH_SECURITY_AND_ARCHITECTURE.md`
5. `docs/google-auth/GOOGLE_AUTH_ACCEPTANCE_CRITERIA.md`
6. `docs/google-auth/GOOGLE_AUTH_QA_AND_GO_LIVE.md`

## Project baseline used to prepare the documents

The supplied `Archive(2).zip` snapshot contains a Laravel 13 / PHP `^8.3` storefront using Blade, Alpine.js, Tailwind CSS, and Vite. It has separate `web` and `admin` session guards, a three-step customer registration flow with session-bound email-code verification, a `CustomerRegistrationService`, customer referral registration, Laravel email verification, a welcome-email listener, guest-cart claiming on login, and customer session-version enforcement. No Socialite/Google OAuth implementation or `laravel/socialite` dependency was found in the supplied snapshot.

The uploaded standalone `AGENTS.md` and `CLAUDE.md` match the files in the archive. The archive is a snapshot: the coding agent must inspect the developer's actual working tree before changing any code and must preserve unrelated in-progress work.

## High-level implementation decisions

- Use the server-side Google driver in Laravel Socialite; no browser-side Google SDK is needed.
- Keep Socialite state validation enabled. Do not call `stateless()` for the session-based storefront flow.
- Google sign-in from the login screen is sign-in-only. It must not silently create an account.
- Google registration from the registration screen is a separate CSRF-protected POST start step that validates Terms and Conditions / Privacy Policy acceptance before leaving the site.
- Identify a linked Google account by the Google OpenID Connect `sub`, not by email.
- Require Google's raw `email_verified` claim to be the boolean `true`.
- Add a `social_accounts` identity table with database uniqueness constraints. Do not store OAuth tokens when the feature only needs authentication.
- Automatically match an unlinked Google identity to a local account only when the local account is an already-verified, active customer. Never link an admin, inactive/suspended customer, or locally unverified account.
- Create a genuinely new customer through the existing `CustomerRegistrationService`, preserving referral attribution and the verified-user/welcome-email lifecycle.
- Authenticate through the `web` guard only, rotate the session, preserve safe intended redirects, and retain guest-cart claiming/session-version behavior.

## Use with Codex or Claude Code

Open the actual NextPlay repository (the directory containing `artisan` and `composer.json`) in your coding agent. Copy these documents into that repository while preserving or merging legitimate newer instructions. Then ask the agent to follow the required reading order and execute the phases. Keep normal permission prompts enabled.

**Suggested first task prompt:**

> Read `AGENTS.md`, `CLAUDE.md`, and all four files under `docs/google-auth/` in the specified order. Audit the current working tree and current customer-authentication implementation before editing. Follow the phases exactly. Implement Google customer sign-up and sign-in without weakening the existing email-code registration, password login, referral flow, admin/customer guard separation, session-version protection, or database safeguards. Add automated tests with fake Socialite responses, run the documented safe QA checks, inspect the complete diff, and report what was passed, failed, blocked, skipped, and not run. Do not deploy or run a persistent-database migration.

## Important operator actions

The coding agent can prepare the Laravel integration, but a project owner must create/configure the OAuth client in Google Cloud Console and supply the client ID, secret, and exact callback URI through the approved secret-management process. Real Google callback verification must be performed on a reachable HTTPS staging environment with an authorized test account. Never place real credentials in these documents or in source control.

## Source and compatibility references

- [Laravel Socialite documentation](https://laravel.com/docs/13.x/socialite)
- [Laravel Socialite on Packagist](https://packagist.org/packages/laravel/socialite)
- [Google OpenID Connect reference](https://developers.google.com/identity/openid-connect/openid-connect)
- [Google OpenID Connect discovery and claims](https://developers.google.com/identity/openid-connect/reference)
- [OWASP Email Validation and Verification Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Email_Validation_and_Verification_Cheat_Sheet.html)
- [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html)
