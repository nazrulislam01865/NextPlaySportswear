<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Http\Requests\Storefront\Account\StoreAddressRequest;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CheckoutDeliveryNotesLengthTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Run against isolated in-memory SQLite only.');
        }
    }

    public function test_primary_and_split_notes_survive_review_address_book_and_order_without_truncation(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config(['storefront.checkout_enabled' => true, 'payments.gateways.stripe.driver' => PaymentGateway::class]);
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects($this->once())->method('createCheckout')->willReturn(
            new GatewayRedirect('https://payment.example.test/notes', 'cs_notes', 'cs_notes')
        );
        app()->instance(PaymentGateway::class, $gateway);
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($user)->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version,
        ]);

        foreach (['first','second'] as $name) {
            $product = Product::query()->create([
                'name' => $name, 'slug' => "qa-notes-$name", 'sku' => "qa-notes-$name", 'status' => 'active',
                'is_active' => true, 'published_at' => now()->subDay(), 'base_price' => 20, 'currency' => 'USD',
                'minimum_quantity' => 1, 'is_customizable' => false, 'track_inventory' => false,
                'product_profile' => 'bag', 'jersey_roster_enabled' => false,
                'shipping_methods_enabled' => false, 'production_methods_enabled' => false,
            ]);
            app(CartService::class)->store(['product_slug' => $product->slug, 'quantity' => 1]);
        }
        $service = app(CheckoutService::class);
        $addr = ['first_name' => 'Test', 'last_name' => 'Buyer', 'email' => $user->email, 'phone' => '+12025550123',
            'address_choice' => 'new', 'address_line_1' => '123 Example Street', 'city' => 'Boston',
            'state' => 'MA', 'country' => 'United States', 'postal_code' => '02110'];
        $service->storeInformation($addr + ['shipment_plan' => 'separate'], $user);
        $long = str_repeat('📦', CustomerAddress::MAX_DELIVERY_NOTE_CHARACTERS);
        $secondary = str_repeat('ব', 5_000);
        $payload = $addr + ['save_to_account' => 1, 'delivery_instruction' => $long,
            'shipments' => [$addr + ['delivery_instruction' => $secondary]]];
        $tooLong = str_repeat('x', CustomerAddress::MAX_DELIVERY_NOTE_CHARACTERS + 1);
        $over = $payload;
        $over['delivery_instruction'] = $over['shipments'][0]['delivery_instruction'] = $tooLong;
        $this->post(route('checkout.shipping-address.store'), $over)
            ->assertSessionHasErrors(['delivery_instruction', 'shipments.0.delivery_instruction']);
        $this->assertSame(0, CustomerAddress::count());

        $this->post(route('checkout.shipping-address.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('checkout.review'));
        $state = $service->state()['shipping_address'];
        $this->assertSame($long, $state['address']['delivery_instruction']);
        $this->assertSame($long, $state['shipments'][0]['shipping_notes']);
        $this->assertSame($secondary, $state['shipments'][1]['shipping_notes']);
        $this->assertSame($long, $user->customerAddresses()->sole()->delivery_instruction);
        $this->get(route('checkout.shipping-address'))->assertOk()->assertSee($long)->assertSee($secondary);
        $this->post(route('checkout.place-order.submit'), ['idempotency_key' => $service->orderIdempotencyKey(),
            'billing_same_as_shipping' => 1, 'payment_method' => 'stripe', 'terms' => 1, 'confirm_details' => 1])
            ->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/notes');
        $order = Order::query()->sole();
        $this->assertSame($long, $order->shipping_address['shipments'][0]['shipping_notes']);
        $this->assertSame($secondary, $order->shipping_address['shipments'][1]['shipping_notes']);

        $rules = ['delivery_instruction' => (new StoreAddressRequest())->rules()['delivery_instruction']];
        $this->assertTrue(Validator::make(['delivery_instruction' => $long], $rules)->passes());
        $this->assertFalse(Validator::make(['delivery_instruction' => $tooLong], $rules)->passes());
    }
}
