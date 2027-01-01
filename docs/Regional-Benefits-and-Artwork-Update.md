# NextPlay — regional benefits and artwork availability

## What changed

This release starts from the January 1, 2027 upload Archive 2(7).zip (SHA-256 f33210ddd6d0f5ae785447ec152dc63563aa21cc32b7061137a5add05c3dcd62). No older project archives were merged.

- Browse Categories → Shop by Sport: card width follows homepage Best Selling Team Gear's responsive sizing. Sports media remains square; cards never expand into unused row space. Existing images, order, links, category assignments and sidebar are unchanged.
- Promotions → Sales: select eligible currencies and enter each market's own discount and cap. Existing uncapped percentages retain their previous scope; legacy fixed/capped campaigns remain USD-only until explicitly configured.
- Discounts & Coupons: one code can have independent regional values, minimums and caps. Global/per-customer usage limits remain global, not multiplied by the number of markets. Existing coupons remain USD-only until GBP is expressly configured.
- Rewards Programme: separate progress target, next reward, friend discount, referrer bonus and minimum spend for GBP and USD. All five GBP fields blank means no GBP offer. Zero is a real bonus value. Existing progress and credit are scoped to each currency; customer-specific grants and overrides include a currency selector. Referral links retain their originating currency. A completed eligible paid order grants the agreed bonus once, even if the shopper switches markets later.
- Product Details → Design & Artwork: Use Our Design visibility is determined by actual available assigned artwork, not a manual toggle. A product without usable designs does not show an empty gallery option. Existing valid private order/cart artwork stays protected.
- Historical orders and monetary values are not converted or repriced. No new gateway, exchange-rate service or production setting is required.

## Safe rollout (staging first)

Two database migrations are required (regional fields, indexes and replacement of the single-customer reward-profile uniqueness constraint with customer + currency):

- 2027_01_01_090000_add_market_terms_to_promotions.php
- 2027_01_01_100100_scope_rewards_and_referrals_by_currency.php

Use a synchronized, verified database and uploaded-storage backup before upgrading. Test a copy with independent UK and US prices and existing reward history. Pause old application writers and safely drain or reconcile in-flight checkout/payment work before migration. Preserve all queue backlogs and Redis state. Follow your existing environment and release procedure. Keep your existing .env, customer data, uploads and payment credentials. Install dependencies from the lockfiles, deploy the built assets (or rebuild with npm ci and npm run build on Node 24), run the reviewed migrations using the normal Laravel php artisan migrate --force after reviewing migration status, refresh only the necessary Laravel code caches, and restart affected application workers after verification.

Old scalar promotion and reward values are not duplicated into GBP. Historical coupon redemptions remain linked to the original order; new redemptions store an explicit currency. Unlinked previous reward grants retain USD; linked referral/reward rows use the denomination recorded on their order where available. No duplicated wallet credit is created.

Do not roll back only the PHP code to a version that pools balances after GBP data exists. The migration downgrade guards deliberately refuse to discard currency-specific records or authored regional terms. Use a compatible forward repair, or a coordinated verified backup restore only after accounting for all post-release orders and payments. Do not delete money history to force a rollback.

## Admin steps

1. Promotions → Sales: enable UK/GBP and/or US/USD and enter the discount and cap for each.
2. Discounts & Coupons: create or edit a code, enable the intended markets and enter each market's value, minimum and cap. Save and reopen.
3. Rewards Programme: configure the five UK/GBP values separately from USD. Customer-specific grants and progress overrides are under the existing Customers details page, with the desired denomination.
4. In staging, select UK and US separately. Verify that product, cart, promotion, checkout, stored order and reward ledger agree. Complete the real merchant-account Stripe sandbox checks before deployment; code QA used simulated provider transport only.

## Stripe availability

Keep the existing STRIPE_CURRENCY setting (legacy default). For a merchant account verified to support both currencies, the existing central configuration uses STRIPE_PRESENTMENT_CURRENCIES=GBP,USD. Both regional books must be ready. The app continues to reject payment methods with legacy undenominated USD-only limits outside USD; do not remove or reinterpret those limits just to enable GBP. Both UK and US review/payment pages now use the same central Stripe eligibility condition; if a gateway is unavailable the Pay button is disabled and the user is informed. Existing saved order and payment currency remain authoritative for reconciliation. This release does not change actual merchant/account configuration or convert amounts.

Screenshots under docs/qa/regional-benefits-20270101/screens depict synthetic isolated QA values, not recommended offers or production settings.
