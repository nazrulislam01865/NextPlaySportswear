# Shared homepage alignment and category explorer index

The latest design instruction supersedes the preceding fixed-width prototype comparison: Find Your Game and Shop by Category must align to the project's existing content width rather than look narrower than the other homepage sections. Both now use the normal shared site-container without a section-specific width or gutter override. The prototype's media proportions, editorial grid structure, lead-card sizing and responsive caption reservations still apply. All centralized typography, interaction, and card controls remain in use. The seven-to-nine category selection and unlimited sport selection behavior is retained.

## Homepage browser verification

The final compiled Laravel homepage was measured after loading the actual routes, font and stylesheet. All ten section content containers, including the inner Your Next Gear container, had identical horizontal edges at each viewport.

| Viewport (CSS px) | Left edge (px) | Content width (px) | Right edge (px) |
|---:|---:|---:|---:|
| 1673 | 83.656 | 1505.688 | 1589.344 |
| 1440 | 72 | 1296 | 1368 |
| 390 | 16 | 358 | 374 |
| 320 | 16 | 288 | 304 |

Twelve actual Chromium scenarios passed: seven categories/three sports, eight categories/seven sports, and nine categories/ten sports, each at all four widths. The first seven category positions and media dimensions remained unchanged when an eighth or ninth category was selected at the same desktop width; extra sports retained the same three-column card width and mobile swipe rail behavior. There was no horizontal page overflow or lost real link. The prior fixed 1360px absolute sizing is deliberately not the current target.

[Actual desktop alignment across Shop by Category and Your Next Gear](shared-discovery-to-gear-edges.jpg)

## Shop by Product index

The existing category explorer keeps its horizontally arranged product-family cards, actual category media, centrally styled title, dot-separated child links and View all action. It now shows every eligible direct child provided by the existing public stocked catalogue policy, not an arbitrary four-link preview. A directly stocked main category without an eligible direct child contains no fabricated link to itself in its child list. Hidden, draft, unstocked and ineligible descendants remain excluded by the existing policy. A deeper descendant is navigable through its actual direct parent rather than promoted into a new root card. A–Z and individual category pages retain their existing structure and policy.

On the actual category index, an isolated main category with thirteen stocked public direct children displayed all thirteen links in selection/taxonomy order at 1673, 1440, 390 and 320 CSS pixels. The unusually long thirteenth name wrapped within the card. No term had a clipped line or caused page overflow. A stocked root without eligible children had no empty terms paragraph or fake self-link; the test's hidden/draft/unstocked roots/children were not promoted into the index. The thirteenth link navigated to its actual HTTP 200 category page. The A–Z view remained a directory rather than the product-card index. No uncaught browser error occurred.

[Desktop card with all 13 real term links](explorer-13-real-subcategory-links-1673.jpg) · [Mobile card with all 13 real term links](explorer-13-real-subcategory-links-390.jpg)

All records used for these QA scenarios were isolated test catalog data, not production categories or customers. No demonstration card, fabricated child record, or test fixture is shipped as storefront data. No live payment, order, or email was submitted.
