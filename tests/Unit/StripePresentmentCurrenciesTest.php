<?php

namespace Tests\Unit;

use App\Payments\StripePresentmentCurrencies;
use App\Payments\StorefrontPaymentCurrencies;
use Tests\TestCase;

final class StripePresentmentCurrenciesTest extends TestCase
{
    public function test_explicit_shared_setting_replaces_legacy_lists_and_normalizes_codes(): void
    {
        config([
            'payments.gateways.stripe.currency' => 'AUD',
            'payments.gateways.stripe.storefront_currencies' => 'EUR,CAD',
            'payments.gateways.stripe.presentment_currencies' => ' gbp, USD, gBp , ',
        ]);

        self::assertSame(['GBP', 'USD'], StripePresentmentCurrencies::allowed());
        self::assertTrue(StripePresentmentCurrencies::accepts('gbp'));
        self::assertTrue(StripePresentmentCurrencies::accepts('USD'));
        self::assertFalse(StripePresentmentCurrencies::accepts('EUR'));
        self::assertFalse(StripePresentmentCurrencies::accepts('AUD'));
        self::assertTrue(StorefrontPaymentCurrencies::stripeAccepts('GBP'));
        self::assertTrue(StorefrontPaymentCurrencies::stripeAccepts('USD'));
    }

    public function test_legacy_settings_keep_current_authorization_when_new_setting_is_empty(): void
    {
        config([
            'payments.gateways.stripe.currency' => 'AUD',
            'payments.gateways.stripe.storefront_currencies' => ' EUR,GBP ',
            'payments.gateways.stripe.presentment_currencies' => '',
        ]);

        self::assertSame(['EUR', 'GBP'], StripePresentmentCurrencies::allowed());
        config(['payments.gateways.stripe.storefront_currencies' => '']);
        self::assertSame(['AUD'], StripePresentmentCurrencies::allowed());
    }

    public function test_invalid_explicit_provider_and_unsupported_precision_codes_do_not_fall_back(): void
    {
        config([
            'payments.gateways.stripe.currency' => 'USD',
            'payments.gateways.stripe.storefront_currencies' => 'GBP',
            'payments.gateways.stripe.presentment_currencies' => 'ISK,UGX,HUF,TWD,JPY,KWD,MGA,ZZZ,CUP,IRR',
        ]);
        self::assertSame([], StripePresentmentCurrencies::allowed());
        self::assertFalse(StripePresentmentCurrencies::accepts('USD'));
        self::assertFalse(StripePresentmentCurrencies::accepts('GBP'));
        config(['payments.gateways.stripe.presentment_currencies' => 'gbp,ISK,USD,CAD']);
        self::assertSame(['GBP', 'USD', 'CAD'], StripePresentmentCurrencies::allowed());
    }
}
