## Product Details: Price Summary and real cart amounts

Ran against the updated local Laravel storefront and the rebuilt frontend bundle in real Chromium with a private, isolated SQLite catalog. No production or payment service used.

| Actual interaction | Expected and observed |
|---|---|
| Product without a master Production Method | Product page returned HTTP 200 and displayed the local rule. The new Laravel test also checked local and master shipping/approval flags (1 test, 6 assertions). |
| Start on product, then scroll to Review | Original sidebar before Review; one live Add/Update action in the Review card, wired to the existing validated form. |
| Zero quantity or a missing/quote-only freight rate | The card said “At checkout”, not free shipping. |
| 4 pieces, discounted from $20 to $16 | Unit $16, merchandise $64; $16 discount already included. With $8 base shipping, $8 production and $6 extra shipping: $86. |
| Select per-piece, fixed and included options, plus a sample | Four V-Necks at $2 each = $8; setup $3.50 once; synthetic legacy credit -$1.50 once; sample $5 once. An included logo was not charged. Displayed total $101. |
| Remove setup, add to actual cart | Setup row disappeared. Review and server-rendered cart both showed $97.50. |
| Reopen cart item and change to 2 pieces | Same saved selections; charges recalculated. Review and updated cart both showed $54.50. |
| Browser runtime | No page errors in this journey. |

The existing quote action opens the project's quote form; Save for Later uses the product wishlist. Neither is described as saving a complete configured order draft.
