<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerRememberMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_remember_me_restores_only_the_customer_with_a_fresh_session(): void
    {
        $customer = $this->customer();
        $cookieName = Auth::guard('web')->getRecallerName();
        $login = $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
            'remember' => '1',
        ])->assertRedirect(route('account.dashboard'))
            ->assertCookieNotExpired($cookieName);

        $cookie = $login->getCookie($cookieName, false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertGreaterThan(now()->addMinutes((int) config('session.lifetime'))->timestamp, $cookie->getExpiresTime());

        $this->resetRequestState();
        $this->call('GET', route('account.dashboard'), cookies: [$cookieName => $cookie->getValue()])
            ->assertOk()
            ->assertSessionHas(EnforceCustomerSessionVersion::SESSION_KEY, (int) $customer->auth_session_version);

        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertTrue(Auth::guard('web')->viaRemember());
        $this->assertGuest('admin');
    }

    public function test_unchecked_remember_me_signs_in_without_a_persistent_cookie(): void
    {
        $customer = $this->customer();
        $cookieName = Auth::guard('web')->getRecallerName();
        $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertRedirect(route('account.dashboard'))
            ->assertCookieMissing($cookieName);

        $this->assertAuthenticatedAs($customer, 'web');

        $this->resetRequestState();
        $this->get(route('account.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_sign_out_expires_the_remember_cookie_and_invalidates_it_server_side(): void
    {
        $customer = $this->customer();
        $cookieName = Auth::guard('web')->getRecallerName();
        $sessionName = config('session.cookie');
        $login = $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
            'remember' => '1',
        ])->assertRedirect(route('account.dashboard'))
            ->assertCookieNotExpired($cookieName);

        $remembered = $login->getCookie($cookieName, false)->getValue();
        $this->resetRequestState();

        $this->call('POST', route('logout'), cookies: [
            $sessionName => $login->getCookie($sessionName, false)->getValue(),
            $cookieName => $remembered,
        ])->assertRedirect(route('home'))
            ->assertCookieExpired($cookieName);
        $this->assertGuest('web');

        $this->resetRequestState();
        $this->call('GET', route('account.dashboard'), cookies: [$cookieName => $remembered])
            ->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_password_reset_invalidates_an_existing_remember_cookie(): void
    {
        Queue::fake();
        config()->set('transactional_email.delivery.mode', 'queue');
        config()->set('transactional_email.queue.enabled', true);
        config()->set('transactional_email.critical.password_reset_sync', false);

        $customer = $this->customer();
        $cookieName = Auth::guard('web')->getRecallerName();
        $login = $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
            'remember' => '1',
        ])->assertRedirect(route('account.dashboard'))
            ->assertCookieNotExpired($cookieName);

        $remembered = $login->getCookie($cookieName, false)->getValue();
        $this->resetRequestState();

        $this->post(route('password.store'), [
            'token' => Password::broker('users')->createToken($customer),
            'email' => $customer->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertRedirect(route('login'))
            ->assertSessionHasNoErrors();

        $this->resetRequestState();
        $this->call('GET', route('account.dashboard'), cookies: [$cookieName => $remembered])
            ->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    private function customer(): User
    {
        return User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'auth_session_version' => 3,
        ]);
    }

    private function resetRequestState(): void
    {
        // Laravel's feature test reuses the app instance. Discard only the
        // in-process state so the next request uses the supplied cookies.
        session()->flush();
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
    }
}
