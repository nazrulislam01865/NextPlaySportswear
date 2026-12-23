# NextPlay combined header, product review and phone-control release

This release builds on the previously delivered `NextPlay-Account-Popups-Phone-Cart-Final.zip`. It incorporates the verified shared header work documented in `NEXTPLAY_SHARED_HEADER_QA.md` and the supplied Review & Add to Cart design. The original cart, checkout and separate admin workflows are retained; no production deployment.

## Product Review & Add to Cart

- The final review is one central, responsive panel using real current builder state. Actual product image/SKU/title, selected option labels/images including multi-choice fields, nonzero sizes/quantities, individual personalisation, existing design or uploaded artwork, and production/shipping estimates. Empty/unavailable values are identified without mock data. Edit controls go to the real relevant steps, including the dynamic five- or six-step path.
- Dedicated review-only price summary appears next to the final section on desktop/tablet and stacks on phones with an accessible Add to Cart dock. Earlier steps keep their existing widths and summary. The last row aligns naturally; sticky price uses the real header height. Prices use centralized theme/fonts and existing pricing data.
- Itemized charges are observed from the existing adjustment calculation, not recomputed using a second independent ruleset. Each selected charged option displays the label, per-piece quantity × rate or one-time charge and line total. Size and sample charges display separately if relevant; included choices add nothing. Offered merchandise tier × quantity is the base subtotal; shipping, production and other actual adjustments are separate and the final total comes from the existing authoritative estimate.
- Corrected a browser half-cent sale rounding mismatch with the server (e.g. 50% off $2.01 is $1.01). Corrected a misplaced shipping approval-start flag in the catalogue production-speed payload that could make a product page error with local production methods. Shipping now carries its actual master or product setting. No payment gateway or base-price policy change.
- Add/Update submits the existing validated cart form. Save as Quote retains its real product-linked quotation form; it is not a one-click saved snapshot. Save for Later retains actual product wishlist functionality, not a new saved-configuration service. No mock purchases or payment events.

## QA evidence

Final integrated browser: seven screen widths (320, 390, 690, 768, 850, 1024, 1440), all checked with no sideways scrolling and no JS page errors. On the synthetic configured product, the actual discounted four-piece review was $91.05, which matched the saved cart. Editing the same line to three pieces, a different tier and uploaded artwork yielded $75.25 in both review and cart. A second real browser test validated paid V-Neck, fixed setup, legacy credit/sample and shipping/production: $97.50 saved, $54.50 after editing to two pieces; missing shipping was shown as not yet determined rather than free. Five Edit actions, real quote form, mobile wishlist save/remove, incomplete configuration rejection, and the independent six-width stable-layout/long-label check passed. Screenshots and sanitized QA output in `qa/product-review/`.

Backend price comparison exercised exact real POSTs, independent item charges, sample, size, discounts, and shipping. Existing full configuration test class passed 28 focused checks. Source tests and production browser paths continue to use the real form, not a prototype/demo state.

## Shared phone field correction

The country-calling-code picker still reads active entries from Admin → Master Data → Countries & Regions (`country_calling_codes`). The common control now reserves the width of the actual selected flag and full prefix rather than truncating the text with an ellipsis. A single outer border/focus treatment replaces duplicate inner control and text-input borders. Native and enhanced dropdowns still use the original country choices and validated national digits; no country is hardcoded and no validation or backend data model changed. Existing browser caches get the versioned direct CSS/JS.

## Full combined regression

| Suite | Baseline | Combined candidate |
| --- | ---: | ---: |
| Laravel PHP | 1,319/1,361 passed | 1,331/1,373 passed |
| Existing and new JS tests | 51/63 passed | 56/68 passed |

All 42 inherited Laravel failures/errors and all 12 inherited JS failures match baseline test identities. No new failures. The full PHP run used final application code, shared phone Blade/JS and the isolated DB; one subsequent phone-only CSS specificity correction was independently checked in the actual rendered forms and the JS regression repeated. Seven final targeted Laravel checks / 110 assertions, full guarded configuration+guest cart class comparison (32 tests / 214 assertions), and five added pricing runtime cases passed. Detailed inherited identities: `qa/combined-regression-summary.json`. Final compiled storefront manifest SHA-256 `53324b56d622ecf962f7711b77cd0eb0ff85c9cb08d539ffa2d1826e2a19ad19`; compiled assets included. Browser screenshots use synthetic QA data.

No database migration is required for this release's changes. Existing baseline migrations may still be pending on your own deployment; review them normally. Keep your existing .env, database, private uploads, approved fonts and other runtime assets; clear Laravel caches and refresh your browser after applying in a test copy. No deployment or live payment.

Phone visual coverage: 18 real form/width cases (public Contact, public Bulk Quote, signed-in Profile, Add Address dialog, Account Bulk Quote dialog, checkout information × 320/390/1440), plus 2 referral-checkout widths. The test selected an actual four-digit territory prefix (+1268), checked the full flag/prefix and digits, one focused group border, no inner outline, invalid-length rejection and letters blocked. The shared component remains in shipping-address forms.
Final shipping-address phone checks also passed at 390 and 1440 using the existing saved contact flow, for 22/22 screen/width cases across all eight shared forms. Referral passed both widths. A fresh-email path could not confirm external DNS within isolated testing; the saved-contact path verified the actual shipping-stage component without changing or bypassing the application. See `qa/phone-control/phone-layout-qa.json` and the cropped synthetic screenshots.
