<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\Auth\GoogleRegistrationStartRequest;
use App\Models\User;
use App\Services\Auth\GoogleAuthenticationException;
use App\Services\Auth\GoogleAuthenticationFlow;
use App\Services\Auth\GoogleCustomerAuthenticationService;
use App\Services\Auth\GoogleIdentity;
use App\Support\StorefrontRedirect;
use App\Services\Referrals\ReferralOfferService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

class GoogleAuthenticationController extends Controller
{
    /** Sign-in only: this intent can never create an account. */
    public function redirect(Request $request): RedirectResponse
    {
        try {
            $url = $this->authorizationUrl();
        } catch (GoogleAuthenticationException $exception) {
            return $this->failed($exception, 'login');
        }

        StorefrontRedirect::capture($request);
        GoogleAuthenticationFlow::startLogin($request->session());

        return redirect()->away($url);
    }

    public function register(GoogleRegistrationStartRequest $request): RedirectResponse|Response
    {
        try {
            $url = $this->authorizationUrl();
        } catch (GoogleAuthenticationException $exception) {
            return $this->failed($exception, 'register');
        }

        StorefrontRedirect::capture($request);
        GoogleAuthenticationFlow::startRegistration($request->session(), $this->referralContext());

        // The production CSP is form-action 'self', which browsers also apply to
        // redirects that follow a form submission. Leave through a page instead
        // of a 302, so the policy does not have to allow another origin.
        return response()->view('storefront.auth.google-continue', ['url' => $url]);
    }

    public function callback(Request $request, GoogleCustomerAuthenticationService $google): RedirectResponse
    {
        // StartSession skips prefetches when it records the previous URL. Without
        // this, the authorization code would be kept in the session and could be
        // rendered by any page that links to url()->previous().
        $request->headers->set('Purpose', 'prefetch');

        $flow = GoogleAuthenticationFlow::pull($request->session());

        try {
            $identity = GoogleIdentity::fromSocialite($this->googleUser($request, $flow));
            if ($flow->mayRegister && $flow->referralContext !== $this->referralContext()) {
                throw ValidationException::withMessages(['referral' => 'Your referral or shopping region changed. Start registration again in the intended region.']);
            }
            $customer = $google->resolve($identity, $flow->mayRegister);
        } catch (GoogleAuthenticationException $exception) {
            return $this->failed($exception, $flow?->mayRegister ? 'register' : 'login');
        } catch (QueryException $exception) {
            // Its message contains the email address and Google subject.
            return $this->failed($this->unavailable($exception), $flow?->mayRegister ? 'register' : 'login');
        } catch (ValidationException $exception) {
            // The referrer became unavailable while the visitor was at Google.
            return redirect()->route('register')->withErrors(['google' => $exception->getMessage()]);
        } finally {
            // Socialite consumes its state only when it reaches the check.
            $request->session()->forget('state');
        }

        return $this->signIn($request, $customer);
    }

    /** Bind this registration attempt to the offer the customer saw before leaving for Google. */
    private function referralContext(): ?array
    {
        $offer = app(ReferralOfferService::class)->current();
        return $offer ? [(int) $offer['referrer_id'], $offer['currency']] : null;
    }

    private function signIn(Request $request, User $customer): RedirectResponse
    {
        Auth::guard('web')->login($customer);
        Auth::shouldUse('web');
        $request->session()->regenerate();
        $customer->forceFill(['last_login_at' => now()])->saveQuietly();

        if (! $customer->wasRecentlyCreated) {
            return redirect()
                ->to(StorefrontRedirect::intended($request, route('account.dashboard')))
                ->with('status', 'Welcome back. You are signed in securely.');
        }

        event(new Verified($customer));

        $referred = $customer->referred_by_user_id !== null;

        return redirect()
            ->to(StorefrontRedirect::intended($request, route($referred ? 'products.index' : 'account.dashboard')))
            ->with('status', $referred
                ? 'Your account is verified and your referral offer remains linked to this visit.'
                : 'Your account was created successfully. Welcome to NextPlay!');
    }

    /**
     * @throws GoogleAuthenticationException
     */
    private function authorizationUrl(): string
    {
        if (! GoogleAuthenticationFlow::enabled()) {
            throw GoogleAuthenticationException::unavailable();
        }

        try {
            return Socialite::driver('google')
                ->setScopes(['openid', 'email', 'profile'])
                ->with(['prompt' => 'select_account'])
                ->redirect()
                ->getTargetUrl();
        } catch (Throwable $exception) {
            throw $this->unavailable($exception);
        }
    }

    /**
     * @throws GoogleAuthenticationException
     */
    private function googleUser(Request $request, ?GoogleAuthenticationFlow $flow): SocialiteUser
    {
        if ($flow === null) {
            throw GoogleAuthenticationException::expired();
        }

        if ($request->query('error') === 'access_denied') {
            throw GoogleAuthenticationException::cancelled();
        }

        if ($request->has('error') || ! GoogleAuthenticationFlow::enabled()) {
            throw GoogleAuthenticationException::unavailable();
        }

        try {
            return Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            throw GoogleAuthenticationException::expired();
        } catch (Throwable $exception) {
            throw $this->unavailable($exception);
        }
    }

    /** Exception messages can carry codes, tokens or personal data, so they are never logged. */
    private function unavailable(Throwable $exception): GoogleAuthenticationException
    {
        Log::warning('google_oauth_exception', ['exception' => $exception::class, 'code' => $exception->getCode()]);

        return GoogleAuthenticationException::unavailable();
    }

    private function failed(GoogleAuthenticationException $exception, string $route): RedirectResponse
    {
        Log::info($exception->outcome);

        return redirect()
            ->route($exception->suggestsRegistration ? 'register' : $route)
            ->withErrors(['google' => $exception->getMessage()]);
    }
}
