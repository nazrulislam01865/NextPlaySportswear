# Product-specific size pricing and Existing Designs visibility

Both admin pricing selectors now list only categories represented by the current product's assigned size charts (including legacy charts). The current chart selection updates both lists without another request. Category identity takes priority over the chart's general audience. General/unassigned pricing remains available for the primary table. Individual short size scopes are intentionally not offered in these category-only selectors. Previously saved invalid scopes are not silently deleted: choose a valid scope or explicitly remove the table/clear the primary scope before saving. Existing stored prices and storefront price calculations are not migrated or changed. Server validation checks the submitted chart assignments using authoritative master chart data and shares the master query with relation sync.

The per-product Show Existing Designs switch is under Custom Artwork Upload. The new boolean defaults to true so existing storefront behavior stays intact. Off hides the tab and panel, blocks the gallery endpoint and new gallery selections; it does not delete assigned gallery assets or already retained private artwork. Upload and assistance remain available. The two remaining tabs use equal width on desktop and stack as before on mobile.

Apply the additive migration `2026_12_05_000001_add_existing_design_enabled_to_products.php` before using the new product form. Both source and compiled storefront CSS are included.

Dependency-free regression checks passed; Laravel database/HTTP tests require installed Composer dependencies and an isolated SQLite in-memory test database.
