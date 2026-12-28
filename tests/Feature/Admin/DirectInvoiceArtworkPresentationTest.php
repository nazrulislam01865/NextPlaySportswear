<?php

namespace Tests\Feature\Admin;

use App\Models\DirectInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DirectInvoiceArtworkPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_artwork_can_be_saved_preserved_removed_and_replaced_and_only_safe_metadata_reaches_editor(): void
    {
        config(['app.key'=>'base64:'.base64_encode(str_repeat('W',32)), 'direct-invoices.enabled'=>true]);
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('local');
        $admin = User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $base = [
            'customer_name'=>'Synthetic Artwork Customer','customer_email'=>'synthetic-artwork@example.test',
            'country'=>'GB','currency'=>'GBP','issue_date'=>now()->toDateString(),'due_date'=>now()->addDays(7)->toDateString(),'deposit_percent'=>100,
            'shipping'=>'0.00','remote_fee'=>'0.00','discount'=>'0.00','tax_rate'=>'0.00',
            'intent'=>'save',
        ];
        $item = ['source_type'=>'custom','item_type'=>'regular','name'=>'Synthetic custom product','quantity'=>1,'unit_price'=>'12.00'];
        $first=UploadedFile::fake()->image('first-synthetic.png',12,12);
        $second=UploadedFile::fake()->image('second-synthetic.jpg',12,12);
        $this->actingAs($admin,'admin')->post(route('admin.direct-invoices.store'),[
            ...$base,'items'=>[[...$item,'artwork'=>$first],[...$item,'artwork'=>$second]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.direct-invoices.index'));
        $invoice=DirectInvoice::query()->sole();
        [$firstItem,$secondItem]=$invoice->items()->orderBy('position')->get();
        $firstPath=$firstItem->attachment['path']; $secondPath=$secondItem->attachment['path'];
        Storage::disk('local')->assertExists([$firstPath,$secondPath]);

        $edit=$this->get(route('admin.direct-invoices.edit',$invoice))->assertOk()
            ->assertSee('Artwork or requirement file')
            ->assertSee('first-synthetic.png')
            ->assertSee('second-synthetic.jpg')
            ->assertSee('artwork_size')
            ->assertDontSee($firstPath,false)->assertDontSee($secondPath,false);
        $revision=$invoice->revision;
        $this->put(route('admin.direct-invoices.update',$invoice),[
            ...$base,'revision'=>$revision,'items'=>[[...$item,'id'=>$firstItem->id,'remove_artwork'=>false],[...$item,'id'=>$secondItem->id,'remove_artwork'=>false]],
        ])->assertSessionHasNoErrors();
        $this->assertSame($firstPath,$firstItem->fresh()->attachment['path']);
        $this->assertSame($secondPath,$secondItem->fresh()->attachment['path']);

        $replacement=UploadedFile::fake()->image('replacement-synthetic.webp',12,12);
        $this->put(route('admin.direct-invoices.update',$invoice),[
            ...$base,'revision'=>$invoice->fresh()->revision,
            'items'=>[[...$item,'id'=>$firstItem->id,'remove_artwork'=>true],[...$item,'id'=>$secondItem->id,'artwork'=>$replacement]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.direct-invoices.index'));
        $this->assertNull($firstItem->fresh()->attachment);
        $new=$secondItem->fresh()->attachment;
        $this->assertSame('replacement-synthetic.webp',$new['original_name']);
        $this->assertNotSame($secondPath,$new['path']);
        Storage::disk('local')->assertExists($new['path']);
        $this->get(route('admin.direct-invoices.attachment',[$invoice,$firstItem]))->assertNotFound();
        $this->get(route('admin.direct-invoices.attachment',[$invoice,$secondItem]))->assertOk();
        $this->assertDatabaseCount('direct_invoice_payments',0);
    }
}
