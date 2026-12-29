<?php

namespace App\Payments;

use App\Support\MarketContext;

/** Merchant-approved Stripe charge denominations; never a price conversion or payout setting. */
final class StripePresentmentCurrencies
{
    // Stripe's published supported card charge denominations, narrowed to the
    // existing application's two-decimal currency set. Availability still varies
    // by the merchant account, country, payment method and settlement settings.
    // The merchant must explicitly authorize a currency after verifying it.
    private const SUPPORTED = 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BMD BND BOB BRL BSD BWP BYN BZD CAD CDF CHF CNY COP CRC CVE CZK DKK DOP DZD EGP ETB EUR FJD FKP GBP GEL GIP GMD GTQ GYD HKD HNL HTG IDR ILS INR JMD KES KGS KHR KYD KZT LAK LBP LKR LRD LSL MAD MDL MKD MMK MNT MOP MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN QAR RON RSD RUB SAR SBD SCR SEK SGD SHP SLE SOS SRD SZL THB TJS TOP TRY TTD TZS UAH USD UYU UZS WST YER ZAR ZMW';


    /** @return list<string> */
    public static function allowed(): array
    {
        // Explicit configuration replaces, rather than augments, the older list.
        // Preserve existing deployments that have only the storefront or single-currency setting.
        $configured = trim((string) config('payments.gateways.stripe.presentment_currencies', ''));
        if ($configured === '') {
            $configured = trim((string) config('payments.gateways.stripe.storefront_currencies', ''));
        }
        if ($configured === '') {
            $configured = (string) config('payments.gateways.stripe.currency', 'USD');
        }

        $codes = array_map(static fn (string $code): string => strtoupper(trim($code)), explode(',', $configured));

        return array_values(array_unique(array_filter($codes, self::compatible(...))));
    }

    public static function accepts(string $currency): bool
    {
        return in_array(strtoupper(trim($currency)), self::allowed(), true);
    }

    private static function compatible(string $currency): bool
    {
        // The application persists two decimal places. Do not approximate amounts or apply
        // alternate provider precision. Special Stripe currency rules need separate validation
        // before enabling them; even merchant opt-in cannot bypass these format safeguards.
        // See https://docs.stripe.com/currencies#special-cases.
        return in_array($currency, explode(' ', self::SUPPORTED), true)
            && in_array($currency, MarketContext::supportedCurrencyCodes(), true)
            && ! in_array($currency, ['ISK', 'UGX', 'HUF', 'TWD'], true)
            && Money::fromMinor(1, $currency) === 0.01;
    }
}
