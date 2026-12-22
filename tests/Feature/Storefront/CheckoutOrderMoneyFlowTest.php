<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Payments\Money;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutOrderMoneyFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Only run this test against isolated in-memory SQLite.');
        }
    }

    public function test_coupon_must_still_match_the_reviewed_amount_and_have_capacity_at_commit(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $coupon = Coupon::query()->create([
            'name' => 'Limited offer', 'code' => 'LIMITED', 'discount_type' => 'percentage',
            'discount_value' => 10, 'usage_limit' => 1, 'is_active' => true,
        ]);
        $cart = app(CartService::class);
        $review = ['code' => $coupon->code, 'coupon_id' => $coupon->id];
        $items = ['merchandise_total' => 60, 'quantity' => 5, 'coupon_discount' => 6];
        $validate = fn () => \Illuminate\Support\Facades\DB::transaction(
            fn () => $cart->validateCouponForOrder($review, $items, $customer, $customer->email)
        );

        $this->assertSame(6.0, $validate()['discount']);
        foreach ([['discount_value' => 15], ['discount_value' => 10, 'used_count' => 1]] as $change) {
            $coupon->forceFill($change)->save();
            try {
                $validate();
                $this->fail('A changed or consumed offer must return the customer to review.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('coupon_code', $exception->errors());
            }
        }
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_catalogue_tier_coupon_shipping_and_charge_match_the_persisted_order(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config(['storefront.checkout_enabled' => true, 'payments.gateways.stripe.driver' => PaymentGateway::class]);
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects($this->once())->method('createCheckout')->willReturnCallback(
            function (Order $order, OrderPayment $payment): GatewayRedirect {
                $this->assertSame('USD', $payment->currency);
                $this->assertSame(7500, Money::toMinor($payment->amount, $payment->currency));
                $this->assertSame((int) $order->id, (int) $payment->order_id);

                return new GatewayRedirect('https://payment.example.test/session/demo', 'cs_test_demo', 'cs_test_demo');
            }
        );
        app()->instance(PaymentGateway::class, $gateway);

        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);
        $product = Product::query()->create([
            'name' => 'QA Training Bag', 'slug' => 'qa-training-bag', 'sku' => 'QA-BAG', 'status' => 'active',
            'is_active' => true, 'published_at' => now()->subDay(), 'base_price' => 20,
            'currency' => 'USD', 'minimum_quantity' => 1, 'is_customizable' => false,
            'track_inventory' => false, 'product_profile' => 'bag', 'jersey_roster_enabled' => false,
            'shipping_methods_enabled' => false, 'production_methods_enabled' => false,
            'price_table_headers' => ['Quantity', 'Product Price'],
            'price_table_rows' => [['1-4', '$20.00'], ['5+', '$12.00']],
        ]);
        $product->priceTiers()->createMany([
            ['label' => '1-4', 'minimum_quantity' => 1, 'maximum_quantity' => 4, 'unit_price' => 20, 'sort_order' => 1],
            ['label' => '5+', 'minimum_quantity' => 5, 'maximum_quantity' => null, 'unit_price' => 12, 'sort_order' => 2],
        ]);
        Coupon::query()->create(['name' => 'QA ten percent', 'code' => 'QA10', 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true]);
        $cart = app(CartService::class);
        $cart->store(['product_slug' => $product->slug, 'quantity' => 5, 'unit_price' => 0.01, 'total' => 0.05]);
        $totals = $cart->applyCoupon('QA10');
        $this->assertSame(12.0, (float) $totals['items'][0]['unit_price']);
        $this->assertSame(60.0, (float) $totals['subtotal']);
        $this->assertSame(6.0, (float) $totals['discount']);
        $this->assertSame(21.0, (float) $totals['shipping']);
        $this->assertSame(75.0, (float) $totals['total']);

        $checkout = app(CheckoutService::class);
        $info = ['email' => $customer->email, 'first_name' => 'Test', 'last_name' => 'Buyer', 'phone' => '+12025550123', 'shipment_plan' => 'together'];
        $checkout->storeInformation($info, $customer);
        $checkout->storeShippingAddress($info + ['address_choice' => 'new', 'address_line_1' => '123 Example Street', 'city' => 'Boston', 'state' => 'MA', 'country' => 'United States', 'postal_code' => '02110'], $customer);
        $key = $checkout->orderIdempotencyKey();
        $payload = ['idempotency_key' => $key, 'billing_same_as_shipping' => 1, 'payment_method' => 'stripe', 'terms' => 1, 'confirm_details' => 1, 'grand_total' => '0.01', 'discount_total' => '59.99'];
        // A prior review tab cannot initiate a new order with its retired checkout key.
        $this->post(route('checkout.place-order.submit'), ['idempotency_key' => str_repeat('t', 40)] + $payload)
            ->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);
        $this->post(route('checkout.place-order.submit'), $payload)->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/session/demo');
        $order = Order::query()->sole();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertSame('QA10', $order->coupon_code);
        $this->assertSame('60.00', (string) $order->subtotal);
        $this->assertSame('6.00', (string) $order->discount_total);
        $this->assertSame('21.00', (string) $order->shipping_total);
        $this->assertSame('0.00', (string) $order->tax_total);
        $this->assertSame('75.00', (string) $order->grand_total);
        $this->assertSame('12.00', (string) $order->items()->sole()->unit_price);
        $this->assertSame('60.00', (string) $order->items()->sole()->line_total);
        $this->post(route('checkout.place-order.submit'), $payload)->assertRedirect(route('cart.index'));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderPayment::count());
        $this->assertDatabaseCount('coupon_redemptions', 1);
    }
}
