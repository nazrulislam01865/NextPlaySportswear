<?php

namespace App\Services\Auth;

use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

/** The validated Google claims NextPlay is willing to act on. */
final readonly class GoogleIdentity
{
    private function __construct(
        public string $subject,
        public string $email,
        public string $name,
    ) {}

    /**
     * @throws GoogleAuthenticationException
     */
    public static function fromSocialite(SocialiteUser $user): self
    {
        $subject = $user->getId();

        // Google documents `sub` as at most 255 case-sensitive ASCII characters.
        if (! is_string($subject) || preg_match('/\A[\x21-\x7E]{1,255}\z/', $subject) !== 1) {
            throw GoogleAuthenticationException::unavailable();
        }

        $email = $user->getEmail();
        $email = is_string($email) ? Str::lower(trim($email)) : '';

        // Only the raw boolean claim counts as proof; "true" and 1 do not.
        if (
            ($user->getRaw()['email_verified'] ?? null) !== true
            || strlen($email) > 255
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw GoogleAuthenticationException::unverifiedEmail();
        }

        return new self($subject, $email, self::displayName($user->getName(), $email));
    }

    private static function displayName(mixed $name, string $email): string
    {
        $name = is_string($name) ? (string) preg_replace('/\p{C}+/u', ' ', $name) : '';
        $name = Str::substr(Str::squish(strip_tags($name)), 0, 120);

        return Str::length($name) >= 2 ? $name : Str::substr(Str::before($email, '@'), 0, 120);
    }
}
