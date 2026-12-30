<?php

namespace Tests\Feature\Mail;

use App\Jobs\SendTransactionalEmail;
use App\Mail\TransactionalEmail;
use App\Models\Order;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class CustomerOrderConfirmationPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmation_uses_saved_order_data_in_section_order_and_escapes_custom_values(): void
    {
        config([
            'app.url' => 'https://shop.example.test',
            'transactional_email.delivery.mode' => 'queue',
        ]);
        URL::forceRootUrl('https://shop.example.test');
        URL::forceScheme('https');
        Queue::fake([SendTransactionalEmail::class]);

        $order = Order::create([
            'order_number' => 'NP-DEMO-CONFIRMATION',
            'status' => 'pending_payment',
            'payment_status' => 'pending',
            'fulfillment_status' => 'unfulfilled',
            'currency' => 'GBP',
            'customer_name' => 'Avery <script>',
            'customer_email' => 'buyer@example.test',
            'subtotal' => 120,
            'customization_total' => 10,
            'shipping_total' => 4,
            'rural_surcharge_total' => 2,
            'grand_total' => 136,
            'total_quantity' => 4,
            'shipping_address' => ['address' => ['address_line_1' => '77 Example Way', 'city' => 'Bath']],
            'billing_address' => ['same_as_shipping' => true],
            'shipping_method' => [
                'title' => 'Standard shipping',
                'eta' => '5–8 business days',
                'delivery_estimate' => ['start_event' => 'artwork_confirmation'],
                'totals_separated' => true,
            ],
            'payment_method' => ['label' => 'Credit / Debit Card'],
        ]);
        $item = $order->items()->create([
            'product_name' => 'Training top <img>',
            'quantity' => 3,
            'unit_price' => 20,
            'line_total' => 70,
            'image_url' => 'https://shop.example.test/images/training.png',
            'customization' => [
                'size_breakdown' => [['size_label' => 'M', 'quantity' => 3]],
                'artwork_files' => [[
                    'path' => 'customer-artwork/private-fixture/path.webp',
                    'original_name' => 'Design <draft>.webp',
                    'mime_type' => 'image/webp',
                    'size' => 25600,
                ]],
            ],
            'product_snapshot' => [
                'product' => ['storefront' => ['summary' => 'Saved short description']],
                'order_context' => ['line_subtotal' => 60],
            ],
            'resolved_customization' => [
                'options' => [['group_label' => 'Fabric', 'selected_values' => [['label' => 'Stretch knit']]]],
            ],
        ]);
        $order->items()->create([
            'product_name' => 'Track jacket',
            'quantity' => 1,
            'unit_price' => 60,
            'line_total' => 60,
            'image_url' => 'javascript:alert(1)',
        ]);

        app(TransactionalEmailManager::class)->orderPlaced($order);
        $job = Queue::pushed(SendTransactionalEmail::class, fn ($job) => $job->message->key === 'order.customer-placed')->sole();
        $mail = new TransactionalEmail($job->message);
        $this->assertSame('emails.customer.order-received', $mail->content()->view);
        $this->assertSame([], $mail->attachments());

        $html = $mail->render();
        $offset = 0;
        foreach (['Thank you for your order, Avery.', 'Pending payment', 'View order &amp; payment',
            'Your order</h2>', '2 product lines · 4 pieces', 'Training top &lt;img&gt;', 'Saved short description',
            '£60.00', 'Configuration', 'M × 3', 'Stretch knit', 'Track jacket', 'Artwork &amp; attachments',
            'Design &lt;draft&gt;.webp', 'Order summary</h2>', 'Remote area surcharge', '£136.00',
            'Delivery &amp; payment', 'After artwork approval', 'Your addresses', 'Shipping address',
            '77 Example Way', 'Billing address', '77 Example Way', 'What happens next?',
            'If anything is incorrect', 'Need help? Reply to this email'] as $expected) {
            $position = strpos($html, $expected, $offset);
            $this->assertNotFalse($position, $expected);
            $offset = $position + strlen($expected);
        }
        $this->assertStringContainsString(route('account.orders.configuration-file', [$order, $item, 'artwork', 0]), $html);
        $this->assertStringContainsString(route('account.orders.configuration-file.preview', [$order, $item, 0]), $html);
        $this->assertStringContainsString(route('account.orders.show', $order), $html);
        foreach (['<script', 'javascript:', 'private-fixture/path.webp', '/admin/', 'Paid in full', 'Team-logo'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }
    }
}
