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

    public function test_order_copy_and_change_form_and_current_revision_are_available_to_owner_only(): void
    {
        $owner = User::factory()->create(['role'=>'customer', 'is_active'=>true]);
        $order = Order::query()->create([
            'user_id'=>$owner->id,'order_number'=>'NP-OWNER-COPY-23','status'=>'design_review',
            'payment_status'=>'paid','fulfillment_status'=>'unfulfilled','currency'=>'USD',
            'customer_name'=>$owner->name,'customer_email'=>$owner->email,
            'subtotal'=>100,'grand_total'=>100,'total_quantity'=>2,'placed_at'=>now(),
        ]);
        $item = $order->items()->create(['product_name'=>'QA jersey','quantity'=>2,'unit_price'=>50,'line_total'=>100]);
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$owner->auth_session_version])->actingAs($owner,'web');
        $url = route('account.orders.show',$order);
        $this->get($url)->assertOk()->assertSee('data-copy-order-number="NP-OWNER-COPY-23"',false)
            ->assertDontSee('>Request Revision</a>',false)->assertSee('class="np-order-number-copy"',false);
        $this->get(route('account.orders.change',$order))->assertOk()
            ->assertSee('id="order-change-category"',false)->assertSee('Affected products')
            ->assertSee('QA jersey')->assertSee('name="item_ids[]"',false);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('artwork-proofs/test/customer.pdf','%PDF-1.4 test');
        $proof = \App\Models\ArtworkProof::create([
            'order_id'=>$order->id,'order_item_id'=>$item->id,'version'=>1,'status'=>'pending_review',
            'design_name'=>'Original drawing','file_path'=>'artwork-proofs/test/customer.pdf',
            'original_name'=>'customer.pdf','mime_type'=>'application/pdf','file_size'=>13,
        ]);
        $revision = route('account.artwork.changes',$proof);
        $this->get($url.'?tab=artwork')->assertOk()->assertSee('Artwork is ready for your review')->assertSee('Review Artwork')->assertSee('Request Revision')->assertSee($revision,false);
        $this->get($revision)->assertOk()->assertSee('Revision Details');
        $this->post(route('account.artwork.changes.store',$proof),[
            'feedback'=>'Please move the logo left.','priority'=>'normal',
        ])->assertRedirect(route('account.artwork.show',$proof));
        $this->assertSame('needs_revision',$proof->fresh()->status);
        $this->get($url.'?tab=artwork')->assertOk()->assertDontSee($revision,false);
        $other = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$other->auth_session_version])->actingAs($other,'web');
        $this->get($url)->assertForbidden();
        $this->get($revision)->assertForbidden();
    }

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
