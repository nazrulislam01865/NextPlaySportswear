<?php

namespace Tests\Feature\Admin;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OrderInternalNoteTest extends TestCase
{
    use RefreshDatabase;

    private function order(): Order
    {
        return Order::query()->create([
            'order_number'=>'NPS-ORD-NOTEQA','status'=>'in_production','payment_status'=>'paid','fulfillment_status'=>'partially_fulfilled',
            'currency'=>'GBP','customer_name'=>'Synthetic buyer','customer_email'=>'buyer@example.test',
            'subtotal'=>75,'shipping_total'=>5,'tax_total'=>10,'grand_total'=>90,'total_quantity'=>3,'placed_at'=>now(),
            'admin_note'=>'Private old note', 'flowtrack_sync_status'=>'synced','flowtrack_operational_stage'=>'Actual stage',
        ]);
    }

    public function test_note_only_save_preserves_all_order_state_and_private_activity(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        config(['services.pusher.key'=>null]);
        $order=$this->order();
        $item=$order->items()->create(['product_name'=>'Fixture item','quantity'=>3,'fulfilled_quantity'=>1,'unit_price'=>25,'line_total'=>75]);
        $before=$order->fresh()->getRawOriginal();
        $itemBefore=$item->fresh()->getRawOriginal();
        $actor=User::factory()->create(['role'=>'order_manager','is_active'=>true]);
        User::factory()->create(['role'=>'catalog_manager','is_active'=>true]);
        $this->actingAs($actor,'admin')->patch(route('admin.orders.note.update',$order),[
            'admin_note'=>'Private new note',
            // Old browser state must never overwrite a fresh production state.
            'status'=>'pending_payment','fulfillment_status'=>'unfulfilled',
        ])->assertRedirect(route('admin.orders.show',$order))->assertSessionHas('status','Internal note updated.');
        $after=$order->fresh();
        $this->assertSame('Private new note',$after->admin_note);
        $this->assertSame(Arr::except($before,['admin_note','updated_at']),Arr::except($after->getRawOriginal(),['admin_note','updated_at']));
        $this->assertSame($itemBefore,$item->fresh()->getRawOriginal());
        $this->assertDatabaseCount('order_status_histories',0);
        $this->assertDatabaseCount('order_payments',0);
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
        Http::assertNothingSent();
        $activity=DB::table('notifications')->pluck('data')->implode(' ');
        $this->assertStringContainsString('Updated internal note',$activity);
        $this->assertStringNotContainsString('Private old note',$activity);
        $this->assertStringNotContainsString('Private new note',$activity);
        $this->patch(route('admin.orders.note.update',$order),['admin_note'=>''])
            ->assertRedirect(route('admin.orders.show',$order))->assertSessionHasNoErrors();
        $this->assertNull($order->fresh()->admin_note);
    }

    public function test_note_validation_uses_canonical_order_and_cannot_modify_financial_fields(): void
    {
        Http::preventStrayRequests();
        $order=$this->order();
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $note=str_repeat('a',3001);
        $this->getJson(route('admin.notifications.feed'))->assertOk();
        $this->withSession(['_previous'=>['url'=>route('admin.notifications.feed')]])
            ->patch(route('admin.orders.note.update',$order),['admin_note'=>$note,'status'=>'cancelled'])
            ->assertRedirect(route('admin.orders.show',$order))->assertSessionHasErrors('admin_note')
            ->assertSessionHasInput('admin_note',$note);
        $this->patch(route('admin.orders.note.update',$order),[])->assertRedirect(route('admin.orders.show',$order))->assertSessionHasErrors('admin_note');
        $this->patch(route('admin.orders.note.update',$order),['admin_note'=>['bad']])->assertRedirect(route('admin.orders.show',$order))->assertSessionHasErrors('admin_note')->assertSessionMissing('_old_input.admin_note');
        $this->patch(route('admin.orders.note.update',$order),['admin_note'=>'Try forged payment','payment_status'=>'pending'])
            ->assertRedirect(route('admin.orders.show',$order))->assertSessionHasErrors('payment_status');
        $this->assertSame('Private old note',$order->fresh()->admin_note);
        $this->assertSame('paid',$order->fresh()->payment_status);
    }

    public function test_note_requires_view_and_manage_permissions(): void
    {
        $order=$this->order();
        $support=User::factory()->create(['role'=>'support_agent','is_active'=>true]);
        $this->actingAs($support,'admin')->patch(route('admin.orders.note.update',$order),['admin_note'=>'Unauthorized'])->assertForbidden();
        $manager=User::factory()->create(['role'=>'order_manager','is_active'=>true]);
        $role=AdminRole::query()->where('slug','order_manager')->firstOrFail();
        $view=AdminPermission::query()->where('key','orders.view')->firstOrFail();
        DB::table('admin_role_permissions')->where('role_id',$role->id)->where('permission_id',$view->id)->update(['allowed'=>false]);
        $this->actingAs($manager,'admin')->patch(route('admin.orders.note.update',$order),['admin_note'=>'Still unauthorized'])->assertForbidden();
        $this->assertSame('Private old note',$order->fresh()->admin_note);
    }
}
