# NextPlay — grouped Shop by Sport and menu stability

## User request
The previous Shop by Sport panel rendered all families within one long Sports Uniforms column. Each family (e.g., Baseball, Basketball, Coaches Gear, Soccer, Team Training) must be visually distinct and show its own image and links. Intermittent menu flashing/glitches should be corrected without altering other menus.

## Implementation
- The supplied catalog hierarchy remains the data source. Collection headings, order, category links, visibility, child links (including every deeper descendant), and "all products" links are retained. A deep sport collection renders a separate card for each immediate category family; shallow collections remain ordinary cards. Mobile retains its existing nested drawer with family thumbnails.
- Use the family’s existing category photo/icon or a photo from its own visible descendants, not unrelated imagery. If no image exists, show the linked text without a blank colored image frame. Configure the real category thumbnail in admin to add missing photos. Scoped CSS prevents intrinsic-size-less SVG artwork from collapsing; actual raster sizing and other menus stay unchanged.
- A hover-open menu treats the first intentional mouse click as confirmation rather than immediately closing. Stale hover timers are cancelled even when transitioning between disclosures, maintaining continuous switching; keyboard and subsequent click toggles remain normal. Mobile browser height-only resize no longer expands the compact utility row. Sticky binding is idempotent.
- No database or existing category/product records are changed. Nothing is hard-coded to specific sport names and no new migration is required.

## Verification
- Build: Vite production client completed, manifest and referenced files validated.
- Full Laravel regression with exact locked dependencies, SQLite, synthetic records: uploaded baseline 1,349/1,386 pass (31 failures, 6 errors). Candidate 1,351/1,388 pass (31 failures, 6 errors); the 37 inherited failure identities are identical and no new failures. Candidate includes two extra presentation tests. 18,030 assertions total.
- Focused header/menu/wishlist: 32/33 pass vs baseline 30/31, same inherited Wishlist prototype static assertion.
- JavaScript: 77/88 pass vs baseline 64/78, no new failure identity. 11 pre-existing assertions remain.
- Chromium interaction fixture: six flicker/sticky scenarios and eight independent keyboard, focus, drawer and popover scenarios pass; no browser errors.
- Final compiled CSS: eight widths 390–1920px, including 980/981 breakpoint, and 30 raster/intrinsic-size-less SVG media checks pass. Flat transparent thumbnails, no horizontal overflow or change to ordinary menu styling.
- Final native storefront browser: 92/92 checks across eight widths (360–1440px) using the final compiled manifest; actual category routes returned HTTP 200. Dimensionless SVG rendered 104×104, raster photos and descendant fallback visible. Mobile images and navigation, other menus and popovers passed. Evidence is from isolated migrated SQLite, synthetic category names with the project's existing media where available, and compiled bundles. It is not production catalog verification. Existing hero storage asset is absent in the test source-only environment and can return 403; that is unrelated to the menu under test.

## Installation
Overlay this complete supplied-source update into your real local checkout and review changes. It retains original source and public media from the supplied ZIP and includes the new matching storefront build. Preserve production .env, public media, user uploads and storage; never delete them to mirror an input archive. No production deployment has occurred. Existing root deployment flow should use the reviewed source and matching manifest/bundles, clear compiled Laravel caches and restart workers as appropriate. No migration for this change.

The input included generated Mac-local bootstrap cache files, including a cached configuration containing secret-shaped values. Runtime caches and macOS metadata are excluded. Keep .env private; never commit bootstrap/cache/config.php or share it in source archives. A Stripe test-mode key appeared in the cached configuration; revoke/replace it if the archive was shared beyond your trusted environment. Do not blindly replace the Laravel application key, which can invalidate encrypted records.
