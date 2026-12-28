<?php

namespace Tests\Feature\Admin;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Jobs\SendDirectInvoiceEmail;
use App\Models\DirectInvoice;
use App\Models\CountryCallingCode;
use App\Models\InvoiceCurrency;
use App\Models\DirectInvoiceEmail;
use App\Models\Product;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceService;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DirectInvoiceDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('t',32)),
            'direct-invoices.enabled' => true,
            'transactional_email.enabled' => true,
            'transactional_email.delivery.mode' => 'queue',
            'storefront.checkout_enabled' => true,
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.secret_key' => 'sk_test_synthetic_domain_only',
            'payments.gateways.stripe.webhook_secret' => 'whsec_synthetic_domain_only',
            'payments.gateways.stripe.currency' => 'GBP',
        ]);
        PaymentMethod::query()->updateOrCreate(['code'=>'direct-invoice-qa'],[
            'name'=>'Synthetic test Stripe method','provider'=>'stripe','is_online'=>true,
            'requires_provider_redirect'=>true,'requires_manual_review'=>false,'is_active'=>true,
        ]);
        Queue::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function admin(): User { return User::factory()->create(['role'=>'super_admin','is_active'=>true]); }

    private function payload(array $items = []): array
    {
        return [
            'customer_name'=>'Test Buyer','customer_email'=>'buyer@example.test','company'=>'Test Club','customer_phone'=>'+44 7000000000',
            'country'=>'GB','reference'=>'QA synthetic','billing_address'=>'London QA Address','shipping_address'=>'London QA Address',
            'currency'=>'GBP','issue_date'=>now()->toDateString(),'due_date'=>now()->addDays(7)->toDateString(),
            'shipping'=>'50.00','remote_fee'=>'3.50','discount'=>'2.00','tax_rate'=>'20.00','deposit_percent'=>50,'terms'=>'Artwork approval required.',
            'items'=>$items ?: [
                ['source_type'=>'custom','item_type'=>'regular','name'=>'Test custom kit','sku'=>'  QA-CUSTOM-REF  ','quantity'=>20,'unit_price'=>'20.00','specifications'=>[['label'=>'Material','value'=>'Mesh']]],
                ['source_type'=>'custom','item_type'=>'sample','name'=>'Test sample','quantity'=>1,'unit_price'=>'2.01','specifications'=>[]],
            ],
        ];
    }

    private function invoice(): DirectInvoice
    {
        $this->actingAs($this->admin(),'admin')->post(route('admin.direct-invoices.store'),$this->payload())->assertSessionHasNoErrors();
        return DirectInvoice::query()->sole();
    }

    public function test_explicit_save_returns_list_and_preview_returns_validated_draft(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->post(route('admin.direct-invoices.store'), [...$this->payload(), 'intent'=>'save'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.direct-invoices.index'));
        $invoice = DirectInvoice::query()->sole();
        $this->assertSame('draft', $invoice->status);
        $this->put(route('admin.direct-invoices.update', $invoice), [
            ...$this->payload(), 'revision'=>$invoice->revision, 'intent'=>'preview',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.direct-invoices.show', $invoice));
        $this->get(route('admin.direct-invoices.show', $invoice))->assertOk()->assertSee('Review &amp; issue invoice', false);
        $this->assertDatabaseCount('direct_invoice_emails', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->get(route('admin.direct-invoices.index', ['q'=>'Test custom kit']))->assertOk()->assertSee($invoice->number);
    }

    public function test_draft_preview_and_issue_use_minor_units_and_archive_pdf_without_order_creation(): void
    {
        $invoice=$this->invoice();
        $this->assertEquals(40201,$invoice->subtotal_minor);
        $this->assertEquals('QA-CUSTOM-REF',$invoice->items()->first()->sku);
        $this->assertEquals(9070,$invoice->tax_minor);
        $this->assertEquals(54421,$invoice->total_minor);
        $this->assertEquals(27211,$invoice->required_minor);
        $this->assertEquals('draft',$invoice->status);
        $this->assertDatabaseCount('direct_invoice_emails',0);
        $this->assertDatabaseCount('orders',0);
        $this->get(route('admin.direct-invoices.show',$invoice))->assertOk()->assertSee('PROFORMA INVOICE');
        $this->get(route('admin.direct-invoices.index'))->assertOk()->assertSee($invoice->number);
        $this->get(route('admin.direct-invoices.edit',$invoice))->assertOk();
        $this->post(route('admin.direct-invoices.issue',$invoice))->assertSessionHasErrors(['revision','confirmed']);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision+1,'confirmed'=>1])->assertSessionHasErrors('invoice');
        $this->assertEquals('draft',$invoice->fresh()->status);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertEquals('awaiting_payment',$invoice->status);
        $this->assertEquals(auth('admin')->id(),$invoice->issued_by);
        $this->assertEquals(auth('admin')->id(),DirectInvoiceEmail::query()->sole()->queued_by);
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseCount('direct_invoice_emails',1);
        $this->get(route('admin.direct-invoice-emails.index'))->assertOk()->assertSee($invoice->number);
        $this->get(route('admin.direct-invoice-emails.show',DirectInvoiceEmail::query()->sole()))->assertOk()->assertSee($invoice->number);
        $this->get(route('admin.direct-invoices.transactions'))->assertOk();
        $this->assertNotNull($invoice->token_cipher);
        $this->assertNotEquals($invoice->token_hash,$invoice->token_cipher);
        $this->assertArrayNotHasKey('token_cipher',$invoice->toArray());
        $this->assertEquals($invoice->id,app(DirectInvoiceTokenService::class)->resolve($invoice->token_cipher)?->id);
        $pdf=app(DirectInvoiceService::class)->document($invoice);
        $this->assertStringStartsWith('%PDF-1.4',$pdf);
        $this->assertStringContainsString('GBP 544.21',$pdf);
        $this->assertStringNotContainsString($invoice->token_cipher,$pdf);
        $this->get(route('admin.direct-invoices.pdf',$invoice))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->put(route('admin.direct-invoices.update',$invoice),$this->payload()+['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors();
        $this->post(route('admin.direct-invoices.issue',$invoice))->assertSessionHasErrors();
        $this->assertDatabaseCount('direct_invoice_emails',1);
    }

    public function test_failed_validation_restores_only_submitted_public_catalogue_selections_and_friendly_errors(): void
    {
        $selected = Product::query()->create(['name'=>'Selected Jersey','slug'=>'qa-selected-jersey','sku'=>'QA-SELECTED','currency'=>'GBP','status'=>'active','is_active'=>true,'base_price'=>'25.00','minimum_quantity'=>25]);
        $unselected = Product::query()->create(['name'=>'Unselected Jersey','slug'=>'qa-unselected-jersey','sku'=>'QA-UNSELECTED','currency'=>'GBP','status'=>'active','is_active'=>true,'base_price'=>'25.00','minimum_quantity'=>25]);
        $this->actingAs($this->admin(), 'admin');
        $this->get(route('admin.direct-invoices.create'))->assertOk()->assertViewHas('oldItemCatalog', []);
        $payload = $this->payload([['source_type'=>'catalogue','item_type'=>'regular','product_id'=>$selected->id,'name'=>'Selected Jersey','quantity'=>0,'unit_price'=>'25.00']]);
        $payload['due_date'] = '';
        $this->withSession(['_previous'=>['url'=>route('admin.notifications.feed')]])
            ->post(route('admin.direct-invoices.store'), $payload)
            ->assertRedirect(route('admin.direct-invoices.create'))
            ->assertSessionHasErrors(['due_date'=>'Choose a due date.','items.0.quantity']);
        // A page's background notification request can arrive between a
        // validation redirect and its HTML GET. Errors and old input survive.
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials()
            ->getJson(route('admin.notifications.feed'), ['X-Requested-With'=>'XMLHttpRequest'])
            ->assertOk()->assertSessionHasErrors('due_date');
        $this->getJson(route('admin.direct-invoices.countries', ['q'=>'GB']), ['X-Requested-With'=>'XMLHttpRequest'])
            ->assertOk()->assertSessionHasErrors('items.0.quantity');
        $this->assertSame($selected->id, session('_old_input.items.0.product_id'));
        $actualErrors = session('errors');
        $response = $this->get(route('admin.direct-invoices.create'))->assertOk()->assertViewHas('oldItemCatalog', function ($records) use ($selected, $unselected) {
            return count($records) === 1 && ($records[$selected->id]['minimum_quantity'] ?? null) == 25
                && !isset($records[$unselected->id]);
        });
        // In-process view engine retains its prior shared error bag; validate
        // the actual bag explicitly and exercise HTTP redirect in browser QA.
        $html = $response->original->with('errors', $actualErrors)->render();
        $this->assertStringContainsString('Choose a due date.', $html);
        $this->assertStringContainsString('id="invoice-due-date-error"', $html);
        $this->assertStringNotContainsString('Please correct the highlighted information.', $html);
        $this->assertDatabaseCount('direct_invoices', 0);
    }

    public function test_catalog_identity_sample_and_regular_moq_are_server_side(): void
    {
        $product=Product::query()->create(['name'=>'Actual Jersey','slug'=>'actual-jersey','sku'=>'NPS-QA-JERSEY','currency'=>'GBP','status'=>'active','is_active'=>true,'base_price'=>'25.00','sample_available'=>true,'sample_charge'=>'58.00','minimum_quantity'=>25,'maximum_quantity'=>100]);
        $this->actingAs($this->admin(),'admin')->getJson(route('admin.direct-invoices.catalog',['q'=>'NPS-QA']))->assertOk()->assertJsonPath('results.0.sku','NPS-QA-JERSEY');
        $this->getJson(route('admin.direct-invoices.catalog',['q'=>'%_']))->assertOk()->assertExactJson(['results'=>[]]);
        $line=['source_type'=>'catalogue','item_type'=>'regular','product_id'=>$product->id,'name'=>'Forged name','sku'=>'FAKE','quantity'=>1,'unit_price'=>'25.00','specifications'=>[]];
        $this->post(route('admin.direct-invoices.store'),$this->payload([$line]))->assertSessionHasErrors('items.0.quantity');
        $line['item_type']='sample'; $line['unit_price']='58.00';
        $this->post(route('admin.direct-invoices.store'),$this->payload([$line]))->assertSessionHasNoErrors();
        $invoice=DirectInvoice::query()->sole();
        $this->assertEquals('NPS-QA-JERSEY',$invoice->items()->sole()->sku);
        $this->assertEquals('Actual Jersey',$invoice->items()->sole()->name);
        $this->assertEquals(5800,$invoice->items()->sole()->unit_price_minor);
        $product->update(['sample_available'=>false]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors();
        $this->assertEquals('draft',$invoice->fresh()->status);
    }

    public function test_feature_gate_and_cancel_are_safe_and_expired_link_renews(): void
    {
        $invoice=$this->invoice();
        config(['direct-invoices.enabled'=>false]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors();
        config(['direct-invoices.enabled'=>true]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $invoice->refresh(); $token=$invoice->token_cipher;
        $invoice->update(['token_expires_at'=>now()->subMinute()]);
        DirectInvoiceEmail::query()->update(['created_at'=>now()->subMinutes(5)]);
        $this->assertNull(app(DirectInvoiceTokenService::class)->resolve($token));
        $this->post(route('admin.direct-invoices.resend',$invoice))->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertNotEquals($token,$invoice->token_cipher);
        $this->assertNull(app(DirectInvoiceTokenService::class)->resolve($token));
        $new=$invoice->token_cipher;
        $this->post(route('admin.direct-invoices.cancel',$invoice))->assertSessionHasNoErrors();
        $this->assertNull(app(DirectInvoiceTokenService::class)->resolve($new));
        $this->assertEquals('cancelled',$invoice->fresh()->status);
        $this->assertEquals(auth('admin')->id(),$invoice->fresh()->cancelled_by);
    }

    public function test_resend_validation_never_redirects_html_browser_to_previous_json_lookup(): void
    {
        $invoice=$this->invoice();
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        // Private admin pages deliberately send Referrer-Policy:no-referrer.
        // Browser cannot provide a Referrer; the session may reference a JSON lookup.
        $previousUrls = [route('admin.direct-invoices.countries',['q'=>'GB']), route('admin.notifications.feed')];
        foreach ($previousUrls as $previous) {
            $this->getJson($previous)->assertOk();
            $this->withSession(['_previous'=>['url'=>$previous]])
                ->withHeaders(['Accept'=>'text/html,application/xhtml+xml','X-NextPlay-Admin-Navigation'=>'1'])
                ->post(route('admin.direct-invoices.resend',$invoice),['revision'=>$invoice->revision])
                ->assertRedirect(route('admin.direct-invoices.show',$invoice))
                ->assertSessionHasErrors(['invoice'=>'An invoice email was just queued; wait before resending.']);
            $this->assertDatabaseCount('direct_invoice_emails',1);
        }
        $this->withSession(['_previous'=>['url'=>route('admin.notifications.feed')]])
            ->post(route('admin.direct-invoices.issue',$invoice),[])
            ->assertRedirect(route('admin.direct-invoices.show',$invoice))->assertSessionHasErrors(['revision','confirmed']);
        $this->post(route('admin.direct-invoices.cancel',$invoice))->assertRedirect(route('admin.direct-invoices.show',$invoice));
        $this->withSession(['_previous'=>['url'=>route('admin.notifications.feed')]])
            ->post(route('admin.direct-invoices.cancel',$invoice))
            ->assertRedirect(route('admin.direct-invoices.show',$invoice))->assertSessionHasErrors('invoice');
    }

    public function test_explicit_resend_uses_central_delivery_mode_and_recipient_and_reports_failures(): void
    {
        config(['transactional_email.delivery.mode'=>'after_response','transactional_email.mailer'=>'array']);
        $mail = Mail::mailer('array')->getSymfonyTransport();
        $invoice=$this->invoice();
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])
            ->assertRedirect(route('admin.direct-invoices.show',$invoice))->assertSessionHasNoErrors();
        $first=$invoice->emails()->sole();
        $this->assertEquals('sent',$first->status);
        $this->assertCount(1,$mail->messages());
        $initialMessage = $mail->messages()->last()->getOriginalMessage();
        $this->assertStringContainsString('Set password', $initialMessage->getHtmlBody());
        $this->assertStringContainsString('View invoice &amp; pay', $initialMessage->getHtmlBody());
        $this->assertStringContainsString('Verify email', $initialMessage->getTextBody());
        $this->assertNull($invoice->fresh()->user?->email_verified_at);
        $first->update(['created_at'=>now()->subMinutes(5)]);
        // Native browser post and soft-navigation POST both return an HTML page.
        $this->withSession(['_previous'=>['url'=>route('admin.direct-invoices.currencies',['q'=>'GB'])]])
            ->post(route('admin.direct-invoices.resend',$invoice),['recipient_email'=>'forged@example.test'])
            ->assertRedirect(route('admin.direct-invoices.show',$invoice))
            ->assertSessionHas('status','Invoice email accepted for delivery to the saved customer.');
        $second=$invoice->emails()->latest('id')->first();
        $this->assertEquals('sent',$second->status);
        $this->assertCount(2,$mail->messages());
        $message=$mail->messages()->last()->getOriginalMessage();
        $this->assertSame('buyer@example.test',$message->getTo()[0]->getAddress());
        $this->assertStringStartsWith('%PDF-1.4',$message->getAttachments()[0]->getBody());
        Queue::assertNotPushed(SendDirectInvoiceEmail::class);
        $second->update(['created_at'=>now()->subMinutes(5)]);
        config(['transactional_email.delivery.mode'=>'sync','transactional_email.enabled'=>false]);
        $this->post(route('admin.direct-invoices.resend',$invoice))
            ->assertRedirect(route('admin.direct-invoices.show',$invoice))->assertSessionHasErrors('invoice');
        $this->assertEquals('failed',$invoice->emails()->latest('id')->first()->status);
        $this->assertCount(2,$mail->messages());
        $this->assertDatabaseCount('direct_invoice_payments',0);
        $this->assertDatabaseCount('orders',0);
    }

    public function test_outbox_job_claims_once_and_delivers_verified_archived_pdf(): void
    {
        User::factory()->create(['name'=>'Test Buyer','email'=>'buyer@example.test','role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $invoice=$this->invoice();
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $delivery=DirectInvoiceEmail::query()->sole();
        $mail=\Mockery::mock(EmailService::class);
        $mail->shouldReceive('enabled')->once()->andReturnTrue();
        $mail->shouldReceive('sendNow')->once()->with(\Mockery::on(fn(EmailMessage $message)=>$message->recipients[0]['email']==='buyer@example.test' && str_starts_with($message->attachments[0]['data'],'%PDF-1.4') && $message->actionUrl !== null && $message->details['Due date'] === now()->addDays(7)->format('j M Y') && $message->details['Amount payable'] === '£272.11 GBP'));
        $job=new SendDirectInvoiceEmail($delivery->id);
        $job->handle($mail,app(DirectInvoiceTokenService::class),app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
        $job->handle($mail,app(DirectInvoiceTokenService::class),app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
        $this->assertEquals('sent',$delivery->fresh()->status);
        $this->assertNotNull($delivery->fresh()->sent_at);
        $second=DirectInvoiceEmail::query()->create(['direct_invoice_id'=>$invoice->id,'recipient_name'=>'Test Buyer','recipient_email'=>'buyer@example.test','subject'=>'Synthetic resend','status'=>'queued']);
        $failing=\Mockery::mock(EmailService::class);
        $failing->shouldReceive('enabled')->once()->andReturnTrue();
        $failing->shouldReceive('sendNow')->once()->andThrow(new \RuntimeException('Synthetic delivery failed'));
        $failedJob=new SendDirectInvoiceEmail($second->id);
        $failedJob->handle($failing,app(DirectInvoiceTokenService::class),app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
        $failedJob->handle($failing,app(DirectInvoiceTokenService::class),app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
        $this->assertEquals('failed',$second->fresh()->status);
        $this->assertNull($second->fresh()->sent_at);
    }

    public function test_invoice_email_actual_mime_contains_due_date_and_plain_text_or_clear_unset_date(): void
    {
        User::factory()->create(['name'=>'Test Buyer','email'=>'buyer@example.test','role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        config(['transactional_email.mailer'=>'array','transactional_email.recipients.sales'=>'sales@example.test']);
        $mailer = app(EmailService::class);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $admin = $this->admin();

        foreach ([now()->addDays(7)->toDateString(), null] as $index => $dueDate) {
            $payload = array_replace($this->payload(), ['customer_name'=>'Buyer <example>', 'due_date'=>$dueDate ?? now()->addDays(7)->toDateString()]);
            $this->actingAs($admin,'admin')->post(route('admin.direct-invoices.store'),$payload)->assertSessionHasNoErrors();
            $invoice = DirectInvoice::query()->latest('id')->firstOrFail();
            $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
            $invoice->refresh();
            // Historical issued records may legitimately lack a due date.
            // Simulate a pre-correction record directly in the isolated fixture.
            if ($dueDate === null) {
                \Illuminate\Support\Facades\DB::table('direct_invoices')->where('id',$invoice->id)->update(['due_date'=>null]);
                $invoice->refresh();
            }
            $delivery = $invoice->emails()->sole();
            $job = new SendDirectInvoiceEmail($delivery->id);
            $job->handle($mailer,app(DirectInvoiceTokenService::class),app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
            $this->assertEquals('sent',$delivery->fresh()->status);
            $this->assertCount($index+1,$transport->messages());
            $message = $transport->messages()->last()->getOriginalMessage();
            $html = $message->getHtmlBody();
            $plain = $message->getTextBody();
            $label = $dueDate ? now()->addDays(7)->format('j M Y') : 'Not specified';
            $this->assertStringContainsString('Your NextPlay proforma invoice', $html);
            $this->assertStringContainsString('Hi Buyer,', $html);
            $this->assertStringNotContainsString('Buyer <example>', $html);
            $this->assertStringContainsString($label, $html);
            $this->assertStringContainsString('Due date: '.$label, $plain);
            $this->assertStringContainsString('£272.11 GBP', $html);
            $this->assertStringContainsString('Amount payable: £272.11 GBP', $plain);
            $this->assertStringContainsString('View invoice &amp; pay', $html);
            $this->assertStringContainsString($invoice->token_cipher, $html);
            $this->assertStringContainsString($invoice->token_cipher, $plain);
            $this->assertSame(1, substr_count($html,$invoice->token_cipher));
            $this->assertSame(1, substr_count($plain,$invoice->token_cipher));
            preg_match_all('/\ssrc="([^"]*)"/i',$html,$sources);
            foreach ($sources[1] as $source) {
                $this->assertStringNotContainsString($invoice->token_cipher,$source,'Branding images must never contain the private invoice token.');
                $this->assertStringNotContainsString('customer-artwork/direct-invoices',$source);
            }
            $this->assertCount(1,$message->getAttachments());
            $attachment = $message->getAttachments()[0];
            $this->assertEquals($invoice->number.'.pdf',$attachment->getFilename());
            $this->assertStringStartsWith('%PDF-1.4',$attachment->getBody());
            $this->assertStringNotContainsString($invoice->token_cipher,$attachment->getBody());
            $this->assertSame('sales@example.test',$message->getReplyTo()[0]->getAddress());
        }
    }

    public function test_country_currency_master_data_and_mandatory_due_date_are_authoritative(): void
    {
        User::factory()->create(['name'=>'Test Buyer','email'=>'buyer@example.test','role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $this->actingAs($this->admin(),'admin');
        $this->get(route('admin.direct-invoices.create'))->assertOk()->assertDontSee('US Dollar')->assertDontSee('Australian Dollar')->assertDontSee('United States')->assertSee('British Pound');
        $this->getJson(route('admin.direct-invoices.countries',['q'=>'U']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->getJson(route('admin.direct-invoices.countries',['q'=>'%_']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->getJson(route('admin.direct-invoices.countries',['q'=>'GB']))->assertOk()->assertExactJson(['results'=>[['id'=>'GB','label'=>'United Kingdom']]]);
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>false]);
        $this->getJson(route('admin.direct-invoices.countries',['q'=>'GB']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->post(route('admin.direct-invoices.store'),$this->payload())->assertSessionHasErrors('country');
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>true]);
        $this->post(route('admin.direct-invoices.store'),array_replace($this->payload(),['country'=>'ZA']))->assertSessionHasErrors('country');
        $this->get(route('admin.invoice-currencies.index'))->assertOk()->assertSee('British Pound');
        $this->getJson(route('admin.direct-invoices.currencies',['q'=>'']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->getJson(route('admin.direct-invoices.currencies',['q'=>'G']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->getJson(route('admin.direct-invoices.currencies',['q'=>'GB']))->assertOk()->assertExactJson(['results'=>[['id'=>'GBP','label'=>'GBP — British Pound']]]);

        $this->patch(route('admin.invoice-currencies.update','GBP'),['is_active'=>'0','sort_order'=>20])->assertRedirect(route('admin.invoice-currencies.index'))->assertSessionHasNoErrors();
        $this->assertFalse(InvoiceCurrency::query()->findOrFail('GBP')->is_active);
        $this->getJson(route('admin.direct-invoices.currencies',['q'=>'GB']))->assertOk()->assertExactJson(['results'=>[]]);
        $this->post(route('admin.direct-invoices.store'),$this->payload())->assertSessionHasErrors('currency');
        $this->patch(route('admin.invoice-currencies.update','GBP'),['is_active'=>'1','sort_order'=>20])->assertRedirect(route('admin.invoice-currencies.index'))->assertSessionHasNoErrors();
        $this->post(route('admin.direct-invoices.store'),array_replace($this->payload(),['currency'=>'JPY']))->assertSessionHasErrors('currency');
        $this->post(route('admin.direct-invoices.store'),array_replace($this->payload(),['due_date'=>null]))->assertSessionHasErrors('due_date');
        $this->post(route('admin.direct-invoices.store'),array_replace($this->payload(),['due_date'=>now()->subDay()->toDateString()]))->assertSessionHasErrors('due_date');
        $this->assertDatabaseCount('direct_invoices',0);
        $this->post(route('admin.direct-invoices.store'),$this->payload())->assertSessionHasNoErrors();
        $invoice=DirectInvoice::query()->sole();
        $invoice->update(['due_date'=>null]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        $invoice->update(['due_date'=>now()->addWeek()]);
        InvoiceCurrency::query()->whereKey('GBP')->update(['is_active'=>false]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        InvoiceCurrency::query()->whereKey('GBP')->update(['is_active'=>true]);
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>false]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>true]);
        $this->assertDatabaseCount('direct_invoice_emails',0);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        InvoiceCurrency::query()->whereKey('GBP')->update(['is_active'=>false]);
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>false]);
        $this->assertEquals('GBP',$invoice->fresh()->currency);
        $this->assertEquals('GB',$invoice->fresh()->country);
        $this->get(route('admin.direct-invoices.pdf',$invoice))->assertOk();
        $this->assertTrue(app(DirectInvoicePaymentService::class)->canPay($invoice->fresh()), 'Retiring master data must not revoke historical payment.');
    }

    public function test_currency_migration_resumes_partial_seed_without_resetting_master_or_role_decisions(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;
        InvoiceCurrency::query()->whereKey('GBP')->update(['is_active'=>false,'sort_order'=>123]);
        InvoiceCurrency::query()->whereKey('AUD')->delete();
        $role = $db::table('admin_roles')->where('slug','admin')->value('id');
        $permission = $db::table('admin_permissions')->where('key','invoice_currencies.manage')->value('id');
        $db::table('admin_role_permissions')->where('role_id',$role)->where('permission_id',$permission)->update(['allowed'=>false]);
        $migration = require database_path('migrations/2026_12_28_180200_create_invoice_currency_master_data.php');
        $migration->up();
        $this->assertDatabaseHas('invoice_currencies',['code'=>'GBP','is_active'=>false,'sort_order'=>123]);
        $this->assertDatabaseHas('invoice_currencies',['code'=>'AUD','is_active'=>true,'sort_order'=>30]);
        $this->assertDatabaseCount('invoice_currencies',4);
        $this->assertDatabaseHas('admin_role_permissions',['role_id'=>$role,'permission_id'=>$permission,'allowed'=>false]);
    }

    public function test_linked_unverified_customer_cannot_issue_even_without_artwork(): void
    {
        $customer = User::factory()->create(['name'=>'Test Buyer','email'=>'buyer@example.test','role'=>'customer','is_active'=>true,'email_verified_at'=>null]);
        $this->actingAs($this->admin(),'admin')->post(route('admin.direct-invoices.store'),$this->payload()+['user_id'=>$customer->id])->assertSessionHasNoErrors();
        $invoice=DirectInvoice::query()->sole();
        $this->get(route('admin.direct-invoices.show',$invoice))->assertOk()->assertSee('The linked customer must verify their email');
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('direct_invoice_emails',0);
        $this->assertDatabaseCount('direct_invoice_payments',0);
        $customer->forceFill(['email_verified_at'=>now()])->save();
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $this->assertEquals('awaiting_payment',$invoice->fresh()->status);
    }

    public function test_customer_lookup_only_uses_active_country_and_default_preferred_address(): void
    {
        $this->actingAs($this->admin(),'admin');
        $first=User::factory()->create(['name'=>'Test Lookup One','email'=>'lookup1@example.test','role'=>'customer','is_active'=>true]);
        $second=User::factory()->create(['name'=>'Test Lookup Two','email'=>'lookup2@example.test','role'=>'customer','is_active'=>true]);
        foreach ([$first,$second] as $index=>$user) {
            $user->customerAddresses()->create(['type'=>'shipping','first_name'=>'Test','last_name'=>'Buyer','address_line_1'=>'Preferred '.$index,'city'=>'London','postal_code'=>'QA1','country'=>'United Kingdom','is_default'=>true]);
            $user->customerAddresses()->create(['type'=>'shipping','first_name'=>'Test','last_name'=>'Buyer','address_line_1'=>'Not preferred '.$index,'city'=>'London','postal_code'=>'QA2','country'=>'GB','is_default'=>false]);
        }
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>false]);
        $this->getJson(route('admin.direct-invoices.customers',['q'=>'Test Lookup']))
            ->assertOk()->assertJsonPath('results.0.country','')->assertJsonPath('results.1.country','');
        CountryCallingCode::query()->where('iso_code','GB')->update(['is_active'=>true]);
        $this->getJson(route('admin.direct-invoices.customers',['q'=>'Test Lookup']))
            ->assertOk()->assertJsonPath('results.0.country','GB')->assertJsonPath('results.1.country_label','United Kingdom')
            ->assertJsonPath('results.0.shipping_address',"Preferred 0\nLondon QA1\nUnited Kingdom")
            ->assertJsonPath('results.1.shipping_address',"Preferred 1\nLondon QA1\nUnited Kingdom");
    }

    public function test_other_admin_roles_cannot_open_invoice_or_customer_lookups_without_grants(): void
    {
        $invoice=$this->invoice();
        $viewer=User::factory()->create(['role'=>'catalog_manager','is_active'=>true]);
        $this->actingAs($viewer,'admin')->get(route('admin.direct-invoices.show',$invoice))->assertForbidden();
        $this->getJson(route('admin.direct-invoices.customers',['q'=>'buyer']))->assertForbidden();
        $this->get(route('admin.direct-invoices.pdf',$invoice))->assertForbidden();
    }

    public function test_draft_update_rejects_stale_revision_foreign_line_and_private_attachment(): void
    {
        $invoice=$this->invoice();
        $row=['source_type'=>'custom','item_type'=>'sample','name'=>'Sample photo','quantity'=>1,'unit_price'=>'25','specifications'=>[],'artwork'=>UploadedFile::fake()->image('sample.png')];
        $this->put(route('admin.direct-invoices.update',$invoice),$this->payload([$row])+['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $invoice->refresh();
        $item=$invoice->items()->sole();
        $this->assertStringStartsWith('customer-artwork/direct-invoices/'.$invoice->id.'/',$item->attachment['path']);
        Storage::disk('local')->assertExists($item->attachment['path']);
        // Stale revision cannot overwrite.
        $this->put(route('admin.direct-invoices.update',$invoice),$this->payload()+['revision'=>$invoice->revision-1])->assertSessionHasErrors();
        $this->post(route('admin.direct-invoices.store'),$this->payload())->assertSessionHasNoErrors();
        $other=DirectInvoice::query()->latest('id')->first();
        $this->get(route('admin.direct-invoices.attachment',[$other,$item]))->assertNotFound();
        $this->get(route('admin.direct-invoices.attachment',[$invoice,$item]))->assertOk()->assertHeader('Content-Type','application/octet-stream');
        $bad=$row; unset($bad['artwork']); $bad['id']=$item->id;
        $this->put(route('admin.direct-invoices.update',$other),$this->payload([$bad])+['revision'=>$other->revision])->assertSessionHasErrors();
    }

    public function test_issue_blocks_unpayable_currency_and_provisions_manual_artwork_customer_only_at_issue(): void
    {
        $invoice = $this->invoice();
        config(['payments.gateways.stripe.currency'=>'USD']);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('direct_invoice_emails',0);
        config(['payments.gateways.stripe.currency'=>'GBP','storefront.checkout_enabled'=>false]);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasErrors('invoice');
        config(['storefront.checkout_enabled'=>true]);
        $row=['source_type'=>'custom','item_type'=>'sample','name'=>'Sample photo','quantity'=>1,'unit_price'=>'25','specifications'=>[],'artwork'=>UploadedFile::fake()->image('sample.png')];
        $this->put(route('admin.direct-invoices.update',$invoice),$this->payload([$row])+['revision'=>$invoice->revision])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertDatabaseMissing('users',['email'=>'buyer@example.test']);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertEquals('awaiting_payment',$invoice->status);
        $this->assertSame('buyer@example.test',$invoice->user?->email);
        $this->assertNull($invoice->user?->email_verified_at);
        $this->assertTrue($invoice->user?->invoice_account_setup_pending);
        $this->assertFalse(app(DirectInvoicePaymentService::class)->canPay($invoice));
        $this->assertNotNull($invoice->items()->sole()->attachment);
        $this->assertDatabaseCount('direct_invoice_payments',0);
        $this->assertDatabaseCount('orders',0);
    }
}
