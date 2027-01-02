# NextPlay storefront layout update — 2 January 2027

This release is based on the previous verified `NextPlay-Checkout-Navigation-Email-Full.zip` (SHA-256 `29ecc99fbfe1478f451a6d6c88555092611e90f96494e4240dd7a89cf0ed94e6`). No older source or production data was merged. Existing storefront design, checkout, market pricing, cart, referral, email and admin access rules are retained.

## What to configure

Go to **Store → Storefront Settings → Header & Top Bar Settings**. Each form has its own Save button and changes only that section:

- Top header: announcement text, animation, speed, theme color and spacing.
- Utility links and market selector: captions and visibility; the actual markets, currency and payment rules remain managed by the configured market system.
- Main header and search: logo/search visibility, wide and narrow search placeholders, search button.
- Navigation: generated sports/menu labels, visibility and existing menu order. Edit normal menu entries and destinations in Menus, and the sport selection in the existing homepage/category editor.
- Account, wishlist and shopping cart previews: presentation labels, empty states and visibility. Existing routes, authentication and financial data remain authoritative.
- Mobile drawer and mobile contact/socials: independent search and utility captions, visibility, WhatsApp link and configured social profiles.

The old unused Follow us field no longer appears in the editor; its historical stored value is not deleted. Branding, menus and market settings retain their existing editors and permissions.

Go to **Store → Storefront Settings → Footer Settings**. The three section forms edit brand/description/social visibility, ordered navigation columns (add, remove, reorder and choose custom links or an existing menu), and copyright, payment display and legal links. The actual logo, social URLs, payment icons and linked menu contents retain their existing canonical settings. An empty configured menu contributes no starter links. Optional support actions are independently managed; payment lookup is only available when Direct Invoices is enabled. Country flags are editable display-only information, not payment availability or region eligibility.

Go to **Categories → create or edit a category → Category Page Banner → Banner text colors**. Choose separate six-digit hex colors for heading, description and breadcrumb. Clear a field to restore that part's original theme color. The desktop/mobile preview supports the existing banner image and background. For a light photo with dark text, choose **Mobile banner shade → Off (no dark overlay)** to avoid dark-on-dark contrast on mobile; otherwise keep the theme default. Buttons, the desktop image overlay, card layout and category assignment are unchanged.

## Performance and image loading

The supplied 21.18-second screen recording showed mostly regular frame intervals with a visible ~267 ms hold near Your Next Gear and a shorter gap near Find Your Game. Recording cadence alone cannot establish the cause. Local native-scroll playback retained the same section positions and native input behavior. Off-screen banner autoplay and the hidden announcement marquee pause until visible. On a matched synthetic 80-image/12-sport fixture, both banners produced 13 DOM mutations in 6.8 seconds when offscreen before, zero after; they resumed their existing timings when visible. Three paired trials at each 1440 and 390 px preserved ~16.7 ms median and ~16.8 ms p95 frame spacing. Off-screen animations at the end of the scroll fell from 6 to 1 desktop and 16 to 1 mobile; median style recalculations fell from 119 to 79 and 118 to 66 respectively. Isolated slow frames remained; these are local measurements, not production guarantees.

The existing loader is reused for missing homepage campaign, steps, split-panel and preview images and category promotion banners. Native lazy loading/responsive sources are preserved; one intersection observer limits shimmer to visible unresolved images, cached images reveal immediately, errors resolve to existing fallbacks, and reduced-motion settings are respected. No eager full-catalogue image requests were added. Header/footer settings share a transactional scoped merge, and generation-specific finite-TTL cache keys prevent an older delayed reader from repopulating the current generation. No global Redis clearing, changed Redis configuration or queue worker changes.

## Deployment safety

**One new additive migration**: `database/migrations/2027_01_02_104000_add_category_banner_text_colors.php`. It adds nullable per-category fields for the three colors and mobile shade. Existing rows retain the default appearance. A schema downgrade removes only these optional settings; it would discard any newly authored color/shade preferences. Test on local/staging with the existing `.env`, backup database and storage, retain existing uploaded assets, verify the exact source/build, then use the usual approved deployment process with `php artisan migrate --force` after backup. The ZIP contains project source and compiled frontend assets, not runtime logs, private uploads, credentials, dependencies or a database backup. Keep your existing `.env`, public/private uploads and data. No commit, push, live email, payment or production deployment was done.

See `docs/qa/storefront-layout-20270102/QA-summary.md` for measured results and the regression comparison.
