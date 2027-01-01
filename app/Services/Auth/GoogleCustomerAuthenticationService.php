<?php

namespace App\Services\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Referrals\ReferralOfferService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Resolves a verified Google identity to exactly one eligible customer.
 *
 * Google's `sub` is the identity key. Email is used only to link an identity for
 * the first time, and only to a customer whose own email is already verified:
 * otherwise someone could pre-register another person's address and wait for
 * them to sign in with Google.
 */
final class GoogleCustomerAuthenticationService
{
    public function __construct(
        private readonly CustomerRegistrationService $registration,
        private readonly ReferralOfferService $referrals,
    ) {}

    /**
     * A newly registered customer is returned with `wasRecentlyCreated` set.
     *
     * @throws GoogleAuthenticationException
     */
    public function resolve(GoogleIdentity $identity, bool $mayRegister): User
    {
        $linked = $this->linkedCustomer($identity);
        if ($linked instanceof User) {
            return $linked;
        }

        try {
            $customer = DB::transaction(function () use ($identity, $mayRegister): User {
                $existing = User::query()->where('email', $identity->email)->lockForUpdate()->first();

                if (! $existing instanceof User && ! $mayRegister) {
                    throw GoogleAuthenticationException::noAccount();
                }

                $customer = $existing instanceof User
                    ? $this->ensureLinkable($existing, $identity)
                    : $this->registerCustomer($identity);

                $customer->socialAccounts()->create([
                    'provider' => SocialAccount::PROVIDER_GOOGLE,
                    'provider_user_id' => $identity->subject,
                ]);

                return $customer;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // A concurrent callback won. Continue only if it linked this same
            // identity; a customer linked to another Google account is refused.
            return $this->linkedCustomer($identity) ?? throw GoogleAuthenticationException::accountRejected();
        }

        Log::info($customer->wasRecentlyCreated
            ? 'google_oauth_customer_created'
            : 'google_oauth_existing_customer_linked');

        return $customer;
    }

    private function linkedCustomer(GoogleIdentity $identity): ?User
    {
        $account = SocialAccount::query()
            ->with('user')
            ->where('provider', SocialAccount::PROVIDER_GOOGLE)
            ->where('provider_user_id', $identity->subject)
            ->first();

        if (! $account instanceof SocialAccount) {
            return null;
        }

        $user = $account->user;

        if ($user instanceof User && $user->isCustomer()) {
            return $user;
        }

        throw $user?->role === 'customer'
            ? GoogleAuthenticationException::suspended()
            : GoogleAuthenticationException::accountRejected();
    }

    private function ensureLinkable(User $user, GoogleIdentity $identity): User
    {
        // Check the stored timestamp, not hasVerifiedEmail(), which is always true
        // while the verification feature is muted. Compare the address again
        // because MySQL collations also match accented look-alikes.
        if (
            ! $user->isCustomer()
            || $user->email_verified_at === null
            || ! hash_equals($identity->email, Str::lower(trim((string) $user->email)))
        ) {
            throw GoogleAuthenticationException::accountRejected();
        }

        return $user;
    }

    private function registerCustomer(GoogleIdentity $identity): User
    {
        $offer = $this->referrals->current();
        $referrerId = is_array($offer) ? (int) $offer['referrer_id'] : null;

        $customer = $this->registration->register([
            'name' => $identity->name,
            'email' => $identity->email,
            // Never shown to anyone. Password reset can replace it later.
            'password' => Str::random(64),
        ], $referrerId, referralCurrency: $offer['currency'] ?? null);

        if ($referrerId !== null) {
            $this->referrals->attachNewCustomer($customer);
        }

        $customer->forceFill(['email_verified_at' => now()])->saveQuietly();

        return $customer;
    }
}
