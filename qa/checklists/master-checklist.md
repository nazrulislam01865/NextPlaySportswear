# Master QA checklist

Prepared from the project source on 2026-12-31. Routes come from `routes/web.php` and `routes/api.php`. If this file and the source disagree, the source is right: note the difference in the report.

- `[S]` is part of the smoke run.
- `[R]` is read-only.
- `[A:category]` changes state and needs that approval (see `approval_categories` in `qa/config/project.json`). Without it, record the check as blocked.
- Check IDs are the module code plus the number, such as `HOME-3`.
- "Read-only" still includes the automatic page-load writes listed in `project.json`.

On **every** page: HTTP status, console errors, failed requests, broken images, horizontal overflow, page title, and one visible main heading.

## HOME: Homepage

Routes: `/`, `/home/gear`, `/home/category-preview/{slug}`, `/homepage/latest-products`.
Source: `HomeController`, `app/Services/Storefront/{HomePageService,HomepageSectionService,HomepageDiscoveryService,HomepageSliderService}.php`, `resources/views/storefront/home.blade.php`, `resources/js/homepage/`.

1. [S][R] Page loads and every section renders after scrolling to the bottom.
2. [S][R] Hero slides show their images, and text stays readable on each slide, including when an image is missing.
3. [R] Slider arrows, indicators and automatic movement work; keyboard focus is visible.
4. [R] Sport and category tiles link to the matching page.
5. [R] Gear tabs (Featured, New Arrivals, Best Sellers) show the right products; "Show more" adds products without duplicates.
6. [R] Product cards show image, name, SKU, price in the selected market, and a working link.
7. [R] FAQ items open and close by mouse and keyboard.
8. [A:forms] Newsletter form validates, and shows success and duplicate-address messages.

## NAV: Header, footer and mega menu

Source: `NavigationService`, `HeaderTopbarService`, `FooterSocialLinksService`, `resources/views/components/storefront/{header,footer,topbar}.blade.php`, `resources/js/nav-*.js`.

1. [S][R] Logo, search, account, wishlist and cart controls are present and go to the right place.
2. [S][R] Each top-level menu opens; its links resolve without a 404.
3. [R] Mega menu opens on hover and keyboard, closes on Escape and on leaving, and is not clipped.
4. [R] Menu wraps cleanly at 1024 to 1280px, and the sticky header does not cover content.
5. [R] Mobile drawer opens, nests, goes back and closes; the page behind does not scroll.
6. [R] Search suggestions appear, match the query, handle no results, and survive characters such as `<` and `'`.
7. [R] Footer links resolve; the old short URLs (`/about`, `/faq`, `/returns`) redirect.
8. [R] Placeholder or internal labels, such as "Uncategorized", do not appear in the menu.

## CAT: Product categories

Routes: `/categories`, `/categories/{slug}`, `/category/{slug}`.
Source: `CategoryController`, `CategoryCatalogService`, `CategoryTreeService`, `CategoryProductCountService`.

1. [S][R] Directory loads, and a parent and a leaf category open.
2. [R] Shown product counts match the listing totals, including child categories.
3. [R] Breadcrumbs match the hierarchy and link correctly.
4. [R] Empty category shows a useful message.
5. [R] Unknown slug returns the storefront 404 page.
6. [R] Banner, description and FAQ content belong to that category.

## PLP: Product listing and filtering

Routes: `/products`, `/sale`, `/products/search-suggestions`.
Source: `ProductController`, `ProductCatalogService`, `PersonalizationFieldFacets`.

1. [S][R] Listing loads with products, total and pagination.
2. [S][R] One filter narrows the results, and clearing it restores them.
3. [R] Combined filters give the right results and stay in the URL after reload, back and forward.
4. [R] Each sort order is correct, checked against displayed prices.
5. [R] Pagination has no repeats or gaps and keeps the filters.
6. [R] Search handles no results, very long text and special characters.
7. [R] Out-of-range page and invalid filter values fail gracefully.
8. [R] Sale prices and badges agree with the product page.

## PDP: Product details

Routes: `/product/{slug}`, `/products/{slug}`, `/product/{slug}/existing-designs`.
Source: `ProductController@show`, `resources/views/storefront/products/show.blade.php`, `ProductStorefrontUi`, `public/js/product-image-viewer.js`.

Each visit here records a product view. Open only as many products as needed.

1. [S][R] Product loads with gallery, name, SKU, price table and options.
2. [R] Gallery thumbnails and viewer work by mouse and keyboard.
3. [R] The "From" price equals the lowest rate in the price table.
4. [R] Size chart opens and is readable on mobile.
5. [R] Production and delivery estimates are plausible for weekends and holidays.
6. [R] Unknown or unpublished slug returns 404.
7. [R] The two URL forms show the same product, with one canonical URL.

## CUST: Product customization

Source: `ProductCustomizationOptionRegistry`, `ArtworkFieldSubmission`, `PersonalizationUploadService`, `ProductRoster`, `resources/js/storefront.js`.

1. [R] Every option group can be selected, and required groups are marked.
2. [R] Changing an option updates preview, summary and price together.
3. [R] Missing required options give an inline message next to the field.
4. [R] Name and number fields enforce their limits.
5. [R] Roster rows can be added and removed, and their total matches the quantity.
6. [R] Artwork choices (upload, existing design, no artwork) show the right fields.
7. [R] File upload: record as untested. The agent has no upload tool; a person should check type and size limits.
8. [A:cart] The configuration survives add to cart, edit and save unchanged.

## FAB: Fabric-based pricing

Source: `DerivedFabricPriceTable`, `ProductFabricPriceTable`, `ProductFabricPriceTier`, `PriceTableUnitPrice`.

1. [R] Selecting each fabric shows that fabric's price table.
2. [R] The highlighted table cell equals the unit price in the summary.
3. [R] Switching fabric back and forth leaves no stale price.
4. [R] Fabric and size-price tables combine as the server code specifies.
5. [A:cart] Cart unit price equals the product page unit price for at least two fabrics.

## QTY: Quantity-based pricing

Source: `ProductPriceTier`, `PriceTableUnitPrice`, `ProductOrderQuantity`, `SizePriceTable`, `ProductSizeExtraCharges`, `PriceTableShipping`.

1. [R] Test just below, at and just above every tier boundary; the unit price changes at the right quantity.
2. [R] Minimum and maximum quantity are enforced with a clear message.
3. [R] Zero, negative, decimal, blank and very large quantities are rejected.
4. [R] Quantity spread over several sizes uses the correct total for the tier.
5. [R] Size extra charges apply only to those sizes.
6. [R] Per-piece shipping is multiplied by quantity; remote-area surcharge is applied once.
7. [A:cart] Changing quantity in the cart across a boundary reprices correctly.

## MKT: Currencies and market availability

Routes: `POST /shopping-region`.
Source: `MarketContext`, `ProductMarketPricing`, `ProductMarketPrice`, `ShoppingRegionController`.

Prices are set per market in price books. They are **not** converted, so different ratios between currencies are not a defect. Switching region changes only this browser's session.

1. [R] Selector lists the enabled markets, and the choice persists across pages.
2. [R] Every price on home, listing, product and suggestions uses the selected currency and symbol.
3. [R] No page mixes currencies, including after the browser back button.
4. [R] A product not sold in a market is hidden, or clearly unavailable.
5. [R] Switching region on a product page stays on that product when it is available.
6. [A:cart] Switching region with items in the cart follows the documented behaviour and never relabels an amount in another currency.
7. [R] Extra charges use the selected market's values.

## CART: Shopping cart

Routes: `/cart` and `/cart/*`.
Source: `CartController`, `CartService`, `CouponService`, `resources/views/storefront/cart/index.blade.php`.

1. [S][R] Empty cart shows a useful message and a way back to shopping.
2. [A:cart] Add an item; header count, line and totals are right.
3. [A:cart] Line total equals unit price times quantity plus charges, and the lines add up to the subtotal.
4. [A:cart] Update quantity, edit options and remove a line.
5. [A:cart] The same configuration merges; a different one stays separate.
6. [A:cart] Invalid, expired and ineligible coupons are refused; a valid test coupon is calculated correctly.
7. [A:cart] Cart survives reload.
8. [A:login] Guest cart is kept after sign-in.

## CHK: Checkout

Routes: `/checkout/*`.
Source: `CheckoutController`, `CheckoutService`, `EnsureCheckoutIsOpen`, `RuralAreaSurchargeService`, `resources/views/storefront/checkout/`.

If checkout is switched off, only check 1 applies; the rest are blocked.

1. [R] With checkout off, `/checkout` goes to the cart with a clear message. With it on, a guest is sent to sign in.
2. [R] Steps cannot be skipped by URL.
3. [A:checkout] Information, shipping and billing steps validate, and keep their values when going back.
4. [A:checkout] Address fields, regions, postcode and phone rules suit the selected country.
5. [A:checkout] Shipping methods show the right cost and estimate; remote-area surcharge appears when it applies.
6. [A:checkout] Review totals match the cart plus shipping and surcharges, in one currency.
7. [A:order] Place one order with an offline method; it appears once, with the same totals. Double-clicking creates one order.
8. Online payment is always prohibited: stop at review.

## PAY: Stripe payment integration

Source: `StripeGateway`, `PaymentOrchestrator`, `StripeWebhookController`, `PaymentReturnController`, `config/payments.php`.

Never submit a payment, open a Stripe page or call the webhook. Most checks here are source review.

1. [R] Payment options are shown only when available for the currency and total.
2. [R] Footer and payment page marks agree with what is offered.
3. [R] `/payment/failed` and `/payment/success`, opened directly, do not claim that an order was paid.
4. [R] Source: the amount and currency sent to Stripe come from the stored order, not the browser.
5. [R] Source: webhook signature is verified, and repeated events are handled once.
6. [R] Source: a return URL alone never marks an order paid.
7. Redirect, card entry, declined card, webhook delivery and refund: record as untested. They need a person with Stripe test mode.

## AUTH: Registration and authentication

Routes: `/login`, `/register`, `/forgot-password`, `/reset-password/{token}`, `/email/verify`, `/logout`.
Source: `app/Http/Controllers/Storefront/Auth/`, `app/Services/Auth/`, `resources/js/customer-*.js`.

1. [S][R] Login and registration pages load with labelled fields.
2. [R] Client-side validation is clear and next to the field; password visibility toggle works.
3. [R] `/account`, `/checkout` and `/wishlist/preview` redirect a guest to sign in.
4. [A:login] After sign-in, the customer returns to the page they wanted; an external return address is ignored.
5. [A:forms] Wrong credentials give one general message that does not reveal whether the account exists. Try once only.
6. [A:forms] Registration email code: wrong code, resend and change-email behaviour.
7. [A:forms] Password reset shows the same message for known and unknown addresses.
8. Google sign-in: record as untested. It needs a public HTTPS host.

## ACC: Customer account

Routes: `/account/*`. All need `[A:login]`.
Source: `app/Http/Controllers/Storefront/Account/`, `CustomerAccountService`, `app/Policies/`.

1. [A:login] Dashboard, profile, addresses, payment methods, rewards, referrals, support, quotes, artwork, orders and returns all load.
2. [A:login] Empty states are useful.
3. [A:account] Profile and address changes validate and save; the default address changes correctly.
4. [A:login] Order list, detail, invoice and shipment pages show the same totals and statuses.
5. [A:login] Another customer's order number is refused. Use only a known test order.
6. [A:order] Cancel, change, return and exchange requests follow eligibility rules.

## WISH: Wishlist

Routes: `/wishlist`, `/wishlist/*`.
Source: `ProductWishlistController`, `WishlistHeaderService`.

1. [R] Guest wishlist page loads with a useful empty state.
2. [A:wishlist] Adding and removing from a card, listing and product page updates the icon, count and page.
3. [A:wishlist] Wishlist survives reload, and sign-in for a customer.
4. [A:wishlist] Unavailable products are handled, and prices follow the selected market.

## ORD: Order management

Routes: `/track-order`, `/orders/{orderNumber}`, `/invoice/{orderNumber}`, `/admin/orders*`, `/admin/returns*`, `/admin/artwork-approvals`, `/admin/bulk-quotes*`, `/admin/direct-invoices*`.
Source: `OrderWorkflowService`, `OrderExperienceService`, `FinancialStateService`, `app/Policies/Order*.php`.

1. [R] Order tracking form validates; an unknown order gives a general message.
2. [R] `/orders/{number}` and `/invoice/{number}` do not reveal an order to a guest who has only the number.
3. [A:login] Admin lists load, filter, sort and paginate.
4. [A:login] Admin order detail agrees with the customer's view: items, options, totals, currency.
5. [A:admin-write] Status changes allow only valid transitions, on a named test order. These can generate mail and integration jobs.
6. [A:admin-write] Shipment and note changes appear correctly.

## ADM: Admin panel

Routes: `/admin/*`, using the separate `admin` guard.
Source: `app/Http/Controllers/Admin/`, `resources/views/admin/`, `resources/js/admin.js`.

1. [R] `/admin/login` loads; `/admin` redirects a guest to it.
2. [A:login] Dashboard loads, and its figures agree with the lists behind them.
3. [A:login] Every menu item opens without an error. Skip `/admin/users` and `/admin/role-matrix` without `admin-rbac-sync`.
4. [A:login] Catalogue: products, categories, ordering, attributes, menus, media.
5. [A:login] Customization options, size groups, personalization templates.
6. [A:login] Promotions, coupons, currencies, shipping, production, holidays, surcharges, payment methods.
7. [A:login] Homepage and content page editors load with their current values.
8. [A:login] Search, filters, pagination and bulk controls. Do not submit a bulk action.
9. [A:admin-write] Create, edit and delete one record named `QA-<run id>`, including validation errors, then confirm the storefront shows the change.
10. [A:admin-write] Renaming a category updates the menu, homepage and category pages.

## RBAC: Role-based permissions

System roles: `super_admin`, `admin`, `catalog_manager`, `order_manager`, `support_agent`, `content_manager`, plus custom roles.
Source: `app/Support/AdminRbac.php`, `EnsureAdminPermission`, `HideAdminRoutesFromStorefrontUsers`, `RedirectAdminFromCustomerArea`.

1. [R] Guest cannot open admin pages. Sample one per module.
2. [A:login] Signed-in customer gets 404 for `/admin`.
3. [A:login] Signed-in admin cannot use customer account or checkout pages.
4. [A:login] For each role with a test account: the menu shows only allowed modules, and opening a disallowed URL directly gives 403.
5. [A:login] View-only roles do not see create, edit or delete controls.
6. [R] Source: every admin route maps to a permission in `permissionForRoute()`, and unmapped routes are refused.
7. [A:admin-rbac-sync] Role matrix shows the permissions that actually apply.

Test only roles that have a test account; record the others as blocked.

## MAIL: Email workflows

Source: `app/Services/Email/`, `app/Mail/TransactionalEmail.php`, `resources/views/emails/`, `app/Jobs/SendTransactionalEmail.php`, `docs/order-lifecycle-email-redesign/`.

Never use send-test, forward or resend.

1. [A:login] Every template preview under `/admin/email-customization` renders, with no unreplaced placeholders.
2. [A:login] Previews hold up at 600px and 360px wide.
3. [R] Source: which event sends which mail, to whom, and whether repeats are prevented.
4. [R] Source: staff order mail goes only to the order team and forwarding addresses.
5. [A:forms] Mail created by an approved form has the right content, checked by the user in their local mail catcher or log.
6. Real delivery and rendering in mail clients: record as untested.

## RESP: Responsive layouts

Use every size in `viewports`, plus `css_breakpoints_to_probe`, one pixel either side.

1. [R] No horizontal scrolling, clipped text or overlapping controls on home, category, listing, product, cart, login and one content page.
2. [R] Menu changes correctly between 1023 and 1024px.
3. [R] Price tables, size charts and customizer are usable on mobile.
4. [R] Touch targets are about 44px for main actions.
5. [R] Sticky bars and floating buttons do not cover content or each other.
6. [R] Filter panel opens, applies and closes on mobile.
7. [A:login] Account and admin tables are usable on tablet.
8. Real devices and Safari or Firefox: record as untested.

## API: API requests

Source: `routes/api.php` (FlowTrack integration, token-protected) and the storefront JSON endpoints.

1. [R] Inventory requests per key page: method, path, status, duration, size, repeats.
2. [R] No unexplained 4xx or 5xx.
3. [R] JSON endpoints return the content type and shape their callers expect.
4. [R] Responses do not contain cost prices, internal notes or other customers' data.
5. [R] Error responses do not expose stack traces, file paths or SQL. A detailed debug page is expected locally: record it as an environment note.
6. [R] Opening one FlowTrack GET endpoint without a token is refused. Do not call its write endpoints.
7. [R] Polling frequency is reasonable, and stops when the tab is hidden.
8. [R] Session-specific prices are not publicly cached.

## DB: Database-related behaviour

There is no database access. Judge from pages and source only.

1. [R] The same figure agrees everywhere it is shown: price, count, total, status.
2. [R] Pages missing a related record, such as an image or category, still render.
3. [R] Source: GET requests that write data are listed in `automatic_page_load_effects`. Report new ones.
4. [R] Source: list pages do not run a query per row.
5. [R] Source: multi-step writes for orders and payments use transactions.
6. [A:cart] Values with accents, emoji and long text are stored and shown correctly.

## ERR: Error pages

Source: `resources/views/errors/`.

1. [S][R] Unknown URL returns status 404 with the storefront design and a way back.
2. [R] Unknown product, category and order each return a proper 404, not 500 or an empty 200.
3. [R] 403 page is styled and reveals nothing sensitive.
4. [R] 500 and 503: source review only. Do not provoke a server error.
5. [R] Wrong method on a POST-only URL (open `/newsletter`) is handled cleanly.

## SEC: Non-destructive security checks

No attack payloads beyond harmless markers, no brute force, no scanning.

1. [R] Response headers match `SecurityHeaders`.
2. [R] Session cookie is HttpOnly and SameSite. Record the flags, never the value.
3. [R] Forms that change state include a CSRF token.
4. [R] Harmless markers such as `<b>qa</b>` in search and URL values are shown as text.
5. [R] External and protocol-relative return addresses are ignored.
6. [R] Private pages send `no-store` and `noindex`.
7. [R] Page source and scripts contain no secret keys. A publishable key is acceptable.
8. [R] Source: uploads are checked for type and size and stored privately; `PublicMediaController` refuses path traversal.
9. [R] Source: customer records are protected by ownership checks.

## PERF: Browser performance

Local figures are indicative. Load each page three times and report the median.

1. [R] Time to first byte, load time, largest contentful paint and layout shift on home, category, listing, product and cart.
2. [R] Request count and transferred size by type.
3. [R] Oversized, uncompressed or wrongly dimensioned images; redirects on image requests.
4. [R] Hero image is not lazy-loaded; images below the fold are.
5. [R] Render-blocking scripts, styles and fonts.
6. [R] Repeated requests and polling while idle for two minutes. This sends extra visitor-activity requests.
