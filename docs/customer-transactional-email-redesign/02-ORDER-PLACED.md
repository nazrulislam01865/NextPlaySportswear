# 02 — Customer email: order placed / order received

**Reference screenshots:** `02-order-placed-narrow.png` and
`03-order-placed-wide.png`.

**Existing event key/view:** `order.customer-placed` →
`emails.customer.order-received`.

## Goal

Give the customer a complete, scannable order confirmation that matches both
supplied widths. It confirms that the order exists and shows the real payment
status; it must not imply that the order is paid when it is not.

## Exact content order

1. **Brand header** — active NextPlay wordmark, white background, thin orange
   top accent.
2. **Personalized heading** — “Thank you for your order, {customer first
   name}.” Use a safe first-name fallback if no name exists.
3. **Introductory sentence** — “Your order has been received. Please review
   your details and payment status.” Keep the message concise and in the same
   placement as the reference.
4. **Order summary/status card** — order number and order date on the left;
   order total and the truthful payment-status badge on the right. Preserve
   the two-column desktop arrangement and stack cleanly on narrow screens.
5. **Primary CTA** — exact label: **View order & payment**. Link to the
   authenticated customer's order detail route. Never use an untrusted URL.
6. **Your order** — heading, then a compact count line (`{line count} product
   line(s) · {piece count} pieces`). Render every order line, not only the
   first one.
7. **Product line card(s)** — product image at the left; product name, SKU or
   existing reference, and short saved description at the right. Beneath the
   identity row, show quantity, unit price, and merchandise amount in the
   three-column line visible in the reference.
8. **Configuration** — within the product card, add the configuration divider
   and a label/value list. The supplied reference shows these rows:
   - Size breakdown
   - Fabric
   - Sleeve / pocket
   - Hood / zipper
   - Imprint
   - Names & numbers
   - Artwork selection
   - Sample

   Map each row to the actual item's saved customization/product snapshot. A
   row may be absent if the order did not save that option. Do not invent a
   value, use today's catalog defaults for an old order, or display a field
   from a different product. For multiple lines, group each line's own
   configuration under its product.
9. **Artwork & attachments** — heading and the short explanatory line from the
   reference. List only files genuinely associated with this order. Each file
   entry can show a thumbnail (if one is safely available), file name, type,
   size, helpful description, and a customer-authorized “View sample file” or
   equivalent link. Never expose a private storage path. Do not add the
   optional Team-logo sample shown in the screenshot unless the customer
   actually uploaded/attached it.
10. **Order summary** — bordered itemized financial card with the available
    real rows in this visual order: merchandise subtotal, customization,
    discount, shipping, remote area surcharge, tax, then bold order total.
    Keep zero-value rows only if the app's established order presentation
    normally shows them; do not omit a non-zero charge. Use persisted values
    and the order currency.
11. **Delivery & payment** — label/value rows for delivery method, estimated
    delivery, estimate start condition, payment method, and payment status.
    Include the concise delivery-estimate note shown in the reference when
    applicable. Omit unavailable values instead of fabricating a promise.
12. **Your addresses** — two bordered columns titled “Shipping address” and
    “Billing address”. Show the real order-time address snapshots, not the
    customer's current editable address. If a billing address is not separately
    stored, follow the project's actual billing-address fallback behavior and
    label it truthfully.
13. **What happens next?** — pale grey bordered numbered panel with four steps
    in this order:
    1. Payment — complete payment if an outstanding balance remains.
    2. Artwork approval — review and approve the final proof.
    3. Production — begins after required approvals/checks.
    4. Dispatch — customer is notified when the order ships.

    Wording must remain truthful for the actual order/payment route. The
    reference is an order-placed message with a pending-payment badge; do not
    claim production is underway.
14. **Closing note** — “If anything is incorrect, please contact us before
    approving the artwork.” Keep the placement above the footer.
15. **Footer** — NextPlay Sportswear, customer support reply-to instruction,
    and the site link, using the shared footer in `01-DESIGN-SYSTEM.md`.

## Responsive parity

The narrow and wide screenshots show the same information hierarchy and
section order. At narrow widths, stack the order summary's left/right blocks,
product metrics, and address columns without hiding or reordering data. Product
image and text remain side-by-side where they fit; otherwise allow a controlled
stack. The order table/card must not create horizontal overflow.

## Dynamic and edge behavior

- More than one order line: render each line and keep the heading counts
  accurate. Do not collapse distinct product configurations into one row.
- No product image: do not output a broken image or a fabricated placeholder;
  use the existing approved fallback only if one already exists.
- No uploaded attachments: keep the section's structure only if product
  requirements call for an empty state; otherwise omit the section rather than
  show fake attachments.
- Guest/quote/direct-invoice order source: preserve current customer-recipient
  and authorization behavior and render the fields actually saved for that
  source. Do not assume every source has the same checkout snapshot.
- Published admin email customization: preserve the currently supported
  `order-confirmation` customization content in the intended text/CTA slots,
  but do not let customization remove or rearrange the approved structure,
  disclose internal data, or override secure customer destinations.

## Acceptance criteria

- The result visually matches both supplied order-placed screenshots, including
  all section positions, borders, column structure, density, CTA, and footer.
- All the listed information is present when its real source data exists.
- The email never states or implies payment has completed when payment is
  pending or only partially received.
- Customer links are authorized; no admin link or private storage path appears.
- One line, many lines, missing optional data, long product names, and narrow
  mobile widths render without overflow or broken HTML.
