<?php

namespace Tests\Feature\Mail;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Mail\TransactionalEmail;
use App\Models\ArtworkProof;
use App\Models\Order;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ArtworkReadyEmailPresentationTest extends TestCase
{
    use RefreshDatabase;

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
        $order = Order::create([
            'order_number' => 'NPS-ORDER-'.$source,
            'customer_name' => 'Synthetic Buyer',
            'customer_email' => 'buyer@example.test',
            'information' => ['source' => $source],
            'status' => 'design_review',
            'payment_status' => 'partially_paid',
            'fulfillment_status' => 'unfulfilled',
            'currency' => 'GBP',
            'grand_total' => 42,
            'total_quantity' => 3,
        ]);
        // An invoice order uses the same proof view, including when a balance remains.
        $order->setAttribute('direct_invoice_id', $invoiceId);
        $order->items()->create(['product_name' => 'Unrelated products', 'quantity' => 1, 'unit_price' => 5, 'line_total' => 5]);
        $item = $order->items()->create([
            'product_name' => 'Custom Sublimation Jersey for test '.$source,
            'sku' => 'NPS-TEST-'.strtoupper($source),
            'quantity' => 2,
            'unit_price' => 18.50,
            'line_total' => 37,
        ]);
        $proof = ArtworkProof::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'status' => ArtworkProof::PENDING,
            'version' => 3,
            'design_name' => 'Artwork test',
            'file_path' => 'artwork-proofs/no-public-path.pdf',
            'original_name' => 'proof-v3.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 8000,
        ]);
        $proof->setRelation('order', $order)->setRelation('orderItem', $item);
        $captured = null;
        $service = Mockery::mock(EmailService::class);
        $service->shouldReceive('safelyQueue')->once()->with(Mockery::on(function (EmailMessage $message) use (&$captured): bool {
            $captured = $message;

            return true;
        }))->andReturn(true);
        (new TransactionalEmailManager($service))->artworkProofPublished($proof);
        $this->assertInstanceOf(EmailMessage::class, $captured);
        $this->assertSame('artwork.customer-proof-ready', $captured->key);
        $this->assertSame('buyer@example.test', $captured->recipients[0]['email']);
        $this->assertSame(route('account.artwork.show', $proof), $captured->actionUrl);
        $this->assertSame(route('account.artwork.file', ['proof' => $proof, 'download' => 1]), $captured->attachments[0]['download_url']);
        $this->assertSame(['Order number' => $order->order_number, 'Artwork version' => 'V3', 'Product' => $item->product_name, 'SKU' => $item->sku], $captured->details);
        $mail = new TransactionalEmail($captured);
        $this->assertCount(0, $mail->attachments(), 'Proof files stay behind the authenticated artwork route.');
        $html = $mail->render();
        foreach (['Your artwork is ready for approval, Synthetic.', $order->order_number,
            'Partially Paid', 'Awaiting artwork approval', 'Review artwork in your account',
            'Sign in to your NextPlay account', 'Artwork for your review', 'proof-v3.pdf',
            'Artwork proof · Version 3', 'Awaiting your approval', 'Product details',
            $item->product_name, $item->sku, 'Before you approve', 'What happens next?',
            'Please do not approve until you are satisfied', 'Need help? Reply to this email',
            route('account.artwork.show', $proof)] as $expected) {
            $this->assertStringContainsString($expected, $html, $source);
        }
        foreach (['artwork-proofs/no-public-path.pdf', 'notification-artwork.png', 'Unrelated products', 'Paid in full'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }

        $proof->replicate()->fill(['version' => 4])->save();
        (new TransactionalEmailManager($service))->artworkProofPublished($proof);
    }
}
