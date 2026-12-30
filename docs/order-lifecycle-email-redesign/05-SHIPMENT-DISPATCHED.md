# 05 — Order team / forwarding: shipment dispatched
[Exact image](reference-images/04-shipment-dispatched.png)
Screenshot subject: Your order has shipped: {order_number} | NextPlay Sportswear.
Trigger first confirmed dispatch per shipment (not order-wide status, label created, preparing, later tracking edits or generic updates); existing statuses in_transit / out_for_delivery and shipped_at. Do not treat a delivered-only historical import as a new dispatch. Keep delivery updates and other shipment emails independent.

## Exact body sequence
1. Logo header.
2. **Your order is on its way, {first_name}.** “Your NextPlay order has been dispatched. Track your shipment to follow its progress and see the expected delivery date.” For split shipment, same layout but truthfully indicate part of order.
3. Soft two-column summary: Order number, reference, Dispatched {shipped_at}; Shipment status, green Shipped, Shipment {index} of {known total} (otherwise shipment reference/known count; don't invent planned total).
4. **Track your shipment** bordered panel with vertically stacked Carrier (bold), Tracking number (large bold), Estimated delivery (bold); orange **Track shipment**; “Tracking updates are provided by the carrier. Delivery dates may change.” If no tracking number/ETA, use truthful not-yet-available text and authorized admin order link. Do not create fictional date ranges; existing estimated_delivery_at is one date.
5. **Shipping address** amber border, orange left accent; uppercase DELIVERING TO, bold recipient, street, city/region/postcode, country; “Please check this address. If anything is incorrect, contact our support team promptly.” Use shipment snapshot first; order snapshot only as legitimate fallback.
6. **Items in this shipment**: one bordered product row per shipment allocation, thumbnail left, product name, SKU, shipment quantity, available allocation-specific size/imprint summary right. OrderShipmentItem quantity is authoritative; no full-order quantities or sizes for partial shipment if allocation doesn't persist sizes.
7. **Once your order arrives** soft bordered card: “Please check that all items have arrived in good condition. When you have received your order, open your account and confirm receipt.” outlined navy **Confirm order received** CTA; “You can also rate your order and NextPlay Sportswear in your account. Your feedback is optional, and helps us improve.”
8. Closing: “If your order is incomplete, damaged or has not arrived, contact our support team instead of confirming receipt.”
9. Customer support footer identical to 04.

## Staff copy and CTA decision gate — no customer feature changes
Archive has account.orders.show and account.orders.shipments.show but no explicit receipt confirmation or rating route was found. The screenshot is customer-addressed; do not implement customer receipt/rating features or mutate state. Proposed staff-safe copy/destinations in the identical visual positions:
- Subject: Shipment dispatched: {order_number} | NextPlay Sportswear.
- Heading: “Order dispatched — {customer_first_name}.” Intro: “This NextPlay shipment has been dispatched. Track its progress and check the expected delivery date.”
- Track shipment: safe validated HTTPS carrier URL, with authorized admin order fallback when absent.
- Address note: “Check this address. If anything is incorrect, contact the customer or support team promptly.”
- Once your order arrives: same pale panel; proposed title “Once the order arrives”; staff checks receipt/customer follow-up. Secondary outlined CTA **View order in admin** → admin.orders.show. Keep the optional feedback slot as truthful instruction for monitoring customer feedback only if this capability exists; otherwise obtain approved equivalent copy. Staff must not confirm receipt as customer.
- Closing: “If the shipment is incomplete, damaged or has not arrived, coordinate with support before closing the order.”
- Footer: same pale design and brand, proposed internal-only footer as 02.
Owner approval required for wording/CTA adjustments. No new customer UI, route, rating, or state mutation; no fake success or inaccessible customer route. Leave existing shipment customer email and all other customer mail unchanged. If literal wording is mandatory, ask owner to resolve conflicting customer-language actions before release. Preserve all visual positions and panels without modifying prototype.
