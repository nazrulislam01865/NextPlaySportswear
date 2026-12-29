<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ShoppingCart;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\GatewayRedirect;
use App\Payments\StorefrontPaymentCurrencies;
use App\Services\Cart\CartService;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Checkout\CheckoutService;
use App\Support\MarketContext;
use App\Support\PriceTableUnitPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class StorefrontMarketCartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (!app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Use an isolated in-memory SQLite test database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\DB::table('invoice_currencies')->update(['storefront_default'=>false]);
        \Illuminate\Support\Facades\DB::table('invoice_currencies')->where('code','USD')->update(['storefront_default'=>true]);
        MarketContext::invalidateAvailability();
        $this->withSession([MarketContext::SESSION_KEY=>'USD']);
    }

    private function product(): Product
    {
        $p = Product::query()->create([
            'name' => 'Regional jersey', 'slug' => 'authored-region-jersey', 'sku' => 'QA-REGIONAL',
            'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(), 'currency' => 'USD',
            'base_price' => 17, 'minimum_quantity' => 1, 'is_customizable' => false, 'track_inventory' => false,
            'product_profile' => 'bag', 'jersey_roster_enabled' => false, 'shipping_methods_enabled' => true,
            'production_methods_enabled' => false, 'artwork_upload_enabled' => false, 'existing_design_enabled' => false,
            'price_table_headers' => ['Quantity','Product price','Normal shipping','Urgent shipping','Remote area surcharge'],
            'price_table_rows' => [['1+','17.00','1.28','2.00','0.70']], 'price_table_highlight_column' => 1,
        ]);
        $p->priceTiers()->create(['label'=>'1+','minimum_quantity'=>1,'unit_price'=>17,'sort_order'=>1]);
        $p->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table','price_adjustment'=>0,
            'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        $this->regionalBook($p);
        return $p;
    }

    private function regionalBook(Product $p, string $unit = '5.75'): void
    {
        ProductMarketPricing::sync($p, ['USD','GBP'], 'USD', ['GBP'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping','Urgent shipping','Remote area surcharge'],
            'rows'=>[['1–9','7.00','0.80','1.25','0.50'],['10+',$unit,'0.45','1.15','0.40']],
            'highlight_column'=>1,
        ]]]);
    }

    private function payload(Product $p, int $quantity, string $currency): array
    {
        return ['product_slug'=>$p->slug,'quantity'=>$quantity,'market_currency'=>$currency,
            'unit_price'=>0.01,'shipping_unit_price'=>0.01, // Never authoritative.
            'configuration_json'=>json_encode(['shipping_method'=>'normal'], JSON_THROW_ON_ERROR)];
    }

    public function test_one_browser_keeps_distinct_market_baskets_and_checkout_keys_and_rejects_stale_forms(): void
    {
        $p = $this->product();
        $guest = Str::random(40);
        $this->withCookie(config('session.cookie'), $guest);
        $this->post(route('cart.items.store'), $this->payload($p, 2, 'USD'))->assertSessionHasNoErrors();
        $usdKey = app(CheckoutService::class)->orderIdempotencyKey();
        $this->post(route('shopping-region.select'),['currency'=>'GBP'])->assertSessionHasNoErrors();
        $this->post(route('cart.items.store'), $this->payload($p, 2, 'USD'))->assertSessionHasErrors('market_currency');
        $this->post(route('cart.items.store'), $this->payload($p, 10, 'GBP'))->assertSessionHasNoErrors();
        $sum = app(CartService::class)->summary();
        self::assertSame('GBP', $sum['currency']);
        self::assertSame(10, $sum['quantity']);
        self::assertSame(57.5, $sum['subtotal']);
        self::assertSame(4.5, $sum['shipping']);
        self::assertSame(62.0, $sum['total']);
        self::assertSame($usdKey, MarketContext::runWith('USD', fn()=>app(CheckoutService::class)->orderIdempotencyKey()));
        self::assertNotSame($usdKey, app(CheckoutService::class)->orderIdempotencyKey());
        $carts = ShoppingCart::query()->where('status', 'active')->orderBy('currency')->get();
        self::assertSame(['GBP','USD'], $carts->pluck('currency')->all());
        self::assertSame('17.00', $carts->last()->items()->sole()->unit_price);
        $customer = User::factory()->create(['role'=>'customer','is_active'=>true]);
        app(CartService::class)->claimSessionCart($customer,$guest);
        self::assertSame(2,ShoppingCart::query()->where('user_id',$customer->id)->where('status','active')->count());
        self::assertSame(2,(int)$carts->last()->items()->sole()->quantity);
        self::assertSame(10,(int)$carts->first()->items()->sole()->quantity);
    }

    public function test_login_refreshes_all_owned_markets_without_claiming_another_customers_baskets(): void
    {
        $owner=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $other=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $priorSession='other-device';
        $guestSession=Str::random(40);
        $this->withCookie(config('session.cookie'), $guestSession);
        $userCarts=[];
        foreach (['GBP','EUR'] as $currency) {
            $userCarts[]=ShoppingCart::query()->create(['user_id'=>$owner->id,'session_id'=>$priorSession,'status'=>'active','currency'=>$currency]);
        }
        $unauthorized=ShoppingCart::query()->create(['user_id'=>$other->id,'session_id'=>$priorSession,'status'=>'active','currency'=>'GBP']);
        $abandoned=ShoppingCart::query()->create(['user_id'=>null,'session_id'=>$guestSession,'status'=>'converted','currency'=>'GBP']);
        $product=$this->product();
        $this->post(route('cart.items.store'),$this->payload($product,2,'USD'))->assertSessionHasNoErrors();
        // Claim occurs during Laravel's Login event after the initial auth
        // rotation, before the checkout controller may rotate the browser session again.
        $newSession=null;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class,function ($event) use (&$newSession,$owner): void {
            if ($event->guard==='web' && $event->user->is($owner)) {
                $newSession=session()->getId();
            }
        });
        $this->post(route('login.store'),['email'=>$owner->email,'password'=>'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($owner);
        $this->assertNotNull($newSession);
        $this->assertNotSame($priorSession,$newSession);
        $this->assertNotSame($guestSession,$newSession);
        foreach($userCarts as $cart) {
            $this->assertSame($newSession,$cart->fresh()->session_id);
        }
        $usd=ShoppingCart::query()->where('user_id',$owner->id)->where('currency','USD')->sole();
        $this->assertSame($newSession,$usd->session_id);
        $this->assertSame('17.00',$usd->items()->sole()->unit_price);
        $this->assertSame($priorSession,$unauthorized->fresh()->session_id);
        $this->assertSame($guestSession,$abandoned->fresh()->session_id);
        $this->assertNull($abandoned->fresh()->user_id);
    }

    public function test_checkout_charges_exact_regional_amount_rechecks_changed_quote_and_preserves_order_currency(): void
    {
        Http::preventStrayRequests(); Mail::fake(); Bus::fake();
        config(['storefront.checkout_enabled'=>true,
            'payments.gateways.stripe.driver'=>PaymentGateway::class,
            'payments.gateways.stripe.storefront_currencies'=>'USD,GBP']);
        $gateway = $this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects(self::once())->method('createCheckout')->willReturnCallback(function (Order $order,OrderPayment $attempt) {
            self::assertSame('GBP',$attempt->currency);
            self::assertSame('GBP',$order->currency);
            self::assertSame('64.50',(string)$attempt->amount);
            return new GatewayRedirect('https://payment.example.test/session/gbp','cs_test_gbp','cs_test_gbp');
        });
        app()->instance(PaymentGateway::class,$gateway);
        $p=$this->product();
        $user=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $this->actingAs($user)->withSession([MarketContext::SESSION_KEY=>'GBP',EnforceCustomerSessionVersion::SESSION_KEY=>(int)$user->auth_session_version]);
        $this->post(route('cart.items.store'),$this->payload($p,10,'GBP'))->assertSessionHasNoErrors();
        $svc=app(CheckoutService::class);
        $info=['email'=>$user->email,'first_name'=>'Test','last_name'=>'Buyer','phone'=>'+447000000000','shipment_plan'=>'together'];
        $svc->storeInformation($info,$user);
        $svc->storeShippingAddress($info+['address_choice'=>'new','address_line_1'=>'1 Example Street','city'=>'London','country'=>'United Kingdom','postal_code'=>'E1 1AA'],$user);
        $initial=$svc->pageData($user,reviewing:true);
        self::assertSame(62.0,$initial['summary']['total']);
        $post=['market_currency'=>'GBP','idempotency_key'=>$initial['orderIdempotencyKey'],'billing_same_as_shipping'=>1,'payment_method'=>'stripe','terms'=>1,'confirm_details'=>1,'grand_total'=>0.01];
        $this->regionalBook($p,'6.00');
        $this->post(route('checkout.place-order.submit'),$post)->assertSessionHasErrors('idempotency_key');
        self::assertSame(0,Order::count());
        $next=$svc->pageData($user, reviewing:true);
        self::assertSame(64.5,$next['summary']['total']);
        self::assertNotSame($initial['orderIdempotencyKey'],$next['orderIdempotencyKey']);
        $post['idempotency_key']=$next['orderIdempotencyKey'];
        $this->post(route('checkout.place-order.submit'),$post)->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/session/gbp');
        $this->post(route('checkout.place-order.submit'),$post)->assertRedirect(route('cart.index'));
        self::assertSame(1,OrderPayment::count());
        self::assertSame('GBP',Order::query()->sole()->currency);
        self::assertSame('6.00',(string) Order::query()->sole()->items()->sole()->unit_price);
    }

    public function test_paused_usd_book_preserves_saved_line_and_resume_restores_the_same_selection(): void
    {
        $p = $this->product();
        $customer = User::factory()->create(['role'=>'customer','is_active'=>true]);
        $this->actingAs($customer)->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$customer->auth_session_version]);
        $this->post(route('cart.items.store'), $this->payload($p,2,'USD'))->assertSessionHasNoErrors();
        $cart = ShoppingCart::query()->where('user_id',$customer->id)->sole();
        $line = $cart->items()->sole();
        $this->assertTrue(app(CartService::class)->summary()['checkout_ready']);
        ProductMarketPricing::sync($p,['GBP'],'GBP',[]);
        $paused = app(CartService::class)->summary();
        $this->assertFalse($paused['checkout_ready']);
        $this->assertTrue($paused['items'][0]['unavailable_in_market']);
        $this->assertSame($line->id,$cart->items()->sole()->id);
        $this->assertSame($line->customization,$cart->items()->sole()->customization);
        ProductMarketPricing::sync($p,['USD','GBP'],'USD',[]);
        $resumed = app(CartService::class)->summary();
        $this->assertTrue($resumed['checkout_ready']);
        $this->assertSame($line->id,$cart->items()->sole()->id);
        $this->assertSame(2,$resumed['quantity']);
        $this->assertSame(34.0,$resumed['subtotal']);
    }

    public function test_legacy_usd_unpublished_product_retains_existing_cart_removal_behavior(): void
    {
        // A product that has never entered the price-book editor remains on the native path.
        $p = Product::query()->create([
            'name'=>'Legacy kit','slug'=>'legacy-market-kit','sku'=>'QA-LEGACY-MARKET',
            'status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),
            'currency'=>'USD','base_price'=>17,'minimum_quantity'=>1,'is_customizable'=>false,
            'track_inventory'=>false,'product_profile'=>'bag','jersey_roster_enabled'=>false,
            'shipping_methods_enabled'=>false,'production_methods_enabled'=>false,
        ]);
        $customer=User::factory()->create(['role'=>'customer','is_active'=>true]);
        $this->actingAs($customer)->withSession([EnforceCustomerSessionVersion::SESSION_KEY=>(int)$customer->auth_session_version]);
        $this->post(route('cart.items.store'),['product_slug'=>$p->slug,'quantity'=>1,'market_currency'=>'USD'])->assertSessionHasNoErrors();
        $cart=ShoppingCart::query()->where('user_id',$customer->id)->sole();
        $this->assertSame(1,$cart->items()->count());
        $p->update(['is_active'=>false]);
        $summary=app(CartService::class)->summary();
        $this->assertTrue($summary['is_empty']);
        $this->assertSame(0,$cart->items()->count());
    }

    public function test_old_usd_cart_stays_usd_when_catalogue_is_relabeled_gbp_then_reprices_authored_usd_book(): void
    {
        $p=Product::query()->create([
            'name'=>'Legacy imported kit','slug'=>'legacy-imported-kit','sku'=>'QA-MIGRATED-USD',
            'status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'currency'=>'USD',
            'base_price'=>17,'minimum_quantity'=>1,'is_customizable'=>false,'track_inventory'=>false,
            'product_profile'=>'bag','jersey_roster_enabled'=>false,'shipping_methods_enabled'=>true,
            'production_methods_enabled'=>false,'price_table_headers'=>['Quantity','Product price','Normal shipping'],
            'price_table_rows'=>[['1+','17.00','1.28']],'price_table_highlight_column'=>1,
        ]);
        $p->priceTiers()->create(['label'=>'1+','minimum_quantity'=>1,'unit_price'=>17,'sort_order'=>1]);
        $p->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table','price_adjustment'=>0,
            'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        $this->post(route('cart.items.store'),$this->payload($p,2,'USD'))->assertSessionHasNoErrors();
        $line=ShoppingCart::query()->where('currency','USD')->sole()->items()->sole();
        $p->update(['currency'=>'GBP']);
        // Internal view of a preserved USD basket; the public selector may hide a market with no ready products.
        MarketContext::runWith('USD', function () use ($line): void {
            $blocked=app(CartService::class)->summary();
            self::assertFalse($blocked['checkout_ready']);
            self::assertTrue($blocked['items'][0]['unavailable_in_market']);
            self::assertSame('17.00',$line->fresh()->unit_price);
            self::assertSame('USD',$line->fresh()->cart->currency);
        });
        ProductMarketPricing::sync($p,['GBP','USD'],'GBP',['USD'=>['general'=>[
            'headers'=>['Quantity','Product price','Normal shipping'],
            'rows'=>[['1+','12.50','0.75']],'highlight_column'=>1,
        ]]]);
        MarketContext::runWith('USD',function () use ($line): void {
            $repriced=app(CartService::class)->summary();
            self::assertTrue($repriced['checkout_ready']);
            self::assertSame(25.0,$repriced['subtotal']);
            self::assertSame(1.5,$repriced['shipping']);
            self::assertSame($line->id,ShoppingCart::query()->where('currency','USD')->sole()->items()->sole()->id);
        });
        self::assertSame('17.00',(string)$p->fresh()->base_price);
        self::assertSame('GBP',$p->fresh()->currency);
    }

    public function test_gbp_native_default_and_independent_usd_and_cad_books_use_the_same_per_piece_shipping(): void
    {
        \Illuminate\Support\Facades\DB::table('invoice_currencies')->insert([
            'code'=>'CAD','name'=>'Canadian Dollar','is_active'=>false,'sort_order'=>99,'storefront_enabled'=>true,
            'storefront_default'=>false,'storefront_region'=>'CA','storefront_label'=>'Canada',
            'storefront_symbol'=>'C$','storefront_flag'=>'🇨🇦','storefront_sort_order'=>40,
        ]);
        \Illuminate\Support\Facades\DB::table('invoice_currencies')->update(['storefront_default'=>false]);
        \Illuminate\Support\Facades\DB::table('invoice_currencies')->where('code','GBP')->update(['storefront_default'=>true]);
        MarketContext::invalidateAvailability();
        $p=Product::query()->create([
            'name'=>'GBP native jersey','slug'=>'gbp-native-jersey','sku'=>'NATIVE-GBP','currency'=>'GBP',
            'status'=>'active','is_active'=>true,'published_at'=>now()->subDay(),'base_price'=>5.75,
            'minimum_quantity'=>1,'is_customizable'=>false,'track_inventory'=>false,'product_profile'=>'bag',
            'jersey_roster_enabled'=>false,'shipping_methods_enabled'=>true,'production_methods_enabled'=>false,
            'artwork_upload_enabled'=>false,'existing_design_enabled'=>false,
            'price_table_headers'=>['Quantity','Product price','Normal shipping'],
            'price_table_rows'=>[['1–9','7.00','0.80'],['10+','5.75','0.45']],'price_table_highlight_column'=>1,
        ]);
        $p->priceTiers()->createMany([
            ['label'=>'1–9','minimum_quantity'=>1,'maximum_quantity'=>9,'unit_price'=>7,'sort_order'=>1],
            ['label'=>'10+','minimum_quantity'=>10,'unit_price'=>5.75,'sort_order'=>2],
        ]);
        $p->shippingMethods()->create(['name'=>'Normal shipping','code'=>'normal','charge_type'=>'price_table','price_adjustment'=>0,
            'minimum_days'=>1,'maximum_days'=>4,'is_default'=>true,'is_active'=>true]);
        $headers=['Quantity','Product price','Normal shipping'];
        ProductMarketPricing::sync($p,['GBP','USD','CAD'],'GBP', [
            'USD'=>['general'=>['headers'=>$headers,'rows'=>[['1+','8.25','0.61']],'highlight_column'=>1]],
            'CAD'=>['general'=>['headers'=>$headers,'rows'=>[['1+','9.50','1.05']],'highlight_column'=>1]],
        ]);
        $this->withSession([MarketContext::SESSION_KEY=>null]);
        self::assertSame('GBP', MarketContext::current());
        self::assertSame('GBP', MarketContext::defaultCurrency());
        foreach (['GBP'=>[57.5,4.5,'£4.50'],'USD'=>[82.5,6.1,'$6.10'],'CAD'=>[95.0,10.5,'C$10.50']] as $currency=>[$subtotal,$shipping,$shippingDisplay]) {
            $this->withSession([MarketContext::SESSION_KEY=>$currency]);
            $this->post(route('cart.items.store'),$this->payload($p,10,$currency))->assertSessionHasNoErrors();
            $cart=app(CartService::class)->summary();
            self::assertSame($currency,$cart['currency']);
            self::assertSame($subtotal,$cart['subtotal']);
            self::assertSame($shipping,$cart['shipping']);
            self::assertSame($shippingDisplay,$cart['items'][0]['customization']['fulfillment']['shipping']['display_amount']);
            self::assertTrue($cart['checkout_ready']);
        }
        config(['payments.gateways.stripe.currency'=>'GBP','payments.gateways.stripe.storefront_currencies'=>'GBP,USD']);
        self::assertFalse(StorefrontPaymentCurrencies::stripeAccepts('CAD'));
        config(['payments.gateways.stripe.storefront_currencies'=>'GBP,USD,CAD']);
        self::assertTrue(StorefrontPaymentCurrencies::stripeAccepts('CAD'));
        self::assertSame('GBP',config('payments.gateways.stripe.currency'));
        self::assertSame(['CAD','GBP','USD'],ShoppingCart::query()->where('status','active')->orderBy('currency')->pluck('currency')->all());
        self::assertSame('5.75',(string) $p->fresh()->base_price);
        Http::preventStrayRequests(); Mail::fake(); Bus::fake();
        config(['storefront.checkout_enabled'=>true,'payments.gateways.stripe.driver'=>PaymentGateway::class]);
        $gateway=$this->createMock(PaymentGateway::class);
        $gateway->method('configured')->willReturn(true);
        $gateway->method('code')->willReturn('stripe');
        $gateway->expects(self::once())->method('createCheckout')->willReturnCallback(function (Order $order,OrderPayment $payment): GatewayRedirect {
            self::assertSame('CAD',$order->currency);
            self::assertSame('CAD',$payment->currency);
            self::assertSame('105.50',(string)$payment->amount);
            return new GatewayRedirect('https://payment.example.test/session/cad','cs_test_cad','cs_test_cad');
        });
        app()->instance(PaymentGateway::class,$gateway);
        $customer=User::factory()->create(['role'=>'customer','is_active'=>true]);
        app(CartService::class)->claimSessionCart($customer);
        $this->actingAs($customer)->withSession([MarketContext::SESSION_KEY=>'CAD',EnforceCustomerSessionVersion::SESSION_KEY=>(int)$customer->auth_session_version]);
        $svc=app(CheckoutService::class);
        $info=['email'=>$customer->email,'first_name'=>'Test','last_name'=>'Buyer','phone'=>'+14165550100','shipment_plan'=>'together'];
        $svc->storeInformation($info,$customer);
        $svc->storeShippingAddress($info+['address_choice'=>'new','address_line_1'=>'123 Example Street','city'=>'Toronto','state'=>'Ontario','country'=>'Canada','postal_code'=>'M5V 2T6'],$customer);
        $page=$svc->pageData($customer,reviewing:true);
        self::assertSame(105.5,$page['summary']['total']);
        $submit=['market_currency'=>'CAD','idempotency_key'=>$page['orderIdempotencyKey'],'billing_same_as_shipping'=>1,'payment_method'=>'stripe','terms'=>1,'confirm_details'=>1];
        config(['payments.gateways.stripe.storefront_currencies'=>'GBP,USD']);
        $this->post(route('checkout.place-order.submit'),$submit)->assertSessionHasErrors('payment_method');
        self::assertSame(0,Order::count());
        config(['payments.gateways.stripe.storefront_currencies'=>'GBP,USD,CAD']);
        $this->post(route('checkout.place-order.submit'),$submit)->assertSessionHasNoErrors()->assertRedirect('https://payment.example.test/session/cad');
        self::assertSame('CAD',Order::query()->sole()->currency);
        $order=Order::query()->sole();
        $this->withSession([MarketContext::SESSION_KEY=>'GBP']);
        self::assertSame('CAD',$order->fresh()->currency);
        self::assertSame('105.50',(string)$order->fresh()->grand_total);
    }

    public function test_missing_regional_remote_band_is_not_inferred_from_a_different_band_or_cart_item(): void
    {
        $line = ['quantity'=>10, 'product'=>['currency'=>'GBP'],'shipping_pricing'=>[
            'table'=>['headers'=>['Quantity','Product price','Normal shipping','Remote area surcharge'], 'rows'=>[['1–15','5.00','0.20','4.50']]],
            'method'=>['id'=>'normal','label'=>'Normal shipping','price_source'=>'price_table']]];
        $other = $line;
        $other['shipping_pricing']['table']['rows'] = [['1+','4.00','0.30','6.00']];
        $single = \App\Support\OrderShippingCharges::forCart([$line]);
        self::assertSame(4.5,$single['remote_rate']);
        $both = \App\Support\OrderShippingCharges::forCart([$line,$other]);
        self::assertSame(5.0,$both['shipping']);
        self::assertNull($both['remote_rate']); // Combined quantity 20 is outside the first book.
    }

    public function test_storefront_presentment_requires_merchant_opt_in_and_does_not_change_direct_invoice_currency(): void
    {
        config(['payments.gateways.stripe.currency'=>'USD','payments.gateways.stripe.storefront_currencies'=>'']);
        self::assertTrue(StorefrontPaymentCurrencies::stripeAccepts('USD'));
        self::assertFalse(StorefrontPaymentCurrencies::stripeAccepts('GBP'));
        config(['payments.gateways.stripe.storefront_currencies'=>' USD, gbp ']);
        self::assertTrue(StorefrontPaymentCurrencies::stripeAccepts('GBP'));
        self::assertFalse(StorefrontPaymentCurrencies::stripeAccepts('EUR'));
        self::assertSame('USD',config('payments.gateways.stripe.currency'));
        $table=['headers'=>['Quantity','Unit price'],'rows'=>[['10–25','3.00'],['50+','2.00']]];
        self::assertNull(PriceTableUnitPrice::forQuantity($table,5,exactBand:true));
        self::assertNull(PriceTableUnitPrice::forQuantity($table,30,exactBand:true));
        self::assertSame(2.0,PriceTableUnitPrice::forQuantity($table,50,exactBand:true));
    }
}
