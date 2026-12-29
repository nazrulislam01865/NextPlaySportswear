# Price Summary uniform secondary rate style

Baseline: NextPlay-Native-Quantity-Per-Piece-Shipping-Full.zip, SHA-256 a7dd1ac9896894ca42f97fdfb6403634dcb29ce4cefedf654f2d8ca68849189b.

The merchant's second screenshot shows a row label, a smaller muted quantity × rate beneath it, and a bold line amount aligned on the right. Product subtotal and Shipping now use the same existing <small> element and shared style as the already-correct option charge rows, without parentheses or an equals sign. Estimated/before-extras/discount notes remain. Fixed, quote-only, unavailable or zero-quantity shipping does not display a fabricated rate.

Only the shared Price Summary Blade and its focused presentation assertions changed. All JavaScript pricing, backend cart/checkout/payment, native quantity controls, compiled CSS/JS assets and all migrations are byte-identical to the preceding tested archive. No new Vite build or migration required. Clear Laravel view cache after replacing files.

QA: 17 focused JS tests and 12 scoped Laravel tests (181 assertions) passed. Full JS comparison: 107/119, exactly the same 12 inherited failure identities; no new failure. Real Chromium 1440, 390 and 320px verified identical computed color, font, weight, line height, margin, secondary-line position, and right amount alignment for product, shipping, and actual selected size surcharge. No overlap, horizontal overflow or JS errors; the live test uses synthetic data only. No production deployment or real payment.
