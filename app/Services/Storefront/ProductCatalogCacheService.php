<?php

namespace App\Services\Storefront;

use App\Support\MarketContext;
use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductCatalogCacheService
{
    public const PRODUCT_VERSION_KEY = 'catalog.products.version';
    public const CATEGORY_VERSION_KEY = 'catalog.category-facets.version';

    private const VERSION_LOCK = 'catalog.generation.lock';

    public static function validVersion(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value)))
            && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    /** @return array{category: int, product: int} */
    public function versions(): array
    {
        $cached = Cache::many([self::CATEGORY_VERSION_KEY, self::PRODUCT_VERSION_KEY]);
        if (self::validVersion($cached[self::CATEGORY_VERSION_KEY])
            && self::validVersion($cached[self::PRODUCT_VERSION_KEY])) {
            return [
                'category' => (int) $cached[self::CATEGORY_VERSION_KEY],
                'product' => (int) $cached[self::PRODUCT_VERSION_KEY],
            ];
        }

        // A missing/evicted counter must never fall back to generation 1
        // while its old entries live.
        $store = Cache::getStore();
        if ($store instanceof RedisStore) {
            return $this->redisVersions($store);
        }

        return Cache::lock(self::VERSION_LOCK, 30)->block(10, fn (): array => $this->initialisedVersions());
    }

    public function productVersion(): int
    {
        return $this->readVersion(self::PRODUCT_VERSION_KEY, 'product');
    }

    public function categoryVersion(): int
    {
        return $this->readVersion(self::CATEGORY_VERSION_KEY, 'category');
    }

    private function readVersion(string $key, string $dimension): int
    {
        $value = Cache::get($key);

        return self::validVersion($value) ? (int) $value : $this->versions()[$dimension];
    }

    /** Only call while holding VERSION_LOCK. @return array{category: int, product: int} */
    private function initialisedVersions(): array
    {
        $cached = Cache::many([self::CATEGORY_VERSION_KEY, self::PRODUCT_VERSION_KEY]);

        foreach ([self::CATEGORY_VERSION_KEY, self::PRODUCT_VERSION_KEY] as $key) {
            if (! self::validVersion($cached[$key])) {
                // Preserve the integer key format, but initialise from a fresh
                // high-entropy namespace rather than reviving an old sequence.
                $cached[$key] = $this->newVersion();
                $this->storeVersion($key, $cached[$key]);
            }
        }

        return [
            'category' => (int) $cached[self::CATEGORY_VERSION_KEY],
            'product' => (int) $cached[self::PRODUCT_VERSION_KEY],
        ];
    }

    private function storeVersion(string $key, int $version): void
    {
        if (! Cache::forever($key, $version)) {
            throw new RuntimeException('Could not publish the catalogue cache generation.');
        }
    }

    public function versionSuffix(): string
    {
        $versions = $this->versions();

        return $versions['category'].'.'.$versions['product'];
    }

    public function flush(): void
    {
        $old = $this->advance(self::PRODUCT_VERSION_KEY, 'product');
        $this->forgetKnownKeys($old);
    }

    /** Advance facets/assignments independently of direct product changes. */
    public function flushCategory(): int
    {
        $old = $this->advance(self::CATEGORY_VERSION_KEY, 'category');
        $this->forgetKnownKeys($old);

        return $old['category'];
    }

    /** @return array{category: int, product: int} */
    private function advance(string $key, string $dimension): array
    {
        $store = Cache::getStore();
        if ($store instanceof RedisStore) {
            return $this->redisVersions($store, $dimension);
        }

        $lock = Cache::lock(self::VERSION_LOCK, 30);

        return $lock->block(10, function () use ($key, $dimension, $lock): array {
            $old = $this->initialisedVersions();
            $previous = $old[$dimension];

            // Advance before deleting the prior generation; a reader already
            // filling the old namespace can no longer publish a current result.
            $next = $previous < PHP_INT_MAX ? $previous + 1
                : $this->newVersion();
            if (! $lock->isOwnedByCurrentProcess()) {
                throw new RuntimeException('Catalogue generation lock expired before publication.');
            }
            $this->storeVersion($key, $next);

            return $old;
        });
    }

    private function newVersion(): int
    {
        return random_int(1_000_000_000_000_000, PHP_INT_MAX - 1_000_000);
    }

    /**
     * On the configured standalone Redis store, initialise both dimensions and
     * advance exactly one in one atomic script. No expiring writer lease can
     * allow a stalled process to overwrite the version of a later edit.
     *
     * @return array{category: int, product: int} The generation pair retired by the write, or current pair on read.
     */
    private function redisVersions(RedisStore $store, ?string $advance = null): array
    {
        $connection = $store->connection();
        $packed = $connection instanceof PhpRedisConnection
            && ($connection->serialized() || $connection->compressed());

        if (! $connection->isCluster() && ! $packed) {
            $script = <<<'LUA'
local function initialise(key, seed)
    local value = redis.call('GET', key)
    if not value or not string.match(value, '^[1-9]%d*$') or #value > 19
        or (#value == 19 and value > '9223372036854775807') then
        redis.call('SET', key, seed)
        value = seed
    end
    return value
end
local category = initialise(KEYS[1], ARGV[1])
local product = initialise(KEYS[2], ARGV[2])
local selected = tonumber(ARGV[3])
if selected > 0 then
    local value = selected == 1 and category or product
    if value == '9223372036854775807' then
        redis.call('SET', KEYS[selected], ARGV[4])
    else
        redis.call('INCR', KEYS[selected])
        redis.call('PERSIST', KEYS[selected])
    end
end
return {category, product}
LUA;
            // Do not convert the version to a Redis Lua number: Lua doubles
            // cannot represent every 64-bit counter exactly. INCR operates on
            // the Redis integer; the previous generations are bulk strings.
            try {
                $old = $connection->eval(
                    $script,
                    2,
                    $store->getPrefix().self::CATEGORY_VERSION_KEY,
                    $store->getPrefix().self::PRODUCT_VERSION_KEY,
                    (string) $this->newVersion(),
                    (string) $this->newVersion(),
                    $advance === 'category' ? '1' : ($advance === 'product' ? '2' : '0'),
                    (string) $this->newVersion(),
                );

                if (is_array($old) && self::validVersion($old[0] ?? null) && self::validVersion($old[1] ?? null)) {
                    return ['category' => (int) $old[0], 'product' => (int) $old[1]];
                }

                throw new RuntimeException('Could not publish the Redis catalogue generation.');
            } catch (\Throwable $error) {
                // A cluster proxy can enforce slots without advertising a
                // cluster-aware Laravel connection. CAS below uses one key.
                if (! str_contains(strtoupper($error->getMessage()), 'CROSSSLOT')) {
                    throw $error;
                }
            }
        }

        // Cluster and custom phpredis serialization/compression: use a
        // one-key compare-and-set script on the exact packed value. This still
        // prevents a stale writer from publishing after another advancement.
        return [
            'category' => $this->redisCompareAndSet($store, self::CATEGORY_VERSION_KEY, $advance === 'category'),
            'product' => $this->redisCompareAndSet($store, self::PRODUCT_VERSION_KEY, $advance === 'product'),
        ];
    }

    private function redisCompareAndSet(RedisStore $store, string $key, bool $advance): int
    {
        $connection = $store->connection();
        $prefixedKey = $store->getPrefix().$key;
        $script = <<<'LUA'
local value = redis.call('GET', KEYS[1])
if (ARGV[1] == '0' and value) or (ARGV[1] == '1' and value ~= ARGV[2]) then
    return 0
end
redis.call('SET', KEYS[1], ARGV[3])
return 1
LUA;
        $pack = static fn (mixed $value): mixed => $connection instanceof PhpRedisConnection
            ? $connection->pack([$value])[0] : (string) $value;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $value = Cache::get($key);
            $valid = self::validVersion($value);
            if ($valid && ! $advance) {
                return (int) $value;
            }

            $old = $valid ? (int) $value : $this->newVersion();
            $next = $advance
                ? ($old < PHP_INT_MAX ? $old + 1 : $this->newVersion())
                : $old;
            $expected = $value === null ? '' : $pack($value);
            $replacement = $pack($next);
            $arguments = [$script, 1, $prefixedKey, $value === null ? '0' : '1', $expected, $replacement];
            $write = static fn () => $connection->eval(...$arguments);
            $result = $connection instanceof PhpRedisConnection
                ? $connection->withoutSerializationOrCompression($write) : $write();
            if ((int) $result === 1) {
                return $old;
            }

            usleep(1_000);
        }

        throw new RuntimeException('Concurrent Redis catalogue generation update could not be published.');
    }

    public static function summaryKey(string $suffix): string
    {
        return 'catalog.product-summaries.'.$suffix;
    }

    public static function featuredKey(string $suffix, ?int $limit): string
    {
        return 'catalog.homepage-featured.'.$suffix.'.'.($limit ?? 'all');
    }

    public static function latestKey(string $suffix, int $limit): string
    {
        return 'catalog.homepage-latest.'.$suffix.'.'.$limit;
    }

    public static function bestSellingKey(string $suffix, int $limit): string
    {
        return 'catalog.homepage-best-selling.'.$suffix.'.'.$limit;
    }

    /** @param array{category: int, product: int} $old */
    private function forgetKnownKeys(array $old): void
    {
        $suffix = $old['category'].'.'.$old['product'];
        $keys = [];
        $add = static function (string $version) use (&$keys): void {
            $keys[] = self::summaryKey($version);
            $keys[] = self::featuredKey($version, null);
            foreach (range(1, 24) as $limit) {
                $keys[] = self::featuredKey($version, $limit);
                $keys[] = self::latestKey($version, $limit);
                $keys[] = self::bestSellingKey($version, $limit);
            }
        };

        // Include pre-market and pre-product-version keys. All configured
        // markets, even disabled ones, may still have unexpired entries.
        $add($suffix);
        $add((string) $old['category']);
        foreach (MarketContext::configuredCurrencyCodes() as $currency) {
            $marketSuffix = $suffix.'.'.$currency;
            $add($marketSuffix);

            // The old featured reader appended its currency a second time.
            $keys[] = self::featuredKey($marketSuffix.'.'.$currency, null);
            foreach (range(1, 24) as $limit) {
                $keys[] = self::featuredKey($marketSuffix.'.'.$currency, $limit);
            }
        }

        // The remaining dynamic category/facet/filter keys have finite TTLs.
        // Laravel's deleteMultiple batches Redis deletes using a pipeline, safely
        // falling back to per-key deletes for cluster and other drivers.
        foreach (array_chunk(array_values(array_unique($keys)), 128) as $batch) {
            Cache::deleteMultiple($batch);
        }
    }

    /**
     * Read-your-writes within an actual transaction without publishing
     * uncommitted data to the shared cache. Laravel's test transaction manager
     * already distinguishes its rollback-only fixture wrapper from business
     * transactions through callbackApplicableTransactions().
     */
    public static function hasUncommittedChanges(): bool
    {
        if (DB::transactionLevel() === 0) {
            return false;
        }

        $connection = DB::connection()->getName();

        return app('db.transactions')->callbackApplicableTransactions()
            ->contains(static fn ($transaction): bool => $transaction->connection === $connection);
    }

    public static function remember(string $key, mixed $ttl, callable $callback): mixed
    {
        return self::hasUncommittedChanges() ? $callback() : Cache::remember($key, $ttl, $callback);
    }
}
