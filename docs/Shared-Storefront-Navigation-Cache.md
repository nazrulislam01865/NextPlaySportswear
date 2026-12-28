# Storefront header navigation cache

The public storefront now shares one menu snapshot between visitors and across pages. It contains only menu structure, labels, destinations, and eligible public category image URLs. Account actions, cart, wishlist, sessions and customer-specific information are outside it. The existing menu component still controls its ordering, hover, mobile drawer, and image loading.

## On a request

- The first render after a change reads the menu definitions and active items in batches, builds the visible category tree once, and finds the next scheduled publication. On the tested fixture this is four business-data queries for the whole shared storefront navigation, not four queries per menu.
- A fresh request reads two bounded keys together from Laravel's cache. With a matching revision it does not query categories, products, menus or menu items for the navigation. PHP retains the projection only within that request. This is not a claim about queries for the entire page.
- A save, delete, restore, reparent, reorder, visibility change, or image edit on a menu/category rotates the shared revision after the database commit. A rolled-back edit does not publish a change. Admin bulk category visibility changes and import/reorder operations also invalidate through the existing controllers. Unrelated product edits do not rotate this revision: images are from the category or visible descendants, not from product records.
- When a category has a future publication date the snapshot expires at the earliest possible boundary even without another edit. Data built inside a database transaction is not written to the shared cache. Concurrent cold requests can duplicate a rebuild; a delayed old-generation result cannot be accepted as the current generation.
- Default navigation TTL is 0 (event-driven). A positive CATALOG_NAVIGATION_CACHE_SECONDS sets an optional maximum lifetime; ensure any existing .env override matches the desired behavior. The next known publication can always expire it earlier.
- Local menu images use the existing public media route with immutable one-year HTTP caching. Upload replacements through the normal admin workflow to get a new file name/URL: overwriting bytes at an identical existing public URL is not a supported cache-busting mechanism. External hosts control their own response headers. Temporary signed or credential-bearing image URLs are not used in shared navigation.

## Deployment and maintenance

No database migration, queue, or third-party image fetcher is required. Use a persistent shared cache store (for example Redis for multiple app servers; file is sufficient on a single host with common storage). A database cache store still uses its cache table; array/null stores cannot give persistent cross-request reuse. Clear/rebuild the normal configuration cache after changing environment settings and reload long-running application workers as usual. If using an out-of-band direct SQL import that bypasses the supported controllers and model events, call `app(\App\Services\Catalog\NavigationService::class)->flushCache()` after success on the normal store or clear the application cache once.

## Checks

The automated SharedNavigationSnapshotTest covers independent requests, commit/rollback, publication boundaries, signed/private image exclusion, and rejection of a stale writer. It also exercises authenticated admin bulk hide/show and CSV import, followed by an unrelated product create and price edit. Browser QA uses isolated synthetic images, a shared file cache and real storefront routes on desktop (1440px) and mobile (390px), before and after replacing a category thumbnail. See the adjacent QA results. No production database, external fetch or load test was used.
