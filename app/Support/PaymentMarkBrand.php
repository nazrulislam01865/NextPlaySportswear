<?php

namespace App\Support;

final class PaymentMarkBrand
{
    public static function resolve(string $name, string $provider, string $code): string
    {
        $labelIdentity = strtolower(trim($code.' '.$name));
        $providerIdentity = strtolower(trim($provider));
        return match (true) {
            str_contains($labelIdentity, 'paypal') => 'paypal',
            str_contains($labelIdentity, 'apple pay'), str_contains($labelIdentity, 'apple-pay') => 'applepay',
            str_contains($labelIdentity, 'google pay'), str_contains($labelIdentity, 'google-pay'), str_contains($labelIdentity, 'gpay') => 'googlepay',
            str_contains($labelIdentity, 'mastercard'), str_contains($labelIdentity, 'master card') => 'mastercard',
            str_contains($labelIdentity, 'visa') => 'visa',
            str_contains($labelIdentity, 'american express'), str_contains($labelIdentity, 'amex') => 'amex',
            str_contains($labelIdentity, 'stripe'), str_contains($providerIdentity, 'stripe') => 'stripe',
            str_contains($providerIdentity, 'paypal') => 'paypal',
            default => 'generic',
        };
    }
}
