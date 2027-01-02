<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CatalogPartialStateTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    public function test_async_catalog_state_matches_full_page_and_uses_normalized_array_filters(): void
    {
        $parent = $this->category('teamwear');
        $socks = $this->category('socks', $parent);
        $jerseys = $this->category('jerseys', $parent);

        foreach (range(1, 6) as $i) {
            $category = $i <= 3 ? $socks : $jerseys;
            Product::query()->create([
                'category_id' => $category->id,
                'name' => 'Basketball fixture '.$i,
                'slug' => 'basketball-fixture-'.$i,
                'sku' => 'BASKETBALL-FIXTURE-'.$i,
                'status' => 'active',
                'is_active' => true,
                'currency' => 'GBP',
                'base_price' => 10 + $i,
                'minimum_quantity' => 1,
                'sort_order' => $i,
            ]);
        }
        app(CategoryTreeService::class)->flushCache();

        $this->get(route('products.index', ['q' => 'basketball']))
            ->assertOk()->assertSee('6 results')->assertSee('1 filter active');

        $url = route('products.index', [
            'q' => 'basketball',
            'categories' => [$socks->id],
            'sort' => 'price-low',
        ]);
        $full = $this->get($url)->assertOk();
        $partial = $this->partial($url);
        $full->assertSee('3 results')->assertSee('2 filters active');
        $partial->assertSee('3 results')->assertSee('2 filters active')
            ->assertSee('data-catalog-state-part="mobile-count"', false)
            ->assertSee('data-catalog-state-part="heading"', false)
            ->assertDontSee('Basketball fixture 4');
        $state = $this->state($partial);
        $this->assertSame([$socks->id], $state['categories']);
        $this->assertSame('basketball', $state['q']);
        $this->assertSame('price-low', $state['sort']);

        $none = $this->partial(route('products.index', ['q' => '<not-found>']));
        $none->assertSee('0 results')->assertSee('1 filter active')
            ->assertSee('Search: &lt;not-found&gt;', false)->assertSee('No products found');
        $this->assertSame('<not-found>', $this->state($none)['q']);

        $clear = $this->partial(route('products.index'));
        $clear->assertSee('6 results')->assertDontSee('filter active')->assertDontSee('filters active');
        $this->assertSame([], $this->state($clear)['categories']);
        $this->assertSame('', $this->state($clear)['q']);

        $categoryUrl = route('categories.show', ['slug' => $parent->slug, 'subcategory' => [$socks->id]]);
        $category = $this->partial($categoryUrl);
        $category->assertSee('3 results')->assertSee('1 filter active')->assertDontSee('Basketball fixture 4');
        $this->assertSame([$socks->id], $this->state($category)['subcategory']);
    }

    public function test_sale_partial_updates_both_neutral_counts_even_with_no_eligible_products(): void
    {
        $url = route('sale.index', ['q' => 'absent']);
        $this->get($url)->assertOk()->assertSee('0 results')->assertSee('1 filter active');
        $fragment = $this->partial($url);
        $fragment->assertSee('data-catalog-state-part="sale-count"', false)
            ->assertSee('0 results')->assertSee('1 filter active')->assertSee('No sale products found');
        $this->assertSame('absent', $this->state($fragment)['q']);

        $this->partial(route('sale.index'))->assertSee('0 results')->assertDontSee('filter active');
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        return Category::query()->create([
            'parent_id' => $parent?->id,
            'name' => ucfirst($name),
            'slug' => $name,
            'category_type' => 'standard',
            'display_type' => 'collection',
            'page_template' => 'product_grid',
            'status' => 'active',
            'is_active' => true,
            'is_visible_in_catalog' => true,
            'is_visible_in_menu' => true,
            'description' => $name.' fixture',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => $name,
            'cta_label' => 'View Category',
        ]);
    }

    private function partial(string $url): TestResponse
    {
        return $this->get($url, ['X-Storefront-Partial' => 'product-results'])->assertOk();
    }

    private function state(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/<template data-product-catalog-state\s+data-filters="([^"]*)"/', $response->getContent(), $match));
        return json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);
    }
}
