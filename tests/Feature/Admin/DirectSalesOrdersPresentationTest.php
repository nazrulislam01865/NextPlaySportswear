<?php

namespace Tests\Feature\Admin;

use App\Models\DirectInvoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectSalesOrdersPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $invoice = DirectInvoice::query()->create([
            'number'=>'NPS-PI-ORDERQA','customer_name'=>'QA Mixed Order','customer_email'=>'qa@example.test',
            'country'=>'GB','currency'=>'GBP','issue_date'=>now(),'status'=>'partial',
            'subtotal_minor'=>10000,'shipping_minor'=>500,'tax_minor'=>2100,'tax_basis_points'=>2000,
            'total_minor'=>12600,'required_minor'=>6300,'deposit_percent'=>50,'issued_at'=>now(),
        ]);
        $base = [
            'status'=>'design_review','payment_status'=>'partially_paid','fulfillment_status'=>'unfulfilled',
            'currency'=>'GBP','customer_name'=>'QA Mixed Order','customer_email'=>'qa@example.test',
            'subtotal'=>100,'shipping_total'=>5,'tax_total'=>21,'grand_total'=>126,'total_quantity'=>2,
            'placed_at'=>now(),
        ];
        $order = new Order($base+[
            'order_number'=>'NPS-ORD-DIRECTQA',
            'information'=>['order_type'=>'Mixed order','invoice_number'=>$invoice->number,'required_minor'=>6300],
            'flowtrack_operational_stage'=>'Actual production stage','flowtrack_operational_status'=>'in_progress',
            'flowtrack_operational_progress'=>37,
        ]);
        $order->direct_invoice_id=$invoice->id;
        $order->save();
        $order->items()->create([
            'product_name'=>'QA Team jersey','sku'=>'NPS-QA-001','quantity'=>2,'unit_price'=>50,'line_total'=>100,
            'customization'=>['item_type'=>'regular','specifications'=>[['label'=>'Size','value'=>'XL']]],
        ]);
        $method = \App\Models\PaymentMethod::query()->create([
            'code'=>'qa-direct-order-method','name'=>'QA receipt method','provider'=>'stripe',
            'is_active'=>true,'is_online'=>true,'requires_provider_redirect'=>true,'requires_manual_review'=>false,
        ]);
        $receipt = $order->payments()->create([
            'payment_method_id'=>$method->id,'gateway'=>'stripe','provider'=>'stripe','idempotency_key'=>'qa-order-receipt',
            'status'=>'paid','amount'=>'63.00','currency'=>'GBP','paid_at'=>now(),
        ]);
        $invoice->payments()->create([
            'payment_method_id'=>$method->id,'order_payment_id'=>$receipt->id,'idempotency_key'=>'qa-invoice-receipt',
            'currency'=>'GBP','amount_minor'=>6300,'status'=>'paid','provider_mode'=>'test',
            'expires_at'=>now()->addHour(),'terms_accepted_at'=>now(),'paid_at'=>now(),
        ]);
        $invoice->payments()->create([
            'payment_method_id'=>$method->id,'idempotency_key'=>'qa-pending-receipt',
            'currency'=>'GBP','amount_minor'=>6300,'status'=>'pending','provider_mode'=>'test',
            'expires_at'=>now()->addHour(),'terms_accepted_at'=>now(),
        ]);
        $order->histories()->create(['status'=>'design_review','title'=>'Actual design review milestone','occurred_at'=>now()]);
        $ordinary = Order::query()->create($base+['order_number'=>'NPS-ORD-ORDINARYQA']);
        return [$order, $ordinary, $invoice];
    }

    public function test_direct_order_presentation_filters_and_keeps_ordinary_management(): void
    {
        [$order, $ordinary, $invoice] = $this->fixtures();
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]), 'admin');
        $this->get(route('admin.orders.index',['source'=>'direct_invoice']))
            ->assertOk()->assertViewIs('admin.orders.direct-index')->assertSee($order->order_number)
            ->assertDontSee($ordinary->order_number)->assertSee('Actual production stage')
            ->assertSee('View order')->assertSee($invoice->number);
        $this->get(route('admin.orders.show',['order'=>$order,'view'=>'direct']))
            ->assertOk()->assertViewIs('admin.orders.show')
            ->assertSee('Order items')->assertSee('QA Team jersey')->assertSee('NPS-QA-001')
            ->assertSee('XL')->assertSee('Actual design review milestone')->assertSee('37%')
            ->assertSee('Grand total')->assertSee('126.00')->assertSee('Payment received')->assertSee('Outstanding balance')->assertSee('63.00')
            ->assertSee('Artwork &amp; customer approval', false)->assertDontSee('Sample quality check');
        $this->get(route('admin.orders.index'))->assertOk()->assertViewIs('admin.orders.index')
            ->assertSee($ordinary->order_number);
        $this->get(route('admin.orders.show',$order))->assertOk()->assertViewIs('admin.orders.show');
        $this->get(route('admin.orders.show',$ordinary))->assertOk()->assertViewIs('admin.orders.show');
        $this->get(route('admin.orders.show',['order'=>$ordinary,'view'=>'direct']))->assertNotFound();
        $this->assertSame('partially_paid',$order->fresh()->payment_status);
        $this->assertSame('partial',$invoice->fresh()->status);
        $this->assertSame(6300,$invoice->fresh()->paidMinor());
        $order->forceFill(['status'=>'on_hold'])->save();
        $this->get(route('admin.orders.index',['source'=>'direct_invoice']))->assertOk()->assertSee('On Hold')->assertDontSee('Actual production stage');
    }

    public function test_studio_renders_populated_edit_drawers_using_existing_order_routes(): void
    {
        [$order,,$invoice] = $this->fixtures();
        $customer=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $order->forceFill(['user_id'=>$customer->id])->save();
        $item=$order->items()->firstOrFail();
        $shipment=$order->shipments()->create(['shipment_number'=>'NPS-SH-QA','status'=>'preparing','carrier'=>'Synthetic Carrier','service'=>'Standard','tracking_number'=>'QA-TRACK-123']);
        $shipment->items()->create(['order_item_id'=>$item->id,'quantity'=>1]);
        $change=$order->changeRequests()->create(['user_id'=>$customer->id,'request_number'=>'NPS-CR-QA','type'=>'change','scope'=>'entire_order','status'=>'pending','reason_code'=>'artwork','reason'=>'Synthetic change request message']);
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $this->get(route('admin.orders.show',$order))->assertOk()
            ->assertSee('Synthetic Carrier')->assertSee('QA-TRACK-123')
            ->assertSee('data-studio-open="edit-shipment-'.$shipment->id.'"',false)
            ->assertSee('form="edit-shipment-form-'.$shipment->id.'"',false)
            ->assertSee(route('admin.orders.shipments.update',[$order,$shipment]),false)
            ->assertSee('Synthetic change request message')
            ->assertSee('data-studio-open="review-request-'.$change->id.'"',false)
            ->assertSee('form="review-request-form-'.$change->id.'"',false)
            ->assertSee(route('admin.orders.requests.update',[$order,$change]),false)
            ->assertSee('data-studio-open="internal-note"',false)
            ->assertSee(route('admin.orders.note.update',$order),false)
            ->assertDontSee('Simulate incoming request');
    }

    public function test_direct_order_view_reuses_orders_and_invoice_permissions(): void
    {
        [$order, , $invoice] = $this->fixtures();
        $this->actingAs(User::factory()->create(['role'=>'catalog_manager','is_active'=>true]),'admin');
        $this->get(route('admin.orders.index',['source'=>'direct_invoice']))->assertForbidden();
        $this->get(route('admin.orders.show',['order'=>$order,'view'=>'direct']))->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'support_agent','is_active'=>true]),'admin');
        $url = route('admin.direct-invoices.show',$invoice);
        $this->get(route('admin.orders.index',['source'=>'direct_invoice']))
            ->assertOk()->assertDontSee($url);
        $this->get(route('admin.orders.show',['order'=>$order,'view'=>'direct']))
            ->assertOk()->assertSee('Grand total')->assertDontSee($url);
    }
}
