# Browse Categories: Shop by Sport control and root taxonomy

> **Historical (superseded):** The root-only sports policy in this earlier audit is no longer the current requirement. The administrator may intentionally select any reachable category, including nested categories. See `EXACT-ADMIN-SPORTS-SELECTION-AUDIT.md` for the latest verified selection and fallback behavior. The previous QA observations describe that earlier version only.

## Administrator control

Go to **Store → Storefront Settings → Browse Categories — Shop by Sport**. It is independent of Home Page Control. The existing category picker, shared controls, ordered list, validation and Update Section action are reused.

- **Use Find Your Game** is the default. Browse Categories follows the current homepage Find Your Game sport roots in effective order. No independent copy of that list is created merely by opening the editor.
- **Manual selection** lets an administrator choose and order genuine top-level sport categories independently of the homepage. An empty manual selection follows Find Your Game instead of inventing another list. A saved nonempty independent selection overrides the homepage; selecting Use Find Your Game keeps the saved independent choices for later. Existing visibility control can hide the entire sport section.
- Child and unrelated product categories are not offered as sport roots. A child such as Basketball Fan Jerseys remains a real link under Basketball where its public stock permits. Ineligible records are rejected server-side, not merely hidden in the picker.
- Product category cards remain main non-sport roots with the real stocked direct child links beneath them. The prior arbitrary four-term limit and synthetic self-link are gone. Deeper descendants retain their real parent routes. The existing A–Z directory, individual category/product views, visibility and stock rules remain in place.

## Browser verification

The isolated fixture includes a real category tree and test products with visible/hidden roots, true zero-stock sport root, child sport-tagged category, six stocked direct product terms, and a stocked deeper descendant. All checks ran on actual Laravel pages and persisted database records, not on a mocked DOM. Opening the new admin screen with no saved independent row left the row absent and retained the original homepage configuration, even when that legacy selection contained a child and a non-sport entry. The category index only rendered its eligible real root subset, in original order. Basketball's child link was visible, while neither the child nor a hidden root became a separate sport card. The six real stocked direct Apparel links all rendered; the deeper child remained in its own branch.

Eight scenario groups passed in the final compiled application, including real authenticated form saves and guest reloads:

1. With no independent configuration, the actual effective homepage sport list was inherited in its order; the sport-tagged child and unrelated product entry were excluded from root cards but not changed in the homepage database. The directory and details retained their actual links.
2. Saved independent Basketball, Volleyball, Baseball order was displayed exactly, including the genuine zero-stock Volleyball root with its truthful count of zero. Reopening the admin editor preserved the ordered choices.
3. Direct authenticated submissions attempting child, unrelated product, or hidden categories were rejected without changing saved selections.
4. Clearing all independent choices and saving Manual selection inherited the homepage's current valid sport roots; the original homepage configuration, A–Z directory links, and product-detail count were unchanged.
5. A real later homepage admin save to Football, Basketball, Volleyball immediately changed the inherited overview to the same order, without creating a copied override list.
6. An explicit nonempty custom list of Baseball, Basketball remained independent after another real homepage change to Basketball, Football.
7. Switching to Use Find Your Game displayed the new Basketball, Football order, while retaining the dormant custom list.
8. Clearing the homepage's own manual sports yielded no inherited sport cards. Restoring the custom override displayed its saved order; disabling the overview section hid the cards while preserving choices.

No uncaught JavaScript errors occurred. The two actual rendered QA screenshots show [the independent admin selector](admin-browse-sports-control.jpg) and [its ordered public cards](browse-categories-sport-selection.jpg). These screenshots show only isolated synthetic catalogue data. No production category changes, live emails, payments, or orders were made.

## Regression comparison

The exact preceding card-size release completed 1,626 PHP tests (22,385 assertions), and the combined hover/alignment/Browse Categories checkpoint completed 1,627 (22,427 assertions) with identical 39 inherited failures and 5 inherited errors by test identity. No previous test disappeared; the new test passed. This full test checkpoint preceded the final narrow fallback correction, so it is not a claim that the later whole-source version was fully regressed. The final fallback correction was separately rechecked with targeted backend tests and the actual browser scenarios above. 
