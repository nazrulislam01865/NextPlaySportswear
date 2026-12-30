# 04 — Customer email: artwork ready for approval

**Reference screenshot:** `04-artwork-ready-approval.png`.

**Existing event key/view:** `artwork.customer-proof-ready` →
`emails.customer.artwork-proof-ready`.

## Goal

Tell the customer that the current artwork proof is ready, direct them to the
secure account workflow, and give them a concise proof/product summary and
review checklist. The email does not itself approve artwork or start production.

## Exact content order

1. **Brand header** — active NextPlay logo, shared message frame, orange top
   accent.
2. **Personalized heading** — “Your artwork is ready for approval,
   {customer first name}.”
3. **Introductory paragraph** — explain that the team has prepared the artwork
   and the customer should review the final design in their NextPlay account.
4. **Order summary/status card** — order number and payment-received indicator
   on the left; order total and amber **Awaiting artwork approval** badge on the
   right. The payment label must reflect actual order state; do not say
   “Payment received” if still unpaid/partial.
5. **Primary CTA** — exact label: **Review artwork in your account**. Point to
   the authorized `account.artwork.show` route for this proof. Do not link to
   raw private storage.
6. **Supporting instruction** — “Sign in to your NextPlay account to review
   the design, approve it or request changes.” Keep it immediately below the
   CTA as shown.
7. **Artwork for your review** — heading, then a bordered proof card:
   - proof preview thumbnail (or the current approved preview rendition),
   - exact stored proof filename,
   - type/description: Artwork proof · Version {version},
   - uploaded timestamp using the application's customer-facing timezone,
   - amber **Awaiting your approval** badge,
   - divider and note that the complete artwork/supporting files are in the
     customer's account and they should review the current version.
8. **Product details** — heading and bordered product card with product image,
   product name, SKU/reference, quantity and concise saved print/process detail.
   Use the order item associated with this proof; do not select an unrelated
   item from the order.
9. **Before you approve** — heading and pale grey bordered panel. Include the
   lead-in “Please check the following against your order:” then these four
   rows, in this order:
   - Design — layout, artwork placement and print areas.
   - Colours — design colours and logo accuracy.
   - Personalization — names, numbers and spelling, where applicable.
   - Product — product type and any artwork-specific requirements.
10. **What happens next?** — heading and numbered panel with three steps:
    1. Review the proof — open the artwork using the secure link above.
    2. Approve or request changes — submit the decision in the account; describe
       any required changes in the revision request.
    3. Production — starts only after final artwork approval and required
       checks are complete.
11. **Closing warning** — “Please do not approve until you are satisfied with
    the design. If you have any questions, contact our team.”
12. **Footer** — NextPlay Sportswear and support reply-to/site link.

## Artwork security and correctness

- Use the latest proof version that was published for customer review. Show its
  actual stored filename, version number, and upload time.
- Show the matching order item/product, not the first arbitrary item.
- Keep the proof and supporting files behind existing authenticated customer
  routes. For file access, use the existing customer artwork route (the
  inspected flow uses `account.artwork.file` with a download flag); confirm
  route policy and behavior before using it.
- Do not attach a private proof directly to the email, expose `file_path`, use a
  direct private disk URL, or use an admin file route. The existing email
  message includes secure download-link metadata; preserve its authorization
  boundary.
- Thumbnail previews must be generated/served only through the existing safe
  preview mechanism. Do not make the original proof public to create a preview.
- The email must not imply that approval was already provided or that
  production has started.

## Acceptance criteria

- The screenshot's exact sequence of header, summary, CTA/instruction, proof
  card, product card, approval checklist, next steps, warning, and footer is
  preserved.
- Proof version, filename, timestamp, order and product references match the
  proof being reviewed.
- The CTA and all file links require the existing customer authorization.
- No internal/private path, admin URL, or customer-upload secret leaks into the
  rendered HTML.
- Long filenames/product names, absent optional thumbnail, and narrow screens
  remain readable without horizontal overflow.
