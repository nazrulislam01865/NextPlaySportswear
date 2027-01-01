# NextPlay – cache, pricing and inventory QA summary

**Status:** requested five workstreams implemented and verified in isolated environments. Independent code review verdict: CLEAN (no confirmed blocker or major remaining in the reviewed paths). The supplied ZIP is the sole code baseline. No production connection or deployment, no GitHub change, and no Redis/worker/configuration change. No new migration. The existing design, assets and database migrations are byte-identical.

| Check | Result |
|---|---|
| Exact supplied six-suite baseline | 23/31 passed; 7 assertion failures + 1 error; 293 assertions; all names and messages match the uploaded log. |
| Final release related comparison | 154/157 passed; 4,410 assertions; all eight named failures resolved; remaining three were present in the 134-test baseline; no new failure or skip. |
| Exact fresh extraction | 79/79 focused tests passed, 3,364 assertions; includes dedicated real Redis generation/cleanup, transaction tests, current prices, category assignments, and inventory. All 2,200 fingerprinted application, asset and test paths matched. |
| Pricing/size/import targeted | 37/37, 400 assertions across the final pricing and importer checks; these overlap with other counts and are not added to a grand total. |
| Native SQLite/Redis | Guarded concurrency test ran six processes and 60 mixed version advances, exact above 2^53, cold initialization/eviction, legacy lock held, serialized and compressed PHP Redis paths. |
| Native MySQL 8.4.13 and MariaDB 11.8.10 | Fresh existing migrations with dedicated Redis; five distinct acceptance replays on both engines, including 15 warm/commit/savepoint assertions, actual overlapping authored books, stale native inputs and real importer wait. |
| Scoped browser Chromium | 9/9 groups passed at 1440×900 and 390×844, 10 real region form HTTP 303 responses, six inspected pixel-identical component PNGs. |
| Independent code review | Final CLEAN, including native price/read-lock correction and importer parent-first ordering. Existing Claude reviewer and QA profiles were read and used as review/verification criteria; the separate Claude runner and hooks were not invoked here. |
| Production rollout | Not performed. No live merchant/payment credentials or real Stripe payment was used. |

## Resolved baseline failures

The category rename failure now has the live canonical display title for the shared presenter. Actual saved category selections, explicit kit/editorial title overrides, and product pivots survive. Two related old title-alias assertions were reconciled with the approved canonical-name rule. Five pricing-predicate assertions remain active and pass via actual readiness logic. Two old exceptions were replaced with positive checks for view-only display, missing prices and disabled ordering. Valid paid/zero/fabric price and independent currency assertions were not weakened.

Three failures in the related comparison remain unchanged from the original archive:
- `DirectInvoiceStripePaymentTest` — historical saved artwork reuse.
- `StorefrontCatalogFiltersTest` — master-data color/Pantone tag filtering.
- `StorefrontCategoryTest` — older stocked-sport children and category-count expectation.

These are outside the user's cache/inventory request. Nothing has been hidden or marked passing.

## Concurrency and inventory evidence

Native MySQL 8.4.13 reproduced historical stale JSON price overwriting in a deliberately overlapped REPEATABLE READ transaction on the pre-fix source. The final version kept the independently authored USD scalar and tier at $19.79; regional USD mesh $24.83 and native fabric amounts remained independent. It also correctly marked a price book incomplete for a newly required fabric/charge. Oracle MySQL completed on the first attempt. MariaDB's deliberate stale-snapshot conflict (1020) safely rolled back without price or generation mutation; the optional test harness retried the **whole new test operation** and verified the identical final outcome, not an automated production retry. The real import command acquired the product lock ahead of child changes, waited for the other writer, then used the newly committed native prices rather than stale input; persisted USD remained independent.

Current checkout verifies combined quantities against database stock before new order creation. Existing no-deduction/no-restoration policy stays unchanged. Repeated checkout and simulated verified payment confirmation preserved a single order and payment in focused tests. This is not a new stock reservation or overselling guarantee across simultaneous independent orders. Existing backorder and untracked-inventory behavior remains.

## Browser, delivery and limits

See `browser/QA-summary.md`, six cropped synthetic-component screenshots and structured scenario results. Both old and new source omit the synthetic uploaded hero asset; four original-equivalent 403s were observed, with no 5xx, uncaught JS exception or failed local request. No actual payment placement or live sign-in was performed in the browser. Backend tests cover checkout and replay separately.

See `native-qa/README.md` for optional reproducible isolated acceptance scripts and redacted evidence. The Docker wrapper was syntax-checked, not executed; the same PHP scripts actually ran on isolated native instances. Existing Redis standalone and packed serialization paths were verified, not a live production Redis Cluster or failover. Unknown obsolete versioned/filter keys remain unreachable and expire with their finite TTL; no global key scan or clear. Raw SQL operations outside the application must explicitly trigger equivalent invalidation after commit. Performance timings on the live website have not been measured.

See the main `docs/NextPlay-Cache-Inventory-Update.md` for rollout notes. Only copy from this archive after reviewing and backing up your own local working tree; preserve `.env`, database, and uploads. No deployment has been authorized or performed.

## Broad before/after regression

The original full PHP suite ran 1,676 tests: 1,624 passed, 46 assertion failures and six errors. The integrated pre-final-locking snapshot ran 1,698 tests: 1,655 passed, 37 assertion failures, five errors and one opt-in Redis test skipped by design (the actual isolated Redis test passed separately and in the fresh extraction). All remaining failure/error identities and types match the original source; ten original failures were resolved, including all eight reported and two related title assertions. There were **zero new failure/error identities**.

The broad suite started before the last three narrow native lock changes (product/pricing relation current reads, shared size-master validation, and importer parent-first ordering). Those three paths were verified separately on the final source with the exact release-related comparison, 79-test fresh-extraction replay, native concurrency/importer tests on both real SQL engines, and final browser verification. The broad count is not presented as a second full suite run after the final lock adjustments.
