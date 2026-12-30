# Homepage visual and functional audit

Historical baseline: this records the central-control release before subsequent category, product-gallery and sports follow-ups. For the current updated behavior, use SEVEN-TO-NINE-AUDIT.md, GEAR-LOAD-BATCHES-AUDIT.md and ALL-SPORTS-AUDIT.md.

**Coverage:** the homepage body after its two existing banners, on a locally migrated copy of the supplied NextPlay project. Prototype reference: [NextPlay Sportswear v1](https://nextplay-sportswear-v1.md-islam-aminul.chatgpt.site/). The reference and updated project were rendered in Chromium, at the same CSS widths (1673, 1440, 390 and 320 pixels) with default zoom. Neither the live site nor customer data was modified.

## What matches, and what is deliberately different

The section sequence and the comparison of each section are below. **The result is not a pixel-for-pixel copy**: the application uses the shared NextPlay Expose font, responsive type scale, gutters, hover and keyboard focus settings rather than the prototype's independent values. The existing hero, banner, product cards, header and footer were not replaced. Actual catalogue selection/counts, customer market and saved editorial copy can also differ from the demonstration content.

| Viewport | Shared project content width / side inset | Prototype content width / side inset | Regular section-heading size: project / prototype |
|---|---|---|---|
| 1673 px | 1505.7 / 83.7 px | 1360 / 156.5 px | 32 / 48 px |
| 1440 px | 1296 / 72 px | 1360 / 40 px | 32 / 43.2 px |
| 390 px | 358 / 16 px | 362 / 14 px | 26 / 32 px |
| 320 px | 288 / 16 px | 292 / 14 px | 26 / 32 px |

All ten sections aligned with the actual header and footer content edges at all four widths. Changing the central type-scale token by +25% in the browser changed every section heading by +25%, including both spotlight roles. No such overrides remain after the test. On desktop, sports media scaled to 1.04 on hover and reflected a diagnostic change to the shared hover token (1.12); keyboard focus retained the shared 3 px outline. No sideways document overflow, page errors or failed local HTTP requests appeared during the four final visual passes.

| Sequence | Section | Visual check |
|---|---|---|
| 1 | Find Your Game | Three photographic sports cards at desktop width; horizontally scrollable card row on phones. The offscreen last photograph decoded after scrolling into view at 320 and 390 px. Default CTA uses the specific sport; individually authored labels are preserved. |
| 2 | Shop by Category | One featured lead, four supporting tiles and two panoramic tiles for seven real selections. Lead-photo aspect ratio follows the prototype (~1.01:1). Two real selections produce a 2:1 desktop layout rather than fabricating five missing items. Two mobile columns; odd last item spans the row. |
| 3 | Your Next Gear | Collection heading, filter tabs, product grid and show-more placement; original product-card markup intentionally retained. |
| 4 | Season Campaign | Lead promotional image and copy, followed by three supporting photographic links. Responsive imagery and CTA positions compared. |
| 5 | From Design to Game Day | Five visible chronological steps with photographs, then approval reassurance and CTA. Mobile steps become a vertical list. |
| 6 | Built for Teams | Photo/copy split with audience details and bulk-quote CTA; stacks on mobile. |
| 7 | Complete Your Kit | Five actual category entries in the desktop strip; two-column mobile layout. |
| 8 | More Than Just Sportswear | Editorial photo paired with saved statements and CTA; stacks on mobile. |
| 9 | Good to Know / Quick Help | FAQ and help tiles side by side at desktop, stacked on mobile; accordion uses accessible native controls. |
| 10 | Stay in the Game | Newsletter explanatory copy and email subscription action; responsive placement and real CMS changes verified. |

## Evidence and checks

- **Desktop/mobile side by side:** `desktop-01-05.jpg`, `desktop-06-10.jpg`, `mobile-01-05.jpg`, `mobile-06-10.jpg`. The left image is the prototype; the right is the actual Laravel storefront with a synthetic catalogue saved through the real models. Screens were captured with images decoded in the viewport and, for taller sections, stitched below the fixed header. Long phone-list excerpts are explicitly labelled; full Shop by Category is separately pictured.
- **Category comparison:** `shop-by-category-seven.jpg` shows the complete seven-tile desktop mosaic; `admin-category-selection.jpg` and `shop-by-category-two.jpg` show a genuine second configuration with only two chosen entries. The two selected records survived save and reopen, reached the separate guest storefront in the same order and measured 854 vs 427 pixels at a 1440-pixel viewport.
- **Controls and saved data:** actual admin login, save, reopen, separate guest storefront display for the ten sections and three product collections, independently hiding the newsletter and product gallery, and guest redirects away from the editor. No production data or external email transport was used. See `ADMIN-TO-STOREFRONT.md` for where the controls live.
- **Protected elements:** the normalized rendered DOM of the two original banners, sitewide header, footer and all eight initial catalogue product cards was unchanged from the preceding archive at each of the four widths. Normalization only masked per-request tokens/local server names and nonvisible script/style nodes. The gallery container changes width; the embedded product cards themselves were not redesigned.
- **Build and regressions:** built with locked dependencies. The extracted release passed the focused run (29 tests, 241 assertions), 168 migrations and cached routes/views; build manifest references resolved. The broader candidate PHP run passed **1568/1612** versus **1551/1595** on the prior archive: same 39 failing and 5 erroring case identities, with 17 additional cases passing. JavaScript comparison: **118/130**, the same 12 inherited failure identities. The broad PHP comparison preceded the final stock CTA text and lead-photo ratio adjustment; the fresh extracted focused tests and four-width browser check covered those final changes.

## Last interaction check: reading products must not consume a signup

A clean browser initially reproduced an inherited throttle collision: ordinary gallery pagination, tab changes and a category preview could consume the shared quota and block the first newsletter subscription. The update isolates the existing gallery, category preview and newsletter counters without increasing their limits.

On the final routes, two independently initialized local databases and caches were tested, one at **1440 px** and one at **390 px**. In both browsers, Show More, Featured / New Arrivals / Best Sellers, the all-sports chooser, actual category product preview and FAQ expansion worked. In each environment the next six distinct newsletter submissions returned HTTP **201, 201, 201, 201, 201, 201** and created exactly six local records. The seventh returned **429**, displayed the wait-and-retry message and created no record. No messages were sent externally. The final combined focused test run passed **32/32, 271 assertions**; this narrow route change was verified after the broad comparison and does not change the captured visual layout.
