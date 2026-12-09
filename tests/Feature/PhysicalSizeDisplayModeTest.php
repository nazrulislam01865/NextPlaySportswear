<?php

namespace Tests\Feature;

use App\Models\JerseyCustomizationOption;
use App\Models\Product;
use App\Models\User;
use App\Services\BulkQuote\QuoteProductInformation;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhysicalSizeDisplayModeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Refusing to refresh a non-memory database.');
        }
    }

    public function test_existing_feature_can_switch_modes_and_restore_without_double_charging(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]), 'admin');
        $master = JerseyCustomizationOption::query()->create(['type'=>'beanie_size_option','name'=>'22*21.5CM, Turn-up 6.5CM','slug'=>'mode-small','is_active'=>true]);
        $product = Product::query()->create(['name'=>'Mode test','slug'=>'size-mode-test','sku'=>'SIZE-MODE-TEST','status'=>'active','is_active'=>true,'base_price'=>10,'currency'=>'USD','minimum_quantity'=>1,'product_profile'=>'headwear']);
        $payload = [
            'name'=>$product->name,'slug'=>$product->slug,'sku'=>$product->sku,'status'=>'active','is_active'=>1,
            'product_profile'=>'headwear','currency'=>'USD','base_price'=>10,'minimum_quantity'=>1,
            'price_table_headers'=>['Quantity','Unit Price'],'price_table_rows'=>[['1+','10.00']],
            'price_table_ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],
            'size_groups_present'=>1,
            'option_groups'=>[[
                'name'=>'Beanie Size Option','code'=>'beanie-size-option','jersey_customization_type'=>'beanie_size_option',
                'type'=>'buttons','display_mode'=>'customer',
                'values'=>[['jersey_customization_option_id'=>$master->id,'label'=>$master->name,'code'=>$master->slug,'price_adjustment'=>2.5,'charge_type'=>'per_unit','is_active'=>1]],
            ]],
        ];
        $url = route('admin.products.update', $product);
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(0, $product->sizeGroups()->count());
        $this->assertSame('customer', $product->optionGroups()->firstOrFail()->display_mode);
        $payload['option_groups'][0]['display_mode'] = 'quantity';
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $group = $product->sizeGroups()->firstOrFail();
        $this->assertSame('feature-size-beanie-size-option', $group->code);
        $this->assertSame($master->name, $group->sizes()->firstOrFail()->label);
        $this->assertSame(2.5, (float) $group->sizes()->firstOrFail()->price_adjustment);
        $feature = $product->optionGroups()->firstOrFail();
        $this->assertSame('quantity', $feature->display_mode);
        $this->assertEquals($master->id, $feature->values()->firstOrFail()->jersey_customization_option_id);
        $catalog = app(ProductCatalogService::class)->findFullBySlug($product->slug);
        $this->assertCount(1, $catalog['size_groups']);
        $this->assertNotContains($feature->code, array_column($catalog['option_groups'], 'id'));
        $quoteService = app(QuoteProductInformation::class);
        $quote = $quoteService->describe($quoteService->find($product->id));
        $this->assertCount(1, $quote['size_groups']);
        $this->assertNotContains((string) $feature->id, array_column($quote['groups'], 'id'));
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, $product->sizeGroups()->count());
        $invalid = $payload;
        $invalid['option_groups'][0]['values'][0]['charge_type'] = 'fixed_order';
        $this->put($url, $invalid)->assertSessionHasErrors('option_groups.0.display_mode');
        $this->assertSame(1, $product->sizeGroups()->count());
        $invalid = $payload;
        $invalid['size_groups'] = [['name'=>'Duplicate','code'=>'physical-beanie-size-option','size_entries'=>[['label'=>$master->name,'code'=>$master->slug]]]];
        $this->put($url, $invalid)->assertSessionHasErrors('option_groups.0.display_mode');
        $payload['option_groups'][0]['display_mode'] = 'customer';
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(0, $product->sizeGroups()->count());
        $feature = $product->optionGroups()->firstOrFail();
        $this->assertSame('customer', $feature->display_mode);
        $this->assertEquals($master->id, $feature->values()->firstOrFail()->jersey_customization_option_id);
        $this->assertSame(2.5, (float) $feature->values()->firstOrFail()->price_adjustment);
        $catalog = app(ProductCatalogService::class)->findFullBySlug($product->slug);
        $this->assertSame([], $catalog['size_groups']);
        $this->assertContains($feature->code, array_column($catalog['option_groups'], 'id'));
    }
}
