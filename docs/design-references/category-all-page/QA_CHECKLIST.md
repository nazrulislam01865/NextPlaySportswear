# QA checklist — All Categories page

## Desktop visual review

Use the same browser zoom/device scale for both screenshots. Compare `/categories` to `01-all-categories-target.png`.

- [ ] Breadcrumb, H1, subtitle, search field and popular links align with the reference.
- [ ] Intro divider has the same width and vertical position.
- [ ] Sidebar width, vertical divider, active item, section labels, item spacing, counts and team quote/help block match.
- [ ] Sport section heading/subtitle, number of columns, landscape image ratio, image crop, darkening, overlay title and compact link rows match.
- [ ] Product section heading/subtitle and Browse A–Z alignment match.
- [ ] Horizontal product cards have left square thumbnails, right-side text, muted category terms, view-all links and correct spacing.
- [ ] All active product-root cards are rendered in configured sort order.
- [ ] Bottom CTA panel proportions, tint, text positions and button match.
- [ ] Shared header/nav/footer remain visually identical to before the change.
- [ ] Card border radius is exactly the shared `var(--np-card-radius)` token (currently 5px).
- [ ] Font family and sizes come from central storefront tokens.

## Functional review

- [ ] Search submits to the intended existing route and returns useful results.
- [ ] Popular Basketball/Jerseys/Caps links work.
- [ ] Sport links and subcategory links lead to the correct category detail page.
- [ ] Product root/category links lead to correct category detail pages.
- [ ] A–Z link reaches a real directory anchor or existing directory route.
- [ ] All counts correspond to the live visible category hierarchy; they are not hard-coded.
- [ ] No inactive, hidden or zero-product branch is shown.
- [ ] Request a quote opens the existing quote request route.

## Responsive/accessibility review

- [ ] Tablet: sidebar/content remain balanced and text does not wrap awkwardly.
- [ ] Mobile: sidebar becomes usable navigation; content is one column; search and CTA stack.
- [ ] No horizontal page overflow at 320px, 375px, 390px, 768px, 1024px, 1366px and 1440px.
- [ ] Keyboard tab order is logical; focus is visible; all actions are real links or form controls.
- [ ] Images have meaningful alt text; input has an accessible label.
- [ ] Color contrast and line-height remain readable.

## Regression review

- [ ] `StorefrontCategoryTest` passes after intentional updates to index-page assertions.
- [ ] `CategoryDetailShopBySportReuseTest` passes.
- [ ] `NextPlayCategoryCardTypographyTest` passes.
- [ ] `NextPlayCategoryFilterStylePreservationTest` passes.
- [ ] `npm run build` passes.
- [ ] `git diff --check` passes.
- [ ] Diff confirms no shared header/footer, global typography tokens, detail page, product page, admin page or schema changes.
