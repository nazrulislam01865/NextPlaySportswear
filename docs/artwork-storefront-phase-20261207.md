# Artwork & Design Instructions - storefront phase

The existing Personalization Templates module provides independent `fields` (individual) and `artwork_fields` (shared) definitions. Publish a template with at least one enabled field. In Products > Edit, the artwork configuration section has a separate Choose artwork template control. Existing individual template assignments do not change. Select a published artwork template or leave the selector blank to keep the product's existing upload configuration. An active artwork assignment enables the artwork section even if the legacy upload flag is off; unavailable templates fall back to legacy settings.

The Upload Artwork and Existing Design modes share one template-driven form. Existing Design requires a design selection (a retained compatible design also works on cart edit). Values and field files remain in memory when switching between the two modes; switching away from Existing Design clears the gallery selection. Artwork assistance retains its separate workflow and does not submit shared template responses. A product without an artwork template uses its existing upload rules and the revised layout, without generated example fields.

Field types, group headings, widths, order, required settings, help text, placeholders, allowed extensions and per-field file limits are supplied by the admin template. Validation is repeated on the server. The existing aggregate limit is 12 artwork/reference files, including a selected gallery design. Template values are saved in `customization.configuration.shared_artwork`; files use the existing private storage with template/field metadata. Saved order snapshots retain field labels and values. Individual personalisation remains item-specific.

## Deployment

Back up the live database and merge with any production-only changes first. Run the earlier admin migration if not already applied, followed by the product assignment migration. Both are additive and nullable.

```
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_12_07_000001_add_artwork_fields_to_personalization_templates.php
php artisan migrate --path=database/migrations/2026_12_07_000002_add_artwork_template_to_products.php
php artisan view:cache
```

Use `--force` on production. No Vite rebuild is required specifically for these changes; the standalone CSS is versioned and the component logic is in Blade. Do not reset the database.

## Verification

```
node tests/Regression/shared-artwork-storefront-check.cjs
node tests/Regression/individual-personalisation-check.cjs
node tests/Regression/existing-design-selection-check.cjs
node tests/Regression/artwork-template-admin-check.cjs
node tests/Regression/size-price-table-browser-check.cjs
node tests/Regression/standard-price-table-browser-check.cjs
php tests/Regression/CartItemEditingFlowTest.php
php artisan test --filter=PersonalizationTemplateTest
```

Before production, test template creation, assignment, both artwork modes, file validation, cart edit, checkout and the resulting order details with a real MySQL database and installed Composer dependencies. The supplied archive did not include those dependencies, so full Laravel integration testing was not possible in the implementation environment.
