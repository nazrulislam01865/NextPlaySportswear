# NextPlay — homepage interactions and Browse Categories controls

Full follow-up to `NextPlay-Homepage-Prototype-Card-Sizes-Full.zip` (SHA-256 `758305dc3b46248e10da08242dbbc82dc3b7dbfd17413595fdcaa16aae4682d6`).

## What changed
1. **Calm hover behavior.** Request a Bulk Quote, Subscribe and Explore Collection no longer move their hit targets or toggle between foreground colors. They share a stationary, subtle central-themed background-only state. Complete Your Kit cards and Get Game Ready's main campaign photo reuse the central subtle image-hover effect. The overlay, content, CTA dimensions, real link/form behavior, focus and reduced-motion behavior remain intact.
2. **Homepage width.** Latest user direction supersedes the prior fixed 1360 CSS px discovery-width instruction. Find Your Game and Shop by Category use the same central page/container width as Your Next Gear and the other body sections, retaining the reference card proportions, image sizing rules, card layout, real selections, lazy images and product prefetch. The wider shared viewport naturally scales the absolute card dimensions.
3. **All Categories / Browse Categories.** The existing CMS and permission-managed picker now expose a separate setting at **Store → Storefront Settings → Browse Categories — Shop by Sport**.
   - Choose automatic real available top-level sports or manual selection; select and order the actual eligible root sports, save. No hardcoded list and no artificial selection cap. Nested sports such as Basketball Fan Jerseys remain inside their real parent, not standalone sport cards.
   - Choose **Use Find Your Game** or clear the independent manual selection to dynamically inherit the current effective homepage sports list, in its order. An enabled nonempty manual selection overrides that fallback and stays independent. Disabled explicitly hides the block. Invalid/hidden/child/non-sport selections are rejected by the existing permission-checked editor. This fallback applies only to All Categories Shop by Sport; it never writes homepage settings or alters Shop by Product.
   - Shop by Product retains actual stocked non-sport **main category cards only** and their eligible direct subcategory links (no artificial four-link truncation or fake self-child). The existing A–Z directory and detail routes are retained. The page’s real hierarchy and catalogue count policy are unchanged.

## Upgrade
Back up project, database and uploads. Preserve the existing `.env`, APP_KEY, database, storage link and uploaded media. Replace full project source and included compiled assets together, then run:
```bash
php artisan optimize:clear
```
Hard-refresh in the browser. There is no new migration or payment configuration change. The new editor uses the existing homepage-sections settings table and existing View/Manage Homepage Sections permissions; nothing is written just by opening its editor.

Previous 7–9 category selection, all selected homepage sports, lightweight 20-product batches and one-ahead idle prefetch remain available. Prior audits describe earlier releases, not new desired absolute geometry. The current independent evidence is in `docs/qa/homepage-controls/`.

## Verification
- Final compiled desktop CTA stationary lower-edge/center traces: previous release lost hover in 37/75 sampled frames with repeated enter/leave; corrected held hover continuously, zero hit loss/position drift, monotonic background change and readable unchanged foreground (minimum measured contrast 4.86). Kit/campaign image zoom 1.025; actual campaign/quote/kit links and synthetic newsletter subscription passed. Touch, keyboard focus and reduced motion checked.
- All ten body section edges match the shared container at six widths; count variants (7–9 categories, 3–10 sports) and long captions passed. Absolute dimensions scale with central project width as requested; both banners and product-card source/geometry remain unchanged.
- Final compiled real authenticated Browse Categories verification passed 8 scenario groups: absent setting, root-only validation, saved individual choices/order including true zero-stock sport, explicit empty inherits home, live changes to home inherited, independent list remains independent, automatic mode preserves dormant choices, homepage empty yields no fake choices and explicit disabled hides. Actual main-category and subcategory routes remain available. No new permissions, schema migration or live changes.
- Final focused PHP run passed 74/74 tests (944 assertions). A full **checkpoint before the last inheritance-only correction** compared previous sealed release 1582/1626 passing cases against checkpoint 1583/1627; same 39 inherited failure identities and 5 error identities. The added case passed. Latest inheritance-only correction was verified separately in final focused tests and actual browser. Final JavaScript suite 118/130, same 12 inherited failure identities as baseline.
- See `STABLE-HOVER-AUDIT.md`, `SHARED-DISCOVERY-ALIGNMENT-AUDIT.md` and `BROWSE-CATEGORIES-CONTROL-AUDIT.md` and accompanying screenshots. No real email/payment/order or production database changes were made.
