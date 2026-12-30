# Homepage discovery — prototype card dimensions

This complete source release follows `NextPlay-Homepage-Discovery-Gear-Full.zip` (SHA-256 `3e58c3ca7a63e268db6890a97487def99347f0f4294d7aa9400ea93fb4ec3f1d`). It addresses the card-size discrepancy shown in the 19:50 side-by-side screenshots.

**Root cause:** Shop by Category and Find Your Game were using the site's normal responsive container, which expands to 90% at large widths. The prototype uses a maximum of 1360 CSS pixels and 80/48/28 CSS pixel total gutters across its responsive breakpoints. At a 1673 CSS pixel viewport the old project rendered a 1505.7px-wide grid, so matching image ratios still yielded oversized cards.

**Correction:** the centralized storefront theme defines an opt-in discovery shell with the reference max width and breakpoints. Only the two homepage discovery sections consume this shell. The actual grid gaps, image/caption reservations, and prototype lead-photo layout are now measured against the actual reference at identical viewport sizes. The existing shared project font and type roles remain in use; longer real category names can expand their captions instead of clipping. Actual category artwork, names and product counts come from your admin selections, not the reference's demonstration data.

No unrelated section, global header/footer, original lead banners, product-card internals, database migration, currency, admin selection behavior or 20-card batch/prefetch mechanism changes. Both discovery editors still work at **Store → Storefront Settings → Home Page Control**: 7–9 category mosaic and all selected sports.

**Apply:** preserve your existing `.env`, APP_KEY, database and uploads. Replace the project files and included compiled assets together; run `php artisan optimize:clear` and hard-refresh the storefront. No new migration is required. See the QA comparisons in `docs/qa/homepage-controls/`.

## Final QA
- Independent reference/candidate measurements at 2048, 1673, 1440, 1024, 768, 390 and 320: shell and card widths/gaps exact; sports card geometry exact; category height differences at most 0.21 CSS px. A second actual-browser nine-width sweep, including 1000, 701 and 700, found a maximum 0.38 CSS px absolute geometry difference. These are subpixel rounding differences, not a redesign. The prototype's example first desktop card measures 672.50 × 750.33; corrected fixture 672.50 × 750.50.
- 16 additional category/sport count scenarios and four long-caption checks passed; real selected data remains authoritative. Other sections' dimensions and protected banners/card DOM match the previous release; their vertical position can naturally shift after the discovery sections change height.
- Production build passed using locked packages. 57 focused application tests / 753 assertions passed. JavaScript comparison retained the same 12 inherited failure identities (118/130 passed); no new failure identity. This is a CSS-only change; actual PHP, JS, Blade, migrations and card markup are unchanged from the prior broad-verified release.
- Audit: `docs/qa/homepage-controls/DISCOVERY-CARD-SIZE-AUDIT.md` and `ABSOLUTE-DISCOVERY-GEOMETRY-AUDIT.md`, plus four labeled before/reference/after images.
