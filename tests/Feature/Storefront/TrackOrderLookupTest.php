<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackOrderLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_page_does_not_render_demo_result_before_verification(): void
    {
        $this->get(route('orders.track'))
            ->assertOk()
            ->assertSee('Look Up Your Order')
            ->assertDontSee('Example Tracking Result')
            ->assertDontSee('Tracking Result');
    }

    public function test_order_number_and_checkout_email_show_current_database_tracking_result(): void
    {
        $order = $this->createTrackableOrder('NP-260929-ABC123', 'proof_approval');

        $order->histories()->create([
            'status' => 'proof_approval',
            'title' => 'Proof Approval',
            'description' => 'Proof is ready for approval.',
            'occurred_at' => now(),
        ]);

        $response = $this->post(route('orders.track.lookup'), [
            'order_number' => 'np-260929-abc123',
            'email' => 'buyer@example.com',
        ]);

        $response->assertRedirect(route('orders.track'));

        $this->get(route('orders.track'))
            ->assertOk()
            ->assertSee('Tracking Result')
            ->assertSee('NP-260929-ABC123')
            ->assertSee('Proof Approval')
            ->assertSee('Payment Confirmed')
            ->assertSee('Custom Basketball Jersey')
            ->assertDontSee('Example Tracking Result');

        $order->update(['status' => 'in_production']);

        $this->get(route('orders.track'))
            ->assertOk()
            ->assertSee('Status: In Production');

        $this->get(route('orders.details', ['orderNumber' => $order->order_number]))
            ->assertRedirect(route('orders.track'));
    }

    public function test_full_legacy_order_details_and_invoice_require_the_verified_owner(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->createTrackableOrder('NP-PRIVATE-LEGACY', 'in_production');
        $order->forceFill(['user_id' => $owner->id])->save();
        $detail = route('orders.details', $order->order_number);
        $invoice = route('orders.invoice', $order->order_number);
        $this->post(route('orders.track.lookup'), ['order_number' => $order->order_number, 'email' => $order->customer_email])
            ->assertRedirect(route('orders.track'));
        $this->get(route('orders.track'))->assertOk()->assertSee('Status: In Production')
            ->assertSee('Custom Basketball Jersey')->assertSee('Sign in to view full order details')
            ->assertDontSee('Team Name, Number')->assertDontSee($order->customer_email);
        $this->get($detail)->assertRedirect(route('orders.track'));
        $this->get($invoice)->assertRedirect(route('orders.track'));

        $this->actingAs($other, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $other->auth_session_version,
            'nextplay_checkout' => ['placed_order' => ['id' => $order->id, 'order_number' => $order->order_number]],
        ]);
        $this->get($detail)->assertRedirect(route('orders.track'));
        $this->get($invoice)->assertRedirect(route('orders.track'));
        $this->get(route('payment.success'))->assertOk()->assertSee('Payment verification in progress')->assertDontSee($order->order_number);
        $confirmation = route('order.confirmation', ['order' => $order->order_number]);
        $this->get($confirmation)->assertOk()->assertSee('Payment verification in progress')->assertDontSee($order->order_number);

        $this->actingAs($owner, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $owner->auth_session_version]);
        $this->get($detail)->assertOk()->assertSee($order->order_number)->assertSee('Team Name, Number');
        $this->get($invoice)->assertOk()->assertSee($order->order_number)
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get(route('orders.track'))->assertOk()->assertSee(route('account.orders.show', $order), false);

        $this->get(route('account.orders.show', $order))->assertOk()->assertSee($order->order_number);
        $this->get($confirmation)->assertOk()->assertSee('✓ Paid')->assertSee($order->order_number);
        $order->update(['payment_status' => 'processing']);
        $this->get($confirmation)->assertOk()->assertSee('Payment verification in progress')->assertDontSee('✓ Paid');
        $this->get(route('payment.success'))->assertOk()->assertSee('Payment verification in progress')->assertDontSee('Payment Completed Successfully');

        config(['security.email_verification.enabled' => true]);
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->get($detail)->assertRedirect(route('orders.track'));
        $this->get($invoice)->assertRedirect(route('orders.track'));
    }

    public function test_tracking_page_renders_every_configured_order_status_without_errors(): void
    {
        $client = 1;
        foreach (config('commerce.order_statuses', []) as $status => $label) {
            // Each fixture represents one customer's lookup, not repeated calls from one client.
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$client++]);
            $orderNumber = 'NP-STATUS-'.strtoupper(substr(md5($status), 0, 8));
            $this->createTrackableOrder($orderNumber, (string) $status);

            $this->post(route('orders.track.lookup'), [
                'order_number' => $orderNumber,
                'email' => 'buyer@example.com',
            ])->assertRedirect(route('orders.track'));

            $this->get(route('orders.track'))
                ->assertOk()
                ->assertSee('Tracking Result')
                ->assertSee('Status: '.$label);
        }
    }

    public function test_tracking_page_safely_labels_an_unrecognized_historical_status(): void
    {
        $order = $this->createTrackableOrder('NP-STATUS-LEGACY', 'custom_review_pending');

        $this->post(route('orders.track.lookup'), [
            'order_number' => $order->order_number,
            'email' => 'buyer@example.com',
        ])->assertRedirect(route('orders.track'));

        $this->get(route('orders.track'))
            ->assertOk()
            ->assertSee('Tracking Result')
            ->assertSee('Status: Custom Review Pending');
    }

    public function test_shipment_tracking_number_and_email_can_find_the_order_and_show_tracking_details(): void
    {
        $order = $this->createTrackableOrder('NP-260929-SHIP01', 'shipped');

        $order->shipments()->create([
            'shipment_number' => 'SHP-260929-0001',
            'status' => 'in_transit',
            'carrier' => 'UPS',
            'service' => 'Ground',
            'tracking_number' => '1Z999AA10123456784',
            'tracking_url' => 'https://example.com/track/1Z999AA10123456784',
            'shipped_at' => now(),
        ]);

        $this->post(route('orders.track.lookup'), [
            'order_number' => '1Z999AA10123456784',
            'email' => 'buyer@example.com',
        ])->assertRedirect(route('orders.track'));

        $this->get(route('orders.track'))
            ->assertOk()
            ->assertSee('Tracking number: 1Z999AA10123456784')
            ->assertSee('UPS')
            ->assertSee('Track shipment');
    }

    public function test_wrong_email_does_not_expose_an_order(): void
    {
        $this->createTrackableOrder('NP-260929-PRIVATE', 'in_production');

        $this->from(route('orders.track'))->post(route('orders.track.lookup'), [
            'order_number' => 'NP-260929-PRIVATE',
            'email' => 'someone-else@example.com',
        ])
            ->assertRedirect(route('orders.track'))
            ->assertSessionHasErrors('order_number');

        $this->get(route('orders.track'))
            ->assertOk()
            ->assertDontSee('Order #NP-260929-PRIVATE')->assertDontSee('Tracking Customer')
            ->assertDontSee('Tracking Result');
    }

    private function createTrackableOrder(string $orderNumber, string $status): Order
    {
        $order = Order::query()->create([
            'order_number' => $orderNumber,
            'status' => $status,
            'payment_status' => 'paid',
            'fulfillment_status' => in_array($status, ['shipped', 'delivered', 'completed'], true) ? 'fulfilled' : 'unfulfilled',
            'currency' => 'USD',
            'customer_name' => 'Tracking Customer',
            'customer_email' => 'buyer@example.com',
            'subtotal' => 78,
            'customization_total' => 0,
            'discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'grand_total' => 78,
            'total_quantity' => 2,
            'placed_at' => now()->subDay(),
            'paid_at' => now()->subDay(),
        ]);

        $order->items()->create([
            'product_name' => 'Custom Basketball Jersey',
            'product_slug' => 'custom-basketball-jersey',
            'image_url' => '/images/product-placeholder.svg',
            'quantity' => 2,
            'unit_price' => 39,
            'customization_unit_price' => 0,
            'line_total' => 78,
            'customization' => [
                'size_summary' => 'M x2',
                'design_option' => 'Team Design',
                'notes' => 'Team Name, Number',
            ],
            'is_digital' => false,
        ]);

        return $order;
    }
}
