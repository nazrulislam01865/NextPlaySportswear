<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Storefront\CategoryCatalogService;
use App\Services\Storefront\ProductCatalogCacheService;
use App\Services\Storefront\ProductCatalogService;
use App\Support\MarketContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ProductCatalogGenerationTest extends TestCase
{
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    protected function setUp(): void
    {
        parent::setUp();
        // Real application commits/rollbacks are required; the project test
        // bootstrap enforces an in-memory database before this migration.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    private function fixture(): array
    {
        $category = Category::create([
            'name' => 'Cache category', 'slug' => 'cache-category', 'category_type' => 'standard',
            'description' => 'Fixture category', 'image_url' => '', 'image_alt' => 'Fixture category',
            'cta_label' => 'View Category', 'display_type' => 'collection', 'page_template' => 'product_grid',
            'status' => 'active', 'is_active' => true, 'is_visible_in_catalog' => true, 'is_visible_in_menu' => true,
        ]);
        $product = Product::create([
            'name' => 'Cache product', 'slug' => 'cache-product', 'sku' => 'CACHE-FIXTURE',
            'base_price' => 12.50, 'currency' => 'GBP', 'minimum_quantity' => 1,
            'category_id' => $category->id, 'status' => 'active', 'is_active' => true, 'is_featured' => true,
            'price_table_headers' => ['Quantity', 'Price'], 'price_table_rows' => [['1+', '12.50']],
        ]);

        return [$category, $product];
    }

    private function keysFor(string $suffix, bool $oldFeatured = false): array
    {
        $keys = [ProductCatalogCacheService::summaryKey($suffix), ProductCatalogCacheService::featuredKey($suffix, null)];
        foreach (range(1, 24) as $limit) {
            $keys[] = ProductCatalogCacheService::featuredKey($suffix, $limit);
            $keys[] = ProductCatalogCacheService::latestKey($suffix, $limit);
            $keys[] = ProductCatalogCacheService::bestSellingKey($suffix, $limit);
        }

        if ($oldFeatured) {
            $currency = substr($suffix, strrpos($suffix, '.') + 1);
            $keys[] = ProductCatalogCacheService::featuredKey($suffix.'.'.$currency, null);
            foreach (range(1, 24) as $limit) {
                $keys[] = ProductCatalogCacheService::featuredKey($suffix.'.'.$currency, $limit);
            }
        }

        return $keys;
    }

    private function assertRetiredKeys(ProductCatalogCacheService $service, callable $flush): void
    {
        $versions = $service->versions();
        $previous = $service->versionSuffix();
        $keys = array_merge($this->keysFor($previous), $this->keysFor((string) $versions['category']));
        foreach (array_keys(MarketContext::configuredMarkets()) as $currency) {
            $keys = array_merge($keys, $this->keysFor($previous.'.'.$currency, true));
        }
        foreach ($keys as $key) {
            Cache::put($key, 'prior generation', 60);
        }
        $dynamic = 'catalog.products.complete-filter-options.master-color-v1.'.$previous.'.GBP.some-filter';
        $unrelated = 'unrelated-cache-data';
        Cache::put($dynamic, 'will expire', 60);
        Cache::put($unrelated, 'keep me', 60);

        $flush();

        foreach ($keys as $key) {
            self::assertNull(Cache::get($key), $key);
        }
        self::assertSame('keep me', Cache::get($unrelated));
        self::assertSame('will expire', Cache::get($dynamic));
        self::assertNotSame($previous, $service->versionSuffix());
    }

    public function test_every_configured_currency_including_disabled_and_every_limit_are_retired(): void
    {
        DB::table('invoice_currencies')->where('code', 'AUD')->update(['storefront_enabled' => false]);
        MarketContext::invalidateAvailability();

        $service = app(ProductCatalogCacheService::class);
        self::assertArrayHasKey('AUD', MarketContext::configuredMarkets());
        self::assertFalse(MarketContext::configuredMarkets()['AUD']['enabled']);
        $this->assertRetiredKeys($service, $service->flush(...));
        $this->assertRetiredKeys($service, $service->flushCategory(...));
    }

    public function test_missing_counter_does_not_revive_old_cache_and_current_reader_ignores_late_fills(): void
    {
        [, $product] = $this->fixture();
        $service = app(ProductCatalogCacheService::class);
        Cache::forever(ProductCatalogCacheService::PRODUCT_VERSION_KEY, 2);
        Cache::forever(ProductCatalogCacheService::CATEGORY_VERSION_KEY, 1);
        $old = ProductCatalogCacheService::summaryKey('1.2.GBP');
        Cache::put($old, [['title' => 'outdated fake']], 60);

        Cache::forget(ProductCatalogCacheService::PRODUCT_VERSION_KEY);
        $initialised = $service->productVersion();
        self::assertGreaterThan(2, $initialised);
        self::assertSame($initialised, $service->productVersion());
        $catalog = app(ProductCatalogService::class);
        self::assertSame($product->name, $catalog->all()[0]['title']);

        $priorKey = ProductCatalogCacheService::summaryKey($service->versionSuffix().'.GBP');
        DB::table('products')->where('id', $product->id)->update(['name' => 'Fresh product']);
        $service->flush();
        // Simulate a slow reader from before the mutation completing after cleanup.
        Cache::put($priorKey, [['title' => 'late stale fill']], 60);
        self::assertSame('Fresh product', $catalog->all()[0]['title']);

        Cache::forget(ProductCatalogCacheService::CATEGORY_VERSION_KEY);
        self::assertGreaterThan(1, $service->categoryVersion());
        self::assertSame('Fresh product', $catalog->all()[0]['title']);
    }

    public function test_actual_reader_keys_and_transactional_reads_do_not_poison_committed_caches(): void
    {
        [$category, $product] = $this->fixture();
        $service = app(ProductCatalogCacheService::class);
        $catalog = app(ProductCatalogService::class);
        $categories = app(CategoryCatalogService::class);
        $tree = app(CategoryTreeService::class);
        $readers = fn (): array => [$catalog->all(), $catalog->featured(null), $catalog->latest(7), $catalog->bestSelling(7)];

        $suffix = $service->versionSuffix().'.GBP';
        $before = $service->versions();
        foreach ($readers() as $cards) {
            self::assertSame('Cache product', $cards[0]['title']);
        }
        foreach ([
            ProductCatalogCacheService::summaryKey($suffix),
            ProductCatalogCacheService::featuredKey($suffix, null),
            ProductCatalogCacheService::latestKey($suffix, 7),
            ProductCatalogCacheService::bestSellingKey($suffix, 7),
        ] as $key) {
            self::assertTrue(Cache::has($key), $key);
        }
        self::assertFalse(Cache::has(ProductCatalogCacheService::featuredKey($suffix.'.GBP', null)));
        self::assertSame('Cache category', $tree->tree()->firstWhere('id', $category->id)->name);
        self::assertSame('Cache category', $categories->homepageCards([$category->id], 1)[0]['title']);

        DB::beginTransaction();
        try {
            DB::table('products')->where('id', $product->id)->update(['name' => 'Uncommitted product']);
            DB::table('categories')->where('id', $category->id)->update(['name' => 'Uncommitted category']);
            $tree->flushCache();
            self::assertSame($before, $service->versions());
            foreach ($readers() as $cards) {
                self::assertSame('Uncommitted product', $cards[0]['title']);
            }
            self::assertSame('Uncommitted category', $tree->tree()->firstWhere('id', $category->id)->name);
            self::assertSame('Uncommitted category', $categories->homepageCards([$category->id], 1)[0]['title']);
            self::assertSame('Cache product', Cache::get(ProductCatalogCacheService::summaryKey($suffix))[0]['title']);
        } finally {
            DB::rollBack();
        }
        self::assertSame($before, $service->versions());
        foreach ($readers() as $cards) {
            self::assertSame('Cache product', $cards[0]['title']);
        }
        self::assertSame('Cache category', $tree->tree()->firstWhere('id', $category->id)->name);
        self::assertSame('Cache category', $categories->homepageCards([$category->id], 1)[0]['title']);

        DB::transaction(function () use ($category, $tree): void {
            DB::table('categories')->where('id', $category->id)->update(['name' => 'Committed category']);
            $tree->flushCache();
        });
        self::assertSame(['category' => $before['category'] + 1, 'product' => $before['product']], $service->versions());
        self::assertSame('Committed category', $tree->tree()->firstWhere('id', $category->id)->name);
        self::assertSame('Committed category', $categories->homepageCards([$category->id], 1)[0]['title']);
    }

    public function test_admin_rename_advances_category_generation_once(): void
    {
        [$category] = $this->fixture();
        $service = app(ProductCatalogCacheService::class);
        $before = $service->versions();

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
        $this->put(route('admin.categories.update', $category), [
            'name' => 'Renamed category', 'slug' => $category->slug,
            'category_type' => 'standard', 'status' => 'active',
            'page_template' => 'product_grid', 'cta_label' => 'View Category',
            'default_product_sort' => 'featured',
            'is_visible_in_catalog' => '1', 'is_visible_in_menu' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        self::assertSame($before['category'] + 1, $service->categoryVersion());
        self::assertSame('Renamed category', $category->fresh()->name);
    }

    public function test_real_redis_parallel_initialization_and_generation_updates(): void
    {
        if (getenv('NEXTPLAY_TEST_REDIS') !== '1' || getenv('REDIS_HOST') !== '127.0.0.1'
            || ! preg_match('/^[0-9a-f]{64}$/D', (string) getenv('REDIS_PASSWORD'))
            || (int) getenv('REDIS_PORT') < 1024 || getenv('REDIS_URL')) {
            self::markTestSkipped('Run with a dedicated password-protected loopback Redis test instance.');
        }

        $prefix = 'catalog-generation-test-'.bin2hex(random_bytes(8)).'-';
        $endpoint = [
            'url' => null, 'host' => '127.0.0.1', 'username' => null,
            'port' => (int) getenv('REDIS_PORT'), 'password' => getenv('REDIS_PASSWORD'),
        ];
        config([
            'database.redis.client' => 'phpredis',
            'database.redis.default' => $endpoint + ['database' => 0],
            'database.redis.cache' => $endpoint + ['database' => 1],
            'cache.stores.redis.connection' => 'cache',
            'cache.stores.redis.lock_connection' => 'default',
            'cache.default' => 'redis', 'cache.prefix' => $prefix,
        ]);
        $service = app(ProductCatalogCacheService::class);

        $workers = function (array $dimensions, int $iterations) use ($prefix): array {
            return array_map(static function ($dimension) use ($prefix, $iterations): Process {
                $process = new Process([PHP_BINARY, base_path('tests/Support/catalog-generation-worker.php'), $prefix, $dimension, (string) $iterations]);
                $process->setTimeout(120);
                $process->start();
                return $process;
            }, $dimensions);
        };

        $initialisers = $workers(array_fill(0, 6, 'product'), 0);
        $initialized = [];
        foreach ($initialisers as $process) {
            self::assertSame(0, $process->wait(), $process->getErrorOutput());
            $initialized[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['first'];
        }
        self::assertCount(1, array_unique(array_map('serialize', $initialized)));
        $first = $service->versions();
        self::assertSame($first, $initialized[0]);

        $parallel = $workers(['product', 'category', 'product', 'category', 'product', 'category'], 10);
        $last = $first;
        $reads = 0;
        do {
            $snapshot = $service->versions();
            self::assertGreaterThanOrEqual($last['category'], $snapshot['category']);
            self::assertGreaterThanOrEqual($last['product'], $snapshot['product']);
            $last = $snapshot;
            $reads++;
            usleep(10_000);
        } while (collect($parallel)->contains(fn (Process $worker) => $worker->isRunning()));
        foreach ($parallel as $process) {
            self::assertSame(0, $process->wait(), $process->getErrorOutput());
        }
        self::assertGreaterThan(1, $reads);
        self::assertSame(['category' => $first['category'] + 30, 'product' => $first['product'] + 30], $service->versions());

        $this->assertRetiredKeys($service, $service->flush(...));
        $this->assertRetiredKeys($service, $service->flushCategory(...));

        // Redis Lua numbers cannot represent this integer exactly. The script
        // must preserve the original 64-bit value and advance by precisely one.
        Cache::forever(ProductCatalogCacheService::PRODUCT_VERSION_KEY, 9_007_199_254_740_993);
        $legacyLock = Cache::lock('catalog.generation.lock', 30);
        self::assertTrue($legacyLock->get());
        try {
            // A stalled pre-release lock holder cannot block the native atomic
            // Redis generation writer.
            $service->flush();
            self::assertSame(9_007_199_254_740_994, $service->productVersion());
        } finally {
            $legacyLock->release();
        }

        Cache::put(ProductCatalogCacheService::summaryKey($service->versionSuffix().'.GBP'), 'old', 60);
        Cache::forget(ProductCatalogCacheService::PRODUCT_VERSION_KEY);
        self::assertNotSame(9_007_199_254_740_994, $service->productVersion());
        self::assertNotSame(1, $service->productVersion());

        // Custom phpredis PHP serialization uses packed CAS rather than raw
        // INCR, and must not change the values' Laravel cache representation.
        $client = Cache::getStore()->connection()->client();
        $previousSerializer = $client->getOption(\Redis::OPT_SERIALIZER);
        $previousCompression = $client->getOption(\Redis::OPT_COMPRESSION);
        try {
            $client->setOption(\Redis::OPT_SERIALIZER, \Redis::SERIALIZER_PHP);
            Cache::forever(ProductCatalogCacheService::PRODUCT_VERSION_KEY, 9_007_199_254_740_993);
            Cache::forever(ProductCatalogCacheService::CATEGORY_VERSION_KEY, 7);
            $service->flush();
            $service->flushCategory();
            self::assertSame(['category' => 8, 'product' => 9_007_199_254_740_994], $service->versions());
            Cache::forget(ProductCatalogCacheService::PRODUCT_VERSION_KEY);
            self::assertGreaterThan(1, $service->productVersion());

            if (defined('Redis::COMPRESSION_LZF') && $client->setOption(\Redis::OPT_COMPRESSION, \Redis::COMPRESSION_LZF)) {
                Cache::forever(ProductCatalogCacheService::PRODUCT_VERSION_KEY, 9_007_199_254_740_993);
                Cache::forever(ProductCatalogCacheService::CATEGORY_VERSION_KEY, 7);
                $service->flush();
                $service->flushCategory();
                self::assertSame(['category' => 8, 'product' => 9_007_199_254_740_994], $service->versions());
                Cache::forget(ProductCatalogCacheService::CATEGORY_VERSION_KEY);
                self::assertGreaterThan(1, $service->categoryVersion());
            }
        } finally {
            $client->setOption(\Redis::OPT_COMPRESSION, $previousCompression);
            $client->setOption(\Redis::OPT_SERIALIZER, $previousSerializer);
        }
    }
}
