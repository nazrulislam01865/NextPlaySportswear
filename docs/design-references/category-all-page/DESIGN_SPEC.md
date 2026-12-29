# NextPlay — All Categories Page Design Specification

## Authority and scope

- **Primary visual source:** `01-all-categories-target.png`. This is the required target for the `/categories` page body.
- `02-performance-apparel-detail-context.png` and `03-basketball-detail-context.png` are supporting storefront context only. They are not alternate layouts for the All Categories page.
- The live reference prototype is: <https://nextplay-category-explorer.md-islam-aminul.chatgpt.site/>.
- Reproduce the primary screenshot's page composition, information hierarchy, spacing, colors, text, card layout, image placement, borders, and interactions as closely as the existing application and real catalog data allow.
- The storefront **header, top announcement bar, navigation, footer, and shared layout must remain exactly as they are**. Do not reproduce or replace those parts from the reference screenshot. The redesign starts inside the existing page slot / `<main>` content and ends before the existing shared footer.

## Page anatomy — top to bottom

1. **Breadcrumb and page introduction**
   - Breadcrumb: `Home / Categories`.
   - Main title: `Browse categories`.
   - Supporting text: `Browse by sport or find the products you need.`
   - A search input is aligned to the right of the title block on desktop. Placeholder: `Search jerseys, caps, towels...`.
   - Under the search input, show the compact `Popular:` links: `Basketball`, `Jerseys`, `Caps`.
   - A thin horizontal divider separates the page intro from the main browsing area.

2. **Two-column browse area**
   - Desktop: a narrow left sidebar and a larger content column. A vertical divider separates them.
   - The sidebar remains visually aligned with the top of the content. On smaller screens it must collapse into a clean, accessible mobile navigation/filter treatment without horizontal page overflow.
   - Sidebar content order:
     - `Browse categories`
     - `All categories` (active state)
     - `SHOP BY SPORT`, followed by each available sport and its category count.
     - `SHOP BY PRODUCT`, followed by each product root category and its category count.
     - `FIND A CATEGORY`
     - `A–Z directory` and the total category count.
     - A subtle divider and the help block: `Ordering for a team?` plus `Get a quote for custom kits and larger orders.`
   - Sidebar counts must be calculated from live catalog/category data. Do not hard-code screenshot counts.

3. **Shop by sport**
   - Heading `Shop by sport`; subtitle `Choose your game. Find everything your team needs.`
   - Render available sports as a desktop row of three image-led cards when three sports are present, matching the screenshot's proportions.
   - Each sport card contains a wide landscape image, a dark image treatment sufficient for readable white title text, and the sport title over the image near its lower edge.
   - Under the image, show the sport's relevant child-category links as compact separated rows, followed by the orange underlined `View all ...` link and live category count.
   - The card is a single coherent visual surface with the same rounded corner treatment as other storefront cards. Do not turn it into the existing square/1:1 sport tile if that conflicts with the target screenshot.

4. **Shop by product**
   - Heading `Shop by product`; supporting line `Browse uniforms, apparel, and accessories by product type.`
   - Place the `Browse A–Z` text link on the right side of the section heading row on desktop.
   - Render product-root categories in a two-column grid on desktop, in configured catalog sort order.
   - Each product card is a horizontal media/content row: square thumbnail on the left; on the right, root category title, muted compact line of example/subcategory labels separated by centered dots, and orange underlined `View all categories (N)` link.
   - Preserve natural image crop and intended proportions. Do not use the old large square category-card layout for this section.
   - Cards shown in the screenshot include Sports Uniforms, Performance Apparel, Headwear, Accessories, Bags, Drinkware, Fan & Event Gear, and Promotional Products. These are visual examples; render actual active/visible categories from the database rather than hard-coding a fixed array.

5. **Bottom quote/help CTA**
   - Full-width pale blue-grey panel above the footer.
   - Left: `Need help finding the right kit?` and `Tell us what your team needs and we'll help you choose.`
   - Right: orange `Request a quote` button linking to the existing named quote route.
   - On mobile, stack the text and button cleanly while preserving content and alignment intent.

## Visual language

- White page background; dark navy headings and primary text; restrained slate/blue-grey borders and muted supporting text; orange accent for active navigation, small arrows, links and CTA.
- Compact, information-dense catalog navigation. Keep whitespace, separators, card proportions and hierarchy close to `01-all-categories-target.png`.
- Use the existing site container and central brand palette. Do not introduce new brand colors, gradients, shadows, or a decorative style not supported by the reference.
- Borders are thin and subtle. Use established border/color tokens where available.
- All card corners should match the site's shared card geometry: **`var(--np-card-radius)`**, currently defined centrally as **5px** in `resources/css/surface-tokens.css`. Do not use arbitrary Tailwind `rounded-xl`/`rounded-2xl` values, and do not use `.np-square-card` on the new target cards because that class intentionally enforces square corners in another component contract.

## Centralized typography — mandatory

Use the existing shared storefront design system. Do not create a new page font system.

- Font family: `var(--nps-font)` → `var(--np-font-ui)` → `"Expose", "Segoe UI", sans-serif`. The actual local variable font is loaded by `x-storefront.font-assets` from `public/fonts/expose/Expose-Variable.woff2`.
- Main title: `var(--nps-h1)` / existing `.nps-type-h1` contract.
- Section titles: `var(--nps-h2)` / existing `.nps-type-h2` contract where they match the reference hierarchy.
- Standard copy: `var(--nps-body)` and `var(--nps-body-line-height)`.
- Navigation and compact labels: use existing `--nps-menu`, `--nps-small`, `--nps-caption`, and `--nps-eyebrow` tokens by semantic role.
- Card title/count/description/link roles: reuse `--nps-category-card-title`, `--nps-category-card-count`, `--nps-category-card-description`, and `--nps-category-card-link` where those semantic roles match. If the redesigned horizontal category cards require a slightly different role, define a scoped alias to the nearest existing central token; do not enter a competing font-size scale.
- Do not edit `resources/css/storefront-theme.css` just to tune this page. Do not hand-edit generated `public/css/storefront-typography.css`; if central typography source files genuinely need changes, use the repository build script and only with explicit reason. This task should normally need no global token changes.

## Functional/accessibility requirements

- All category and sport cards/links must use real current catalog records and existing named routes.
- Search and popular links must work. Reuse existing search behavior/routes where possible; do not leave decorative controls that do nothing.
- Keep active/visible storefront category rules, published-product counts, sort order, and market visibility rules. Do not show hidden, inactive, or zero-product categories merely to fill the screenshot.
- Do not hard-code counts, category names, category URLs, or category images in Blade/CSS/JavaScript.
- Preserve keyboard navigation, visible focus states, meaningful accessible names, semantic headings, and mobile usability.
- Images should use current category/sport thumbnail sources and alt text; do not substitute random external image URLs.
- Do not introduce a new frontend framework or dependency.
