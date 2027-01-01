# Scoped browser QA — frozen NextPlay release

**Outcome:** 9/9 scenario groups passed, 0 failed, 0 blocked in the final replay. Browser QA ran with official Debian Chromium 156.0.8078.159, Playwright, an isolated temporary SQLite database (170 migrations), private loopback Redis, and 1440×900 desktop / 390×844 mobile emulation. No production access, credentials, real payment, email, external provider or real customer data. The synthetic administrator was provisioned into a local session rather than typing a password; this was not a sign-in/authentication test.

**Source match:** The frozen candidate and served snapshot matched 1,529 files under app, config, migrations, resources, routes and public/build. Tree SHA-256: `63328274dc0bd989f24f27ceef0ef74a547660e5cd8c13eb31e65d28c3244435`. Build manifest SHA-256: `a304225647c8e4fc81318f1f7bc446521f5c83761db04c46c581826716475c49`.

| Group | Result | Observation |
|---|---|---|
| REG-1 | Pass | Exact saved category selections, hidden-choice exclusion and canonical title display. |
| AC-1 | Pass | Actual protected admin form renamed two categories; pivot rows and saved homepage section selections remained unchanged. |
| AC-2 | Pass | Warm homepage and Browse Categories inherited names refreshed without manual cache clearing; explicit editorial kit title held. |
| REG-2 | Pass | Both viewports used actual region selectors and independent authored £17.40 and $37.20 prices. |
| AC-3 | Pass | Direct pricing-service update changed only USD to $47.25. Both viewports and the cached latest-products feed plus search suggestions showed the update immediately; GBP remained £17.40. |
| AC-4 | Pass | UK-only product stayed visible in USD with Price unavailable, and all detail-page Add to Cart controls were disabled. |
| REG-3 | Pass | Actual guest cart on both viewports preserved independent UK/US carts and prices during USD→GBP→USD switches. |
| AC-5 | Pass | Stale loaded quantity was rejected after stock reached zero; no item entered the cart and a reopened product showed zero stock and a disabled quantity input. |
| REG-4 | Pass | Zero local HTTP 5xx, zero uncaught JS exceptions, zero failed local requests, zero external hosts. |

10 real region form POSTs completed as expected (HTTP 303). Two previous high-frequency intermediate runs did not capture status for late region-switch locator failures; shared-IP rate limits are a plausible explanation, not proven. Final replay measured response status and reduced duplicated cached GET probes, with no application limiter bypass. It did not encounter 429 or require Retry-After. Four missing synthetic hero image requests returned 403; the uploaded storage asset is absent in both original and candidate snapshots. Original preflight requested the same absent asset four times. This is not a new release behavior and no hero redesign was made.

**Baseline reproduction:** With real local Redis, the original cached latest-products route retained $37.20 after direct regional pricing service updated USD to $47.25, whereas search suggestions already refreshed. Final matched candidate updated the actual cached feed immediately.

**Visual evidence:** Six corresponding baseline/final cropped component PNGs were visually inspected; every matched image is pixel-identical at its unchanged native dimensions. Screenshots use generated synthetic data and placeholder images. No actual shipping/payment configuration was included; the cart screenshot contains the expected unconfigured-shipping warning. Developer backend tests separately cover checkout/inventory behavior. Browser verification did not place an order or invoke a payment provider, and viewport emulation is not physical-device or cross-browser testing.
