# NextPlay catalogue cache and inventory correction

## Scope and baseline
This release is built exclusively from the supplied `Archive(20270101-164940).zip` (SHA-256 `263d657a05e5d0f795dd833fc4a418df95de885b14be10fcdfc74ffdc95ebcc1`). The user-provided test transcript was independently reproduced: 31 tests, 23 passed, seven assertion failures and one error, 293 assertions. The baseline used SQLite and the array-cache driver.

No production data, gateway, queue, Redis configuration, or GitHub state was changed. The project was tested in separate disposable fixtures. No new database migration is introduced by this update; the migrations already in the source archive remain unchanged.

## Acceptance scope
- Known market-sensitive and legacy cache keys are retired by explicit key names, with existing configured currencies (including disabled configured markets). Dynamic filters expire using their existing finite TTL. No global Redis clearing, database scan, or cache namespace deletion.
- Shared generation publication must prevent lost updates and stale namespace revival, including cold starting counters and concurrent product/category changes.
- Pricing and inventory metadata invalidation occurs after a successful outer database commit, and repeated notification within a committed write is coalesced. Rollbacks and rolled-back savepoints must not publish uncommitted cache data.
- Existing authored GBP, USD, regional fabric rates, explicit zero and blank/missing price semantics remain separate. Published products without their market prices stay visible as view-only; pricing-dependent operations reject unready books or invalid selections. Category titles use the current category name by default while preserving editorial overrides, category IDs and existing product relations.
- Customer checkout checks current, committed stock and totals separately customized lines belonging to the same product. Untracked inventory and allowed backorders retain their existing policy. Neither ordinary checkout nor payment replay acquires a new stock deduction/restoration policy; validating stock does not constitute a cross-order stock reservation.

## Local review and rollout notes
1. Keep your current project and database backup. Compare the archive against your working tree and retain unrelated edits. Do not replace your local `.env`, storage uploads, existing database, or deployment configuration.
2. Use the locked dependencies and the existing project build assets. PHP 8.4+ is required by the current locked dependency set. Run the project tests using the existing forced in-memory SQLite configuration, and review the QA report.
3. The production Redis integration tests require a dedicated disposable password-protected loopback Redis instance and explicit test opt-in. Never point the concurrency suite at shared or production Redis, and never run destructive test setup against your production database.
4. Before an authorized deployment, confirm your actual runtime checkout and intended Redis driver are compatible with the verified code. Verify existing migrations with `php artisan migrate:status`; this patch adds none. Plan a coordinated release with the old catalogue writers quiesced so that a stale pre-update writer does not race with the new generation logic. Reuse your existing production Redis configuration and queue workers; no new worker/service or global cache flush is required.
5. Verify one existing regional price and one changed regional price in both currency views, product/category assignment stability, live admin rename, and existing checkout validation using staging/test data. Observe request errors and cache behavior using the existing dashboard. Actual live performance remains unmeasured.
6. Roll back application code only after checking compatibility with your current committed database and deployed source. The patch changes cache naming/retirement but not schema, data ownership, or stock movement rules. Do not reset generation counters or flush shared Redis.

### Reproducing the focused tests on a disposable local checkout

Use the PHP binary that satisfies the locked dependencies, with Composer dependencies installed in that checkout. Do not run against a real database. This is a local-only command; it intentionally skips the opt-in concurrent Redis test when no isolated instance is provided.

```bash
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL="" \
CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array MAIL_MAILER=array \
TRANSACTIONAL_EMAIL_MAILER=array BROADCAST_CONNECTION=null \
APP_CONFIG_CACHE=/tmp/nextplay-cache-qa-no-config.php \
APP_ROUTES_CACHE=/tmp/nextplay-cache-qa-no-routes.php \
APP_EVENTS_CACHE=/tmp/nextplay-cache-qa-no-events.php \
php artisan test --filter='ProductCatalogGenerationTest|ProductMarketCacheCommitTest|CheckoutInventoryAvailabilityTest|ProductMarketAvailabilityCacheTest|MarketCatalogIsolationTest|ProductMarketPriceBooksTest|CatalogListingEfficiencyTest|CategoryRenameSyncTest|CategoryAssignmentPreservationTest'
```

The distributed test is opt-in: create an **independent, disposable password-protected loopback Redis server**, with no persistence or connection to production. It requires `phpredis` in the test PHP runtime, `NEXTPLAY_TEST_REDIS=1`, `REDIS_HOST=127.0.0.1`, a dedicated high-numbered `REDIS_PORT`, a freshly generated 64-character lowercase hex `REDIS_PASSWORD`, and empty `REDIS_URL`. The test creates a random prefix and pins the effective loopback connection. Never set these variables to an existing shared server. Run just `ProductCatalogGenerationTest` with the isolated environment; stop only the disposable Redis instance you started. Review the existing application `AGENTS.md` test safeguards before running any tests.
