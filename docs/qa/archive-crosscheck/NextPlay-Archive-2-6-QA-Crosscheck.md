# NextPlay: uploaded archive vs. security report

**Decision: BLOCKED for production.** The Markdown describes an integration branch, but the attached ZIP does not contain several of its key changes. This is a finding about the uploaded copy, not a claim about the user's separate working branch. Do not deploy this ZIP as the remediated build.

- **Archive checked:** Archive 2(6).zip, SHA-256 `9c163cf9049108f7353f0f5426c5040598d2a0f77f09a5c3f0e7d235baf8d59d`.
- **Reference:** NEXTPLAY_SECURITY_AUDIT_REPORT_2026_12_22.md, SHA-256 `45f614d0ca3872a63ae4c3bd59c81ba0b332ab054ee73b4401895de11f202ebe`.
- **Scope:** compare the two uploads, inspect packaged code and evidence, and run safe local QA where possible. No changes, merge, deployment, real payments, or live-system tests. The previously delivered security ZIP and the feature ZIP are separate, not substitutes for this archive.

## What a non-developer should know

The report says this build added two-step admin sign-in, stricter controls on who can change settings, independent FlowTrack credentials, and upgraded software libraries. Those changes are not in the uploaded code. The small test safeguards that are present do not replace the missing safe test command. An ordinary browser pass, even if successful, does not show that the missing security controls work.

## Each reported finding checked

Of the 21 findings, 15 reported changes are absent or conflict with the ZIP, two are partly evidenced, two remain operator checks, one needs a report correction, and one has insufficient evidence for the claimed test coverage.

| ID | Result on this ZIP | Evidence and meaning |
|---|---|---|
| 001 | **Partly present** | `tests/TestCase.php` bypasses config caches and checks for in-memory SQLite. The guard smoke harness exists, but its hook/settings and the required `scripts/security-safe-test.sh` do not. The previous 47/47 result cannot be assigned to this copy. |
| 002 | **Reported change absent** | `SecurityHeaders.php` still has the older enforced browser policy. The report-only policy, nonce wiring and reporting endpoint are not packaged. |
| 003 | **Reported change absent** | `VerifyFlowTrackIntegration.php` and `config/flowtrack.php` still use a shared credential. The capability-based credentials, signed request controls and legacy retirement configuration are absent. Partner rollout cannot be assessed. |
| 004 | **Reported change absent** | Database configuration still contains fallback credentials; no production credential guard was found. The actual live account and its permissions were not inspected. |
| 005 | **Open / operator check** | The secure session-cookie setting depends on environment configuration; explicit trusted-proxy setup is not present in the bootstrap. Effective cookies, trusted proxies and HSTS must be verified on the deployed host. |
| 006 | **Report needs qualification** | The separate legacy signed-link verification switch defaults off. The packaged storefront registration controller still requires a matching, verified email code before signup, including the referral path. Those are separate controls. |
| 007 | **Reported change absent** | The three named admin upload requests do not use the reported SafeSvg file-content rule. Existing response protections do not prove direct web-server storage settings. |
| 008 | **Reported change absent** | The archive has no admin MFA migration or associated application workflow; the packaged login controller retains password-based sign-in. External identity-provider MFA was not checked. |
| 009 | **Claim not independently supported** | The order policy and some ownership-focused tests exist, but the reported 43-route two-customer matrix, coverage guard and results do not accompany this archive. Missing evidence is not proof of broken authorization. |
| 010 | **Open / operator check** | TLS, firewall, database permissions, secrets, restoring backups, Redis, storage and monitoring cannot be established from source files. |
| 011 | **Reported change absent** | `EnsureAdminPermission.php` still permits a request to continue if `AdminRbac.php` has no permission mapping. The claimed default-deny behavior is not in this copy. |
| 012 | **Reported change absent** | `RoleMatrixController.php` does not show the reported limits on granting permissions or the specified change audit event. Existing narrower checks are not equivalent. |
| 013 | **Reported change absent** | The archive enforces customer-session versioning but has no equivalent reported admin-session middleware or rotation on admin account changes. |
| 014 | **Reported change absent** | Existing login throttles are not the new account-wide minute/hour policy and clear-on-success implementation described by the report. |
| 015 | **Reported change absent** | The subscriber export is still classified under view access in the packaged role mappings, not the report's management-only rule. |
| 016 | **Reported change absent** | Email-code send/verify routes are throttled, but the separate registration email-change action lacks the described throttle. |
| 017 | **Reported change absent** | Rich-text views still render saved HTML directly at multiple display points; the reported display-time sanitization directive was not found. |
| 018 | **Partly present / evidence missing** | The packaged guard harness checks for a genuine guard response and handles a missing hook. The actual hook, settings, incident log and claimed installed state are not verifiable from this ZIP. |
| 019 | **Version mismatch** | All 17 named Composer/npm versions match the report's *before* column, not its patched column. The report's clean post-upgrade audit cannot be attributed to this ZIP. |
| 020 | **Reported change absent** | An admin-hiding middleware exists; its claimed priority change ahead of authentication is not configured in the packaged bootstrap. |
| 021 | **Reported change absent** | `SafeHtmlService.php` still uses the older sanitizer. The reported replacement with a structured HTML allowlist is not present. No exploit reproduction was attempted. |

## Report evidence and release claims

- **Branches and patches:** The archive has no Git history or branch refs, so the 12-branch merge, 62-file diff and working-tree state cannot be authenticated from it. The test-safety and authorization-test branch claims are not supported in full. The named admin, configuration, dependency, MFA, safe HTML and integration changes do not match the packaged source.
- **Dependency comparison:** The ZIP locks Laravel at **13.16.1**, the cited Symfony components at **8.1.0**, Guzzle at **7.12.1**, and Vite at **8.3.3**; the report describes **13.48.0**, **8.2.2**, **8.8.1**, and **8.4.5**, respectively. This is a lockfile comparison, not a fresh advisory count. The packaged Symfony lock still requires PHP 8.4.1 or later even though the root manifest allows PHP 8.3.
- **Evidence index:** The report's `docs/security/` register, acceptance criteria, matrix, test log, advisory outputs, designs, deployment checklist and proposed guard files are not packaged. The README references those files, which does not make them present.
- **Archive hygiene:** Integrity check passed. macOS metadata and Laravel bootstrap caches are present. No environment files, databases, key files, nested ZIPs or logs were found by filename in the basic release scan. Cache contents were not treated as safe or used; a name scan is not a comprehensive secret scan. Omit generated config/routes caches and OS metadata from a re-export.
- **Historical tests:** The source report lists 1,173 baseline cases with 74 failures, 1,334 final cases with 73 failures, and 161 passing added tests. Those are report claims from another working tree. This upload has no corresponding raw evidence and no required runner. None of those counts, nor counts from prior delivered ZIPs, are fresh results for this attachment.
- **Other claims:** No live Stripe or FlowTrack calls, mail delivery, PCI or ASVS sign-off, production configuration changes, or rollout were performed as part of this cross-check. The report's known-issue examples are not accepted as current runtime failures without fresh evidence.

## Fresh verification of the uploaded code

- **Build:** Vite production build passed with the archived lockfile. The six generated JavaScript/CSS assets matched the shipped bundles byte for byte. The regenerated manifest had the same files and entry points; only the source path for one dependency differed in the isolated build layout.
- **PHP syntax:** 1,035 ordinary PHP files passed syntax checks on PHP 8.4.28. This did not compile the Blade templates or execute the Laravel suite.
- **JavaScript regression:** 52 of 63 tests passed. All 11 failing test names also failed on the earlier Deep Review package under the identical Node test command; there were no newly failing cases in that JavaScript comparison. Three independent dashboard source checks passed all 34 assertions on both packages. See the companion `non-db-regression.md` for the exact scope, commands and test names.
- **Test guard and full Laravel regression:** The guard smoke harness stopped before running any cases because the required hook was absent. The mandatory safe wrapper is also absent, so full Laravel regression was not run on this upload. This is a blocker, not a pass.
- **Browser:** Isolated Chromium at 1440px and 390px passed home, signup entry, recovery entry, cart, tracking entry, guest redirect, customer login, account, order history and orders with the initial synthetic fixture. The corrected synthetic staff fixture passed password sign-in and loaded Admin Dashboard on desktop and phone. Order Details with a synthetic line item passed on both widths; the report’s historical 500 did not reproduce for this fixture. Across these runs, 0 uncaught JavaScript errors were recorded. Four legacy Expose font requests returned 404; the same files are absent in both ZIPs. Storage-backed home images were unavailable in the synthetic copy, which did not have production media. No real checkout, provider, permission matrix, email delivery, or live asset hosting was tested.

## Merge decision: do not merge Archive 2(6).zip

Keep **NextPlay-Security-Deep-Review.zip** as the security baseline. A byte-for-byte comparison against the earlier local source baseline found no change to application code, configuration, database migrations, routes, UI source, or either dependency lock in this upload. In the checked source scope, the only differences were `AGENTS.md`, `CLAUDE.md`, and the added guard-test harness. The harness cannot validate the guard without its missing hook; do not copy these files across as an automatic merge. The reconciled ZIP preserves every original Deep Review file byte for byte and adds documentation only. The Deep Review regression results remain evidence for that unchanged code; the new tests in this cross-check apply to Archive 2(6). Keep the Markdown as a reference. If you export the actual integration branch, review only its relevant changes against the Deep Review baseline, one change at a time, with a fresh test run before any merge.

## How to unblock the full review

Export the actual combined integration source, including the test wrapper and its guard/settings, the security findings register and evidence, and the updated dependency locks. Include the source commit ID or a diff against the earlier branch. Leave out real secrets and customer data, local databases, logs and generated config caches. Then rerun the full suite under the documented guard and compare failures by test name on the matching baseline. In approved staging, separately verify admin enrollment and recovery, hosting controls, database permissions, backup restoration, live integration configuration and Stripe in test mode. Do not change production until those gates are reviewed.
