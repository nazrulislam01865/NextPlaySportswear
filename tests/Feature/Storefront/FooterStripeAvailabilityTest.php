<?php

namespace Tests\Feature\Storefront;

use App\Models\PaymentMethod;
use App\Services\Storefront\FooterPaymentMethodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FooterStripeAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const COUNTRY_NAMES = ['United Kingdom', 'United States', 'Canada', 'Australia', 'Germany', 'France'];

    public function test_visible_stripe_uses_one_existing_mark_and_selected_country_flags_on_shared_footer(): void
    {
        Http::fake();
        $stripe = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $stripe->update(['is_active' => true, 'show_in_footer' => true, 'footer_icon_path' => 'branding/stripe.svg', 'footer_icon_alt' => 'Custom Stripe logo']);
        PaymentMethod::query()->where('provider', 'paypal')->update(['is_active' => true, 'show_in_footer' => true]);
        PaymentMethod::query()->create(['name' => 'Additional Stripe', 'code' => 'stripe-alternate', 'provider' => 'stripe',
            'is_active' => true, 'show_in_footer' => true, 'sort_order' => 999]);
        foreach (['Visa', 'Apple Pay'] as $brand) {
            PaymentMethod::query()->create(['name' => $brand, 'code' => str($brand)->slug()->toString(), 'provider' => 'stripe',
                'is_active' => true, 'show_in_footer' => true, 'sort_order' => 100]);
        }
        app(FooterPaymentMethodService::class)->flush();
        foreach (['home', 'products.index', 'categories.index'] as $route) {
            $xpath = $this->footerXPath($route);
            $stripeBlock = '//footer//div[@data-stripe-footer-payment]';
            $this->assertEquals(1, $xpath->evaluate('count('.$stripeBlock.')'));
            $this->assertEquals(1, $xpath->evaluate('count('.$stripeBlock.'/span/img[@alt="Custom Stripe logo"])'));
            $this->assertEquals(1, $xpath->evaluate('count('.$stripeBlock.'//*[@data-stripe-availability]/ul/following-sibling::*[1][self::a and normalize-space(.)="See more" and @href="https://stripe.com/global" and @rel="noopener noreferrer"])'));
            $this->assertSame(self::COUNTRY_NAMES, collect($xpath->query($stripeBlock.'//*[@data-country-flag]'))->map(fn ($flag) => $flag->getAttribute('aria-label'))->all());
            $this->assertEquals(1, $xpath->evaluate('count(//footer//div[@aria-label="Payment information"]/span[@aria-label="PayPal"])'));
            foreach (['Visa', 'Apple Pay'] as $brand) {
                $this->assertEquals(1, $xpath->evaluate('count(//footer//div[@aria-label="Payment information"]/span[@aria-label="'.$brand.'"])'));
            }
            $this->assertEquals(0, $xpath->evaluate('count(//footer//span[@aria-label="Additional Stripe"])'));
        }
        Http::assertNothingSent();
    }

    public function test_canonical_stripe_mark_is_preferred_and_alternate_stripe_payment_brand_is_preserved(): void
    {
        Http::fake();
        foreach ([
            ['Visa', 'visa-preferred', 1],
            ['Stripe', 'stripe', 100],
            ['Stripe', 'stripe-alternate', 101],
        ] as [$name, $code, $order]) {
            PaymentMethod::query()->create(['name' => $name, 'code' => $code, 'provider' => 'stripe',
                'is_active' => true, 'show_in_footer' => true, 'sort_order' => $order]);
        }
        app(FooterPaymentMethodService::class)->flush();
        $xpath = $this->footerXPath('home');
        $this->assertEquals(1, $xpath->evaluate('count(//footer//*[@data-stripe-footer-payment]/span[@aria-label="Stripe"])'));
        $this->assertEquals(1, $xpath->evaluate('count(//footer//div[@aria-label="Payment information"]//span[@aria-label="Stripe"])'));
        $this->assertEquals(1, $xpath->evaluate('count(//footer//div[@aria-label="Payment information"]/span[@aria-label="Visa"])'));
        $this->assertEquals(6, $xpath->evaluate('count(//footer//*[@data-country-flag])'));
        Http::assertNothingSent();
    }

    public function test_hidden_or_inactive_stripe_never_displays_country_flags_and_other_methods_remain(): void
    {
        Http::fake();
        PaymentMethod::query()->where('provider', 'paypal')->update(['is_active' => true, 'show_in_footer' => true]);
        foreach ([[false, true], [true, false], [false, false]] as [$active, $visible]) {
            PaymentMethod::query()->where('provider', 'stripe')->update(['is_active' => $active, 'show_in_footer' => $visible]);
            app(FooterPaymentMethodService::class)->flush();
            $xpath = $this->footerXPath('home');
            $this->assertEquals(0, $xpath->evaluate('count(//footer//*[@data-stripe-footer-payment or @data-stripe-availability or @data-country-flag])'));
            $this->assertEquals(1, $xpath->evaluate('count(//footer//div[@aria-label="Payment information"]/span[@aria-label="PayPal"])'));
        }
        Http::assertNothingSent();
    }

    private function footerXPath(string $route): \DOMXPath
    {
        $response = $this->get(route($route))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML('<meta charset="utf-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }
}
