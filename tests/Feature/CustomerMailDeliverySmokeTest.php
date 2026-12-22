<?php

namespace Tests\Feature;

use App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController;
use App\Models\User;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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

    private function assertProviderReceived(string $recipient, string $htmlFragment): void
    {
        Http::assertSent(fn (Request $request): bool => $request['to'] === [$recipient]
            && str_contains((string) $request['html'], $htmlFragment));
    }
}
