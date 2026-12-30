# Shop by Category: seven-to-nine update

Historical test dimensions: the subsequent size correction retains the behavior checked here, while adopting the exact reference discovery width. See DISCOVERY-CARD-SIZE-AUDIT.md for current dimensions.
This verifies the category follow-up to the central-controls release, before the next product-gallery optimisation. The existing prototype's first seven tiles retain their geometry and order; an eighth takes a panoramic row and an eighth/ninth pair divides that row. Mobile uses two columns with the odd last tile spanning both.

- Actual authenticated admin saved and reopened seven, eight and nine catalogue selections; separate guest pages rendered the saved order, real destinations and product counts at 1673, 1440, 390 and 320 pixels (12 scenarios).
- A real reorder of the nine saved items changed the next guest view accordingly.
- The UI prevented a tenth selected item. Bypassing the browser guard with the actual authenticated form produced a validation redirect and an explanatory message; the stored nine rows remained unchanged. The focused JSON request test returned HTTP 422.
- Removing seven selected items through the real confirmed admin actions and saving left exactly the two chosen records. Desktop maintained the 2:1 widths (854 px/427 px at 1440); phone widths were equal, with no fabricated extra cards.
- Automatic selection with zero, one, two or three additional real eligible featured roots yielded 7, 8, 9 and 9 displayed tiles respectively, preserving the editorial seven in order. No third extra, placeholder or duplicated selection.
- Independent geometry checks verified the first seven positions were pixel-identical at each desktop width regardless of additional rows. 7/8/9 photos loaded, and the complete page remained horizontally overflow-free at 320–1673 px.
- Category changes were limited to the homepage discovery service, shared section maximum, admin helper, homepage category Blade/CSS, and their tests/compiled assets. The category pages themselves and existing banners/header/footer and product cards were untouched.

Photos are independent in-viewport Chromium captures of synthetic catalogue records through the real Laravel storefront, not mockups: category-eight-desktop.jpg, category-nine-desktop.jpg, category-eight-mobile.jpg and category-nine-mobile.jpg. No live site, real order, email or customer record was accessed or changed.
