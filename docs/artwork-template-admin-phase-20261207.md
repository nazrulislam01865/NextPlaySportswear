# Artwork & Design Fields — admin configuration (phase 1)

## Scope

Extend the existing category-based Personalization Template. The same template, category and product assignments are retained. Existing individual `fields` are not rewritten by artwork field saves. The nullable `artwork_fields` JSON column stores ordered, independent shared-field definitions. An empty artwork group is valid and disables the saved configuration. No example field is created automatically.

The same field editor, Pantone search, permissions, theme classes, form controls and upload preview component are reused. Artwork groups, field width (half/full), labels, text placeholders, help text, required/enabled states, display order, maximum characters, supported extensions, per-file size and file count are configurable. Move fields with the arrows. Consecutive fields with the same group label share a heading in the preview. File settings are centrally defined in `App\Support\ArtworkFieldSettings`; count 1 means single upload and higher counts mean multiple uploads. The admin preview does not accept customer uploads.

## Admin workflow

1. Open Master Data > Personalization Templates. Edit an existing category template (or create one and save its basic information).
2. On Configure Fields, switch between Individual Item Personalisation Fields and Artwork & Design Fields. Save a group's changes before switching. The editor warns when leaving with unsaved edits.
3. Add the desired artwork fields. Set type, optional/required, field group, width and file restrictions as appropriate. Use the existing move arrows to set order.
4. Preview & Save persists that group's definitions. Review both groups. Existing published templates retain their published state. A template with no enabled individual fields can save artwork as a draft but cannot be published/assigned as an artwork-only template in this phase; this deliberately preserves the existing roster and product assignment behavior until phase 2.

## Deployment

Back up the production database. Deploy the updated code and run the additive migration before visiting the admin template pages:

```sh
php artisan migrate --force --path=database/migrations/2026_12_07_000001_add_artwork_fields_to_personalization_templates.php
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
```

No product/template reassignments or database resets. The existing built Vite assets are unchanged; supplemental admin CSS is served directly through the shared personalization page and its cache version has been incremented.

## Not included in phase 1

The storefront title, Upload Artwork / Existing Design tabs, public builder, cart payload, order-line shared values/files, order display, and artwork approval are unchanged. Phase 2 must resolve the same category template assignment and expose enabled artwork definitions once per product order line (with server-side validation and private file storage). It must enforce per-field limits and ensure both artwork modes share one form. The upload setting definitions are not enforced on customer uploads until that integration. Existing live individual settings, size/quantity, pricing and gallery flows remain intact.

## Checks

```sh
node tests/Regression/artwork-template-admin-check.cjs
node tests/Regression/individual-personalisation-check.cjs
node tests/Regression/size-price-table-browser-check.cjs
node tests/Regression/standard-price-table-browser-check.cjs
node tests/Regression/existing-design-selection-check.cjs
node tests/Regression/existing-design-gallery-check.cjs
php tests/Regression/CartItemEditingFlowTest.php
php tests/Regression/StorefrontPersonalizationFieldFacetContractTest.php
php tests/Regression/size-price-chart-scope-check.php
php artisan test --filter=PersonalizationTemplateTest
```

The targeted source/runtime checks passed. Chromium fixture (actual editor markup, Alpine bundle and admin CSS; no Laravel rendering) passed adding fields, switching types, layout/grouping, upload settings, serialized submission and 375/768/1365px widths. The Laravel feature tests are provided but were not executed in the supplied environment because Composer dependencies and PHP database drivers are absent.
