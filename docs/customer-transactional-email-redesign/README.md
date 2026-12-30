# NextPlay — Customer transactional email redesign

This implementation package is prepared for **Codex**. The repository-root `AGENTS.md` is its persistent instruction source.

This package contains the implementation brief and reference material for the
three customer email bodies shown in the supplied designs. It is an instruction
and acceptance package; it does not contain application code changes.

## Scope

1. **Order placed** — the customer order confirmation (two supplied viewport
   references: narrow/mobile and wider/desktop).
2. **Payment received** — the customer receipt confirmation for a verified,
   fully settled order.
3. **Artwork ready for approval** — the customer artwork-proof approval email.

These are customer emails only. Do not redesign admin notifications or other
customer email types.

## Start here

1. Read [`01-DESIGN-SYSTEM.md`](01-DESIGN-SYSTEM.md).
2. Read the three implementation contracts:
   [`02-ORDER-PLACED.md`](02-ORDER-PLACED.md),
   [`03-PAYMENT-RECEIVED.md`](03-PAYMENT-RECEIVED.md),
   [`04-ARTWORK-APPROVAL.md`](04-ARTWORK-APPROVAL.md).
3. Read [`05-DATA-AND-EVENT-MAPPING.md`](05-DATA-AND-EVENT-MAPPING.md) before
   touching services, payment callbacks, or email event dispatch.
4. Follow [`06-IMPLEMENTATION-AND-QA.md`](06-IMPLEMENTATION-AND-QA.md).
5. Use Codex from the NextPlay repository root and give it the complete task in
   [`07-CODEX-EXECUTION-PROMPT.md`](07-CODEX-EXECUTION-PROMPT.md).

## Visual references

Open the [local screenshot reference gallery](prototype-reference.html). Codex should use the PNGs as visual acceptance references and must not modify them.
All reference images are copied without modification into
[`reference-images/`](reference-images/).

| Reference | Image | View |
|---|---|---|
| Payment received | `01-payment-received.png` | Wide preview |
| Order placed | `02-order-placed-narrow.png` | Narrow/mobile preview |
| Order placed | `03-order-placed-wide.png` | Wider/desktop preview |
| Artwork approval | `04-artwork-ready-approval.png` | Wide preview |

**Original interactive prototype URL:** It was not present in the uploaded
project archive or in the supplied reference material. Do not invent a URL.
When the original URL is available, add it to
[`ORIGINAL-PROTOTYPE-URL.md`](ORIGINAL-PROTOTYPE-URL.md). The local gallery is
only a convenient linked view of the exact screenshots; it is not a replacement
for an interactive prototype.

## Verified repository baseline

The uploaded archive was inspected. It is a Laravel 13 / PHP 8.3 application
with a centralized transactional email pipeline. The currently relevant code
includes:

- `app/Services/Email/TransactionalEmailManager.php`
- `app/Mail/TransactionalEmail.php`
- `app/Data/EmailMessage.php`
- `resources/views/emails/customer/order-received.blade.php`
- `resources/views/emails/customer/artwork-proof-ready.blade.php`
- `resources/views/components/emails/notification-layout.blade.php`
- `app/Services/Payments/PaymentOrchestrator.php`
- `app/Services/DirectInvoices/DirectInvoicePaymentService.php`
- `app/Services/Checkout/CheckoutService.php`
- `tests/Feature/Mail/`

Existing order placement uses `order.customer-placed` and is rendered by
`emails.customer.order-received`. Artwork-ready uses
`artwork.customer-proof-ready` and is rendered by
`emails.customer.artwork-proof-ready`. Verified successful payments currently
flow through the generic `orderUpdated()` customer status notification; there
is no distinct payment-received customer template in the inspected archive.

The existing order confirmation can be built from a published
`order-confirmation` customization template. Keep that behavior compatible,
but the approved visual structure in these specifications must remain stable.

## Absolute implementation rule

The supplied screenshots are the unchangeable visual reference. Match the
structure, order, hierarchy, card arrangement, spacing, borders, brand colors,
CTA treatment, and responsive behavior. Do not simplify sections or substitute
a new design. Use real order/payment/artwork data rather than the sample data
shown in the screenshots. If a data value is genuinely unavailable, omit only
that data row or use the existing truthful fallback; never fabricate it.
