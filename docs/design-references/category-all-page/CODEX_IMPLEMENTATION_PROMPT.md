# Codex task — rebuild the NextPlay All Categories page to the supplied design

Read `AGENTS.md` first, then read `docs/design-references/category-all-page/DESIGN_SPEC.md` and inspect all three PNG references in that folder. The only pixel-design target for this task is `01-all-categories-target.png`.

## Goal

Redesign the existing storefront All Categories page at `GET /categories` (`categories.index`) so the page body matches the supplied target screenshot as closely as possible. This is an implementation task, not a design exploration. Do not reinterpret, modernize, simplify, or add new UI. Do not change any design detail from the target. The existing shared header and footer are explicitly excluded from the redesign and must remain unchanged.

## Non-negotiable scope boundary

- Change only the `/categories` page body and the minimum page-specific data/CSS/tests needed to support it.
- Keep the existing `<x-layouts.storefront :seo="$seo" :structured-data="$structuredData">` wrapper.
- Do not edit `resources/views/components/layouts/storefront.blade.php`, shared header/footer components, shared navigation, global header/footer CSS, or shared layout dimensions.
- Do not change `/categories/{slug}` detail pages, product detail/listing pages, homepage category cards, catalog filtering UI, admin category management, database schema, product/category data, or any unrelated feature.
- No new framework, dependency, design-system token set, or mock/demo data.
- Do not add a second header or footer inside this page.
- Avoid global CSS selectors. Every new selector must be scoped under a dedicated page root such as `.np-category-explorer-page`.

## First: inspect before editing

Inspect at least:

- `AGENTS.md`
- `routes/web.php` (the existing category index/detail routes and named quote/search routes)
- `app/Http/Controllers/Storefront/CategoryController.php`
- `app/Services/Storefront/CategoryCatalogService.php`
- `app/Services/Storefront/ShopBySportService.php`
- `resources/views/storefront/categories/index.blade.php`
- `resources/views/storefront/categories/show.blade.php` only as context, not a target for changes
- `resources/views/components/storefront/category-card.blade.php`
- `resources/views/components/storefront/sport-index-card.blade.php`
- `resources/css/storefront.css`
- `resources/css/storefront-theme.css`
- `resources/css/storefront-typography.css`
- `resources/css/surface-tokens.css`
- `resources/css/storefront-surfaces.css`
- `public/css/storefront-typography.css` only to understand that it is generated
- `deploy/build-storefront-typography.py`
- `tests/Feature/StorefrontCategoryTest.php`
- `tests/Regression/CategoryDetailShopBySportReuseTest.php`
- `tests/Regression/NextPlayCategoryCardTypographyTest.php`

Read the exact current implementation and test assertions before deciding which files need changes. Preserve existing named routes, query semantics, active/visible category rules, page SEO metadata, JSON-LD, and real category image sources.

## Central design system — mandatory

The user explicitly requires the same font family, font sizes, text hierarchy and card corner radius as the central storefront design. Do not create a separate design system.

- Font: `var(--nps-font)` / `var(--np-font-ui)`; the local Expose variable font is loaded by the existing layout through `<x-storefront.font-assets />`.
- Heading/body/menu/caption sizes: `--nps-h1`, `--nps-h2`, `--nps-body`, `--nps-menu`, `--nps-small`, `--nps-caption`, `--nps-eyebrow`.
- Category-specific compact roles: `--nps-category-card-title`, `--nps-category-card-count`, `--nps-category-card-description`, `--nps-category-card-link`.
- Card corner radius: `var(--np-card-radius)` (currently 5px from `resources/css/surface-tokens.css`).
- Reuse existing semantic color tokens including `--nps-navy`, `--nps-muted`, `--nps-border`, `--nps-soft`, `--nps-link`, and `--nps-orange` as appropriate.
- Do not hard-code a replacement font stack, unrelated `px` font sizes, or a parallel type scale. Do not modify global theme tokens to force this page to fit. Do not use `.np-square-card` for the new horizontal cards; its contract intentionally makes some reusable media cards square-cornered. Explicitly use `var(--np-card-radius)` for each new page card surface if the shared surface rule does not catch it.
- Do not hand-edit generated `public/css/storefront-typography.css`. If a source typography change is truly unavoidable, update only the source and run `python3 deploy/build-storefront-typography.py`; explain why a global change is necessary. Prefer a page-scoped CSS file/import or a clearly isolated scoped section in the appropriate source file.

## Required target layout and content

Follow `DESIGN_SPEC.md` and `01-all-categories-target.png` closely. Implement all visible elements, not just the card grid:

1. Breadcrumb `Home / Categories`.
2. Page title `Browse categories` and subtitle `Browse by sport or find the products you need.`
3. Right-aligned search field with exact placeholder `Search jerseys, caps, towels...` and `Popular:` links `Basketball`, `Jerseys`, `Caps`.
4. Thin horizontal divider below the intro.
5. Desktop two-column browsing area: complete left sidebar with Browse categories / active All categories, Shop by Sport, Shop by Product, Find a Category / A–Z directory with dynamic counts, and the Ordering for a team? helper block. Keep the vertical divider.
6. Main Shop by sport heading/subheading and three landscape image-led sport cards (when three active sports exist), each including sport name on image, real category child links in compact rows, and the view-all link/count treatment from the screenshot.
7. Shop by product heading/subheading and Browse A–Z link. Two-column horizontal category cards with thumbnail left and title, muted child/product-type terms, and orange underlined view-all link/count to the right. Preserve catalog order and render all actual active product-root categories, not only the eight example labels in the screenshot.
8. Bottom pale blue-grey quote CTA with exact text and a Request a quote action wired to the existing `quote.request` named route.

Do not omit the sidebar helper, popular search links, sport subcategory rows, product-card metadata lines, Browse A–Z, or bottom quote CTA. Match the screenshot's relative width, columns, gaps, border positions, card dimensions, image-to-text proportions, line heights, alignments, and vertical rhythm.

## Data and implementation requirements

- Reuse `$sports` from `ShopBySportService` and existing catalog data/services. Inspect the real category tree and data shapes before designing the view model.
- Use actual category/sport records, thumbnails, alt text, named URLs, sort order, and published product/category counts. Screenshot labels/counts are not data fixtures.
- Create a small, well-typed view model in the existing catalog service or a dedicated focused service if existing arrays do not provide enough data. Keep the controller thin; do not put tree-building, SQL or repeated filtering logic in Blade.
- Do not run a query per card. Prefer eager loading / aggregate counts or reuse existing catalog methods and cached count behavior. Avoid N+1 access to parents, children, images or products.
- Counts in the sidebar must count the appropriate category hierarchy entries, not confuse category-node counts with product counts. Visible product-count labels must use the count semantics already implemented by catalog services.
- Keep visibility and active status constraints enforced by existing scopes. Do not show hidden children, inactive categories or categories with no active/published products.
- Make all sidebar/category links navigate to valid existing named routes or valid section anchors. Do not invent route names. If A–Z behavior does not already exist, make its link scroll to the product category directory section and ensure the destination exists.
- Search must be functional. Inspect existing product/catalog search behavior and route semantics first. Reuse an existing endpoint/query flow; do not build an unbounded client-side catalog duplicate. Popular links must lead to valid matching categories or a valid search results URL.
- Preserve current controller SEO and structured data unless a test identifies a real issue; do not change the canonical route.

## Responsive behavior

The screenshot is desktop-first. Match desktop composition first. Also implement a faithful responsive adaptation:

- On tablet, reduce content width/gaps without collapsing the layout awkwardly; keep cards readable.
- On mobile, the sidebar becomes accessible navigation or a compact disclosure above content. Do not leave a narrow fixed sidebar beside a tiny content column.
- Product cards become a single column and keep thumbnail/title hierarchy; sport cards stack or use a controlled horizontal overflow pattern only if appropriate and accessible.
- Search and popular links stack naturally; CTA text/button stack. No horizontal page overflow, clipped focus rings, hidden links, or unreadable text.
- Use semantic landmarks, heading levels, actual anchors/forms, focus-visible styles, and accessible input labels.

## Implementation sequence

1. Report current branch and `git status --short`. Do not discard, reset, stash, overwrite, or stage unrelated user changes. If the working tree has pre-existing changes, preserve them and work around them.
2. Inspect target references and listed source files. Write a concise implementation checklist in working notes before editing.
3. Build/extend catalog view data safely and efficiently. Add tests for the data structure and category visibility/count behavior where appropriate.
4. Rewrite only `resources/views/storefront/categories/index.blade.php` for the target page body, retaining the existing layout wrapper and SEO/structured-data inputs.
5. Add page-scoped styles. Prefer an isolated stylesheet imported through `resources/css/storefront.css` or a clearly scoped section in an existing relevant stylesheet. Do not change header/footer styles or global type tokens.
6. Add/adjust focused feature/regression tests. Update old assertions only when the target design intentionally replaces the old `/categories` UI, and retain assertions for route/data behavior.
7. Run relevant Laravel tests, typography checks, and build commands. Capture browser screenshots at desktop and mobile sizes if browser tooling is available. Compare desktop output directly with `01-all-categories-target.png`; correct visual mismatches before finishing.
8. Review `git diff --check` and the full diff. Confirm no header/footer, category detail page, global typography, unrelated route, model schema, or admin code changed.

## Verification commands

Use project-supported commands and report if a dependency/environment is missing. At minimum run focused tests, for example:

```bash
php artisan test --filter=StorefrontCategoryTest
php artisan test --filter=CategoryDetailShopBySportReuseTest
php artisan test --filter=NextPlayCategoryCardTypographyTest
php artisan test --filter=NextPlayCategoryFilterStylePreservationTest
python3 deploy/build-storefront-typography.py   # only if typography source changed
npm run build
git diff --check
git status --short
```

Also run the repository's `deploy/audit-web-typography.cjs` or documented equivalent if its required runtime is available. Do not claim tests/build passed unless the command actually completed successfully.

## Acceptance criteria — all required

- [ ] `/categories` closely matches `01-all-categories-target.png` across every visible section and UI detail listed above.
- [ ] Existing shared header, announcement strip, nav and footer are unchanged.
- [ ] `/categories/{slug}` detail pages are unchanged.
- [ ] Main title, section headings, body, sidebar, cards, links, counts and buttons use centralized Expose font and central semantic type tokens.
- [ ] All redesigned card surfaces have the shared 5px `var(--np-card-radius)` geometry, consistent with central storefront cards.
- [ ] No new font family, arbitrary global typography, new brand palette or arbitrary card radius is introduced.
- [ ] All visible categories/sports, category counts, product counts, names, images and URLs are data-driven and respect visibility/published rules.
- [ ] Search, popular links, category navigation, A–Z link and quote CTA work.
- [ ] No N+1 queries or per-card database loops are introduced.
- [ ] Desktop, tablet and mobile layouts are usable and accessible without horizontal overflow.
- [ ] Relevant tests and Vite build pass, or every blocker is stated precisely.
- [ ] Final diff contains only the intended page, its minimal data/service, scoped styling, tests and reference docs.

## Final response from Codex

When done, provide:

1. Files changed and why.
2. How catalog data/counts/search/navigation work.
3. Confirmation that shared header/footer and category detail pages were not touched.
4. Tests/builds run with actual pass/fail results.
5. Any remaining screenshot differences or environment blockers.
