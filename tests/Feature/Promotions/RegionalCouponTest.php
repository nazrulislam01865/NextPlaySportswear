<?php

namespace Tests\Feature\Promotions;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Services\Discounts\CouponService;
use App\Support\AdminRbac;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class RegionalCouponTest extends TestCase
{
    use RefreshDatabase;

    private function enterAdmin(): void
    {
        AdminRbac::syncDefaults(true);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
    }

    private function input(): array
    {
        return ['name' => 'Team invitation', 'code' => 'TEAMTEST', 'is_active' => 1,
            'discount_type' => 'percentage', 'usage_limit' => 2,
            'market_terms' => [
                'GBP' => ['enabled' => '1', 'discount_value' => '20', 'minimum_subtotal' => '30', 'maximum_discount' => '9.99'],
                'USD' => ['enabled' => '1', 'discount_value' => '15', 'minimum_subtotal' => '60.50', 'maximum_discount' => '12.65'],
            ]];
    }

    public function test_admin_edit_stores_independent_values_and_enforces_thresholds_caps_and_disabled_markets(): void
    {
        $this->enterAdmin();
        $this->get(route('admin.coupons.create'))->assertOk()->assertSee('market_terms[GBP][discount_value]', false)->assertSee('market_terms[USD][maximum_discount]', false);
        $this->post(route('admin.coupons.store'), $this->input())->assertSessionHasNoErrors();
        $coupon = Coupon::whereCode('TEAMTEST')->firstOrFail();
        $this->assertSame('15.00', $coupon->discount_value);
        $this->assertSame('20.00', $coupon->marketRules()['GBP']['discount_value']);
        $this->get(route('admin.coupons.edit', $coupon))->assertOk()->assertSee('9.99');
        $this->get(route('admin.coupons.index'))->assertOk()->assertSee('20% off')->assertSee('15% off');
        $check = fn ($market, $subtotal) => MarketContext::runWith($market, fn () => app(CouponService::class)->validateForCart('teamtest', $subtotal, 1));
        $this->assertSame(9.99, $check('GBP', 100)['discount']);
        $this->assertSame(12.65, $check('USD', 100)['discount']);
        $this->assertStringContainsString('£30.00', $check('GBP', 29.99)['message']);
        $this->assertStringContainsString('$60.50', $check('USD', 60.49)['message']);
        $this->assertFalse($check('EUR', 100)['valid']);
        $input = $this->input();
        $input['market_terms']['USD'] = ['enabled' => '0'];
        $input['discount_type'] = 'fixed';
        $this->put(route('admin.coupons.update', $coupon), $input)->assertSessionHasNoErrors();
        $this->assertSame(['GBP'], array_keys($coupon->fresh()->marketRules()));
        $this->assertSame('0.00', $coupon->fresh()->discount_value);
        $this->assertFalse($check('USD', 100)['valid']);
        $this->assertSame(9.99, $check('GBP', 100)['discount']);
        $migration = require database_path('migrations/2027_01_01_090000_add_market_terms_to_promotions.php');
        try {
            $migration->down();
            $this->fail('Dropping authored regional values must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cannot remove regional promotion values', $e->getMessage());
        }
        $this->assertSame('20.00', $coupon->fresh()->marketRules()['GBP']['discount_value']);
        unset($input['market_terms']);
        $this->put(route('admin.coupons.update', $coupon), $input + ['discount_value' => 33])->assertSessionHasErrors('market_terms');
    }

    public function test_admin_rejects_missing_amount_unknown_currency_empty_selection_and_invalid_percentage(): void
    {
        $this->enterAdmin();
        $input = $this->input();
        foreach ([
            [[], 'market_terms'],
            [['USD' => ['enabled' => '0'], 'GBP' => ['enabled' => '0']], 'market_terms'],
            [['GBP' => ['enabled' => '1', 'discount_value' => '10']], 'market_terms.GBP.maximum_discount'],
            [['GBP' => ['enabled' => true, 'maximum_discount' => 7]], 'market_terms.GBP.discount_value'],
            [['GBP' => ['enabled' => '1', 'discount_value' => '101', 'maximum_discount' => 7]], 'market_terms.GBP.discount_value'],
            [['GBP' => ['enabled' => '1', 'discount_value' => '1.234', 'maximum_discount' => 7]], 'market_terms.GBP.discount_value'],
            [['BAD' => ['enabled' => '1', 'discount_value' => 9, 'maximum_discount' => 7]], 'market_terms'],
        ] as [$rows, $key]) {
            $input['market_terms'] = $rows;
            $this->post(route('admin.coupons.store'), $input)->assertSessionHasErrors($key);
        }
        $this->assertDatabaseMissing('coupons', ['code' => 'TEAMTEST']);
        $this->assertFalse(MarketContext::runWith('GBP', fn () => app(CouponService::class)->validateForCart('TEAM10', 200, 1))['valid']);
        $this->assertSame(20.0, MarketContext::runWith('USD', fn () => app(CouponService::class)->validateForCart('TEAM10', 200, 1))['discount']);
    }

    public function test_cart_region_switch_and_checkout_use_authored_amount_and_write_currency_on_a_single_redemption(): void
    {
        Http::preventStrayRequests(); Mail::fake(); Bus::fake();
        config(['storefront.checkout_enabled' => true, 'payments.gateways.stripe.driver' => PaymentGateway::class,
            'payments.gateways.stripe.storefront_currencies' => 'USD,GBP']);
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects($this->once())->method('createCheckout')->willReturnCallback(function (Order $o, OrderPayment $attempt) {
            $this->assertSame('GBP', $attempt->currency);
            $this->assertSame('40.25', $attempt->amount);
            return new GatewayRedirect('https://payment.example.test/coupon', 'cs_test_coupon', 'cs_test_coupon');
        });
        app()->instance(PaymentGateway::class, $gateway);
        $this->enterAdmin();
        $input = $this->input();
        $input['discount_type'] = 'fixed';
        $input['market_terms'] = [
            'GBP' => ['enabled' => '1', 'discount_value' => '5.25'],
            'USD' => ['enabled' => '1', 'discount_value' => '13.75'],
        ];
        $this->post(route('admin.coupons.store'), $input)->assertSessionHasNoErrors();
        $product = Product::create(['name' => 'Market shirt', 'slug' => 'regional-coupon-shirt', 'sku' => 'REG-COUPON-SHIRT',
            'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(), 'currency' => 'USD', 'base_price' => 70,
            'minimum_quantity' => 1, 'is_customizable' => false, 'track_inventory' => false, 'product_profile' => 'bag',
            'jersey_roster_enabled' => false, 'shipping_methods_enabled' => true, 'production_methods_enabled' => false,
            'price_table_headers' => ['Quantity','Product price','Normal shipping'], 'price_table_rows' => [['1+','70.00','1.75']], 'price_table_highlight_column' => 1]);
        $product->priceTiers()->create(['label' => '1+', 'minimum_quantity' => 1, 'unit_price' => 70, 'sort_order' => 1]);
        $product->shippingMethods()->create(['name' => 'Normal shipping', 'code' => 'normal', 'charge_type' => 'price_table', 'price_adjustment' => 0,
            'minimum_days' => 1, 'maximum_days' => 4, 'is_default' => true, 'is_active' => true]);
        ProductMarketPricing::sync($product, ['USD','GBP'], 'USD', ['GBP' => ['general' => [
            'headers' => ['Quantity','Product price','Normal shipping'], 'rows' => [['1+', '45.00','0.50']], 'highlight_column' => 1]]]);
        $buyer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($buyer, 'web')->withSession([MarketContext::SESSION_KEY => 'USD', EnforceCustomerSessionVersion::SESSION_KEY => (int) $buyer->auth_session_version]);
        foreach (['USD' => 13.75, 'GBP' => 5.25] as $currency => $discount) {
            $this->post(route('shopping-region.select'), ['currency' => $currency])->assertSessionHasNoErrors();
            $this->post(route('cart.items.store'), ['market_currency' => $currency, 'product_slug' => $product->slug, 'quantity' => 1, 'configuration_json' => json_encode(['shipping_method'=>'normal'])])->assertSessionHasNoErrors();
            $this->assertNull(app(CartService::class)->summary()['coupon_code']);
            $this->postJson(route('cart.coupon.apply'), ['coupon_code' => 'TEAMTEST', 'market_currency' => $currency])->assertOk()
                ->assertJsonPath('cart.coupon_discount', $discount)->assertJsonPath('cart.coupon_snapshot.currency', $currency);
        }
        $this->postJson(route('cart.coupon.apply'), ['coupon_code' => 'TEAMTEST', 'market_currency' => 'USD'])->assertSessionHasErrors('market_currency');
        $checkout = app(CheckoutService::class);
        $info = ['email' => $buyer->email, 'first_name' => 'Test', 'last_name' => 'Shopper', 'phone' => '+447000000000','shipment_plan' => 'together'];
        $checkout->storeInformation($info, $buyer);
        $checkout->storeShippingAddress($info + ['address_choice' => 'new', 'address_line_1' => '1 Example Street', 'city' => 'London', 'country' => 'United Kingdom', 'postal_code' => 'E1 1AA'], $buyer);
        $review = $checkout->pageData($buyer, reviewing: true);
        $post = ['market_currency' => 'GBP', 'idempotency_key' => $review['orderIdempotencyKey'], 'billing_same_as_shipping' => 1, 'payment_method' => 'stripe', 'terms' => 1, 'confirm_details' => 1];
        $this->post(route('checkout.place-order.submit'), $post)->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/coupon');
        $this->post(route('checkout.place-order.submit'), $post);
        $order = Order::query()->sole();
        $this->assertSame('GBP', $order->currency);
        $this->assertSame('GBP', $order->coupon_snapshot['currency']);
        $this->assertSame('5.25', $order->coupon_snapshot['discount_value']);
        $this->assertSame('5.25', $order->discount_total);
        $this->assertDatabaseHas('coupon_redemptions', ['order_id' => $order->id, 'currency' => 'GBP', 'discount_amount' => 5.25]);
        $this->assertDatabaseCount('coupon_redemptions', 1);
        $this->assertSame(1, Coupon::whereCode('TEAMTEST')->sole()->used_count);
    }
}
