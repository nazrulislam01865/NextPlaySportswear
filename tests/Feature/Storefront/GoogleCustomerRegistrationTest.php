<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController;
use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Jobs\SendTransactionalEmail;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\GoogleAuthenticationFlow;
use App\Services\Referrals\ReferralOfferService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\InteractsWithGoogleOAuth;
use Tests\TestCase;

/** Consent, account creation, referrals, atomicity and the auth pages. */
final class GoogleCustomerRegistrationTest extends TestCase
{
    use InteractsWithGoogleOAuth;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureGoogle();
        config()->set('security.email_verification.enabled', true);
    }

    private function referrer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function openReferral(User $referrer): void
    {
        $token = app(ReferralOfferService::class)->tokenFor($referrer);
        $this->get(route('referral.offer', $token))->assertOk();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function missingConsent(): array
    {
        return ['missing' => [[]], 'false' => [['terms' => '0']], 'empty' => [['terms' => '']]];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('missingConsent')]
    public function test_registration_does_not_start_without_accepted_terms(array $data): void
    {
        $this->startGoogleRegistration($data)
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['terms' => 'Please accept the Terms & Conditions and Privacy Policy before continuing with Google.']);

        $this->assertGoogleFlowCleared();
        $this->keepSession()->get(route('register'))->assertOk()
            ->assertSee('Please accept the Terms &amp; Conditions and Privacy Policy before continuing with Google.', false);
    }

    public function test_registration_start_is_post_only_and_csrf_protected(): void
    {
        $this->get('/auth/google/register')->assertStatus(405);

        // Laravel skips the CSRF check only while the environment is "testing".
        $this->app->detectEnvironment(fn (): string => 'local');
        try {
            $this->post(route('auth.google.register'), ['terms' => '1'])->assertStatus(419);
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }

        $this->assertGoogleFlowCleared();
    }

    public function test_registration_leaves_through_a_page_so_the_production_csp_stays_unchanged(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        try {
            $this->withSession(['_token' => 'csrf-token']);
            $response = $this->startGoogleRegistration(['terms' => '1', '_token' => 'csrf-token'])->assertOk();
            $login = $this->get(route('login'))->assertOk();
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }

        $response->assertSee('http-equiv="refresh" content="0;url=https://accounts.google.com/o/oauth2/auth?', false)
            ->assertSee('state='.session('state'), false)
            ->assertDontSee('test-client-secret')
            ->assertDontSee('<script', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        foreach ([$response, $login] as $page) {
            $policy = (string) $page->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("form-action 'self';", $policy);
            $this->assertStringNotContainsString('google.com', $policy);
        }

        $flow = session(GoogleAuthenticationFlow::SESSION_KEY);
        $this->assertSame(['intent', 'started_at', 'terms_accepted_at'], array_keys($flow));
    }

    public function test_new_customer_is_created_verified_linked_and_signed_in(): void
    {
        $verified = [];
        Event::listen(Verified::class, function (Verified $event) use (&$verified): void {
            // Read back from the database: the timestamp must already be stored.
            $verified[] = User::query()->findOrFail($event->user->getKey())->email_verified_at !== null;
        });

        $this->startGoogleRegistration()->assertOk();
        $this->returnFromGoogle(['email' => ' Casey.Player@Example.COM ', 'name' => " <b>Casey</b>\u{0007}  Player "])
            ->assertRedirect(route('account.dashboard'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Your account was created successfully. Welcome to NextPlay!');

        $customer = User::query()->sole();
        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertGuest('admin');
        $this->assertSame('casey.player@example.com', $customer->email);
        $this->assertSame('Casey Player', $customer->name);
        $this->assertSame('customer', $customer->role);
        $this->assertTrue($customer->is_active);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertNotNull($customer->last_login_at);
        $this->assertFalse((bool) $customer->marketing_consent);
        $this->assertNull($customer->referred_by_user_id);
        $this->assertTrue(Hash::isHashed($customer->password));
        $this->assertFalse(Hash::check('', $customer->password));
        $this->assertSame([true], $verified);
        $this->assertSame(self::SUBJECT, $customer->socialAccounts()->sole()->provider_user_id);
        $this->assertSame((int) $customer->auth_session_version, session(EnforceCustomerSessionVersion::SESSION_KEY));
        $this->assertGoogleFlowCleared();
        $this->get(route('account.dashboard'))->assertOk();

        // Signing in later finds the same customer and repeats nothing.
        auth('web')->logout();
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));
        $this->assertSame([true], $verified);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 1);
    }

    public function test_welcome_email_is_sent_once(): void
    {
        Queue::fake();
        config()->set('transactional_email.enabled', true);
        config()->set('transactional_email.delivery.mode', 'queue');
        config()->set('transactional_email.queue.enabled', true);

        $this->startGoogleRegistration();
        $this->returnFromGoogle();
        $customer = User::query()->sole();
        $this->assertNotNull($customer->welcome_email_sent_at);

        auth('web')->logout();
        $this->startGoogleSignIn();
        $this->returnFromGoogle();
        event(new Verified($customer->fresh()));

        // The welcome message only: no verification link or code is sent.
        Queue::assertPushed(SendTransactionalEmail::class, 1);
        Queue::assertPushed(SendTransactionalEmail::class, static fn (SendTransactionalEmail $job): bool => $job->message->key === 'customer.welcome');
    }

    public function test_name_falls_back_to_the_mailbox_when_google_sends_none(): void
    {
        $this->startGoogleRegistration();
        $this->returnFromGoogle(['name' => null]);

        $this->assertSame('casey.player', User::query()->sole()->name);
    }

    public function test_consent_expires_with_the_registration_intent(): void
    {
        $this->startGoogleRegistration();
        $this->travel(GoogleAuthenticationFlow::LIFETIME_SECONDS + 1)->seconds();
        $this->returnFromGoogle()->assertSessionHasErrors('google');

        // An intent without its consent timestamp is not enough either.
        $this->startGoogleRegistration();
        $flow = session(GoogleAuthenticationFlow::SESSION_KEY);
        unset($flow['terms_accepted_at']);
        session()->put(GoogleAuthenticationFlow::SESSION_KEY, $flow);
        $this->returnFromGoogle()->assertSessionHasErrors('google');

        // Starting a sign-in replaces an abandoned registration.
        $this->startGoogleRegistration();
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('register'));

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_referral_is_attached_to_a_new_customer_and_the_offer_stays_active(): void
    {
        $referrer = $this->referrer();
        $this->openReferral($referrer);
        $this->get(route('register'))->assertOk()->assertSee('YOUR REFERRAL OFFER');

        $this->startGoogleRegistration()->assertOk();
        $this->returnFromGoogle()
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('status', 'Your account is verified and your referral offer remains linked to this visit.');

        $customer = User::query()->where('email', 'casey.player@example.com')->sole();
        $this->assertSame($referrer->id, (int) $customer->referred_by_user_id);
        $this->assertTrue(app(ReferralOfferService::class)->current($customer)['customer_eligible']);
    }

    public function test_existing_customer_cannot_claim_a_referral_by_registering_with_google(): void
    {
        $existing = User::factory()->create(['email' => 'casey.player@example.com', 'role' => 'customer', 'is_active' => true]);
        Event::fake([Verified::class]);

        // First as an email match, then as an already linked identity.
        foreach ([1, 2] as $attempt) {
            $this->openReferral($this->referrer());
            $this->startGoogleRegistration();
            $this->returnFromGoogle()->assertRedirect();

            $this->assertAuthenticatedAs($existing, 'web');
            $this->assertNull($existing->fresh()->referred_by_user_id);
            $this->assertNull(app(ReferralOfferService::class)->current($existing->fresh()));
            $this->assertDatabaseCount('social_accounts', 1);
            auth('web')->logout();
        }

        Event::assertNotDispatched(Verified::class);
    }

    public function test_customer_and_identity_are_stored_together_or_not_at_all(): void
    {
        SocialAccount::creating(static fn () => throw new RuntimeException('Simulated failure.'));

        try {
            $this->startGoogleRegistration();
            $this->returnFromGoogle()->assertStatus(500);
        } finally {
            SocialAccount::flushEventListeners();
        }

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    /** @return array<string, array{string, bool}> */
    public static function concurrentWinners(): array
    {
        return [
            'same Google identity' => [self::SUBJECT, true],
            'different Google identity' => ['another-subject', false],
        ];
    }

    #[DataProvider('concurrentWinners')]
    public function test_losing_a_concurrent_callback_never_duplicates_a_customer(string $winningSubject, bool $signsIn): void
    {
        // Fail as the unique index would, then let the winning request's rows
        // become visible when the losing transaction rolls back.
        SocialAccount::creating(static fn () => throw new UniqueConstraintViolationException(
            'sqlite', 'insert into social_accounts', [], new RuntimeException('Simulated race.'),
        ));
        $won = false;
        Event::listen(TransactionRolledBack::class, function () use (&$won, $winningSubject): void {
            if ($won) {
                return;
            }
            $won = true;
            SocialAccount::flushEventListeners();
            User::factory()->create(['email' => 'casey.player@example.com', 'role' => 'customer', 'is_active' => true])
                ->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => $winningSubject]);
        });

        $this->startGoogleRegistration();
        $response = $this->returnFromGoogle();

        $this->assertTrue($won);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 1);
        if ($signsIn) {
            $response->assertRedirect(route('account.dashboard'));
            $this->assertAuthenticatedAs(User::query()->sole(), 'web');
        } else {
            $response->assertRedirect(route('register'))->assertSessionHasErrors('google');
            $this->assertGuest('web');
        }
    }

    public function test_google_option_appears_on_sign_in_and_only_on_the_first_registration_step(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('href="'.route('auth.google.redirect').'"', false)
            ->assertSee('Sign in with Google')
            ->assertSee('name="password"', false)
            ->assertDontSee('accounts.google.com', false);

        foreach ([false, true] as $referral) {
            if ($referral) {
                $this->openReferral($this->referrer());
            }

            $steps = [
                [],
                ['email' => 'new@example.com', 'code_hash' => 'x', 'expires_at' => time() + 600, 'resend_after' => 0],
                ['email' => 'new@example.com', 'verified_at' => time()],
            ];
            foreach ($steps as $index => $state) {
                session()->put(RegistrationEmailCodeController::SESSION_KEY, $state);
                $page = $this->get(route('register'))->assertOk();

                if ($index > 0) {
                    $page->assertDontSee('/auth/google', false);

                    continue;
                }

                $page->assertSee('action="'.route('auth.google.register').'"', false)
                    ->assertSee('action="'.route('register.email.send').'"', false)
                    ->assertSee('Sign up with Google');
                $this->assertGoogleFormIsSeparate((string) $page->getContent());
            }
            session()->forget(RegistrationEmailCodeController::SESSION_KEY);
        }
    }

    private function assertGoogleFormIsSeparate(string $html): void
    {
        $start = strpos($html, 'action="'.route('auth.google.register').'"');
        $this->assertNotFalse($start);
        $before = substr($html, 0, (int) strrpos(substr($html, 0, $start), '<form'));
        $this->assertSame(substr_count($before, '<form'), substr_count($before, '</form>'), 'The Google form must not be nested.');

        $form = substr($html, $start, (int) strpos($html, '</form>', $start) - $start);
        $this->assertStringContainsString('name="_token"', $form);
        $this->assertMatchesRegularExpression('/<input[^>]*name="terms"[^>]*required/s', $form);
        $this->assertStringNotContainsString('name="email"', $form);
        $this->assertStringNotContainsString('marketing', $form);
    }
}
