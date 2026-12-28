# NextPlay footer: full-color social links and “See more”

This full project is based on **NextPlay-Stripe-Country-Flags-Full.zip**. It keeps the existing header/menu, product filters, checkout and payment settings. No database migration is introduced, and nothing is deployed by this package.

## What changed
- The footer displays the existing Stripe mark, six selected country flags (United Kingdom, United States, Canada, Australia, Germany, France), and then a **See more** link to [Stripe's official availability list](https://stripe.com/global). The link has a descriptive accessible name and safely opens in a new tab. Flags describe where Stripe is available to businesses, not the store's shipping destinations.
- Facebook, LinkedIn and Instagram use self-hosted, full-color brand marks instead of monochrome outlines. Only the mark is visible: no surrounding button borders or background tiles. The 44×44-pixel link hit area and keyboard-only focus cue remain.
- **Admin → Store → Storefront Branding → Footer Social Links**: enter a valid HTTPS profile or company URL for each network, then **Save Branding**. An empty field hides just that icon; supplying the actual LinkedIn address makes the blue “in” mark appear. Nothing needs to be enabled in checkout. No profile address has been guessed or added to your store.

## Applying the change
Use the normal staging/deployment process. Include the three new files in `public/images/social/`, the updated Blade components and rebuilt `public/build/` assets. Keep the existing environment, database, uploaded media and server configuration. If your deployment caches compiled views, refresh the view cache through the normal release procedure.

### Artwork sources
Local assets, not remote embeds or third-party tracking widgets. The underlying brand marks belong to the respective owners.
- [Facebook, 2023 mark](https://commons.wikimedia.org/wiki/File:2023_Facebook_icon.svg) — blue and white.
- [LinkedIn “in” mark](https://commons.wikimedia.org/wiki/File:LinkedIn_icon.svg) — path geometry retained, presented in LinkedIn blue (#0A66C2) and white.
- [Instagram, 2022 mark](https://commons.wikimedia.org/wiki/File:Instagram_logo_2022.svg) — full-color gradient and white camera.

## Local verification
- Production Vite build passed. Focused Laravel suites: 30 passed, 362 assertions.
- Chromium with an isolated Laravel fixture: actual admin login → save all three social URLs → refresh → inspect public footer → clear only LinkedIn → verify only that icon disappears.
- At 1440, 1024, 390 and 320 px: all three local SVGs decode at 28×28 px inside transparent, unbordered 44×44 targets. Keyboard focus remains visible; no horizontal overflow or uncaught page errors. The logo, six flags and trailing link stay in order, and a separately configured PayPal mark survives.
- Complete JavaScript comparison: 86 passed and the same 12 tests failed as in the supplied release; no new failures. Deployment, external profile ownership, physical devices and live payment processing were not tested.
- Verification details and screenshots: `docs/qa/footer-brand-refinement/`.
