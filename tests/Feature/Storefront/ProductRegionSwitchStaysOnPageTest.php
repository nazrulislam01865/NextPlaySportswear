<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductRegionSwitchStaysOnPageTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool
    {
        return false;
    }

    public function test_switching_region_on_an_unpriced_product_stays_on_its_page(): void
    {
        $product = Product::query()->create(['name' => 'Uk only jersey', 'sku' => 'UK-ONLY-JERSEY',
            'slug' => 'uk-only-jersey', 'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(),
            'currency' => 'GBP', 'base_price' => 20, 'minimum_quantity' => 1]);
        Product::query()->create(['name' => 'Us jersey', 'sku' => 'US-JERSEY',
            'slug' => 'us-jersey', 'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(),
            'currency' => 'USD', 'base_price' => 25, 'minimum_quantity' => 1]);

        $this->post(route('shopping-region.select'), ['currency' => 'USD', 'page' => 'products.show', 'slug' => $product->slug])
            ->assertStatus(303)
            ->assertRedirect(route('products.show', ['slug' => $product->slug]))
            ->assertSessionHas('toast.type', 'info');

        $this->get(route('products.show', ['slug' => $product->slug]))->assertOk()
            ->assertSee('storefront-region-restore.js', false)
            ->assertSee('data-region-form', false);
    }
}
