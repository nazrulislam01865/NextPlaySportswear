# 04 — Order team / forwarding: artwork ready for approval
[Exact image](reference-images/03-artwork-approval.webp)
Subject: Your artwork is ready for approval: {order_number} | NextPlay Sportswear.
Existing customer event artwork.customer-proof-ready and view emails.customer.artwork-proof-ready MUST remain untouched. Add separate internal/forwarding presentation + delivery keyed by proof ID and version. Reuse read-only snapshot logic where safe; do not share customer URLs or mutate the customer-order data bag. The screenshot wording below is an exact content-slot reference, not authority to address staff as the customer.

## Exact body sequence and copy
- Logo header; **Your artwork is ready for approval, {first_name}.** (safe fallback).
- “Our team has prepared the artwork for your order. Please review the final design in your NextPlay account.”
- Soft summary: Order number + bold reference + Payment received only if verified (otherwise actual status); Order total + bold amount + amber Awaiting artwork approval.
- Orange **Review artwork in your account**; screenshot uses the customer account route; see staff CTA gate below. “Sign in to your NextPlay account to review the design, approve it or request changes.”
- **Artwork for your review**: white bordered card, large proof thumbnail left (~166px at normalized width), filename bold right, Artwork proof · Version {n}, Uploaded {actual datetime}, amber Awaiting your approval. Divider; “The complete artwork and any supporting files are available in your account. Review the current version before approving.”
- **Product details**: bordered card, smaller product thumbnail left (~100px), product name, SKU, saved quantity / size / imprint summary on right; associated item only.
- **Before you approve**: soft panel. “Please check the following against your order:” Design — Layout, artwork placement and print areas; Colours — Design colours and logo accuracy; Personalization — Names, numbers and spelling, where applicable; Product — Product type and any artwork-specific requirements.
- **What happens next?** soft numbered card:
  1. Review the proof — Open the artwork using the secure link above.
  2. Approve or request changes — Submit your decision directly in your account. If changes are needed, describe them in the revision request.
  3. Production — We start production once the final artwork is approved and required checks are complete.
- Closing: “Please do not approve until you are satisfied with the design. If you have any questions, contact our team.”
- Pale customer footer NextPlay Sportswear; “Need help? Reply to this email or visit {configured site}.” underlined site link.

For the new team and configured forwarding notifications, only send to authorized internal recipients for published current pending review version, after commit; preserve CentralEmailService stale-version suppression. One correct proof per notification, no draft or other customer proof; no approve by GET or email link. Actual safe proof preview if permitted, otherwise readable filename + CTA (email image proxies cannot authenticate as the recipient); never publish private artwork. Keep customer email unchanged. Never expose internal recipient list to customers. Test version revision, superseded queued mail, auth, missing image, and no paid claim if unpaid.


## Staff-safe copy/destination proposal — approval gate
The exact screenshot wording and visual slots above remain frozen. Proposed staff wording in the same positions (no new sections or visual redesign):
- Subject: Artwork ready for customer approval: {order_number} | NextPlay Sportswear.
- Heading: Artwork is ready for customer approval, {customer_first_name}. Prefer “Artwork is ready for customer approval” if the name is not needed; introductory copy: “The artwork for this order is ready. Review the final design and monitor customer approval.”
- Primary CTA: **Review artwork in admin**, pointing to admin.orders.show with authorized existing artwork section if present. Helper: “Open the order in NextPlay Admin to review the proof and monitor the customer's decision.”
- Artwork for your review: preserve title; badge “Awaiting customer approval”; description clarifies complete files in admin. Do not let a staff recipient approve as the customer.
- Before you approve: preserve location; proposed title “Before customer approval”; same four checklist rows.
- What happens next: Review the proof (open admin order), Approve or request changes (customer submits decision in their account; staff monitors it), Production (starts only after final customer approval and required checks).
- Closing: “Do not release production until the customer has approved the artwork and required checks are complete.”
- Footer: same pale design and brand, proposed “Internal order notification · Do not forward to customers.”
- Owner must approve these copy changes because screenshot specifically uses customer language. If exact literal text is required, ask owner how they intend customer-specific CTAs to work for staff; do not guess, send a false action or alter screenshot.
