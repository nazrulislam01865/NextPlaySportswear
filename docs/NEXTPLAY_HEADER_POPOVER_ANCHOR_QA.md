# NextPlay follow-up: header popover anchor correction

Exact baseline: `NextPlay-Navigation-PriceSummary-Final.zip` SHA-256 `bbb66553119f31a37acae342e370aa6c456d20d90c86463d085337605550d05f`.

## Change
The Account, Wishlist and Cart preview panels previously used the entire sticky header as their containing block, with an additional desktop navigation-row offset. As a result, they appeared below the menu (particularly when many categories wrapped onto a second row) and were horizontally aligned to the same rightmost point.

The shared action wrapper is now the relative anchor. Each panel opens 6px below its own trigger and aligns to that trigger's right edge, shifting horizontally only as needed to remain within a 12px viewport gutter. The existing shared JavaScript recalculates available height and viewport clamping when the open panel's header moves, resizes, changes compact mode, or scrolls. Long panels retain a scrollable viewport. Focus, keyboard/Space/Enter/Escape, outside dismissal, original routes and data, and mutually exclusive header disclosures remain intact. The search suggestion component, mega menu, region control, original header styles, prices, cart state and checkout authorization were not redesigned. Mobile wishlist remains available in the existing drawer, as before.

## QA
Final Vite manifest SHA-256: `f01d9d5945fbf4a8a3d63c8edb45f810a4455035f240d69a0cdc355f27883016`. Production asset build passed. Three new targeted JS anchor tests passed; the full Node comparison passed 61/73 vs 58/70 baseline, with identical 12 inherited failures. Independent compiled-layout checks confirmed 6px gap (instead of the previous 178px on a wrapped desktop menu) and actual trigger alignment at 1000, 1440 and 1920; 10 further compiled click checks at 320, 980, 981 and 1920 passed with panels in front and inside the screen. A 320px account panel shifted only as required to fit. Isolated fixture controller QA passed 30 width/scroll/trigger combinations. The real guest and signed-in browser accessibility check used both roles, all desktop actions and narrow account; correct role/account content, ARIA, keyboard and focus, switching and dismissal, no JS exceptions. Focused Laravel header/data/scale/account chrome suite passed 10 tests with 257 assertions.

No database changes, no actual remote service or payment, and no production deployment.

Final real desktop Chromium: 19/19 across 981/1024/1280/1440/1920, including all 15 icon/width geometry results, wrapped nav, populated cart/wishlist, signed-in order links, exclusive overlays, scroll and resize; 6px gap and zero JS errors. Final real mobile/tablet Chromium: 44/44 at 320/390/768/980, including expanded/compact headers, viewport clamps and rotation, keyboard, drawer/search/region interactions, no horizontal overflow or JS errors.

Complete Laravel regression, previous ZIP versus candidate: **both 1,333/1,375 passed (17,820 assertions)**, with the exact same 36 inherited failures and six inherited errors. No new failures. See `qa/header-popover-anchors/regression-summary.json` and browser QA screenshots/results. Final JS suite executed on the exact finished CSS/JS; new test file is JS-only. No source changes after final PHP test except this report/QA and test evidence. No migration required. ZIP held pending the user's direction.
