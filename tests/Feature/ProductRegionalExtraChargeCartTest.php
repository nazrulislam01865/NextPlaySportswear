<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Shipping\ShippingMethodService;
use App\Services\Storefront\ProductCatalogService;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Integration: the actual persisted local extras feed the same price model and cart. */
class ProductRegionalExtraChargeCartTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function pricedProduct(): array
    {
        $headers = ['Quantity', 'Product price', 'Regular shipping'];
        $product = Product::create([
            'name' => 'Regional extra test', 'sku' => 'REG-EXTRAS-QA', 'slug' => 'regional-extra-test',
            'is_active' => true, 'status' => 'active', 'published_at' => now(),
            'currency' => 'GBP', 'base_price' => 10, 'minimum_quantity' => 1,
            'price_table_headers' => $headers, 'price_table_rows' => [['1+', '10.00', '1.00']],
            'price_table_highlight_column' => 1, 'is_customizable' => true,
            'sample_available' => true, 'sample_charge' => 0.50,
            'production_methods_enabled' => true, 'shipping_methods_enabled' => true,
        ]);
        $product->priceTiers()->create(['minimum_quantity' => 1, 'label' => '1+', 'unit_price' => 10]);
        $fabric = $product->optionGroups()->create([
            'name' => 'Fabric', 'code' => 'fabric', 'type' => 'buttons', 'display_mode' => 'customer',
            'is_active' => true,
        ]);
        $fabric->values()->create(['label' => 'Mesh', 'code' => 'mesh', 'price_adjustment' => 0, 'charge_type' => 'per_unit', 'is_active' => true, 'is_default' => true]);
        $print = $product->optionGroups()->create([
            'name' => 'Print', 'code' => 'print', 'type' => 'checkbox', 'display_mode' => 'customer',
            'is_active' => true,
        ]);
        $print->values()->create(['label' => 'Logo', 'code' => 'logo', 'price_adjustment' => 4, 'charge_type' => 'fixed_order', 'is_active' => true]);
        $size = $product->sizeGroups()->create(['name' => 'Adult', 'code' => 'adult', 'is_active' => true]);
        $size->sizes()->create(['label' => 'S', 'code' => 's', 'price_adjustment' => 0, 'is_active' => true]);
        $size->sizes()->create(['label' => 'M', 'code' => 'm', 'price_adjustment' => 1.50, 'is_active' => true]);
        $product->productionSpeeds()->create(['name' => 'Standard', 'code' => 'std', 'price_adjustment' => 0, 'minimum_quantity' => 1, 'minimum_days' => 2, 'maximum_days' => 3, 'is_active' => true]);
        $product->shippingMethods()->create(['name' => 'Regular shipping', 'code' => 'regular', 'price_adjustment' => .50, 'charge_type' => 'price_table', 'minimum_days' => 3, 'maximum_days' => 4, 'is_active' => true, 'is_default' => true]);
        $book = [
            'general' => ['headers' => $headers, 'rows' => [['1+', '20.00', '2.00']], 'highlight_column' => 1],
            'adjustments' => [
                'option:fabric:mesh' => '3.00', 'option:print:logo' => '0.00',
                'size:adult:s' => '0.00', 'size:adult:m' => '2.50',
                'production:std:1:open' => '0.75', 'shipping:regular:price_adjustment' => '0.40',
                'sample' => '1.20',
            ],
        ];
        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $book]);
        return [$product, $book];
    }

    private function payload(Product $product): array
    {
        return [
            'product_slug' => $product->slug, 'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => ['fabric' => 'mesh'], 'multi_selections' => ['print' => ['logo']],
                'quantities' => ['adult:s' => 1, 'adult:m' => 3],
                'production_speed' => 'std', 'shipping_method' => 'regular', 'sample_requested' => true,
            ], JSON_THROW_ON_ERROR),
        ];
    }

    public function test_local_zero_and_nonzero_extras_reach_real_product_and_cart_without_exchange(): void
    {
        [$product] = $this->pricedProduct();
        $this->assertTrue(ProductMarketPricing::book($product->fresh(), 'USD')->ready);
        $catalog = app(ProductCatalogService::class);
        $cart = app(CartService::class);
        foreach ([
            'GBP' => [0, 4, 1.50, 0, .50, .50, 40, 9, 6, 55],
            'USD' => [3, 0, 2.50, .75, .40, 1.20, 80, 23.70, 9.60, 113.30],
        ] as $currency => [$fabric, $print, $size, $production, $shipping, $sample, $subtotal, $customization, $shippingTotal, $total]) {
            MarketContext::runWith($currency, function () use ($product, $catalog, $cart, $currency, $fabric, $print, $size, $production, $shipping, $sample, $subtotal, $customization, $shippingTotal, $total) {
                $model = $catalog->findFullBySlug($product->slug);
                $this->assertSame($currency, $model['currency']);
                $this->assertFalse($model['market_price_incomplete']);
                $this->assertEquals($fabric, data_get(collect($model['option_groups'])->firstWhere('id', 'fabric'), 'values.0.price_delta'));
                $this->assertEquals($print, data_get(collect($model['option_groups'])->firstWhere('id', 'print'), 'values.0.price_delta'));
                $this->assertSame('fixed_order', data_get(collect($model['option_groups'])->firstWhere('id', 'print'), 'values.0.charge_type'));
                $this->assertEquals($size, collect($model['size_groups'][0]['sizes'])->firstWhere('code', 'm')['price_delta']);
                $this->assertEquals($production, $model['production_speeds'][0]['price_delta']);
                $this->assertEquals($shipping, $model['shipping_methods'][0]['extra_charge_per_piece']);
                $this->assertEquals($sample, $model['sample']['charge']);
                $result = $cart->store($this->payload($product));
                $this->assertTrue($result['checkout_ready'], (string) ($result['items'][0]['configuration_error'] ?? ''));
                $this->assertSame($currency, $result['currency']);
                $this->assertCount(1, $result['items']);
                $this->assertEqualsWithDelta($subtotal, $result['subtotal'], .001);
                $this->assertEqualsWithDelta($customization, $result['customization_total'], .001);
                $this->assertEqualsWithDelta($shippingTotal, $result['product_shipping_total'], .001);
                $this->assertEqualsWithDelta($total, $result['configured_items_total'], .001);
                $this->assertEqualsWithDelta($production * 4, app(ShippingMethodService::class)->productionWindow($result)['lines'][0]['amount'], .001);
            });
        }
        MarketContext::runWith('GBP', function () use ($cart) {
            $summary = $cart->summary();
            $this->assertCount(1, $summary['items']);
            $this->assertEqualsWithDelta(55, $summary['configured_items_total'], .001);
        });
        $this->assertSame('0.00', $product->optionGroups()->where('code', 'fabric')->firstOrFail()->values()->firstOrFail()->price_adjustment);
        $this->assertSame('4.00', $product->optionGroups()->where('code', 'print')->firstOrFail()->values()->firstOrFail()->price_adjustment);
    }

    public function test_missing_active_local_charge_never_becomes_free_or_rewrites_existing_cart_snapshot(): void
    {
        [$product, $book] = $this->pricedProduct();
        MarketContext::runWith('USD', function () use ($product, $book) {
            $cart = app(CartService::class);
            $created = $cart->store($this->payload($product));
            $this->assertTrue($created['checkout_ready']);
            $this->assertEqualsWithDelta(23.70, $created['items'][0]['customization_total'], .001);
            $stored = \App\Models\ShoppingCartItem::query()->where('product_slug', $product->slug)->firstOrFail();
            $savedAmounts = [$stored->unit_price, $stored->customization_total, $stored->line_total];
            $book['adjustments']['option:print:logo'] = null;
            ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $book]);
            $mapped = app(ProductCatalogService::class)->findFullBySlug($product->slug);
            $this->assertTrue($mapped['market_charge_incomplete']);
            $this->assertFalse($cart->summary()['checkout_ready']);
            $stored->refresh();
            $this->assertSame($savedAmounts, [$stored->unit_price, $stored->customization_total, $stored->line_total]);
            try {
                $cart->store($this->payload($product));
                $this->fail('An incomplete currency-specific charge was accepted.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
            $this->assertSame(4, (int) $stored->fresh()->quantity);
        });
    }
}
