# NextPlay | GBP-native catalogue and configurable currency master

This release supersedes the earlier regional pricing package. The merchant has clarified that the existing catalogue price amounts were entered as British pounds. They are **GBP**, not USD. Additional currencies are separate author-entered price books; there is no exchange-rate conversion.

## Upgrade safely

1. Back up the existing database and deployment; use the complete updated ZIP. Keep your local or live `.env`, storage, uploads and existing payment credentials. Try the migration on a staging database copy first.
2. Run `php artisan migrate` locally (or `php artisan migrate --force` in an authorized staging/production rollout), then clear cached configuration, routes and views using the project's normal process. The release adds catalogue denomination/master metadata and storefront currency permissions. It does not alter recorded monetary values.
3. Pre-existing legacy USD-labelled native catalogue prices are reclassified to GBP without conversion. Existing native product quantities, fabric/size tables, option charges and per-piece shipping values remain intact. Already recorded USD carts/orders, direct invoices, receipts, refunds, payments and negotiated quotes retain their existing currency and amount. Old USD basket lines are not turned into GBP; if no independent USD book is ready, they are unavailable for checkout and retained until the market price is provided.
4. **Conflict safeguard:** if you previously saved a genuinely independently authored GBP book for a USD-native product (for example, during testing of the earlier release), the migration refuses to overwrite either book and reports the affected product IDs/SKUs. Keep both sets of data, review which was intended as the actual existing GBP rate, and reconcile with a backed-up database before retrying. A completely empty placeholder is not an authored price and is safely reconciled. Do not arbitrarily delete or convert prices or roll back this data migration by relabelling values.

## Master data and product pricing

1. Open **Admin → Master Data → Currencies**. The existing Currencies records are shared with invoice master data; storefront permissions and activation are separate to avoid changing payment/invoice availability accidentally.
2. GBP is seeded as the default shopping region. The existing USD, EUR and AUD entries are available to configure. Click **Add Currency** to add another supported two-decimal ISO 4217 currency, e.g. CAD. Enter the currency name, region code/label, flag, symbol, display order and storefront enabled status. A currency code is immutable; disable rather than delete it. Use a distinct currency code/symbol that shoppers can identify.
3. Add a new market in **Admin → Products → Create/Edit Product → Market availability**. Use the currency tabs in the existing Pricing & Quantity Tiers and Fabric-based pricing sections. The new tab retains the native pricing table structure (quantity bands, columns and scopes where applicable), but its monetary cells are intentionally blank. Enter the new market's own product/fabric/size/shipping and additional charges, import the appropriate independently authored spreadsheet if desired, and save. Missing applicable rates never become a free or converted price. Saved independent books remain when disabled.
4. Select the new market in the shared header. The region is selectable after there is a published product with a complete available local book. The shopping-region selector shows the selected market across browsing, search, category, detail, wishlist, and cart. Switching baskets does not convert or delete another market's amounts. Existing historical financial records keep their stored currency. The global default can be changed in Currencies only to an available enabled book; GBP stays enabled as the native catalogue denomination.
5. Check that the same product configuration applies the same quantity-tier and per-piece shipping rules in each market. The rates are separate; only the calculation is shared. Confirm actual per-piece normal/urgent shipping rates before making purchases available.

## Payment and integration boundaries

The currency master is not a payment configuration. A new ISO currency needs explicit merchant-confirmed Stripe presentment support (`STRIPE_CURRENCY` or `STRIPE_STOREFRONT_CURRENCIES`) and verified hosted checkout, amount/currency consistency, signed webhooks, idempotency and refund behavior before enabling live checkout. The existing direct-invoice currency policy remains unchanged. Stripe settings are not automatically rewritten by the GBP catalogue migration. Global fixed USD promotions, existing account USD rewards, and USD-only FlowTrack integration are not silently relabelled. Non-USD bulk quote requests can be handled locally, but external synchronization requires its corresponding currency contract to be verified. This project still does not implement a new tax or shipping-destination rules engine.

Test the actual MySQL/MariaDB database on staging and the merchant's Stripe test-mode account before deploying live. No production deployment, live payment, real email or external sync was performed during this release's isolated implementation and verification.


## Final verification update: shipping calculator purity

The first full baseline comparison discovered eight standalone shipping-calculator errors: the new dynamic currency formatter inadvertently relied on Laravel's request container. This is corrected without changing any shipping rate, quantity tier, payment, currency master, migration or browser layout. The cart service now resolves actual configured symbol data and supplies it to the pure calculator. The historic USD unit calculation, GBP and independently authored CAD formatting are tested without a request/database.

- The original standalone shipping smoke script passed; corrected shipping unit suite 11/11 (44 assertions).
- Independently extracted affected cohort 64/64 (677 assertions), including all eight previously errored original checks, real market-currency shipping labels, checkout, and session-cart handoff.
- Repeated real-browser checks: GBP, USD, EUR, AUD, CAD all real listing/category/detail/suggestion/cart flows, GBP restore, authenticated review £137.04 + £5.40 = £142.44, unconfigured payment blocked, 390px viewport without overflow, zero JS errors.
- Final full PHP comparison to the verified V2 baseline: 1504/1541 → 1515/1552; 11 new tests passed and no new failure or error identities. Inherited results: 31 failures, 6 errors.
- Full JS baseline 108/120 → corrected 110/122, same 12 inherited failing identities and no newly failing cases.
- No additional migration or asset rebuild is required for the calculator correction. The prior full release's fresh 163 migrations, route/view caching, historical-record preservation and partial-upgrade evidence remain applicable. MySQL/MariaDB staging rehearsal and real Stripe test-mode verification are still recommended before production.
