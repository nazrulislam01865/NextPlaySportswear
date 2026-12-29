# NextPlay: GBP and USD payments through the existing Stripe gateway

## The payment contract

NextPlay charges the actual, server-validated currency and amount of the cart, saved order or invoice. GBP and USD are independently authored price books; the application never computes an exchange rate or converts one into the other. Stripe Checkout receives that saved denomination and its minor-unit amount. Adaptive Pricing is disabled for the hosted session so Stripe does not silently offer the customer a different charge currency. All payments still use the existing central Stripe connection, TLS verification, signed webhook handling and idempotency controls.

The **charge currency** is different from the **payout/settlement currency**: charging USD to a customer does not guarantee the business receives USD in its bank account. Stripe may convert a charge into the merchant's settlement currency; supported payout accounts, conversion fees and bank/card issuer fees are determined independently. If the business requires GBP and USD bank payouts without Stripe conversion, verify the merchant account's eligible multi-currency settlement and bank-account setup in Stripe before enabling production payments. This release changes no Stripe account or payout setting.

## Stage 1 – Check the existing installation

1. Make a verified, restorable backup of the application and database. Work on a staging copy first. Keep the existing `.env` private; do not replace it with a file from the release.
2. Use **Master Data → Currencies** to confirm GBP and USD are enabled and correctly authored. Publish at least one ready price book for each currency. Do not enable another currency solely because it appears in Master Data.
3. Open **Admin → Payment Methods**. Confirm the active Stripe card method, the displayed local gateway setup and charge currency policy. The method screen remains read-only, even for super administrators. The standard seeded Stripe card method has no minimum or maximum amount override. If your installed Stripe method has an old, undenominated amount limit, that limit belongs to USD only. GBP is intentionally blocked for that method. Ask the deployment administrator to review an approved, unambiguous limit-free Stripe method or an explicitly denominated method policy; never convert, relabel or remove limit rules merely to make a payment appear. Existing offline methods are not enabled in other currencies by this change.

## Stage 2 – Configure staging, using existing Stripe test-mode keys

Set these values in the staging environment's existing `.env` or secret manager. Keep existing authorized keys in their proper environment; the placeholder labels below are not working credentials. **Do not paste real keys into chat, source code, ZIPs or command histories.**

```dotenv
STRIPE_ENABLED=true
STRIPE_PRESENTMENT_CURRENCIES=GBP,USD
STOREFRONT_CHECKOUT_ENABLED=true
DIRECT_INVOICES_ENABLED=true

# Existing staging configuration: replace placeholders using the authorized
# Stripe test/sandbox dashboard; never use live keys on staging.
STRIPE_SECRET_KEY=<existing_test_secret_key>
STRIPE_PUBLISHABLE_KEY=<existing_test_publishable_key>
STRIPE_WEBHOOK_SECRET=<matching_test_webhook_signing_secret>
STRIPE_CHECKOUT_HOST=checkout.stripe.com
```

`STRIPE_PRESENTMENT_CURRENCIES` is the authoritative comma-separated allowlist when set. If blank, the earlier `STRIPE_STOREFRONT_CURRENCIES` setting remains the compatibility fallback; if that is also blank the legacy `STRIPE_CURRENCY` single-code setting remains the fallback. Do not rely on these old fields to authorize both GBP and USD. `DIRECT_INVOICES_ENABLED=false` independently pauses new invoice payment links; setting it true does not bypass the central checkout switch. Do not enable invoice payment on staging unless testing that flow.

For the staging host, deploy the supplied application normally, run its migrations, and refresh Laravel configuration and long-running payment workers using the existing deployment procedure:

```bash
php artisan optimize:clear
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

Inspect only non-secret local status, using the app's existing command-line runner:

```bash
php artisan tinker --execute='dump(["presentment" => \App\Payments\StripePresentmentCurrencies::allowed(), "mode" => \App\Payments\StripeIdentity::apiMode(), "gateway_local_ready" => app(\App\Payments\PaymentGatewayManager::class)->isAvailable("stripe"), "checkout" => config("storefront.checkout_enabled"), "invoices" => config("direct-invoices.enabled")]);'
```

Expected staging state: `presentment` contains GBP and USD, `mode` is `test`, and local readiness passes. A successful local check does not prove the real Stripe account will accept the intended currencies. Confirm your Stripe test webhook endpoint is `https://<staging-domain>/webhooks/stripe`, uses its own matching signing secret, and the existing payments queue and webhook recovery/health jobs are running. Do not point test events at the live domain.

## Stage 3 – Required staging acceptance

| Scenario | Expected outcome |
| --- | --- |
| UK catalogue and checkout | Correct GBP price book, confirmed server totals; hosted Stripe session and receipt show GBP, no converted estimate. |
| US catalogue and checkout | Independent USD amounts; hosted session and receipt show USD. |
| Same product in both carts | Switching preserves separate carts; each checkout remains in its own saved currency. |
| Invoice deposit and final payment in GBP, then USD | Valid central Stripe session matches the invoice ledger amount and currency. Verified required payment creates one order; later balance updates it. |
| Duplicate webhook, reload, retry | One payment identity and one order conversion. No duplicate financial entry; pending or unauthenticated browser return is not treated as paid. |
| Bad signature, amount or currency, wrong mode, unsupported currency | Rejected or held for reconciliation. No paid/fulfilled state is fabricated. |
| Decline/cancel/expired session | No false success; correct retry handling. |
| Test-dashboard refund | Verified webhook/reconciliation records the original charge currency and exact refund amount. The admin page remains read-only; do not make refunds through a new route. |

Use Stripe's documented test cards only in its test environment. Save screenshots showing the actual currency and amounts without secret keys, customer personal data or payment identifiers. Verify historical GBP and USD records remain unchanged. Only after the staged checks pass and the merchant authorizes the change should the equivalent production allowlist be installed using the existing authorized live Stripe connection and the established release process. No new Stripe provider or payment gateway is required.

## References

- [Stripe currency support and settlement distinctions](https://docs.stripe.com/currencies)
- [Stripe testing and test cards](https://docs.stripe.com/testing)
- [Stripe webhook signature verification](https://docs.stripe.com/webhooks/signature)
- [Stripe Checkout Adaptive Pricing](https://docs.stripe.com/payments/checkout/adaptive-pricing)
