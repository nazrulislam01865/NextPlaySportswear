<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\ShoppingCart;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\GoogleAuthenticationFlow;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithGoogleOAuth;
use Tests\TestCase;

/** Sign-in, account linking, provider failures and session handling. */
final class GoogleCustomerAuthenticationTest extends TestCase
{
    use InteractsWithGoogleOAuth;
    use RefreshDatabase;

    private const REJECTED = 'We couldn’t sign you in with this Google account. Use your email and password, reset your password, or contact support.';

    private const EXPIRED = 'Your Google sign-in session expired. Please start again.';

    private const UNAVAILABLE = 'Google sign-in is temporarily unavailable. Please try again or use email and password.';

    private const UNVERIFIED = 'We couldn’t verify the email address from Google. Choose a Google account with a verified email or use email registration.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureGoogle();
    }

    /** @param array<string, mixed> $attributes */
    private function customer(array $attributes = []): User
    {
        return User::factory()->create([
            'email' => 'casey.player@example.com',
            'role' => 'customer',
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function link(User $user, string $subject = self::SUBJECT): SocialAccount
    {
        return $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => $subject]);
    }

    public function test_sign_in_redirects_to_google_with_state_and_only_the_required_scopes(): void
    {
        $response = $this->startGoogleSignIn()->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('accounts.google.com', parse_url($location, PHP_URL_HOST));
        $this->assertSame('openid email profile', $query['scope']);
        $this->assertSame('https://nextplay.test/auth/google/callback', $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertNotEmpty($query['state']);
        $this->assertSame(session('state'), $query['state']);
        $this->assertArrayNotHasKey('access_type', $query);
        $this->assertStringNotContainsString('test-client-secret', $location);
        $this->assertSame([], $this->googleRequests);
    }

    public function test_linked_customer_is_signed_in_by_subject_without_changing_their_account(): void
    {
        $customer = $this->customer([
            'email' => 'local.address@example.com',
            'name' => 'Local Name',
            'marketing_consent' => true,
            'last_login_at' => null,
        ]);
        $this->link($customer);
        $before = $customer->fresh()->getAttributes();

        $this->startGoogleSignIn();
        $this->returnFromGoogle(['email' => 'changed.at.google@example.com', 'name' => 'Google Name'])
            ->assertRedirect(route('account.dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertGuest('admin');
        $after = $customer->fresh();
        $this->assertNotNull($after->last_login_at);
        $ignored = ['last_login_at' => null, 'updated_at' => null];
        $this->assertSame(array_diff_key($before, $ignored), array_diff_key($after->getAttributes(), $ignored));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 1);
        $this->assertGoogleFlowCleared();
    }

    public function test_verified_customer_is_linked_once_and_keeps_their_password_and_profile(): void
    {
        $customer = $this->customer(['name' => 'Local Name', 'password' => Hash::make('Password123!')]);
        Event::fake([Verified::class]);

        $this->startGoogleSignIn();
        $this->returnFromGoogle(['email' => ' Casey.Player@Example.com '])->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $customer->id, 'provider' => 'google', 'provider_user_id' => self::SUBJECT,
        ]);
        $this->assertSame('Local Name', $customer->fresh()->name);
        $this->assertTrue(Hash::check('Password123!', $customer->fresh()->password));
        Event::assertNotDispatched(Verified::class);

        auth('web')->logout();
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));
        $this->assertDatabaseCount('social_accounts', 1);
    }

    public function test_sign_in_never_creates_an_account(): void
    {
        $this->startGoogleSignIn();

        $this->returnFromGoogle()
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['google' => 'No eligible account was found for this sign-in. Create an account or use your existing email sign-in.']);

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertGoogleFlowCleared();
    }

    public function test_callback_query_cannot_turn_a_sign_in_into_a_registration(): void
    {
        $this->startGoogleSignIn();
        $this->fakeGoogleResponses([
            new Response(200, [], (string) json_encode(['access_token' => self::ACCESS_TOKEN])),
            new Response(200, [], (string) json_encode($this->googleClaims())),
        ]);

        $this->googleCallback(['intent' => 'register', 'terms' => '1', 'email' => 'x@example.com', 'redirect' => 'https://evil.example/'])
            ->assertRedirect(route('register'));

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function unlinkableAccounts(): array
    {
        return [
            'locally unverified customer' => [['email_verified_at' => null]],
            'suspended customer' => [['is_active' => false]],
            'administrator' => [['role' => 'admin']],
            'super administrator' => [['role' => 'super_admin']],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('unlinkableAccounts')]
    public function test_ineligible_email_match_is_never_linked_signed_in_or_duplicated(array $attributes): void
    {
        $user = $this->customer($attributes);
        $before = $user->fresh()->getAttributes();

        foreach (['login', 'register'] as $origin) {
            $origin === 'login' ? $this->startGoogleSignIn() : $this->startGoogleRegistration();

            // The same message for every reason, so nothing about the account leaks.
            $this->returnFromGoogle()
                ->assertRedirect(route($origin))
                ->assertSessionHasErrors(['google' => self::REJECTED]);

            $this->assertGuest('web');
            $this->assertGuest('admin');
        }

        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_linked_identity_is_refused_once_the_account_is_suspended_or_not_a_customer(): void
    {
        $user = $this->customer(['is_active' => false]);
        $this->link($user);

        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'This customer account is currently suspended. Please contact support if you believe this is a mistake.']);
        $this->assertGuest('web');
        $this->assertFalse($user->fresh()->is_active);

        $user->forceFill(['role' => 'admin', 'is_active' => true])->save();
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => self::REJECTED]);
        $this->assertGuest('web');
        $this->assertGuest('admin');
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_customer_linked_to_one_google_account_cannot_be_claimed_by_another(): void
    {
        $customer = $this->customer();
        $this->link($customer, 'original-subject');

        $this->startGoogleSignIn();
        $this->returnFromGoogle(['sub' => 'different-subject'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => self::REJECTED]);

        $this->assertGuest('web');
        $this->assertSame(['original-subject'], SocialAccount::query()->pluck('provider_user_id')->all());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function untrustedClaims(): array
    {
        return [
            'unverified email' => [['email_verified' => false], self::UNVERIFIED],
            'missing verified claim' => [['email_verified' => null], self::UNVERIFIED],
            'string verified claim' => [['email_verified' => 'true'], self::UNVERIFIED],
            'integer verified claim' => [['email_verified' => 1], self::UNVERIFIED],
            'missing email' => [['email' => null], self::UNVERIFIED],
            'invalid email' => [['email' => 'not-an-email'], self::UNVERIFIED],
            'missing subject' => [['sub' => null], self::UNAVAILABLE],
            'empty subject' => [['sub' => ''], self::UNAVAILABLE],
            'oversized subject' => [['sub' => '1111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111111'], self::UNAVAILABLE],
        ];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('untrustedClaims')]
    public function test_untrusted_claims_are_rejected_before_any_account_is_touched(array $claims, string $message): void
    {
        $this->customer();

        foreach (['login', 'register'] as $origin) {
            $origin === 'login' ? $this->startGoogleSignIn() : $this->startGoogleRegistration();
            $this->returnFromGoogle($claims)
                ->assertRedirect(route($origin))
                ->assertSessionHasErrors(['google' => $message]);
            $this->assertGuest('web');
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertGoogleFlowCleared();
    }

    public function test_callback_rejects_a_mismatched_or_missing_state_without_calling_google(): void
    {
        $this->link($this->customer());

        foreach (['forged-state', ''] as $state) {
            $this->startGoogleSignIn();
            $this->fakeGoogleResponses([]);
            $this->googleCallback(['state' => $state])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['google' => self::EXPIRED]);
            $this->assertGuest('web');
            $this->assertGoogleFlowCleared();
        }

        $this->assertSame([], $this->googleRequests);
    }

    public function test_callback_rejects_a_missing_reused_or_expired_intent(): void
    {
        $this->link($this->customer());

        // Missing: a valid state alone is not enough.
        $this->startGoogleSignIn();
        session()->forget(GoogleAuthenticationFlow::SESSION_KEY);
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors(['google' => self::EXPIRED]);

        // Expired.
        $this->startGoogleSignIn();
        $this->travel(GoogleAuthenticationFlow::LIFETIME_SECONDS + 1)->seconds();
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors(['google' => self::EXPIRED]);
        $this->assertGuest('web');
        $this->assertSame([], $this->googleRequests);

        // Reused after a successful sign-in.
        $this->startGoogleSignIn();
        $state = session('state');
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));
        auth('web')->logout();
        $this->googleCallback(['state' => $state])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => self::EXPIRED]);
        $this->assertGuest('web');
    }

    public function test_cancelling_at_google_returns_to_the_page_the_visitor_came_from(): void
    {
        foreach (['login', 'register'] as $origin) {
            $origin === 'login' ? $this->startGoogleSignIn() : $this->startGoogleRegistration();
            $this->googleCallback(['error' => 'access_denied', 'code' => null])
                ->assertRedirect(route($origin))
                ->assertSessionHasErrors(['google' => 'Google sign-in was cancelled. You can try again or use email and password.']);
            $this->assertGuest('web');
            $this->assertGoogleFlowCleared();
        }

        $this->keepSession()->get(route('register'))->assertOk()->assertSee('Google sign-in was cancelled.');
    }

    public function test_provider_failures_show_a_safe_message_and_log_no_sensitive_detail(): void
    {
        $leak = 'code='.self::CODE.' token='.self::ACCESS_TOKEN;
        $failures = [
            [new ConnectException($leak, new Request('POST', 'https://www.googleapis.com/oauth2/v4/token'))],
            [new Response(400, [], $leak)],
            [new Response(200, [], 'not json')],
            [new Response(200, [], (string) json_encode(['access_token' => self::ACCESS_TOKEN])), new Response(503, [], $leak)],
        ];

        foreach ($failures as $responses) {
            $this->startGoogleSignIn();
            $this->fakeGoogleResponses($responses);
            $this->googleCallback()->assertRedirect(route('login'))
                ->assertSessionHasErrors(['google' => self::UNAVAILABLE]);
            $this->assertGuest('web');
            $this->assertGoogleFlowCleared();
        }

        $this->startGoogleSignIn();
        $this->googleCallback(['error' => 'server_error'])->assertSessionHasErrors(['google' => self::UNAVAILABLE]);

        $this->assertNothingSensitiveWasLogged();
        $this->assertNotEmpty($this->logged);
    }

    public function test_database_failure_is_safe_and_does_not_log_the_identity(): void
    {
        $this->startGoogleSignIn();
        Schema::drop('social_accounts');

        $this->returnFromGoogle()->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => self::UNAVAILABLE]);

        $this->assertGuest('web');
        $this->assertNothingSensitiveWasLogged();
    }

    public function test_missing_configuration_hides_the_buttons_and_fails_safely(): void
    {
        config()->set('services.google.client_secret', null);

        $this->get(route('login'))->assertOk()->assertDontSee('/auth/google', false);
        $this->get(route('register'))->assertOk()->assertDontSee('/auth/google', false);

        $this->startGoogleSignIn()->assertRedirect(route('login'))->assertSessionHasErrors(['google' => self::UNAVAILABLE]);
        $this->startGoogleRegistration()->assertRedirect(route('register'))->assertSessionHasErrors(['google' => self::UNAVAILABLE]);
        $this->assertGoogleFlowCleared();
        $this->assertStringNotContainsString('GOOGLE_', (string) session('errors'));
    }

    public function test_session_id_rotates_and_is_bound_to_the_customer_session_version(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['auth_session_version' => 7])->save();
        $this->link($customer);

        $this->startGoogleSignIn();
        $before = session()->getId();
        $this->keepSession();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));

        $this->assertNotSame($before, session()->getId());
        $this->assertSame(7, session(EnforceCustomerSessionVersion::SESSION_KEY));
        $this->get(route('account.dashboard'))->assertOk();

        // A password reset elsewhere still ends a Google-created session.
        $customer->forceFill(['auth_session_version' => 8])->save();
        auth('web')->forgetUser();
        $this->get(route('account.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_safe_destination_survives_the_round_trip(): void
    {
        $this->link($this->customer());

        $this->startGoogleSignIn(['redirect' => '/products?sport=football']);
        $this->returnFromGoogle()->assertRedirect(url('/products?sport=football'));
    }

    /** @return array<string, array{string}> */
    public static function unsafeDestinations(): array
    {
        return [
            'external' => ['https://evil.example/account'],
            'protocol relative' => ['//evil.example/account'],
            'admin' => ['/admin/orders'],
            'auth page' => ['/login'],
            'google start route' => ['/auth/google/redirect'],
        ];
    }

    #[DataProvider('unsafeDestinations')]
    public function test_unsafe_destinations_are_ignored(string $destination): void
    {
        $this->link($this->customer());

        $this->startGoogleSignIn(['redirect' => $destination]);
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));
    }

    public function test_normal_web_login_event_fires_and_runs_the_cart_claim_listener(): void
    {
        $customer = $this->customer();
        $this->link($customer);
        $cart = ShoppingCart::query()->create([
            'user_id' => $customer->id, 'session_id' => 'another-device', 'status' => 'active', 'currency' => 'GBP',
        ]);
        $logins = [];
        Event::listen(Login::class, function (Login $event) use (&$logins, $customer): void {
            $logins[] = [$event->guard, $event->user->is($customer), $event->remember];
        });

        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));

        $this->assertSame([['web', true, false]], $logins);
        $this->assertNotSame('another-device', $cart->fresh()->session_id);
    }

    public function test_admin_session_is_untouched_by_a_customer_google_sign_in(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $customer = $this->customer();
        $this->link($customer);
        auth('admin')->login($admin);

        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_routes_stay_inside_the_guest_customer_boundary(): void
    {
        foreach (['redirect', 'register', 'callback'] as $name) {
            $middleware = app('router')->getRoutes()->getByName('auth.google.'.$name)->gatherMiddleware();
            foreach (['web', 'guest:web', 'not.admin', 'throttle:google-auth'] as $expected) {
                $this->assertContains($expected, $middleware);
            }
        }

        $this->actingAs($this->customer(), 'web')
            ->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) User::query()->value('auth_session_version')]);
        $this->startGoogleSignIn()->assertRedirect();
        $this->assertNull(session(GoogleAuthenticationFlow::SESSION_KEY));
    }

    public function test_starts_are_throttled_with_a_friendly_message(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->startGoogleSignIn();
        }

        $this->startGoogleSignIn()->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'Too many Google sign-in attempts. Please wait a moment before trying again.']);
        // Separate buckets: registering is still possible.
        $this->startGoogleRegistration()->assertOk();
    }

    public function test_google_endpoints_are_private_and_the_callback_url_is_not_remembered(): void
    {
        $this->get(route('login'));
        $response = $this->startGoogleSignIn();
        $this->assertPrivate($response);

        $callback = $this->googleCallback(['error' => 'access_denied']);
        $this->assertPrivate($callback);
        $this->assertStringNotContainsString('callback', (string) session()->previousUrl());
        $this->assertStringNotContainsString(self::CODE, (string) json_encode(session()->all()));
    }

    public function test_no_token_or_profile_data_is_stored_or_logged(): void
    {
        $this->customer();
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertRedirect(route('account.dashboard'));

        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'provider', 'provider_user_id', 'created_at', 'updated_at'],
            Schema::getColumnListing('social_accounts'),
        );

        $stored = json_encode([
            DB::table('users')->get(), DB::table('social_accounts')->get(), session()->all(),
        ], JSON_THROW_ON_ERROR);
        foreach ([self::ACCESS_TOKEN, self::REFRESH_TOKEN, self::ID_TOKEN, self::CODE, 'googleusercontent'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
        $this->assertNothingSensitiveWasLogged();
    }

    public function test_database_enforces_one_identity_per_customer_and_one_customer_per_identity(): void
    {
        $first = $this->customer();
        $second = $this->customer(['email' => 'second@example.com']);
        $this->link($first, 'Subject-A');

        foreach ([[$second, 'Subject-A'], [$first, 'Subject-B']] as [$user, $subject]) {
            try {
                DB::transaction(fn () => $this->link($user, $subject));
                $this->fail('A duplicate identity mapping was accepted.');
            } catch (UniqueConstraintViolationException) {
                $this->assertDatabaseCount('social_accounts', 1);
            }
        }

        // Subjects are opaque and case-sensitive.
        $this->link($second, 'subject-a');
        $this->startGoogleSignIn();
        $this->returnFromGoogle(['sub' => 'subject-a']);
        $this->assertAuthenticatedAs($second, 'web');

        auth('web')->logout();
        $second->delete();
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'subject-a']);
    }

    private function assertPrivate(TestResponse $response): void
    {
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    private function assertNothingSensitiveWasLogged(): void
    {
        $log = implode("\n", $this->logged);
        foreach ([
            self::ACCESS_TOKEN, self::REFRESH_TOKEN, self::ID_TOKEN, self::CODE, self::SUBJECT,
            'casey.player', 'test-client-secret',
        ] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $log);
        }
    }
}
