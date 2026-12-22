# Local security QA checklist

Use a fresh extracted source package, synthetic users/orders, and no live
payment, mail, integration or database credentials. Do not run reset, wipe
or destructive migrations. Start with the automated runner from the security
report. For manual checks, use only a fresh disposable local or authorized
staging fixture and existing application screens.

| Check | Expected result |
|---|---|
| Sign in as each synthetic role | Customer and admin sessions remain separate. Staff see only their authorized pages. Signed-out account pages ask for sign-in. |
| Own-order and artwork | The fixture owner sees their order, eligible raster artwork and original download. A different fixture user must not see that owner's material. |
| Order and coupon | In the supplied browser example, 5 × $12.00 less a $6.00 coupon and plus $21.00 shipping displays and saves $75.00 USD. A repeat checkout submission must not create a second order or payment. |
| Simulated payment | Verify one hosted handoff in a payment-provider sandbox and wait for the corresponding signed test event. The order should become paid only when verification completes. Keep live credentials out. |
| Private response headers | Use browser Network tools on the user's own authorized test pages. Look for no-store, no-referrer and noindex. The header is not a browser-history or screen-capture control. |
| Account recovery | Confirm the normal synthetic account can recover and old sessions are invalidated where the policy requires. Public status text should not disclose account existence. |
| Newsletter | Verify first-time signup records consent. A later public repeat of an opted-out fixture address should not undo that opt-out. |
| Admin shipping roles | A shipping viewer can read holiday calendars; a shipping manager can save allowed changes. An orders master-data manager is required for direct country-code quick registration. |
| Public and private storage | Existing public raster storefront images load. Private artwork/proof/quote originals are served only by the appropriate application flows. Validate document root and the effective Nginx/Apache rules on approved staging, not the live site. |
| Release checks | Confirm the source ZIP checker passes; run Composer/npm audits and a production asset build; run the production preflight in the approved environment. Retain the results with the release ID. |

The screenshots here use synthetic customer and order data and a fake gateway.
They are not proof of a live payment, live account review or production approval.
