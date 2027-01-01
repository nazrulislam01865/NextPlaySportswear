<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\ShoppingCartItem;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Payments\Money;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Payments\PaymentOrchestrator;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CheckoutInventoryAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config(['storefront.checkout_enabled' => true, 'payments.gateways.stripe.driver' => PaymentGateway::class]);

        $this->customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($this->customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $this->customer->auth_session_version,
        ]);
    }

    private function gateway(int $expectedCalls): void
    {
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects($this->exactly($expectedCalls))->method('createCheckout')->willReturn(
            new GatewayRedirect('https://payment.example.test/session/stock', 'cs_test_stock', 'cs_test_stock')
        );
        app()->instance(PaymentGateway::class, $gateway);
    }

    private function product(string $slug, array $overrides = []): Product
    {
        return Product::query()->create($overrides + [
            'name' => $slug, 'slug' => $slug, 'sku' => strtoupper($slug), 'status' => 'active',
            'is_active' => true, 'published_at' => now()->subDay(), 'base_price' => 20,
            'currency' => 'USD', 'minimum_quantity' => 1, 'maximum_quantity' => 100,
            'track_inventory' => true, 'stock_quantity' => 10, 'allow_backorder' => false,
            'is_customizable' => false, 'product_profile' => 'bag', 'jersey_roster_enabled' => false,
            'shipping_methods_enabled' => false, 'production_methods_enabled' => false,
            'artwork_upload_enabled' => false, 'existing_design_enabled' => false,
        ]);
    }

    private function addLine(Product $product, int $quantity, string $notes): void
    {
        app(CartService::class)->store([
            'product_slug' => $product->slug, 'quantity' => $quantity, 'notes' => $notes,
        ]);
    }

    private function review(): array
    {
        $checkout = app(CheckoutService::class);
        $info = [
            'email' => $this->customer->email, 'first_name' => 'Test', 'last_name' => 'Buyer',
            'phone' => '+12025550123', 'shipment_plan' => 'together',
        ];
        $checkout->storeInformation($info, $this->customer);
        $checkout->storeShippingAddress($info + [
            'address_choice' => 'new', 'address_line_1' => '123 Example Street',
            'city' => 'Boston', 'state' => 'MA', 'country' => 'United States', 'postal_code' => '02110',
        ], $this->customer);
        $data = $checkout->pageData($this->customer, reviewing: true);

        return [
            'idempotency_key' => $data['orderIdempotencyKey'], 'billing_same_as_shipping' => 1,
            'payment_method' => 'stripe', 'terms' => 1, 'confirm_details' => 1,
        ];
    }

    public function test_separate_customizations_share_current_stock_even_after_a_stale_catalogue_read(): void
    {
        $this->gateway(1);
        $product = $this->product('tracked-product');
        $this->addLine($product, 4, 'First team');
        $this->addLine($product, 4, 'Second team');
        $summary = app(CartService::class)->summary();
        $this->assertCount(2, $summary['items']);
        $this->assertSame(8, $summary['quantity']);
        $catalogue = app(ProductCatalogService::class);
        $this->assertEquals(10, collect($catalogue->all())->firstWhere('id', $product->id)['stock_quantity']);
        $payload = $this->review();

        // Keep the old catalogue projection warm to exercise authoritative
        // checkout rather than relying on a cache invalidation in this test.
        DB::table('products')->where('id', $product->id)->update(['stock_quantity' => 6]);
        $this->assertEquals(10, collect($catalogue->all())->firstWhere('id', $product->id)['stock_quantity']);
        $this->assertTrue(app(CartService::class)->summary()['checkout_ready'], 'Each line fits; their sum does not.');
        $this->from(route('checkout.review'))->post(route('checkout.place-order.submit'), $payload)
            ->assertRedirect(route('checkout.review'))
            ->assertSessionHasErrors(['checkout' => 'Not enough stock for tracked-product across all cart items. Reduce the quantity in your cart before placing the order.']);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_payments', 0);
        $this->assertSame(8, (int) ShoppingCartItem::query()->sum('quantity'));

        // Exact stock is still accepted and the original quantities survive.
        DB::table('products')->where('id', $product->id)->update(['stock_quantity' => 8]);
        $this->post(route('checkout.place-order.submit'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect('https://payment.example.test/session/stock');
        $order = Order::query()->sole();
        $this->assertSame(8, (int) $order->items()->sum('quantity'));
        $this->assertCount(2, $order->items);
        $this->assertEquals(8, $product->fresh()->stock_quantity);
        $this->post(route('checkout.place-order.submit'), $payload)->assertRedirect(route('cart.index'));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderPayment::count());
        $this->assertEquals(8, $product->fresh()->stock_quantity, 'Checkout must not invent automatic stock deductions.');

        // Capture processing receives the same already-verified, persisted
        // provider event twice. Inventory must retain its pre-existing
        // validation-only semantics through confirmation and replay.
        $payment = OrderPayment::query()->sole();
        $eventPayload = ['livemode' => false, 'data' => ['object' => [
            'id' => $payment->provider_session_id,
            'payment_status' => 'paid',
            'amount_total' => Money::toMinor((string) $payment->amount, $payment->currency),
            'currency' => strtolower($payment->currency),
            'payment_intent' => 'pi_test_stock',
            'client_reference_id' => $order->order_number,
            'metadata' => ['payment_id' => (string) $payment->id, 'order_id' => (string) $order->id],
        ]]];
        $event = PaymentWebhookEvent::query()->create([
            'provider' => 'stripe', 'provider_event_id' => 'evt_stock_confirmation',
            'event_type' => 'checkout.session.completed', 'payload' => $eventPayload,
            'payload_hash' => hash('sha256', json_encode($eventPayload, JSON_THROW_ON_ERROR)),
            'status' => 'received', 'received_at' => now(),
        ]);
        app(PaymentOrchestrator::class)->processWebhook($event);
        app(PaymentOrchestrator::class)->processWebhook($event->refresh());
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, OrderPayment::count());
        $this->assertEquals(8, $product->fresh()->stock_quantity);
    }

    public function test_checkout_reads_current_stock_again_inside_order_transaction(): void
    {
        $this->gateway(0);
        $product = $this->product('transaction-stock');
        $this->addLine($product, 8, 'Team');
        $payload = $this->review();
        $outerLevel = DB::transactionLevel();
        $changed = false;

        // Simulate a stock change after all preflight cart reads. SQLite runs
        // the simulated update in the test's order savepoint; a failed order
        // rolls it back. This exercises timing, not cross-connection DB locks.
        DB::listen(static function (QueryExecuted $query) use ($product, $outerLevel, &$changed): void {
            if (! $changed && $query->connection->transactionLevel() > $outerLevel
                && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, '"users"')) {
                $changed = true;
                $query->connection->table('products')->where('id', $product->id)->update(['stock_quantity' => 7]);
            }
        });

        $this->from(route('checkout.review'))->post(route('checkout.place-order.submit'), $payload)
            ->assertSessionHasErrors('checkout');
        $this->assertTrue($changed, 'The test must have applied the intervening stock change.');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_payments', 0);
        $this->assertEquals(10, $product->fresh()->stock_quantity);
    }

    public function test_legacy_fallback_product_without_a_database_id_keeps_existing_snapshot_behavior(): void
    {
        $this->gateway(1);
        $this->assertSame(0, Product::count());
        $slug = 'personalized-sports-duffel-bag';
        app(CartService::class)->store(['product_slug' => $slug, 'quantity' => 2]);

        $this->post(route('checkout.place-order.submit'), $this->review())
            ->assertSessionHasNoErrors()
            ->assertRedirect('https://payment.example.test/session/stock');
        $item = Order::query()->sole()->items()->sole();
        $this->assertNull($item->product_id);
        $this->assertSame($slug, $item->product_slug);
        $this->assertSame('checkout_product_row_unavailable', $item->product_snapshot['capture_reason']);
    }

    #[DataProvider('nonRestrictedProducts')]
    public function test_untracked_products_and_allowed_backorders_keep_the_existing_quantity_rules(array $overrides): void
    {
        $this->gateway(1);
        $product = $this->product('unrestricted-product', $overrides);
        $this->addLine($product, 4, 'A');
        $this->addLine($product, 4, 'B');
        $other = $this->product('different-product', ['stock_quantity' => 4]);
        $this->addLine($other, 4, 'C');

        $this->post(route('checkout.place-order.submit'), $this->review())
            ->assertSessionHasNoErrors()
            ->assertRedirect('https://payment.example.test/session/stock');
        $order = Order::query()->sole();
        $this->assertSame(12, (int) $order->items()->sum('quantity'));
        $this->assertEquals(8, $order->items()->where('product_id', $product->id)->sum('quantity'));
        $this->assertEquals(4, $order->items()->where('product_id', $other->id)->sum('quantity'));
        $this->assertEquals(0, $product->fresh()->stock_quantity);
        $this->assertEquals(4, $other->fresh()->stock_quantity);
    }

    public static function nonRestrictedProducts(): array
    {
        return [
            'untracked' => [['track_inventory' => false, 'stock_quantity' => 0]],
            'backorder' => [['allow_backorder' => true, 'stock_quantity' => 0]],
        ];
    }
}
