<?php

namespace Tests\Feature;

use App\Contracts\EmailService;
use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Jobs\SendTransactionalEmail;
use App\Mail\TransactionalEmail;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderReturnRequest;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Services\Payments\PaymentMethodService;
use App\Services\Payments\PaymentOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fakes\FakeStripeGateway;
use Tests\TestCase;

class StripePaymentArchitectureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        FakeStripeGateway::reset();
        config()->set('payments.gateways.stripe.driver', FakeStripeGateway::class);
        config()->set('payments.gateways.stripe.enabled', true);
        config()->set('payments.gateways.stripe.capabilities', [
            'is_online' => true,
            'requires_provider_redirect' => true,
            'requires_manual_review' => false,
            'allows_saved_methods' => false,
        ]);
    }

    public function test_gateway_capabilities_override_unsafe_admin_flags(): void
    {
        $method = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $method->update([
            'is_online' => false,
            'requires_provider_redirect' => false,
            'requires_manual_review' => true,
            'allows_saved_methods' => true,
            'is_active' => true,
        ]);

        $methods = app(PaymentMethodService::class)->availableMethods(['total' => 115]);
        $stripe = collect($methods)->firstWhere('provider', 'stripe');

        $this->assertNotNull($stripe);
        $this->assertTrue($stripe['is_online']);
        $this->assertTrue($stripe['requires_provider_redirect']);
        $this->assertFalse($stripe['requires_manual_review']);
        $this->assertFalse($stripe['allows_saved_methods']);
    }

    public function test_refund_initiation_from_nextplay_is_blocked_in_phase_one(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->paidOrder($customer);
        $paymentMethod = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();

        $payment = OrderPayment::query()->create([
            'order_id' => $order->id,
            'payment_method_id' => $paymentMethod->id,
            'gateway' => 'stripe',
            'provider' => 'stripe',
            'provider_reference' => 'cs_test_paid',
            'provider_session_id' => 'cs_test_paid',
            'provider_payment_id' => 'pi_test_paid',
            'idempotency_key' => hash('sha256', 'paid-test'),
            'status' => 'paid',
            'amount' => 115,
            'currency' => 'USD',
            'attempted_at' => now()->subMinute(),
            'paid_at' => now(),
            'refunded_amount' => 0,
        ]);

        $return = OrderReturnRequest::query()->create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'return_number' => 'RET-'.Str::upper(Str::random(8)),
            'type' => 'return',
            'status' => 'received',
            'reason_code' => 'size_issue',
            'reason' => 'Refund requested by customer.',
            'requested_resolution' => 'refund',
            'approved_amount' => 40,
            'requested_at' => now()->subDay(),
            'received_at' => now(),
        ]);

        $orchestrator = app(PaymentOrchestrator::class);
        try {
            $orchestrator->issueReturnRefund($return, 40);
            $this->fail('NextPlay refund initiation must be blocked in Phase 1.');
        } catch (PaymentGatewayException $exception) {
            $this->assertStringContainsString('Stripe finance owner', $exception->getMessage());
        }

        $this->assertCount(0, FakeStripeGateway::$refundCalls);
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertSame('0.00', $payment->fresh()->refunded_amount);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_untrusted_payment_return_never_renders_demo_order_data(): void
    {
        $this->get(route('payments.return', ['provider' => 'stripe']))
            ->assertOk()
            ->assertSee('Payment verification in progress')
            ->assertDontSee('NP-DEMO-10482');
    }

    public function test_signed_out_customer_return_only_displays_generic_progress_and_never_contacts_provider(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);

        $this->get(route('payments.return', ['provider' => 'stripe', 'session_id' => $payment->provider_session_id]))
            ->assertOk()->assertSee('Payment verification in progress')->assertDontSee($order->order_number);
        $this->assertSame(0, FakeStripeGateway::$retrieveCalls);
        $this->assertSame('processing', $payment->fresh()->status);
    }

    public function test_payment_return_verifies_the_authenticated_customers_own_stripe_session(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);

        $this->actingAsCurrentCustomer($customer)->get(route('payments.return', ['provider' => 'stripe']).'?session_id='.$payment->provider_session_id)
            ->assertRedirect(route('order.confirmation', ['order' => $order->order_number]));

        $this->assertSame(1, FakeStripeGateway::$retrieveCalls);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('design_review', $order->fresh()->status);
    }

    public function test_payment_return_does_not_verify_another_customers_session(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($owner);
        $payment = $this->processingStripePayment($order);

        $this->actingAsCurrentCustomer($other)->get(route('payments.return', ['provider' => 'stripe']).'?session_id='.$payment->provider_session_id)
            ->assertOk()->assertSee('Payment verification in progress');

        $this->assertSame(0, FakeStripeGateway::$retrieveCalls);
        $this->assertSame('processing', $order->fresh()->payment_status);
    }

    public function test_payment_return_does_not_mark_unverified_provider_payment_as_paid(): void
    {
        FakeStripeGateway::$paymentStatus = 'processing';
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);

        $this->actingAsCurrentCustomer($customer)->get(route('payments.return', ['provider' => 'stripe']).'?session_id='.$payment->provider_session_id)
            ->assertRedirect(route('account.orders.show', $order));

        $this->assertSame(1, FakeStripeGateway::$retrieveCalls);
        $this->assertSame('processing', $payment->fresh()->status);
        $this->assertSame('processing', $order->fresh()->payment_status);
    }

    public function test_payment_return_rejects_stale_customer_session_without_provider_reconciliation(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);

        $this->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => ((int) $customer->auth_session_version) + 1,
        ])->actingAs($customer, 'web')
            ->get(route('payments.return', ['provider' => 'stripe']).'?session_id='.$payment->provider_session_id)
            ->assertRedirect(route('login'));

        $this->assertSame(0, FakeStripeGateway::$retrieveCalls);
        $this->assertSame('processing', $payment->fresh()->status);
        $this->assertSame('processing', $order->fresh()->payment_status);
    }

    public function test_verified_stripe_payment_advances_order_directly_to_design_review(): void
    {
        config(['transactional_email.delivery.mode' => 'queue', 'transactional_email.recipients.orders' => 'team@example.test']);
        Queue::fake([SendTransactionalEmail::class]);
        Mail::fake();
        $isReceipt = fn (SendTransactionalEmail $job) => $job->message->key === 'payment.customer-received';

        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);
        $orchestrator = app(PaymentOrchestrator::class);
        $orchestrator->reconcile($payment);

        $order->refresh();
        $payment->refresh();

        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('design_review', $order->status);
        $this->assertFalse($order->canApproveAfterPayment());

        $history = $order->histories()->where('title', 'Payment confirmed')->firstOrFail();
        $this->assertSame('design_review', $history->status);
        $this->assertStringContainsString('moved to design review', strtolower((string) $history->description));

        Queue::assertPushed(SendTransactionalEmail::class, $isReceipt);
        Queue::assertNotPushed(SendTransactionalEmail::class,
            fn (SendTransactionalEmail $job) => $job->message->key === 'order.customer-status-updated');
        $job = Queue::pushed(SendTransactionalEmail::class, $isReceipt)->sole();
        $mail = new TransactionalEmail($job->message);
        $this->assertSame('emails.customer.payment-received', $mail->content()->view);
        $html = $mail->render();
        foreach (['Paid in full', 'Payment confirmation', '$115.00', '$0.00', 'pi_test_primary_',
            'View order &amp; payment details', 'What happens next?'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('cs_test_primary_', $html);
        $this->assertStringContainsString(route('account.orders.show', $order), $html);

        $order->update(['status' => 'on_hold']);
        $job->handle(app(EmailService::class));
        Mail::assertNothingSent();
        $order->update(['status' => 'design_review']);

        $job->handle(app(EmailService::class));
        $job->handle(app(EmailService::class));
        Mail::assertSent(TransactionalEmail::class, 1);
        $this->assertNotNull(data_get($payment->fresh()->metadata, 'customer_receipt_delivered_at'));

        // Reconciliation can run again after provider confirmation. It must stay
        // idempotent and must not add another payment-confirmed history entry.
        $orchestrator->reconcile($payment->fresh());

        $this->assertSame('design_review', $order->fresh()->status);
        $this->assertSame(1, $order->histories()->where('title', 'Payment confirmed')->count());
        $this->assertCount(1, Queue::pushed(SendTransactionalEmail::class, $isReceipt));
        $team = Queue::pushed(SendTransactionalEmail::class, fn ($job) => $job->message->key === 'payment.internal-received')->sole();
        $this->assertSame($payment->id, $team->message->metadata['settling_payment_id']);
        $this->assertSame('team@example.test', $team->message->recipients[0]['email']);
    }

    public function test_verified_payment_rolled_back_before_commit_does_not_queue_a_receipt(): void
    {
        config(['transactional_email.delivery.mode' => 'queue']);
        Queue::fake([SendTransactionalEmail::class]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $payment = $this->processingStripePayment($order);

        DB::beginTransaction();
        try {
            app(PaymentOrchestrator::class)->reconcile($payment);
            $this->assertSame('paid', $payment->fresh()->status);
            Queue::assertNothingPushed();
        } finally {
            DB::rollBack();
        }

        $this->assertSame('processing', $payment->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_duplicate_confirmed_stripe_payment_is_flagged_without_advancing_review_order(): void
    {
        config(['transactional_email.delivery.mode' => 'queue']);
        Queue::fake([SendTransactionalEmail::class]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = $this->pendingStripeOrder($customer);
        $paymentMethod = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();

        $order->update(['payment_status' => 'paid', 'status' => 'payment_review', 'paid_at' => now()->subMinute()]);

        OrderPayment::query()->create([
            'order_id' => $order->id,
            'payment_method_id' => $paymentMethod->id,
            'gateway' => 'stripe',
            'provider' => 'stripe',
            'provider_reference' => 'cs_test_original_'.$order->id,
            'provider_session_id' => 'cs_test_original_'.$order->id,
            'provider_payment_id' => 'pi_test_original_'.$order->id,
            'idempotency_key' => hash('sha256', 'original-'.$order->id),
            'status' => 'paid',
            'amount' => 115,
            'currency' => 'USD',
            'attempted_at' => now()->subMinutes(2),
            'paid_at' => now()->subMinute(),
            'refunded_amount' => 0,
        ]);

        $duplicate = $this->processingStripePayment($order, 'duplicate');
        app(PaymentOrchestrator::class)->reconcile($duplicate);

        $duplicate->refresh();
        $this->assertSame('paid', $duplicate->status);
        $this->assertTrue((bool) data_get($duplicate->metadata, 'duplicate_payment_review_required'));
        $this->assertSame('payment_review', $order->fresh()->status);
        $this->assertTrue($order->histories()->where('title', 'Additional payment detected')->exists());
        Queue::assertNotPushed(SendTransactionalEmail::class,
            fn (SendTransactionalEmail $job) => $job->message->key === 'payment.customer-received');
    }

    private function actingAsCurrentCustomer(User $customer): static
    {
        $this->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);

        return $this->actingAs($customer, 'web');
    }

    private function pendingStripeOrder(User $customer): Order
    {
        return Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'NP-'.Str::upper(Str::random(10)),
            'status' => 'pending_payment',
            'payment_status' => 'processing',
            'fulfillment_status' => 'unfulfilled',
            'currency' => 'USD',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'subtotal' => 100,
            'customization_total' => 0,
            'discount_total' => 0,
            'shipping_total' => 10,
            'tax_total' => 5,
            'grand_total' => 115,
            'total_quantity' => 2,
            'placed_at' => now(),
        ]);
    }

    private function processingStripePayment(Order $order, string $suffix = 'primary'): OrderPayment
    {
        $paymentMethod = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();

        return OrderPayment::query()->create([
            'order_id' => $order->id,
            'payment_method_id' => $paymentMethod->id,
            'gateway' => 'stripe',
            'provider' => 'stripe',
            'provider_reference' => 'cs_test_'.$suffix.'_'.$order->id,
            'provider_session_id' => 'cs_test_'.$suffix.'_'.$order->id,
            'provider_payment_id' => 'pi_test_'.$suffix.'_'.$order->id,
            'idempotency_key' => hash('sha256', $suffix.'-'.$order->id),
            'status' => 'processing',
            'amount' => 115,
            'currency' => 'USD',
            'attempted_at' => now(),
            'refunded_amount' => 0,
        ]);
    }

    private function paidOrder(User $customer): Order
    {
        return Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'NP-'.Str::upper(Str::random(10)),
            'status' => 'completed',
            'payment_status' => 'paid',
            'fulfillment_status' => 'fulfilled',
            'currency' => 'USD',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'subtotal' => 100,
            'customization_total' => 0,
            'discount_total' => 0,
            'shipping_total' => 10,
            'tax_total' => 5,
            'grand_total' => 115,
            'total_quantity' => 2,
            'placed_at' => now()->subDays(3),
            'paid_at' => now()->subDays(3),
            'completed_at' => now()->subDay(),
        ]);
    }
}
