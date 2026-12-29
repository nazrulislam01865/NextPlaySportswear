<?php

namespace Tests\Feature\Admin;

use App\Models\InvoiceCurrency;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StorefrontCurrencyMasterTest extends TestCase
{
    use RefreshDatabase;
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'storefront_region'=>'CA','storefront_label'=>'Canada','storefront_symbol'=>'CA$',
            'storefront_flag'=>'🇨🇦','storefront_sort_order'=>50,'storefront_enabled'=>1,'storefront_default'=>0,
        ],$overrides);
    }

    private function admin(): User { return User::factory()->create(['role'=>'super_admin','is_active'=>true]); }

    public function test_create_currency_ready_then_disable_and_restore_without_invoice_or_price_changes(): void
    {
        $this->get(route('faq'))->assertOk()->assertSee('UK · GBP')->assertDontSee('Canada · CAD');
        $this->actingAs($this->admin(),'admin');
        $this->get(route('admin.storefront-currencies.index'))->assertOk()->assertSee('Add Currency');
        $this->get(route('admin.storefront-currencies.create'))->assertOk()->assertSee('CAD');
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Canadian Dollar']))
            ->assertRedirect(route('admin.storefront-currencies.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_currencies',['code'=>'CAD','is_active'=>false,'storefront_enabled'=>true]);
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Duplicate']))
            ->assertSessionHasErrors('code');
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'JPY','name'=>'Unsupported zero decimal']))
            ->assertSessionHasErrors('code');
        $this->get(route('faq'))->assertOk()->assertSee('Canada · CAD')->assertDontSee('name="currency" value="CAD"',false);
        $this->post(route('shopping-region.select'),['currency'=>'CAD'])->assertSessionHasErrors('currency');

        $product=Product::create(['name'=>'Canada and UK jersey','slug'=>'canada-jersey','sku'=>'CAD-QA',
            'status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'GBP','base_price'=>20,'minimum_quantity'=>1]);
        ProductMarketPricing::sync($product,['GBP','CAD'],'GBP',['CAD'=>['general'=>[
            'headers'=>['Quantity','Product price'],'rows'=>[['1+','25.00']],'ranges'=>[['min'=>1,'max'=>null]],
        ]]]);
        $this->get(route('faq'))->assertOk()->assertSee('name="currency" value="CAD"',false);
        $this->post(route('shopping-region.select'),['currency'=>'CAD','page'=>'faq'])->assertRedirect(route('faq'))->assertSessionHas(MarketContext::SESSION_KEY,'CAD');
        $this->get(route('faq'))->assertOk()->assertSee('CA · CAD');
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload(['storefront_enabled'=>0]))
            ->assertSessionHasNoErrors();
        $this->get(route('faq'))->assertOk()->assertSee('UK · GBP')->assertDontSee('Canada · CAD');
        $this->assertDatabaseHas('product_market_prices',['product_id'=>$product->id,'currency'=>'CAD','ready'=>true]);
        $this->assertSame('GBP',$product->refresh()->currency);
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload())->assertSessionHasNoErrors();
        $this->get(route('faq'))->assertOk()->assertSee('Canada · CAD');
        $this->assertDatabaseHas('invoice_currencies',['code'=>'CAD','is_active'=>false]);
    }

    public function test_default_requires_a_ready_book_and_code_is_immutable(): void
    {
        $this->actingAs($this->admin(),'admin');
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Canadian Dollar']))->assertSessionHasNoErrors();
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload(['storefront_default'=>1]))
            ->assertSessionHasErrors('storefront_default');
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload(['code'=>'CHF']))
            ->assertSessionHasErrors('code');
        $this->put(route('admin.storefront-currencies.update','GBP'),$this->payload([
            'storefront_region'=>'UK','storefront_label'=>'United Kingdom','storefront_symbol'=>'£','storefront_flag'=>'🇬🇧','storefront_default'=>0,'storefront_enabled'=>0,
        ]))->assertSessionHasErrors('storefront_enabled');
        $this->assertDatabaseHas('invoice_currencies',['code'=>'GBP','storefront_enabled'=>true,'storefront_default'=>true]);
        $product=Product::create(['name'=>'Canada ready','slug'=>'canada-ready','sku'=>'CA-READY','status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'CAD','base_price'=>33,'minimum_quantity'=>1]);
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload(['storefront_default'=>1]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_currencies',['code'=>'CAD','storefront_default'=>true]);
        $this->assertDatabaseHas('invoice_currencies',['code'=>'GBP','storefront_default'=>false]);
        $this->get(route('faq'))->assertOk()->assertSee('CA · CAD');
        $this->put(route('admin.storefront-currencies.update','CAD'),$this->payload(['storefront_default'=>0,'storefront_enabled'=>0]))
            ->assertSessionHasErrors('storefront_default');
    }

    public function test_unused_currency_is_deleted_but_one_with_saved_prices_is_kept(): void
    {
        $this->actingAs($this->admin(),'admin');
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Canadian Dollar']))->assertSessionHasNoErrors();
        $product=Product::create(['name'=>'Priced in CAD','slug'=>'priced-cad','sku'=>'CAD-DEL','status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'GBP','base_price'=>20,'minimum_quantity'=>1]);
        ProductMarketPricing::sync($product,['GBP','CAD'],'GBP',['CAD'=>['general'=>[
            'headers'=>['Quantity','Product price'],'rows'=>[['1+','25.00']],'ranges'=>[['min'=>1,'max'=>null]],
        ]]]);

        $this->delete(route('admin.storefront-currencies.destroy','CAD'))
            ->assertRedirect(route('admin.storefront-currencies.index'))->assertSessionHasErrors('currency');
        $this->assertDatabaseHas('invoice_currencies',['code'=>'CAD']);

        $product->marketPrices()->where('currency','CAD')->delete();
        $this->delete(route('admin.storefront-currencies.destroy','CAD'))
            ->assertRedirect(route('admin.storefront-currencies.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('invoice_currencies',['code'=>'CAD']);
    }

    public function test_blank_price_books_are_removed_with_the_currency(): void
    {
        $this->actingAs($this->admin(),'admin');
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Canadian Dollar']))->assertSessionHasNoErrors();
        $product=Product::create(['name'=>'Blank CAD book','slug'=>'blank-cad','sku'=>'CAD-BLANK','status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'GBP','base_price'=>20,'minimum_quantity'=>1]);
        ProductMarketPricing::sync($product,['GBP','CAD'],'GBP',['CAD'=>['general'=>[
            'headers'=>['Quantity','Product price'],'rows'=>[['1+','']],'ranges'=>[['min'=>1,'max'=>null]],
        ]]]);
        $this->assertDatabaseHas('product_market_prices',['product_id'=>$product->id,'currency'=>'CAD']);

        $this->delete(route('admin.storefront-currencies.destroy','CAD'))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('invoice_currencies',['code'=>'CAD']);
        $this->assertDatabaseMissing('product_market_prices',['currency'=>'CAD']);
        $this->assertDatabaseHas('product_market_prices',['product_id'=>$product->id,'currency'=>'GBP']);
    }

    public function test_delegate_without_currency_manage_cannot_manage_storefront_master(): void
    {
        $delegate=User::factory()->create(['role'=>'order_manager','is_active'=>true]);
        $this->actingAs($delegate,'admin');
        $this->get(route('admin.storefront-currencies.index'))->assertForbidden();
        $this->post(route('admin.storefront-currencies.store'),$this->payload(['code'=>'CAD','name'=>'Canadian Dollar']))->assertForbidden();
        $this->put(route('admin.storefront-currencies.update','GBP'),$this->payload())->assertForbidden();
    }
}
