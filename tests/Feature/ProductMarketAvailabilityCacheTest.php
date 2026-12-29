<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

final class ProductMarketAvailabilityCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The project test bootstrap only permits :memory:. A real commit is required to test cache visibility.
        $this->artisan('migrate', ['--force'=>true])->assertSuccessful();
        $this->configureStorefrontDefaultFixture('GBP');
    }

    private function acrossRequests(): array
    {
        request()->attributes->remove('nextplay.available_markets');
        return MarketContext::availableCurrencies();
    }

    public function test_migration_can_upgrade_and_rerun_without_rewriting_legacy_products(): void
    {
        $migration=require database_path('migrations/2026_12_29_120000_add_product_market_price_books.php');
        $migration->down();
        $p=Product::query()->create(['name'=>'Existing jersey','sku'=>'EXIST-USD','slug'=>'existing-jersey','status'=>'active','is_active'=>true,
            'base_price'=>12.34,'currency'=>'USD','minimum_quantity'=>10,'price_table_rows'=>[['10+','12.34','0.61']]]);
        $before=(array)DB::table('products')->where('id',$p->id)->first();
        $migration->up(); $migration->up();
        $after=(array)DB::table('products')->where('id',$p->id)->first();
        self::assertNull($after['market_default_currency']); unset($after['market_default_currency']);
        self::assertEquals($before,$after);
        self::assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('product_market_prices',
            ['product_id','currency','enabled','ready','minimum_quantity','base_price','compare_at_price','listing_price','data']));
        self::assertSame(0,DB::table('product_market_prices')->count());
        self::assertTrue(ProductMarketPricing::forMarket(Product::query(),'USD')->whereKey($p->id)->exists());
        self::assertFalse(ProductMarketPricing::forMarket(Product::query(),'GBP')->whereKey($p->id)->exists());
    }

    public function test_interrupted_schema_recovers_missing_index_and_foreign_key_without_losing_price_books(): void
    {
        $migration=require database_path('migrations/2026_12_29_120000_add_product_market_price_books.php');
        $p=Product::query()->create(['name'=>'Interrupted','sku'=>'PARTIAL-SCHEMA','slug'=>'partial-schema','currency'=>'USD',
            'base_price'=>20,'minimum_quantity'=>1,'status'=>'active','is_active'=>true]);
        ProductMarketPricing::sync($p,['USD','GBP'],'GBP',['GBP'=>['general'=>['headers'=>['Quantity','Price'],'rows'=>[['1+','22.00']]]]]);
        $original=DB::table('product_market_prices')->orderBy('id')->get()->all();

        // Simulate table CREATE having committed but later separate MySQL index/FK DDL not completing.
        Schema::table('product_market_prices',static function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
            $table->dropUnique('product_market_prices_product_id_currency_unique');
            $table->dropIndex('market_public_moq');
            $table->dropIndex('market_public_listing');
        });
        self::assertFalse(Schema::hasForeignKey('product_market_prices',['product_id']));
        self::assertFalse(Schema::hasIndex('product_market_prices',['product_id','currency'],'unique'));
        $migration->up(); $migration->up();

        self::assertTrue(Schema::hasForeignKey('product_market_prices',['product_id']));
        self::assertTrue(Schema::hasIndex('product_market_prices',['product_id','currency'],'unique'));
        self::assertTrue(Schema::hasIndex('product_market_prices','market_public_moq'));
        self::assertTrue(Schema::hasIndex('product_market_prices','market_public_listing'));
        self::assertEquals($original,DB::table('product_market_prices')->orderBy('id')->get()->all());
    }

    public function test_duplicate_partial_schema_fails_with_repair_instructions_and_keeps_rows(): void
    {
        $migration=require database_path('migrations/2026_12_29_120000_add_product_market_price_books.php');
        $p=Product::query()->create(['name'=>'Duplicate fixture','sku'=>'DUP-SCHEMA','slug'=>'dup-schema','currency'=>'USD',
            'base_price'=>20,'minimum_quantity'=>1,'status'=>'active','is_active'=>true]);
        ProductMarketPricing::sync($p,['USD'],'USD',[]);
        Schema::table('product_market_prices',static fn (Blueprint $table)=>$table->dropUnique('product_market_prices_product_id_currency_unique'));
        $row=(array)DB::table('product_market_prices')->first(); unset($row['id']);
        DB::table('product_market_prices')->insert($row);
        try {
            $migration->up();
            self::fail('Migration accepted duplicate currency books.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('Duplicate product/currency price books exist',$error->getMessage());
        }
        self::assertSame(2,DB::table('product_market_prices')->count());
        self::assertFalse(Schema::hasIndex('product_market_prices',['product_id','currency'],'unique'));
    }

    public function test_published_region_index_is_shared_without_product_sql_and_follows_commits_and_schedules(): void
    {
        Cache::flush();
        $p=Product::query()->create(['name'=>'Isolated Region','sku'=>'STAGED-USD','slug'=>'staged-usd','currency'=>'USD',
            'base_price'=>12,'minimum_quantity'=>1,'status'=>'active','is_active'=>true,'published_at'=>now()->addMinutes(10)]);
        self::assertSame(['GBP'],$this->acrossRequests());
        DB::enableQueryLog(); DB::flushQueryLog();
        self::assertSame(['GBP'],$this->acrossRequests());
        self::assertFalse(collect(DB::getQueryLog())->contains(fn ($q)=>str_contains($q['query'],'products')||str_contains($q['query'],'product_market_prices')));
        $this->travel(11)->minutes();
        self::assertSame(['GBP','USD'],$this->acrossRequests());
        DB::beginTransaction();
        $p->update(['is_active'=>false]);
        self::assertSame(['GBP'],$this->acrossRequests());
        DB::rollBack();
        self::assertSame(['GBP','USD'],$this->acrossRequests());
        $p->refresh();
        ProductMarketPricing::sync($p,['USD','EUR'],'USD',['EUR'=>['general'=>['headers'=>['Quantity','Price'],'rows'=>[['1+','22.00']]]]]);
        self::assertSame(['GBP','USD','EUR'],$this->acrossRequests());
        ProductMarketPricing::sync($p,['USD'],'USD',[]);
        self::assertSame(['GBP','USD'],$this->acrossRequests());
        $p->delete();
        self::assertSame(['GBP'],$this->acrossRequests());
        $p->restore();
        self::assertSame(['GBP','USD'],$this->acrossRequests());
        $p->update(['status'=>'draft']);
        self::assertSame(['GBP'],$this->acrossRequests());
    }
}
