# Reproduce the native commit, pricing and cache checks

These **optional local QA scripts are not runtime application code**. Do not put them in a web-accessible directory. They create synthetic records and must never be pointed at a production database, a development database containing real records, or a shared Redis instance.

## Quick start

Use a disposable local extraction of the release with its locked Composer dependencies installed (PHP 8.4+, PDO MySQL and phpredis). You also need Bash, rsync, OpenSSL, sufficient free space and a local Docker Engine or Desktop running Linux containers. Provision the official database and Redis images on your machine first. The wrapper uses only images already available locally and will not pull anything or accept an external Docker daemon.

From this directory, point the first argument at the extracted project folder:

```sh
bash run-local.sh /path/to/extracted-nextplay mysql
bash run-local.sh /path/to/extracted-nextplay mariadb
```

The wrapper copies the application to a new temporary folder, excludes environment files, SQL/SQLite runtime state and generated Laravel configuration, sets a synthetic application key, creates new randomly named containers, generates new credentials, binds only random loopback host ports, creates a new database named `nps_cache_qa`, and applies the project's migrations only there. No existing DB or Redis endpoint is accepted. It removes only the containers, private network and temporary folder it created. Do not run the PHP files directly with your own service configuration. Do not disable the guards if the harness refuses to run.

Images are `mysql:8.4` or `mariadb:11.8`, plus `redis:8`. For an exact rerun, pin trusted local images matching the recorded engine patch versions or record the local image digests. A fresh SQL/Redis container pair is created for each invocation. The portable wrapper was Bash syntax-checked; the attached results come from the identical PHP acceptance scripts executed against independently started or locally initialized scratch engine instances, not a run of the Docker wrapper.

## What the results mean

1. **Transaction boundary, warm reads, savepoints (15 assertions).** Two independent PHP processes/DB sessions exercise warm GBP and USD summary, featured, latest and best-selling collections. An uncommitted change is visible to its writer but not another reader. Rollback preserves original books and cache generations; several committed writes generate one bump; a rolled-back inner savepoint alone generates none. A stock/native-price change plus `refreshManaged` respects the same boundary.
2. **Dirty revalidation with a stale snapshot.** A writer acquires an old regional snapshot before another connection commits a new USD book. The first writer subsequently changes the native GBP product and adds a required local charge. It must see the committed USD book when recomputing readiness; the new regional tier and scalar price must match.
3. **Independently authored fabric.** The same overlap includes independently authored GBP and USD fabric price tables. Neither may be copied from another market or reverted to a stale amount.
4. **Changed relations.** A second connection publishes a new regional fabric price and adds a new native fabric and a paid product option. The delayed refresh must see both new requirements and mark the regional book incomplete without creating a price for the missing fabric or charge.

5. **Actual importer versus direct pricing.** A direct price write holds the product row lock on a new combined native table and USD book while a separate process runs the real `products:split-fabric-pricing --apply` command. The importer first sees the prior candidate row, waits for the write, then splits the *committed* native prices. The independently authored USD general tier remains unchanged, missing USD fabric prices are not invented, and two committed operations advance the version twice.

All overlap cases explicitly set the two synthetic sessions to REPEATABLE READ. On Oracle MySQL 8.4.13 the recorded test completed on the first attempt. Under MariaDB 11.8.10 the deliberately stale transaction encountered conflict 1020. The test verifies that the failed whole operation left the native price and cache version unchanged, before its explicit **new** attempt. This is harness behavior, not an automatic retry of user actions or external effects. Do not replay payment, email or other irreversible effects on that basis.

No production configuration, credentials, services, queues, payments or external requests are used. These tests do not claim that Redis availability, replicas or managed-cluster behavior have been evaluated in production. Run the repository's isolated SQLite and dedicated Redis generation tests separately for coverage of the other fixes.
