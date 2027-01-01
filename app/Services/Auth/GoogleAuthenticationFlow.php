<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Session\Session;

/**
 * One-time, server-side record of why a visitor was sent to Google. The callback
 * trusts this instead of anything in its query string.
 */
final readonly class GoogleAuthenticationFlow
{
    public const SESSION_KEY = 'storefront.auth.google';

    public const LIFETIME_SECONDS = 600;

    private const LOGIN = 'login';

    private const REGISTER = 'register';

    private function __construct(public bool $mayRegister, public ?array $referralContext = null) {}

    /** Clearing any of the three values switches Google authentication off. */
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public static function startLogin(Session $session): void
    {
        $session->put(self::SESSION_KEY, ['intent' => self::LOGIN, 'started_at' => now()->getTimestamp()]);
    }

    /** Call only after the Terms and Privacy Policy acceptance was validated. */
    public static function startRegistration(Session $session, ?array $referralContext = null): void
    {
        $now = now()->getTimestamp();

        $session->put(self::SESSION_KEY, [
            'intent' => self::REGISTER,
            'started_at' => $now,
            'terms_accepted_at' => $now,
            ...($referralContext !== null ? ['referral_context' => $referralContext] : []),
        ]);
    }

    /** Consume the record. Returns null when it is missing, malformed or expired. */
    public static function pull(Session $session): ?self
    {
        $flow = $session->pull(self::SESSION_KEY);

        if (! is_array($flow) || ! self::isRecent($flow['started_at'] ?? null)) {
            return null;
        }

        return match ($flow['intent'] ?? null) {
            self::LOGIN => new self(mayRegister: false),
            self::REGISTER => self::isRecent($flow['terms_accepted_at'] ?? null) ? new self(mayRegister: true, referralContext: $flow['referral_context'] ?? null) : null,
            default => null,
        };
    }

    private static function isRecent(mixed $timestamp): bool
    {
        $age = is_int($timestamp) ? now()->getTimestamp() - $timestamp : -1;

        return $age >= 0 && $age <= self::LIFETIME_SECONDS;
    }
}
