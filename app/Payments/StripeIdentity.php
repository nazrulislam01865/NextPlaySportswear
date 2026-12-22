<?php

namespace App\Payments;

final class StripeIdentity
{
    public static function apiMode(): ?string
    {
        $key = config('payments.gateways.stripe.secret_key');

        return is_string($key) && preg_match('/^(?:sk|rk)_(test|live)_[A-Za-z0-9_]+$/D', $key, $matches)
            ? $matches[1]
            : null;
    }

    public static function hasSigningSecret(): bool
    {
        $secret = config('payments.gateways.stripe.webhook_secret');

        return is_string($secret) && preg_match('/^whsec_[A-Za-z0-9_]+$/D', $secret) === 1;
    }

    public static function matchesMode(mixed $live): bool
    {
        $mode = self::apiMode();

        return is_bool($live) && $mode !== null && $live === ($mode === 'live');
    }

    public static function validSessionId(mixed $id): bool
    {
        $mode = self::apiMode();

        return $mode !== null && is_string($id)
            && preg_match('/^cs_'.$mode.'_[A-Za-z0-9_]{3,180}$/D', $id) === 1;
    }

    public static function validCheckoutHost(mixed $host): bool
    {
        return is_string($host) && strlen($host) <= 253
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/Di', $host) === 1;
    }

    public static function validCheckoutUrl(mixed $url): bool
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }

        $allowed = config('payments.gateways.stripe.checkout_host', 'checkout.stripe.com');
        $parts = parse_url($url);

        return self::validCheckoutHost($allowed) && is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === strtolower($allowed)
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && (! isset($parts['port']) || $parts['port'] === 443);
    }
}
