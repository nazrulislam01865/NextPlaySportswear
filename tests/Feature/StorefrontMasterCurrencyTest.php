<?php

namespace Tests\Feature;

use App\Models\InvoiceCurrency;
use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StorefrontMasterCurrencyTest extends TestCase
{
    use RefreshDatabase;
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function product(string $currency='GBP'): Product
    {
        return Product::query()->create(['name'=>'Master currency jersey','sku'=>'MARKET-MASTER','slug'=>'market-master','currency'=>$currency,
            'status'=>'active','is_active'=>true,'base_price'=>7.89,'minimum_quantity'=>10,
            'price_table_headers'=>['Quantity','Product price','Shipping'], 'price_table_rows'=>[['10+','7.89','1.20']]]);
    }

    private function addCAD(): void
    {
        $currency=new InvoiceCurrency();
        $currency->forceFill(['code'=>'CAD','name'=>'Canadian Dollar','is_active'=>false,'storefront_enabled'=>true,
            'storefront_region'=>'CA','storefront_label'=>'Canada','storefront_symbol'=>'C$','storefront_flag'=>'🇨🇦','storefront_sort_order'=>50])->save();
    }

    public function test_default_gbp_and_dynamic_market_is_independent_of_native_and_invoice_master(): void
    {
        self::assertSame('GBP',MarketContext::defaultCurrency());
        $p=$this->product();
        $this->addCAD();
        self::assertArrayHasKey('CAD',MarketContext::markets());
        // Invoice currencies now follow the storefront Currencies master: an enabled storefront currency is available for invoices.
        self::assertTrue(InvoiceCurrency::query()->active()->whereKey('CAD')->exists());
        ProductMarketPricing::sync($p,['GBP','CAD'],'GBP',['CAD'=>['general'=>['headers'=>['Quantity','Product price','Shipping'],
            'rows'=>[['10 pcs +','CA$1,234.56 / pc','Free']]]]]);
        self::assertSame('1234.56',ProductMarketPricing::apply($p->fresh(),'CAD',true)->base_price);
        self::assertSame(['10+','1234.56','0.00'],ProductMarketPricing::apply($p->fresh(),'CAD',true)->price_table_rows[0]);
        self::assertSame('7.89',$p->fresh()->base_price);
        self::assertSame(['GBP','CAD'],MarketContext::availableCurrencies());
        InvoiceCurrency::query()->whereKey('CAD')->firstOrFail()->update(['storefront_enabled'=>false]);
        self::assertFalse(ProductMarketPricing::forMarket(Product::query(),'CAD')->exists());
        ProductMarketPricing::sync($p,['GBP'],'GBP',[]);
        self::assertTrue(ProductMarketPricing::book($p->fresh(),'CAD')->enabled);
        self::assertSame('1234.56',ProductMarketPricing::book($p->fresh(),'CAD')->base_price);
        InvoiceCurrency::query()->whereKey('CAD')->firstOrFail()->update(['storefront_enabled'=>true]);
        self::assertTrue(ProductMarketPricing::forMarket(Product::query(),'CAD')->exists());
    }

    public function test_old_usd_selection_falls_back_to_gbp_but_internal_cart_scope_preserves_usd(): void
    {
        $this->product();
        request()->setLaravelSession(app('session')->driver());
        request()->session()->put(MarketContext::SESSION_KEY,'USD');
        self::assertSame('GBP',MarketContext::current());
        MarketContext::runWith('USD',static fn()=>self::assertSame('USD',MarketContext::current()));
        self::assertSame('USD',request()->session()->get(MarketContext::SESSION_KEY));
        self::assertSame('GBP',MarketContext::current());
    }

    public function test_upgrade_preserves_native_amounts_old_order_and_merges_only_a_blank_regional_book(): void
    {
        $p=$this->product('USD');
        ProductMarketPricing::sync($p,['GBP'],'GBP',['GBP'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping','Urgent shipping'],'rows'=>[['1+','','','']],
        ]]]);
        $p->marketPrices()->where('currency','USD')->delete(); // prior version interrupted before writing the native marker
        $oldOrder=DB::table('orders')->insertGetId(['order_number'=>'OLD-USD-ORDER','customer_name'=>'Fixture','customer_email'=>'fixture@example.test',
            'currency'=>'USD','grand_total'=>17.45,'subtotal'=>17.45]);
        $old=(array)DB::table('orders')->where('id',$oldOrder)->first();
        $raw=$p->getRawOriginal('price_table_rows');
        DB::table('invoice_currencies')->where('code','GBP')->update(['storefront_legacy_gbp_converted'=>false]);
        $migration=require database_path('migrations/2026_12_29_130000_add_storefront_currency_master_and_gbp_catalog.php');
        $migration->up(); $migration->up();
        self::assertSame('GBP',$p->fresh()->currency);
        self::assertSame('GBP',$p->fresh()->market_default_currency);
        self::assertSame('7.89',$p->fresh()->base_price);
        self::assertSame($raw,$p->fresh()->getRawOriginal('price_table_rows'));
        self::assertSame($old,(array)DB::table('orders')->where('id',$oldOrder)->first());
        self::assertTrue(ProductMarketPricing::forMarket(Product::query(),'GBP')->exists());
        self::assertFalse(ProductMarketPricing::forMarket(Product::query(),'USD')->exists());
        $new=Product::query()->create(['name'=>'New USD fixture','sku'=>'NEW-USD','slug'=>'new-usd','currency'=>'USD',
            'status'=>'active','is_active'=>true,'base_price'=>19,'minimum_quantity'=>1]);
        $migration->up();
        self::assertSame('USD',$new->fresh()->currency); // durable conversion marker prevents relabelling new authored prices
    }

    public function test_upgrade_refuses_meaningful_independent_gbp_book_without_any_rewrite(): void
    {
        $p=$this->product('USD');
        ProductMarketPricing::sync($p,['USD','GBP'],'USD',['GBP'=>['general'=>['headers'=>['Quantity','Price'],'rows'=>[['10+','8.50']]]]]);
        $previous=$p->marketPrices()->orderBy('id')->get()->toArray();
        DB::table('invoice_currencies')->where('code','GBP')->update(['storefront_legacy_gbp_converted'=>false]);
        $migration=require database_path('migrations/2026_12_29_130000_add_storefront_currency_master_and_gbp_catalog.php');
        try { $migration->up(); self::fail('Migration silently overwrote distinct GBP book.'); }
        catch (\RuntimeException $error) { self::assertStringContainsString('MARKET-MASTER',$error->getMessage()); }
        self::assertSame('USD',$p->fresh()->currency);
        self::assertSame($previous,$p->marketPrices()->orderBy('id')->get()->toArray());
    }
}
