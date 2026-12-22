# NextPlay checkout environment control

## Enable it

In the existing installation's `.env`, set `STOREFRONT_CHECKOUT_ENABLED=true`.
On the same installation run `php artisan config:clear`. If configuration is
normally cached, run `php artisan config:cache` to apply the new value to the
cache, then reload any long-running app processes that retain it.

The supplied archive did not contain an environment file. This ZIP does not
supply or replace any .env, application key, credentials, customer records, or
uploaded media from a running installation. No migration is required for this
change. Set the flag to `false` to pause new checkout. Omitted or invalid values
also pause it. Keep the existing payment and email verification settings.

The storefront cart, header cart, and referral cart consume the same setting as
the server checkout middleware. Existing order and payment return routes do
not inherit the new-checkout pause. The registered/verified customer structure
is unchanged; anonymous ordering is not a feature of this version.

## Checks and boundaries

- Actual isolated dotenv values: true opened the configuration, false and an
  invalid value kept it closed. Clearing a config cache after a change applied
  the fresh value. HTTP feature tests verified pause redirects, direct POST
  blocking, the existing confirmation route, and the sign-in boundary.
- A synthetic order used five items at the $12 tier instead of the $20 base:
  $60 merchandise less $6 coupon, plus $21 shipping, for $75.00 total
  (existing tax rule: $0). The real order and order lines persisted the same
  figures and the simulated Stripe gateway received 7,500 USD cents. Submitted
  price fields were ignored; a repeat submission did not create a second order,
  payment, or coupon redemption.
- No live provider, order, payment, mail, or deployment was used. The payment
  handoff used a fake gateway; production payment credentials, delivery and
  synchronization were not verified.
- Existing edge cases excluded from the switch change: the existing Stripe
  path only supports positive payable amounts; the separate shipping preview
  endpoint does not quote a secondary remote destination the same way as final
  checkout, and concurrent use of the last remaining coupon redemption was not
  verified. These are not covered by the successful single-destination,
  single-buyer scenario.

## Regression and build

- Scoped Laravel comparison covered checkout, pricing/promotions, cart,
  Stripe/payments, orders, shipping, coupons, and referrals. Original archive:
  166 of 180 passed. Updated project: 168 of 182 passed. The same 14 test
  identities failed or errored in both; there were no new failures.
- Separate standalone comparison: 11 of 13 passed in both versions. The two
  inherited source assertions cover the product quantity-step logic and
  the Items row of the cart presentation.
- The locked production Vite build passed. Built public assets are included.

## Browser smoke

Local Chromium checked guest sign-in redirection, the signed-in cart, Contact
& plan, delivery address, Review & pay, and final submission on seeded orders.
In this separate fixture, $59.98 before offers less $10.00 in product discounts
plus $14.25 shipping matched the UI total, saved order and pending payment:
$64.23 USD. External payment navigation was blocked; no payment was captured.
