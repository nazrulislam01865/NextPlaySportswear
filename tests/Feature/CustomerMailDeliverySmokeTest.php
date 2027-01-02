<?php

namespace Tests\Feature;

use App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController;
use App\Models\Order;
use App\Models\User;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CustomerMailDeliverySmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set([
            'mail.from.address' => 'sender@example.test',
            'mail.mailers.e2a' => ['transport' => 'e2a', 'api_key' => 'fixture-key',
                'sender' => 'sender@example.test', 'api_url' => 'https://mail.example.test/v1'],
            'transactional_email.enabled' => true,
            'transactional_email.mailer' => 'e2a',
            'transactional_email.critical.email_verification_sync' => true,
            'transactional_email.critical.password_reset_sync' => true,
            'security.registration_otp_preview' => false,
        ]);
        Http::preventStrayRequests();
    }

    public function test_registration_reset_and_verification_render_and_reach_the_test_transport(): void
    {
        Http::fake(['mail.example.test/*' => Http::response(['status' => 'accepted', 'message_id' => 'fixture-id'], 202)]);
        $customer = User::factory()->unverified()->create(['email' => 'buyer@example.test', 'role' => 'customer']);
        $this->post(route('register.email.send'), ['email' => 'signup@example.test'])
            ->assertRedirect(route('register'))->assertSessionHasNoErrors()
            ->assertSessionHas(RegistrationEmailCodeController::SESSION_KEY);

        $this->post(route('password.email'), ['email' => $customer->email])
            ->assertSessionHas('status');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $customer->email]);

        app(TransactionalEmailManager::class)->emailVerification($customer);

        Http::assertSentCount(3);
        $this->assertProviderReceived('signup@example.test', 'Verification Code');
        $this->assertProviderReceived('buyer@example.test', '/reset-password/');
        $this->assertProviderReceived('buyer@example.test', '/email/verify/');
    }

    public function test_provider_rejection_does_not_unlock_signup_or_leave_reset_token(): void
    {
        Http::fake(['mail.example.test/*' => Http::response(['error' => ['code' => 'external_sending_not_enabled']], 403)]);
        $customer = User::factory()->create(['email' => 'buyer@example.test', 'role' => 'customer']);
        $this->post(route('register.email.send'), ['email' => 'signup@example.test'])
            ->assertSessionHasErrors(['email' => 'We could not send your verification code. Please try again shortly.'])
            ->assertSessionMissing(RegistrationEmailCodeController::SESSION_KEY);

        $this->post(route('password.email'), ['email' => $customer->email])
            ->assertSessionHas('status');
        $knownStatus = session('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $customer->email]);
        $this->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertSessionHas('status', $knownStatus);
        Http::assertSentCount(2);
    }

    public function test_committed_order_confirmation_reaches_the_worker_and_transport_once(): void
    {
        config([
            'transactional_email.delivery.mode' => 'queue',
            'transactional_email.queue.enabled' => true,
            'transactional_email.queue.connection' => 'mail_fixture',
            'transactional_email.queue.name' => 'fixture-email',
            'transactional_email.recipients.orders' => null,
            'queue.connections.mail_fixture' => [
                'driver' => 'database', 'connection' => 'sqlite', 'table' => 'jobs',
                'queue' => 'fixture-email', 'retry_after' => 90,
            ],
        ]);
        Http::fake(['mail.example.test/*' => Http::response(['status' => 'accepted', 'message_id' => 'fixture-id'], 202)]);
        $order = Order::create([
            'order_number' => 'NP-MAIL-SMOKE', 'status' => 'pending_payment', 'payment_status' => 'pending',
            'fulfillment_status' => 'unfulfilled', 'currency' => 'GBP', 'customer_name' => 'Fixture Buyer',
            'customer_email' => 'buyer@example.test', 'subtotal' => 12.34, 'grand_total' => 12.34,
            'total_quantity' => 1,
        ]);
        $order->items()->create(['product_name' => 'Fixture kit', 'quantity' => 1, 'unit_price' => 12.34, 'line_total' => 12.34]);

        $queue = Queue::connection('mail_fixture');
        $manager = app(TransactionalEmailManager::class);
        DB::beginTransaction();
        $manager->orderPlaced($order);
        DB::rollBack();
        $this->assertSame(0, $queue->size('fixture-email'));
        DB::transaction(function () use ($manager, $order, $queue) {
            $manager->orderPlaced($order);
            $this->assertSame(0, $queue->size('fixture-email'));
        });
        $this->assertSame(1, $queue->size('fixture-email'));
        Http::assertNothingSent();
        $job = $queue->pop('fixture-email');
        $this->assertNotNull($job);
        $job->fire();
        Http::assertSentCount(1);
        $this->assertProviderReceived('buyer@example.test', $order->order_number);
        $this->assertSame(0, $queue->size('fixture-email'));
    }

    private function assertProviderReceived(string $recipient, string $htmlFragment): void
    {
        Http::assertSent(fn (Request $request): bool => $request['to'] === [$recipient]
            && str_contains((string) $request['html'], $htmlFragment));
    }
}
