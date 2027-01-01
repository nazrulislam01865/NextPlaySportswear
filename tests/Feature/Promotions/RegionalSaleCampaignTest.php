<?php

namespace Tests\Feature\Promotions;

use App\Models\Product;
use App\Models\SaleCampaign;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Promotions\SaleCampaignService;
use App\Support\AdminRbac;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionalSaleCampaignTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return [
            'campaign_name' => 'Training kit offer', 'submit_action' => 'publish', 'discount_type' => 'fixed',
            'market_terms' => [
                'USD' => ['enabled' => '1', 'discount_value' => '4.31', 'maximum_discount' => '3.25'],
                'GBP' => ['enabled' => '1', 'discount_value' => '1.72', 'maximum_discount' => ''],
            ],
            'start_date' => now()->subDay()->format('Y-m-d'), 'start_time' => '00:00',
            'end_date' => now()->addDay()->format('Y-m-d'), 'end_time' => '23:59', 'timezone' => 'UTC',
            'applies_to' => 'all', 'priority' => 1, 'show_sale_badge' => '1', 'show_sale_page' => '1',
        ];
    }

    private function product(): Product
    {
        $p = Product::create([
            'name' => 'Regional bag', 'slug' => 'regional-sale-bag', 'sku' => 'QA-SALE', 'status' => 'active',
            'is_active' => true, 'published_at' => now()->subDay(), 'currency' => 'USD', 'base_price' => 17,
            'minimum_quantity' => 1, 'is_customizable' => false, 'track_inventory' => false,
            'product_profile' => 'bag', 'jersey_roster_enabled' => false, 'shipping_methods_enabled' => true,
            'production_methods_enabled' => false, 'artwork_upload_enabled' => false, 'existing_design_enabled' => false,
            'price_table_headers' => ['Quantity', 'Product price', 'Normal shipping'], 'price_table_highlight_column' => 1,
            'price_table_rows' => [['1+', '17.00', '1.28']],
        ]);
        $p->priceTiers()->create(['label'=>'1+', 'minimum_quantity'=>1, 'unit_price'=>17, 'sort_order'=>1]);
        $p->shippingMethods()->create(['name'=>'Normal shipping', 'code'=>'normal', 'charge_type'=>'price_table',
            'price_adjustment'=>0, 'minimum_days'=>1, 'maximum_days'=>4, 'is_default'=>true, 'is_active'=>true]);
        ProductMarketPricing::sync($p, ['USD','GBP'], 'USD', ['GBP'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping'], 'rows'=>[['1+','7.00','0.80']], 'highlight_column'=>1,
        ]]]);

        return $p;
    }

    public function test_one_admin_sale_uses_independent_prices_in_the_actual_listing_product_and_cart_routes(): void
    {
        AdminRbac::syncDefaults(true);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->post(route('admin.promotions.sales.store'), $this->payload())
            ->assertRedirect(route('admin.promotions.sales.index'))->assertSessionHasNoErrors();
        $sale = SaleCampaign::sole();
        self::assertSame('4.31', $sale->market_terms['USD']['discount_value']);
        self::assertSame('1.72', $sale->market_terms['GBP']['discount_value']);
        self::assertNull($sale->market_terms['GBP']['maximum_discount']);
        $this->get(route('admin.promotions.sales.edit', $sale))->assertOk()
            ->assertSee('market_terms[USD][discount_value]', false)->assertSee('market_terms[GBP][discount_value]', false);
        $this->get(route('admin.promotions.sales.index'))->assertOk()->assertSee('$4.31 off')->assertSee('£1.72 off');
        $product = $this->product();
        $options = $this->getJson(route('admin.promotions.sales.options', ['type'=>'products', 'q'=>'Regional bag']))
            ->assertOk()->json('options.0.prices');
        self::assertEquals(['GBP'=>7, 'USD'=>17], $options);
        $this->withCookie(config('session.cookie'), 'regional-sale-test-session');
        foreach (['USD' => [13.75, 3.25, 4.31], 'GBP' => [5.28, 1.72, 1.72]] as $code => [$unit, $savings, $value]) {
            $this->post(route('shopping-region.select'), ['currency' => $code])->assertSessionHasNoErrors();
            $this->get(route('products.index'), ['X-Storefront-Partial'=>'product-results'])->assertOk()
                ->assertSee(MarketContext::format($unit, $code), false);
            $page = $this->get(route('products.show', $product->slug))->assertOk();
            $full = $page->viewData('product');
            self::assertSame($unit, (float) $full['display_unit_price']);
            self::assertSame($value, $full['sale_campaigns'][0]['discount_value'], 'The rendered product configurator gets only this market’s rule');
            self::assertSame($code, $full['sale_campaigns'][0]['currency']);
            $this->post(route('cart.items.store'), [
                'product_slug'=>$product->slug, 'quantity'=>2, 'market_currency'=>$code,
                'unit_price'=>0.01, 'configuration_json'=>json_encode(['shipping_method'=>'normal']),
            ])->assertSessionHasNoErrors();
            $cart = app(CartService::class)->summary();
            self::assertSame($code, $cart['currency']);
            self::assertSame($unit, (float) $cart['items'][0]['unit_price']);
            self::assertSame(2 * $savings, $cart['sale_savings']);
        }
        $this->post(route('shopping-region.select'), ['currency'=>'USD'])->assertSessionHasNoErrors();
        self::assertSame(27.5, app(CartService::class)->summary()['subtotal']);
    }

    public function test_single_market_percentage_cap_missing_market_and_stale_legacy_form_cannot_reset_the_offer(): void
    {
        AdminRbac::syncDefaults(true);
        $admin = User::factory()->create(['role'=>'super_admin', 'is_active'=>true]);
        $data = $this->payload();
        $data['discount_type'] = 'percentage';
        $data['market_terms'] = ['GBP'=>['enabled'=>'1', 'discount_value'=>'15', 'maximum_discount'=>'2.15'], 'USD'=>['enabled'=>'0']];
        $this->actingAs($admin, 'admin')->post(route('admin.promotions.sales.store'), $data)->assertSessionHasNoErrors();
        $sale = SaleCampaign::sole();
        self::assertSame(['GBP'], array_keys($sale->market_terms));
        self::assertSame('0.00', $sale->discount_value, 'Legacy USD mirror must not receive a pound amount.');
        $svc = app(SaleCampaignService::class);
        foreach (['GBP'=>2.15, 'USD'=>null, 'EUR'=>null, 'again'=>2.15] as $code=>$expected) {
            $result = MarketContext::runWith($code === 'again' ? 'GBP' : $code, fn () => $svc->contextForProduct(['id'=>1], 100));
            self::assertSame($expected, $result['best']['discount_amount'] ?? null);
            self::assertSame($expected !== null, $result['sale_page_eligible']);
        }
        $data['market_terms']['GBP']['discount_value'] = '100.01';
        $this->put(route('admin.promotions.sales.update', $sale), $data)->assertSessionHasErrors('market_terms.GBP.discount_value');
        unset($data['market_terms']);
        $data['discount_value'] = 99;
        $this->put(route('admin.promotions.sales.update', $sale), $data)->assertSessionHasErrors('market_terms');
        self::assertSame('15.00', $sale->fresh()->market_terms['GBP']['discount_value']);
        // The same form can deliberately switch eligibility and keep only USD.
        $data['market_terms'] = ['GBP'=>['enabled'=>'0'], 'USD'=>['enabled'=>'1', 'discount_value'=>'5']];
        $this->put(route('admin.promotions.sales.update', $sale), $data)->assertSessionHasNoErrors();
        self::assertSame(['USD'], array_keys($sale->fresh()->market_terms));
        self::assertSame('5.00', $sale->fresh()->discount_value);
    }

    public function test_preexisting_fixed_amounts_and_caps_stay_usd_only_and_uncapped_percentages_keep_their_original_reach(): void
    {
        $attributes = ['name'=>'Old promotion', 'status'=>'live', 'starts_at'=>now()->subDay(), 'ends_at'=>now()->addDay(),
            'timezone'=>'UTC', 'applies_to'=>'all', 'priority'=>1, 'show_sale_page'=>true];
        $fixed = SaleCampaign::create($attributes + ['discount_type'=>'fixed', 'discount_value'=>10]);
        $capped = SaleCampaign::create($attributes + ['discount_type'=>'percentage', 'discount_value'=>20, 'maximum_discount'=>9]);
        $plain = SaleCampaign::create($attributes + ['discount_type'=>'percentage', 'discount_value'=>8]);
        foreach ([$fixed,$capped] as $campaign) {
            self::assertNull($campaign->termsForCurrency('GBP'));
            self::assertNotNull($campaign->termsForCurrency('USD'));
        }
        self::assertSame('8.00', $plain->termsForCurrency('GBP')['discount_value']);
        self::assertNull($plain->fresh()->market_terms);
    }
}
