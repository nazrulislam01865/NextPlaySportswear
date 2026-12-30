<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Storefront\HomepageSectionService;
use App\Services\Storefront\ProductCatalogService;
use App\Support\HomepageSectionRegistry;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HomepageGearPaginationTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        HomepageSectionRegistry::ensureRows();
        $this->freezeTime();
    }

    private function product(int $i, array $attributes = []): Product
    {
        return Product::query()->create(array_replace([
            'name' => "Catalog gear {$i}", 'slug' => "catalog-gear-{$i}", 'sku' => "CATALOG-GEAR-{$i}",
            'currency' => 'GBP', 'base_price' => 31.11, 'minimum_quantity' => 1,
            'published_at' => now()->subDay(), 'sort_order' => 0, 'is_featured' => true,
            'status' => 'active', 'is_active' => true,
        ], $attributes));
    }

    private function ids(string $html): array
    {
        preg_match_all('/data-product-card\s+data-product-id="(\d+)"/', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    private function page(string $key, int $page, ?int $nextPage): array
    {
        $response = $this->getJson(route('home.gear', ['gear' => $key, 'gear_page' => $page]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('active', $key)
            ->assertJsonPath('page', $page)
            ->assertJsonPath('nextPage', $nextPage);

        return $this->ids($response->json('html'));
    }

    public function test_bare_home_and_each_requested_page_load_only_eight_then_disjoint_batches_of_sixteen(): void
    {
        // Deliberately identical sort ranks and timestamps; ID must break every tie.
        $visible = collect(range(1, 45))->map(fn ($i) => $this->product($i)->id)->reverse()->values();
        $this->product(46, ['is_featured' => false]);
        $this->product(47, ['status' => 'draft']);
        $this->product(48, ['is_active' => false]);
        $this->product(49, ['published_at' => now()->addDay()]);
        $this->product(50)->delete();

        $first = $this->get(route('home'))->assertOk()->getContent();
        $this->assertSame($visible->take(8)->all(), $this->ids($first));

        $this->assertSame($visible->take(8)->all(), $this->page('featured', 1, 2));
        $second = $this->page('featured', 2, 3);
        $this->assertSame($visible->slice(8, 16)->values()->all(), $second);
        $this->assertSame($second, $this->page('featured', 2, 3), 'Revisiting a page returns the same batch.');
        $this->assertSame($visible->slice(24, 16)->values()->all(), $this->page('featured', 3, 4));
        $this->assertSame($visible->slice(40)->values()->all(), $this->page('featured', 4, null));
        $this->assertSame([], $this->page('featured', 5, null));
        $this->assertSame([], $this->page('featured', 13, null), 'There is no artificial twelve-page cutoff.');

        $deep = $this->get(route('home', ['gear' => 'featured', 'gear_page' => 2]))->assertOk()->getContent();
        $this->assertSame($second, $this->ids($deep), 'Direct return or no-JS must not cumulatively load previous products.');
    }

    public function test_each_tab_has_its_own_stable_page_and_unknown_or_disabled_requested_tabs_restore_first_batch(): void
    {
        $all = collect(range(1, 42))->map(fn ($i) => $this->product($i, ['is_featured' => $i <= 22])->id)->reverse()->values();
        $this->assertSame($all->take(8)->all(), $this->page('latest', 1, 2));
        $this->assertSame($all->slice(8, 16)->values()->all(), $this->page('latest', 2, 3));
        $this->assertSame($all->slice(24, 16)->values()->all(), $this->page('latest', 3, 4));
        // With no paid sales, the best-selling tab uses the existing newest-picks fallback.
        $this->assertSame($all->take(8)->all(), $this->page('best-selling', 1, 2));
        $this->assertSame($all->slice(8, 16)->values()->all(), $this->page('best-selling', 2, 3));
        $featured = $all->slice(20)->values();
        $this->assertSame($featured->take(8)->all(), $this->page('featured', 1, 2));
        $this->assertSame($featured->slice(8)->values()->all(), $this->page('featured', 2, null));

        $fallback = $this->get(route('home', ['gear' => 'invalid', 'gear_page' => 2]))->assertOk()->getContent();
        $this->assertSame($featured->take(8)->all(), $this->ids($fallback));
        HomepageSection::query()->where('key','featured_products')->update(['is_active' => false]);
        app(HomepageSectionService::class)->flushCache();
        $this->getJson(route('home.gear', ['gear'=>'featured', 'gear_page'=>2]))->assertNotFound();
        $fallback = $this->get(route('home', ['gear' => 'featured', 'gear_page' => 2]))->assertOk()->getContent();
        $this->assertSame($all->take(8)->all(), $this->ids($fallback));
    }

    public function test_second_batch_uses_only_the_selected_market_price_book_with_missing_prices_still_view_only(): void
    {
        $product = $this->product(1);
        // This item lies in the second batch; all other products remain legacy GBP.
        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', [
            'USD' => ['general' => ['headers'=>['Quantity','Product price'], 'highlight_column'=>1, 'rows'=>[['1+', '72.22']]]],
        ]);
        foreach (range(2, 24) as $i) $this->product($i);
        $query = ['gear' => 'featured', 'gear_page' => 2];

        $gb = $this->withSession([MarketContext::SESSION_KEY => 'GBP'])->getJson(route('home.gear', $query))
            ->assertOk()->assertJsonPath('nextPage', null)->json('html');
        $us = $this->withSession([MarketContext::SESSION_KEY => 'USD'])->getJson(route('home.gear', $query))
            ->assertOk()->assertJsonPath('nextPage', null)->json('html');
        $this->assertSame($this->ids($gb), $this->ids($us));
        $this->assertCount(16, $this->ids($us));
        $this->assertStringContainsString('£31.11', $gb);
        $this->assertStringNotContainsString('72.22', $gb);
        $this->assertStringContainsString('$72.22', $us);
        $this->assertStringContainsString('Price unavailable', $us);
        $this->assertStringNotContainsString('31.11', $us);
    }

    public function test_second_batch_limits_sql_and_never_reads_or_projects_all_product_relations(): void
    {
        foreach (range(1, 62) as $i) $this->product($i);

        DB::enableQueryLog();
        try {
            $feed = app(ProductCatalogService::class)->homepageGear('featured', 2);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(16, $feed['products']);
        $this->assertSame(3, $feed['nextPage']);
        $batch = collect($queries)->filter(fn($q) =>
            str_contains(strtolower($q['query']), 'select "products"."id" from "products"')
            && str_contains(strtolower($q['query']), 'order by "products"."sort_order"'))->values();
        $this->assertCount(1, $batch);
        $this->assertStringContainsString('limit 17 offset 8', strtolower($batch[0]['query']));

        $cardRows = collect($queries)->first(fn ($q) =>
            str_contains(strtolower($q['query']), 'as card_description_prefix'));
        $this->assertNotNull($cardRows);
        $this->assertStringContainsString('substr(products.description_html, 1, 4096)', strtolower($cardRows['query']));
        $this->assertStringNotContainsString('select "products".*', strtolower($cardRows['query']));
        $this->assertStringNotContainsString('"products"."description_html"', $cardRows['query']);
        $this->assertStringNotContainsString(', "products"."specifications",', $cardRows['query']);
        $allSql = strtolower(implode("\n", array_column($queries, 'query')));
        foreach (['product_option_groups','product_option_values','product_size_groups','product_sizes',
            'product_fabric_price_tables','product_fabric_price_tiers','product_production_speeds','product_shipping_methods'] as $forbidden) {
            $this->assertStringNotContainsString('from "'.$forbidden.'"', $allSql);
        }
        $this->assertStringNotContainsString('select * from "product_market_prices"', $allSql);
        $this->assertStringNotContainsString('select * from "product_price_tiers"', $allSql);
        $this->assertArrayNotHasKey('description', $feed['products'][0]);
        $this->assertArrayNotHasKey('specifications', $feed['products'][0]);
        $this->assertArrayNotHasKey('customization_options', $feed['products'][0]);


        $market = collect($queries)->first(fn($q) => str_contains(strtolower($q['query']), 'from "product_market_prices"')
            && str_contains(strtolower($q['query']), '"product_market_prices"."product_id" in'));
        $this->assertNotNull($market);
        // SQLite Eloquent eager loading embeds the integer IDs in this clause.
        preg_match('/"product_market_prices"\."product_id" in \(([^)]+)\)/', $market['query'], $ids);
        $this->assertCount(16, explode(',', $ids[1]));
    }

    public function test_lite_homepage_cards_render_the_same_authored_sku_rating_image_and_price_as_central_cards(): void
    {
        $category = Category::query()->create(['name'=>'Team kits', 'slug'=>'team-kits', 'is_active'=>true,
            'status'=>'active','is_visible_in_catalog'=>true, 'description'=>'Team kits', 'image_url'=>'/images/category-placeholder.svg','image_alt'=>'Team kits']);
        $standard = $this->product(1, [
            'category_id' => $category->id,
            'short_description' => 'Merchant short description.',
            'description_html' => '<p>LONG PRODUCT BODY - NOT FOR GALLERY</p>',
            'badge_label' => 'NEW', 'badge_color' => 'navy',
            'specifications' => ['SKU' => 'Merchant-SKU-01', 'Material' => str_repeat('MATERIAL NOT FOR CARD ', 200)],
            'schema_json' => ['aggregateRating' => ['ratingValue' => '4.7', 'reviewCount' => '11']],
            'price_table_rows' => [['1–9','£31.11','£2.10'],['10+','£23.42','£0.71']],
            'price_table_highlight_column' => 1,
        ]);
        $standard->priceTiers()->create(['label'=>'1–9','minimum_quantity' => 1, 'maximum_quantity' => 9, 'unit_price'=>31.11]);
        $standard->priceTiers()->create(['label'=>'10+','minimum_quantity' => 10, 'unit_price'=>24.42, 'compare_at_price'=>20.00]);
        $standard->images()->create(['url'=>'/images/primary.webp','alt_text'=>'Primary real kit','sort_order'=>0,'is_primary'=>true]);
        $standard->images()->create(['url'=>'/images/primary.webp','alt_text'=>'Duplicate primary','sort_order'=>1]);
        $standard->images()->create(['url'=>'/images/hover.webp','alt_text'=>'Alternate view','sort_order'=>2]);
        $standard->images()->create(['url'=>'/images/not-for-card.webp','alt_text'=>'Detail view','sort_order'=>3]);

        $legacy = $this->product(2, [
            'short_description'=>null,
            'description_html'=>'<p>Legacy short fallback content for wishlist.</p>'.str_repeat(' Long body detail.', 1000),
            'specifications'=>[
                ['name'=>'Style Number','value'=>'Legacy-SKU-02'],
                ['label'=>'Rating','value'=>'4.6'],
                ['label'=>'Reviews','value'=>'9'],
            ],
        ]);
        $legacy->categories()->attach($category->id,['is_primary'=>true,'sort_order'=>1]);

        ProductMarketPricing::sync($standard, ['GBP','USD'], 'GBP', ['USD'=>[
            'general'=>['headers'=>['Quantity','Product price'], 'highlight_column'=>1, 'rows'=>[['1+', '72.22']]],
        ]]);
        foreach (['GBP','USD'] as $currency) {
            $this->withSession([MarketContext::SESSION_KEY=>$currency]);
            $expected = MarketContext::runWith($currency, function () use ($standard,$legacy) {
                $catalog = app(ProductCatalogService::class);
                $models = Product::query()->whereKey([$standard->id,$legacy->id])->orderByDesc('id')->with($catalog->listingRelations())->get();
                $products = $models->map(fn ($p) => $catalog->applySaleCampaignPricing($catalog->fromListingModel($p)))->all();
                return view('components.storefront.home.studio.gear-cards', ['products'=>$products])->render();
            });
            $actual = $this->getJson(route('home.gear',['gear'=>'featured']))->assertOk()->json('html');
            $this->assertSame($expected, $actual, "The {$currency} lightweight projection must preserve canonical card markup exactly.");
            foreach (['Merchant-SKU-01','Legacy-SKU-02','4.7','4.6','/images/hover.webp'] as $visible) {
                $this->assertStringContainsString($visible, $actual);
            }
            foreach (['LONG PRODUCT BODY - NOT FOR GALLERY','MATERIAL NOT FOR CARD','/images/not-for-card.webp'] as $heavy) {
                $this->assertStringNotContainsString($heavy, $actual);
            }
        }
    }

    public function test_invalid_page_and_old_refresh_requests_do_not_trigger_a_product_batch(): void
    {
        $this->product(1);
        foreach (['-1', '0', 'not-a-page', '1.5', '10001', '10000000000000000000'] as $bad) {
            $this->getJson(route('home.gear', ['gear' => 'featured', 'gear_page' => $bad]))->assertUnprocessable();
        }
        DB::enableQueryLog();
        try {
            $this->getJson(route('home.gear', ['gear'=>'latest','gear_page'=>2,'refresh'=>1]))
                ->assertUnprocessable();
            $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($q) =>
                str_contains(strtolower($q['query']), 'select "products"."id" from "products"')
                && str_contains(strtolower($q['query']), 'order by')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $home = $this->get(route('home', ['gear'=>'featured','gear_page'=>['1','2']]))->assertOk()->getContent();
        $this->assertCount(1, $this->ids($home));
    }
}
