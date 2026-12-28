# NextPlay — Mobile header scrolling and drawer stability

## Scope

Based on the supplied `Archive(20261227-162722).zip` (SHA-256 `cfc102a125cedca9fc6d99f9da6cf361acb7419709dc1b5255c569e0539af805`). This release preserves the existing storefront header design, mobile full/compact states, category ordering, drilldown, search, links, account/cart and desktop navigation. No database, payment, business logic or route changes. No migration required.

## Root cause and fix

The 9.97-second iPhone recording shows 19 changes in announcement visibility in the last two seconds. The previous production bundle reproduced a 91px shift in the document origin (150px → 59px) when the sticky header compacted. Browser scroll anchoring then changed scroll direction and the header expanded again. The same feedback could occur when tapping the hamburger, because general header focus was treated as an open surface.

- The compact header now reserves exactly the difference between the measured expanded and compact heights in an empty, non-interactive in-flow sibling. It preserves the document origin without covering the content or collapsing adjacent margins.
- Meaningful directional movement, rather than small scroll reversals, changes the compact/expanded state. Height-only viewport changes (including mobile browser toolbars) do not reset the header. Real open surfaces and active search stay stable. Touch focus on a closed menu is not an open surface.
- The native drawer locks the root scrollport only, so the header remains sticky behind it. Drawer scroll and drilldown do not move the background. Close, Escape, viewport change and rapid reopening synchronize the lock and focus.
- Backdrop dismissal waits for the completed click; it consumes that click before closing, so a synthesized touch click cannot activate the page beneath the modal. Swiping from inside the drawer and cancelled gestures are not interpreted as backdrop taps.

Source changes: `resources/js/nav-sticky.js`, `resources/js/nav-mobile.js`, `resources/css/nav-sticky.css`, `resources/css/nav-mobile.css`. The two focused test files cover scroll geometry/intent and drawer close/click-through. The production Vite assets and manifest have been rebuilt with the original lockfile.

## Verification

| Check | Result |
| --- | --- |
| Frontend navigation, anchors, type, desktop behavior and drawer tests | 25/25 pass |
| Matched full existing JavaScript suite | Original 81/93 pass, updated 86/98 pass; the same 12 inherited failure identities; zero newly failing identities |
| Focused Laravel header/navigation tests | 12/12, 279 assertions |
| Chromium 390px, touch + keyboard fixture | 27/27 |
| WebKit 384px, scroll and touch-tap fixture | 27/27 |
| Real Laravel product page | HTTP 200, Chromium 390px and WebKit 384px responsive/browser checks passed |
| Real Laravel home page | HTTP 200; Chromium 810px independent browser check passed |
| Final assets | HTTP 200 on real product/home; byte-for-byte identical to the built manifest entries |
| Actual user iPhone | Recording reviewed, reproduced in browser engines; physical device retest remains recommended |

The new browser measurements show the same main-content origin in compact and expanded states, including a test with a 20px adjacent margin. Both engines report no horizontal overflow, no page errors, no click-through or reload when dismissing the backdrop, and zero header/spacer mutations during one idle second. Detailed synthetic QA evidence is included in `docs/qa/mobile-header-dec27/`. Existing broad-suite failures concern unrelated code and were present in the supplied archive. Full unrelated PHP suites were not run.

## Deploy / test

The archive contains the original supplied project files and updated `public/build` assets, not dependencies, live data, or credentials. Merge or copy the changed files into your existing project rather than replacing its `.env`, `storage`, database, or uploaded media. If building from source, use `npm ci` and `npm run build` from the project root; if deploying the packaged build, deploy its matching source and whole build manifest/assets together. Run `php artisan optimize:clear` and refresh the page on the phone. No new database migration is required. No production deployment was performed.

On iPhone Safari: open a long product detail, swipe down/up, stop for a second, tap the hamburger at a deeper scroll position, scroll within the drawer, drill into a category, Back, Close, and tap the backdrop to dismiss. Confirm the header stays visible and content remains at the same scroll position. Repeat on the homepage and desktop.
