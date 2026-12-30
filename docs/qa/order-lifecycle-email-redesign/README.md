# Order lifecycle email QA

Design 01 covers the existing order-team notice and both automatic and manual order forwarding. Design 02 covers the order-team notice and automatic forwarding after verified full settlement. Designs 03 and 04 are outside this delivery.

| Reference | Order team | Automatic forwarding |
|---|---|---|
| [01 New order](../../order-lifecycle-email-redesign/reference-images/01-team-order-placed.webp) | [Desktop render](placed-team-1024.png) | [Desktop render](placed-forward-1024.png) |
| [02 Payment received](../../order-lifecycle-email-redesign/reference-images/02-team-payment-received.png) | [Desktop render](paid-team-1024.png) | [Desktop render](paid-forward-1024.png) |

The desktop captures use a 1024 CSS pixel viewport and a 640 CSS pixel card. Chromium rendered real Blade mailables with synthetic persisted data and fixture thumbnails. The supplied images were compared at approximately the same card width. Five delivery variants were checked at 320, 390, 440, 640, and 1024 CSS pixels, plus one image-blocked capture. All 26 captures fit their viewports. The local comparison gallery, mobile screenshots, HTML, text, and measurements are in `/tmp/nextplay-staff-qa/`.

The previews differ from the reference where the real message has different file or order data. The forwarding variants show their actual attachment names and forwarding note. The team variant uses the protected order export and shows a separate invoice link only where an admin invoice exists. The payment summary labels the actual settlement time. Prototype email-client chrome is outside the message body. Gmail, Apple Mail, and Outlook were unavailable, so native-client visual acceptance remains open.

## Acceptance checklist

- [x] All four source images match `SHA256SUMS`. Chromium opened the offline gallery and decoded all four images.
- [x] Design 01 section order, review panel, customer and address data, products and configurations, files and documents, shipping, payment and totals, team actions, and footer were checked.
- [x] Design 02 section order, payment badge and provider, preparation panel, customer data, product and file details, review checks, four team actions, and footer were checked.
- [x] Five in-scope team and forwarding paths render HTML and plain text. Manual forwarding retains its confirmation subject and can be intentionally sent again.
- [x] Customer order, payment, proof-ready, shipment-preparing, and shipment-update fixture HTML matched the baseline byte-for-byte. Existing quote and contact forwarding tests passed.
- [x] The fixtures cover GBP/USD, multiple product lines, missing optional fields, escaped names and notes, and shipping with a remote surcharge counted once. The existing installment, refund, and private-file access regressions were included.
- [x] Standard checkout and direct-invoice settlement hooks dispatch after commit. Tests cover rollback, partial payments, a finance hold, replay, overlapping addresses, and a failure followed by a per-recipient retry. The customer receipt uses its own delivery marker.
- [x] Order forwarding uses separate envelopes, protected admin file URLs, existing reply-to behavior, and settings validation. Tests cover manual resend, address overlap, attachment limits, fallback notices, route authorization, and cross-order file denial.
- [x] PHP lint and diff whitespace checks passed. The focused mail suite passed 33 of 33. The broader suite passed 139 of 140, with the historical direct-invoice artwork availability failure also reproduced on unchanged `HEAD`. Synthetic renders passed 3 of 3.
- [ ] Native-client acceptance in Gmail, Apple Mail, and Outlook.
- [ ] Designs 03 and 04, including future staff copy and CTA approval. These were outside the requested implementation.
- [ ] Deployment. Apply the additive delivery-ledger migration through the normal approved, backed-up deployment process before enabling the updated workers. No persistent database migration was run during QA.

## Verification

PHP 8.4.24 ran with an isolated Laravel application root, synthetic settings, cache bypass, in-memory SQLite, and fake mail for SMTP/E2a assertions. No messages or payments were sent to a live service. The frontend build was skipped because the delivery uses inline Blade email styles.

The focused run used `artisan test tests/Feature/Mail`. The broader PHPUnit run included `AutomaticConfirmationForwardingTest`, `ConfirmationForwardingSettingsTest`, `ForwardedEmailLayoutTest`, `OrderManagementTest`, `OrderRecalculationAndNotificationTest`, `OrderArtworkPreviewTest`, `StripePaymentArchitectureTest`, `DirectInvoiceStripePaymentTest`, `StripeRefundAndInstallmentPhase45Test`, `PaymentOperationalAssurancePhase6Test`, `CentralizedEmailServiceTest`, `E2aMailTransportTest`, `CustomerMailDeliverySmokeTest`, `CheckoutOrderMoneyFlowTest`, and `ArtworkApprovalWorkflowTest`. The reproduced baseline failure is `DirectInvoiceStripePaymentTest::test_fully_paid_historical_pending_direct_order_reuses_unambiguous_saved_artwork_without_reupload`.

Automatic notices use a unique event-and-recipient delivery claim. A failed send rolls back that destination's claim. E2a also receives the stable transport idempotency key. SMTP has a narrow duplicate-delivery window if it accepts a message immediately before the worker loses its delivery commit. A configured queue can retry payment forwarding. The existing synchronous and after-response order-forwarding modes log failures and require an upstream retry or a deliberate manual forward.
