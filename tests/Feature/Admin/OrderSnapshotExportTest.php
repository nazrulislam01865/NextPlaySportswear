<?php

namespace Tests\Feature\Admin;

use App\Models\DirectInvoice;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class OrderSnapshotExportTest extends TestCase
{
    use RefreshDatabase;

    private function order(bool $direct = true): Order
    {
        Http::preventStrayRequests();
        $order=new Order([
            'order_number'=>'NPS-ORD-EXPORTQA','status'=>'design_review','payment_status'=>'partially_paid','fulfillment_status'=>'unfulfilled',
            'currency'=>'GBP','customer_name'=>'Synthetic Buyer','customer_email'=>'export-buyer@example.test',
            'subtotal'=>100,'customization_total'=>0,'shipping_total'=>$direct?5:7,'rural_surcharge_total'=>2,'tax_total'=>19,
            'grand_total'=>126,'total_quantity'=>2,'placed_at'=>now(),
            'information'=>['source'=>$direct?'direct_invoice':'checkout','invoice_number'=>'NPS-PI-EXPORTQA','external_reference'=>'Synthetic reference'],
            'shipping_address'=>['address'=>['address_line_1'=>'Synthetic shipping address','country'=>'GB']],
            'billing_address'=>['address'=>['address_line_1'=>'Synthetic billing address','country'=>'GB']],
            'customer_note'=>'Agreed manufacturing note',
            'shipping_method'=>['name'=>'Synthetic delivery','totals_separated'=>true],
        ]);
        if ($direct) {
            $invoice=DirectInvoice::query()->create(['number'=>'NPS-PI-EXPORTQA','customer_name'=>'Synthetic Buyer',
                'customer_email'=>'export-buyer@example.test','country'=>'GB','currency'=>'GBP','issue_date'=>now(),'due_date'=>now()->addWeek(),
                'status'=>'partial','subtotal_minor'=>10000,'total_minor'=>12600,'required_minor'=>6300,'issued_at'=>now()]);
            $order->direct_invoice_id=$invoice->id;
        }
        $order->save();
        $order->items()->create([
            'product_name'=>"  =HYPERLINK(123)",'sku'=>'+QA-FORMULA','quantity'=>2,'unit_price'=>50,'line_total'=>100,
            'customization'=>[
                'item_type'=>'regular',
                'specifications'=>[['label'=>'Fabric','value'=>'Breathable mesh'],['label'=>'Colour','value'=>'Royal blue']],
                'size_breakdown'=>[['group_label'=>'Adult','size_label'=>'XL','quantity'=>2]],
                'artwork_files'=>[['path'=>'customer-artwork/direct-invoices/999/PRIVATE-SECRETPATH.png','original_name'=>'front-artwork.png','mime_type'=>'image/png']],
                'configuration'=>['roster'=>[['size_label'=>'XL','values'=>['player'=>'QA player','proof'=>'customer-artwork/private/SECRET-UPLOAD']]]],
                'roster_fields'=>[['key'=>'player','label'=>'Player'],['key'=>'proof','label'=>'Proof','type'=>'file']],
                'personalization_files'=>[['row'=>0,'key'=>'proof','original_name'=>'proof-sample.pdf','path'=>'customer-artwork/private/SECRET-UPLOAD']],
            ],
            'product_snapshot'=>['internal_cost'=>'DO-NOT-EXPORT'],
            'resolved_customization'=>['options'=>[['group_label'=>'Neckline','selected_values'=>[['label'=>'Crew neck']]]]],
        ]);
        $method=PaymentMethod::query()->create(['code'=>'qa-order-export','name'=>'Synthetic Stripe','provider'=>'stripe','is_active'=>true,
            'is_online'=>true,'requires_provider_redirect'=>true,'requires_manual_review'=>false]);
        $order->payments()->create(['payment_method_id'=>$method->id,'gateway'=>'stripe','provider'=>'stripe','idempotency_key'=>'qa-export-receipt',
            'status'=>'paid','amount'=>'63.00','currency'=>'GBP','paid_at'=>now(),'provider_reference'=>'DO-NOT-EXPORT-SECRET']);
        return $order;
    }

    public function test_order_pdf_and_item_csv_export_authorized_real_snapshot_without_mutation(): void
    {
        $order=$this->order();
        $before=$order->fresh()->getRawOriginal();
        $this->actingAs(User::factory()->create(['role'=>'support_agent','is_active'=>true]),'admin');
        $pdf=$this->get(route('admin.orders.export-pdf',$order))
            ->assertOk()->assertHeader('Content-Type','application/pdf')->assertHeader('Content-Disposition','attachment; filename="Order-NPS-ORD-EXPORTQA.pdf"');
        $this->assertStringContainsString('no-store',$pdf->headers->get('Cache-Control'));
        $body=$pdf->getContent();
        $this->assertStringStartsWith('%PDF-1.4',$body);
        foreach (['ORDER DETAILS NPS-ORD-EXPORTQA','Source invoice: NPS-PI-EXPORTQA','Breathable mesh','Royal blue','Crew neck','Adult XL x 2','front-artwork.png','QA player','proof-sample.pdf','GBP 126.00','Recorded receipts: GBP 63.00','Recorded outstanding: GBP 63.00','Synthetic billing address'] as $text) {
            $this->assertStringContainsString($text,$body);
        }
        foreach (['PRIVATE-SECRETPATH','SECRET-UPLOAD','DO-NOT-EXPORT','customer-artwork/'] as $secret) $this->assertStringNotContainsString($secret,$body);

        $csv=$this->get(route('admin.orders.export-items',$order))
            ->assertOk()->assertHeader('Content-Type','text/csv; charset=UTF-8')->assertDownload('Order-NPS-ORD-EXPORTQA-items.csv');
        $this->assertStringContainsString('no-store',$csv->headers->get('Cache-Control'));
        $content=$csv->streamedContent();
        $stream=fopen('php://temp','r+b');
        fwrite($stream,substr($content,3));rewind($stream);
        $header=fgetcsv($stream,0,',','"','');
        $row=array_combine($header,fgetcsv($stream,0,',','"',''));
        fclose($stream);
        $this->assertSame('NPS-ORD-EXPORTQA',$row['Order number']);
        $this->assertSame('GBP',$row['Currency']);
        $this->assertSame("'  =HYPERLINK(123)",$row['Product']);
        $this->assertSame("'+QA-FORMULA",$row['SKU or reference']);
        $this->assertSame('2',$row['Quantity']);
        $this->assertSame('100.00',$row['Line total']);
        $this->assertSame('126.00',$row['Grand total (order, repeated)']);
        $this->assertSame('63.00',$row['Recorded receipts (order, repeated)']);
        $this->assertStringContainsString('Fabric: Breathable mesh',$row['Saved specifications and size breakdown']);
        $this->assertStringContainsString('proof-sample.pdf',$row['Saved specifications and size breakdown']);
        $this->assertSame('front-artwork.png',$row['Artwork filenames']);
        foreach (['PRIVATE-SECRETPATH','SECRET-UPLOAD','DO-NOT-EXPORT','customer-artwork/'] as $secret) $this->assertStringNotContainsString($secret,$content);
        $this->assertSame($before,$order->fresh()->getRawOriginal());
        $this->assertDatabaseCount('order_payments',1);
        $this->assertDatabaseCount('order_items',1);
    }

    public function test_exports_require_order_view_and_work_for_ordinary_orders(): void
    {
        $order=$this->order(false);
        $this->actingAs(User::factory()->create(['role'=>'catalog_manager','is_active'=>true]),'admin');
        $this->get(route('admin.orders.export-pdf',$order))->assertForbidden();
        $this->get(route('admin.orders.export-items',$order))->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $this->get(route('admin.orders.export-pdf',$order))->assertOk()->assertSee('ORDER DETAILS NPS-ORD-EXPORTQA',false)
            ->assertDontSee('Source invoice',false)->assertSee('Shipping charges: GBP 5.00',false)->assertSee('Additional delivery fee: GBP 2.00',false);
        $this->get(route('admin.orders.export-items',$order))->assertOk()->assertDownload('Order-NPS-ORD-EXPORTQA-items.csv');
    }
}
