# NextPlay — header, social links, and responsive filters

## Scope and source

Based on the exact supplied `NextPlay-Mobile-Header-Scroll-Full(1).zip`, SHA-256
`2d12a9dc9a1facbbc393326e577ea675c41c67c6c682b9ccdc3e7a0235837dd1`.
This retains the previous mobile-header scroll fix; the production storefront JavaScript is byte-identical to the supplied ZIP. No catalogue/product data was modified.

### 1. Navigation
- The normal existing category browsing slot now retains its direct **All Categories** link to `/categories` alongside the sports/category mega menus. **Bulk Quote** opens `/bulk-quote` directly in the centered navigation and mobile drawer.
- Both are regular navigation items, not quote CTA panels; no new public routes, category duplication, or mega-menu behavior changes. Sports Uniforms remains before Fan & Event Gear, category thumbnails remain left-aligned with loading placeholders.
- Existing merchant labels, target and activation are respected; equivalent configured aliases are deduplicated. The prior default rows already exist; if a deliberately customized menu has removed either entry, add the named routes `categories.index` and `quote.request` in the existing menu editor rather than reseeding production.

### 2. Footer social media
- Open **Admin → Store → Storefront Branding → Footer Social Links**. Enter Facebook, LinkedIn and Instagram profile/company HTTPS URLs; save branding.
- Accessible social icons appear below the brand logo and description. Blank fields hide individual icons; clearing all three hides the row. The known existing Facebook/Instagram config values are initial fallbacks until saved. LinkedIn is blank until an administrator provides the real URL; no placeholder profile is fabricated.
- Uses existing settings JSON persistence with normal branding management permission, safe platform-specific HTTPS validation, cache invalidation and no database migration. Header/contact social configuration and FlowTrack logo publication remain separate.

### 3. Filter sidebar and drawer
- Shared catalog rail has a fluid width between 208px and 272px at tested desktop widths (previously 336px). Controls use the established size tokens: desktop 36–40px, wide touch targets 44px. Labels, category disclosure and swatches fit their track.
- All Products, category and Sale pages keep their product cards, search, price/facet filters, automatic reload and Clear behavior. At smaller widths the existing filter drawer remains available.
- Category pages now use the same accessible filter drawer as All Products and Sale, so Close is not covered by the sticky header. Focus trapping, Escape, scroll and resize close work as intended.

## Updating an existing project

No new database migration. Preserve the actual environment, existing database and uploaded media; do not run destructive migrations, reseed, or overwrite live storage. Locked dependencies and matching built Vite files are included as source/compiled assets (not vendor/node_modules). From the existing project, use its usual deployment merge workflow, then `php artisan optimize:clear` and hard refresh. If building locally, use `npm ci` and `npm run build` from the same source revision. A new local copy needs its own environment configuration and installed dependencies.

## QA

All testing used the supplied baseline and isolated synthetic database; no external provider calls, no production changes or deployment.

Evidence JSON and sanitized synthetic screenshots: `docs/qa/navigation-footer-filters-dec28/`.

- 22/22 focused header Laravel tests, 290 assertions.
- 31/31 focused footer+branding+header tests, 292 assertions; expanded neighboring footer group 39/39.
- Matched broader catalog/navigation PHP: 34/36 passed versus 31/33 input, identical two inherited failures.
- Matched full Node suite after both baseline and candidate rebuild: 86/98 passed, identical twelve inherited failure identities.
- Standalone source checks: 15/21 passed on both, identical inherited failure logs; two separate legacy PHPUnit regression failures unchanged.
- Actual header/browser checks at 320/390/1024/1100/1440: both destination pages HTTP 200, one row at desktop widths, existing sports order/loading retained, no overflow or uncaught errors.
- 42 measured before/after catalogue page observations at seven desktop/touch/tablet/phone configurations. At 1024px, the filter rail reduces 336→208px, grid grows 570→698px, and card width increases 182→225px. All tested drawers close correctly; six additional interactive checks passed, including actual category facet application, Clear, Escape and focus return.
- Inherited test failures are preserved, not a clean full-suite/production launch sign-off.
- Real admin save and reload plus guest footer checks passed at 1440, 768, 390 and 320px: three 44×44 icons (20px SVGs), visible keyboard focus, configured links open safely in a new tab, explicit blank hides LinkedIn, no overflow or JavaScript errors.
- Combined final browser suite: 134/134 checks at 1440, 1024, 810, 390 pixels, including real admin save, persistent settings, unsafe URL rejection on the correct branding form and explicit blank/hide. The old admin notifications poll could overwrite the previous URL; the request now redirects validation back to the branding form. Dedicated final HTTP footer tests: 6/6, 144 assertions. Four known missing category-hero storage-image requests returned 403 in the synthetic local setup because actual uploaded storage was excluded from the supplied ZIP; preserve your existing uploads.
- Final Vite manifest SHA-256: `ea4b7d521f16889efb41ea97a306dc87bf31b82b1f5f9054afb83ea4c7eef105`.
