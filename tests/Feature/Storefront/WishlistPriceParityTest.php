<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Product;
use App\Models\ProductWishlist;
use App\Models\SaleCampaign;
use App\Models\User;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WishlistPriceParityTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function product(string $name, string $currency, float $price): Product
    {
        return Product::query()->create([
            'name'=>$name, 'slug'=>strtolower(str_replace(' ', '-', $name)), 'sku'=>str_replace(' ', '-', $name),
            'status'=>'active', 'is_active'=>true, 'published_at'=>now()->subDay(),
            'currency'=>$currency, 'base_price'=>$price, 'minimum_quantity'=>1,
        ]);
    }

    public function test_market_scoped_guest_and_customer_preview_use_the_same_authoritative_listing_prices(): void
    {
        $hoodie = $this->product('Warm Hoodie', 'GBP', 13.55);
        $hoodie->priceTiers()->create(['label'=>'1000+', 'minimum_quantity'=>1000, 'unit_price'=>11.10]);
        $book = ['headers'=>['Quantity','Product price'], 'rows'=>[['1+','23.42']]];
        ProductMarketPricing::sync($hoodie, ['GBP','USD'], 'GBP', ['USD'=>['general'=>$book]]);
        $unavailable = $this->product('US Only', 'USD', 200.00);
        $free = $this->product('Explicit Free', 'GBP', 0);
        $free->priceTiers()->create(['label'=>'1+', 'minimum_quantity'=>1, 'unit_price'=>0]);
        $blank = $this->product('Blank Price', 'GBP', 0);

        $ids = [$hoodie->id, $unavailable->id, $free->id, $blank->id];
        $response = $this->postJson(route('wishlist.guest-products'), ['product_ids'=>$ids]);
        $guest = $response->assertOk()->assertJsonPath('currency','GBP')
            ->assertJsonPath("products.{$hoodie->id}.price", 11.1)
            ->assertJsonPath("products.{$hoodie->id}.price_available", true)
            ->assertJsonPath("products.{$unavailable->id}.price", null)
            ->assertJsonPath("products.{$unavailable->id}.price_available", false)
            ->assertJsonPath("products.{$free->id}.price", 0)
            ->assertJsonPath("products.{$free->id}.price_available", true)
            ->assertJsonPath("products.{$blank->id}.price_available", false)
            ->json('products');

        $customer = User::factory()->create(['role'=>'customer','is_active'=>true, 'email_verified_at'=>now()]);
        foreach ($ids as $id) ProductWishlist::query()->create(['user_id'=>$customer->id,'product_id'=>$id]);
        $this->actingAs($customer, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int) $customer->auth_session_version]);
        $preview = $this->getJson(route('wishlist.preview'))->assertOk()->assertJsonPath('currency','GBP')
            ->assertJsonPath('total_items',4)->json('items');
        foreach ($preview as $item) {
            foreach (['price_available','price','currency','original_price'] as $key) {
                $this->assertSame($guest[$item['id']][$key], $item[$key]);
            }
        }
        $this->get(route('wishlist.index'))->assertOk()
            ->assertSee('£11.10')->assertSee('£0.00')->assertSee('Price unavailable');

        $this->post(route('shopping-region.select'), ['currency'=>'USD','page'=>'faq'])
            ->assertStatus(303)->assertSessionHas(MarketContext::SESSION_KEY,'USD');
        $guestUsd = $this->postJson(route('wishlist.guest-products'), ['product_ids'=>$ids])
            ->assertOk()->assertJsonPath('currency','USD')
            ->assertJsonPath("products.{$hoodie->id}.price",23.42)
            ->assertJsonPath("products.{$free->id}.price_available",false)
            ->json('products');
        $previewUsd = $this->getJson(route('wishlist.preview'))->assertOk()->assertJsonPath('currency','USD')->json('items');
        foreach ($previewUsd as $item) {
            $this->assertSame($guestUsd[$item['id']]['price'], $item['price']);
            $this->assertSame($guestUsd[$item['id']]['price_available'], $item['price_available']);
        }
        $other = User::factory()->create(['role'=>'customer','is_active'=>true, 'email_verified_at'=>now()]);
        $this->actingAs($other,'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int) $other->auth_session_version])->getJson(route('wishlist.preview'))->assertOk()->assertJsonPath('total_items',0);
    }

    public function test_fully_discounted_authored_price_remains_available_but_missing_prices_do_not_become_free(): void
    {
        $priced = $this->product('Full Offer', 'GBP', 25);
        $unpriced = $this->product('Foreign Only', 'USD', 25);
        $blank = $this->product('Unpriced Legacy', 'GBP', 0);
        SaleCampaign::query()->create([
            'name'=>'Full offer', 'status'=>'live',
            'discount_type'=>'percentage', 'discount_value'=>100,
            'starts_at'=>now()->subHour(), 'ends_at'=>now()->addHour(),
            'timezone'=>'UTC', 'repeat_weekdays'=>false, 'weekdays'=>[],
            'applies_to'=>'all','show_sale_badge'=>true,'show_sale_page'=>true,'priority'=>10,
        ]);
        $this->postJson(route('wishlist.guest-products'), ['product_ids'=>[$priced->id,$unpriced->id,$blank->id]])
            ->assertOk()
            ->assertJsonPath("products.{$priced->id}.price",0)
            ->assertJsonPath("products.{$priced->id}.price_available",true)
            ->assertJsonPath("products.{$priced->id}.original_price",25)
            ->assertJsonPath("products.{$unpriced->id}.price_available",false)
            ->assertJsonPath("products.{$blank->id}.price_available",false);
    }
}
