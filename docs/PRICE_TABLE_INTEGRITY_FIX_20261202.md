# NextPlay pricing table integrity fix — 2 December 2026

## Confirmed root cause

The original PHP and JavaScript legacy combined-fabric resolvers scanned every column and used unrestricted substring matches. The numeric duty value `1` matched the normalized `160g birdseye mesh` fabric identity. The resolver chose duty as a fabric discriminator, retained only quantity 5–11 and removed the duty column. The same result was reproduced from the original uploaded PHP source and the screenshot's ten-tier fixture. The catalog already loads the saved product table on detail requests, and the admin update already persists rows/tiers in a transaction and invalidates catalog caches. This is a table-selection issue, not an admin-save or cache-only fix.

## Changes

- Standard tables are never split unless they have an explicitly recognized fabric/material/legacy price-table identity header and an exact normalized textual fabric identity. Numeric values, monetary columns, duties, surcharges and quantity ranges are not fabric identifiers.
- Existing saved per-fabric tables continue to take precedence. Genuine legacy combined tables can still be split using the designated fabric column. Normalizing GSM spelling and common import wrappers preserves supported legacy labels. A legacy table with no matching identity or usable tier falls back to the complete product table.
- PHP and both JavaScript implementations enforce this rule; storefront and server cart pricing use the correct table. The shipping resolver also excludes generic shipment/freight/surcharge words and conflicting shipping categories when matching columns, preventing urgent shipment from reading the normal shipment rate.
- No migration, schema changes, new queries, data rewriting, admin UI changes, or CSS changes.
- The included prebuilt storefront asset was updated by replacing only the affected methods from the corrected JS source, and its manifest entry uses a new content-specific filename. It was syntax-checked and its pricing methods were exercised in the Node regression. This is not a fresh Vite build: the package registry was unreachable and no npm dependencies were supplied. Run the standard Vite build on your normal build machine when possible. Do not deploy only the manifest without the asset.

## Applying the changed-files archive

Extract over the project root, preserving paths. Do not overwrite the live `.env`, database, or `storage` directory with a development archive. The changed-files archive does not include any of those. The previous fingerprinted storefront asset can remain on the server for cached older pages; the new manifest references only the new asset. The full archive omits Apple metadata and generated runtime cache/log/test files, but retains original application storage files. Deploy the manifest together with the JS asset (prefer an atomic release).

On the normal development/build machine (with the existing dependencies or registry access):

```sh
npm ci
npm run build
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=PriceTableUnitPriceTest
php artisan test --filter=ProductConfigurationBackendTest
php tests/Regression/StandardPriceTableIntegrityTest.php
php tests/Regression/ProductDetailSelectedFabricPriceTableTest.php
php tests/Regression/PriceTableDiscountSmokeTest.php
php tests/Regression/order_shipping_charges_smoke.php
node tests/Regression/standard-price-table-browser-check.cjs
node tests/Regression/discounted-price-table-browser-check.cjs
```

On the production server after deploying the source and compiled assets:

```sh
php artisan optimize:clear
php artisan view:cache
```

Run the project's usual config/route cache commands if your deployment uses them. No migration or product re-save is required for this correction if the admin data is already persisted. Reload the product page, verify ten rows and six columns, then select 1, 5, 12, 100 and 1000 pieces, normal/urgent shipment, and a genuine fabric-specific table on another product. Verify cart/checkout before publishing to customers. Historical finalized orders should not be rewritten by this release.

## Validation performed in the sandbox

- Reproduced exactly the original one-row output (5–11, without duty) using the original PHP class and the screenshot fixture.
- Standalone PHP integrity test: all ten quantity ranges (both boundaries), six columns, starting price, normal and urgent shipping, remote surcharge, simulated updated price/column and genuine combined fabric table.
- Node runtime check of actual base builder, Blade wrapper, and shipped compiled pricing methods: all ten tiers, six columns, quantity boundaries, simulated saved update, normal/urgent shipment, exact legacy fabric separation, explicitly configured fabric override and switching back to the default table.
- Existing selected-fabric, discount, shipping and step-scroll/material regression checks passed. The selected-fabric static test's outdated exact-string assertion was aligned with the existing multi-line return implementation and strengthened with the header guard check.
- PHP and JavaScript syntax checks passed.
- A separate pre-existing static Blade directive safety check reports that its hardcoded review-step comment is absent; the original uploaded Blade file also lacks this comment. No review-step code was changed.
- Full Laravel/PHPUnit suite, real database persistence, and live browser end-to-end testing were not available in this environment (no Composer executable/vendor dependencies, npm registry unreachable, no live DB). The added PHPUnit unit test is provided for the normal project test suite; standalone equivalents were executed here. The Node checks exercise JS logic in a VM, not a browser DOM.
