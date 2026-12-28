# NextPlay menu accent and order

Based on the exact latest delivered NextPlay Navigation/Footer/Responsive Filters ZIP (SHA-256 27a83163128c21c0a4f5ccae3fcf19f3df226aa86a5308b9d5cf175272551589).

- Sale and Bulk Quote share the centralized menu accent; the older conflicting Bulk Quote color utility is omitted for these header links. The accent follows the existing theme, including active, hover and focus behavior.
- The direct category browse link (merchant caption such as Shop by Category or the default All Categories) immediately follows Sale in the shared desktop and mobile navigation. Category mega-menu groups, links, configured targets, visibility and merchant captions are preserved. No database data is modified.
- Existing footer social controls, Stripe payment display, product filters, and the mobile sticky header fix are retained. No change to payment gateway or checkout.
- Production Vite build passed; 18 focused Laravel tests passed (287 assertions). Matched Node suite: 86/98 passed, identical 12 inherited failures, no new failures.
- No new migration. Preserve existing environment, database and user media when merging. Use rebuilt assets or run the usual locked-dependency build, clear Laravel caches and hard refresh. No production deployment.
- Actual Laravel + Chromium browser checks passed at 1440,1024,390,320 px, with desktop hover/focus/active and real touch emulation; Sale and Bulk Quote both computed RGB(164,62,32), direct category link immediately after Sale, all 12 destination navigations returned 200, zero horizontal overflow or uncaught JavaScript errors. Physical phone not tested.
- Final Vite manifest SHA-256 5e754d3975266dc69289a69ac84d94631a0bce5e0674c00298cbe703cf0d2703.
