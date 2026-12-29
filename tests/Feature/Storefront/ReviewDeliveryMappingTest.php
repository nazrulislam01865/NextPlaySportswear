<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\ShippingMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewDeliveryMappingTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_production_speed_and_both_shipping_approval_sources_render_on_a_real_product(): void
    {
        $this->withoutVite();
        $product = Product::create([
            'currency' => 'USD',
            'name' => 'Review uniform', 'slug' => 'review-uniform', 'sku' => 'TEST-REVIEW-DELIVERY',
            'status' => 'active', 'is_active' => true, 'is_customizable' => true, 'base_price' => 20,
            'production_methods_enabled' => true, 'shipping_methods_enabled' => true,
        ]);
        $product->productionSpeeds()->create([
            'name' => 'Local stitching', 'code' => 'local-stitch', 'price_adjustment' => 2,
            'minimum_days' => 2, 'maximum_days' => 4, 'is_active' => true,
        ]);
        $product->shippingMethods()->create([
            'name' => 'Local', 'code' => 'local', 'starts_after_artwork_approval' => false, 'is_active' => true,
        ]);
        $master = ShippingMethod::create(['name' => 'Master delivery', 'code' => 'review-master', 'starts_after_artwork_approval' => true, 'is_active' => true]);
        $product->shippingMethods()->create([
            'name' => 'Linked', 'code' => 'linked', 'starts_after_artwork_approval' => false, 'shipping_method_id' => $master->id, 'is_active' => true,
        ]);

        $response = $this->get(route('products.show', $product->slug))->assertOk()->assertSee('Price Summary');
        $detail = $response->viewData('product');
        $this->assertSame('Local stitching', $detail['production_speeds'][0]['label']);
        $this->assertSame(2.0, $detail['production_speeds'][0]['price_delta']);
        $shipping = collect($detail['shipping_methods'])->keyBy('id');
        $this->assertFalse($shipping['local']['starts_after_artwork_approval']);
        $this->assertTrue($shipping['linked']['starts_after_artwork_approval']);
    }
}
