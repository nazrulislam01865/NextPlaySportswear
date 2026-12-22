# Archive 2(6) — isolated non-database regression evidence
Tools: PHP 8.4.28 and Node 24.24.0. No uploaded application code was changed.
The exact user-provided archive has SHA-256 9c163cf9049108f7353f0f5426c5040598d2a0f77f09a5c3f0e7d235baf8d59d.
## Executed
- PHP syntax check: `find app routes config bootstrap database tests -type f -name '*.php' ! -name '*.blade.php' -print0 | xargs -0 -n 75 php -n -l`: all 1,035 files passed. Blade templates are not tested by this check.
- `TZ=Asia/Dhaka node --test tests/frontend/*.test.mjs tests/js/*.test.mjs`: 52 of 63 checks passed, 11 failed, none skipped. The prior delivered Deep Review source was run with the same Node version, region and file selection. All 11 failure titles were identical in both runs. This comparison concerns this Node suite only, not the report's historical integration branch and not the full framework test suite.
- Three packaged standalone dashboard scripts (`php -n tests/Regression/NextPlayDashboard{AsyncLayout,DesignSystem,SharedHeader}StaticCheck.php`, run individually): 34 of 34 source assertions passed on both builds.
- `python3 tests/security/test_security_guard.py`: exited 1; default guard file missing, no cases executed. The archive does not ship `.claude/hooks/security_guard.py`, the proposed guard or the required `scripts/security-safe-test.sh`.
## Not executed
The PHP framework suite was not started: the archive’s mandatory database-safe runner was missing. Do not substitute direct PHPUnit or use the developer/production database. Supplying a complete security/integration export with its reviewed wrapper, guard and matching lockfiles permits a valid fresh run under disposable SQLite with no live services.
The standalone Markdown's 47/47 guard and 1,334 PHPUnit results concern its reported branch, not a successful run on this upload.
## Shared JS failures on this upload and the previous Deep Review build
- bulk quote exclusively uses the scoped production form system
- all existing bulk quote payload fields and sections are kept
- original server submission rules retain their required and optional constraints
- assistance sidebar uses centralized Expose typography
- all bulk quote optional labels display lowercase parenthetical text
- existing form data, sections and submission action are preserved
- shipping method options have icons but preserve the original select
- attachments first, notes full width, no privacy icon or request summary
- WhatsApp number is admin editable with old permissions and no DB migration
- source and shipped assets use one scroll-intent handler, no scroll-driven offset
- all primary customer-facing form families use the shared class
