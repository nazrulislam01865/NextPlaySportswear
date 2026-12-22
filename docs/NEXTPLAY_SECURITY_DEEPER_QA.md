# NextPlay security audit: account, administration, and payments

Evidence paths below are relative to the companion project ZIP.

This candidate starts from **NextPlay-Security-Hardening-QA.zip** (SHA-256
`464d054e364e46e2f730aca74edf8fbf7cc67095824722516621818ec4485d14`).
It is the follow-up to the separately supplied security project, not a merge
with the feature-only Account and Artwork ZIP. Earlier security findings and
the supplied Markdown cross-check are retained alongside this report.

## Scope

- Customer sign-in, remembered sessions, registration email confirmation,
  forgot-password/recovery, and profile change handling.
- Central permission classification of registered admin routes, including
  resource actions, management-only writes, and named self-service routes.
- Customer record and file ownership, authenticated order details and invoices,
  public Track Order privacy, and no-store policy for session-dependent content.
- Stripe hosted handoff, configuration, signed callbacks, saved amounts and
  state, retries/refunds, event normalization and handling of provider errors.
- Package and local security runner verification, dependencies, compiled assets,
  tests and a release comparison using the same locked dependencies and
  isolated synthetic data.

## Production controls that cannot be verified or turned on from a ZIP

An approved operator must verify admin MFA and recovery on the intended identity
system, production database grants, recovery/restore and monitoring, effective
HTTPS/cookie/CDN rules, and actual Stripe account, webhook endpoint, test-mode
checkout and refund before a live rollout. Do not add customer data, copy a
production environment file into the QA checkout, or use live payment keys for
local testing. No deployment, real card entry, live provider call or charge
was authorized or performed. The source review and automated exercises are
not an external penetration test, compliance certification or evidence that
every production route, permission record, or service integration is safe.

Run `bash deploy/run-security-qa.sh` in a clean source extract after Composer
dependency installation. On authorized production-like staging, the read-only
`php artisan nextplay:security:preflight --stripe-sandbox` expects Stripe test
credential types; omit the flag when assessing intended production settings.
It prints no credentials, contacts no services, and cannot prove that signing
secrets, account ownership, or webhook configuration match in Stripe.

## Implemented follow-up

- Registration no longer offers an account-existence result before matching
  email proof. OTP delivery and abuse protections stay in place; verified
  owners still get sign-in or reset guidance when an account already exists.
- Recovery and signed-in credential updates use serialized account changes.
  A password change or authorized recovery-email change invalidates old reset
  links, remembered logins and other sessions without signing out the
  initiating browser. Changing the recovery email additionally requires the
  current password. Ordinary profile edits do not.
- Admin policy now has a deny-by-default boundary for unclassified actions
  and for writes without a declared manage permission. The registry check
  covers **318 admin routes / 339 method entries** excluding automatic HEAD,
  including intentional sign-in/self-service and disabled-payment exceptions.
- Full customer order details, invoices, payment-status pages and confirmation
  require the appropriate active verified owner and actual state. Guest Track
  Order still gives delivery status with minimized data. Original and cart
  uploads use private responses and stored-content checks. Session-based HTML
  and wishlist requests are marked private/no-store without de-indexing public
  policy pages or changing static asset caching.
- The Stripe PHP SDK is still used for signed webhook verification. The
  application now enforces hosted HTTPS destination and test/live identity
  consistency for provider results, expected order/session/amount/currency,
  bounded callback headers, and sanitized provider diagnostics. No NextPlay
  page collects card numbers. If you already configured a Stripe Checkout
  custom domain, set its verified hostname with `STRIPE_CHECKOUT_HOST`;
  otherwise leave the default. The checkout form policy permits only the
  validated host for payment forms. Credential format checks do not prove that
  the configured keys and signing endpoint belong to the same merchant.

The [customer privacy route inventory](CUSTOMER_PRIVACY_ROUTE_INVENTORY.md)
records 59 account routes and 20 checkout routes and their policy boundaries.

## Verified local results

| Check | Evidence |
|---|---|
| Independent Chromium | 8 of 8 groups passed. Registration/recovery entry at 390px and 1440px, same generic recovery response for synthetic known/unknown addresses, owner Order Details and artwork, denial for another fixture customer, preserved initiating browser and expired earlier session after a password change, and email-change password confirmation plus the verification gate. No uncaught JS errors. |
| Admin permissions | 54 targeted tests, 4,135 assertions passed, including the full registered admin permission contract, six dynamic module choices, and representative enforced behavior. This is not a browser test of every admin screen. |
| Customer privacy | 26 final focused tests, 664 assertions passed. The coverage inventory and synthetic checks include guest tracking, private orders/invoices, actual paid confirmations, and private cart media. |
| Stripe and checkout | 64 focused tests, 337 assertions passed using the official SDK with synthetic/mocked HTTP where applicable. Included hosted handoff, test/live mode, amount and currency matching, signed-event handling, retries, duplicate events, refunds and installments. No live transaction or provider call. |
| Production build and configuration | Vite production build passed. Offline preflight checks and negative configurations passed; dependency advisory scans reported no known advisories for the retained lockfiles at the time of the check. |

[Browser evidence and screenshots](qa/security-follow-up/) use synthetic data
only; no real emails were sent. The build does not change live hosting,
merchant credentials or administrator enrollment.

- **Final full regression:** 1,221/1,267 candidate tests passed, against 1,170/1,227 on the prior security ZIP. **No new failing test identities.** Eleven earlier failures now pass; 46 inherited failures/errors remain. That count includes fixture and expected-behavior corrections, not eleven security incidents. [Exact regression test list](qa/security-follow-up/regression-summary.txt).
- **Local security runner:** all 238 tests passed (6,246 assertions); four Nginx sample source checks passed. Payment and local setup used synthetic fixtures only.
- [Source-change inventory](qa/security-follow-up/source-change-inventory.txt) and [customer privacy route inventory](CUSTOMER_PRIVACY_ROUTE_INVENTORY.md) are included in the project ZIP.
- **Final-build checkout smoke:** passed through desktop and mobile Order Details. The review, saved order, and fake payment agreed on $75.00 USD ($60.00 merchandise minus $6.00 coupon plus $21.00 shipping, $0 fixture tax). Only a localhost test adapter was used.
