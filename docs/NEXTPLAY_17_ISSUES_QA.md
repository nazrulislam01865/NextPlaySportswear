# NextPlay: 17-item issue review and QA

> Size chart follow-up: see [the one-table QA notes](NEXTPLAY_SIZE_CHART_QA.md) for the current overflow behavior.

Baseline: user-supplied Archive(20261222-150500).zip. No deployment, charges, live mail, or database changes. Packaging excludes local runtime files and macOS metadata.

| # | Requested check | Outcome |
|---|---|---|
| 1 | Show the discount option and real savings | Existing cart discount and coupon controls retained; no change to pricing rules. |
| 2 | Remove the fill behind shipping-method icons | Existing transparent styling retained; fixed opaque matte inside transparent uploaded icon cutouts. The original artwork pixels are preserved. |
| 3 | Show full size chart without horizontal scrolling | Existing responsive chart retained; tested within supported fixture columns. |
| 4 | Hide empty image/logo areas | Remove blank placeholders while retaining selectable labels and real thumbnails. |
| 5 | Open dropdowns upward near the viewport bottom | Existing checkout placement checked; viewport-aware behavior extended to the shared quote/account selector. |
| 6 | Checkout country-dropdown screenshot | No extra written requirement; verified with #5. |
| 7 | Accept at least 5,000 characters in delivery notes | Existing 10,000-character cap retained and passed the HTTP test. |
| 8 | Make account text readable against its background | Existing high-contrast account help styling retained and verified in Chromium. |
| 9 | Align order history filters, headers, account navigation and dropdowns | Verified shared frame, one search border and select border, single-line Sort by, and Payment Methods absent from the sidebar. The Payment Methods route is intact. |
| 10 | Confirm Remember Me | Existing behavior passed all four isolated tests. |
| 11 | Remove redundant Customization filter | Existing absence checked. |
| 12 | Open Order Details without the reported error | Tested both detail routes and populated/empty roster data; fixed the retained private artwork links on legacy details. |
| 13 | Send artwork for approval from admin; let signed-in customers approve from tracking | Existing private workflow retained; fixed successful admin proof upload returning to the artwork panel instead of an inline file. |
| 14 | Preview or download uploaded artwork | Preserve account previews/downloads and connect the verified legacy view to the same private routes. |
| 15 | Show/hide password fields in My Account | Existing controls retained. |
| 16 | Match account counter-card styling to Bulk Quotes | Reused the same counter component in the Order Center. |
| 17 | Keep Artwork Approvals status on one line | Existing fixed-width, no-wrap presentation retained. |
| 18 | Use normal heading capitalization on referral pages | Corrected the remaining uppercase banner heading in the account referral variant. |
| 19 | No independent written request | The final referral screenshot supports #18; no separate change inferred. |

## Other verified repairs carried forward

- The new upload's three shared mail implementation files were byte-identical to the pre-fix version. Reapplied the previously tested local SMTP fix, diagnostics and tests without replacing unrelated application files.
- Fixed sitemap XML rendering under PHP configurations with short opening tags enabled. The local sitemap.xml feature test returned a valid declaration and XML document.
- No dependency locks, migrations, shipping prices, order totals, access requirements, or enabled production settings were changed. Saved icons are not rewritten automatically; if an existing uploaded icon still contains a matte, re-upload it using the updated normalizer after testing.

## Verification

- Production frontend build passed on Vite 8.4.5. The archive includes the exact rebuilt manifest and all referenced assets. All **572** compiled PHP view files passed syntax checks, and the sitemap response test passed.
- Matching affected PHP regression: **162/170 passed on the uploaded baseline; 174/180 passed on the final code**, with 1,685 assertions on the final run. Two earlier failures no longer fail (icon matte behavior and a zero-price assertion that previously rejected integer zero); six inherited failures remain, with no new failing test names. This was a focused suite, not an assertion that the entire application has no issues.
- JavaScript regression: **52/63 passed on both versions**; the same 11 prior failures remain (mostly Bulk Quote source assertions plus catalog sticky/header and shared-form assertions). No newly failing JavaScript tests were found.
- Focused overlap checks: **28/28** artwork / owner access / track order tests (353 assertions); **11/11** checkout/discount/icon tests (56 assertions); **4/4** Remember Me tests (44 assertions). These checks overlap the PHP regression; do not add them to its total.
- Rendered Chromium: **22/22** account/quote scenario-and-viewport checks, across phone/tablet/desktop. Both Order Details variants decoded a PNG and downloaded the exact synthetic PDF at 390, 768 and 1440 pixels. Product media passed on phone and desktop; the 18-column chart stayed within the viewport at 320, 390 and 1440 pixels.
- Browser checkout: **$60.00** merchandise minus **$6.00** coupon plus **$21.00** shipping, for a saved and simulated paid total of **$75.00**. The phone Order Details rendered; the saved delivery note retained all **5,180** characters. The checkout Country popup and the quote dropdown opened upward when near the lower edge.
- Admin proof publishing returned to the correct order artwork panel in Chromium. The private tracking-to-approval path and unauthorized customer restrictions also passed the affected Laravel tests. Chromium verified that the owner approved the exact newly published proof and that the approval was saved. Guest tracking withheld the proof and the other signed-in customer was denied.

Selected synthetic Chromium screenshots are in [qa/issue-review-17](qa/issue-review-17/). The tests used offline provider handling and synthetic data. Live production behavior, real payment/mail delivery, real product records and provider configuration were not verified. The existing shipping admin validation fixtures and SQLite catalog minimum-price comparison require separate investigation; those failures predate this change. The website also expects the original Expose static font assets, which this source upload did not include. Installation and deployment remain separate from this archive.
