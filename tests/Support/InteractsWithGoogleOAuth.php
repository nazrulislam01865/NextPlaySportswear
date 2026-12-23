<?php

namespace Tests\Support;

use App\Services\Auth\GoogleAuthenticationFlow;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;

/**
 * Runs Socialite's real Google provider against a stubbed HTTP handler, so state
 * validation and claim mapping are exercised without contacting Google.
 */
trait InteractsWithGoogleOAuth
{
    protected const ACCESS_TOKEN = 'test-access-token-do-not-store';

    protected const REFRESH_TOKEN = 'test-refresh-token-do-not-store';

    protected const ID_TOKEN = 'test-id-token-do-not-store';

    protected const CODE = 'test-authorization-code';

    protected const SUBJECT = '108204268033311374519';

    /** @var array<int, array<string, mixed>> */
    protected array $googleRequests = [];

    /** @var array<int, string> */
    protected array $logged = [];

    protected function configureGoogle(): void
    {
        config()->set('services.google', [
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'redirect' => 'https://nextplay.test/auth/google/callback',
        ]);

        // Any request that a test did not expect fails instead of reaching Google.
        $this->fakeGoogleResponses([]);

        Event::listen(MessageLogged::class, function (MessageLogged $log): void {
            $this->logged[] = $log->message.' '.json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
    }

    /** @param array<int, mixed> $responses */
    protected function fakeGoogleResponses(array $responses): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->googleRequests));

        config()->set('services.google.guzzle', ['handler' => $stack]);
        Socialite::forgetDrivers();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function googleClaims(array $overrides = []): array
    {
        return [
            'sub' => self::SUBJECT,
            'name' => 'Casey Player',
            'email' => 'casey.player@example.com',
            'email_verified' => true,
            'picture' => 'https://lh3.googleusercontent.com/a/avatar',
            ...$overrides,
        ];
    }

    protected function startGoogleSignIn(array $query = []): TestResponse
    {
        Socialite::forgetDrivers();

        return $this->get(route('auth.google.redirect', $query));
    }

    protected function startGoogleRegistration(array $data = ['terms' => '1']): TestResponse
    {
        Socialite::forgetDrivers();

        return $this->post(route('auth.google.register'), $data);
    }

    /**
     * Return from Google with the state that is really stored in the session.
     *
     * @param  array<string, mixed>  $claims
     */
    protected function returnFromGoogle(array $claims = []): TestResponse
    {
        $this->fakeGoogleResponses([
            new Response(200, [], (string) json_encode([
                'access_token' => self::ACCESS_TOKEN,
                'refresh_token' => self::REFRESH_TOKEN,
                'id_token' => self::ID_TOKEN,
                'expires_in' => 3599,
                'scope' => 'openid email profile',
            ])),
            new Response(200, [], (string) json_encode($this->googleClaims($claims))),
        ]);

        return $this->googleCallback();
    }

    /** @param array<string, mixed> $query */
    protected function googleCallback(array $query = []): TestResponse
    {
        return $this->get(route('auth.google.callback', $query + [
            'code' => self::CODE,
            'state' => session('state'),
        ]));
    }

    /** The test client does not resend the session cookie, which flashed errors need. */
    protected function keepSession(): static
    {
        return $this->withCookie((string) config('session.cookie'), session()->getId());
    }

    protected function assertGoogleFlowCleared(): void
    {
        $this->assertNull(session(GoogleAuthenticationFlow::SESSION_KEY));
        $this->assertNull(session('state'));
    }
}
