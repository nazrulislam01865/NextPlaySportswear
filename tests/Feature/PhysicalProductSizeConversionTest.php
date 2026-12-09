<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhysicalProductSizeConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Refusing to refresh a non-memory database.');
        }
    }

    private function product(string $slug, string $chargeType = 'per_unit'): Product
    {
        $product = Product::query()->create([
            'name' => $slug, 'slug' => $slug, 'sku' => strtoupper($slug), 'status' => 'active', 'is_active' => true,
            'base_price' => 10, 'currency' => 'USD', 'minimum_quantity' => 1, 'product_profile' => 'headwear',
        ]);
        $group = $product->optionGroups()->create([
            'name' => 'Beanie Size Option', 'code' => 'beanie-size-option', 'section' => 'product', 'type' => 'select',
            'jersey_customization_type' => 'beanie_size_option', 'display_mode' => 'customer', 'is_active' => true,
        ]);
        $group->values()->create(['label' => '22*21.5CM, Turn-up 6.5CM', 'code' => 'beanie-small', 'is_active' => true, 'price_adjustment' => 2.5, 'charge_type' => $chargeType]);
        $group->values()->create(['label' => '27*28CM', 'code' => 'beanie-large', 'is_active' => true, 'price_adjustment' => 0, 'charge_type' => 'included']);
        $legacy = $product->sizeGroups()->create(['name' => 'Size Chart', 'code' => 'size-chart', 'is_active' => true, 'chart_enabled' => false]);
        $legacy->sizes()->create(['label' => 'Description', 'code' => 'description', 'is_active' => true]);
        $legacy->sizes()->create(['label' => 'Dimensions', 'code' => 'dimensions', 'is_active' => true]);
        return $product;
    }

    public function test_preview_is_read_only_and_apply_is_idempotent_with_exact_labels_and_charges(): void
    {
        $product = $this->product('beanie-conversion');
        $this->artisan('catalog:convert-physical-sizes', ['--product' => $product->id])->assertSuccessful();
        $this->assertSame(1, $product->sizeGroups()->count());
        $this->assertTrue((bool) $product->optionGroups()->first()->is_active);
        $this->artisan('catalog:convert-physical-sizes', ['--product' => $product->id, '--apply' => true])->assertSuccessful();
        $this->assertFalse((bool) $product->optionGroups()->first()->is_active);
        $this->assertSame(0, $product->sizeGroups()->where('code', 'size-chart')->firstOrFail()->sizes()->where('is_active', true)->count());
        $group = $product->sizeGroups()->where('code', 'physical-beanie-size-option')->firstOrFail();
        $this->assertSame('22*21.5CM, Turn-up 6.5CM', $group->sizes()->first()->label);
        $this->assertSame('beanie-small', $group->sizes()->first()->code);
        $this->assertSame(2.5, (float) $group->sizes()->first()->price_adjustment);
        $this->assertSame(0.0, (float) $group->sizes()->where('code', 'beanie-large')->first()->price_adjustment);
        $catalog = app(ProductCatalogService::class)->findFullBySlug($product->slug);
        $this->assertCount(1, $catalog['size_groups']);
        $this->assertSame('physical-beanie-size-option', $catalog['size_groups'][0]['id']);
        $this->assertCount(2, $catalog['size_groups'][0]['sizes']);
        $this->assertNotContains('beanie-size-option', array_column($catalog['option_groups'], 'id'));
        $this->artisan('catalog:convert-physical-sizes', ['--product' => $product->id, '--apply' => true])->assertSuccessful();
        $this->assertSame(2, $product->sizeGroups()->count());
    }

    public function test_fixed_order_charge_is_not_silently_converted(): void
    {
        $product = $this->product('beanie-fixed-charge', 'fixed_order');
        $this->artisan('catalog:convert-physical-sizes', ['--product' => $product->id, '--apply' => true])->assertSuccessful();
        $this->assertSame(1, $product->sizeGroups()->count());
        $this->assertTrue((bool) $product->optionGroups()->first()->is_active);
    }
}
