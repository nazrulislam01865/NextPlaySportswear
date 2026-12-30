# NextPlay Homepage — nine-category mosaic, all selected sports, 20-card gallery

This full source release follows the preceding `NextPlay-Homepage-Central-Controls-Full.zip` (SHA256 `8a8e0b02a5aa58d1e73c85f7faa22336ae46ec9a5cd8b320b6f166f59fdccd7b`). The two original banners, header/footer and canonical product-card implementation are unchanged. Existing saved choices, database, currencies and private information are preserved.

## Configure the homepage
In the admin sidebar, expand **Store → Storefront Settings → Home Page Control**. The existing role needs **View Homepage Sections** and **Manage Homepage Sections**. Both editor links use the existing `/admin/homepage/sections/{key}` paths (respect your configured admin URL).
- **Shop by Category**: choose manual selection, add seven, eight or nine real available categories, reorder and save. Seven retains the full prototype mosaic; eight adds a full-width panorama, nine adds a paired panoramic row. Your existing two saved categories remain two until you change them. No placeholders are inserted. Automatic mode fills seven stock slots, then adds at most two eligible featured root categories if available, total maximum nine.
- **Find Your Game**: choose manual selection, add/reorder as many actual eligible sports as you need. Every valid choice renders; the desktop grid retains three equal columns and stable card proportions, and phones keep the original horizontal swipe rail. Additional sports do not enlarge existing cards. Actual sport child collections load when the chooser is opened; full catalog links remain available.
- **Your Next Gear**: initial active tab returns at most 20 products. After page load/idle, only the immediate next batch is prefetched in memory if appropriate. It does not add hidden cards or load their images. Show More appends the ready batch (or fetches/joins it if not ready), then requests only the following batch. Tab/market changes cancel old requests. Slow or data-saving connections wait for Show More. Prefetched responses expire and errors can retry. Direct page links render one requested batch, not every preceding page.
- The gallery SQL hydrates the fields used for actual cards, price and wishlist metadata, rather than full option/size/fabric/customization and long-description graphs. Actual product detail pages remain unchanged.

## Upgrade
Back up your current source, database, and uploaded media. Preserve your `.env`, APP_KEY, database, private uploads, public storage and production configuration. Replace source/assets together using the full ZIP; no NEW migration or payment configuration change is introduced. Use the locked Composer dependencies and included compiled assets; clear existing Laravel cache:
```bash
php artisan optimize:clear
```

See `docs/qa/homepage-controls/` for previous and new QA evidence. The prior audit describes the earlier seven-card/eight-product release; this guide supersedes its old gallery counts and sport/category limits while preserving the existing CMS and visual controls.

## Final verification
- Real authenticated admin save/reopen/reorder of 7, 8, 9 categories and all 54 test sports; tenth category rejected, no fixed sports selection count. The 7–9 grid preserves first-seven card geometry and central project sizing. Real browser sports tests covered 1–49 selected items and actual admin/storefront 54, all with lazy media and functioning real on-demand child chooser.
- Real browser with 65 eligible products reached 20 → 40 → 60 → 65, one next-page fetch each, no duplicates, no third batch until the first append, no premature requests for offscreen prefetched product photos, failed fetch retry, delayed response/tab switch, Save-Data, and independent GBP/USD pricing.
- Compact card projection: synthetic fixture changed from 8 cards / 14 queries / 60 view-model keys to 20 cards / 12 queries / 32 keys. Actual query count depends on catalog and caching; this is not a production speed guarantee. Full detail-only sentinel omitted from homepage and retained in the real product page. Native MariaDB 11.8.9 offline bootstrap replay executed actual Laravel-compiled MySQL/MariaDB SQL against fixtures, passing 78 constraints; full Laravel HTTP coverage used isolated SQLite, not a live MariaDB PDO connection.
- Broad checkpoint PHP: previous sealed ZIP 1569/1613, candidate 1582/1626, same 39 pre-existing failures and 5 errors by test identity; all 13 additional tests passed. The final small legacy SKU/parity and sport browse-link adjustments followed that checkpoint and were verified by exact final targeted and browser runs. JavaScript matched 118/130 with the same 12 inherited failures.
- Final extracted code and compiled assets: 168 existing migrations; route/view caching; eight valid Vite manifest records; 57/57 focused and related tests, 753 assertions. No new migration, live deployment, email, or payment. All screenshots use synthetic local test records.
