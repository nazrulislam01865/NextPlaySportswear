<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AccountPrototypeOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_sections_show_the_saved_order_values_and_keep_documents_owner_only(): void
    {
        $owner = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $order = Order::query()->create([
            'user_id'=>$owner->id,'order_number'=>'NP-TEST-ACCOUNT-23','status'=>'in_production',
            'payment_status'=>'paid','fulfillment_status'=>'unfulfilled','currency'=>'GBP',
            'customer_name'=>$owner->name,'customer_email'=>$owner->email,'subtotal'=>100,
            'customization_total'=>0,'discount_total'=>5,'shipping_total'=>10,'tax_total'=>0,'grand_total'=>105,
            'total_quantity'=>2,'placed_at'=>now(),
        ]);
        $order->items()->create(['product_name'=>'Fixture jersey','product_slug'=>'fixture-jersey','sku'=>'TEST-A','quantity'=>2,'unit_price'=>50,'customization_unit_price'=>0,'line_total'=>100,'customization'=>[], 'is_digital'=>false]);
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$owner->auth_session_version])->actingAs($owner,'web');
        $url = route('account.orders.show',$order);
        $this->get($url)->assertOk()->assertSee('Order Progress')->assertSee('aria-current="step"',false)
            ->assertSee('Fixture jersey')->assertSee('2 pieces')->assertSee('£105.00')
            ->assertSee('Artwork (0)')->assertDontSee('Review Artwork</a>',false);
        $this->get($url.'?tab=artwork')->assertOk()->assertSee('Artwork Status')->assertSee('No artwork proof has been sent')->assertDontSee('Fixture jersey');
        $this->get($url.'?tab=documents')->assertOk()->assertSee('Secure Invoice')->assertSee(route('account.orders.invoice',$order),false);
        $this->get($url.'?tab=unrecognized')->assertOk()->assertSee('Fixture jersey');
        $other = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$other->auth_session_version])->actingAs($other,'web');
        $this->get($url.'?tab=documents')->assertForbidden();
    }
}
