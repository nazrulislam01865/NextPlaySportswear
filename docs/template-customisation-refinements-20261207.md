# Template customisation refinements (2026-12-07)

## Installation
Back up the production database before deployment. Apply the existing artwork migrations if not yet applied, then the ordered artwork assignment migration:

```
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_12_07_000001_add_artwork_fields_to_personalization_templates.php
php artisan migrate --path=database/migrations/2026_12_07_000002_add_artwork_template_to_products.php
php artisan migrate --path=database/migrations/2026_12_07_000003_add_product_artwork_template_assignments.php
php artisan view:cache
```

Use `--force` on production. Do not reset or reseed the database. The new pivot migration copies existing single-template assignments and retains the original foreign key as a compatibility reference. Products without artwork templates continue to use the saved legacy upload configuration. No Vite rebuild is required: the updated versioned CSS files are directly loaded by the affected Blade components.

## Behaviour
- Required individual fields remain visible, with red asterisks; all other enabled individual fields appear under Additional personalisation (optional), including previously saved templates.
- Individual Item Personalisation uses the requested instruction; existing per-template section labels, size guide and business logic are retained.
- Two consecutive half-width artwork fields share a desktop row, even across group headings; full-width fields span the row and mobile fields stack.
- The template editor holds both groups in a single unsaved draft and validates both before writing either. One Preview & Save action saves both groups. Artwork-only templates remain supported.
- Product artwork selection uses the same multi-select Add / Done / Remove pattern and limit (10) as individual templates, with independent assignments. Multi-template storefront fields are namespaced by template identity; uploaded file metadata uses original field and template identity. Historical order snapshots are unchanged. Existing cart values/files are restored by identity where the same fields are still assigned. If a template is removed or required fields change, the customer may need to review and update an existing cart configuration. Previously uploaded files belonging to a removed field are not shown as an existing design when editing a configuration with a new active template.
- Category/fabric pricing, quantity, gallery and private file storage are unchanged. The existing total limit of 12 artwork/reference files per configuration remains.

## Tests
```
node tests/Regression/template-customisation-refinement-check.cjs
node tests/Regression/product-artwork-template-picker-check.cjs
node tests/Regression/artwork-template-admin-check.cjs
node tests/Regression/shared-artwork-storefront-check.cjs
node tests/Regression/individual-personalisation-check.cjs
node tests/Regression/size-price-table-browser-check.cjs
node tests/Regression/standard-price-table-browser-check.cjs
node tests/Regression/existing-design-selection-check.cjs
php tests/Regression/CartItemEditingFlowTest.php
php artisan test --filter=PersonalizationTemplateTest
```

Targeted Node/PHP regressions, PHP lint and Chromium fixtures for the group editor, multi-select picker and desktop/mobile layout were executed. Database-backed Laravel tests require installed Composer dependencies and a configured test database; these were unavailable in the editing environment. Run the feature suite against an isolated test database before production deployment.
