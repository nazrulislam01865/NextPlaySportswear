<?php

namespace App\Payments;

use App\Support\MarketContext;

/** New storefront collection requires both a configured market and provider presentment approval. */
final class StorefrontPaymentCurrencies
{
    public static function stripeAccepts(string $currency): bool
    {
        $currency = strtoupper(trim($currency));

        return StripePresentmentCurrencies::accepts($currency)
            && isset(MarketContext::markets()[$currency]);
    }
}
