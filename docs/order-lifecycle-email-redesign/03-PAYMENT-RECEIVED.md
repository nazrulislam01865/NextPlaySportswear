# 03 — Order team / configured payment forward: fully settled
[Exact image](reference-images/02-team-payment-received.png). Existing customer receipt stays separate and unchanged.
**Subject:** Payment received — start artwork preparation: {order_number}
Only verified fully settled transaction, after commit. The baseline already has customer receipt (payment.customer-received); do not recreate or replace that pipeline. New staff view/event, proposed payment.internal-received; forwarded variant scope and idempotency in 06/07.

## Exact body sequence
1. Logo header.
2. **Payment received — start artwork preparation**. “The customer has paid in full. Please review the order and assign artwork preparation.”
3. Soft summary: Order number, reference, date/time (payment event date when confirmed; accurate label if different from order date); Amount received, bold net amount, green Paid in full.
4. Orange **Open order in admin**.
5. **Next action** amber bordered panel: **Prepare artwork**; “Confirm the order requirements, check uploaded files and prepare the final proof. Upload it against the correct order line and version, then send it for customer approval.”
6. **Payment confirmation** white bordered rows: Order total, Payment received, Outstanding balance, Payment date, Payment method, Payment reference, Payment provider. Use confirmed ledger totals/currency, safe reference (no _secret_ or tokens), and real provider; if multiple payments clarify net received/final reference; no invented info.
7. **Customer information**: Customer, Email, Phone.
8. **Product & customization**: same count, full card, thumbnail, metrics and Configuration rows as 02. Render every item.
9. **Artwork & attachments**: same real file list, thumbnail and supporting document rows as 02, no fake optional logo or demo invoice. Actual attachment/secure link handling.
10. **Check before artwork preparation** amber panel: Address validation, Price reconciliation, Personalization; dynamic warnings as in 02. Do not claim a country mismatch, roster disabled, or price delta unless verified in that order.
11. **Required team actions** soft panel of four small square number markers with titles/notes:
    1. Verify requirements — Confirm personalization, roster, product details and artwork inputs.
    2. Prepare artwork — Create the final production artwork for the selected order item.
    3. Upload and notify — Upload the new proof with its version and send the approval request.
    4. Hold production — Do not release the order until final artwork approval and other required checks are complete.
12. Internal footer identical to 02. No customer-facing content or support links mixed in.
Do not send if pending/partial/failed/unverified/held/refunded/duplicate receipt. Staff and customer delivery failures must not suppress each other. Preserve verified receipt state and business idempotency, not just random delivery UUID.
