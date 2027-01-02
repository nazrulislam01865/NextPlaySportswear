<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CountryCallingCode;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Storefront\AddressGeography;
use App\Support\MarketContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RegionalCheckoutAddressTest extends TestCase
{
    use RefreshDatabase;

    public static function markets(): array
    {
        return [
            'UK customer with US address on file' => ['GBP', 'GB', 'United Kingdom', '+44', '+442079460000', 'United States', '+12025550123'],
            'US customer with UK address on file' => ['USD', 'US', 'United States', '+1', '+12025550123', 'United Kingdom', '+442079460000'],
        ];
    }

    #[DataProvider('markets')]
    public function test_only_regional_addresses_and_phones_are_offered_and_old_records_are_untouched(
        string $currency, string $iso, string $country, string $dial, string $phone, string $foreign, string $foreignPhone
    ): void {
        Bus::fake();
        Mail::fake();
        Http::preventStrayRequests();
        config(['storefront.checkout_enabled' => true, 'flowtrack.enabled' => false]);
        $this->configureStorefrontDefaultFixture($currency);
        $user = User::factory()->create(['role' => 'customer', 'name' => 'Test Shopper', 'is_active' => true, 'phone' => $foreignPhone]);
        $this->actingAs($user)->withSession([MarketContext::SESSION_KEY => $currency, EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
        $product = Product::query()->create([
            'name' => 'Region test', 'slug' => 'region-test', 'sku' => 'QA-REGION-TEST', 'status' => 'active', 'is_active' => true,
            'currency' => $currency, 'base_price' => 20, 'minimum_quantity' => 1, 'published_at' => now()->subDay(),
            'is_customizable' => false, 'track_inventory' => false, 'product_profile' => 'bag', 'jersey_roster_enabled' => false,
            'production_methods_enabled' => false, 'artwork_upload_enabled' => false, 'shipping_methods_enabled' => true,
            'price_table_headers' => ['Quantity', 'Product price', 'Normal shipping'], 'price_table_rows' => [['1+', '20', '1']],
            'price_table_highlight_column' => 1,
        ]);
        $product->shippingMethods()->create(['name' => 'Normal shipping', 'code' => 'normal', 'charge_type' => 'price_table', 'price_adjustment' => 0,
            'minimum_days' => 1, 'maximum_days' => 4, 'is_default' => true, 'is_active' => true]);
        $this->post(route('cart.items.store'), ['product_slug' => $product->slug, 'quantity' => 1, 'market_currency' => $currency,
            'configuration_json' => '{"shipping_method":"normal"}'])->assertSessionHasNoErrors();

        $base = ['type' => 'both', 'first_name' => 'Test', 'last_name' => 'Shopper', 'city' => 'Test City', 'postal_code' => '12345', 'email' => $user->email];
        $legacyCountry = $iso === 'GB' ? 'UK' : 'USA';
        $local = $user->customerAddresses()->create($base + ['address_line_1' => '1 LOCAL ROAD', 'country' => $legacyCountry, 'phone' => $phone]);
        $wrongPhone = $user->customerAddresses()->create($base + ['address_line_1' => '3 BAD PHONE ROAD', 'country' => $country, 'phone' => $foreignPhone]);
        $old = $user->customerAddresses()->create($base + ['address_line_1' => '2 FOREIGN ROAD', 'country' => $foreign, 'phone' => $foreignPhone, 'is_default' => true]);
        $marker = ['market_currency' => $currency];

        $info = $this->get(route('checkout.information'))->assertOk()->getContent();
        $this->assertOnlyOption($info, 'checkout-phone-local-country-code', 'data-dial', $dial);
        $this->assertSame('', $this->xpath($info)->evaluate('string(//input[@id="checkout-phone-local"]/@value)'));
        $this->post(route('checkout.information.store'), $marker + ['contact_choice' => 'saved'])
            ->assertSessionHasErrors('contact_choice');
        // Even two countries sharing +1 are distinct when the user sends an explicit country ID.
        $otherCode = CountryCallingCode::where('iso_code', $iso === 'US' ? 'CA' : 'US')->sole();
        $this->post(route('checkout.information.store'), $marker + ['contact_choice' => 'saved',
            'phone_country_code_id' => $otherCode->id, 'phone_national' => '2025550123'])
            ->assertSessionHasErrors('phone');

        $checkout = app(CheckoutService::class);
        $checkout->storeInformation(['email' => $user->email, 'phone' => $phone, 'first_name' => 'Test', 'last_name' => 'Shopper', 'shipment_plan' => 'together'], $user);
        $shipping = $this->get(route('checkout.shipping-address'))->assertOk()->assertDontSee('2 FOREIGN ROAD')->assertDontSee('3 BAD PHONE ROAD')->assertSee('1 LOCAL ROAD')->getContent();
        $this->assertOnlyOption($shipping, 'shipment-0-country', 'value', $country);
        $this->assertOnlyOption($shipping, 'shipment-0-phone-country-code', 'data-dial', $dial);
        $this->post(route('checkout.shipping-address.store'), $marker + ['address_choice' => 'saved:'.$old->id])
            ->assertSessionHasErrors('saved_address_id');
        $this->post(route('checkout.shipping-address.store'), $marker + ['address_choice' => 'saved:'.$wrongPhone->id])
            ->assertSessionHasErrors('saved_address_id');
        $this->post(route('checkout.billing-address.store'), $marker + ['address_choice' => 'saved:'.$old->id, 'same_as_shipping' => 0])
            ->assertSessionHasErrors('saved_address_id');
        $this->post(route('checkout.shipping-address.store'), $marker + ['address_choice' => 'saved:'.$local->id, 'shipments' => [[
            'country' => $foreign, 'phone' => $foreignPhone,
        ]]])->assertSessionHasErrors(['shipments.0.country', 'shipments.0.phone']);
        $this->post(route('checkout.shipping-address.store'), $marker + ['address_choice' => 'saved:'.$local->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('checkout.review'));
        $review = $this->get(route('checkout.review'))->assertOk()->assertDontSee('2 FOREIGN ROAD')->getContent();
        $this->assertOnlyOption($review, 'billing_country', 'value', $country);
        $this->withSession(['_old_input' => $marker + ['billing_country' => $foreign,
            'billing_same_as_shipping' => '0', 'billing_address_line_1' => 'STALE BILLING STREET']]);
        $this->get(route('checkout.review'))->assertOk()->assertDontSee('STALE BILLING STREET');
        $this->post(route('checkout.remote-area-status'), $marker + ['country' => $foreign, 'postal_code' => '12345'])
            ->assertSessionHasErrors('country');

        $this->post(route('checkout.place-order.submit'), $marker + ['billing_same_as_shipping' => '0', 'billing_country' => $foreign])
            ->assertSessionHasErrors('billing_country');
        $this->post(route('checkout.referral.store'), $marker + ['country' => $foreign, 'billing_country' => $foreign, 'phone' => $foreignPhone,
            'billing_same_as_shipping' => '0'])->assertSessionHasErrors(['country', 'billing_country', 'phone']);

        // A stale, already-stored address is never relabelled as the current market when the page reloads.
        $state = $checkout->state();
        $state['shipping_address']['shipments'][0]['address']['country'] = $foreign;
        $this->withSession([CheckoutService::sessionKey() => $state]);
        $this->get(route('checkout.review'))->assertRedirect(route('checkout.shipping-address'));
        self::assertSame($foreignPhone, $user->fresh()->phone);
        self::assertSame($foreign, $old->fresh()->country);
        self::assertSame('2 FOREIGN ROAD', $old->fresh()->address_line_1);
        self::assertTrue($old->fresh()->is_default);
        self::assertSame($legacyCountry, $local->fresh()->country);
        $this->assertDatabaseCount('customer_addresses', 3);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_disabled_us_master_does_not_open_all_countries_or_relax_phone_validation(): void
    {
        $this->configureStorefrontDefaultFixture('USD');
        CountryCallingCode::where('iso_code', 'US')->update(['is_active' => false]);
        $geo = new AddressGeography();
        self::assertTrue($geo->checkoutCountries()->isEmpty());
        self::assertTrue($geo->checkoutCountries(delivery: false)->isEmpty());
        self::assertFalse($geo->allowsCheckoutCountry('United States'));
        self::assertFalse($geo->allowsCheckoutPhone('+12025550123'));
        self::assertTrue($geo->countries()->contains('iso_code', 'GB')); // Account/non-checkout list is unchanged.
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML($html);
        return new DOMXPath($dom);
    }

    private function assertOnlyOption(string $html, string $id, string $attribute, string $value): void
    {
        $options = $this->xpath($html)->query('//select[@id="'.$id.'"]/option');
        self::assertCount(1, $options, $id);
        self::assertSame($value, $options->item(0)->getAttribute($attribute));
        self::assertTrue($options->item(0)->hasAttribute('selected'));
    }
}
