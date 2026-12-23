<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * A Google sign-in that ended safely without authenticating anyone. The message
 * is shown to the visitor; the outcome is the only detail that is logged.
 */
final class GoogleAuthenticationException extends RuntimeException
{
    private function __construct(
        public readonly string $outcome,
        string $message,
        public readonly bool $suggestsRegistration = false,
    ) {
        parent::__construct($message);
    }

    public static function cancelled(): self
    {
        return new self('google_oauth_cancelled', 'Google sign-in was cancelled. You can try again or use email and password.');
    }

    public static function unavailable(): self
    {
        return new self('google_oauth_provider_error', 'Google sign-in is temporarily unavailable. Please try again or use email and password.');
    }

    public static function expired(): self
    {
        return new self('google_oauth_state_rejected', 'Your Google sign-in session expired. Please start again.');
    }

    public static function unverifiedEmail(): self
    {
        return new self('google_oauth_email_unverified', 'We couldn’t verify the email address from Google. Choose a Google account with a verified email or use email registration.');
    }

    public static function noAccount(): self
    {
        return new self(
            'google_oauth_account_not_found',
            'No eligible account was found for this sign-in. Create an account or use your existing email sign-in.',
            suggestsRegistration: true,
        );
    }

    /** Never says why, so admin, inactive and unverified matches look the same. */
    public static function accountRejected(): self
    {
        return new self('google_oauth_account_rejected', 'We couldn’t sign you in with this Google account. Use your email and password, reset your password, or contact support.');
    }

    /** Only for an already linked identity, whose owner has proved the account is theirs. */
    public static function suspended(): self
    {
        return new self('google_oauth_account_rejected', 'This customer account is currently suspended. Please contact support if you believe this is a mistake.');
    }
}
