<?php

namespace Tests\Feature\Admin;

use App\Enums\JerseyCustomizationType;
use App\Models\JerseyCustomizationOption;
use App\Models\Product;
use App\Models\ProductionMethod;
use App\Models\ShippingMethod;
use App\Models\SizeOptionGroup;
use App\Models\User;
use App\Services\Catalog\ProductMarketPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductMarketInlineChargesTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    public function test_first_save_creates_independent_local_charges_under_actual_master_codes_and_keeps_disabled_currency(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin', 'is_active'=>true]), 'admin');
        $fabric = JerseyCustomizationOption::query()->create([
            'type'=>JerseyCustomizationType::Fabric->value,'name'=>'Inline Fabric Mesh','slug'=>'inline-fabric-mesh','is_active'=>true,
        ]);
        $size = SizeOptionGroup::query()->create(['name'=>'Inline size chart','slug'=>'inline-chart','audience'=>'unisex','is_active'=>true]);
        $size->sizes()->create(['label'=>'Large','code'=>'L','is_active'=>true]);
        $production = ProductionMethod::query()->create(['name'=>'Inline production','code'=>'inline-production','is_active'=>true]);
        $shipping = ShippingMethod::query()->create(['name'=>'Inline shipping','code'=>'inline-shipping','is_active'=>true,'minimum_days'=>2,'maximum_days'=>5]);
        $data = $this->payload() + [
            'option_groups'=>[[
                'name'=>'Incorrect posted display name','code'=>'posted-placeholder','type'=>'select',
                'jersey_customization_type'=>JerseyCustomizationType::Fabric->value,
                'values'=>[['label'=>'Incorrect posted name','code'=>'posted-placeholder','jersey_customization_option_id'=>$fabric->id,
                    'price_adjustment'=>'0.00','charge_type'=>'per_unit','market_price_adjustments'=>['USD'=>'2.75','EUR'=>'0.00']]],
            ]],
            'size_groups'=>[[
                'size_option_group_id'=>$size->id,'name'=>'Wrong posted chart','code'=>'posted-chart','has_size_extra_charges'=>1,
                'size_charges'=>[['code'=>'L','label'=>'Large','amount'=>'3.00','market_price_adjustments'=>['USD'=>'0.00','EUR'=>'4.60']]],
            ]],
            'sample_available'=>1,'sample_charge'=>'1.00','market_sample_charges'=>['USD'=>'0.00','EUR'=>'2.00'],
            'production_methods_enabled'=>1,'production_methods_from_master'=>1,'production_method_codes'=>[$production->code],
            'production_method_rules'=>[$production->code=>[['minimum_quantity'=>1,'maximum_quantity'=>null,'minimum_days'=>4,'maximum_days'=>5,
                'price_adjustment'=>'0.00','market_price_adjustments'=>['USD'=>'1.30','EUR'=>'0.00']]]],
            'shipping_methods_enabled'=>1,'shipping_method_codes'=>[$shipping->code],'shipping_method_default_code'=>$shipping->code,
            'shipping_method_extra_charges'=>[$shipping->code=>'0.00'],
            'shipping_method_market_charges'=>[$shipping->code=>['price_adjustment'=>['USD'=>'0.55','EUR'=>'1.25']]],
        ];
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::where('sku','INLINE-MARKET-CHARGES')->sole();
        $group = $product->optionGroups()->sole();
        $this->assertNotSame('posted-placeholder',$group->code);
        $option = $group->values()->sole();
        $this->assertSame($fabric->slug,$option->code);
        $this->assertSame('0.00',(string)$option->price_adjustment);
        $this->assertSame('3.00',(string)$product->sizeGroups()->sole()->sizes()->sole()->price_adjustment);
        $optionKey = 'option:'.$group->code.':'.$option->code;
        $speed = $product->productionSpeeds()->sole();
        $productionKey = 'production:'.$speed->code.':1:open';
        $shippingKey = 'shipping:'.$shipping->code.':price_adjustment';
        $usd = $product->marketPrices()->where('currency','USD')->sole();
        $eur = $product->marketPrices()->where('currency','EUR')->sole();
        $this->assertTrue($usd->ready);
        $this->assertTrue($eur->ready);
        $this->assertSame([
            'sample'=>'0.00',$optionKey=>'2.75','size:inline-chart:L'=>'0.00',
            $productionKey=>'1.30',$shippingKey=>'0.55',
        ],$usd->data['adjustments']);
        $this->assertSame('4.60',$eur->data['adjustments']['size:inline-chart:L']);
        $projection = ProductMarketPricing::apply($product->fresh(), 'USD', true);
        $this->assertSame('2.75',(string)$projection->optionGroups->sole()->values->sole()->price_adjustment);
        $this->assertSame('0.00',(string)$projection->sizeGroups->sole()->sizes->sole()->price_adjustment);
        $this->assertFalse($projection->market_charge_incomplete);

        $savedEur = $eur->data;
        $data['market_enabled']=['GBP','USD'];
        $data['market_books_json']=json_encode(['USD'=>$usd->data],JSON_THROW_ON_ERROR);
        unset($data['market_sample_charges']['EUR'],$data['option_groups'][0]['values'][0]['market_price_adjustments']['EUR'],
            $data['size_groups'][0]['size_charges'][0]['market_price_adjustments']['EUR'],
            $data['production_method_rules'][$production->code][0]['market_price_adjustments']['EUR'],
            $data['shipping_method_market_charges'][$shipping->code]['price_adjustment']['EUR']);
        $data['option_groups'][0]['values'][0]['market_price_adjustments']['USD'] = '';
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertFalse($usd->fresh()->ready);
        $this->assertNull($usd->fresh()->data['adjustments'][$optionKey]);
        $this->assertContains($optionKey,$usd->fresh()->data['missing_adjustments']);
        $this->assertTrue(ProductMarketPricing::apply($product->fresh(),'USD',true)->market_charge_incomplete);
        $this->assertFalse($eur->fresh()->enabled);
        $this->assertSame($savedEur,$eur->fresh()->data);

        $data['option_groups'][0]['values'][0]['market_price_adjustments']['USD'] = '0.00';
        $data['size_groups'][0]['has_size_extra_charges']=0;
        $data['size_groups'][0]['size_charges']=[];
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertTrue($usd->fresh()->ready);
        $this->assertSame('0.00',$usd->fresh()->data['adjustments'][$optionKey]);
        $this->assertSame('0.00',$usd->fresh()->data['adjustments']['size:inline-chart:L']);
        $this->assertSame($savedEur,$eur->fresh()->data);
    }

    public function test_quantity_feature_uses_same_regional_amount_for_the_actual_size_and_included_basis_remains_free(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $type=JerseyCustomizationType::TrainingVestSizeOption;
        $master=JerseyCustomizationOption::query()->create(['type'=>$type->value,'name'=>'Large','slug'=>'inline-large','is_active'=>true]);
        $data=$this->payload()+['option_groups'=>[[
            'name'=>'Size','code'=>'size','type'=>'select','jersey_customization_type'=>$type->value,'display_mode'=>'quantity',
            'values'=>[['label'=>'Large','code'=>'inline-large','jersey_customization_option_id'=>$master->id,
                'price_adjustment'=>'0.00','charge_type'=>'per_unit','market_price_adjustments'=>['USD'=>'4.25','EUR'=>'0.00']]],
        ]]];
        $this->post(route('admin.products.store'),$data)->assertSessionHasNoErrors();
        $product=Product::where('sku','INLINE-MARKET-CHARGES')->sole();
        $group=$product->optionGroups()->sole();
        $sizeGroup=$product->sizeGroups()->sole();
        $book=$product->marketPrices()->where('currency','USD')->sole();
        $this->assertSame('4.25',$book->data['adjustments']['option:'.$group->code.':inline-large']);
        $this->assertSame('4.25',$book->data['adjustments']['size:'.$sizeGroup->code.':inline-large']);
        $this->assertSame('4.25',(string)ProductMarketPricing::apply($product->fresh(),'USD',true)->sizeGroups->sole()->sizes->sole()->price_adjustment);
        $this->assertSame('0.00',(string)$sizeGroup->sizes()->sole()->price_adjustment);

        $data['option_groups'][0]['values'][0]['charge_type']='fixed_order';
        $this->put(route('admin.products.update',$product),$data)
            ->assertSessionHasErrors('option_groups.0.values.0.market_price_adjustments.USD');
        $this->assertSame('per_unit',$product->optionGroups()->sole()->values()->sole()->charge_type);
        $data['option_groups'][0]['values'][0]['charge_type']='included';
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $projection=ProductMarketPricing::apply($product->fresh(),'USD',true);
        $this->assertSame('0.00',(string)$projection->sizeGroups->sole()->sizes->sole()->price_adjustment);
        $this->assertSame('0.00',(string)$projection->optionGroups->sole()->values->sole()->price_adjustment);
    }

    public function test_untouched_legacy_free_option_remains_ready_but_cleared_or_missing_paid_amount_is_not_zero(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $data=$this->payload()+['option_groups'=>[[
            'name'=>'Fabric finish','code'=>'fabric-finish','type'=>'select',
            'values'=>[['label'=>'Standard','code'=>'standard','price_adjustment'=>'0.00','charge_type'=>'per_unit']],
        ]], 'size_groups'=>[[
            'name'=>'Legacy Sizes','code'=>'legacy-sizes','has_size_extra_charges'=>0,
            'size_entries'=>[['label'=>'Medium','code'=>'m']],
        ]]];
        unset($data['market_charge_editor_present']);
        $this->post(route('admin.products.store'),$data)->assertSessionHasNoErrors();
        $product=Product::where('sku','INLINE-MARKET-CHARGES')->sole();
        $usd=$product->marketPrices()->where('currency','USD')->sole();
        $eur=$product->marketPrices()->where('currency','EUR')->sole();
        $key='option:fabric-finish:standard';
        $this->assertTrue($usd->ready);
        $this->assertArrayNotHasKey($key,$usd->data['adjustments']);
        $this->assertTrue($eur->ready);

        // Never-authored free fields are blank in the new UI and intentionally do not
        // submit their name unless touched. An unrelated save must not pause a valid book.
        $data['market_charge_editor_present']=1;
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertTrue($usd->fresh()->ready);
        $this->assertArrayNotHasKey($key,$usd->fresh()->data['adjustments']);
        $this->assertArrayNotHasKey('size:legacy-sizes:m',$usd->fresh()->data['adjustments']);

        // An independently paid amount makes a never-authored sibling currency
        // incomplete, not implicitly copied or interpreted as a free charge.
        $data['option_groups'][0]['values'][0]['market_price_adjustments']=['EUR'=>'4.50'];
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertTrue($eur->fresh()->ready);
        $this->assertFalse($usd->fresh()->ready);
        $this->assertContains($key,$usd->fresh()->data['missing_adjustments']);
        $this->assertSame('4.50',$eur->fresh()->data['adjustments'][$key]);

        // A stale price-tab payload cannot overwrite an original field.
        $books=json_decode($data['market_books_json'],true,512,JSON_THROW_ON_ERROR);
        $books['EUR']['adjustments'][$key]='999.99';
        $data['market_books_json']=json_encode($books,JSON_THROW_ON_ERROR);
        $data['option_groups'][0]['values'][0]['market_price_adjustments']=['USD'=>'0.00'];
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertSame('4.50',$eur->fresh()->data['adjustments'][$key]);
        $this->assertTrue($usd->fresh()->ready);
        $this->assertSame('0.00',$usd->fresh()->data['adjustments'][$key]);

        // Explicitly clearing an existing amount must remain missing even if native
        // and other enabled currencies have subsequently become free.
        $data['option_groups'][0]['values'][0]['market_price_adjustments']=['EUR'=>'0.00','USD'=>''];
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertFalse($usd->fresh()->ready);
        $this->assertNull($usd->fresh()->data['adjustments'][$key]);
        $this->assertTrue($eur->fresh()->ready);
    }

    public function test_invalid_amount_and_native_currency_cannot_overwrite_original_field(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $data=$this->payload()+['sample_available'=>1,'sample_charge'=>'2.50','market_sample_charges'=>['USD'=>'1.234']];
        $this->post(route('admin.products.store'),$data)->assertSessionHasErrors('market_sample_charges.USD');
        $this->assertDatabaseMissing('products',['sku'=>'INLINE-MARKET-CHARGES']);
        $data['market_sample_charges']=['GBP'=>'9.99'];
        $this->post(route('admin.products.store'),$data)->assertSessionHasErrors('market_sample_charges');
        $this->assertDatabaseMissing('products',['sku'=>'INLINE-MARKET-CHARGES']);
    }

    private function payload(): array
    {
        $book=['general'=>['headers'=>['Quantity','Product price'],'rows'=>[['1+','12.50']],
            'ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],'highlight_column'=>1],
            'adjustments'=>[]];
        return ['name'=>'Inline market charge test','slug'=>'inline-market-charge-test','sku'=>'INLINE-MARKET-CHARGES',
            'status'=>'active','is_active'=>1,'product_profile'=>'standard','currency'=>'GBP','price_table_headers'=>['Quantity','Product price'],
            'price_table_rows'=>[['1+','10.00']],'price_table_ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],
            'market_editor_present'=>1,'market_charge_editor_present'=>1,'market_form_currency'=>'GBP','market_default_currency'=>'GBP',
            'market_enabled'=>['GBP','USD','EUR'],'market_books_json'=>json_encode(['USD'=>$book,'EUR'=>$book],JSON_THROW_ON_ERROR)];
    }
}
