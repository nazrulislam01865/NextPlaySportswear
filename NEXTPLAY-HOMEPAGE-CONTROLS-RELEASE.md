# NextPlay Homepage — centralized design and admin controls
Follow-up to the previously delivered `NextPlay-Homepage-Studio-Full.zip` (SHA-256 `e1bb0379574d126d6287baff93e86b11f0ab11a6c44af62676731944a815e442`).

## Upgrade
- Back up the code, database, and uploaded media; retain the live `.env`, APP_KEY, dependencies, writable storage, uploads, and public storage link. Unpack the full release as a new code/assets directory, not over your only copy.
- Deploy the matching Blade/PHP/JS/CSS source and `public/build` artifacts together. No new database migration or currency/payment change is required.
- Run `php artisan optimize:clear` from your project directory, then restore your usual production route/view caches. If rebuilding yourself, use `npm ci && npm run build` and your existing Composer lockfile.
- Open **Admin → Home Page Control → Overview**. Configure sections using the existing editor. No demo seeder or replacement database should be imported.

## Discovery selections
**Find Your Game** and **Shop by Category** have automatic or manual selection. Automatic uses the real eligible catalogue; manual honors your chosen order and media. Existing saved selections are preserved. The seven category positions follow the tall + four smaller + two wider mosaic when seven real selections are available. If you only select two records, the layout uses those two real records rather than inventing five placeholder categories. To reproduce the full screenshot, select seven available categories (Sports Uniforms, Performance Apparel, Headwear, Accessories, Bags, Drinkware, Fan & Event Gear or your actual equivalents), in that order; use your category media or editor upload overrides as appropriate.
- The first three selected sports display on the landing page, with the All Sports area available for additional real entries.
- The default old category subtitle maps to the prototype copy; deliberately customized merchant content remains editable and is preserved.
- All ten sections have active editor bindings; the section sequence follows the prototype. Existing unused homepage-only editor controls are no longer surfaced; existing stored records and features used by other pages are retained.

The central project visual system supplies storefront font, title/card sizing, layout container, button styles, borders and hover/focus behavior. Real product cards and both existing banners stay unchanged. Admin-saved titles, product counts, photos and catalogue contents may legitimately differ from the prototype sample data.

See [admin-to-storefront control guide](docs/qa/homepage-controls/ADMIN-TO-STOREFRONT.md) and the final QA notes in the same directory.
