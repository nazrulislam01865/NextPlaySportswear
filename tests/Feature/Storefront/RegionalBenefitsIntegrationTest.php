<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\RewardTransaction;
use App\Models\SaleCampaign;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Payments\Money;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Services\Rewards\RewardService;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class RegionalBenefitsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_independent_sale_coupon_and_wallet_amounts_reach_regional_checkout_without_cross_spending(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        config(['storefront.checkout_enabled' => true,
            'payments.gateways.stripe.driver' => PaymentGateway::class,
            'payments.gateways.stripe.storefront_currencies' => 'USD,GBP',
            'payments.gateways.stripe.presentment_currencies' => 'USD,GBP']);
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $seen = [];
        $gateway->expects(self::exactly(2))->method('createCheckout')->willReturnCallback(
            function (Order $order, OrderPayment $payment) use (&$seen): GatewayRedirect {
                self::assertSame($order->currency, $payment->currency);
                $seen[$order->currency] = Money::toMinor($payment->amount, $payment->currency);
                return new GatewayRedirect('https://payment.example.test/session/'.$order->currency,
                    'cs_test_'.$order->currency, 'cs_test_'.$order->currency);
            }
        );
        app()->instance(PaymentGateway::class, $gateway);
        $customer = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->actingAs($customer, 'web')->withSession([
            MarketContext::SESSION_KEY=>'USD',
            EnforceCustomerSessionVersion::SESSION_KEY=>(int) $customer->auth_session_version,
        ]);

        $p=Product::query()->create([
            'name'=>'Regional benefits QA bag','slug'=>'regional-benefits-qa-bag','sku'=>'QA-BENEFITS',
            'status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'USD',
            'base_price'=>20,'minimum_quantity'=>1,'is_customizable'=>false,'track_inventory'=>false,
            'product_profile'=>'bag','jersey_roster_enabled'=>false,'shipping_methods_enabled'=>true,
            'production_methods_enabled'=>false,'artwork_upload_enabled'=>false,'existing_design_enabled'=>false,
            'price_table_headers'=>['Quantity','Product price','Normal shipping'],
            'price_table_rows'=>[['1+','20.00','1.25']], 'price_table_highlight_column'=>1,
        ]);
        $p->priceTiers()->create(['label'=>'1+','minimum_quantity'=>1,'unit_price'=>20,'sort_order'=>1]);
        $p->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table',
            'price_adjustment'=>0,'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        ProductMarketPricing::sync($p,['USD','GBP'],'USD',['GBP'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping'],
            'rows'=>[['1+','12.00','0.75']], 'highlight_column'=>1,
        ]]]);
        SaleCampaign::query()->create([
            'name'=>'Regional sale','status'=>'live','discount_type'=>'fixed','discount_value'=>2,
            'market_terms'=>['USD'=>['discount_value'=>2,'maximum_discount'=>null],
                'GBP'=>['discount_value'=>1,'maximum_discount'=>null]],
            'starts_at'=>now()->subHour(),'ends_at'=>now()->addHour(),'timezone'=>'UTC',
            'repeat_weekdays'=>false,'weekdays'=>[],'applies_to'=>'all','show_sale_badge'=>true,
            'show_sale_page'=>true,'priority'=>1,
        ]);
        $coupon=Coupon::query()->create(['name'=>'Regional coupon','code'=>'MARKETQA','discount_type'=>'fixed',
            'discount_value'=>4,'is_active'=>true,
            'market_terms'=>['USD'=>['discount_value'=>4,'minimum_subtotal'=>0,'maximum_discount'=>null],
                'GBP'=>['discount_value'=>3,'minimum_subtotal'=>0,'maximum_discount'=>null]],
        ]);
        $rewards=app(RewardService::class);
        $rewards->grant($customer,5,$admin,'QA USD','USD');
        $rewards->grant($customer,2,$admin,'QA GBP','GBP');

        $expected = ['USD'=>['unit'=>18.0,'coupon'=>4.0,'reward'=>5.0,'total'=>29.5,'balance'=>5.0],
            'GBP'=>['unit'=>11.0,'coupon'=>3.0,'reward'=>2.0,'total'=>18.5,'balance'=>2.0]];
        foreach (['USD','GBP'] as $currency) {
            $this->post(route('shopping-region.select'),['currency'=>$currency])->assertSessionHasNoErrors();
            $this->post(route('cart.items.store'),[
                'product_slug'=>$p->slug,'quantity'=>2,'market_currency'=>$currency,
                'unit_price'=>0.01,'configuration_json'=>json_encode(['shipping_method'=>'normal'],JSON_THROW_ON_ERROR),
            ])->assertSessionHasNoErrors();
            $before=app(CartService::class)->summary();
            self::assertSame($currency,$before['currency']);
            self::assertSame($expected[$currency]['unit'],(float) $before['items'][0]['unit_price']);
            self::assertEmpty($before['coupon_code']);
            self::assertSame(0.0,(float)$before['reward_discount']);
            $this->postJson(route('cart.coupon.apply'),['coupon_code'=>$coupon->code,'market_currency'=>$currency])->assertOk();
            $this->postJson(route('cart.rewards.apply'),['market_currency'=>$currency])->assertOk();
            $totals=app(CartService::class)->summary();
            self::assertSame($expected[$currency]['coupon'],(float)$totals['coupon_discount']);
            self::assertSame($expected[$currency]['reward'],(float)$totals['reward_discount']);
            self::assertSame($expected[$currency]['total'],(float)$totals['total']);
            $svc=app(CheckoutService::class);
            $info=['email'=>$customer->email,'first_name'=>'Test','last_name'=>'Buyer','phone'=>$currency==='GBP'?'+447000000000':'+12025550123','shipment_plan'=>'together'];
            $svc->storeInformation($info,$customer);
            $svc->storeShippingAddress($info+['address_choice'=>'new','address_line_1'=>'1 Example Street',
                'city'=>$currency==='GBP'?'London':'Boston','state'=>'MA',
                'country'=>$currency==='GBP'?'United Kingdom':'United States',
                'postal_code'=>$currency==='GBP'?'E1 1AA':'02110'],$customer);
            $review=$svc->pageData($customer,reviewing:true);
            $payload=['market_currency'=>$currency,'idempotency_key'=>$review['orderIdempotencyKey'],
                'billing_same_as_shipping'=>1,'payment_method'=>'stripe','terms'=>1,'confirm_details'=>1,'grand_total'=>0.01];
            $this->post(route('checkout.place-order.submit'),$payload)->assertSessionHasNoErrors()
                ->assertRedirect('https://payment.example.test/session/'.$currency);
            $this->post(route('checkout.place-order.submit'),$payload)->assertRedirect(route('cart.index'));
            $order=Order::where('currency',$currency)->sole();
            self::assertSame($expected[$currency]['total'],(float)$order->grand_total);
            $redemption=CouponRedemption::where('order_id',$order->id)->sole();
            self::assertSame($currency,$redemption->currency);
            self::assertSame($expected[$currency]['coupon'],(float)$redemption->discount_amount);
            $reserved=RewardTransaction::where('order_id',$order->id)->where('type','order_redemption')->sole();
            self::assertSame($currency,$reserved->currency);
            self::assertSame(-$expected[$currency]['reward'],(float)$reserved->amount);
            self::assertSame(0.0,$rewards->availableBalance($customer,$currency));
            if ($currency==='USD') self::assertSame(2.0,$rewards->availableBalance($customer,'GBP'));
        }
        self::assertSame(['USD'=>2950,'GBP'=>1850],$seen);
        self::assertSame(2,Order::count());
        self::assertSame(2,OrderPayment::count());
        self::assertSame(2,CouponRedemption::count());

        // The customer's current market is GBP, but settling or releasing USD
        // reservations must never move value into the GBP wallet.
        $usd=Order::where('currency','USD')->sole();
        $rewards->redeemOrderReservation($usd);
        $rewards->redeemOrderReservation($usd);
        self::assertSame(0.0,$rewards->availableBalance($customer,'USD'));
        $rewards->releaseOrderReservation($usd);
        $rewards->releaseOrderReservation($usd);
        self::assertSame(5.0,$rewards->availableBalance($customer,'USD'));
        self::assertSame(0.0,$rewards->availableBalance($customer,'GBP'));
    }
}
