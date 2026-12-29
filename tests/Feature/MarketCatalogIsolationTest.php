<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Storefront\ProductCatalogService;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketCatalogIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function product(string $slug, float $native): Product
    {
        return Product::create(['name'=>'Market item '.$slug,'slug'=>$slug,'sku'=>strtoupper($slug),'status'=>'active',
            'base_price'=>$native,'currency'=>'GBP','minimum_quantity'=>1,'is_featured'=>true,'is_active'=>true,'published_at'=>now()]);
    }

    private function book(string $price, int $minimum = 1): array
    {
        return ['general'=>['headers'=>['Quantity','Product price'],'highlight_column'=>1,'rows'=>[[$minimum.'+',$price]]]];
    }

    public function test_distinct_prices_across_public_read_models_and_warm_market_switches(): void
    {
        $this->assertSame('GBP', MarketContext::current());
        $canada = new \App\Models\InvoiceCurrency(['name'=>'Canadian Dollar','is_active'=>true,'storefront_enabled'=>true,
            'storefront_default'=>false,'storefront_region'=>'CA','storefront_label'=>'Canada','storefront_flag'=>'🇨🇦','storefront_symbol'=>'C$','storefront_sort_order'=>50]);
        $canada->code='CAD'; $canada->save();
        $shared = $this->product('regional-jersey', 31.11);
        $legacy = $this->product('legacy-jersey', 11.11);
        $alternate = $this->product('second-jersey', 51.11);
        ProductMarketPricing::sync($shared, ['GBP','USD','EUR','AUD','CAD'], 'GBP', [
            'USD'=>$this->book('72.22', 25),'EUR'=>$this->book('83.33'),'AUD'=>$this->book('94.44'),'CAD'=>$this->book('105.55'),
        ]);
        ProductMarketPricing::sync($alternate, ['GBP','USD'], 'GBP', ['USD'=>$this->book('21.22')]);
        $catalog=app(ProductCatalogService::class);

        foreach (['GBP'=>31.11,'USD'=>72.22,'EUR'=>83.33,'AUD'=>94.44,'CAD'=>105.55] as $currency=>$rate) {
            MarketContext::runWith($currency, function () use ($catalog,$shared,$legacy,$currency,$rate) {
                $full=$catalog->findFullBySlug($shared->slug);
                $this->assertSame($currency,$full['currency']);
                $this->assertEquals($rate,$full['display_unit_price']);
                foreach ([$catalog->latest(8),$catalog->featured(8),$catalog->suggestions('jersey'),$catalog->all()] as $rows) {
                    $item=collect($rows)->firstWhere('slug',$shared->slug);
                    $this->assertNotNull($item);
                    $this->assertSame($currency,$item['currency']);
                    $this->assertStringContainsString(MarketContext::format($rate,$currency),$item['price']);
                }
                if ($currency!=='GBP') {
                    // A product with no price book for this market is never hidden: it stays
                    // visible view-only with a blank/"Price unavailable" table.
                    $legacyFull=$catalog->findFullBySlug($legacy->slug);
                    $this->assertNotNull($legacyFull);
                    $this->assertTrue($legacyFull['market_price_incomplete']);
                    $this->assertTrue($legacyFull['market_unpriced']);
                    $this->assertSame('Price unavailable',$legacyFull['price']);
                    $legacySuggestion=collect($catalog->suggestions('legacy-jersey'))->firstWhere('slug',$legacy->slug);
                    $this->assertNotNull($legacySuggestion);
                    $this->assertSame('Price unavailable',$legacySuggestion['price']);
                }
            });
        }
        MarketContext::runWith('USD', function () use ($catalog) {
            // Unpriced products are listed too (never hidden); order-independent since the
            // legacy item has no USD listing price to sort by.
            $this->assertEqualsCanonicalizing(['legacy-jersey','second-jersey','regional-jersey'],collect($catalog->searchPaginated(['sort'=>'price-low'])->items())->pluck('slug')->all());
            $this->assertSame(['second-jersey'],collect($catalog->searchPaginated(['max_price'=>30])->items())->pluck('slug')->all());
            $this->assertSame(['regional-jersey'],collect($catalog->searchPaginated(['moq'=>['25-49']])->items())->pluck('slug')->all());
            $this->assertSame('USD', $catalog->latest(8)[0]['currency']);
        });
    }

    public function test_region_specific_category_fragments_sale_and_home_feed_never_mix_prices(): void
    {
        $category=\App\Models\Category::create(['name'=>'Uniforms','description'=>'Team uniforms','image_url'=>'','image_alt'=>'Uniforms','cta_label'=>'View Category','slug'=>'market-uniforms','display_type'=>'collection','category_type'=>'standard',
            'page_template'=>'product_grid','status'=>'active','is_active'=>true,'is_visible_in_catalog'=>true,'is_visible_in_menu'=>true]);
        $shared=$this->product('shared-uniform',36.50);
        $native=$this->product('us-only-uniform',99);
        foreach ([$shared,$native] as $p) $p->update(['category_id'=>$category->id]);
        ProductMarketPricing::sync($native,['USD'],'USD',['USD'=>$this->book('99.00')]);
        ProductMarketPricing::sync($shared,['GBP','USD'],'GBP',['USD'=>$this->book('81.00')]);
        $campaign=['name'=>'Clearance','status'=>'live','discount_type'=>'fixed','discount_value'=>30,
            'starts_at'=>now()->subDay(),'ends_at'=>now()->addDay(),'timezone'=>'UTC','repeat_weekdays'=>false,
            'weekdays'=>[],'applies_to'=>'all','show_sale_badge'=>true,'show_sale_page'=>true,'priority'=>4];
        \App\Models\SaleCampaign::create($campaign);
        \App\Models\SaleCampaign::create(array_merge($campaign,['name'=>'Percentage offer','discount_type'=>'percentage','discount_value'=>20]));
        $this->withSession([MarketContext::SESSION_KEY=>'USD']);
        $us=$this->get(route('home.latest-products'))->assertOk()->json('signature');
        $this->withSession([MarketContext::SESSION_KEY=>'GBP']);
        $this->get(route('home.latest-products',['signature'=>$us]))->assertOk()->assertJsonPath('changed',true)->assertSee('36.50')->assertDontSee('99.00');
        foreach ([route('products.index'),route('categories.show',$category->slug)] as $url) {
            // The US-only product is no longer hidden in GBP: it appears view-only with
            // "Price unavailable", and never leaks its native USD amount.
            $this->get($url,['X-Storefront-Partial'=>'product-results'])->assertOk()
                ->assertSee('36.50')->assertSee($native->name)->assertSee('Price unavailable')->assertDontSee('99.00');
        }
        $this->get(route('sale.index'),['X-Storefront-Partial'=>'product-results'])->assertOk()->assertSee('29.20')->assertDontSee('From £6.50')->assertDontSee($native->name);
        $this->withSession([MarketContext::SESSION_KEY=>'USD']);
        $this->get(route('sale.index'),['X-Storefront-Partial'=>'product-results'])->assertOk()->assertSee('51.00');

    }

    public function test_native_and_independent_equal_amounts_use_identical_unit_and_shipping_calculation(): void
    {
        $p=$this->product('parity-jersey',12.50);
        $p->update(['minimum_quantity'=>10,'price_table_headers'=>['Quantity','Product price (USD)','Shipping'],
            'price_table_rows'=>[['10–19','$12.50','$0.75'],['20+','$9.50','$0.50']],'price_table_highlight_column'=>1]);
        foreach ([[10,19,12.5],[20,null,9.5]] as [$min,$max,$unit]) {
            $p->priceTiers()->create(['minimum_quantity'=>$min,'maximum_quantity'=>$max,'unit_price'=>$unit,'label'=>$max===null ? "$min+" : "{$min}–{$max}"]);
        }
        $general=['headers'=>['Quantity','Product price','Shipping'],'highlight_column'=>1,
            'rows'=>[['10–19','12.50','0.75'],['20+','9.50','0.50']]];
        $p->fabricPriceTables()->create(['fabric_key'=>'code:mesh','fabric_code'=>'mesh','fabric_label'=>'Mesh','is_active'=>true,
            'price_table_headers'=>$general['headers'],'price_table_rows'=>[['10–19','$13.50','$0.75'],['20+','$10.50','$0.50']],
            'price_table_highlight_column'=>1]);
        $fabric=$general; $fabric['rows']=[['10–19','13.50','0.75'],['20+','10.50','0.50']];
        ProductMarketPricing::sync($p,['GBP','USD'],'GBP',['USD'=>['general'=>$general,'fabrics'=>[$fabric+['key'=>'code:mesh','fabric_code'=>'mesh','label'=>'Mesh']]]]);
        foreach (['GBP','USD'] as $currency) MarketContext::runWith($currency,function () use ($p) {
            $product=app(ProductCatalogService::class)->findFullBySlug($p->slug);
            $this->assertSame(10,$product['minimum_quantity']);
            foreach ([['price_table',12.50,9.50],['fabric_price_tables',13.50,10.50]] as [$key,$low,$high]) {
                $table=$key==='price_table' ? $product[$key] : $product[$key][0];
                foreach ([[10,$low,0.75],[20,$high,0.50],[22,$high,0.50]] as [$qty,$unit,$rate]) {
                    $this->assertEquals($unit,\App\Support\PriceTableUnitPrice::forQuantity($table,$qty));
                    $this->assertEquals($qty*$rate,$qty*\App\Support\PriceTableShipping::parseMoney($table['rows'][$qty<20?0:1][2]));
                }
            }
        });
    }

    public function test_public_routes_show_unavailable_and_incomplete_books_view_only_while_native_stays_unchanged(): void
    {
        $incomplete=$this->product('incomplete-jersey',15);
        ProductMarketPricing::sync($incomplete,['GBP','USD'],'GBP',['USD'=>$this->book('')]);
        $disabled=$this->product('disabled-jersey',16);
        ProductMarketPricing::sync($disabled,['GBP'],'GBP',['USD'=>$this->book('44.99')]);
        $shown=$this->product('listed-jersey',13);
        ProductMarketPricing::sync($shown,['GBP','USD'],'GBP',['USD'=>$this->book('73.62')]);
        $this->withSession([MarketContext::SESSION_KEY=>'USD']);
        // Never hidden: an incomplete book and a disabled book both render view-only
        // (the detail page loads instead of 404) and never leak another market's price.
        $this->get(route('products.show',$incomplete->slug))->assertOk();
        $this->get(route('products.show',$disabled->slug))->assertOk()->assertDontSee('44.99');
        // Suggestions list every matching published product; unpriced ones read "Price unavailable".
        $this->get(route('products.suggestions',['q'=>'jersey']))->assertOk()->assertJsonCount(3,'data')
            ->assertSee('Price unavailable')->assertSee('73.62')->assertDontSee('44.99');
        $this->get(route('products.show',$shown->slug))->assertOk()->assertSee('73.62');
        $this->withSession([MarketContext::SESSION_KEY=>'GBP'])->get(route('products.suggestions',['q'=>'listed-jersey']))
            ->assertOk()->assertSee('13.00')->assertDontSee('73.62');
    }
}
