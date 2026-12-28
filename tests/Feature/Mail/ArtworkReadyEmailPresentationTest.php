<?php

namespace Tests\Feature\Mail;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Mail\TransactionalEmail;
use App\Models\ArtworkProof;
use App\Models\Order;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ArtworkReadyEmailPresentationTest extends TestCase
{
    public static function sources(): array
    {
        return [
            'online' => ['storefront', null],
            'bulk' => ['guest_bulk_quote', null],
            'invoice' => ['direct_invoice', 72],
        ];
    }

    #[DataProvider('sources')]
    public function test_existing_artwork_notification_uses_actual_item_for_every_order_source(string $source, ?int $invoiceId): void
    {
        Http::preventStrayRequests();
        $order = new Order([
            'order_number'=>'NPS-ORDER-'.$source, 'customer_name'=>'Synthetic Buyer', 'customer_email'=>'buyer@example.test',
            'information'=>['source'=>$source],
        ]);
        $order->forceFill(['id'=>42, 'direct_invoice_id'=>$invoiceId]);
        $item = new \App\Models\OrderItem(['order_id'=>42,'product_name'=>'Custom Sublimation Jersey for test '.$source,'sku'=>'NPS-TEST-'.strtoupper($source)]);
        $item->forceFill(['id'=>43,'order_id'=>42]);
        $proof = new ArtworkProof(['order_id'=>42,'order_item_id'=>43,'version'=>3,'design_name'=>'Artwork test', 'file_path'=>'private/no-public-path.pdf','original_name'=>'proof-v3.pdf','mime_type'=>'application/pdf','file_size'=>8000]);
        $proof->forceFill(['id'=>44]);
        $proof->setRelation('order',$order)->setRelation('orderItem',$item);
        $captured = null;
        $service = Mockery::mock(EmailService::class);
        $service->shouldReceive('safelyQueue')->once()->with(Mockery::on(function (EmailMessage $message) use (&$captured): bool {
            $captured=$message;
            return true;
        }))->andReturn(true);
        (new TransactionalEmailManager($service))->artworkProofPublished($proof);
        $this->assertInstanceOf(EmailMessage::class,$captured);
        $this->assertSame('artwork.customer-proof-ready',$captured->key);
        $this->assertSame('buyer@example.test',$captured->recipients[0]['email']);
        $this->assertSame(route('account.artwork.show',$proof),$captured->actionUrl);
        $this->assertSame(route('account.artwork.file',['proof'=>$proof,'download'=>1]),$captured->attachments[0]['download_url']);
        $this->assertSame(['Order number'=>$order->order_number,'Artwork version'=>'V3','Product'=>$item->product_name,'SKU'=>$item->sku],$captured->details);
        $mail = new TransactionalEmail($captured);
        $this->assertCount(0,$mail->attachments(),'Proof files stay behind the authenticated artwork route.');
        $html=$mail->render();
        foreach (['Artwork approval required','Let’s get your artwork right.','Hi Synthetic,',$order->order_number,'V3',$item->product_name,$item->sku,'Review artwork','Sign in to your NextPlay account','Production starts only after artwork approval.','NextPlay Sportswear Team','NextPlay Sportswear · Artwork notification',route('account.artwork.show',$proof),'proof-v3.pdf'] as $expected) {
            $this->assertStringContainsString($expected,$html,$source);
        }
        $this->assertStringNotContainsString('private/no-public-path.pdf',$html);
        $this->assertStringNotContainsString('notification-artwork.png',$html,'Only the new branded header is used for this artwork-ready email.');
        $this->assertStringContainsString('background-color:#051E44',$html);
        $this->assertStringContainsString('border-bottom:3px solid #CF5D38',$html);
    }
}
