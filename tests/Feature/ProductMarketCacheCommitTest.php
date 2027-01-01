<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Catalog\ProductProductionMethodBulkService;
use App\Services\Storefront\ProductCatalogCacheService;
use App\Services\Storefront\ProductCatalogService;
use App\Support\MarketContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class ProductMarketCacheCommitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Commit and rollback must really occur, not be simulated by the test
        // harness' RefreshDatabase transaction. TestCase enforces SQLite :memory:.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->configureStorefrontDefaultFixture('GBP');
    }

    private function product(string $suffix = ''): Product
    {
        $product = Product::query()->create([
            'name' => 'Cache commit jersey'.$suffix, 'sku' => 'CACHE-COMMIT-JERSEY'.$suffix,
            'slug' => 'cache-commit-jersey'.$suffix,
            'status' => 'active', 'is_active' => true, 'is_featured' => true, 'currency' => 'GBP',
            'minimum_quantity' => 1, 'base_price' => 22.90, 'price_table_headers' => ['Quantity', 'Product price'],
            'price_table_rows' => [['1+', '22.90']], 'price_table_highlight_column' => 1,
        ]);
        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('13.20')]);

        return $product;
    }

    private function book(string $price): array
    {
        return ['general' => [
            'headers' => ['Quantity', 'Product price'],
            'rows' => [['1+', $price]],
            'ranges' => [['minimum_quantity' => 1, 'maximum_quantity' => null]],
            'highlight_column' => 1,
        ], 'adjustments' => []];
    }

    private function version(): int
    {
        return app(ProductCatalogCacheService::class)->productVersion();
    }

    /** Exercise the actual cached public collections from a fresh service instance in each market. */
    private function prices(Product $product, string $market): array
    {
        return MarketContext::runWith($market, static function () use ($product): array {
            $catalog = app(ProductCatalogService::class);
            $collections = [
                $catalog->all(), $catalog->featured(null), $catalog->latest(4), $catalog->bestSelling(4),
            ];
            $prices = [];
            foreach ($collections as $products) {
                $card = collect($products)->firstWhere('id', $product->id);
                self::assertNotNull($card);

                $prices[] = (float) $card['display_unit_price'];
            }

            return $prices;
        });
    }

    public function test_direct_price_sync_refreshes_warmed_collections_once_and_keeps_the_other_price_book(): void
    {
        $product = $this->product();
        self::assertSame([22.9, 22.9, 22.9, 22.9], $this->prices($product, 'GBP'));
        self::assertSame([13.2, 13.2, 13.2, 13.2], $this->prices($product, 'USD'));
        $before = $this->version();

        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('17.41')]);

        self::assertSame($before + 1, $this->version());
        self::assertSame([22.9, 22.9, 22.9, 22.9], $this->prices($product, 'GBP'));
        self::assertSame([17.41, 17.41, 17.41, 17.41], $this->prices($product, 'USD'));
        self::assertSame('22.90', $product->fresh()->base_price);
        self::assertSame('17.41', $product->marketPrices()->where('currency', 'USD')->firstOrFail()->base_price);
    }

    public function test_outer_commit_coalesces_nested_writes_and_never_publishes_rolled_back_changes(): void
    {
        $product = $this->product();
        $before = $this->version();
        self::assertSame([13.2, 13.2, 13.2, 13.2], $this->prices($product, 'USD'));

        DB::beginTransaction();
        try {
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('18.22')]);
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('19.33')]);
            self::assertSame($before, $this->version());
        } finally {
            DB::rollBack();
        }
        self::assertSame($before, $this->version());
        self::assertSame([13.2, 13.2, 13.2, 13.2], $this->prices($product, 'USD'));

        DB::transaction(function () use ($product, $before): void {
            // This nested transaction is acknowledged by the inner sync but
            // rolled back at its savepoint. A subsequent valid write must
            // still trigger the root transaction's notification.
            try {
                DB::transaction(function () use ($product): void {
                    ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('80.00')]);
                    throw new RuntimeException('Discard the nested edit');
                });
            } catch (RuntimeException $e) {
                self::assertSame('Discard the nested edit', $e->getMessage());
            }

            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('18.22')]);
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('19.33')]);
            self::assertSame($before, $this->version());
        });

        self::assertSame($before + 1, $this->version());
        self::assertSame([19.33, 19.33, 19.33, 19.33], $this->prices($product, 'USD'));
        self::assertSame([22.9, 22.9, 22.9, 22.9], $this->prices($product, 'GBP'));

        // A committed outer transaction containing only discarded writes
        // must not trigger a generation change either.
        $before = $this->version();
        DB::transaction(function () use ($product): void {
            DB::beginTransaction();
            try {
                ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('90.00')]);
            } finally {
                DB::rollBack();
            }
        });
        self::assertSame($before, $this->version());
        self::assertSame([19.33, 19.33, 19.33, 19.33], $this->prices($product, 'USD'));
    }

    public function test_a_cold_reader_cannot_publish_uncommitted_price_data_and_an_existing_reader_refreshes_after_rollback(): void
    {
        $product = $this->product();
        $before = $this->version();
        $catalog = app(ProductCatalogService::class);
        $price = static fn (): float => MarketContext::runWith('USD', static fn (): float =>
            (float) collect($catalog->all())->firstWhere('id', $product->id)['display_unit_price']);

        // No catalogue result has been warmed at this point. A read inside
        // the outer transaction sees its own write but must not share it.
        DB::beginTransaction();
        try {
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('91.23')]);
            self::assertSame(91.23, $price());
        } finally {
            DB::rollBack();
        }
        self::assertSame($before, $this->version());
        self::assertSame(13.2, $price());
        self::assertSame([13.2, 13.2, 13.2, 13.2], $this->prices($product, 'USD'));

        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('19.88')]);
        self::assertSame($before + 1, $this->version());
        self::assertSame(19.88, $price());
    }

    public function test_direct_model_price_and_stock_writes_and_refresh_managed_share_one_generation(): void
    {
        $product = $this->product();
        $this->prices($product, 'GBP');
        $before = $this->version();

        DB::transaction(function () use ($product, $before): void {
            $product->update([
                'base_price' => 27.11, 'price_table_rows' => [['1+', '27.11']],
                'track_inventory' => true, 'stock_quantity' => 17, 'allow_backorder' => false,
            ]);
            ProductMarketPricing::refreshManaged($product);
            self::assertSame($before, $this->version());
        });

        self::assertSame($before + 1, $this->version());
        self::assertSame([27.11, 27.11, 27.11, 27.11], $this->prices($product, 'GBP'));
        self::assertSame([13.2, 13.2, 13.2, 13.2], $this->prices($product, 'USD'));

        $before = $this->version();
        $product->refresh()->update(['stock_quantity' => 16]);
        self::assertSame($before + 1, $this->version());
        $card = collect(app(ProductCatalogService::class)->all())->firstWhere('id', $product->id);
        self::assertSame(16, (int) $card['stock_quantity']);

        $before = $this->version();
        $product->update(['stock_quantity' => 16]);
        self::assertSame($before, $this->version());

        // Independent tooling may persist a previously validated book model
        // directly, not through the HTTP form. It must refresh the published
        // product summaries even though the ready/enabled flags did not change.
        $regional = $product->marketPrices()->where('currency', 'USD')->firstOrFail();
        $data = $regional->data;
        $data['general']['rows'][0][1] = '15.13';
        $data['general']['price_tiers'][0]['unit'] = '15.13';
        $regional->update(['data' => $data, 'base_price' => '15.13', 'listing_price' => '15.13']);
        self::assertSame($before + 1, $this->version());
        self::assertSame([15.13, 15.13, 15.13, 15.13], $this->prices($product, 'USD'));
    }

    public function test_real_admin_product_editor_advances_the_product_generation_once_and_validation_does_not_advance_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
        $payload = [
            'name' => 'Cache admin jersey', 'slug' => 'cache-admin-jersey', 'sku' => 'CACHE-ADMIN-JERSEY',
            'status' => 'active', 'is_active' => 1, 'is_featured' => 1, 'product_profile' => 'standard',
            'currency' => 'GBP', 'price_table_headers' => ['Quantity', 'Product price'],
            'price_table_rows' => [['1+', '22.90']],
            'price_table_ranges' => [['minimum_quantity' => 1, 'maximum_quantity' => null]],
            'market_editor_present' => 1, 'market_default_currency' => 'GBP',
            'market_form_currency' => 'GBP', 'market_enabled' => ['GBP', 'USD'],
            'market_books_json' => json_encode(['USD' => $this->book('13.20')], JSON_THROW_ON_ERROR),
        ];
        $before = $this->version();
        $this->post(route('admin.products.store'), $payload)->assertSessionHasNoErrors();
        self::assertSame($before + 1, $this->version());

        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $this->prices($product, 'USD');
        $before = $this->version();
        $payload['market_books_json'] = json_encode(['USD' => $this->book('25.75')], JSON_THROW_ON_ERROR);
        $this->put(route('admin.products.update', $product), $payload)->assertSessionHasNoErrors();
        self::assertSame($before + 1, $this->version());
        self::assertSame('25.75', $product->marketPrices()->where('currency', 'USD')->firstOrFail()->base_price);

        $before = $this->version();
        $payload['market_default_currency'] = 'EUR';
        $this->put(route('admin.products.update', $product), $payload)->assertSessionHasErrors('market_default_currency');
        self::assertSame($before, $this->version());
        self::assertSame('25.75', $product->marketPrices()->where('currency', 'USD')->firstOrFail()->base_price);
    }

    public function test_rejected_pricing_service_input_keeps_both_books_and_the_cache_generation(): void
    {
        $product = $this->product();
        $before = $this->version();
        try {
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('INVALID')]);
            self::fail('The invalid price must be rejected.');
        } catch (ValidationException) {
            self::assertSame($before, $this->version());
        }
        self::assertSame('22.90', $product->fresh()->base_price);
        self::assertSame('13.20', $product->marketPrices()->where('currency', 'USD')->firstOrFail()->base_price);
    }

    public function test_combined_fabric_import_is_read_only_in_preview_and_commits_one_price_update_without_overwriting_regional_amounts(): void
    {
        $product = $this->product();
        $product->update([
            'price_table_headers' => ['Quantity', 'Fabric', 'Product price'],
            'price_table_rows' => [['1+', 'Mesh', '22.90'], ['1+', 'Interlock', '26.40']],
            'price_table_highlight_column' => 2,
        ]);
        $before = $this->version();
        $args = ['--product-id' => [$product->id]];
        $this->artisan('products:split-fabric-pricing', $args)->assertSuccessful();
        self::assertSame($before, $this->version());
        self::assertSame(0, $product->fabricPriceTables()->count());

        $this->artisan('products:split-fabric-pricing', $args + ['--apply' => true])->assertSuccessful();
        self::assertSame($before + 1, $this->version());
        $tables = $product->fabricPriceTables()->with('tiers')->get();
        self::assertSame(['Mesh', 'Interlock'], $tables->pluck('fabric_label')->all());
        self::assertSame(['22.90', '26.40'], $tables->map(fn ($table) => $table->tiers->first()->unit_price)->all());
        $regional = $product->marketPrices()->where('currency', 'USD')->firstOrFail();
        self::assertSame('13.20', $regional->data['general']['rows'][0][1]);
        self::assertFalse($regional->ready); // no independently authored local fabric tables

        // The normalised product no longer contains an imported fabric column.
        $before = $this->version();
        $this->artisan('products:split-fabric-pricing', $args + ['--apply' => true])->assertSuccessful();
        self::assertSame($before, $this->version());
        self::assertSame(2, $product->fabricPriceTables()->count());
    }

    public function test_bulk_production_refresh_coalesces_multiple_managed_price_books(): void
    {
        $first = $this->product();
        $second = $this->product('-2');
        $first->update(['production_methods_enabled' => true]);
        $second->update(['production_methods_enabled' => true]);

        $before = $this->version();
        self::assertSame(2, app(ProductProductionMethodBulkService::class)->disable([$first->id, $second->id], null));
        self::assertSame($before + 1, $this->version());
        foreach ([$first, $second] as $product) {
            self::assertFalse($product->fresh()->production_methods_enabled);
            self::assertSame('22.90', $product->fresh()->base_price);
            self::assertSame('13.20', $product->marketPrices()->where('currency', 'USD')->firstOrFail()->base_price);
        }
    }

    public function test_direct_publication_changes_refresh_warmed_category_counts_only_after_commit(): void
    {
        $category = Category::query()->create([
            'name' => 'Cached category', 'slug' => 'cached-category', 'display_type' => 'collection',
            'category_type' => 'standard', 'page_template' => 'product_grid', 'status' => 'active',
            'description' => 'Cache count fixture', 'image_url' => '', 'image_alt' => 'Cached category',
            'cta_label' => 'View Category', 'sort_order' => 0,
            'is_active' => true, 'is_visible_in_catalog' => true, 'is_visible_in_menu' => true,
        ]);
        $product = $this->product();
        $product->categories()->attach($category->id, ['is_primary' => true, 'is_featured' => false, 'sort_order' => 0]);
        $tree = app(CategoryTreeService::class);
        $tree->rebuildClosure();
        $count = static fn (): int => (int) $tree->tree()->firstWhere('id', $category->id)->products_count;
        $versions = app(ProductCatalogCacheService::class);
        $beforeCategory = $versions->categoryVersion();
        self::assertSame(1, $count());

        $product->update(['stock_quantity' => 25]);
        self::assertSame($beforeCategory, $versions->categoryVersion());
        self::assertSame(1, $count());

        DB::beginTransaction();
        try {
            $product->update(['status' => 'draft']);
            self::assertSame($beforeCategory, $versions->categoryVersion());
            self::assertSame(0, $count());
        } finally {
            DB::rollBack();
        }
        self::assertSame($beforeCategory, $versions->categoryVersion());
        self::assertSame(1, $count());

        $product->refresh()->update(['status' => 'draft']);
        self::assertSame($beforeCategory + 1, $versions->categoryVersion());
        self::assertSame(0, $count());

        $product->update(['status' => 'active']);
        self::assertSame($beforeCategory + 2, $versions->categoryVersion());
        self::assertSame(1, $count());

        $product->delete();
        self::assertSame($beforeCategory + 3, $versions->categoryVersion());
        self::assertSame(0, $count());

        $product->restore();
        self::assertSame($beforeCategory + 4, $versions->categoryVersion());
        self::assertSame(1, $count());
    }

    public function test_cache_cleanup_needs_only_configured_codes_even_on_an_earlier_schema(): void
    {
        DB::table('invoice_currencies')->updateOrInsert(['code' => 'CAD'], [
            'name' => 'Canadian Dollar', 'sort_order' => 100, 'is_active' => false,
            'storefront_region' => 'CA', 'storefront_enabled' => false,
        ]);
        // The existing GBP catalogue migration calls cache cleanup before
        // this presentation-only column is added by a later migration.
        Schema::table('invoice_currencies', static fn (Blueprint $table) => $table->dropColumn('storefront_flag_path'));
        MarketContext::invalidateAvailability();
        self::assertContains('CAD', MarketContext::configuredCurrencyCodes());

        $cache = app(ProductCatalogCacheService::class);
        $oldKey = ProductCatalogCacheService::summaryKey($cache->versionSuffix().'.CAD');
        Cache::put($oldKey, ['old'], 600);
        $before = $cache->productVersion();
        $cache->flush();
        self::assertSame($before + 1, $cache->productVersion());
        self::assertNull(Cache::get($oldKey));
    }

    public function test_public_market_availability_rebuilds_when_the_generation_was_evicted(): void
    {
        $product = $this->product();
        self::assertContains('USD', MarketContext::availableCurrencies());
        $before = $this->version();

        // Simulate an independently evicted generation key while the old
        // availability result is still present. A generation of null
        // must not be accepted and accumulate old snapshots.
        Cache::forget(ProductCatalogCacheService::PRODUCT_VERSION_KEY);
        request()->attributes->remove('nextplay.available_markets');
        self::assertContains('USD', MarketContext::availableCurrencies());
        self::assertNotSame($before, $this->version());
        self::assertTrue(ProductCatalogCacheService::validVersion(Cache::get(ProductCatalogCacheService::PRODUCT_VERSION_KEY)));
    }
}
