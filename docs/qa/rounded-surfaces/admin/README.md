# Admin: visual and interaction evidence

Real Chromium pages from the previous ZIP and the revised production build were compared with the same test-only SQLite records at **1440×900** and **390×900**. The administrator signed in using the normal form. No live account, payment, upload or deletion was used.

**32/32 page/width comparisons** returned HTTP 200, with zero observed page JavaScript errors and no increase in document width. The route set includes admin login, dashboard, orders, categories, products, Product Detail Controls, storefront branding, media upload, media library, customers, notifications, roles, top bar, quotes, countries and shipping methods. The scan captured 215 distinct visible element type/class samples across these pages and widths. All 146 samples whose measured radius changed ended at **5px or 4px**. Those counts are samples, not a claim that every database state or admin route was visited.

The dashboard chart changed metrics, the category action menu opened the real confirmation and Escape dismissed it without deleting anything, and Media Upload opened the system multiple-file picker on both widths. Direct computed-style checks validated outer card/dialogs at 5px, inset option/dropzone surfaces at 4px, and unchanged overflow, border thickness and date-selector shape. See the seven pairs per viewport and enlarged dashboard corner comparison.

**Existing layout exceptions:** the document was already wider than its viewport on three admin pages. Every measured value was identical before and after; this radius-only change did not repair or introduce these pre-existing layout issues:

| Page | At 390px, previous → revised | At 1440px, previous → revised |
|---|---|---|
| Products | 1362 → 1362px | 1596 → 1596px |
| Product Detail Controls | 506 → 506px | 2565 → 2565px |
| Media Upload | 413 → 413px | 1704 → 1704px |
