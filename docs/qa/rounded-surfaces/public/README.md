# Public storefront: card geometry and wording QA

Actual locally served NextPlay Laravel pages, synthetic catalog, Playwright Chromium at 390 and 1440 CSS pixels. External integrations were disabled. No deployment.

- The broad sweep covered 22 routes × two widths (44 navigations). Matched 478 rendered component instances to their expected radius across 62 surface types. Responses were 200; no uncaught page errors or horizontal page overflow.
- After the final checkout/thumbnail selector additions, 14 representative route/width combinations and 199 computed surface radii were rechecked. The final manifest SHA-256 was 082de95debd090735371c0effe3472afcaad0901fe9142f4d9a00a9836c999d7.
- 12 category, search, artwork accordion and header interaction checks passed on the final package build. Phone wishlist remains available through the navigation drawer.
- Product ID 2, artwork accordion and About card corners changed from 0px to 5px on both widths with the same card widths as the baseline. Artwork choices computed 4px.
- Rendered heading, subtitle, all three artwork tab names and their descriptions matched the supplied HTML prototype verbatim. See Artwork-Prototype-and-updated.webp and Artwork-Before-and-updated.webp. Existing icons and typography deliberately follow the project, not the prototype mockup.

## Scope

Broad-sweep routes: `/`, `/categories`, `/category/qa-1-1`, `/products?q=QA`, `/product/qa-review-jersey`, `/about-us`, `/help-center`, `/artwork-guidelines`, `/customization-guide`, `/how-to-order`, `/size-guide`, `/bulk-team-ordering`, `/shipping-delivery`, `/returns-refunds-exchanges`, `/payment-information`, `/terms-conditions`, `/privacy-policy`, `/accessibility`, `/testimonials`, `/contact-us`, `/sustainability`, `/bulk-quote`.

Coverage measures card and inset surfaces, not a promise that every individual record or alternate live state was visited. Full-width layout bands, form controls, avatars, and pills were not treated as cards.
