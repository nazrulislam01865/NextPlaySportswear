<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController;
use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CustomerReferral;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\RewardProgramSetting;
use App\Models\RewardTransaction;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Services\Referrals\ReferralOfferService;
use App\Services\Rewards\RewardService;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithGoogleOAuth;
use Tests\TestCase;

final class RegionalReferralLifecycleTest extends TestCase
{
    use RefreshDatabase, InteractsWithGoogleOAuth;

    private function setupMarkets(): Product
    {
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake();
        RewardProgramSetting::current()->update([
            'is_active' => true, 'referral_enabled' => true,
            'referral_friend_reward_amount' => 7.25, 'referral_referrer_reward_amount' => 9.75, 'referral_minimum_order' => 20,
            'regional_amounts' => ['GBP' => ['default_progress_target' => 60, 'default_reward_amount' => 1.5,
                'referral_friend_reward_amount' => 3.45, 'referral_referrer_reward_amount' => 4.75, 'referral_minimum_order' => 10]],
        ]);
        $product = Product::create(['name'=>'Referral jersey','slug'=>'referral-jersey','sku'=>'QA-REG-REF','status'=>'active',
            'is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'USD','base_price'=>50,'minimum_quantity'=>1,
            'is_customizable'=>false,'track_inventory'=>false,'product_profile'=>'bag','jersey_roster_enabled'=>false,
            'shipping_methods_enabled'=>true,'production_methods_enabled'=>false,'artwork_upload_enabled'=>false,'existing_design_enabled'=>false,
            'price_table_headers'=>['Quantity','Product price','Normal shipping'], 'price_table_rows'=>[['1+','50.00','1.25']], 'price_table_highlight_column'=>1]);
        $product->priceTiers()->create(['label'=>'1+','minimum_quantity'=>1,'unit_price'=>50,'sort_order'=>1]);
        $product->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table','price_adjustment'=>0,
            'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        ProductMarketPricing::sync($product, ['USD','GBP'], 'USD', ['GBP'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping'], 'rows'=>[['1+','30.00','0.90']], 'highlight_column'=>1,
        ]]]);
        return $product;
    }

    public static function markets(): array
    {
        return [['GBP','USD',3.45,4.75], ['USD','GBP',7.25,9.75]];
    }

    #[DataProvider('markets')]
    public function test_signed_market_invitation_registration_final_checkout_and_delayed_credit(string $market, string $other, float $give, float $get): void
    {
        $product = $this->setupMarkets();
        $owner = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $service = app(ReferralOfferService::class);
        $url = MarketContext::runWith($market, fn () => $service->shareUrl($owner));
        $this->withSession([MarketContext::SESSION_KEY => $other])->get($url)->assertOk()->assertSee('Continue in '.$market);
        $this->assertSame($other, MarketContext::current());
        $this->assertNull($service->current());
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->post(route('referral.switch-region',$token), ['currency'=>$other])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee(MarketContext::format($give, $market), false);
        $this->assertSame($market, $service->current()['currency']);

        $email = 'friend@example.test';
        $this->withSession([RegistrationEmailCodeController::SESSION_KEY => ['email'=>$email,'verified_at'=>time()]])
            ->post(route('register.store'), ['first_name'=>'New','last_name'=>'Customer','email'=>$email,'market_currency'=>$market,
                'password'=>'Password123!','terms'=>'1','website'=>''])->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $friend = User::query()->where('email',$email)->sole();
        $this->assertSame($market, $friend->referred_currency);
        $this->assertSame($owner->id, (int) $friend->referred_by_user_id);
        $this->assertTrue($service->current($friend)['customer_eligible']);
        // A second link from the same owner cannot move the existing attribution.
        $otherUrl = MarketContext::runWith($other, fn () => $service->shareUrl($owner));
        $this->withSession([MarketContext::SESSION_KEY=>$other])->get($otherUrl)->assertSessionHasErrors('referral');
        $this->assertSame($market, $friend->fresh()->referred_currency);

        $this->withSession([MarketContext::SESSION_KEY=>$market, EnforceCustomerSessionVersion::SESSION_KEY=>(int)$friend->auth_session_version]);
        $this->post(route('cart.items.store'), [ 'product_slug'=>$product->slug,'configuration_json'=>json_encode(['shipping_method'=>'normal']), 'quantity'=>1,'market_currency'=>$market])->assertSessionHasNoErrors();
        $cart = app(CartService::class)->summary();
        $this->assertEquals($give, $cart['referral_discount']);
        $this->get(route('cart.index'))->assertViewIs('storefront.referral.cart');

        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects(self::once())->method('createCheckout')->willReturnCallback(function (Order $order, OrderPayment $attempt) use ($market,$give) {
            self::assertSame($market,$order->currency);
            self::assertSame($market,$attempt->currency);
            self::assertEquals($give, $order->discount_total);
            self::assertEquals($order->grand_total, $attempt->amount);
            return new GatewayRedirect('https://payment.example.test/session/referred','cs_test_regref','cs_test_regref');
        });
        config(['storefront.checkout_enabled'=>true,'payments.gateways.stripe.driver'=>PaymentGateway::class,
            'payments.gateways.stripe.storefront_currencies'=>'GBP,USD']);
        app()->instance(PaymentGateway::class,$gateway);
        $response=$this->get(route('checkout.referral'));
        self::assertSame(200,$response->status(), 'Referral checkout redirect: '.$response->headers->get('Location').' / '.session('status').' / '.json_encode(session('errors')?->all()));
        $svc = app(CheckoutService::class);
        $uk = $market === 'GBP';
        $country = $uk ? 'United Kingdom' : 'United States';
        $postal = $uk ? 'E1 1AA' : '02108';
        $city = $uk ? 'London' : 'Boston';
        $this->post(route('checkout.referral.store'), [
            'market_currency' => $market, 'first_name' => 'New', 'last_name' => 'Customer', 'email' => $friend->email,
            'phone' => $uk ? '+447000000000' : '+12025550123', 'country' => $country,
            'address_line_1' => '1 Example Street', 'city' => $city, 'postal_code' => $postal,
            'billing_same_as_shipping' => '0', 'billing_first_name' => 'New', 'billing_last_name' => 'Customer',
            'billing_country' => $country, 'billing_city' => $city, 'billing_address_line_1' => '2 Example Street',
            'billing_postal_code' => $postal, 'delivery_preference' => 'standard',
            'payment_method' => $response->viewData('paymentOptions')[0]['code'], 'terms' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('checkout.review'));
        self::assertSame($country, data_get($svc->state(), 'shipping_address.address.country'));
        self::assertSame('2 Example Street', data_get($svc->state(), 'billing_address.address.address_line_1'));
        $key=$svc->pageData($friend,reviewing:true)['orderIdempotencyKey'];
        $post=['market_currency'=>$market,'idempotency_key'=>$key,'billing_same_as_shipping'=>1,'payment_method'=>'stripe','terms'=>1,'confirm_details'=>1];
        $this->post(route('checkout.place-order.submit'),$post)->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/session/referred');
        $this->post(route('checkout.place-order.submit'),$post)->assertRedirect(route('cart.index'));
        $order=Order::query()->sole();
        $record=CustomerReferral::query()->sole();
        self::assertSame($market,$record->currency);
        self::assertSame($market,data_get($order->information,'referral_offer.currency'));
        self::assertEquals($get,$record->referrer_reward_amount);

        $rewards=app(RewardService::class);
        MarketContext::runWith($other, function () use ($market,$other,$rewards,$owner,$order,$get) {
            // Neither payment nor completion alone suffices.
            $rewards->completeReferralForOrder($order);
            self::assertSame(0.0, $rewards->availableBalance($owner,$market));
            $order->update(['payment_status'=>'paid']);
            $rewards->completeReferralForOrder($order);
            self::assertSame(0.0, $rewards->availableBalance($owner,$market));
            $order->update(['status'=>'completed']);
            $rewards->completeReferralForOrder($order);
            $rewards->completeReferralForOrder($order);
            self::assertSame($get, $rewards->availableBalance($owner,$market));
            self::assertSame(0.0, $rewards->availableBalance($owner,$other));
        });
        $this->assertDatabaseCount('reward_transactions',1);
    }

    public function test_wallet_redemption_post_and_order_release_are_currency_scoped(): void
    {
        $product = $this->setupMarkets();
        $customer=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $rewards=app(RewardService::class);
        $rewards->grant($customer,8,$admin,'UK bonus','GBP');
        $rewards->grant($customer,12.5,$admin,'Legacy US bonus');
        $this->actingAs($customer)->withSession([MarketContext::SESSION_KEY=>'GBP',EnforceCustomerSessionVersion::SESSION_KEY=>(int)$customer->auth_session_version]);
        $this->post(route('cart.items.store'),[ 'product_slug'=>$product->slug,'configuration_json'=>json_encode(['shipping_method'=>'normal']), 'quantity'=>1,'market_currency'=>'GBP'])->assertSessionHasNoErrors();
        $this->post(route('cart.rewards.apply'),['market_currency'=>'USD'])->assertSessionHasErrors('market_currency');
        $this->post(route('cart.rewards.apply'),['market_currency'=>'GBP'])->assertSessionHasNoErrors();
        self::assertSame(8.0, app(CartService::class)->summary()['reward_discount']);
        self::assertSame(0.0,MarketContext::runWith('USD',fn ()=>$rewards->cartAdjustment(90,$customer)['amount']));
        $order = Order::create(['user_id'=>$customer->id,'order_number'=>'WALLET-UK','currency'=>'GBP','customer_name'=>'Tester',
            'customer_email'=>$customer->email,'status'=>'pending_payment','payment_status'=>'pending','fulfillment_status'=>'unfulfilled',
            'subtotal'=>20,'customization_total'=>0,'discount_total'=>8,'shipping_total'=>0,'tax_total'=>0,'grand_total'=>12,'total_quantity'=>1]);
        MarketContext::runWith('USD', function () use ($rewards,$customer,$order) {
            $first=$rewards->reserveForOrder($order,$customer,8);
            $replay=$rewards->reserveForOrder($order,$customer,8);
            self::assertEquals($first->id,$replay->id);
            self::assertSame(0.0,$rewards->availableBalance($customer,'GBP'));
            $rewards->redeemOrderReservation($order);
            $rewards->releaseOrderReservation($order);
            $rewards->releaseOrderReservation($order);
        });
        self::assertSame(8.0,$rewards->availableBalance($customer,'GBP'));
        self::assertSame(12.5,$rewards->availableBalance($customer,'USD'));
        self::assertSame('void',RewardTransaction::where('order_id',$order->id)->sole()->status);
    }

    public function test_google_signup_keeps_origin_or_requires_a_retry_if_the_shopper_changes_market(): void
    {
        $this->setupMarkets();
        $this->configureGoogle();
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $invite = MarketContext::runWith('GBP', fn () => app(ReferralOfferService::class)->shareUrl($owner));
        $this->withSession([MarketContext::SESSION_KEY => 'GBP'])->get($invite)->assertOk();
        $this->startGoogleRegistration()->assertOk();
        $this->post(route('shopping-region.select'), ['currency' => 'USD'])->assertSessionHasNoErrors();
        $this->returnFromGoogle()->assertSessionHasErrors('google');
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest('web');
        $this->post(route('shopping-region.select'), ['currency' => 'GBP'])->assertSessionHasNoErrors();
        $this->startGoogleRegistration()->assertOk();
        $this->returnFromGoogle()->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $friend = User::where('email','casey.player@example.com')->sole();
        self::assertSame('GBP',$friend->referred_currency);
        self::assertSame($owner->id,(int) $friend->referred_by_user_id);
        self::assertTrue(app(ReferralOfferService::class)->current($friend)['customer_eligible']);
    }

    public function test_legacy_rows_upgrade_once_in_place_and_unsafe_downgrade_is_refused(): void
    {
        // TestCase guarantees in-memory SQLite. Rehearse on real pre-release tables.
        $migration = require database_path('migrations/2027_01_01_100100_scope_rewards_and_referrals_by_currency.php');
        $migration->down();
        $owner = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $friend = User::factory()->create(['role'=>'customer','is_active'=>true]);
        DB::table('users')->where('id',$friend->id)->update(['referred_by_user_id'=>$owner->id]);
        $order=Order::create(['user_id'=>$friend->id,'order_number'=>'HISTORIC-GBP','currency'=>'GBP',
            'customer_name'=>$friend->name,'customer_email'=>$friend->email,'status'=>'completed','payment_status'=>'paid',
            'fulfillment_status'=>'fulfilled','subtotal'=>30,'customization_total'=>0,'discount_total'=>3,
            'shipping_total'=>0,'tax_total'=>0,'grand_total'=>27,'total_quantity'=>1]);
        $referral=DB::table('customer_referrals')->insertGetId(['referrer_id'=>$owner->id,'referred_user_id'=>$friend->id,
            'order_id'=>$order->id,'friend_reward_amount'=>3,'referrer_reward_amount'=>8,'minimum_order'=>20,'rewarded_at'=>now()]);
        DB::table('reward_transactions')->insert(['user_id'=>$owner->id,'order_id'=>$order->id,'customer_referral_id'=>$referral,
            'type'=>'referral_reward','amount'=>8,'source_key'=>'referral:'.$referral.':referrer-reward']);
        DB::table('reward_transactions')->insert(['user_id'=>$owner->id,'type'=>'admin_grant','amount'=>14]);
        DB::table('customer_reward_profiles')->insert(['user_id'=>$owner->id,'progress_amount'=>11]);
        $migration->up();
        $rewards=app(RewardService::class);
        self::assertSame('GBP',$friend->fresh()->referred_currency);
        self::assertSame('GBP',CustomerReferral::findOrFail($referral)->currency);
        self::assertSame(8.0,$rewards->availableBalance($owner,'GBP'));
        self::assertSame(14.0,$rewards->availableBalance($owner,'USD'));
        self::assertSame(11.0,(float)$rewards->profile($owner,'USD')->progress_amount);
        self::assertSame(0.0,(float)$rewards->profile($owner,'GBP')->progress_amount);
        $this->assertDatabaseCount('reward_transactions',2);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot remove currency columns');
        $migration->down();
    }

    public function test_missing_gbp_configuration_and_legacy_token_never_fall_back_to_relabelled_dollars(): void
    {
        $this->setupMarkets();
        $owner=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $service=app(ReferralOfferService::class);
        $current=MarketContext::runWith('GBP',fn ()=>$service->tokenFor($owner));
        $legacy=rtrim(strtr(Crypt::encryptString((string)$owner->id),'+/','-_'),'=');
        RewardProgramSetting::current()->update(['regional_amounts'=>null]);
        $this->withSession([MarketContext::SESSION_KEY=>'GBP'])->get(route('referral.offer',$current))->assertSessionHasErrors('referral');
        $this->assertNull($service->current());
        $this->get(route('referral.offer',$legacy))->assertOk()->assertSee('Continue in USD');
        $this->post(route('referral.switch-region',$legacy))->assertRedirect(route('referral.offer',$legacy));
        $this->get(route('referral.offer',$legacy))->assertOk();
        self::assertEquals(7.25,$service->current()['reward_amount']);
        self::assertSame('USD',$service->current()['currency']);
    }
}
