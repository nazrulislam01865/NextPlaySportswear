# NextPlay shared storefront header — implementation and QA

## Scope and baseline

Baseline: `NextPlay-Account-Popups-Phone-Cart-Final.zip` (SHA-256 `ddba2dbc9812391959dda98c85a2010a9dc063dce633ca708c96311dad868576`). Reference: supplied NPS-NAV-01 Header Prototype (1) and five screenshots. This document describes the independently verified header/navigation phase. Main page bodies, footer, account popups, guest-cart handoff, product builder, checkout totals and separate admin layout were not redesigned during that phase. The combined archive additionally includes the later product Review & Add to Cart and phone control fixes separately documented in NEXTPLAY_REVIEW_AND_PHONE_QA.md.

## Implemented

- Single sticky shared storefront header with top utility row, prototype-aligned main row and desktop navigation. Full menu returns on upward scroll and on keyboard entry; open/focused panels prevent inappropriate compaction. Admin-managed storefront branding remains the source of the logo.
- Desktop mega menus use the real published category hierarchy and merchant-managed destinations, preserving Home, sale availability, quote and shipping links. A canonical Shop Products/category-index item projects eligible categories into navigation groups, and sport roots group under Shop by Sport. Explicit menu items remain merchant-managed; exact duplicate local Sale paths are normalized without collapsing distinct destinations.
- Image data is the category's own thumbnail/image/banner, with an icon or neutral fallback if none is configured. Full images fit without cropping. Arbitrarily large eligible trees remain scrollable; no truncation to sample groups or fixed list of subcategories.
- Native mobile drawer and shared category media/quote action at the prototype breakpoint. Nested drill-down and Back navigation, focus containment and return, Escape and backdrop handling, live product search and existing customer and storefront links.
- Search, account, wishlist and cart share the central theme, type and button system. Search suggestions and destinations are real. Cart/wishlist counts and previews use existing authoritative data; sign-in and private account authorization are unchanged. No second legacy cart-float handler.
- Top utility bar preserves enable flags, saved text, color, links and permissions. Actual configured service area and payment currency are displayed rather than the reference's illustrative UK/GBP; there is no currency conversion or market selector without existing real market support. No alternate commerce/payment behavior is introduced.
- Existing approved font/theme design takes precedence over the prototype's illustrative browser font. Baseline lacks four approved static Expose face files; the available variable face and existing fallback continue to work. Keep the deployed approved font assets. Actual menu labels and photos depend on configured data, not the reference's sample images.

## Release checks

- Production Vite build passed; manifest and asset checks included in release validation.
- Exact baseline: 1,361 Laravel tests (1,319 passed, 36 failures, 6 errors). Frozen candidate application: 1,370 (1,328 passed, same 36 failures and 6 errors). Failure identities are unchanged; no new regression. Final change set after image CSS and dead-script cleanup passed the 17 targeted tests / 290 assertions, including the independently added 164-assertion large-tree case. See `qa/header-navigation/php-regression-summary.json`.
- JavaScript baseline and final candidate: 51/63, identical 12 inherited failures, including a test-runner dependency issue in the separate viewer-time-input script. No new failures.
- Focused component browser checks: desktop dropdowns, hover, keyboard, fallback, breakpoint; 8 final wide/portrait real-image containment cases; 18 actual main-row disclosure actions at seven widths; mobile drawer drill-down at 320/390/768/980, navigation/back/search/keyboard and 900px anchored cart preview; utility bar at five widths. 21-group stress menu and 187 nested categories scrolled to final child on desktop and navigated on mobile.
- Unchanged footer and 127 account/cart/checkout/product body templates/components checked by file bytes. No dependency, route, schema, payment, data migration, or live deployment changes.

- Final Chromium run: **22/22 interaction scenarios passed**, zero JS page errors. 54/54 guest/member route-and-width comparisons passed HTTP 200 and one shared header/footer, no sideways scrolling. All 54 main-body and footer text/link digests matched the baseline; 30 additional public shell checks passed. One earlier navigation timeout and transient 500 occurred during simultaneous development builds; final isolated frozen run passed. Browser reports and synthetic screenshots are in `docs/qa/header-navigation/`.
- Tested header manifest SHA-256: `a64615fecd270e255a80923d3dbbe7df78f1076eaa5b37c6c0dee5f5abedb9bd`. Combined product release will generate a new asset manifest and must retest regression and relevant header smoke.

## Local use

Preserve your existing .env, database, uploaded storage and installed font assets. For this header-only work no migration is needed. Use the supplied compiled Vite assets, then clear Laravel view/config/cache as applicable and refresh the browser. If you rebuild locally, use the project's locked dependencies and supported Node/PHP. Existing inherited failures are not a production sign-off. No production service or payment was contacted.
