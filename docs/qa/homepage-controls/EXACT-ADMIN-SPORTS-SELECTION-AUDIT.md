# Exact administrator selections — All Categories Shop by Sport

## Latest requirement (supersedes the prior root-only policy)

The administrator controls which categories appear in both Home Page Control → Find Your Game and Storefront Settings → Browse Categories — Shop by Sport. An intentionally selected category can be a parent, a child such as Soccer Kits, a deeper descendant, or a non-sport-typed catalogue category. Category taxonomy is not a requirement for selection.

- A nonempty independent manual selection takes precedence in saved order. Render only its currently reachable entries; if every saved entry later becomes unavailable, render none rather than silently substitute the homepage.
- If the independent list is genuinely empty, or Use Find Your Game is selected, inherit the exact effective displayed Find Your Game category IDs and order. Do not copy the selections, add another default list, expand children, invent a parent, or add unselected categories.
- The existing homepage manual and automatic display behavior stays unchanged. The explorer uses its existing effective list as-is, rather than creating another automatic policy. Existing explicit section visibility control stays unchanged.
- Selected categories may have no visible stock and retain their actual counts and links. Published, reachable storefront visibility rules and existing security/permissions remain enforced.
- Shop by Product, real taxonomy, product/category detail navigation, A–Z directory, homepage design and existing assets stay unchanged.

## Why the earlier build showed nothing

The user demonstrated the homepage with a single selected Soccer Kits card and the live All Categories page with "No sport categories are currently available." The preceding release's root-only check excluded that deliberately selected child. We reproduced the exact failure in an isolated database via the authenticated admin save path: the homepage displayed Soccer Kits and /categories returned no card IDs. The new contract allows any explicit reachable category in both selectors.

## Implementation

The Browse Categories admin category chooser and validation now reuse the existing all-depth storefront-reachable option list and filters. The explorer resolves only exact ordered known IDs; its former automatic all-root query is removed. Both independent and inherited resolution use the same lookup, without an extra hardcoded name, category, count or invented parent. A disabled section remains disabled. The original homepage card resolver, category hierarchy, live configuration and data have not changed.

## Verification evidence

- Original delivered root-only ZIP reproduced the real single-child selection failure (14 assertions before the expected mismatch). The same independent test then passed **212 assertions** against the corrected source. This exercises actual authenticated admin selection/save/reopen and storefront HTML in an isolated Laravel/SQLite environment; only Soccer Kits appears when it is the sole inherited choice. Multiple children from different branches, non-sport and grandchild selections, and intentionally selected parent plus child appear exactly as designated. Neither parent nor sibling is inserted automatically. Every displayed card route responds successfully. The Shop by Product cards are unchanged. Hidden, missing and stale manual choices cannot insert an unrelated card. Clearing the independent choice reflects a later homepage save immediately.
- PHP 8.4.27 syntax checks passed on all eight changed PHP files; standalone CategoryDetailShopBySportReuseTest passed.
- No live writes, no user-data alteration, no payment or email, and no dangerous database operations. No new migration or frontend build is needed. This is a source-package fix; not a production deployment.

## Deployment

Preserve the existing .env, APP_KEY, database, uploads and production configuration. Replace updated project code with the archive and run `php artisan optimize:clear`. No new migration and no replacement frontend compilation required.

### Combined focused verification

**41/41 tests passed, 717 assertions** on PHP 8.4.27 (40 project tests plus the independent authenticated selector and rendered-page test). Category Detail Shop by Sport reuse standalone regression passed as well. No unrelated source or compiled asset changes were introduced; the archive integrity check confirms byte-identical homepage template, frontend assets and migrations compared with the preceding delivered ZIP.
Additional unchanged standalone category banner, filter parity/admin and homepage hidden-section checks passed. The unrelated legacy All Products descendant-count static assertion still fails identically as observed in the prior release. No full-project baseline comparison was performed for this narrow correction.

**Fresh-package verification:** 14/14 overlapping tests passed, 481 assertions, including the independent exact-selection real admin save and rendered-page case and the project category/admin regression tests. The separate category detail reuse regression, safe extraction and CRC checks passed.
