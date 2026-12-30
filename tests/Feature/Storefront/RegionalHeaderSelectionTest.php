<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RegionalHeaderSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function product(string $slug, ?string $market = null, bool $ready = true): Product
    {
        $product = Product::query()->create(['name' => ucfirst($slug), 'sku' => strtoupper($slug),
            'slug' => $slug, 'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(),
            'currency' => 'GBP', 'base_price' => 20, 'minimum_quantity' => 1]);

        if ($market) {
            $table = $ready ? ['headers' => ['Quantity', 'Product price'],
                'rows' => [['1+', '15.00']], 'ranges' => [['min' => 1, 'max' => null]]] : [];
            ProductMarketPricing::sync($product, ['GBP', $market], 'GBP', [$market => ['general' => $table]]);
        }
        return $product;
    }

    public function test_switch_is_saved_and_header_is_shared_by_desktop_and_mobile(): void
    {
        $this->product('shared-jersey', 'USD');
        $this->get(route('faq'))->assertOk()
            ->assertSee('UK · GBP')->assertSee('id="np-drawer-region"', false)
            ->assertSee('name="currency" value="USD"', false)
            ->assertDontSee('name="currency" value="AUD"', false);

        $this->post(route('shopping-region.select'), ['currency' => 'USD', 'page' => 'faq'])
            ->assertStatus(303)->assertRedirect(route('faq'))->assertSessionHas(MarketContext::SESSION_KEY, 'USD');

        $response = $this->get(route('faq'))->assertOk()->assertSee('US · USD')
            ->assertSee('name="currency" value="GBP"', false)
            ->assertSee('nextplay:guest-wishlist:v1');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get(route('products.suggestions', ['q' => '']))->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    public function test_market_switch_stays_on_the_product_page_in_every_region(): void
    {
        $both = $this->product('available-jersey', 'USD');
        $onlyUsd = $this->product('uk-only-jersey');

        $this->post(route('shopping-region.select'), [
            'currency' => 'USD', 'page' => 'products.show', 'slug' => $both->slug,
        ])->assertStatus(303)->assertRedirect(route('products.show', ['slug' => $both->slug]));
        $this->post(route('shopping-region.select'), [
            'currency' => 'USD', 'page' => 'products.show', 'slug' => $onlyUsd->slug,
        ])->assertRedirect(route('products.show', ['slug' => $onlyUsd->slug]))->assertSessionHas('toast.type', 'info');
    }

    public function test_draft_or_unknown_region_cannot_switch_and_get_cannot_mutate(): void
    {
        $this->product('draft-jersey', 'AUD', false);
        foreach (['AUD', 'unknown'] as $currency) {
            $this->post(route('shopping-region.select'), ['currency' => $currency])
                ->assertStatus(303)->assertRedirect(route('home'))->assertSessionHasErrors('currency')
                ->assertSessionMissing(MarketContext::SESSION_KEY);
        }
        $this->get(route('shopping-region.select', ['currency' => 'GBP']))->assertStatus(405);
    }

    public function test_returns_are_local_and_checkout_returns_to_selected_cart(): void
    {
        $this->post(route('shopping-region.select'), ['currency' => 'GBP', 'page' => 'https://example.test/outside'])
            ->assertRedirect(route('home'));
        $this->post(route('shopping-region.select'), ['currency' => 'GBP', 'page' => 'checkout.review'])
            ->assertRedirect(route('cart.index'));
        $this->post(route('shopping-region.select'), ['currency' => 'GBP', 'page' => 'products.index', 'q' => 'team jersey'])
            ->assertRedirect(route('products.index', ['q' => 'team jersey']));
    }
}
