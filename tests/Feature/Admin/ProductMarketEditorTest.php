<?php

namespace Tests\Feature\Admin;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductMarketEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    public function test_real_form_stores_independent_prices_and_preserves_a_disabled_book(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin', 'is_active'=>true]), 'admin');
        \App\Models\InvoiceCurrency::forceCreate(['code'=>'CAD','name'=>'Canadian Dollar','sort_order'=>20,'is_active'=>false,
            'storefront_enabled'=>true,'storefront_default'=>false,'storefront_region'=>'CA','storefront_label'=>'Canada',
            'storefront_flag'=>'🇨🇦','storefront_symbol'=>'C$','storefront_sort_order'=>50]);
        $this->get(route('admin.products.create'))->assertOk()->assertSee('Market availability')->assertSee('Default currency')->assertSee('Canada')
            ->assertViewHas('marketEditor',fn($editor)=>$editor['native']==='GBP' && $editor['default']==='GBP' && isset($editor['markets']['CAD']));
        $book = ['general'=>['headers'=>['Quantity','Product price','Normal shipping','Urgent shipping'],
            'rows'=>[['1+','13.20','0.98','1.48']], 'ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],'highlight_column'=>1],
            'fabrics'=>[], 'size_price_tables'=>[], 'adjustments'=>[]];
        $cadBook=$book; $cadBook['general']['rows'][0][1]='18.76';
        $data = ['name'=>'Market editor test','slug'=>'market-editor-test','sku'=>'MARKET-EDITOR','status'=>'active','is_active'=>1,
            'product_profile'=>'standard','currency'=>'GBP','price_table_headers'=>['Quantity','Product price'],
            'price_table_rows'=>[['1+','22.90']],'price_table_ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],
            'market_editor_present'=>'1','market_default_currency'=>'USD','market_enabled'=>['GBP','USD','CAD'],'market_form_currency'=>'GBP',
            'market_books_json'=>json_encode(['USD'=>$book,'CAD'=>$cadBook], JSON_THROW_ON_ERROR)];
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::query()->where('sku','MARKET-EDITOR')->firstOrFail();
        $this->assertSame('GBP', $product->currency);
        $this->assertSame('USD', $product->market_default_currency);
        $this->assertSame('22.90', $product->base_price);
        $regional=$product->marketPrices()->where('currency','USD')->firstOrFail();
        $this->assertTrue($regional->ready);
        $canada=$product->marketPrices()->where('currency','CAD')->firstOrFail();
        $this->assertTrue($canada->enabled);
        $this->assertTrue($canada->ready);
        $this->assertSame('18.76',$canada->data['general']['rows'][0][1]);
        $this->assertSame('13.20', $regional->data['general']['rows'][0][1]);
        $this->get(route('admin.products.edit',$product))->assertOk()->assertSee('13.20')
            ->assertViewHas('marketEditor', fn ($editor) => ($editor['books']['USD']['general']['rows'][0][1] ?? null) === '13.20');
        // Turning the region off globally retains its independently authored book
        // and per-product availability while the master controls public visibility.
        \App\Models\InvoiceCurrency::whereKey('CAD')->firstOrFail()->update(['storefront_enabled'=>false]);
        $this->get(route('admin.products.edit',$product))->assertOk()->assertSee('Unavailable in master data: CAD');
        $data['market_enabled']=['GBP']; $data['market_default_currency']='GBP'; $data['market_books_json']='{}';
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertFalse($regional->fresh()->enabled);
        $this->assertTrue($canada->fresh()->enabled);
        $this->assertSame('18.76',$canada->fresh()->data['general']['rows'][0][1]);
        $this->assertSame('13.20', $regional->fresh()->data['general']['rows'][0][1]);
        $data['market_enabled'][]='USD';
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasNoErrors();
        $this->assertTrue($regional->fresh()->enabled);
        $data['market_default_currency']='AUD';
        $this->put(route('admin.products.update',$product),$data)->assertSessionHasErrors('market_default_currency');
        $this->assertSame('GBP',$product->fresh()->market_default_currency);

        $legacy=array_filter($data, fn ($k) => !str_starts_with($k, 'market_'), ARRAY_FILTER_USE_KEY);
        $authoredBook=$regional->fresh()->data;
        $this->put(route('admin.products.update',$product), array_replace($legacy,['currency'=>'USD']))
            ->assertSessionHasErrors('currency');
        $this->assertSame('GBP', $product->fresh()->currency);
        $this->assertSame('22.90',$product->fresh()->base_price);
        $this->assertSame($authoredBook,$regional->fresh()->data);
    }
}
