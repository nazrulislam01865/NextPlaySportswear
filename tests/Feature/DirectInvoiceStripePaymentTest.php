<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Jobs\Payments\ProcessPaymentWebhook;
use App\Jobs\SendTransactionalEmail;
use App\Mail\TransactionalEmail;
use App\Models\DirectInvoice;
use App\Models\DirectInvoicePayment;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Services\Integrations\FlowTrack\FlowTrackOrderSyncManager;
use App\Services\Invoices\DirectInvoiceTokenService;
use App\Services\Order\OrderWorkflowService;
use App\Services\Payments\PaymentOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

final class DirectInvoiceStripePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'direct-invoices.enabled' => true,
            'storefront.checkout_enabled' => true,
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.currency' => 'GBP',
            'payments.gateways.stripe.presentment_currencies' => '',
            'payments.gateways.stripe.storefront_currencies' => '',
            'payments.gateways.stripe.secret_key' => 'sk_test_synthetic',
            'payments.gateways.stripe.webhook_secret' => 'whsec_synthetic',
            'flowtrack.enabled' => false,
            'mail.default' => 'array',
        ]);
        Storage::fake('local');
        Queue::fake();
        Http::preventStrayRequests();

        PaymentMethod::query()->updateOrCreate(['code' => 'fixture-invoice-card'], [
            'name' => 'Fixture Card', 'provider' => 'stripe', 'payment_type' => 'credit_card',
            'is_active' => true, 'is_online' => true, 'requires_provider_redirect' => true,
            'requires_manual_review' => false, 'allows_saved_methods' => false,
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_new_invoice_customer_sets_password_once_and_can_pay_and_view_linked_order(): void
    {
        config(['security.email_verification.enabled' => false,
            'transactional_email.enabled' => true, 'transactional_email.delivery.mode' => 'queue',
            'transactional_email.queue.enabled' => true, 'transactional_email.critical.password_reset_sync' => false]);
        \Illuminate\Support\Facades\Event::fake([\Illuminate\Auth\Events\Verified::class]);
        $invoices = app(\App\Services\Invoices\DirectInvoiceService::class);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $draft = $invoices->saveDraft($this->manualDraft('New.Buyer@example.test'), $admin);
        $this->assertNull($draft->user_id);
        $this->assertDatabaseMissing('users', ['email' => 'new.buyer@example.test']);
        $invoice = $invoices->issue($draft, $draft->revision, $admin)->fresh();
        $customer = $invoice->user()->firstOrFail();
        $this->assertSame('new.buyer@example.test', $customer->email);
        $this->assertSame('New Invoice Buyer', $customer->name);
        $this->assertTrue($customer->invoice_account_setup_pending);
        $this->assertNull($customer->email_verified_at);
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($invoice));
        $primaryLink = app(DirectInvoiceTokenService::class)->url($invoice);
        $reviewUrl = route('direct-invoices.show', ['number' => $invoice->number]);
        $this->get($primaryLink)->assertRedirect(route('direct-invoices.lookup'))
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Your invoice link is valid.'));
        $this->get(route('direct-invoices.lookup'))->assertOk()
            ->assertSee('complete the one-time password setup')
            ->assertSee('No payment has started.')
            ->assertDontSee($invoice->number)
            ->assertDontSee($invoice->customer_name)
            ->assertDontSee($invoice->customer_email);
        $this->assertNull(session()->get('direct_invoice_access'));
        $this->assertGuest('web');
        $this->get($reviewUrl)->assertNotFound();
        $this->post(route('direct-invoices.checkout', ['number' => $invoice->number]), ['agree' => true])->assertNotFound();
        $this->get(route('direct-invoices.download', ['number' => $invoice->number]))->assertNotFound();
        $this->assertDatabaseCount('direct_invoice_payments', 0);
        // Only a currently valid exact token discloses the next-step guidance.
        $this->get(route('direct-invoices.token', ['token' => str_repeat('f', 64)]))
            ->assertRedirect(route('direct-invoices.lookup'))
            ->assertSessionHas('status', 'This secure invoice link cannot be used. Please contact NextPlay Sales for assistance.');
        $expiry = $invoice->token_expires_at;
        $invoice->update(['token_expires_at' => now()->subSecond()]);
        $this->get($primaryLink)->assertRedirect(route('direct-invoices.lookup'))
            ->assertSessionHas('status', 'This secure invoice link cannot be used. Please contact NextPlay Sales for assistance.');
        $invoice->update(['token_expires_at' => $expiry]);
        $provisioner = app(\App\Services\Invoices\DirectInvoiceCustomerProvisioner::class);
        $link = $provisioner->passwordSetupLink($invoice);
        $this->assertNotNull($link);
        $this->assertNull($provisioner->passwordSetupLink($invoice));
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->assertTrue(\Illuminate\Support\Facades\Password::broker('users')->tokenExists($customer, $token));
        $this->assertNotSame($token, \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $customer->email)->value('token'));
        $this->get($link)->assertOk();
        $payload = ['token' => $token, 'email' => $customer->email, 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
        $this->post(route('password.store'), $payload)->assertRedirect(route('login'));
        $customer->refresh();
        $this->assertFalse($customer->invoice_account_setup_pending);
        $this->assertNotNull($customer->email_verified_at);
        \Illuminate\Support\Facades\Event::assertDispatchedTimes(\Illuminate\Auth\Events\Verified::class, 1);
        $this->post(route('password.store'), $payload)->assertSessionHasErrors('email');
        $this->assertNull($provisioner->passwordSetupLink($invoice));
        $this->get($primaryLink)->assertRedirect($reviewUrl);
        $this->get($reviewUrl)->assertOk()->assertSee('data-direct-invoice-payment', false);
        $this->assertGuest('web');
        $this->post(route('login.store'), ['email' => $customer->email, 'password' => 'NewPassword123!'])->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($customer, 'web');
        $this->get(route('direct-invoices.show', ['number' => $invoice->number]))->assertOk()->assertSee('data-direct-invoice-payment', false);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'newbuyer'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $order = $invoice->order()->firstOrFail();
        foreach (['order.customer-placed', 'payment.customer-received'] as $key) {
            $notification = Queue::pushed(SendTransactionalEmail::class, fn ($job) => $job->message->key === $key)->sole();
            $this->assertSame($order->id, $notification->message->metadata['order_id']);
        }
        $this->assertSame($customer->id, $order->user_id);
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee($order->order_number);
    }

    public function test_invoice_manual_email_reuses_matching_account_and_never_overwrites_or_duplicates(): void
    {
        $invoices = app(\App\Services\Invoices\DirectInvoiceService::class);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $existing = User::factory()->create(['name' => 'Existing Name', 'email' => 'returning@example.test',
            'role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $hash = $existing->password;
        $draft = $invoices->saveDraft($this->manualDraft('RETURNING@example.test'), $admin);
        $invoice = $invoices->issue($draft, $draft->revision, $admin)->fresh();
        $this->assertSame($existing->id, $invoice->user_id);
        $this->assertSame('Existing Name', $existing->fresh()->name);
        $this->assertSame($hash, $existing->fresh()->password);
        $this->assertFalse($existing->fresh()->invoice_account_setup_pending);
        $this->assertNull(app(\App\Services\Invoices\DirectInvoiceCustomerProvisioner::class)->passwordSetupLink($invoice));
        foreach ([
            ['email' => 'admin-conflict@example.test', 'role' => 'super_admin', 'is_active' => true],
            ['email' => 'inactive@example.test', 'role' => 'customer', 'is_active' => false],
            ['email' => 'unverified@example.test', 'role' => 'customer', 'is_active' => true, 'email_verified_at' => null],
        ] as $attrs) {
            $collision = User::factory()->create($attrs);
            $blocked = $invoices->saveDraft($this->manualDraft(strtoupper($collision->email)), $admin);
            try {
                $invoices->issue($blocked, $blocked->revision, $admin);
                $this->fail('Existing conflicting account must not issue.');
            } catch (ValidationException) {
                $this->assertSame('draft', $blocked->fresh()->status);
                $this->assertNull($blocked->fresh()->user_id);
                $this->assertFalse($blocked->emails()->exists());
                $this->assertSame(1, User::query()->whereRaw('LOWER(email) = ?', [strtolower($collision->email)])->count());
            }
        }

        // Two drafts initially see no account; issuance serializes the second
        // against the newly provisioned pending identity, not a duplicate.
        $one = $invoices->saveDraft($this->manualDraft('race@example.test'), $admin);
        $two = $invoices->saveDraft($this->manualDraft('RACE@example.test'), $admin);
        $first = $invoices->issue($one, $one->revision, $admin)->fresh();
        $pending = $first->user()->firstOrFail();
        $broker = \Illuminate\Support\Facades\Password::broker('users');
        $userRequestedToken = $broker->createToken($pending);
        $second = $invoices->issue($two, $two->revision, $admin)->fresh();
        $this->assertSame($first->user_id, $second->user_id);
        $this->assertSame(1, User::where('email', 'race@example.test')->count());
        $this->assertNull(app(\App\Services\Invoices\DirectInvoiceCustomerProvisioner::class)->passwordSetupLink($second));
        $this->assertTrue($broker->tokenExists($pending, $userRequestedToken));
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($second));
    }

    private function manualDraft(string $email): array
    {
        return [
            'customer_name' => 'New Invoice Buyer', 'customer_email' => $email, 'country' => 'GB',
            'billing_address' => 'London synthetic address', 'shipping_address' => 'London synthetic address',
            'currency' => 'GBP', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(7)->toDateString(),
            'shipping' => '0.00', 'remote_fee' => '0.00', 'discount' => '0.00', 'tax_rate' => '0.00',
            'deposit_percent' => 100, 'terms' => 'Payment due as agreed.',
            'items' => [['source_type' => 'custom', 'item_type' => 'regular', 'name' => 'Synthetic kit', 'quantity' => 5,
                'unit_price' => '10.00', 'specifications' => []]],
        ];
    }

    public function test_issued_remote_postcode_snapshot_survives_rule_change_and_zero_negotiated_fee(): void
    {
        $owner=User::factory()->create(['role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $invoices=app(\App\Services\Invoices\DirectInvoiceService::class);
        $input=array_replace($this->manualDraft($owner->email),['user_id'=>$owner->id,'customer_name'=>$owner->name,'country'=>'US',
            'shipping_address'=>'Fixture Street, Anchorage AK 99601','postal_code'=>'99601','city'=>'Anchorage','state'=>'AK']);
        $draft=$invoices->saveDraft($input,$admin);
        $this->assertFalse($draft->is_remote_area);
        $this->assertSame(1,substr_count($draft->deliveryAddressText(),'99601'));
        $rule=\App\Models\RuralAreaSurcharge::query()->create(app(\App\Services\Shipping\RemoteAreaSurchargeNormalizer::class)->toModelPayload([
            'carrier'=>'UPS','country'=>'United States','iata_code'=>'US','postal_code_low'=>'99500','postal_code_high'=>'99999',
            'origin_surcharge'=>'No','destination_surcharge'=>'Remote Area Surcharge','extra_charge'=>20,'is_active'=>true,
        ]));
        $invoice=$invoices->issue($draft,$draft->revision,$admin)->fresh();
        $this->assertTrue($invoice->is_remote_area); // rule was added after save, evaluated immediately before issuance
        $this->assertSame(0,$invoice->remote_fee_minor);
        $this->assertSame($draft->total_minor,$invoice->total_minor);
        $this->assertStringContainsString('99601',$invoices->document($invoice));
        $rule->update(['is_active'=>false]); // payment time must use the issued snapshot, not mutable master data
        $this->fakeCheckout(fn($params)=>$this->sessionFromParams($params,'remotepostcode'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt=$invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt,'checkout.session.completed'));
        $order=$invoice->order()->firstOrFail();
        $this->assertTrue($order->is_remote_area);
        $this->assertSame('99601',data_get($order->shipping_address,'address.postal_code'));
        $this->assertSame('Anchorage',data_get($order->shipping_address,'address.city'));
        $this->assertSame(0.0,(float)$order->rural_surcharge_total);
        $this->expectException(\LogicException::class);
        $invoice->update(['postal_code'=>'10001','is_remote_area'=>false]);
    }

    public function test_remote_order_classification_is_independent_of_manual_fee_and_preserves_legacy_fallback(): void
    {
        $owner=User::factory()->create(['role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $invoices=app(\App\Services\Invoices\DirectInvoiceService::class);
        $calls=0;
        $this->fakeCheckout(function($params) use (&$calls) {return $this->sessionFromParams($params,'remotefee'.(++$calls));},2);
        foreach ([['postal_code'=>'10001','expected'=>false],['postal_code'=>null,'expected'=>true]] as $scenario) {
            $input=array_replace($this->manualDraft($owner->email),['user_id'=>$owner->id,'customer_name'=>$owner->name,'country'=>'US',
                'postal_code'=>$scenario['postal_code'],'remote_fee'=>'3.50']);
            $invoice=$invoices->issue($invoices->saveDraft($input,$admin),1,$admin)->fresh();
            $this->assertSame($scenario['postal_code']===null?null:false,$invoice->is_remote_area);
            app(DirectInvoicePaymentService::class)->checkout($invoice);
            $this->runEvent($this->verifiedEvent($invoice->payments()->firstOrFail(),'checkout.session.completed'));
            $order=$invoice->order()->firstOrFail();
            $this->assertSame($scenario['expected'],$order->is_remote_area);
            $this->assertSame(3.5,(float)$order->rural_surcharge_total);
        }
    }

    public function test_verified_advance_creates_one_order_balance_receipt_updates_it_and_preserves_artwork(): void
    {
        config(['transactional_email.delivery.mode' => 'queue', 'transactional_email.recipients.orders' => 'team@example.test']);
        $isReceipt = fn (SendTransactionalEmail $job) => $job->message->key === 'payment.customer-received';
        config(['flowtrack.enabled' => true, 'flowtrack.queue.enabled' => true]);
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner, true);
        $service = app(DirectInvoicePaymentService::class);
        $calls = 0;
        $this->fakeCheckout(function ($params) use (&$calls, $invoice): array {
            $calls++;
            $expected = 34500;
            $this->assertSame($expected, $params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('gbp', $params['line_items'][0]['price_data']['currency']);
            $this->assertSame((string) $invoice->id, $params['metadata']['direct_invoice_id']);
            $this->assertSame($params['metadata'], $params['payment_intent_data']['metadata']);
            return $this->sessionFromParams($params, 'capture'.$calls);
        }, 2);

        $this->assertSame('https://checkout.stripe.com/c/pay/fixturecapture1', $service->checkout($invoice));
        // Duplicate browser attempt returns same host/session without another provider create.
        $this->assertSame('https://checkout.stripe.com/c/pay/fixturecapture1', $service->checkout($invoice));
        $this->assertDatabaseCount('direct_invoice_payments', 1);
        $this->assertSame(0, Order::query()->where('direct_invoice_id', $invoice->id)->count());

        $attempt = $invoice->payments()->firstOrFail();
        $eventId = $this->verifiedEvent($attempt, 'checkout.session.completed', [
            'payment_status' => 'unpaid', 'status' => 'complete',
        ]);
        $this->runEvent($eventId);
        $this->assertSame('processing', $attempt->fresh()->status);
        $this->assertNull($invoice->order()->first());

        $paidEvent = $this->verifiedEvent($attempt, 'checkout.session.async_payment_succeeded');
        $this->runEvent($paidEvent);
        $this->runEvent($paidEvent); // persisted webhook replay ignored.
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed')); // distinct event, same checkout.
        $order = $invoice->order()->firstOrFail();
        $this->assertSame('partial', $invoice->fresh()->status);
        Queue::assertNotPushed(SendTransactionalEmail::class, $isReceipt);
        Queue::assertNotPushed(SendTransactionalEmail::class, fn ($job) => $job->message->key === 'payment.internal-received');
        $this->assertSame('partially_paid', $order->payment_status);
        $this->assertSame('design_review', $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(34500, $invoice->fresh()->paidMinor());
        $this->assertSame(34500, $invoice->fresh()->balanceMinor());
        $this->assertSame(34500, $order->financialState()['gross_captured_minor']);
        $this->assertSame(1, $order->payments()->count());
        $this->assertSame($order->payments()->first()->id, $attempt->fresh()->order_payment_id);
        $this->assertSame(1, Order::query()->where('direct_invoice_id', $invoice->id)->count());
        Queue::assertNotPushed(\App\Jobs\Integrations\SyncOrderToFlowTrack::class);
        $this->assertFalse($order->canPay());
        $this->assertFalse($order->invoiceArtworksReady());

        try {
            app(PaymentOrchestrator::class)->initiateOrderPayment($order, 'fixture-invoice-card', 'not-an-invoice-attempt');
            $this->fail('Ordinary order payment must not bypass direct invoice terms.');
        } catch (ValidationException) {
            $this->assertSame(1, $order->payments()->count());
        }
        try {
            app(FlowTrackOrderSyncManager::class)->syncNow($order);
            $this->fail('Partial invoice must not create downstream tasks.');
        } catch (\App\Exceptions\Integrations\FlowTrackIntegrationException) {
            $this->assertSame('partially_paid', $order->fresh()->payment_status);
        }

        $item = $order->items()->firstOrFail();
        $this->assertSame('Custom invoice fixture', $item->product_name);
        $this->assertSame('Navy', $item->selectedOptions()[0]['selected_values'][0]['label']);
        $this->assertSame('customer-artwork/direct-invoices/'.$invoice->id.'/fixture.png', $item->artworkFiles()[0]['path']);
        $download = route('account.orders.configuration-file', [$order, $item, 'artwork', 0]);
        $this->actingAsCustomer($owner)->get($download)->assertOk()->assertDownload('fixture.png');
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAsCustomer($other)->get($download)->assertForbidden();

        $this->assertSame('https://checkout.stripe.com/c/pay/fixturecapture2', $service->checkout($invoice->fresh()));
        $balance = $invoice->payments()->latest('id')->firstOrFail();
        $this->assertSame(34500, $balance->amount_minor);
        $balanceEvent = $this->verifiedEvent($balance, 'checkout.session.completed');
        $this->runEvent($balanceEvent);
        $this->runEvent($balanceEvent);
        $this->runEvent($this->verifiedEvent($balance, 'checkout.session.async_payment_succeeded'));
        Queue::assertPushed(\App\Jobs\Integrations\SyncOrderToFlowTrack::class, 1);
        Queue::assertPushed(\App\Jobs\Integrations\SyncOrderToFlowTrack::class,
            fn ($job) => (int) $job->orderId === (int) $order->id);
        $this->assertSame('paid', $invoice->fresh()->status);
        $receipt = Queue::pushed(SendTransactionalEmail::class, $isReceipt)->sole()->message;
        $staff = Queue::pushed(SendTransactionalEmail::class, fn ($job) => $job->message->key === 'payment.internal-received')->sole()->message;
        $this->assertSame($balance->fresh()->order_payment_id, $staff->metadata['settling_payment_id']);
        $this->assertSame($balance->fresh()->order_payment_id, $receipt->metadata['settling_payment_id']);
        $html = (new TransactionalEmail($receipt))->render();
        foreach (['Paid in full', '£690.00', '£0.00', 'Final payment reference', 'Fixture Card'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        Queue::assertNotPushed(SendTransactionalEmail::class,
            fn (SendTransactionalEmail $job) => $job->message->key === 'order.customer-status-updated');
        $this->assertSame(69000, $invoice->fresh()->paidMinor());
        $this->assertSame(0, $invoice->fresh()->balanceMinor());
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(2, $order->payments()->count());
        $this->assertSame(69000, $order->fresh()->financialState()['gross_captured_minor']);
        $this->assertSame(1, Order::query()->where('direct_invoice_id', $invoice->id)->count());
        $this->assertSame($order->id, $invoice->order()->first()->id);

        // A paid invoice with required artwork cannot be released by the admin
        // before an actual current proof is approved.
        try {
            app(OrderWorkflowService::class)->updateOrder($order->fresh(), $owner, [
                'status' => 'in_production', 'fulfillment_status' => 'unfulfilled',
            ]);
            $this->fail('Artwork approval is required for this invoice item.');
        } catch (ValidationException) {
            $this->assertSame('design_review', $order->fresh()->status);
        }
    }

    public function test_signed_mismatch_and_unverified_return_never_create_order_or_receipt(): void
    {
        $invoice = $this->invoice();
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'badamount'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->get(route('direct-invoices.return').'?session_id='.$attempt->provider_session_id)
            ->assertOk()->assertDontSee($invoice->number);
        $eventId = $this->verifiedEvent($attempt, 'checkout.session.completed', ['amount_total' => 1]);
        try {
            $this->runEvent($eventId);
            $this->fail('Forged amount in even a signed event cannot settle local order.');
        } catch (PaymentGatewayException) {
            $this->assertSame('failed', PaymentWebhookEvent::findOrFail($eventId)->status);
            $this->assertSame('processing', $attempt->fresh()->status);
            $this->assertSame(0, $invoice->fresh()->paidMinor());
            $this->assertNull($invoice->order()->first());
        }
        $this->signedPost($this->eventPayload($attempt, 'checkout.session.completed'), false)->assertStatus(400);
        $this->assertNull($invoice->order()->first());
    }

    public function test_authorized_return_renders_confirmed_result_only_from_persisted_receipt(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'result'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $order = $invoice->order()->firstOrFail();
        $reviewUrl = route('direct-invoices.show', ['number' => $invoice->number]);
        $returnUrl = route('direct-invoices.return').'?session_id='.$attempt->provider_session_id;
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAsCustomer($other)->get($returnUrl.'=&success=1')->assertOk()->assertViewHas('confirmed', false);
        $this->actingAsCustomer($other)->get($returnUrl)->assertOk()
            ->assertViewHas('resultState', 'unknown')->assertViewHas('invoice', null)
            ->assertViewHas('payment', null)->assertViewHas('orderUrl', null);
        $this->actingAsCustomer($owner)->get($returnUrl)->assertRedirect($reviewUrl);
        $this->get($reviewUrl)->assertOk()->assertViewIs('storefront.direct-invoices.status')
            ->assertViewHas('confirmed', true)->assertViewHas('resultState', 'confirmed')
            ->assertViewHas('payment', fn ($payment) => $payment->id === $attempt->id)
            ->assertViewHas('orderUrl', route('account.orders.show', $order))
            ->assertViewHas('reviewUrl', $reviewUrl)
            ->assertDontSee($attempt->provider_session_id);
        $this->get($reviewUrl)->assertOk()->assertViewIs('storefront.direct-invoices.review');

        // A risk arriving between provider return and clean result must win.
        $this->get($returnUrl)->assertRedirect($reviewUrl);
        $payload = $this->eventPayload($attempt, 'charge.dispute.created');
        $payload['data']['object'] = ['id' => 'dp_result', 'payment_intent' => $attempt->provider_payment_id, 'status' => 'needs_response'];
        $this->signedPost($payload)->assertOk();
        $this->get($reviewUrl)->assertOk()->assertViewIs('storefront.direct-invoices.status')
            ->assertViewHas('resultState', 'review')->assertViewHas('confirmed', false)
            ->assertViewHas('orderUrl', null);
        $this->assertSame(1, $invoice->order()->count());
    }

    public function test_authorized_return_shows_processing_and_expiry_without_claiming_payment(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'pendingresult'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $facts = $this->eventPayload($attempt, 'checkout.session.completed', ['status' => 'open', 'payment_status' => 'unpaid'])['data']['object'];
        $facts['livemode'] = false;
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('request')->willReturnCallback(function ($method, $url) use ($facts, $attempt): array {
            $this->assertSame('get', $method);
            $this->assertSame('/v1/checkout/sessions/'.$attempt->provider_session_id, parse_url($url, PHP_URL_PATH));
            return [json_encode($facts, JSON_THROW_ON_ERROR), 200, []];
        });
        ApiRequestor::setHttpClient($client);
        $returnUrl = route('direct-invoices.return').'?session_id='.$attempt->provider_session_id.'&success=1';
        $reviewUrl = route('direct-invoices.show', ['number' => $invoice->number]);
        $this->actingAsCustomer($owner)->get($returnUrl)->assertRedirect($reviewUrl);
        $this->get($reviewUrl)->assertOk()->assertViewIs('storefront.direct-invoices.status')
            ->assertViewHas('resultState', 'processing')->assertViewHas('confirmed', false)
            ->assertViewHas('orderUrl', null);
        $this->assertNull($invoice->order()->first());
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.expired', ['status' => 'expired', 'payment_status' => 'unpaid']));
        $this->get($returnUrl)->assertRedirect($reviewUrl);
        $this->get($reviewUrl)->assertOk()->assertViewIs('storefront.direct-invoices.status')
            ->assertViewHas('resultState', 'failed')->assertViewHas('confirmed', false)
            ->assertViewHas('orderUrl', null);
        $this->assertNull($invoice->order()->first());
        $this->assertSame(0, $invoice->paidMinor());
    }

    public function test_decline_keeps_attempt_and_verified_expiry_allows_retry_without_reuse_of_old_amount(): void
    {
        $invoice = $this->invoice();
        $service = app(DirectInvoicePaymentService::class);
        $calls = 0;
        $this->fakeCheckout(function ($params) use (&$calls): array {
            return $this->sessionFromParams($params, 'retry'.(++$calls));
        }, 2);
        $service->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();

        $failed = $this->eventPayload($attempt, 'payment_intent.payment_failed');
        $failed['data']['object'] = ['id' => $attempt->provider_payment_id, 'metadata' => $this->metadata($attempt), 'last_payment_error' => ['decline_code' => 'insufficient_funds']];
        $this->signedPost($failed)->assertOk();
        $this->runEvent(PaymentWebhookEvent::where('provider_event_id', $failed['id'])->value('id'));
        $this->assertSame('processing', $attempt->fresh()->status);
        $service->checkout($invoice);
        $this->assertDatabaseCount('direct_invoice_payments', 1);

        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.expired', ['status' => 'expired', 'payment_status' => 'unpaid']));
        $this->assertSame('expired', $attempt->fresh()->status);
        $this->assertSame('awaiting_payment', $invoice->fresh()->status);
        $this->assertNull($invoice->order()->first());
        $service->checkout($invoice->fresh());
        $this->assertDatabaseCount('direct_invoice_payments', 2);
        $this->assertNotSame($attempt->idempotency_key, $invoice->payments()->latest('id')->first()->idempotency_key);
    }

    public function test_dispute_holds_existing_order_and_prevents_further_payment(): void
    {
        $invoice = $this->invoice();
        app(DirectInvoicePaymentService::class)->canPay($invoice);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'dispute'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));

        $payload = $this->eventPayload($attempt, 'charge.dispute.created');
        $payload['data']['object'] = ['id' => 'dp_fixture', 'payment_intent' => $attempt->provider_payment_id, 'status' => 'needs_response'];
        $this->signedPost($payload)->assertOk();
        $this->runEvent(PaymentWebhookEvent::where('provider_event_id', $payload['id'])->value('id'));
        $this->assertTrue($attempt->fresh()->review_required);
        $this->assertSame('paid', $attempt->fresh()->status);
        $this->assertSame('on_hold', $invoice->order()->first()->status);
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($invoice->fresh()));
    }

    public function test_fully_paid_historical_pending_direct_order_reuses_unambiguous_saved_artwork_without_reupload(): void
    {
        config(['flowtrack.enabled' => false, 'transactional_email.enabled' => true,
            'transactional_email.delivery.mode' => 'queue', 'transactional_email.queue.enabled' => true]);
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner, true);
        $service = app(DirectInvoicePaymentService::class);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'legacyfull'.Str::random(8)), 2);
        $service->checkout($invoice);
        $this->runEvent($this->verifiedEvent($invoice->payments()->latest('id')->firstOrFail(), 'checkout.session.completed'));
        $service->checkout($invoice->fresh());
        $this->runEvent($this->verifiedEvent($invoice->payments()->latest('id')->firstOrFail(), 'checkout.session.completed'));
        $order = $invoice->order()->firstOrFail();
        $item = $order->items()->firstOrFail();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame($invoice->total_minor, $invoice->paidMinor());
        // Exact legacy default in reported screenshot class: paid, no external
        // ownership, never dispatched, integration disabled, pending DB default.
        $order->update(['flowtrack_sync_status' => 'pending', 'flowtrack_sync_attempts' => 0,
            'flowtrack_last_attempt_at' => null, 'flowtrack_synced_at' => null, 'flowtrack_sync_error' => null]);
        $custom = $item->customization;
        unset($custom['direct_invoice_item_id']);
        $item->update(['customization' => $custom]);
        $proofs = app(\App\Services\Artwork\ArtworkProofService::class);
        $available = $proofs->savedArtworkAvailability($order->fresh(), $item->fresh());
        $this->assertTrue($available['available']);
        $this->assertTrue($available['can_publish']);
        $this->assertSame(0, $available['files'][0]['index']);
        $this->assertSame('fixture.png', $available['files'][0]['name']);
        // Contradictory explicit source mapping must not use legacy fallback.
        $item->update(['customization' => [...$custom, 'direct_invoice_item_id' => 999999]]);
        $this->assertFalse($proofs->savedArtworkAvailability($order->fresh(), $item->fresh())['available']);
        $item->update(['customization' => $custom]);
        $alias = $item->replicate();
        $alias->save();
        $this->assertFalse($proofs->savedArtworkAvailability($order->fresh(), $item->fresh())['available']);
        $alias->delete();
        // A genuinely enabled integration, even for a formerly disabled local
        // order, can acquire ownership. It must not expose a local publish path.
        config(['flowtrack.enabled' => true]);
        $order->update(['flowtrack_sync_status' => 'disabled']);
        $blocked = $proofs->savedArtworkAvailability($order->fresh(), $item->fresh());
        $this->assertFalse($blocked['available']);
        $this->assertFalse($blocked['can_publish']);
        $this->assertStringContainsString('FlowTracker', $blocked['message']);
        config(['flowtrack.enabled' => false]);
        $order->update(['flowtrack_sync_status' => 'pending']);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id, 'proof_source' => 'saved', 'artwork_file_index' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $proof = $item->artworkProofs()->firstOrFail();
        $this->assertSame(1, $proof->version);
        $this->assertSame(\App\Models\ArtworkProof::PENDING, $proof->status);
        $this->assertFalse($order->invoiceArtworksReady());
        $this->actingAsCustomer($owner)->get(route('account.artwork.show', $proof))->assertOk()
            ->assertSee(route('account.artwork.changes', $proof), false);
    }

    public function test_admin_explicitly_sends_existing_invoice_artwork_and_customer_can_revise_before_full_payment(): void
    {
        config(['transactional_email.enabled' => true, 'transactional_email.delivery.mode' => 'queue',
            'transactional_email.queue.enabled' => true, 'flowtrack.enabled' => false]);
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner, true);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'proofdeposit'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $order = $invoice->order()->firstOrFail();
        $item = $order->items()->firstOrFail();
        $this->assertSame('partially_paid', $order->payment_status);
        $this->assertSame(0, $item->artworkProofs()->count()); // no automatic send
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $postUrl = route('admin.orders.artwork-proofs.store', $order);
        $payload = ['order_item_id' => $item->id, 'proof_source' => 'invoice', 'designer_notes' => 'Please review the invoice artwork.'];
        $this->actingAs($admin, 'admin')->get(route('admin.orders.show', $order))->assertOk()->assertSee('Use uploaded artwork');
        $this->post($postUrl, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $proof = $item->artworkProofs()->firstOrFail();
        $this->assertSame(1, $proof->version);
        $this->assertSame(\App\Models\ArtworkProof::PENDING, $proof->status);
        $this->assertStringStartsWith('artwork-proofs/'.$order->id.'/'.$item->id.'/invoice-source-', $proof->file_path);
        $this->assertNotSame($item->artworkFiles()[0]['path'], $proof->file_path);
        $this->assertSame(Storage::disk('local')->get($item->artworkFiles()[0]['path']), Storage::disk('local')->get($proof->file_path));
        $mailCount = fn () => Queue::pushed(\App\Jobs\SendTransactionalEmail::class, fn ($job) => $job->message->key === 'artwork.customer-proof-ready')->count();
        $this->assertSame(1, $mailCount());
        $this->post($postUrl, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $item->artworkProofs()->count());
        $this->assertSame(1, $mailCount());

        $this->actingAsCustomer($owner)->get(route('account.artwork.show', $proof))->assertOk()
            ->assertSee(route('account.artwork.changes', $proof), false);
        $this->post(route('account.artwork.approve', $proof), ['confirm' => true])->assertSessionHasErrors('proof');
        $this->assertSame(\App\Models\ArtworkProof::PENDING, $proof->fresh()->status);
        $this->post(route('account.artwork.changes.store', $proof), [
            'feedback' => 'Please change the collar colour.', 'priority' => 'normal', 'change_types' => ['color'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(\App\Models\ArtworkProof::REVISION, $proof->fresh()->status);

        $this->actingAs($admin, 'admin')->post($postUrl, [
            'order_item_id' => $item->id, 'proof_source' => 'upload',
            'proof_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('revision.png', base64_decode(self::PNG)."revision"),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $latest = $item->artworkProofs()->latest('version')->firstOrFail();
        $this->assertSame(2, $latest->version);
        $this->assertSame(\App\Models\ArtworkProof::PENDING, $latest->status);
        $this->assertSame(\App\Models\ArtworkProof::REVISION, $proof->fresh()->status);
        $this->assertSame(2, $mailCount());
        $this->post($postUrl, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $item->artworkProofs()->count());
        $this->assertSame(2, $mailCount());
        $this->assertSame('partially_paid', $order->fresh()->payment_status);
    }

    public function test_use_existing_invoice_artwork_rejects_wrong_item_corruption_oversize_and_financial_or_external_holds(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner, true);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'proofguard'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $order = $invoice->order()->firstOrFail();
        $item = $order->items()->firstOrFail();
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $postUrl = route('admin.orders.artwork-proofs.store', $order);
        $payload = ['order_item_id' => $item->id, 'proof_source' => 'invoice'];
        $otherOrder = $order->replicate(['direct_invoice_id', 'idempotency_key']);
        $otherOrder->order_number = 'NPS-OTHER-'.Str::random(12);
        $otherOrder->save();
        $otherItem = $item->replicate();
        $otherItem->order_id = $otherOrder->id;
        $otherItem->save();
        $this->post($postUrl, [...$payload, 'order_item_id' => $otherItem->id])->assertNotFound();
        $this->withSession(['_previous'=>['url'=>route('admin.notifications.feed')]])
            ->post($postUrl, [...$payload, 'proof_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('wrong.png', base64_decode(self::PNG))])
            ->assertRedirect(route('admin.orders.show', $order).'#order-artwork-proofs')->assertSessionHasErrors('proof_file');

        $original = $invoice->items()->firstOrFail();
        $path = $original->attachment['path'];
        $bytes = Storage::disk('local')->get($path);
        Storage::disk('local')->put($path, 'Corrupted source');
        $this->post($postUrl, $payload)->assertSessionHasErrors('proof_file');
        $meta = $original->attachment;
        $large = $bytes.str_repeat('0', 21 * 1024 * 1024);
        Storage::disk('local')->put($path, $large);
        \Illuminate\Support\Facades\DB::table('direct_invoice_items')->where('id', $original->id)->update([
            'attachment' => json_encode([...$meta, 'size' => strlen($large), 'sha256' => hash('sha256', $large)]),
        ]);
        unset($large);
        $this->post($postUrl, $payload)->assertSessionHasErrors('proof_file');
        Storage::disk('local')->put($path, $bytes);
        \Illuminate\Support\Facades\DB::table('direct_invoice_items')->where('id', $original->id)->update(['attachment' => json_encode($meta)]);

        $order->update(['flowtrack_sync_status' => 'syncing']);
        $this->post($postUrl, $payload)->assertSessionHasErrors('proof_file');
        $order->update(['flowtrack_sync_status' => 'pending', 'flowtrack_job_id' => 'linked-test-job']);
        $this->post($postUrl, $payload)->assertStatus(422);
        $order->update(['flowtrack_job_id' => null]);
        $attempt->update(['review_required' => true]);
        $this->post($postUrl, $payload)->assertSessionHasErrors('proof_file');
        $attempt->update(['review_required' => false]);
        // Synthetic corrupt status-only order cannot represent a verified receipt.
        \Illuminate\Support\Facades\DB::table('direct_invoice_payments')->where('id', $attempt->id)->update(['status' => 'pending']);
        $this->post($postUrl, $payload)->assertSessionHasErrors('proof_file');
        $this->assertSame(0, $item->artworkProofs()->count());
    }

    public function test_private_invoice_artwork_download_is_scoped_to_authorized_invoice_and_exact_item(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner, true);
        $second = $this->invoice($other, true);
        $item = $invoice->items()->firstOrFail();
        $secondItem = $second->items()->firstOrFail();
        $download = route('direct-invoices.artwork', ['number' => $invoice->number, 'itemId' => $item->id]);
        $this->get($download)->assertNotFound();
        $this->actingAsCustomer($other)->get($download)->assertNotFound();
        $this->actingAsCustomer($owner)->get(route('direct-invoices.show', ['number' => $invoice->number]))->assertOk()
            ->assertSee('Download artwork:')
            ->assertSee('fixture.png')
            ->assertSee($download, false)
            ->assertDontSee($item->attachment['path'], false);
        $response = $this->get($download)->assertOk()->assertDownload('fixture.png')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(base64_decode(self::PNG), $response->streamedContent());
        $this->get(route('direct-invoices.artwork', ['number' => $invoice->number, 'itemId' => $secondItem->id]))->assertNotFound();
        Storage::disk('local')->put($item->attachment['path'], 'Corrupted artwork');
        $this->get($download)->assertNotFound();
    }

    public function test_invoice_artwork_denies_pending_accounts_and_expired_or_revoked_bearer_links(): void
    {
        $pending = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => null]);
        $pending->forceFill(['invoice_account_setup_pending' => true])->save();
        $pendingInvoice = $this->invoice($pending, true);
        $pendingItem = $pendingInvoice->items()->firstOrFail();
        $pendingDownload = route('direct-invoices.artwork', ['number' => $pendingInvoice->number, 'itemId' => $pendingItem->id]);
        $this->get(app(DirectInvoiceTokenService::class)->url($pendingInvoice))->assertRedirect(route('direct-invoices.lookup'));
        $this->get($pendingDownload)->assertNotFound();

        // Historical invoice token grants this invoice, not another file/account.
        $legacy = $this->invoice(null, true);
        $item = $legacy->items()->firstOrFail();
        $download = route('direct-invoices.artwork', ['number' => $legacy->number, 'itemId' => $item->id]);
        $this->get($download)->assertNotFound();
        $this->get(app(DirectInvoiceTokenService::class)->url($legacy))->assertRedirect(route('direct-invoices.show', ['number' => $legacy->number]));
        $this->get($download)->assertOk()->assertDownload('fixture.png');
        $this->get($pendingDownload)->assertNotFound();
        $legacy->update(['token_expires_at' => now()->subSecond()]);
        $this->get($download)->assertNotFound();
    }

    public function test_token_scopes_pdf_and_checkout_to_one_invoice_and_revoked_links_lose_access(): void
    {
        $invoice = $this->invoice();
        $other = $this->invoice();
        $url = route('direct-invoices.download', ['number' => $invoice->number]);
        $this->get($url)->assertNotFound();
        $this->post(route('direct-invoices.find'), ['number' => $invoice->number, 'email' => $invoice->customer_email])
            ->assertRedirect(route('direct-invoices.lookup'));
        $this->get($url)->assertNotFound();
        $this->get(app(DirectInvoiceTokenService::class)->url($invoice))
            ->assertRedirect(route('direct-invoices.show', ['number' => $invoice->number]))
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($url)->assertDownload($invoice->number.'.pdf');
        $this->get(route('direct-invoices.download', ['number' => $other->number]))->assertNotFound();
        $this->post(route('direct-invoices.checkout', ['number' => $other->number]), ['agree' => true])->assertNotFound();
        $invoice->update(['token_expires_at' => now()->subSecond()]);
        $this->get($url)->assertNotFound();
    }

    public function test_invoice_switch_inherits_central_checkout_and_honors_explicit_overrides(): void
    {
        $read = <<<'PHP'
            require 'vendor/autoload.php';
            $config = require 'config/direct-invoices.php';
            echo json_encode($config['enabled']);
            PHP;
        foreach ([
            [false, false, 'false'],
            ['true', false, 'true'],
            ['false', false, 'false'],
            ['invalid', false, 'false'],
            ['true', 'false', 'false'],
            ['true', 'invalid', 'false'],
            ['false', 'true', 'true'],
            ['true', 'true', 'true'],
        ] as [$central, $direct, $expected]) {
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', $read], base_path(), [
                'STOREFRONT_CHECKOUT_ENABLED' => $central,
                'DIRECT_INVOICES_ENABLED' => $direct,
            ]);
            $process->mustRun();
            $this->assertSame($expected, $process->getOutput());
        }
    }

    public function test_admin_issuance_readiness_explains_exact_blocker_without_provider_calls(): void
    {
        $invoice = $this->invoice();
        $service = app(DirectInvoicePaymentService::class);
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($client);
        config(['direct-invoices.enabled' => true, 'storefront.checkout_enabled' => false]);
        $this->assertStringContainsString('central storefront checkout is paused', $service->issuanceIssue($invoice));
        config(['direct-invoices.enabled' => false, 'storefront.checkout_enabled' => true]);
        $this->assertStringContainsString('Direct invoice collection is disabled', $service->issuanceIssue($invoice));
        config(['direct-invoices.enabled' => true, 'payments.gateways.stripe.webhook_secret' => null]);
        $this->assertStringContainsString('central Stripe gateway is not ready', $service->issuanceIssue($invoice));
        config(['payments.gateways.stripe.webhook_secret' => 'whsec_synthetic']);
        try {
            \Stripe\Stripe::setVerifySslCerts(false);
            $this->assertStringContainsString('TLS verification', $service->issuanceIssue($invoice));
        } finally {
            \Stripe\Stripe::setVerifySslCerts(true);
        }
        config(['payments.gateways.stripe.secret_key' => 'sk_live_synthetic', 'app.url' => 'http://localhost']);
        $this->assertStringContainsString('Configure APP_URL', $service->issuanceIssue($invoice));
        config(['app.url' => 'https://nextplay.example.test']);
        \Illuminate\Support\Facades\URL::forceScheme('http');
        try {
            $this->assertStringContainsString('return URL is not HTTPS', $service->issuanceIssue($invoice));
            \Illuminate\Support\Facades\URL::forceScheme('https');
            $this->assertNull($service->issuanceIssue($invoice));
        } finally {
            \Illuminate\Support\Facades\URL::forceScheme(null);
            config(['payments.gateways.stripe.secret_key' => 'sk_test_synthetic', 'app.url' => 'http://localhost']);
        }
        config(['payments.gateways.stripe.currency' => 'USD']);
        $this->assertStringContainsString('is not enabled for Stripe presentment', $service->issuanceIssue($invoice));
        config(['payments.gateways.stripe.currency' => 'GBP']);
        PaymentMethod::query()->where('provider', 'stripe')->update(['maximum_total' => 1]);
        $this->assertStringContainsString('outside the active Stripe payment method limits', $service->issuanceIssue($invoice));
        $this->assertDatabaseCount('direct_invoice_payments', 0);
    }

    public function test_gbp_and_usd_invoices_issue_and_settle_independently_without_conversion(): void
    {
        config(['payments.gateways.stripe.presentment_currencies'=>'GBP,USD']);
        $owner = User::factory()->create(['role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $admin = User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $invoices=app(\App\Services\Invoices\DirectInvoiceService::class);
        $service=app(DirectInvoicePaymentService::class);
        $issued=[];
        foreach (['GBP','USD'] as $currency) {
            $draft=$invoices->saveDraft(array_replace($this->manualDraft($owner->email),['currency'=>$currency,'user_id'=>$owner->id,
                'customer_name'=>$owner->name,'deposit_percent'=>50]),$admin);
            $this->assertNull($service->issuanceIssue($draft));
            $issued[$currency]=$invoices->issue($draft,$draft->revision,$admin)->fresh();
            $this->assertSame($currency,$issued[$currency]->currency);
            $this->assertSame(2500,$issued[$currency]->required_minor);
            $this->assertSame(5000,$issued[$currency]->total_minor);
            $this->assertTrue($service->canPay($issued[$currency]));
        }
        $seen=[];$counter=0;
        $this->fakeCheckout(function ($params) use (&$seen,&$counter) {
            $line=$params['line_items'][0]['price_data'];
            $seen[]=[$line['currency'],$line['unit_amount']];
            $this->assertContains($params['adaptive_pricing']['enabled'],[false,'false',0,'0']);
            return $this->sessionFromParams($params,'multi'.(++$counter));
        },4);
        foreach ($issued as $invoice) {
            $service->checkout($invoice);
            $attempt=$invoice->payments()->firstOrFail();
            $this->assertSame($invoice->currency,$attempt->currency);
            $this->assertSame(2500,$attempt->amount_minor);
            $this->runEvent($this->verifiedEvent($attempt,'checkout.session.completed'));
            $this->assertSame('partial',$invoice->fresh()->status);
            $this->assertSame($invoice->currency,$invoice->order()->firstOrFail()->currency);
        }
        foreach ($issued as $currency=>$invoice) {
            $service->checkout($invoice->fresh());
            $balance=$invoice->payments()->latest('id')->firstOrFail();
            $this->assertSame($currency,$balance->currency);
            $this->assertSame(2500,$balance->amount_minor);
            if ($currency==='USD') {
                // A verified pending USD receipt remains valid after USD is removed from allowed presentment.
                config(['payments.gateways.stripe.presentment_currencies'=>'GBP']);
                $this->assertFalse($service->canPay($invoice->fresh()));
                $event=$this->verifiedEvent($balance,'checkout.session.completed',['currency'=>'gbp']);
                try { $this->runEvent($event); $this->fail('Wrong denomination cannot settle a USD receipt.'); }
                catch (PaymentGatewayException) { $this->assertSame('processing',$balance->fresh()->status); }
            }
            $event=$this->verifiedEvent($balance,'checkout.session.completed');
            $this->runEvent($event);$this->runEvent($event);
            $this->assertSame('paid',$invoice->fresh()->status);
            $this->assertSame(5000,$invoice->fresh()->paidMinor());
            $order=$invoice->order()->firstOrFail();
            $this->assertSame($currency,$order->currency);
            $this->assertSame(2,$order->payments()->count());
            $this->assertSame(1,Order::query()->where('direct_invoice_id',$invoice->id)->count());
        }
        $this->assertSame([['gbp',2500],['usd',2500],['gbp',2500],['usd',2500]],$seen);
        $new=$invoices->saveDraft(array_replace($this->manualDraft($owner->email),['currency'=>'USD']),$admin);
        $this->assertStringContainsString('not enabled for Stripe presentment',$service->issuanceIssue($new));
    }

    public function test_disabled_currency_existing_invoice_checkout_can_still_reconcile_on_authorized_return(): void
    {
        config(['payments.gateways.stripe.presentment_currencies'=>'GBP,USD']);
        $owner=User::factory()->create(['role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $invoices=app(\App\Services\Invoices\DirectInvoiceService::class);
        $draft=$invoices->saveDraft(array_replace($this->manualDraft($owner->email),['currency'=>'USD','user_id'=>$owner->id,
            'customer_name'=>$owner->name]),$admin);
        $invoice=$invoices->issue($draft,$draft->revision,$admin)->fresh();
        $service=app(DirectInvoicePaymentService::class);
        // Once issued, disabling an invoice currency in Master Data is not a change
        // to the agreed denomination. Provider presentment policy still applies.
        \App\Models\InvoiceCurrency::query()->whereKey('USD')->update(['storefront_enabled'=>false]);
        $this->assertTrue($service->canPay($invoice));
        $this->fakeCheckout(fn($params)=>$this->sessionFromParams($params,'historicalUSD'));
        $service->checkout($invoice);
        $attempt=$invoice->payments()->firstOrFail();

        config(['payments.gateways.stripe.presentment_currencies'=>'GBP']);
        // Presentment opt-out stops NEW attempts, but cannot invalidate an already-created provider session.
        $this->assertFalse($service->canPay($invoice->fresh()));
        $facts=$this->eventPayload($attempt,'checkout.session.completed')['data']['object']+['livemode'=>false,'url'=>null];
        $client=$this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('request')->willReturnCallback(function ($method,$url) use ($attempt,$facts) {
            $this->assertSame('get',$method);
            $this->assertSame('/v1/checkout/sessions/'.$attempt->provider_session_id,parse_url($url,PHP_URL_PATH));
            return [json_encode($facts,JSON_THROW_ON_ERROR),200,[]];
        });
        ApiRequestor::setHttpClient($client);
        $reviewUrl=route('direct-invoices.show',['number'=>$invoice->number]);
        $this->actingAsCustomer($owner)->get(route('direct-invoices.return').'?session_id='.$attempt->provider_session_id)->assertRedirect($reviewUrl);
        $this->get($reviewUrl)->assertOk()->assertViewHas('confirmed',true);
        $this->assertSame('USD',$attempt->fresh()->currency);
        $this->assertSame(5000,$invoice->fresh()->paidMinor());
        $this->assertSame('USD',$invoice->order()->firstOrFail()->currency);
        $this->assertSame(1,$invoice->order()->first()->payments()->count());
    }

    public function test_checkout_disabled_and_wrong_currency_cannot_start_provider_attempt(): void
    {
        $invoice = $this->invoice();
        $service = app(DirectInvoicePaymentService::class);
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($client);
        $reviewUrl = route('direct-invoices.show', ['number' => $invoice->number]);
        $this->get(app(DirectInvoiceTokenService::class)->url($invoice))->assertRedirect($reviewUrl);
        config(['storefront.checkout_enabled' => false]);
        $this->assertFalse($service->canPay($invoice));
        $this->get($reviewUrl)->assertOk()
            ->assertSee('Online payment is temporarily unavailable.')
            ->assertDontSee('data-direct-invoice-payment', false);
        config(['storefront.checkout_enabled' => true, 'payments.gateways.stripe.currency' => 'USD']);
        $this->assertFalse($service->canPay($invoice));
        $this->get($reviewUrl)->assertOk()
            ->assertSee('Online payment is currently unavailable in this invoice’s currency.')
            ->assertDontSee('data-direct-invoice-payment', false)
            ->assertDontSee('STRIPE_CURRENCY')
            ->assertDontSee('sk_test_synthetic');
        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('Online payment is currently unavailable in this invoice’s currency.');
        try {
            $service->checkout($invoice);
        } finally {
            $this->assertDatabaseCount('direct_invoice_payments', 0);
        }
    }

    public function test_stale_browser_expected_amount_currency_and_paid_state_never_start_payment(): void
    {
        $invoice = $this->invoice();
        $url = route('direct-invoices.checkout', ['number' => $invoice->number]);
        $this->get(app(DirectInvoiceTokenService::class)->url($invoice))->assertRedirect();
        $this->post($url, ['agree' => true, 'expected_amount_minor' => 1, 'expected_paid_minor' => 0, 'expected_currency' => 'GBP'])
            ->assertSessionHasErrors('payment');
        $this->post($url, ['agree' => true, 'expected_amount_minor' => 34500, 'expected_paid_minor' => 0, 'expected_currency' => 'USD'])
            ->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('direct_invoice_payments', 0);

        $this->fakeCheckout(function ($params): array {
            $this->assertSame(34500, $params['line_items'][0]['price_data']['unit_amount']);
            return $this->sessionFromParams($params, 'stale');
        });
        $oldForm = ['agree' => true, 'expected_amount_minor' => 34500, 'expected_paid_minor' => 0, 'expected_currency' => 'GBP'];
        $this->post($url, $oldForm + ['amount' => 1, 'currency' => 'USD'])->assertRedirect('https://checkout.stripe.com/c/pay/fixturestale');
        $this->runEvent($this->verifiedEvent($invoice->payments()->firstOrFail(), 'checkout.session.completed'));
        // Same 50% amount, different verified paid state: stale pre-deposit consent is invalid.
        $this->post($url, $oldForm)->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('direct_invoice_payments', 1);
    }

    public function test_dispute_before_provider_create_response_holds_later_verified_capture(): void
    {
        $invoice = $this->invoice();
        $attempt = $invoice->payments()->create([
            'payment_method_id' => PaymentMethod::where('code', 'fixture-invoice-card')->value('id'),
            'idempotency_key' => 'direct-invoice-prior-risk', 'currency' => 'GBP',
            'amount_minor' => 34500, 'provider_mode' => 'test', 'status' => 'pending',
            'expires_at' => now()->addMinutes(45), 'terms_accepted_at' => now(),
        ]);
        $payload = $this->eventPayload($attempt, 'charge.dispute.created');
        $payload['data']['object'] = ['id' => 'dp_earlyrisk', 'payment_intent' => 'pi_earlyrisk', 'status' => 'needs_response'];
        $this->signedPost($payload)->assertOk();
        $this->runEvent(PaymentWebhookEvent::where('provider_event_id', $payload['id'])->value('id'));
        $this->assertNull($attempt->fresh()->provider_payment_id);
        $this->assertDatabaseHas('direct_invoice_provider_holds', ['provider_payment_id' => 'pi_earlyrisk']);

        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed', [
            'id' => 'cs_test_earlyrisk', 'payment_intent' => 'pi_earlyrisk',
        ]));
        $this->assertSame('paid', $attempt->fresh()->status);
        $this->assertTrue($attempt->fresh()->review_required);
        $this->assertSame('provider_financial_review', $attempt->fresh()->review_reason);
        $this->assertSame('on_hold', $invoice->order()->first()->status);
        $this->assertSame(34500, $invoice->paidMinor());
        $this->assertSame(1, $invoice->order()->first()->payments()->count());
    }

    public function test_refund_before_order_capture_is_reconciled_later_and_retains_finance_hold(): void
    {
        $invoice = $this->invoice();
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'priorrefund'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $refundProvider = $this->mock(\App\Services\Payments\StripeRefundProvider::class);
        $refundProvider->shouldReceive('refund')->with('re_earlyrefund')->twice()->andReturn([
            'id' => 're_earlyrefund', 'livemode' => false, 'charge' => 'ch_earlyrefund',
            'amount' => 1000, 'currency' => 'gbp', 'status' => 'succeeded',
        ]);
        $refundProvider->shouldReceive('charge')->with('ch_earlyrefund')->twice()->andReturn([
            'id' => 'ch_earlyrefund', 'livemode' => false, 'currency' => 'gbp',
            'payment_intent' => $attempt->provider_payment_id,
            'amount' => 34500, 'amount_captured' => 34500, 'paid' => true, 'captured' => true,
        ]);
        $payload = $this->eventPayload($attempt, 'refund.created');
        // Only Charge reference supplied initially; the authenticated
        // provider refund/charge lookup resolves the durable intent mapping.
        $payload['data']['object'] = ['id' => 're_earlyrefund', 'charge' => 'ch_earlyrefund', 'status' => 'succeeded'];
        $this->signedPost($payload)->assertOk();
        $this->runEvent(PaymentWebhookEvent::where('provider_event_id', $payload['id'])->value('id'));
        $this->assertNull($invoice->order()->first());
        $this->assertDatabaseHas('stripe_refund_syncs', ['provider_refund_id' => 're_earlyrefund', 'exception_code' => 'unmatched_capture']);
        $this->assertDatabaseHas('direct_invoice_provider_holds', ['charge_id' => 'ch_earlyrefund', 'provider_payment_id' => $attempt->provider_payment_id]);

        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $this->assertSame('on_hold', $invoice->order()->first()->status);
        $this->assertSame(34500, $invoice->paidMinor());
        $this->assertSame(0, $invoice->refundMinor());

        // Existing scheduled read-only refund reconciliation can match the now
        // mirrored receipt. It never creates a new payment or new order.
        config(['payments.gateways.stripe.presentment_currencies'=>'USD']);
        app(\App\Services\Payments\StripeRefundSynchronizer::class)->syncRefund('re_earlyrefund');
        $this->assertSame(1000, $invoice->refundMinor());
        $this->assertSame(34500, $invoice->balanceMinor());
        $this->assertSame(1, $invoice->order()->first()->refunds()->count());
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($invoice->fresh()));
    }

    public function test_unrelated_unresolved_charge_is_not_global_invoice_hold_after_verified_charge_lookup(): void
    {
        $invoice = $this->invoice();
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'unrelated'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $payload = $this->eventPayload($attempt, 'charge.dispute.created');
        $payload['data']['object'] = ['id' => 'dp_unrelated', 'charge' => 'ch_othercharge', 'status' => 'needs_response'];
        $this->signedPost($payload)->assertOk(); // intentionally leave worker queued
        $this->assertDatabaseHas('direct_invoice_provider_holds', ['charge_id' => 'ch_othercharge', 'provider_payment_id' => null]);

        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('request')->willReturnCallback(function ($method, $url) use ($attempt): array {
            $this->assertSame('get', $method);
            $this->assertSame('/v1/payment_intents/'.$attempt->provider_payment_id, parse_url($url, PHP_URL_PATH));
            return [json_encode([
                'id' => $attempt->provider_payment_id, 'object' => 'payment_intent', 'livemode' => false,
                'status' => 'succeeded', 'amount_received' => 34500, 'currency' => 'gbp',
                'latest_charge' => 'ch_actualinvoice', 'metadata' => $this->metadata($attempt),
            ], JSON_THROW_ON_ERROR), 200, []];
        });
        ApiRequestor::setHttpClient($client);
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $this->assertFalse($attempt->fresh()->review_required);
        $this->assertSame('design_review', $invoice->order()->first()->status);
        $this->assertFalse($invoice->order()->first()->invoiceFinanceHold());
        $this->assertTrue(app(DirectInvoicePaymentService::class)->canPay($invoice->fresh()));
    }

    public function test_linked_customer_suspension_blocks_token_checkout_and_holds_capture_race(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
        $invoice = $this->invoice($owner);
        $token = app(DirectInvoiceTokenService::class)->url($invoice);
        $this->fakeCheckout(fn ($params) => $this->sessionFromParams($params, 'suspended'));
        app(DirectInvoicePaymentService::class)->checkout($invoice);
        $attempt = $invoice->payments()->firstOrFail();
        $owner->forceFill(['is_active' => false])->save();
        $this->get($token)->assertRedirect(route('direct-invoices.lookup'));
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($invoice->fresh()));
        $this->runEvent($this->verifiedEvent($attempt, 'checkout.session.completed'));
        $this->assertSame('paid', $attempt->fresh()->status);
        $this->assertSame('customer_account_review', $attempt->fresh()->review_reason);
        $this->assertSame('on_hold', $invoice->order()->first()->status);
    }

    public function test_invoice_gateway_uses_registry_and_requires_tls_verification(): void
    {
        $gateway = app(\App\Services\DirectInvoices\DirectInvoiceStripeGateway::class);
        $this->assertTrue($gateway->configured());
        $previous = config('payments.gateways.stripe.driver');
        config(['payments.gateways.stripe.driver' => \App\Payments\Gateways\ManualGateway::class]);
        $this->assertFalse($gateway->configured());
        config(['payments.gateways.stripe.driver' => $previous]);

        try {
            \Stripe\Stripe::setVerifySslCerts(false);
            $this->assertFalse($gateway->configured());
            $this->assertFalse(app(\App\Payments\PaymentGatewayManager::class)->isAvailable('stripe'));
        } finally {
            \Stripe\Stripe::setVerifySslCerts(true);
        }
        $this->assertTrue($gateway->configured());
        config(['payments.gateways.stripe.secret_key' => 'sk_live_synthetic', 'app.url' => 'http://localhost']);
        $this->assertFalse($gateway->configured());
    }

    public function test_uncertain_checkout_retry_reuses_the_same_attempt_key_and_parameters(): void
    {
        $invoice = $this->invoice();
        $service = app(DirectInvoicePaymentService::class);
        $requests = [];
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->exactly(2))->method('request')->willReturnCallback(
            function ($method, $url, $headers, $params) use (&$requests): array {
                $key = array_values(array_filter($headers, fn ($header) => str_starts_with(strtolower($header), 'idempotency-key:')));
                $this->assertCount(1, $key);
                $requests[] = [$key[0], $params];
                if (count($requests) === 1) {
                    throw new \RuntimeException('Synthetic connection interrupted.');
                }

                return [json_encode($this->sessionFromParams($params, 'retryuncertain'), JSON_THROW_ON_ERROR), 200, []];
            }
        );
        ApiRequestor::setHttpClient($client);
        try {
            $service->checkout($invoice);
            $this->fail('Expected interrupted provider request.');
        } catch (PaymentGatewayException) {
            $this->assertDatabaseCount('direct_invoice_payments', 1);
        }
        $this->assertSame('https://checkout.stripe.com/c/pay/fixtureretryuncertain', $service->checkout($invoice));
        $this->assertSame($requests[0], $requests[1]);
        $this->assertDatabaseCount('direct_invoice_payments', 1);
        $this->assertFalse($invoice->order()->exists());
    }

    private function invoice(?User $owner = null, bool $artwork = false): DirectInvoice
    {
        $invoice = DirectInvoice::create([
            'number' => 'NPS-PI-'.Str::upper(Str::random(12)), 'user_id' => $owner?->id,
            'customer_name' => $owner?->name ?? 'Synthetic customer', 'customer_email' => $owner?->email ?? 'invoice@example.test',
            'country' => 'GB', 'currency' => 'GBP', 'issue_date' => today(),
            'billing_address' => 'Fixture billing address', 'shipping_address' => 'Fixture shipping address',
            'subtotal_minor' => 64000, 'shipping_minor' => 5000, 'total_minor' => 69000,
            'required_minor' => 34500, 'deposit_percent' => 50, 'status' => 'draft',
        ]);
        $attachment = null;
        if ($artwork) {
            $path = 'customer-artwork/direct-invoices/'.$invoice->id.'/fixture.png';
            Storage::disk('local')->put($path, base64_decode(self::PNG));
            $attachment = ['path' => $path, 'original_name' => 'fixture.png', 'mime_type' => 'image/png', 'size' => 68];
        }
        $invoice->items()->create([
            'source_type' => 'custom', 'item_type' => 'regular', 'name' => 'Custom invoice fixture',
            'quantity' => 20, 'unit_price_minor' => 3200, 'line_total_minor' => 64000,
            'specifications' => [['label' => 'Colour', 'value' => 'Navy']], 'position' => 0,
            'attachment' => $attachment,
        ]);
        $path = 'direct-invoices/'.$invoice->id.'/fixture.pdf';
        $bytes = "%PDF-1.4\nfixture";
        Storage::disk('local')->put($path, $bytes);
        app(DirectInvoiceTokenService::class)->renew($invoice);
        $invoice->fill([
            'status' => 'awaiting_payment', 'issued_at' => now(),
            'pdf_path' => $path, 'pdf_sha256' => hash('sha256', $bytes),
        ])->save();

        return $invoice;
    }

    private function fakeCheckout(\Closure $response, int $count = 1): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->exactly($count))->method('request')->willReturnCallback(function ($method, $url, $headers, $params) use ($response): array {
            $this->assertSame('post', $method);
            $this->assertSame('/v1/checkout/sessions', parse_url($url, PHP_URL_PATH));
            $this->assertStringContainsString('direct-invoice-', implode("\n", $headers));
            return [json_encode($response($params), JSON_THROW_ON_ERROR), 200, []];
        });
        ApiRequestor::setHttpClient($client);
    }

    private function sessionFromParams(array $params, string $suffix): array
    {
        return [
            'id' => 'cs_test_fixture'.$suffix, 'object' => 'checkout.session',
            'mode' => 'payment', 'livemode' => false, 'status' => 'open', 'payment_status' => 'unpaid',
            'url' => 'https://checkout.stripe.com/c/pay/fixture'.$suffix, 'payment_intent' => 'pi_fixture'.$suffix,
            'amount_total' => $params['line_items'][0]['price_data']['unit_amount'],
            'currency' => $params['line_items'][0]['price_data']['currency'],
            'metadata' => $params['metadata'], 'client_reference_id' => $params['client_reference_id'],
        ];
    }

    private function metadata(DirectInvoicePayment $payment): array
    {
        return [
            'direct_invoice_id' => (string) $payment->direct_invoice_id,
            'direct_invoice_number' => $payment->invoice->number,
            'direct_invoice_payment_id' => (string) $payment->id,
        ];
    }

    private function eventPayload(DirectInvoicePayment $payment, string $eventType, array $changed = []): array
    {
        return [
            'id' => 'evt_fixture'.Str::random(18), 'object' => 'event', 'type' => $eventType, 'livemode' => false,
            'data' => ['object' => $changed + [
                'id' => $payment->provider_session_id, 'object' => 'checkout.session', 'mode' => 'payment',
                'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => $payment->provider_payment_id,
                'currency' => strtolower($payment->currency), 'amount_total' => $payment->amount_minor,
                'metadata' => $this->metadata($payment), 'client_reference_id' => $payment->invoice->number,
            ]],
        ];
    }

    private function signedPost(array $payload, bool $valid = true)
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$json, $valid ? 'whsec_synthetic' : 'whsec_wrong');
        return $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ], $json);
    }

    private function verifiedEvent(DirectInvoicePayment $payment, string $type, array $changed = []): int
    {
        $payload = $this->eventPayload($payment, $type, $changed);
        $this->signedPost($payload)->assertOk();
        $stored = PaymentWebhookEvent::where('provider_event_id', $payload['id'])->firstOrFail();
        $this->assertSame((string) $payment->id, data_get($stored->payload, 'data.object.metadata.direct_invoice_payment_id'));
        return $stored->id;
    }

    private function runEvent(int $id): void
    {
        (new ProcessPaymentWebhook($id))->handle(app(PaymentOrchestrator::class));
    }

    private function actingAsCustomer(User $user): self
    {
        return $this->withoutMiddleware(EnforceCustomerSessionVersion::class)->actingAs($user, 'web');
    }
}
