<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\ShoppingCartItem;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductMoqTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $min, array $overrides = []): Product
    {
        $this->withCookie(config('session.cookie'), Str::random(40));
        return Product::query()->create($overrides + [
            'name'=>'Team item', 'slug'=>'qa-team-item', 'sku'=>'MOQ-TEST', 'status'=>'active',
            'is_active'=>true, 'published_at'=>now()->subDay(), 'base_price'=>12, 'currency'=>'USD',
            'minimum_quantity'=>$min, 'maximum_quantity'=>100, 'track_inventory'=>false,
            'is_customizable'=>false, 'product_profile'=>'bag', 'jersey_roster_enabled'=>false,
            'shipping_methods_enabled'=>false, 'production_methods_enabled'=>false,
            'artwork_upload_enabled'=>false, 'existing_design_enabled'=>false,
        ]);
    }

    public function test_product_page_exposes_each_configured_measurement_quantity_without_a_start_gate(): void
    {
        $product = $this->product(12);
        $group = $product->sizeGroups()->create(['name' => 'Size Chart', 'code' => 'team', 'is_active' => true]);
        foreach (['measurements' => 'Measurements', '32cm' => '32 cm'] as $code => $label) {
            $group->sizes()->create(['code' => $code, 'label' => $label, 'is_active' => true]);
        }

        $response = $this->get(route('products.show', $product->slug))->assertOk();
        $dom = new \DOMDocument();
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $fields = $xpath->query('//*[@id="np-product-step-panel-2"]//input[@type="number"]');
        $this->assertCount(2, $fields);
        $names = [];
        foreach ($fields as $field) {
            $names[] = $field->getAttribute('aria-label');
            $this->assertSame('0', $field->getAttribute('min'));
            $this->assertFalse($field->hasAttribute('x-show'), 'The shopper must not have to uncover a hidden quantity input.');
        }
        $this->assertEqualsCanonicalizing(['Size Chart Measurements quantity', 'Size Chart 32 cm quantity'], $names);
        $this->assertSame(0, $xpath->query('//*[@id="np-product-step-panel-2"]//button[contains(@class, "np-quantity-card__start")]')->length);
    }

    public function test_product_moq_is_enforced_on_add_edit_and_cart_updates_in_single_pieces(): void
    {
        $p=$this->product(25);
        $base=['product_slug'=>$p->slug];
        $this->post(route('cart.items.store'),$base+['quantity'=>24])->assertSessionHasErrors('configuration');
        $this->assertSame(0,ShoppingCartItem::count());
        $this->post(route('cart.items.store'),$base+['quantity'=>25])->assertRedirect(route('cart.index'));
        $row=ShoppingCartItem::sole();
        $this->assertSame(25,$row->quantity);
        $this->withCredentials()->patchJson(route('cart.items.update',$row->item_key),['quantity'=>24])->assertStatus(422);
        $this->assertSame(25,$row->fresh()->quantity);
        $this->withCredentials()->patchJson(route('cart.items.update',$row->item_key),['quantity'=>26])->assertOk()->assertJsonPath('item.quantity',26);
        $this->patch(route('cart.items.options.update',$row->item_key),$base+['quantity'=>5])->assertSessionHasErrors('configuration');
        $this->assertSame(26,$row->fresh()->quantity);
    }

    public function test_size_allocation_controls_the_total_and_one_size_does_not_need_25_alone(): void
    {
        $p=$this->product(25);
        $g=$p->sizeGroups()->create(['name'=>'Team sizes','code'=>'team','is_active'=>true]);
        foreach(['m','l'] as $size) $g->sizes()->create(['label'=>strtoupper($size),'code'=>$size,'is_active'=>true]);
        $payload=fn($m,$l)=>['product_slug'=>$p->slug,'quantity'=>25,'configuration_json'=>json_encode(['quantities'=>['team:m'=>$m,'team:l'=>$l]],JSON_THROW_ON_ERROR)];
        $this->post(route('cart.items.store'),$payload(10,14))->assertSessionHasErrors('configuration');
        $this->post(route('cart.items.store'),$payload(10,15))->assertRedirect(route('cart.index'));
        $row=ShoppingCartItem::sole();
        $this->assertSame(25,$row->quantity);
        $this->assertSame(['team:m'=>10,'team:l'=>15],$row->customization['configuration']['quantities']);
        $this->post(route('cart.items.store'),$payload(10,15))->assertRedirect(route('cart.index'));
        $this->assertSame(50,$row->fresh()->quantity);
        $this->assertSame(['team:m'=>20,'team:l'=>30],$row->fresh()->customization['configuration']['quantities']);
    }

    public function test_saved_quantity_is_not_raised_on_read_after_a_new_product_minimum(): void
    {
        $p=$this->product(5);
        $this->post(route('cart.items.store'),['product_slug'=>$p->slug,'quantity'=>5])->assertRedirect(route('cart.index'));
        $row=ShoppingCartItem::sole();
        $p->update(['minimum_quantity'=>25]);
        Cache::flush();
        $this->get(route('cart.index'))->assertOk()->assertSee('Minimum order quantity is 25 pieces.');
        $this->assertFalse(app(CheckoutService::class)->hasCheckoutItems());
        $this->assertSame(5,$row->fresh()->quantity);
        $this->withCredentials()->patchJson(route('cart.items.update',$row->item_key),['quantity'=>25])->assertOk();
        $this->assertTrue(app(CartService::class)->summary()['checkout_ready']);
    }

    public function test_insufficient_stock_is_not_made_purchasable_by_default_moq(): void
    {
        $p=$this->product(10,['track_inventory'=>true,'stock_quantity'=>5,'allow_backorder'=>false]);
        $this->get(route('products.show',$p->slug))->assertOk()->assertSee('Not enough stock for the minimum order.');
        $this->post(route('cart.items.store'),['product_slug'=>$p->slug,'quantity'=>10])->assertSessionHasErrors('configuration');
        $this->assertSame(0,ShoppingCartItem::count());
    }
}
