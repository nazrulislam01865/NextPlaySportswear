# 05 — Existing code, data, and event mapping

This map is based on inspection of the uploaded archive. Codex must re-open
and verify each path against the active working tree before changing it.

## 1. Current email rendering pipeline

| Responsibility | Existing path | Verified role |
|---|---|---|
| Message data | `app/Data/EmailMessage.php` | Typed payload with key, recipients, subject, heading, intro, details, action, attachments, sections, secondary actions, metadata, delivery ID. |
| Mailable | `app/Mail/TransactionalEmail.php` | Maps message keys to Blade views and passes `emailMessage` to the view. |
| Central dispatcher | `app/Services/Email/TransactionalEmailManager.php` | Builds customer messages and queues them through the email service. |
| Shared layout | `resources/views/components/emails/notification-layout.blade.php` | Branded wrapper and reusable common rendering. |
| Shared header/footer/actions | `resources/views/components/emails/` | Existing logo, action button, support footer, detail tables, attachment and artwork preview components. |
| Delivery | `app/Services/Email/CentralEmailService.php`, `app/Jobs/SendTransactionalEmail.php` | Existing safe queue/dispatch/send behavior. Preserve it. |
| Email design tokens | `config/transactional_email.php` | Existing email palette, font, sender and delivery settings. |

Do not bypass this pipeline with direct `Mail::send()` calls from controllers or
payment services.

## 2. Order placed event

- `app/Services/Checkout/CheckoutService.php` calls
  `TransactionalEmailManager::orderPlaced()` after a newly created checkout
  order is committed/persisted.
- `app/Services/DirectInvoices/DirectInvoicePaymentService.php` also calls
  `orderPlaced()` when a direct-invoice flow creates the linked order.
- `TransactionalEmailManager::orderPlaced()` loads order items, creates the
  `order.customer-placed` message, supports the published
  `order-confirmation` custom template, and queues an internal order message.
- `TransactionalEmail::content()` maps `order.customer-placed` to
  `emails.customer.order-received`.

Keep customer confirmation and internal order notification separate. Do not
send internal attachments or internal admin links to the customer message.

## 3. Payment-received event gap

- In the inspected ordinary payment flow, `PaymentOrchestrator` verifies
  provider success, updates `OrderPayment`/`Order` financial state, writes order
  history, then calls its `notifyAfterCommit()` method.
- That helper currently calls `TransactionalEmailManager::orderUpdated()`.
- `orderUpdated()` sends the generic `order.customer-status-updated` message
  when status/payment/fulfillment changes.
- The inspected direct-invoice payment flow also updates order payment state,
  then calls either `orderPlaced()` for a newly created order or `orderUpdated()`
  for an existing order after commit.
- No separate customer payment-received key/view was found in the archive.

The implementation must trace all verified payment-success code paths (normal
Stripe, direct invoice, reconciliation, installment/aggregate settlement, and
any other enabled gateway) and determine the right once-only moment to send the
new receipt. Use the existing authoritative financial-state / installment
services. A successful payment attempt is not necessarily a fully paid order.
Do not trigger from `PaymentReturnController` or a browser redirect.

Suggested new key/view naming can be chosen consistently by the implementer,
for example `payment.customer-received` →
`emails.customer.payment-received`. This is a proposal, not an existing symbol.
Update the mail-key map, manager, event dispatch path, tests, and any
admin-managed customization aliases only where needed. Do not rename or repurpose
`order.customer-status-updated` for unrelated states.

## 4. Artwork-ready event

- `app/Http/Controllers/Admin/ArtworkProofController.php` publishes a proof and
  calls `TransactionalEmailManager::artworkProofPublished()`.
- The API artwork review/publish flow may also call the same manager method.
- `artworkProofPublished()` loads the proof's `order` and `orderItem`, derives
  the proof filename/version and customer-facing details, and builds secure
  customer routes.
- `TransactionalEmail::content()` maps `artwork.customer-proof-ready` to
  `emails.customer.artwork-proof-ready`.
- Existing tests confirm that the artwork notification is used across
  storefront, bulk and direct-invoice order sources and that private proof
  paths are not rendered as public links.

Keep this event and access flow. Refactor its content presentation, not its
proof lifecycle or customer approval policy.

## 5. Data mapping requirements

Codex must inspect the live `Order`, `OrderItem`, `OrderPayment`, `ArtworkProof`
models and related snapshot/helper methods before deciding field mappings.
Candidate information shown by the supplied designs includes:

- Order: `order_number`, `customer_name`, `customer_email`, persisted order
  date, `grand_total`, `currency`, `payment_status`, `status`, shipping method,
  delivery estimate, shipping/billing address snapshots, saved totals.
- Order item: product identity, SKU, description, quantity, unit price,
  merchandise/line total, product thumbnail, customization snapshot, saved
  size breakdown, artwork/personalization references.
- Payment: verified paid amount, currency, paid timestamp, payment method
  display label, customer-safe payment reference and associated order receipt(s).
- Artwork proof: order, associated order item, version, original filename,
  mime/type, file size, upload time, preview rendition if available.

These are categories to inspect, not a claim that every exact property exists.
Do not put field access or financial calculations in Blade. Build or extend a
small view model/data mapper where needed and keep formatting/conditional logic
out of the template.

## 6. Existing security and behavior to preserve

- Use `route('account.orders.show', $order)` for the authenticated customer
  order details CTA where applicable.
- Use `route('account.artwork.show', $proof)` and the existing authorized
  `account.artwork.file` route for proof access after verifying current route
  policy. Never use admin routes in customer messages.
- Preserve `TransactionalEmailManager` recipient resolution and published
  email-template customization where supported.
- Preserve after-commit delivery semantics, retry behavior, delivery logging,
  attachment safety, and all existing unrelated email mappings.
- Preserve customer order/payment permissions, provider signature verification,
  financial amount/currency reconciliation, installment checks, and direct
  invoice settlement controls.

## 7. Required audit before implementation

Before writing code, produce a short in-task audit of:

1. Every customer order-created notification call site.
2. Every payment state transition that can set an order to fully paid.
3. Every order path for ordinary checkout, direct invoice, guest/bulk quote, and
   installment flows that can affect the three emails.
4. How repeated webhook events/reconciliation are currently deduplicated.
5. How email customization affects the order-confirmation content.
6. How product, attachment, logo and proof thumbnails are generated and
   authorized for customer viewing.

If any design field cannot be sourced from persisted data, record it as an
explicit missing-data limitation and do not fabricate it.
