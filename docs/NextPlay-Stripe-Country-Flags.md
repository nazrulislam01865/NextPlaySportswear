# NextPlay — Stripe country flags

This full release includes the previously delivered menu accent and order changes, footer social controls, responsive filters and mobile header fix.

- Existing Stripe wordmark/custom payment icon remains visible.
- The footer shows a compact, responsive list of six selected Stripe-supported business locations: United Kingdom, United States, Canada, Australia, Germany and France. The UK comes first.
- Local vector flag icons include accessible country names. The Stripe availability caption opens Stripe's official complete list: https://stripe.com/global (verified 28 December 2026).
- The information concerns Stripe's business-country availability, not a promise about NextPlay shipping, billing eligibility, accepted cards or opening a Stripe account from a given country.
- Flags use the existing active/show-in-footer settings and disappear when Stripe is hidden or inactive. Existing alternate configured payment marks and uploader-supplied assets are retained. The actual gateway, checkout, currency, shipping configuration, and database are unchanged.
- No new migration, dependencies, production payment requests or deployment. Preserve the production environment and uploaded media when merging the full package into the existing project, then clear caches and hard refresh.

QA: locked dependency Vite build completed; 34/34 targeted Laravel tests passed (542 assertions). Full Node suite matched the previous release exactly (86/98 passed, 12 inherited failures, no new identities). 
Actual Laravel/Chromium browser checks passed at 1440, 1024, 390 and 320 pixels; visible/correct UK-first flag labels, preserved Stripe mark, working official source link, no overflow or uncaught JS. Real category reader confirmed existing PayPal mark remained when Stripe was hidden/inactive. No real payment provider calls; physical phones were not tested.
Final Vite manifest SHA-256 50563d46941c92ad186652b9d2a7a81854d6e4b5c1ca8b7518112a69e5a43571.
