# NextPlay A–Z catalogue directory release

One complete project based on the prior verified category-image and invoice-postcode release. No database migration was added and no deployment performed.

- Existing All categories overview and scoped category pages remain in place. Both existing A–Z navigation links now reach the real global text-only directory at /categories?view=directory; the real A–Z sidebar entry is selected there, and the shared breadcrumb, search, sidebar/quote panel, header/footer and central type/tokens are reused. Two columns on desktop, one below 768px. No image grid/banner or unrelated sort toolbar added to this view.
- The actual storefront tree and published product catalogue determine inclusion and numbers. Explicit pivot assignments are authoritative; legacy products without pivots use deepest assigned category. Stocked parents/sport categories appear when they have actual direct assignments, unstocked and inaccessible branches do not. The existing branch overview/count rules are preserved. Entries are grouped by initial digit/letter, naturally sorted within groups, and link to the actual category product listing. No static category names/counts, no additional endpoint per row. Region change on A–Z retains the current view.
- Existing shared search remains the actual product-catalogue search, not a new directory-only filter. No new currency pricing or checkout behavior was introduced.

## QA
- Fresh Vite build (6 manifest entries, 7 referenced asset files), exact sealed source extracted and checked: route cache, Blade cache and 166 existing migrations passed in isolated SQLite.
- Real Chromium: 12/12 route/viewport scenarios at 1440, 390 and 320px. 68 real displayed entries across 8 groups independently matched synthetic DB assignment/count inventory, including numeric 5 and 6; natural sequence and actual links. Existing sidebar selection, breadcrumb, product search, responsive columns, no horizontal overflow, no uncaught JS errors. Genuine CSRF USD region switch stayed at /categories?view=directory.
- Nine exact baseline/candidate unchanged-page comparisons: all content, link counts, measured geometry and document heights equal; same network request counts. Only intended Browse A–Z overview link target changed.
- Focused Laravel: 20/20, 172 assertions. Included visibility, real count semantics, regional redirect, query budget and existing category/catalogue behavior. 
- Full PHP: {'passed': 1517, 'failure': 39, 'error': 5} → {'passed': 1519, 'failure': 39, 'error': 5}; 2 newly passing cases, no new fail/error identities. Existing failures remain.
- Full JavaScript: {'passed': 112, 'failure': 12} → {'passed': 112, 'failure': 12}; exactly the same inherited 12 failure identities, matched locked Node dependencies on both extractions.
- Synthetic independent test fixtures only; no live payment, actual customer data or published production change.
