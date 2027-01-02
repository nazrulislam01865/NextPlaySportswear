<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Jobs\Payments\ProcessPaymentWebhook;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\User;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Gateways\StripeGateway;
use App\Payments\Money;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Services\Payments\PaymentMethodService;
use App\Services\Payments\PaymentOrchestrator;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class CheckoutPaymentAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config([
            'storefront.checkout_enabled' => true,
            'payments.gateways.stripe.driver' => StripeGateway::class,
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.presentment_currencies' => 'GBP,USD',
            'payments.gateways.stripe.secret_key' => 'sk_test_regionalcheckout',
            'payments.gateways.stripe.webhook_secret' => 'whsec_regionalcheckout',
            'payments.gateways.stripe.checkout_host' => 'checkout.stripe.com',
        ]);
        PaymentMethod::query()->where('provider', 'stripe')->update([
            'is_active' => true, 'minimum_total' => null, 'maximum_total' => null,
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_both_currency_reviews_offer_exact_amount_then_block_unconfigured_or_disallowed_stripe(): void
    {
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::never())->method('request');
        ApiRequestor::setHttpClient($http);

        $product = $this->regionalProduct();
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        foreach (['GBP' => '£13.65', 'USD' => '$22.60'] as $currency => $displayAmount) {
            config(['payments.gateways.stripe.enabled' => true, 'payments.gateways.stripe.presentment_currencies' => 'GBP,USD']);
            $this->prepareReview($product, $user, $currency);

            $this->assertReviewButton($currency, $displayAmount, payable: true);

            // The provider is configured, but not authorized to collect this denomination.
            config(['payments.gateways.stripe.presentment_currencies' => $currency === 'GBP' ? 'USD' : 'GBP']);
            $this->assertReviewButton($currency, $displayAmount, payable: false);

            $checkout = app(CheckoutService::class);
            $this->post(route('checkout.place-order.submit'), [
                'market_currency' => $currency,
                'idempotency_key' => $checkout->orderIdempotencyKey(),
                'billing_same_as_shipping' => 1,
                'terms' => 1,
                'confirm_details' => 1,
            ])->assertSessionHasErrors('payment_method');
            $this->assertDatabaseCount('orders', 0);
            $this->assertDatabaseCount('order_payments', 0);

            config(['payments.gateways.stripe.enabled' => false, 'payments.gateways.stripe.presentment_currencies' => 'GBP,USD']);
            $this->assertReviewButton($currency, $displayAmount, payable: false);
        }

        // Existing payment-method bounds are USD-authored; never reinterpret in GBP.
        config(['payments.gateways.stripe.enabled' => true]);
        PaymentMethod::query()->where('provider', 'stripe')->update(['maximum_total' => 100]);
        $methods = app(PaymentMethodService::class);
        $this->assertEmpty(collect($methods->availableMethods(['total' => 13.65, 'currency' => 'GBP']))->where('provider', 'stripe')->all());
        $this->assertCount(1, collect($methods->availableMethods(['total' => 22.60, 'currency' => 'USD']))->where('provider', 'stripe')->all());
    }

    public function test_real_sdk_checkout_for_both_currency_reviews_uses_authored_amounts_and_no_fx(): void
    {
        $requests = [];
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::exactly(2))->method('request')->willReturnCallback(
            function ($method, $url, $headers, $params) use (&$requests) {
                $this->assertSame('post', $method);
                $this->assertSame('/v1/checkout/sessions', parse_url($url, PHP_URL_PATH));
                $line = $params['line_items'][0]['price_data'];
                $requests[] = [$line['currency'], $line['unit_amount']];
                $this->assertContains($params['adaptive_pricing']['enabled'], [false, 'false']);
                $id = strtolower($line['currency']).'regional'.count($requests);
                return [json_encode([
                    'id' => 'cs_test_'.$id, 'object' => 'checkout.session',
                    'livemode' => false, 'mode' => 'payment',
                    'metadata' => $params['metadata'], 'client_reference_id' => $params['client_reference_id'],
                    'amount_total' => $line['unit_amount'], 'currency' => $line['currency'],
                    'url' => 'https://checkout.stripe.com/c/pay/cs_test_'.$id,
                    'payment_intent' => 'pi_'.$id, 'payment_status' => 'unpaid',
                    'status' => 'open', 'expires_at' => now()->addMinutes(30)->timestamp,
                ], JSON_THROW_ON_ERROR), 200, []];
            }
        );
        ApiRequestor::setHttpClient($http);

        $product = $this->regionalProduct();
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        foreach (['GBP' => '13.65', 'USD' => '22.60'] as $currency => $amount) {
            $this->prepareReview($product, $user, $currency);
            $this->assertReviewButton($currency, MarketContext::format((float) $amount, $currency), payable: true);
            $checkout = app(CheckoutService::class);
            $this->post(route('checkout.place-order.submit'), [
                'market_currency' => $currency,
                'idempotency_key' => $checkout->orderIdempotencyKey(),
                'billing_same_as_shipping' => 1,
                'payment_method' => 'stripe',
                'terms' => 1,
                'confirm_details' => 1,
            ])->assertSessionHasNoErrors()->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_'.strtolower($currency).'regional'.count($requests));
            $order = Order::query()->where('currency', $currency)->sole();
            $payment = $order->payments()->sole();
            $this->assertSame($amount, (string) $order->grand_total);
            $this->assertSame($amount, (string) $payment->amount);
            $this->assertSame($currency, $payment->currency);
        }
        $this->assertSame([['gbp', 1365], ['usd', 2260]], $requests);
        $this->assertSame(2, OrderPayment::count());

        // Real Stripe signature verification and webhook intake, followed by
        // the actual queued job (the bus is otherwise faked to avoid side effects).
        // A changed market/presentment setting cannot re-denominate old receipts.
        foreach (OrderPayment::query()->orderBy('id')->get() as $payment) {
            $other = $payment->currency === 'GBP' ? 'USD' : 'GBP';
            config(['payments.gateways.stripe.presentment_currencies' => $other]);
            $this->withSession([MarketContext::SESSION_KEY => $other]);

            $wrong = $this->signedCheckoutEvent($payment, $other, 'mismatch');
            try {
                (new ProcessPaymentWebhook($wrong->id))->handle(app(PaymentOrchestrator::class));
                $this->fail('A correctly signed but wrong-currency event must be rejected.');
            } catch (PaymentGatewayException) {
                $this->assertSame('failed', $wrong->fresh()->status);
                $this->assertNotSame('paid', $payment->fresh()->status);
                $this->assertNotSame('paid', $payment->order->fresh()->payment_status);
            }

            $correct = $this->signedCheckoutEvent($payment, $payment->currency, 'settled');
            $job = new ProcessPaymentWebhook($correct->id);
            $job->handle(app(PaymentOrchestrator::class));
            $this->signedCheckoutEvent($payment, $payment->currency, 'settled');
            $job->handle(app(PaymentOrchestrator::class));
            $this->assertSame('processed', $correct->fresh()->status);
            $this->assertSame('paid', $payment->fresh()->status);
            $this->assertSame('paid', $payment->order->fresh()->payment_status);
            $this->assertSame($payment->currency, $payment->order->fresh()->currency);
            $this->assertSame(1, $payment->order->payments()->count());
        }
        $this->assertSame(4, PaymentWebhookEvent::count());
        $this->assertSame(2, OrderPayment::count());
    }

    private function signedCheckoutEvent(OrderPayment $payment, string $currency, string $tag): PaymentWebhookEvent
    {
        $id = 'evt_regionalcheckout'.$payment->id.$tag;
        $payload = json_encode([
            'id' => $id, 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false,
            'data' => ['object' => [
                'id' => $payment->provider_session_id, 'object' => 'checkout.session', 'mode' => 'payment',
                'payment_status' => 'paid', 'status' => 'complete',
                'amount_total' => Money::toMinor($payment->amount, $payment->currency),
                'currency' => strtolower($currency), 'payment_intent' => $payment->provider_payment_id,
                'client_reference_id' => $payment->order->order_number,
                'metadata' => ['order_id' => (string) $payment->order_id, 'payment_id' => (string) $payment->id],
            ]],
        ], JSON_THROW_ON_ERROR);
        $now = time();
        $signature = hash_hmac('sha256', $now.'.'.$payload, 'whsec_regionalcheckout');
        $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$now.',v1='.$signature,
        ], $payload)->assertOk();
        return PaymentWebhookEvent::query()->where('provider_event_id', $id)->sole();
    }

    private function regionalProduct(): Product
    {
        $product = Product::query()->create([
            'name' => 'Regional checkout item', 'slug' => 'regional-checkout-item', 'sku' => 'QA-REGIONAL-CHECKOUT',
            'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(), 'currency' => 'USD',
            'base_price' => 20, 'minimum_quantity' => 1, 'is_customizable' => false, 'track_inventory' => false,
            'product_profile' => 'bag', 'jersey_roster_enabled' => false, 'shipping_methods_enabled' => true,
            'production_methods_enabled' => false, 'artwork_upload_enabled' => false,
            'price_table_headers' => ['Quantity', 'Product price', 'Normal shipping'],
            'price_table_rows' => [['1+', '20.00', '2.60']], 'price_table_highlight_column' => 1,
        ]);
        $product->shippingMethods()->create([
            'name' => 'Normal shipping', 'code' => 'normal', 'charge_type' => 'price_table', 'price_adjustment' => 0,
            'minimum_days' => 1, 'maximum_days' => 4, 'is_default' => true, 'is_active' => true,
        ]);
        ProductMarketPricing::sync($product, ['USD', 'GBP'], 'USD', ['GBP' => ['general' => [
            'headers' => ['Quantity', 'Product price', 'Normal shipping'],
            'rows' => [['1+', '12.00', '1.65']], 'highlight_column' => 1,
        ]]]);

        return $product;
    }

    private function prepareReview(Product $product, User $user, string $currency): void
    {
        $this->actingAs($user)->withSession([
            MarketContext::SESSION_KEY => $currency,
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version,
        ]);

        // Each regional cart has a separately authored product and shipping amount.
        $this->post(route('cart.items.store'), [
            'product_slug' => $product->slug,
            'market_currency' => $currency,
            'quantity' => 1,
            'configuration_json' => json_encode(['shipping_method' => 'normal'], JSON_THROW_ON_ERROR),
        ])->assertSessionHasNoErrors();

        $checkout = app(CheckoutService::class);
        $info = ['email' => $user->email, 'first_name' => 'Test', 'last_name' => 'Buyer', 'phone' => $currency === 'GBP' ? '+447000000000' : '+12025550123', 'shipment_plan' => 'together'];
        $checkout->storeInformation($info, $user);
        $checkout->storeShippingAddress($info + [
            'address_choice' => 'new', 'address_line_1' => '1 Example Street',
            'city' => $currency === 'GBP' ? 'London' : 'Boston', 'country' => $currency === 'GBP' ? 'United Kingdom' : 'United States', 'postal_code' => $currency === 'GBP' ? 'E1 1AA' : '02108',
        ], $user);
    }

    private function assertReviewButton(string $currency, string $amount, bool $payable): void
    {
        $response = $this->get(route('checkout.review'));
        $this->assertSame(200, $response->getStatusCode(), 'Review redirected to '.$response->headers->get('Location').' / '.session('status'));
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $selector = new \DOMXPath($document);
        $button = $selector->query('//button[@data-checkout-pay-button]')->item(0);
        $this->assertNotNull($button);
        $this->assertStringContainsString($amount, $button->textContent);
        $this->assertSame(! $payable, $button->hasAttribute('disabled'), "$currency checkout payment button availability");
        $this->assertSame($currency, $selector->query('//form[@id="np-checkout-final"]//input[@name="market_currency"]')->item(0)->getAttribute('value'));
        if (! $payable) {
            $response->assertSee("Payment is not currently available in {$currency}.");
        }
    }
}
