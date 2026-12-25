# Shop by Sport collection order — QA
- Sports Uniforms first; Fan & Event Gear second. Other visible collection roots keep their relative order.
- One shared navigation projection for desktop and mobile; no catalog/database mutation, no category links or child ordering changed.
- The previous compiled CSS/JS is unchanged, including image alignment, shimmer, and hover transition.
- PHP: 11 tests passed, 237 assertions. JavaScript: 15 tests passed.
- Actual Laravel/Chromium: 40 checks passed (desktop 1440 and 981; mobile 390; reduced-motion), including the reversed input order, links, image ratios, alignment, delayed/failed image loading, click/toggle and drilldown. Evidence: docs/qa/menu-collection-order. Synthetic catalog only; live not deployed.
- No build needed for this PHP/Blade-only correction. No migration. Preserve live environment, data and user uploads.
