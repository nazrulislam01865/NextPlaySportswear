# Your Next Gear — bounded, market-aware read model

The existing canonical storefront product-card Blade, prices, image styling, links,
wishlist behavior, and publication rules remain unchanged. The homepage no longer
uses the whole catalog, a cumulative page read, or its independently cached 8-card
page snapshots.

## Backend contract and work bound

- Bare homepage: one selected collection, page 1, up to **20** actual products.
- `/home?gear=featured&gear_page=2#products`: page 2 only (20), including no-JS
  visits. Invalid or unavailable tab bookmarks fall back to the first active tab
  and page 1.
- `GET /home/gear?gear=featured&gear_page=2`: private/no-store JSON with
  `{active, page, nextPage, html}` (HTML is the existing canonical card).
  Continuation requests accept 1–10,000; `nextPage=null` means end. Requests for
  old background/cumulative refresh are rejected before reading the catalog.
- The ordered SQL query reads 21 IDs at most: 20 requested plus one lookahead.
  Explicit unique product ID breaks ties in every collection. Only those 20
  IDs are hydrated. Featured uses actual featured flags, latest retains the
  existing update ordering, best selling retains net paid units with newest
  picks when no sales. Active/published/not deleted filters are always applied.
- Price and category data are scoped to the current market/session and current
  public catalogue. No exchange-rate conversion or fabricated cards; products
  lacking a usable market price retain the existing view-only display.

## Card-detail scope

The narrow product projection contains only ID/category keys, name, slug,
SKU, brief wishlist description, badge/color, currency and managed-market
flag, base/compare amount, minimum quantity, native highlighted general
price rows, direct rating and review count. It selects rating and legacy SKU
scalar JSON paths rather than fully loading schema/specifications. A conditional,
exceptional legacy-labelled SKU/rating metadata fallback preserves the original
parser on old imported records; ordinary current editor records contain an
authored keyed SKU and do not transfer the specification object. A conditional
4,096-character description prefix retains the old 130-character plain-text
wishlist summary fallback when no short description exists, without loading
the complete long body.

The selected market relation projects only id/product/denomination,
enabled/ready, base/compare amount, minimum quantity and **data.general**
JSON (not the whole pricing book). Native general rows and the four
columns needed from native quantity tiers retain the central highlighted
price/discount algorithms, including legacy tied ranges. Category relations
read only identity/name and existing assignment pivot keys for campaign
eligibility. Images read only IDs, paths, URLs, alt and order/primary flags;
the emitted card uses its primary and first distinct hover image.

No product configuration, option values, size groups, fabric tables, charge
rules, production/shipping methods, full description payload, or detail-page
configuration is hydrated for the gallery. Existing product-details and
other listing routes continue their original read paths. No schema migration.

## Verified

Focused PHP: `HomepageGearPaginationTest`, `HomepageStudioTest`,
`HomepageEditorialBindingsTest`, `HomepageProductCollectionsTest`.
Actual HTTP paths exercised with 45 real published synthetic products:
20 + 20 + 5 without duplicates, repeated requests, latest/best-seller tab
independence, negative and enormous pages, disabled tab, direct URL page read,
and no hidden fallback rows. GBP and USD second-page results are
independent and no other currency amount leaks. Compared exact card HTML
against the existing listing path in both markets, including authored and
legacy SKU/rating, tier discounts, primary and hover image selection,
wishlist fallback, category label and missing USD price.
SQLite SQL trace demonstrates ID-only `LIMIT 21 OFFSET 20`, one compact
20-row hydration, only those 20 market-price relation IDs, and no option,
size, fabric, production, or shipping relation reads. Framework JSON selectors
use driver-specific Laravel grammar (MySQL/MariaDB and SQLite); no live
production database connection/transaction was used. Live edits can change
the actual ranking between requests, and a refresh reflects the current data;
this is not a long-lived frozen catalog snapshot.

### Native MariaDB grammar and SQL execution audit

Portable MariaDB **11.8.9** was initialized in an isolated QA directory.
The environment prohibits UNIX sockets, even for a disposable socket-only
server, so a live Laravel-to-PDO MariaDB HTTP run was unavailable. Instead,
the exact Eloquent homepage queries and bindings for all three tabs were
captured under both Laravel's MariaDB and MySQL query grammars without
connecting to an external database. The generated queries were replayed on
the **native MariaDB SQL engine** via its socket-free bootstrap mode with
local synthetic tables, `STRICT_TRANS_TABLES`, and constraint-backed
assertions. Result: **78/78** native SQL checks succeeded (48 real select
queries across both grammars and three tabs). This validates engine execution
of the JSON path grammar, scalar/legacy alias extraction, general-book
projection, native currency tier subquery, bounded summary and every
pagination/category/image query. It is not a substitute for running the
full application on the deployment's particular DB version.
No live database was accessed, and the original SQLite-only PHPUnit
safety guard was not changed.
