<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\SaleCampaign;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Gateways\StripeGateway;
use App\Payments\Money;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Services\Order\OrderPdfService;
use App\Services\Payments\PaymentOrchestrator;
use App\Services\Storefront\CustomerAccountService;
use App\Support\AdminRbac;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Fakes\FakeStripeGateway;
use Tests\TestCase;

/**
 * Regression tests for issue #4: the selected shopping region (UK = GBP,
 * US = USD) must drive every displayed amount and the Stripe charge currency.
 * Isolated in-memory SQLite only; Stripe is faked at the HTTP-client boundary.
 */
class RegionCurrencyConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool
    {
        return false; // production default: GBP is the default region
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Only run this test against isolated in-memory SQLite.');
        }
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function book(string $price, ?string $shipping = null): array
    {
        $headers = $shipping === null ? ['Quantity', 'Product price'] : ['Quantity', 'Product price', 'Shipping'];
        $row = $shipping === null ? ['1+', $price] : ['1+', $price, $shipping];

        return ['general' => ['headers' => $headers, 'highlight_column' => 1, 'rows' => [$row]]];
    }

    /** GBP native 20.00, USD regional table 30.00 (distinct amounts; no conversion relation). */
    private function regionalProduct(string $slug = 'region-bag', float $gbp = 20.0, string $usd = '30.00'): Product
    {
        $product = Product::query()->create([
            'name' => 'Region item '.$slug, 'slug' => $slug, 'sku' => strtoupper($slug), 'status' => 'active',
            'is_active' => true, 'published_at' => now()->subDay(), 'base_price' => $gbp, 'currency' => 'GBP',
            'minimum_quantity' => 1, 'is_featured' => true, 'is_customizable' => false, 'track_inventory' => false,
            'product_profile' => 'bag', 'jersey_roster_enabled' => false, 'shipping_methods_enabled' => false,
            'production_methods_enabled' => false,
        ]);
        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book($usd)]);

        return $product;
    }

    private function asRegion(string $currency): static
    {
        return $this->withSession([MarketContext::SESSION_KEY => $currency]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function signIn(User $customer, string $region): static
    {
        return $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
            MarketContext::SESSION_KEY => $region,
        ]);
    }

    private function orderFixture(string $currency, float $grand, string $paymentStatus = 'processing'): Order
    {
        return Order::query()->create([
            'user_id' => $this->customer()->id, 'order_number' => 'NP-'.Str::upper(Str::random(10)),
            'status' => 'pending_payment', 'payment_status' => $paymentStatus, 'fulfillment_status' => 'unfulfilled',
            'currency' => $currency, 'customer_name' => 'Test Buyer', 'customer_email' => 'buyer@example.test',
            'subtotal' => $grand, 'customization_total' => 0, 'discount_total' => 0, 'shipping_total' => 0,
            'tax_total' => 0, 'grand_total' => $grand, 'total_quantity' => 1, 'placed_at' => now(),
        ]);
    }

    private function paymentFixture(Order $order, string $currency, float $amount): OrderPayment
    {
        return OrderPayment::query()->create([
            'order_id' => $order->id, 'payment_method_id' => PaymentMethod::query()->where('provider', 'stripe')->value('id'),
            'gateway' => 'stripe', 'provider' => 'stripe',
            'provider_reference' => 'cs_test_region'.$order->id, 'provider_session_id' => 'cs_test_region'.$order->id,
            'provider_payment_id' => 'pi_test_region'.$order->id, 'idempotency_key' => hash('sha256', 'r'.$order->id),
            'status' => 'processing', 'amount' => $amount, 'currency' => $currency, 'attempted_at' => now(), 'refunded_amount' => 0,
        ]);
    }

    private function useFakeGateway(): void
    {
        FakeStripeGateway::reset();
        config()->set('payments.gateways.stripe.driver', FakeStripeGateway::class);
        config()->set('payments.gateways.stripe.enabled', true);
    }

    // ------------------------------------------------ (1) listing / PDP price

    public function test_listing_and_product_page_show_regional_price_and_symbol_for_each_region(): void
    {
        $product = $this->regionalProduct();

        // The product page prices are rendered from the structured offer and
        // the price-table payload embedded by the server; the symbol is applied client side.
        $this->asRegion('GBP');
        $this->get(route('products.index'))->assertOk()->assertSee('From £20.00', false)->assertDontSee('$30.00', false);
        $this->get(route('products.show', $product->slug))->assertOk()
            ->assertSee('"priceCurrency":"GBP","lowPrice":20', false)
            ->assertDontSee('"priceCurrency":"USD"', false)->assertDontSee('\u002230.00\u0022', false);

        $this->asRegion('USD');
        $this->get(route('products.index'))->assertOk()->assertSee('From $30.00', false)->assertDontSee('£20.00', false);
        $this->get(route('products.show', $product->slug))->assertOk()
            ->assertSee('"priceCurrency":"USD","lowPrice":30', false)
            ->assertDontSee('"priceCurrency":"GBP"', false)->assertDontSee('\u002220.00\u0022', false);
    }

    // ------------------------------------------------------ (2) per-region carts

    public function test_uk_and_us_carts_are_separate_and_never_mix_currency_when_switching(): void
    {
        $this->asRegion('GBP');
        $product = $this->regionalProduct();
        $cart = app(CartService::class);

        $uk = MarketContext::runWith('GBP', fn () => $cart->store(['product_slug' => $product->slug, 'quantity' => 2]));
        $this->assertSame(40.0, (float) $uk['subtotal'], 'UK cart: 2 x GBP 20.00');

        $us = MarketContext::runWith('USD', fn () => $cart->summary());
        $this->assertCount(0, $us['items'], 'The US cart must start empty; a UK line must not appear in it.');

        $us = MarketContext::runWith('USD', fn () => $cart->store(['product_slug' => $product->slug, 'quantity' => 1]));
        $this->assertSame(30.0, (float) $us['subtotal'], 'US cart: 1 x USD 30.00 from the regional table');
        $this->assertSame('USD', $us['items'][0]['product']['currency']);

        $ukAgain = MarketContext::runWith('GBP', fn () => $cart->summary());
        $this->assertCount(1, $ukAgain['items']);
        $this->assertSame(2, $ukAgain['items'][0]['quantity']);
        $this->assertSame(40.0, (float) $ukAgain['subtotal'], 'Switching UK -> US -> UK must restore the GBP cart untouched.');
        $this->assertSame('GBP', $ukAgain['items'][0]['product']['currency']);
    }

    public function test_cart_page_renders_only_the_selected_regions_symbol_for_amounts(): void
    {
        $product = $this->regionalProduct();
        $customer = $this->customer();
        $add = fn (string $region, int $qty) => $this->signIn($customer, $region)->post(route('cart.items.store'),
            ['product_slug' => $product->slug, 'quantity' => $qty, 'market_currency' => $region])->assertSessionHasNoErrors();

        $add('GBP', 2);
        $this->get(route('cart.index'))->assertOk()->assertSee('£40.00', false)->assertDontSee('$40.00', false)->assertDontSee('$60.00', false);

        $this->signIn($customer, 'USD');
        $this->get(route('cart.index'))->assertOk()->assertDontSee('£40.00', false)->assertDontSee('$40.00', false);
        $add('USD', 1);
        $this->get(route('cart.index'))->assertOk()->assertSee('$30.00', false)->assertDontSee('£40.00', false);

        $this->signIn($customer, 'GBP');
        $this->get(route('cart.index'))->assertOk()->assertSee('£40.00', false)->assertDontSee('$30.00', false);
    }

    // ---------------------------------------- (3) totals / shipping / coupon text

    public function test_cart_shipping_display_uses_the_regions_symbol(): void
    {
        $product = $this->regionalProduct('region-ship');
        $product->update(['shipping_methods_enabled' => true]);
        $product->shippingMethods()->create(['name' => 'Normal', 'code' => 'normal', 'charge_type' => 'price_table',
            'price_adjustment' => 0, 'minimum_days' => 1, 'maximum_days' => 4, 'is_default' => true, 'is_active' => true]);
        ProductMarketPricing::sync($product, ['GBP', 'USD'], 'GBP', ['USD' => $this->book('30.00', '2.00')]);
        $product->update(['price_table_headers' => ['Quantity', 'Product price', 'Shipping'], 'price_table_rows' => [['1+', '£20.00', '£1.50']]]);
        $this->asRegion('GBP');
        $payload = ['product_slug' => $product->slug, 'quantity' => 2,
            'configuration_json' => json_encode(['shipping_method' => 'normal'], JSON_THROW_ON_ERROR)];
        $summary = MarketContext::runWith('GBP', fn () => app(CartService::class)->store($payload));
        $display = (string) data_get($summary, 'items.0.customization.fulfillment.shipping.display_amount', '');
        $this->assertNotSame('', $display, 'Setup: UK cart line should expose a shipping display amount.');
        $this->assertStringNotContainsString('$', $display, 'UK shipping must not be displayed in dollars.');
    }

    private function fixedCoupon(string $code = 'FIVE'): Coupon
    {
        return Coupon::query()->create(['name' => 'Fixed '.$code, 'code' => $code, 'discount_type' => 'fixed',
            'discount_value' => 5, 'is_active' => true]);
    }

    public function test_coupon_default_label_stays_usd_even_in_a_gbp_region(): void
    {
        $coupon = $this->fixedCoupon();
        $this->assertSame('$5.00 off', MarketContext::runWith('GBP', fn () => $coupon->discountLabel()));
        $this->assertSame('$5.00 off', MarketContext::runWith('USD', fn () => $coupon->discountLabel()));
    }

    public function test_legacy_fixed_coupon_is_not_relabelled_as_a_gbp_offer(): void
    {
        $coupon = $this->fixedCoupon();
        $this->assertSame('Not offered', MarketContext::runWith('GBP', fn () => $coupon->discountLabel(MarketContext::current())));
        $this->assertSame('$5.00 off', MarketContext::runWith('USD', fn () => $coupon->discountLabel(MarketContext::current())));
    }

    public function test_legacy_percentage_coupon_label_requires_a_market_rule(): void
    {
        $coupon = Coupon::query()->create(['name' => 'Pct', 'code' => 'TEN', 'discount_type' => 'percentage',
            'discount_value' => 10, 'is_active' => true]);
        foreach (['GBP', 'USD'] as $region) {
            $this->assertSame('10% off', MarketContext::runWith($region, fn () => $coupon->discountLabel()));
            $this->assertSame($region === 'USD' ? '10% off' : 'Not offered', MarketContext::runWith($region, fn () => $coupon->discountLabel(MarketContext::current())));
        }
    }

    public function test_admin_coupon_list_shows_usd_labels_while_the_session_region_is_gbp(): void
    {
        AdminRbac::syncDefaults(true);
        $this->fixedCoupon();
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $html = $this->actingAs($admin, 'admin')->withSession([MarketContext::SESSION_KEY => 'GBP'])
            ->get(route('admin.coupons.index'))->assertOk()->getContent();
        $this->assertStringContainsString('$5.00 off', $html);
        $this->assertStringNotContainsString('£5.00 off', $html);
    }

    public function test_referral_copy_and_reward_balance_use_the_regions_symbol(): void
    {
        $customer = $this->customer();
        $service = app(CustomerAccountService::class);

        foreach (['GBP' => ['£', '$'], 'USD' => ['$', '£']] as $region => [$has, $not]) {
            $page = MarketContext::runWith($region, fn () => $service->referralsPage($customer));
            $strings = [
                rawurldecode((string) $page['email_share_url']),
                json_encode($page['steps'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                json_encode($page['questions'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ];
            foreach ($strings as $text) {
                $this->assertStringContainsString($has, $text, "Referral copy must use {$has} in {$region}.");
                $this->assertStringNotContainsString($not, $text, "Referral copy must not contain {$not} in {$region}.");
            }

            $stats = MarketContext::runWith($region, fn () => $service->dashboard($customer)['stats']);
            $this->assertStringStartsWith($has, (string) $stats['reward_balance_display']);
            $this->assertStringNotContainsString($not, (string) $stats['reward_balance_display']);
        }
    }

    // --------------------------------------------------- (4) order persistence

    public function test_uk_checkout_persists_gbp_order_and_payment_and_charges_gbp_minor_units(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config(['storefront.checkout_enabled' => true,
            'payments.gateways.stripe.driver' => PaymentGateway::class,
            'payments.gateways.stripe.presentment_currencies' => 'GBP,USD']);
        $seen = [];
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->method('createCheckout')->willReturnCallback(function (Order $order, OrderPayment $payment) use (&$seen): GatewayRedirect {
            $seen = ['order' => $order->currency, 'payment' => $payment->currency,
                'minor' => Money::toMinor($payment->amount, $payment->currency), 'grand' => (string) $order->grand_total];

            return new GatewayRedirect('https://payment.example.test/session/uk', 'cs_test_uk', 'cs_test_uk');
        });
        app()->instance(PaymentGateway::class, $gateway);

        $customer = $this->customer();
        $product = $this->regionalProduct('region-checkout');
        // Non-USD regions require an explicit shipping method on every line.
        $product->update(['shipping_methods_enabled' => true, 'price_table_headers' => ['Quantity', 'Product price', 'Shipping'],
            'price_table_rows' => [['1+', '£20.00', '£1.50']]]);
        $product->shippingMethods()->create(['name' => 'Normal', 'code' => 'normal', 'charge_type' => 'price_table',
            'price_adjustment' => 0, 'minimum_days' => 1, 'maximum_days' => 4, 'is_default' => true, 'is_active' => true]);
        $this->signIn($customer, 'GBP');
        app(CartService::class)->store(['product_slug' => $product->slug, 'quantity' => 2,
            'configuration_json' => json_encode(['shipping_method' => 'normal'], JSON_THROW_ON_ERROR)]);

        $checkout = app(CheckoutService::class);
        $info = ['email' => $customer->email, 'first_name' => 'Test', 'last_name' => 'Buyer', 'phone' => '+447700900123', 'shipment_plan' => 'together'];
        $checkout->storeInformation($info, $customer);
        $checkout->storeShippingAddress($info + ['address_choice' => 'new', 'address_line_1' => '1 Example Street',
            'city' => 'London', 'state' => 'London', 'country' => 'United Kingdom', 'postal_code' => 'SW1A 1AA'], $customer);
        $checkout->pageData($customer, true); // the review render records the reviewed price fingerprint (required outside USD)
        $payload = ['idempotency_key' => $checkout->orderIdempotencyKey(), 'billing_same_as_shipping' => 1,
            'payment_method' => 'stripe', 'terms' => 1, 'confirm_details' => 1, 'market_currency' => 'GBP'];
        $this->post(route('checkout.place-order.submit'), $payload)->assertSessionHasNoErrors()
            ->assertRedirect('https://payment.example.test/session/uk');

        $order = Order::query()->sole();
        $this->assertSame('GBP', $order->currency, 'Order must persist the UK region currency.');
        $this->assertSame('40.00', (string) $order->subtotal, '2 x GBP 20.00');
        $this->assertSame('GBP', $order->items()->sole()->product_snapshot['currency'] ?? 'GBP');
        $payment = OrderPayment::query()->sole();
        $this->assertSame('GBP', $payment->currency);
        $this->assertSame('GBP', $seen['order']);
        $this->assertSame('GBP', $seen['payment']);
        $this->assertSame(Money::toMinor((string) $order->grand_total, 'GBP'), $seen['minor']);
    }

    // ------------------------------------------------------ (5) Stripe request

    #[DataProvider('regionProvider')]
    public function test_stripe_checkout_request_uses_the_orders_lowercase_currency_and_minor_units(string $currency, float $amount, int $minor): void
    {
        $captured = $this->fakeStripeHttp();
        $order = $this->orderFixture($currency, $amount);
        $payment = $this->paymentFixture($order, $currency, $amount);

        (new StripeGateway)->createCheckout($order, $payment);

        $line = $captured->params['line_items'][0]['price_data'];
        $this->assertSame(strtolower($currency), $line['currency']);
        $this->assertSame($minor, $line['unit_amount']);
        $this->assertContains($captured->params['adaptive_pricing']['enabled'], [false, 'false'], 'No Stripe FX/adaptive pricing conversion.');
    }

    public static function regionProvider(): array
    {
        return ['UK GBP' => ['GBP', 40.25, 4025], 'US USD' => ['USD', 59.99, 5999]];
    }

    public function test_stripe_checkout_rejects_a_payment_whose_currency_differs_from_the_order(): void
    {
        $captured = $this->fakeStripeHttp();
        $order = $this->orderFixture('GBP', 40);
        $payment = $this->paymentFixture($order, 'USD', 40);
        try {
            (new StripeGateway)->createCheckout($order, $payment);
            $this->fail('A USD attempt against a GBP order must never reach Stripe.');
        } catch (PaymentGatewayException) {
            $this->assertNull($captured->params, 'No Stripe request may be sent for a cross-currency attempt.');
        }
    }

    public function test_stale_retry_after_region_switch_still_charges_the_orders_original_currency(): void
    {
        Http::preventStrayRequests();
        $this->useFakeGateway();
        config()->set('payments.gateways.stripe.presentment_currencies', 'GBP,USD');
        $order = $this->orderFixture('GBP', 40, 'pending');
        $customer = User::query()->find($order->user_id);

        // The shopper has meanwhile switched the storefront to the US region.
        $this->signIn($customer, 'USD');
        try {
            $redirect = MarketContext::runWith('USD', fn () => app(PaymentOrchestrator::class)
                ->initiateOrderPayment($order, (string) PaymentMethod::query()->where('provider', 'stripe')->where('is_active', true)->value('code'), 'stale-'.Str::random(6)));
            $this->assertNotEmpty($redirect->url);
        } catch (\Throwable $e) {
            $this->fail('Setup: the GBP order should be payable from a USD-region session using its own currency: '.$e->getMessage());
        }
        $payment = OrderPayment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('GBP', $payment->currency, 'A stale attempt must charge the order currency, not the selected region.');
        $this->assertSame(4000, Money::toMinor($payment->amount, $payment->currency));
    }

    // ------------------------------- admin sale campaigns use authored currency wording
    public function test_admin_sale_list_preserves_legacy_denomination_and_form_supports_independent_currency_values(): void
    {
        AdminRbac::syncDefaults(true);
        $base = ['status' => 'live', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'timezone' => 'UTC',
            'repeat_weekdays' => false, 'weekdays' => [], 'applies_to' => 'all', 'show_sale_badge' => true,
            'show_sale_page' => true, 'priority' => 1];
        SaleCampaign::create($base + ['name' => 'Fixed Promo', 'discount_type' => 'fixed', 'discount_value' => 5, 'maximum_discount' => 25]);
        SaleCampaign::create($base + ['name' => 'Percent Promo', 'discount_type' => 'percentage', 'discount_value' => 10]);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $html = $this->actingAs($admin, 'admin')->withSession([MarketContext::SESSION_KEY => 'GBP'])
            ->get(route('admin.promotions.sales.index'))->assertOk()->getContent();
        $this->assertStringContainsString('$5.00 off', $html);
        $this->assertStringContainsString('Max $25.00', $html);
        $this->assertStringContainsString('10% off', $html);
        $this->assertStringContainsString('All markets', $html);
        $this->assertStringNotContainsString('£5.00 off', $html);
        $create = $this->actingAs($admin, 'admin')->get(route('admin.promotions.sales.create'))->assertOk()->getContent();
        $this->assertStringContainsString('market_terms[GBP][discount_value]', $create);
        $this->assertStringContainsString('market_terms[USD][discount_value]', $create);
        $this->assertStringContainsString('(no conversion)', $create);
    }

    // ------------------------------------- (6) confirmation / webhook validation

    #[DataProvider('mismatchProvider')]
    public function test_webhook_rejects_amount_or_currency_mismatch(string $eventCurrency, int $eventMinor): void
    {
        Queue::fake();
        $this->useFakeGateway();
        $order = $this->orderFixture('GBP', 40);
        $payment = $this->paymentFixture($order, 'GBP', 40);
        $event = $this->webhookEvent($payment, $eventCurrency, $eventMinor);

        try {
            app(PaymentOrchestrator::class)->processWebhook($event);
            $this->fail('Provider confirmation with a different amount/currency must be rejected.');
        } catch (PaymentGatewayException) {
            $this->assertSame('processing', $payment->fresh()->status);
            $this->assertNotSame('paid', $order->fresh()->payment_status);
        }
    }

    public static function mismatchProvider(): array
    {
        return ['wrong currency same amount' => ['usd', 4000], 'wrong amount same currency' => ['gbp', 3999], 'both wrong' => ['usd', 5000]];
    }

    public function test_webhook_with_matching_currency_and_amount_marks_the_payment_paid(): void
    {
        Queue::fake();
        $this->useFakeGateway();
        $order = $this->orderFixture('GBP', 40);
        $payment = $this->paymentFixture($order, 'GBP', 40);
        app(PaymentOrchestrator::class)->processWebhook($this->webhookEvent($payment, 'gbp', 4000));
        $this->assertSame('paid', $payment->fresh()->status);
    }

    // --------------------------------------------- (7) order PDF / currency text

    public function test_order_pdf_uses_the_orders_currency_not_a_dollar_default(): void
    {
        $order = $this->orderFixture('GBP', 40);
        $order->items()->create(['product_name' => 'UK Bag', 'product_slug' => 'uk-bag', 'sku' => 'UK', 'quantity' => 2,
            'unit_price' => 20, 'line_total' => 40, 'product_snapshot' => ['currency' => 'GBP']]);
        $pdf = app(OrderPdfService::class)->invoice($order->fresh());
        $this->assertStringNotContainsString('$', $pdf, 'A GBP order invoice must not contain a dollar symbol.');
        $this->assertTrue(str_contains($pdf, 'GBP') || str_contains($pdf, '£') || str_contains($pdf, "\xA3"));

        $usd = $this->orderFixture('USD', 40);
        $this->assertStringContainsString('$', app(OrderPdfService::class)->invoice($usd));
    }

    // ------------------------------------------------------------- fakes

    private function webhookEvent(OrderPayment $payment, string $currency, int $minor): PaymentWebhookEvent
    {
        $object = ['id' => $payment->provider_session_id, 'payment_status' => 'paid', 'amount_total' => $minor,
            'currency' => $currency, 'payment_intent' => $payment->provider_payment_id,
            'client_reference_id' => $payment->order->order_number,
            'metadata' => ['payment_id' => (string) $payment->id, 'order_id' => (string) $payment->order_id]];
        $payload = ['livemode' => false, 'data' => ['object' => $object]];

        return PaymentWebhookEvent::query()->create(['provider' => 'stripe', 'provider_event_id' => 'evt_'.Str::random(12),
            'event_type' => 'checkout.session.completed', 'payload_hash' => hash('sha256', json_encode($payload)),
            'payload' => $payload, 'status' => 'received', 'received_at' => now()]);
    }

    /** Swap Stripe's HTTP transport for an in-process recorder; nothing leaves the process. */
    private function fakeStripeHttp(): object
    {
        config()->set('payments.gateways.stripe', array_merge(config('payments.gateways.stripe'), [
            'driver' => StripeGateway::class, 'enabled' => true, 'secret_key' => 'sk_test_regionfake',
            'webhook_secret' => 'whsec_regionfake', 'presentment_currencies' => 'GBP,USD', 'checkout_host' => 'checkout.stripe.com',
        ]));
        $state = new class implements ClientInterface
        {
            public ?array $params = null;

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->params = $params;
                $line = $params['line_items'][0]['price_data'];
                $body = ['id' => 'cs_test_regionfake', 'object' => 'checkout.session', 'livemode' => false, 'mode' => 'payment',
                    'metadata' => $params['metadata'], 'client_reference_id' => $params['client_reference_id'],
                    'amount_total' => $line['unit_amount'], 'currency' => $line['currency'],
                    'url' => 'https://checkout.stripe.com/c/pay/cs_test_regionfake', 'payment_intent' => 'pi_test_regionfake',
                    'payment_status' => 'unpaid', 'status' => 'open', 'expires_at' => time() + 1800];

                return [json_encode($body), 200, []];
            }
        };
        ApiRequestor::setHttpClient($state);

        return $state;
    }
}
