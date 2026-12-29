<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Storefront\ProductCatalogService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogListingEfficiencyTest extends TestCase
{
    use RefreshDatabase;

    // The current demo catalogue is authored in GBP, matching the actual master default.
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, ProductSeeder::class]);
    }

    public function test_page_and_results_fragment_agree_without_loading_editorial_relations_in_fragment(): void
    {
        $url = route('categories.show', ['slug' => 'custom-jerseys', 'sort' => 'name-asc']);
        $page = $this->get($url)->assertOk();
        $ids = $page->viewData('products')->pluck('id')->all();
        $this->assertNotEmpty($ids);

        DB::enableQueryLog();
        $results = $this->get($url, ['X-Storefront-Partial' => 'product-results'])->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode('\n');
        DB::disableQueryLog();
        $this->assertSame($ids, $results->viewData('products')->pluck('id')->all());
        $this->assertStringNotContainsString('category_content_blocks', $queries);
        $this->assertStringNotContainsString('category_faqs', $queries);
        $this->assertStringContainsString('private', $results->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $results->headers->get('Cache-Control'));
        $this->get($url.'&q=nonexistent-catalog-lookup', ['X-Storefront-Partial' => 'product-results'])
            ->assertOk()->assertSee('No matching products')->assertSee(route('categories.show', 'custom-jerseys'));
    }

    public function test_hidden_branch_does_not_contribute_solely_assigned_products_to_public_parent(): void
    {
        $leaf = Category::query()->where('slug', 'basketball-jerseys')->firstOrFail();
        $product = Product::query()->published()->firstOrFail()->replicate();
        $product->forceFill([
            'name' => 'Test branch-only product', 'slug' => 'test-branch-only-product', 'sku' => 'TEST-BRANCH-ONLY',
            'category_id' => $leaf->id, 'subcategory_id' => null,
        ])->save();
        $product->categories()->attach($leaf->id);
        $leaf->update(['is_visible_in_catalog' => false]);
        app(CategoryTreeService::class)->flushCache();

        $partial = ['X-Storefront-Partial' => 'product-results'];
        $this->get(route('categories.show', 'custom-jerseys'), $partial)
            ->assertOk()->assertDontSee($product->name);
        $this->get(route('categories.show', $leaf->slug))->assertNotFound();
        // Hiding a category is not the same as unpublishing an independently published product.
        $this->get(route('products.index', ['q' => $product->name]), $partial)->assertOk()->assertSee($product->name);
    }

    public function test_scalar_facets_and_zero_metrics_are_preserved_for_empty_scope(): void
    {
        $catalog = app(ProductCatalogService::class);
        $empty = $catalog->commonFilterOptions(Product::query()->published()->whereKey(-1));
        $this->assertSame([], $empty['moq']);
        $this->assertSame([], $empty['product_types']);
        $this->assertSame([], $empty['rating_options']);
        $this->assertSame([], $empty['customization']);
        $this->assertSame(0, $empty['price_floor']);
        $this->assertSame(100, $empty['price_ceiling']);
        $base = Product::query()->published();
        $values = $catalog->commonFilterOptions(clone $base, true);
        $this->assertSame($base->count(), array_sum(array_column($values['moq'], 'count')));
    }
}
