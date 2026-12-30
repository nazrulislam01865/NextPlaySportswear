# All Categories — Shop by Sport root-only fallback correction

> **Historical (superseded):** The root-only sports policy in this earlier audit is no longer the current requirement. The administrator may intentionally select any reachable category, including nested categories. See `EXACT-ADMIN-SPORTS-SELECTION-AUDIT.md` for the latest verified selection and fallback behavior. The previous QA observations describe that earlier version only.

## Source and observed problem

This release is based on the user-supplied **Archive 2(7).zip** (40,562,983 bytes, SHA-256 `ccb08fd2bc73b17222625290409e8d74b18b9836cc5c17a38241284357643a26`), not an earlier deliverable.

A read-only visit to the live /categories page on 30 December 2026 verified that Basketball Fan Jerseys, Baseball Training Apparel, Baseball Belts & Small Accessories, Soccer Fan Jerseys and other child records appeared as standalone cards and sidebar sports. The source contained an explicit `rootsOnly: false` bypass in the homepage inheritance path. No assumption is made about the live CMS or database configuration beyond the observed rendered page.

## Correct behavior

- The administrator's eligible nonempty independent sports selection takes precedence, preserving its saved order.
- If no eligible independent selection is configured, inherit the effective Find Your Game homepage IDs in their existing order, filtering to published, reachable top-level sports only.
- Neither a child nor an unrelated product root can become a separate sport. Do not insert an unselected parent or invent a default sports list.
- Children remain linked under their actual parent in the existing catalogue, subject to existing visibility and stock rules.
- An explicitly disabled explorer section stays disabled; the homepage and Shop by Product are unchanged.

Both selection paths now use the existing `Category::storefrontSportRoots()` scope without a bypass. Existing admin editor and permissions are retained, with its help text clarified. No database migration, currency, styling or assets changed.

## Deployment

Preserve the existing .env, APP_KEY, database, uploaded media and production configuration. Replace project code with the archive's updated files and run `php artisan optimize:clear`. No new migration or frontend build is required for this PHP-only correction. The archive excludes stale generated PHP caches, rendered view caches and application logs; it does not instruct you to delete existing production records. Nothing was deployed to the live website.

## Verification

- Actual isolated Laravel GET /categories regression with the original uploaded resolver reproduced **ten** incorrect standalone cards instead of the expected Soccer, Baseball, Basketball roots. It included Basketball Fan Jerseys, Baseball Training Apparel, Baseball Belts, Soccer Fan Jerseys, Soccer Fan Scarves at grandchild depth, and an unrelated product root.
- Same independent rendered HTML test against the corrected resolver: **1 test, 48 assertions passed**, checking actual cards and sidebar, child links under their parent, explicit override, empty fallback following a later homepage edit, no eligible root case, unchanged homepage choices, and unchanged Shop by Product.
- PHP 8.4.27 syntax check passed on all six changed PHP test/service files.
- Four related standalone regressions passed (category navigation reuse, banner, filter parity/admin, homepage hidden sections). The pre-existing All Products descendant-count static regression failed identically on both exact source versions; no change to the unrelated count logic.
- No live customer data, emails, payments or orders used. No claim of full suite regression or production rollout.
- Final combined focused run: **41/41 tests passed, 539 assertions** (40 project tests and the independent multi-level rendered-route test). Included actual authenticated admin saves, warm-cache inheritance, route and category-loading checks, storefront categories and homepage selections. An older storefront regression was updated to exclude nested demo aliases while retaining its stock-count and child-link assertions.
- Freshly extracted package: **4/4 tests passed, 108 assertions**, and standalone category-detail reuse regression passed. The package contents were CRC-checked and matched to the exact original except for seven approved source/test changes, this QA note, and removal of stale runtime-generated cache/log files. All original compiled frontend assets, homepage templates, product cards and migrations remain byte-identical.
