# NextPlay quantity stepper and subtotal refinement (29 December 2026)

Base: `NextPlay-Quantity-and-Product-Price-Full.zip` SHA-256 `f2a872364c3c4cd9b0fab19caaa32dc19746b34807a1e547fe79f9f1f00e2a51`. This follow-up supersedes its visual presentation only.

- The quantity field retains the original native-spinner appearance: a small light-gray inset and two small neutral-gray triangles, not bold navy arrows. The explicit accessible click/touch controls remain, with the same zero-to-product-MOQ, subsequent single-step, direct entry, keyboard and saved-cart behaviour.
- In Price Summary, the left label is `Product subtotal (3 pcs × $4.57)` and the right column shows only `$13.71`. No equals sign. The actual tier rate, two decimal places, shipping, additional charges, and payment calculations are unchanged; invalid rate selections do not display a fabricated equation.
- No new migrations or server-side pricing/cart changes. Preserve the target database, .env and uploads. Clear the Laravel view/cache after replacing files (`php artisan optimize:clear`); the ZIP includes rebuilt Vite assets and the matching manifest.

## QA
- Production Vite build passed, nine scoped PHP tests passed (107 assertions), focused price and MOQ JS tests passed. Full JavaScript suite: 103/115 passed, same 12 inherited failure identities as the preceding ZIP (102/114). No new application failure in this scoped follow-up.
- Isolated real Laravel Chromium desktop and 390/320px touch browser checks: original neutral gray spin appearance and inset, actual zero-to-MOQ and keyboard/tap, mixed/discounted tiers, subtotal left label and right amount only, shipping/extra charge reconciliation, no horizontal overflow or runtime browser errors. See synthetic screenshots and verified browser output in `docs/qa/quantity-stepper-refinement`. Physical iPhone Safari not tested.
- Previous full PHP baseline/combined comparison and final affected retest remain documented in the original handover. This CSS/Blade presentation refinement uses targeted PHP verification, not a repeat of the entire PHP suite.
