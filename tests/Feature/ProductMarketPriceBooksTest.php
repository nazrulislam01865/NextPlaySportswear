<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing as Prices;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ProductMarketPriceBooksTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (!app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Use an isolated, in-memory SQLite database for this suite.');
        }
    }

    private function product(): Product
    {
        return Product::query()->create(['name'=>'Test jersey','sku'=>'MARKET-JERSEY','slug'=>'market-jersey','status'=>'active',
            'is_active'=>true,'minimum_quantity'=>1,'base_price'=>34,'currency'=>'USD','price_table_headers'=>['Quantity','Product price','Normal shipping'],
            'price_table_rows'=>[['1+','34.00','0.61']],'price_table_highlight_column'=>1]);
    }

    private function table(): array
    {
        return ['headers'=>['Quantity','Product price','Normal shipping'],'highlight_column'=>1,'rows'=>[['1–9','16.00','0.45'],['10+','14.50','0.35']]];
    }

    public function test_an_unmanaged_product_retains_only_its_native_catalog_price(): void
    {
        $p=$this->product();
        self::assertTrue(Prices::forMarket(Product::query(),'USD')->whereKey($p->getKey())->exists());
        self::assertFalse(Prices::forMarket(Product::query(),'GBP')->whereKey($p->getKey())->exists());
        self::assertSame('34.00',Prices::apply($p->fresh(),'USD')->base_price);
        $foreign = Prices::apply($p->fresh(),'GBP');
        self::assertSame($p->id, $foreign->id);
        self::assertSame('GBP', $foreign->currency);
        self::assertTrue($foreign->market_unpriced);
        self::assertTrue($foreign->market_price_incomplete);
        self::assertNull($foreign->base_price);
        self::assertSame([], $foreign->price_table_rows);
        self::assertSame('34.00', $p->fresh()->base_price);
    }

    public function test_independent_prices_survive_disable_and_reenable_without_touching_the_native_product(): void
    {
        $p=$this->product();
        Prices::sync($p,['USD','GBP'],'GBP',['GBP'=>['general'=>$this->table(),'compare_at_price'=>'12.50']]);
        $regional=Prices::apply($p->fresh(),'GBP',true);
        self::assertSame('GBP',$regional->currency);
        self::assertSame(['10+','14.50','0.35'],$regional->price_table_rows[1]);
        self::assertSame('34.00',$p->fresh()->base_price);
        self::assertSame('12.50',$p->marketPrices()->where('currency','GBP')->firstOrFail()->listing_price);
        self::assertSame(['USD','GBP'],MarketContext::availableCurrencies());
        Prices::sync($p,['USD'],'USD',[]);
        self::assertFalse(Prices::forMarket(Product::query(),'GBP')->whereKey($p->getKey())->exists());
        self::assertSame(['USD'],MarketContext::availableCurrencies());
        self::assertSame('14.50',$p->marketPrices()->where('currency','GBP')->firstOrFail()->base_price);
        Prices::sync($p,['GBP'],'GBP',[]);
        self::assertFalse(Prices::forMarket(Product::query(),'USD')->whereKey($p->getKey())->exists());
        self::assertSame('GBP',Prices::apply($p->fresh(),'GBP')->currency);
    }

    public function test_missing_market_prices_and_unpriced_addons_are_drafts_not_an_amount_in_another_currency(): void
    {
        $p=$this->product();$p->update(['sample_available'=>true,'sample_charge'=>7.50]);
        Prices::sync($p,['USD','GBP','AUD'],'USD',['GBP'=>['general'=>$this->table()]]);
        self::assertFalse($p->marketPrices()->where('currency','GBP')->firstOrFail()->ready);
        self::assertFalse(Prices::forMarket(Product::query(),'AUD')->exists());
        Prices::sync($p,['GBP','USD'],'USD',['GBP'=>['general'=>$this->table(),'adjustments'=>['sample'=>'1.75']]]);
        self::assertSame('1.75',Prices::apply($p->fresh(),'GBP',true)->sample_charge);
        self::assertSame('7.50',Prices::apply($p->fresh(),'USD',true)->sample_charge);
    }

    public function test_fabrics_require_their_own_regional_table_and_are_not_mutated_by_projection(): void
    {
        $p=$this->product();
        $p->fabricPriceTables()->create(['fabric_key'=>'code:mesh','fabric_code'=>'mesh','fabric_label'=>'Mesh',
            'is_active'=>true,'price_table_headers'=>['Quantity','Product price'],'price_table_rows'=>[['1+','50.00']]]);
        Prices::sync($p,['GBP','USD'],'USD',['GBP'=>['general'=>$this->table()]]);
        self::assertFalse(Prices::forMarket(Product::query(),'GBP')->exists());
        $local=$this->table(); $local['rows'][1][1]='21.75';
        Prices::sync($p,['GBP','USD'],'USD',['GBP'=>['general'=>$this->table(),'fabrics'=>[$local+['key'=>'code:mesh','fabric_code'=>'mesh','label'=>'Mesh']]]]);
        $regional=Prices::apply($p->fresh(),'GBP',true);
        self::assertSame('21.75',$regional->fabricPriceTables->first()->tiers->last()->unit_price);
        self::assertSame($p->fabricPriceTables()->firstOrFail()->id,$regional->fabricPriceTables->first()->id);
        self::assertSame('50.00',$p->fresh()->fabricPriceTables->first()->price_table_rows[0][1]);
    }

    public function test_unsupported_currency_and_overlapping_band_cannot_publish_or_partially_replace_saved_tables(): void
    {
        $p=$this->product(); Prices::sync($p,['USD','GBP'],'USD',['GBP'=>['general'=>$this->table()]]);
        $table=$this->table(); $table['rows'][1][0]='4+';
        try {
            Prices::sync($p,['GBP','EUR'],'EUR',['GBP'=>['general'=>$table]]);
            self::fail('Overlapping tier accepted.');
        } catch(ValidationException $e) { self::assertArrayHasKey('market_books.GBP.general',$e->errors()); }
        self::assertSame('USD',$p->fresh()->market_default_currency);
        self::assertSame('14.50',Prices::apply($p->fresh(),'GBP')->base_price);
        $this->expectException(ValidationException::class);
        Prices::sync($p,['JPY'],'JPY',[]);
    }

    public function test_empty_legacy_base_default_is_not_published_as_free_after_enabling_native_market(): void
    {
        $p=$this->product(); $p->update(['price_table_rows'=>null,'base_price'=>0]);
        Prices::sync($p,['GBP'],'GBP',['GBP'=>['general'=>$this->table()]]);
        Prices::sync($p,['USD','GBP'],'GBP',[]);
        self::assertFalse(Prices::book($p->fresh(),'USD')->ready);
        $unpriced = Prices::apply($p->fresh(), 'USD', true);
        self::assertTrue($unpriced->market_unpriced);
        self::assertNull($unpriced->base_price);
        self::assertFalse(Prices::forMarket(Product::query(),'USD')->exists());
        self::assertSame('14.50',Prices::apply($p->fresh(),'GBP')->base_price);
        $p->update(['price_table_rows'=>[['1+','0.00','0.61']]]);
        Prices::refreshManaged($p);
        self::assertTrue(Prices::book($p->fresh(),'USD')->ready);
        self::assertTrue(Prices::forMarket(Product::query(), 'USD')->whereKey($p->id)->exists());
        self::assertSame('0.00', Prices::apply($p->fresh(), 'USD', true)->base_price);
    }

    public function test_fabric_only_book_uses_its_real_local_fabric_without_a_duplicate_general_table(): void
    {
        $p=$this->product();
        $p->update(['price_table_rows'=>null]);
        foreach (['mesh','poly'] as $i=>$key) {
            $p->fabricPriceTables()->create(['fabric_key'=>'code:'.$key,'fabric_code'=>$key,'fabric_label'=>ucfirst($key),'sort_order'=>$i,'is_active'=>true]);
        }
        $one=['key'=>'code:mesh','headers'=>['Quantity','Unit price'],'rows'=>[['12+','9.50']]];
        $two=['key'=>'code:poly','headers'=>['Quantity','Unit price'],'rows'=>[['5+','17.00']]];
        Prices::sync($p,['USD','GBP'],'GBP',['GBP'=>['fabrics'=>[$two,$one]]]);
        $book=Prices::book($p->fresh(),'GBP');
        self::assertTrue($book->ready);
        self::assertSame('9.50',$book->listing_price);
        self::assertSame(5,$book->minimum_quantity);
        self::assertSame('code:mesh',$book->data['general_source_fabric']);
        $gb=Prices::apply($p->fresh(),'GBP',true);
        self::assertSame($book->minimum_quantity,$gb->minimum_quantity);
        self::assertSame('9.50',$gb->priceTiers->first()->unit_price);
        self::assertNull($p->fresh()->price_table_rows);
        $p->fabricPriceTables()->create(['fabric_key'=>'code:new','fabric_label'=>'New','is_active'=>true]);
        Prices::refreshManaged($p);
        self::assertFalse(Prices::book($p->fresh(),'GBP')->ready);
        self::assertFalse(Prices::forMarket(Product::query(),'GBP')->exists());
    }

    public function test_legacy_writer_refreshes_index_and_draft_state_without_filling_missing_local_prices(): void
    {
        $p=$this->product();
        Prices::sync($p,['USD','GBP'],'USD',['GBP'=>['general'=>$this->table()]]);
        $p->update(['minimum_quantity'=>12,'sample_available'=>true,'sample_charge'=>4,'price_table_rows'=>[['12+','77.70','0.61']]]);
        Prices::refreshManaged($p);
        $usd=Prices::book($p->fresh(),'USD');
        self::assertSame(12,$usd->minimum_quantity);
        self::assertSame('77.70',$usd->listing_price);
        self::assertFalse(Prices::forMarket(Product::query(),'GBP')->exists());
        self::assertSame('14.50',Prices::book($p->fresh(),'GBP')->base_price);
    }

    public function test_a_new_native_fabric_added_after_publication_does_not_silently_receive_a_generic_market_rate(): void
    {
        $p=$this->product();
        Prices::sync($p,['USD','GBP'],'GBP',['GBP'=>['general'=>$this->table()]]);
        $card=Prices::apply($p->fresh(),'GBP');
        $p->fabricPriceTables()->create(['fabric_key'=>'code:new-fabric','fabric_code'=>'new-fabric','fabric_label'=>'New fabric','is_active'=>true]);
        $detail = Prices::apply($card,'GBP',true);
        self::assertTrue($detail->market_price_incomplete);
        self::assertFalse($detail->fabricPriceTables->contains('fabric_key', 'code:new-fabric'));
        self::assertArrayHasKey('code:new-fabric', $detail->market_missing_fabric_keys);
        self::assertSame(['10+','14.50','0.35'], $detail->price_table_rows[1], 'The genuine general GBP table is still present.');
        self::assertSame('14.50', Prices::book($p->fresh(), 'GBP')->base_price);
        self::assertSame('34.00', $p->fresh()->base_price);
    }

    public function test_unpriced_products_stay_visible_but_cannot_enter_price_dependent_quote_or_cart_actions(): void
    {
        $p = $this->product();
        Prices::sync($p, ['USD','GBP'], 'USD', []);
        $this->withSession([MarketContext::SESSION_KEY=>'GBP']);
        self::assertContains('GBP', MarketContext::availableCurrencies(), 'A view-only region remains selectable.');
        $this->get(route('products.show', $p->slug))->assertOk();
        $this->getJson(route('products.suggestions', ['q'=>'jersey']))
            ->assertOk()->assertSee('Price unavailable')->assertDontSee('34.00');
        $this->getJson(route('quote.products.search', ['q'=>'jersey']))->assertOk()->assertJsonCount(0, 'products');
        $this->getJson(route('quote.products.show', $p->id))->assertNotFound();
        $cart = app(\App\Services\Cart\CartService::class);
        $result = $cart->store(['product_slug'=>$p->slug, 'quantity'=>10, 'market_currency'=>'GBP']);
        self::assertFalse($result['checkout_ready']);
        self::assertSame('34.00', $p->fresh()->base_price);
        $this->withSession([MarketContext::SESSION_KEY=>'USD']);
        $this->getJson(route('quote.products.show', $p->id))->assertOk();
    }

    public function test_partial_fabric_book_preserves_authored_rate_but_never_substitutes_it_for_an_unpriced_choice(): void
    {
        $p = $this->product();
        $p->update(['is_customizable'=>false, 'jersey_roster_enabled'=>false, 'product_profile'=>'bag', 'shipping_methods_enabled'=>true, 'production_methods_enabled'=>false]);
        $p->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table',
            'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        $group = $p->optionGroups()->create(['name'=>'Fabric','code'=>'fabric','type'=>'buttons','display_mode'=>'customer','is_active'=>true]);
        foreach (['mesh','poly'] as $code) {
            $group->values()->create(['label'=>ucfirst($code),'code'=>$code,'is_active'=>true,'charge_type'=>'included']);
            $p->fabricPriceTables()->create(['fabric_key'=>'code:'.$code,'fabric_code'=>$code,'fabric_label'=>ucfirst($code),'is_active'=>true]);
        }
        $mesh = $this->table();
        $mesh['rows'][1][1] = '21.75';
        Prices::sync($p, ['USD','GBP'], 'USD', ['GBP'=>['general'=>$this->table(), 'fabrics'=>[$mesh+['key'=>'code:mesh','label'=>'Mesh']]]]);
        MarketContext::runWith('GBP', function () use ($p, $mesh): void {
            $cart = app(\App\Services\Cart\CartService::class);
            $line = fn(string $fabric) => ['product_slug'=>$p->slug,'quantity'=>10,'market_currency'=>'GBP',
                'configuration_json'=>json_encode(['shipping_method'=>'normal', 'selections'=>['fabric'=>$fabric]], JSON_THROW_ON_ERROR)];
            $valid = $cart->store($line('mesh'));
            self::assertTrue($valid['checkout_ready'], $valid['items'][0]['configuration_error'] ?? '');
            self::assertSame(217.5, $valid['subtotal']);
            $missing = $cart->store($line('poly'));
            self::assertFalse($missing['checkout_ready']);
            self::assertContains('No price is available for the selected fabric in this shopping region.', array_column($missing['items'], 'configuration_error'));
            // Saving an empty draft table is no more a price than omitting that fabric altogether.
            Prices::sync($p, ['USD','GBP'], 'USD', ['GBP'=>['general'=>$this->table(), 'fabrics'=>[
                $mesh+['key'=>'code:mesh','label'=>'Mesh'], ['key'=>'code:poly','label'=>'Poly','rows'=>[]],
            ]]]);
            $emptyDraft = $cart->summary();
            self::assertFalse($emptyDraft['checkout_ready']);
            self::assertContains('No price is available for the selected fabric in this shopping region.', array_column($emptyDraft['items'], 'configuration_error'));
        });
        self::assertSame('14.50', Prices::book($p->fresh(),'GBP')->base_price);
        self::assertSame('34.00', $p->fresh()->base_price);
    }

    public function test_a_foreign_currency_or_shipping_column_cannot_be_the_checkout_unit_price(): void
    {
        $p=$this->product();$table=$this->table();
        foreach (['foreign_currency','shipping_column'] as $bad) {
            $b=$table;
            if ($bad==='foreign_currency') $b['rows'][0][1]='$16.00';
            else $b['highlight_column']=2;
            try { Prices::sync($p,['USD','GBP'],'USD',['GBP'=>['general'=>$b]]); self::fail('Wrong market/unit column accepted.'); }
            catch (ValidationException $e) { self::assertArrayHasKey('market_books.GBP.general',$e->errors()); }
        }
        self::assertNull($p->fresh()->market_default_currency);
        self::assertSame(0,$p->marketPrices()->count());
    }

    public function test_internal_market_context_is_nested_and_restored_after_exception(): void
    {
        self::assertSame('USD',MarketContext::current());
        MarketContext::runWith('GBP',function () {
            self::assertSame('£1.00',MarketContext::format(1));
            try { MarketContext::runWith('AUD', function () { self::assertSame('A$2.00',MarketContext::format(2)); throw new \RuntimeException('simulated'); }); }
            catch (\RuntimeException) {}
            self::assertSame('GBP',MarketContext::current());
        });
        self::assertSame('USD',MarketContext::current());
    }
}
