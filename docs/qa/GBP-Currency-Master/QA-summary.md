# QA — GBP-native configurable currency master

Synthetic local testing only. No production deployment, no real payment, email or FlowTrack external synchronization.

## Exact package
- Source ZIP CRC verified, full application extracted. Vite production build passed; all 6 manifest entrypoints and 7 asset references exist.
- Fresh SQLite setup: 163 migrations passed including both new migrations; route and view caching passed.
- All prior non-build files retained; obsolete compiled JS replaced.
- Source application is byte-identical to the browser-tested/extracted archive. One post-seal frontend test fixture was made explicitly USD rather than relying on the newly GBP default, and a genuine GBP review case added. No production code changed after seal.

## Upgrade rehearsal
- Prior V2 database schema (161 migrations) populated with synthetic pre-existing product, independently authored AUD book, native quantity/fabric/shipping data, saved USD cart/items, order/items, payment and direct invoice.
- GBP denomination reclassification changed only catalog labels/index markers. Existing amounts, child pricing tables and historical financial rows remained identical; independent AUD data retained; partial previously committed master column recovered and replays preserved master.
- Core migration conflict test separately confirmed genuine authored book conflicts fail closed. Native MySQL/MariaDB rollout not performed; staging rehearsal and backup are required.

## Real browser checks
- Admin master: real CHF create, not selectable until complete price book, disabled unavailable, mobile compact CHF-to-GBP switch; no overflow or JS errors.
- Admin product: GBP default, separate USD/CAD general tables, CSV, save/reload, disable/re-enable and independent USD/GBP fabric table actual persistence; 390px responsive.
- Extracted production storefront: all five GBP/USD/EUR/AUD/CAD selected prices in listing, product detail, category, search suggestions and cart; GBP-only product hidden from other markets; GBP old dollar-prefixed authored cell displays pounds without conversion.
- Real authenticated GBP checkout: 12 × £11.42 product £137.04, shipping 12 × £0.45 = £5.40, total £142.44. Unconfigured payment blocked; no actual charge. Narrow mobile product no horizontal overflow; no uncaught JS errors.

## Automated coverage
- Independent focused implementation tests: cart and checkout 9/9 (123 assertions); header/master permissions 22/22 (222 assertions); catalogue 4/4 (137 assertions); admin 34 assertions including real GBP default and dynamic CAD; core master domain 4/4 (26 assertions).
- Full JS compared by exact test identity: V2 108/120 vs corrected 110/122, same 12 inherited failing identities and 2 newly passing tests. No new JS failure.
- Inherited USD test fixtures explicitly choose USD master or declare USD product denomination. New actual GBP-default tests exercise migrated data with no override.
- Legacy quote-related focused cohort 17/21: 4 inherited V2 quote POST/CSRF failure identities; no new failure in that cohort.
- Combined PHP extracted focused run: 95/99 passed; 1111 assertions; all nonpassing identities matched inherited V2 baseline (no new focused failures).
- Full extracted PHP comparison completed; the corrective follow-up below resolved the eight newly errored standalone checks. No new error/failure identities remain. This is not a production sign-off.

This is not a claim of zero pre-existing defects. See release documentation for rollout, conflict safeguard and payment constraints.

## Final verification update: shipping calculator purity

The first full baseline comparison discovered eight standalone shipping-calculator errors: the new dynamic currency formatter inadvertently relied on Laravel's request container. This is corrected without changing any shipping rate, quantity tier, payment, currency master, migration or browser layout. The cart service now resolves actual configured symbol data and supplies it to the pure calculator. The historic USD unit calculation, GBP and independently authored CAD formatting are tested without a request/database.

- The original standalone shipping smoke script passed; corrected shipping unit suite 11/11 (44 assertions).
- Independently extracted affected cohort 64/64 (677 assertions), including all eight previously errored original checks, real market-currency shipping labels, checkout, and session-cart handoff.
- Repeated real-browser checks: GBP, USD, EUR, AUD, CAD all real listing/category/detail/suggestion/cart flows, GBP restore, authenticated review £137.04 + £5.40 = £142.44, unconfigured payment blocked, 390px viewport without overflow, zero JS errors.
- Final full PHP comparison to the verified V2 baseline: 1504/1541 → 1515/1552; 11 new tests passed and no new failure or error identities. Inherited results: 31 failures, 6 errors.
- Full JS baseline 108/120 → corrected 110/122, same 12 inherited failing identities and no newly failing cases.
- No additional migration or asset rebuild is required for the calculator correction. The prior full release's fresh 163 migrations, route/view caching, historical-record preservation and partial-upgrade evidence remain applicable. MySQL/MariaDB staging rehearsal and real Stripe test-mode verification are still recommended before production.
