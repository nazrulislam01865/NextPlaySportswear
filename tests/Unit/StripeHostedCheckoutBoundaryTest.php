<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\OrderPayment;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Gateways\StripeGateway;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

final class StripeHostedCheckoutBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.currency' => 'USD',
            'payments.gateways.stripe.secret_key' => 'sk_test_synthetic',
            'payments.gateways.stripe.webhook_secret' => 'whsec_synthetic',
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_synthetic_hosted_checkout_preserves_server_amount_idempotency_and_order_binding(): void
    {
        [$order, $payment] = $this->payment();
        $this->fakeStripe($this->stripeSession(), function ($method, $url, $headers, $params): void {
            $this->assertSame('post', $method);
            $this->assertSame('/v1/checkout/sessions', parse_url($url, PHP_URL_PATH));
            $this->assertStringContainsString('synthetic-local-attempt', implode("\n", $headers));
            $this->assertSame(7500, $params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('usd', $params['line_items'][0]['price_data']['currency']);
            $this->assertSame(['order_id' => '19', 'order_number' => 'NP-SYNTHETIC', 'payment_id' => '40'], $params['metadata']);
        });
        $session = (new StripeGateway)->createCheckout($order, $payment);
        $this->assertSame('https://checkout.stripe.com/c/pay/mock', $session->url);
        $this->assertSame('cs_test_fixture', $session->providerSessionId);
    }

    public function test_reconciliation_accepts_matching_session_and_server_amount_before_marking_paid(): void
    {
        [, $payment] = $this->payment();
        $this->fakeStripe($this->stripeSession(['payment_status' => 'paid', 'status' => 'complete']), function ($method, $url): void {
            $this->assertSame('get', $method);
            $this->assertSame('/v1/checkout/sessions/cs_test_fixture', parse_url($url, PHP_URL_PATH));
        });
        $verified = (new StripeGateway)->retrievePayment($payment);
        $this->assertSame('paid', $verified->status);
        $this->assertSame('USD', $verified->currency);
        $this->assertSame(7500, $verified->amountMinor);
    }

    public function test_optional_stripe_custom_host_requires_an_explicit_exact_configuration(): void
    {
        [$order, $payment] = $this->payment();
        config(['payments.gateways.stripe.checkout_host' => 'pay.example.test']);
        $this->fakeStripe($this->stripeSession(['url' => 'https://pay.example.test/c/pay/mock']));
        $this->assertSame('https://pay.example.test/c/pay/mock', (new StripeGateway)->createCheckout($order, $payment)->url);
    }

    #[DataProvider('rejectedSessionValues')]
    public function test_gateway_does_not_start_checkout_with_inconsistent_provider_response(array $changed): void
    {
        [$order, $payment] = $this->payment();
        $this->fakeStripe($this->stripeSession($changed));
        Log::shouldReceive('warning')->once()->with('Stripe Checkout session could not be started.', [
            'payment_id' => 40,
            'type' => 'PaymentGatewayException',
        ]);
        try {
            (new StripeGateway)->createCheckout($order, $payment);
            $this->fail('The gateway must not redirect while the provider identity or amount is unconfirmed.');
        } catch (PaymentGatewayException $exception) {
            $this->assertNull($exception->getPrevious());
            $this->assertSame('Stripe could not start the secure checkout session. Please try again.', $exception->getMessage());
        }
    }

    public static function rejectedSessionValues(): array
    {
        return [
            'different host' => [['url' => 'https://payments.example.test/c/pay/mock']],
            'not HTTPS' => [['url' => 'http://checkout.stripe.com/c/pay/mock']],
            'wrong mode' => [['livemode' => true]],
            'wrong amount' => [['amount_total' => 7600]],
            'wrong currency' => [['currency' => 'usd'.'x']],
            'wrong order' => [['client_reference_id' => 'NP-OTHER']],
            'different payment' => [['metadata' => ['payment_id' => '41', 'order_id' => '19']]],
        ];
    }

    public function test_fake_widget_or_incomplete_key_do_not_enable_gateway(): void
    {
        $gateway = new StripeGateway;
        $this->assertTrue($gateway->configured());
        foreach (['pk_test_synthetic', 'sk_test_', ' sk_test_synthetic'] as $key) {
            config(['payments.gateways.stripe.secret_key' => $key]);
            $this->assertFalse($gateway->configured());
        }
        config([
            'payments.gateways.stripe.secret_key' => 'rk_test_synthetic',
            'payments.gateways.stripe.webhook_secret' => 'synthetic-not-stripe',
        ]);
        $this->assertFalse($gateway->configured());
    }

    public function test_stripe_sdk_accepts_supported_synthetic_webhook_and_reports_the_verified_event(): void
    {
        $payload = json_encode([
            'id' => 'evt_Fixture123', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false,
            'data' => ['object' => ['id' => 'cs_test_fixture', 'object' => 'checkout.session']],
        ], JSON_THROW_ON_ERROR);
        $now = time();
        $signature = hash_hmac('sha256', $now.'.'.$payload, 'whsec_synthetic');
        $event = (new StripeGateway)->verifyWebhook($payload, 't='.$now.',v1='.$signature);
        $this->assertSame('evt_Fixture123', $event->providerEventId);
        $this->assertFalse($event->payload['livemode']);
    }

    private function payment(): array
    {
        $order = (new Order)->forceFill(['id' => 19, 'order_number' => 'NP-SYNTHETIC', 'customer_email' => 'buyer@example.test', 'currency' => 'USD']);
        $payment = (new OrderPayment)->forceFill([
            'id' => 40, 'order_id' => 19, 'amount' => 75, 'currency' => 'USD',
            'provider_session_id' => 'cs_test_fixture', 'provider_payment_id' => 'pi_fixture',
            'idempotency_key' => 'synthetic-local-attempt',
        ])->setRelation('order', $order);

        return [$order, $payment];
    }

    private function stripeSession(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'cs_test_fixture', 'object' => 'checkout.session', 'mode' => 'payment', 'livemode' => false,
            'url' => 'https://checkout.stripe.com/c/pay/mock', 'status' => 'open',
            'client_reference_id' => 'NP-SYNTHETIC', 'payment_status' => 'unpaid', 'payment_intent' => 'pi_fixture',
            'amount_total' => 7500, 'currency' => 'usd', 'expires_at' => 2_000_000_000,
            'metadata' => ['payment_id' => '40', 'order_id' => '19', 'order_number' => 'NP-SYNTHETIC'],
        ];
    }

    private function fakeStripe(array $session, ?\Closure $assertRequest = null): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('request')->willReturnCallback(
            function ($method, $url, $headers, $params) use ($session, $assertRequest): array {
                if ($assertRequest) {
                    $assertRequest($method, $url, $headers, $params);
                }

                return [json_encode($session, JSON_THROW_ON_ERROR), 200, []];
            },
        );
        ApiRequestor::setHttpClient($client);
    }
}
