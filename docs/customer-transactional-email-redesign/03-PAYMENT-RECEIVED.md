# 03 — Customer email: payment received

**Reference screenshot:** `01-payment-received.png`.

**Existing baseline:** The inspected project does not currently have a distinct
customer payment-received view/event. The normal order-payment success path
currently calls `TransactionalEmailManager::orderUpdated()`, which uses the
generic `order.customer-status-updated` email. Implement a distinct customer
payment receipt event only after verifying every payment source.

## Goal and trigger contract

This message is a receipt for a payment that the application has securely
verified and applied to the order. The screenshot specifically shows a fully
settled order. The status badge **Paid in full** is allowed only when the
existing authoritative financial-state logic confirms that the outstanding
balance is zero and all applicable installment/finance checks are satisfied.

Do not send this “Paid in full” version for a deposit, partial payment, pending
provider session, payment review, failed attempt, unverified return URL, or
additional/duplicate capture. Keep existing partial-payment and review behavior
accurate. A browser redirect alone is never proof of payment.

## Exact content order

1. **Brand header** — shared NextPlay header and orange top accent.
2. **Personalized heading** — “Payment received. Thank you, {customer first
   name}.”
3. **Introductory sentence** — confirmation that the payment has been received
   in full and the team will prepare artwork for approval.
4. **Payment/order summary card** — order number and order date on the left;
   amount received on the right; green **Paid in full** badge. Preserve the
   screenshot's two-column alignment.
5. **Primary CTA** — exact label: **View order & payment details**. Use the
   existing customer order detail route, not a direct provider URL.
6. **Payment confirmation** — heading, then a bordered two-column detail card
   with these rows in this exact order:
   - Order total
   - Payment received
   - Outstanding balance
   - Payment date
   - Payment method
   - Payment reference

   Values must come from the order's persisted totals, the verified payment
   receipt(s), their actual paid timestamp, configured payment method label,
   and safe customer-visible reference. For a multi-payment order, use the
   actual aggregate amount received and a truthful reference presentation; do
   not expose raw provider payloads or internal IDs.
7. **Your order** — heading, then product summary card matching the screenshot:
   product image, product name, SKU/reference, quantity, and concise saved
   size/process summary. When several products exist, render each one rather
   than silently dropping lines.
8. **What happens next?** — pale grey bordered numbered list with four steps:
   1. Artwork preparation — prepare artwork from the order and uploaded files.
   2. Artwork approval — email the customer when proof is ready; sign in to
      review, approve, or request changes.
   3. Production — begins after final artwork approval and required checks.
   4. Dispatch — notify the customer when the order ships.
9. **Payment reassurance note** — “You do not need to make any further payment
   for this order unless an additional charge is agreed with you.” Show only
   when the order is genuinely fully settled.
10. **Footer** — shared NextPlay footer with the support reply-to/site link.

## Payment status and partial payments

The reference screenshot is a full-payment receipt. Do not use it as a generic
payment-success design for partial receipts. If the product requires customer
notification of a partial receipt, define a separate truthful partial-payment
state/copy and acceptance test rather than reusing “Paid in full”, “received in
full”, a zero outstanding balance, or the no-further-payment reassurance.

Do not make a partial-payment email a blocker for this full-settlement design.
Preserve current behavior for partial payments while implementing the fully
paid receipt. If a payment review/duplicate/finance hold exists, do not assert
full settlement merely because an individual provider payment is marked paid.

## Event and idempotency requirements

- Trigger only after the authoritative payment service has verified provider
  amount/currency/reference and persisted the paid state.
- Dispatch after the transaction commits; never send before commit.
- Cover normal Stripe payment success and direct-invoice payment settlement
  paths that are in scope. Inspect all code paths; do not assume the standard
  `PaymentOrchestrator` is the only payment writer.
- Send once for the business event. Webhook retry, reconciliation, a race
  between provider callback paths, or repeated job execution must not create
  duplicate customer receipts.
- Use a stable payment/order event identity or existing transaction-level
  idempotency contract. `EmailMessage::$deliveryId` is a message delivery UUID,
  not proof that the business receipt has not already been sent.
- Avoid sending both the generic order-status email and this new receipt for
  the same paid transition unless an explicitly established product behavior
  requires both. Preserve generic status notifications for unrelated changes
  and keep partial/payment-review messages truthful.
- Do not update financial state, bypass provider verification, or initiate
  refunds as part of the email feature.

## Acceptance criteria

- Full payment receipt matches the reference screenshot section-by-section.
- “Paid in full” appears only when the authoritative financial state is fully
  settled and the outstanding balance is zero.
- Amount, currency, payment date, payment method, and reference are grounded in
  verified persisted records.
- Pending, failed, partial, unverified, duplicate, or review-held payment
  scenarios cannot emit a misleading full-payment receipt.
- Retried webhook/reconciliation/after-commit execution does not send duplicate
  receipts.
- Normal payment and direct-invoice payment pathways retain their existing
  financial state and notification behavior except for the intended distinct
  customer receipt.
