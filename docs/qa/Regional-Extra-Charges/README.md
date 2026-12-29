# NextPlay regional extra charges — verification

This complete source package is based on the exact supplied Archive 2 (20261229-162824). Existing per-currency books stay independently authored; no conversion is performed. Original customization, size, sample, production, and shipping fields render the enabled markets inline. Explicit zero is a valid amount; an untouched blank is not silently copied from another market. Disabled currency values are retained. No new database migration is required. The existing GBP migration's blank-book guard now recognizes only validated generated missing-charge diagnostics; authored amounts (including zero) and malformed/unknown payloads still stop reconciliation.

## Verification
- Production Vite build completed (6 entrypoints and 7 verified manifest-referenced assets).
- Fresh extracted final source successfully booted, migrated the synthetic SQLite database and cached routes and Blade views. Actual MySQL and real provider/email delivery are not part of this test.
- Full PHP comparison: baseline 1531/1575, final candidate 1538/1582. 39 inherited assertion failures and 5 inherited errors; no newly failing test identities. All new tests pass.
- Full JavaScript comparison: 112/124 to 116/128; same 12 inherited failures.
- Exact focused extracted suite: 43/52 with 452 assertions; all unsuccessful identities also fail on the supplied baseline.
- Chromium synthetic authenticated admin: original inline controls on first create, zero vs nonzero, native/alternate visibility, market values retained through actual create, edit reload, disable/re-enable, narrow viewport inline control (247px client/scroll). The existing 502px document overflow at a 390px viewport is identical on uploaded baseline and candidate, due to unchanged table/screen-reader controls; not altered by this change. Production range and sample price persistence. Independently verified authored size rates GBP 0/1.50 and USD 0/2.50 hydrate correctly and survive market toggles.
- Actual storefront builder review and server cart: GBP £55.00 and USD $113.30 for distinct independently authored prices, two per-piece/fixed effects, size, sample, production and shipping.
- No live payment, email, deployment or live database changes. Existing broad failures remain separately actionable; this is not blanket production certification.

## Local installation
Back up your current code and database first. Extract the complete project without replacing your existing .env or application data/storage. Use the locked dependencies and PHP version your project requires. Clear Laravel configuration, route and view caches and refresh the browser so the supplied compiled assets are loaded. There is no new migration in this release.
