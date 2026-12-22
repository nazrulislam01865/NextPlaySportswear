# NextPlay customer privacy route review

Scope: application-source checks and isolated Laravel tests with synthetic customers, orders and files. No production, CDN, browser-session, account, or payment-provider credentials were accessed. This is not a penetration test or a guarantee of breach prevention.

## Authenticated route inventory

The 59 `account.*` and 20 `checkout.*` named routes carry `not.admin`, `auth:web`, `customer`, `verified`, and the web session-version middleware. The application-level middleware gates identify the caller; the controllers, requests, and policies handle ownership.

| Account resource (59 routes total) | Routes | Server ownership and output rules |
| --- | ---: | --- |
| Dashboard, profile and password | 4 | Profile operations use the authenticated request user; no subject user ID from a form. Stale/suspended browser sessions are rejected. |
| Addresses | 4 | Address book/create use the caller’s relationship. Default/delete authorize the bound address against the caller. |
| Saved payment methods | 3 | Listing/default/delete use the caller’s relationship and owner check. Display uses masked card details, not raw card or provider references. |
| Rewards and referrals | 2 | Ledger/referrals belong to the caller; friend email is masked. Public referral link claims remain separate from the referrer’s account and ledger. |
| Quotes | 7 | Record resolved by both caller’s user ID and quote reference; file must belong to quote and its allowed publication/version. Shared file responses verify the stored type before inline preview. |
| Artwork approvals | 9 | Parent order policy protects proof owners; proof actions also enforce workflow state. Artworks/references remain private; unsafe or unrecognized originals are attachment-only. |
| Orders, order configuration files, shipments, invoices | 18 | Order listing scopes by caller, and details/actions use order policy or authorizing form requests. Child items and shipments must match the order. Original artwork is private, with bounded raster preview. |
| Returns/exchanges, attachments, refunds and credit notes | 10 | New return/exchange requests enforce order policy. Records and associated files use their existing caller/parent policies. |
| Private order download listing and retrieval | 2 | Listing scopes by order owner. Download checks policy, activity and expiry/usage under row lock. |

Existing account download routes `account.orders.invoice.download`, `account.return-attachments.download`, `account.credit-notes.download`, and `account.downloads.download` require a valid signature as well as owner authorization.

## Related storefront routes with different access contracts

- **Public tracking:** order number or shipment reference plus checkout email is validated server-side and rate-limited. It grants a tracking session only. The result shows status, safe product/quantity and shipping summary, not details, billing or delivery addresses, customization, proof information, or invoice. A verified owner gets the account order and artwork links.
- **Legacy order and invoice pages:** full details/invoices resolve against the active, email-verified customer and their current database order. A tracking session or checkout snapshot is not an authorization credential; a checkout snapshot can identify a candidate order, but owner/status are reloaded.
- **Payment returns:** unidentified/unverified requests see generic verification; a recognized provider session is constrained to the caller’s order before any reconciliation. A success/confirmation screen requires a real paid order belonging to an active, verified owner. A redirect alone never marks an order paid. The signed owner invoice link on the confirmation page is short-lived.
- **Wishlist:** display may be public, but guest results are limited to catalogue items supplied by the browser; signed-in saved status, account preview and mutations use the authenticated customer. This preserves existing wishlist availability before email verification.
- **Guest quote portal:** legitimate guest quote sessions/capabilities remain supported. A quote linked to a customer account requires that account; a file must match the quote and allowed publication/version. The account’s authorization is not replaced by knowing a quote reference.
- **Cart art and personalization:** guest cart/session or authenticated cart determines the accessible record; item and file keys do not select other users’ carts. Draft cart files remain separate from the account order files.
- **Checkout (20 named routes):** verifies the customer and session before using addresses, cart and payment choices. Checkout enablement and Stripe’s signed webhook remain separate from this review.

## Verification map

- `tests/Feature/Storefront/CustomerPrivacyBoundaryTest.php`: route guard inventory, signed file routes, disjoint profile/address/payment/referral/wishlist data, private address/payment mutation checks.
- `tests/Feature/Storefront/TrackOrderLookupTest.php`: guest tracking without full details/invoice, real owner targeting, unrelated account isolation, legacy order/payment presentation, unverified owner denial.
- `tests/Feature/OrderManagementTest.php`: order, signed invoice and private download/limits; return eligibility; own-order configuration files.
- `tests/Feature/OrderArtworkPreviewTest.php` and `tests/Feature/Storefront/ArtworkApprovalWorkflowTest.php`: protected uploads/proofs and approval workflow, route pairing, and attachment safety.
- `tests/Feature/Storefront/GuestBulkQuoteJourneyTest.php`: guest versus claimed quote/session isolation and safe private quote inline/download handling.
- `tests/Feature/StripePaymentArchitectureTest.php` and `tests/Feature/Storefront/CheckoutOrderMoneyFlowTest.php`: fake-gateway payment return and checkout correctness. No live Stripe request or charge.

Deployment follow-up: verify the hosting root points only to `public/`, the reverse proxy/CDN does not cache private account and session responses, private backups are protected, and real production restrictions match the application configuration.
