# NextPlay — text-only collection headings, smooth menu entrance, photo loading

This follow-up uses the previously delivered NextPlay-Shop-by-Sport-Menu-Stability-Full.zip, preserving its grouped categories, links, hover intent, keyboard controls, sticky header and mobile drawer. No category data, product, payment, database or production settings were changed.

- Shop by Sport collection headings (e.g. Fan & Event Gear and Sports Uniforms) are now text-only on desktop and in the mobile collection row. The family cards below them retain their own images and links. Other menus retain their category images. Actual hierarchy comes from the catalog, not hardcoded labels.
- A 180 ms content fade/4 px settle animates the desktop hover entrance without changing the stable outer panel hit area. Keyboard focus and reduced-motion mode disable the animation. The existing mouse intent, click-confirm, sibling switch, close and sticky logic is preserved.
- Menu photographs opt in to the same product/category image shimmer and fade already used by the storefront. A pending photo has a bounded visible frame; mobile uses its existing 53 × 42 thumbnail geometry. Cached images do not wait. Failed menu photos clear the loader and keep their configured icon fallback (or become text-only); they never substitute a generic product image. Categories without source artwork never show an indefinite loader.
- The previous build was rebuilt with the exact npm lockfile. The existing missing Expose font-file warning from the source-only archive remains unrelated; no font substitution or unrelated design change was made.

## QA
- Laravel: 11 focused header/navigation/presentation/data/scale tests, 234 assertions, all passed on isolated SQLite.
- JavaScript: 14 focused entrance, loader, header geometry, sticky and disclosure intent tests, all passed.
- Browser: real Laravel storefront, 31/31 checks at 1440, 981 and 390 px, including reduced-motion. Actual delayed photo requests showed the existing shimmer then revealed the photo; synthetic failed photo did not leave a loader or substitute generic artwork. Heading thumbnails are absent; family thumbnails/links retained, first click confirms hover and second dismisses, mobile drill-down works, no uncaught browser exceptions.
- Vite production build completed and manifest paths checked.
- See docs/qa/menu-heading-loader for evidence. The data and photo assignments are synthetic QA fixtures using the existing project artwork, not a production catalog or deployment. The original 37 inherited PHP failures and 11 frontend failures were not rerun in this small follow-up; previous full regression results remain in the prior QA report.

## Installation
Overlay this complete supplied-source ZIP into your existing project. Preserve .env, existing public storage/media, database, uploads and local Git state. Do not delete the current project or use rsync --delete. The archive includes updated compiled assets. No new migrations. Clear Laravel's local compiled view/cache as appropriate and hard-refresh in your browser. No live deployment was done.
