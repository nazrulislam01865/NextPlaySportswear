# 01 — Shared design system and non-negotiable visual rules

## 1. Source-of-truth hierarchy

1. The four supplied PNG screenshots in `reference-images/` are the visual
   acceptance baseline.
2. The three email-specific specifications in this folder define the content
   hierarchy and dynamic behavior visible in those screenshots.
3. Existing Laravel services, model snapshots, route authorization, mail
   infrastructure, and customization behavior define which data can safely be
   rendered. They do not authorize a visual redesign.

The screenshot references must not be edited, cropped, recolored, redrawn, or
replaced. Do not alter the original prototype. No original HTML or live
prototype URL was included in the uploaded archive; see
`ORIGINAL-PROTOTYPE-URL.md`.

## 2. What is and is not part of the email body

The screenshots include preview chrome around the message. The following are
**not** part of the email and must not be added to Blade:

- The top `To` and `Subject` preview rows.
- The attachment preview chips/toolbar shown above the order-confirmation body.
- The outer preview frame, browser/email viewer controls, and viewport backdrop.

Build only the actual customer email message: brand header, content sections,
CTA, body notes, and branded footer. The “Artwork & attachments” section inside
the order-placed body is part of the email and must be implemented.

## 3. Shared visual frame

Keep the three templates visually related, using the existing email branding
configuration and the active website logo:

- Outer email canvas: pale blue-grey/grey background, matching the screenshots.
- Message card: centered white surface; fluid on narrow screens; approximately
  600–650 CSS px maximum width on desktop. Use the screenshot geometry as the
  final visual target rather than relying on a guessed fixed pixel width.
- Message card: subtle cool-grey border and small rounded corners.
- Top edge: thin orange accent line.
- Header: white area with the active NextPlay wordmark aligned to the left.
- Primary text: deep navy. Secondary text: muted blue-grey.
- Section cards: white or very pale grey fills, thin cool-grey borders, compact
  internal spacing, square/simple corners as shown.
- Primary CTA: solid NextPlay orange, white bold label, modest radius and
  generous click target. Match each email's exact CTA wording below.
- Footer: pale cool-grey panel, top divider, bold “NextPlay Sportswear”, then
  the support sentence with reply-to/site link treatment shown in the design.

Use existing design tokens from `config/transactional_email.php` where they
match the supplied reference (notably navy `#051E44`, orange `#CF5D38`, muted
text `#647895`, pale background `#F4F7FB`, soft panel `#F2F5F9`, divider
`#DCE5EF`, and the existing system-safe font stack). Do not modify global
storefront tokens to solve an email-only requirement. Confirm the active
branding/logo component and do not hardcode a stale logo path.

## 4. Email-client implementation rules

- Use nested presentation tables (`role="presentation"`) for layout. Use
  explicit width/cell attributes as well as inline styles where appropriate.
- Inline all layout-critical styles. Email clients do not load the site's Vite
  CSS bundle. Do not depend on JavaScript, Alpine, CSS grid/flex, external
  stylesheets, or externally hosted web fonts for the core layout.
- Use a fluid width with a desktop max width; narrow screens must not have
  horizontal scrolling. Preserve the order of all sections on mobile.
- Use `display:block` and sensible max-width constraints for images. Add
  meaningful `alt` attributes. Images must not be required to understand the
  order, amount, artwork version, or next action.
- Use real absolute HTTPS image URLs for publicly accessible branding/product
  thumbnails only. Never turn a private upload path into a public URL.
- Keep text readable when images are blocked. Do not place essential text in an
  image.
- Escape customer, order, product, and file data. Use normal Blade escaped
  output. Avoid unsupported CSS and decorative effects that vary by client.
- Provide a meaningful document language and maintain a logical heading order.

## 5. Data integrity rules

- All names, dates, totals, quantities, products, configurations, addresses,
  payment methods/references, artwork versions, timestamps, and attachment
  metadata must be generated from the actual persisted order/payment/proof.
- Never copy example values in the screenshot into application code.
- Use the order's persisted currency and the application's existing money
  formatting / financial-state services. Do not hardcode `£` or independently
  recalculate monetary values in Blade.
- Display each section only from available real data. Do not make a sample file,
  logo, proof, address, SKU, or product configuration appear to belong to the
  customer's order unless the saved order actually has it.
- Customer-facing CTA and file links must use named, customer-authorized routes.
  Never expose admin routes, storage paths, private disk URLs, or raw file paths.

## 6. Status and color semantics

The color of a badge must communicate the actual state, not just mimic a color:

- Pending payment: amber/orange-tinted badge with pending wording.
- Fully paid: green-tinted badge with “Paid in full” only when the order's
  authoritative financial state says no balance remains.
- Awaiting artwork approval: amber-tinted badge.
- Do not label a partial receipt, deposit, payment-review hold, duplicate
  capture, or unsettled order as paid in full.

## 7. Shared invariants

All three emails must have the same logo/header treatment, message width,
background, type scale, card border language, CTA style, and footer. Their body
content is different and must follow the exact per-email order in the next
three specifications. Do not force the artwork email to include the full order
summary or force the payment receipt to include the full attachment manifest.
