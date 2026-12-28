<?php

namespace Tests\Feature\Storefront;

use App\Models\DirectInvoice;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DirectInvoicePresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('Q', 32)),
            'direct-invoices.enabled' => true,
            'storefront.checkout_enabled' => true,
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.secret_key' => 'sk_test_synthetic_invoice_ui',
            'payments.gateways.stripe.publishable_key' => 'pk_test_synthetic_invoice_ui',
            'payments.gateways.stripe.webhook_secret' => 'whsec_synthetic_invoice_ui',
            'payments.gateways.stripe.currency' => 'GBP',
        ]);

        // Rendering the pages cannot make a provider or mail request.
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
    }

    public function test_make_a_payment_page_is_generic_and_uses_existing_storefront_assets(): void
    {
        $this->get(route('direct-invoices.lookup'))
            ->assertOk()
            ->assertSee('Make a payment')
            ->assertSee('name="number"', false)
            ->assertSee('name="email"', false)
            ->assertSee('Find invoice')
            ->assertSee('nextplay-direct-invoices.css')
            ->assertSee('nextplay-direct-invoices.js')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_review_displays_snapshot_and_required_amount_without_leaking_secrets_or_private_files(): void
    {
        [$invoice, $token] = $this->issuedInvoice();
        $response = $this->openInvoice($invoice, $token);
        $response->assertOk()
            ->assertSee('Review your invoice')
            ->assertSee('PROFORMA INVOICE')
            ->assertSee('NPS-UI-001')
            ->assertSee('United Kingdom')
            ->assertSee('Sample')
            ->assertSee('Synthetic Invoice Customer')
            ->assertSee('Shipping')
            ->assertSee('Required payment now')
            ->assertSee('Pay £345.00')
            ->assertSee('Invoice balance: £690.00')
            ->assertSee('50% required before order creation.')
            ->assertSee('&lt;script&gt;fixture-only&lt;/script&gt;', false)
            ->assertDontSee('<script>fixture-only</script>', false)
            ->assertDontSee($token, false)
            ->assertDontSee('PRIVATE-ARTWORK-FILE', false)
            ->assertDontSee('https://external-fixture.invalid/private-tracker.png', false)
            ->assertDontSee('View linked order')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $document = new \DOMDocument();
        $document->loadHTML('<meta charset="utf-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        $form = '//form[@data-direct-invoice-payment]';
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'[@method="POST"])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'/input[@name="_token"])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'//input[@name="agree" and @required])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'//button[@data-direct-invoice-submit and @disabled])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'//input[@name="expected_amount_minor" and @type="hidden" and @value="34500"])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'//input[@name="expected_paid_minor" and @type="hidden" and @value="0"])'));
        $this->assertEquals(1, $xpath->evaluate('count('.$form.'//input[@name="expected_currency" and @type="hidden" and @value="GBP"])'));
        $this->assertEquals(0, $xpath->evaluate('count('.$form.'//input[not(@name="_token" or @name="agree" or @name="expected_amount_minor" or @name="expected_paid_minor" or @name="expected_currency")])'));
        $this->assertEquals(1, $xpath->evaluate('count(//*[@data-direct-invoice-document])'));
    }

    public function test_disabled_gateway_has_no_payment_control_even_with_valid_invoice_access(): void
    {
        [$invoice, $token] = $this->issuedInvoice();
        config(['storefront.checkout_enabled' => false]);

        $this->openInvoice($invoice, $token)
            ->assertOk()
            ->assertSee('Review your invoice')
            ->assertDontSee('data-direct-invoice-payment', false)
            ->assertDontSee('Pay £345.00');

        $this->assertDatabaseCount('direct_invoice_payments', 0);
    }

    public function test_recorded_refund_does_not_display_paid_confirmation_or_auto_collect(): void
    {
        [$invoice, $token] = $this->issuedInvoice();
        $method = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $invoice->payments()->create([
            'payment_method_id' => $method->id,
            'idempotency_key' => 'direct-invoice-test-ui-refund',
            'currency' => 'GBP',
            'amount_minor' => 69000,
            'refunded_minor' => 10000,
            'status' => 'paid',
            'provider_mode' => 'test',
            'expires_at' => now()->addHour(),
            'terms_accepted_at' => now(),
            'paid_at' => now(),
            'review_required' => true,
        ]);
        $invoice->update(['status' => 'paid']);

        $this->openInvoice($invoice, $token)
            ->assertOk()
            ->assertSee('Refund recorded')
            ->assertSee('£100.00')
            ->assertSee('refunded amounts are not automatically collected again')
            ->assertDontSee('Payment confirmed')
            ->assertDontSee('data-direct-invoice-payment', false);
    }

    public function test_pending_finance_review_never_prompts_a_second_charge_or_claims_full_confirmation(): void
    {
        [$invoice, $token] = $this->issuedInvoice();
        $method = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $invoice->payments()->create([
            'payment_method_id' => $method->id,
            'idempotency_key' => 'direct-invoice-test-ui-review',
            'currency' => 'GBP',
            'amount_minor' => 69000,
            'status' => 'paid',
            'provider_mode' => 'test',
            'expires_at' => now()->addHour(),
            'terms_accepted_at' => now(),
            'paid_at' => now(),
            'review_required' => true,
        ]);
        $invoice->update(['status' => 'paid']);

        $this->openInvoice($invoice, $token)
            ->assertOk()
            ->assertSee('Under review')
            ->assertSee('A payment requires finance review')
            ->assertDontSee('Payment confirmed')
            ->assertDontSee('data-direct-invoice-payment', false);
    }

    public function test_persisted_provider_hold_overrides_a_paid_invoice_display_before_reconciliation(): void
    {
        [$invoice, $token] = $this->issuedInvoice();
        $method = PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $invoice->payments()->create([
            'payment_method_id' => $method->id,
            'idempotency_key' => 'direct-invoice-test-risk-display',
            'provider_payment_id' => 'pi_testhelddisplay',
            'currency' => 'GBP',
            'amount_minor' => 69000,
            'status' => 'paid',
            'provider_mode' => 'test',
            'expires_at' => now()->addHour(),
            'terms_accepted_at' => now(),
            'paid_at' => now(),
        ]);
        $invoice->update(['status' => 'paid']);
        \Illuminate\Support\Facades\DB::table('direct_invoice_provider_holds')->insert([
            'risk_key' => 'test-payment-hold',
            'provider_mode' => 'test',
            'provider_payment_id' => 'pi_testhelddisplay',
            'reason' => 'provider_dispute',
            'received_at' => now(),
        ]);

        $this->openInvoice($invoice, $token)
            ->assertOk()
            ->assertSee('Under review')
            ->assertSee('A payment requires finance review')
            ->assertDontSee('Your invoice is fully paid.')
            ->assertDontSee('data-direct-invoice-payment', false);
    }

    public function test_unverified_return_page_has_no_invoice_details_and_does_not_claim_success(): void
    {
        $this->issuedInvoice();
        $this->get(route('direct-invoices.return'))
            ->assertOk()
            ->assertSee('Payment status')
            ->assertSee('Payment status is updated only after secure provider verification')
            ->assertDontSee('Synthetic Invoice Customer')
            ->assertDontSee('NPS-UI-001')
            ->assertDontSee('Payment confirmed')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_issued_pdf_is_linked_only_on_authorized_review_and_downloaded_privately(): void
    {
        Storage::fake('local');
        [$invoice, $token] = $this->issuedInvoice(true);

        $this->get(route('direct-invoices.download', ['number' => $invoice->number]))
            ->assertNotFound();

        $this->openInvoice($invoice, $token)
            ->assertOk()
            ->assertSee('Download PDF')
            ->assertSee(route('direct-invoices.download', ['number' => $invoice->number]), false)
            ->assertDontSee($invoice->pdf_path, false);

        $response = $this->get(route('direct-invoices.download', ['number' => $invoice->number]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_invalid_lookup_shows_each_real_error_directly_below_its_field_without_duplicate_banner(): void
    {
        $url = route('direct-invoices.lookup');
        $this->from($url)->post(route('direct-invoices.find'), ['number'=>'!', 'email'=>'invalid'])
            ->assertRedirect($url)->assertSessionHasErrors(['number','email']);

        // Re-use the actual validator bag rather than inventing messages.
        // The in-process test view factory retains its old shared error bag;
        // the separate browser regression exercises the real redirect.
        $actualErrors = session('errors');
        $view = $this->get($url)->assertOk()->original;
        $html = $view->with('errors',$actualErrors)->render();
        $this->assertStringContainsString('id="direct-invoice-number-error"',$html);
        $this->assertStringContainsString('id="direct-invoice-email-error"',$html);
        $this->assertStringNotContainsString('Please review the following:',$html);
        $document = new \DOMDocument();
        $document->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach (['number','email'] as $field) {
            $this->assertEquals(1,$xpath->evaluate('count(//input[@name="'.$field.'" and @aria-invalid="true" and @aria-describedby="direct-invoice-'.$field.'-error"]/following-sibling::p[@class="nps-error" and @id="direct-invoice-'.$field.'-error" and @role="alert"])'));
        }
    }

    public function test_missing_payment_agreement_is_a_real_inline_field_error_and_never_starts_checkout(): void
    {
        [$invoice,$token] = $this->issuedInvoice();
        $this->openInvoice($invoice,$token)->assertOk();
        $url=route('direct-invoices.show',['number'=>$invoice->number]);
        $this->from($url)->post(route('direct-invoices.checkout',['number'=>$invoice->number]),[
            'expected_amount_minor'=>34500,'expected_paid_minor'=>0,'expected_currency'=>'GBP',
        ])->assertRedirect($url)->assertSessionHasErrors('agree');
        $actualErrors = session('errors');
        $view = $this->get($url)->assertOk()->original;
        $html = $view->with('errors',$actualErrors)->render();
        $this->assertStringContainsString('id="direct-invoice-agree-error"',$html);
        $this->assertStringContainsString('aria-describedby="direct-invoice-agree-error"',$html);
        $this->assertStringNotContainsString('Please review the following:',$html);
        $document=new \DOMDocument();
        $document->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath=new \DOMXPath($document);
        $this->assertEquals(1,$xpath->evaluate('count(//form[@data-direct-invoice-payment]//label[input[@name="agree" and @aria-invalid="true"]]/following-sibling::p[@id="direct-invoice-agree-error" and @class="nps-error" and @role="alert"])'));
        $this->assertDatabaseCount('direct_invoice_payments',0);
    }

    private function openInvoice(DirectInvoice $invoice, string $token): \Illuminate\Testing\TestResponse
    {
        $this->get(route('direct-invoices.token', ['token' => $token]))
            ->assertRedirect(route('direct-invoices.show', ['number' => $invoice->number]));

        return $this->get(route('direct-invoices.show', ['number' => $invoice->number]));
    }

    /** @return array{DirectInvoice,string} */
    private function issuedInvoice(bool $withPdf = false): array
    {
        PaymentMethod::query()->where('provider', 'stripe')->update([
            'is_active' => true,
            'is_online' => true,
            'requires_provider_redirect' => true,
            'requires_manual_review' => false,
            'minimum_total' => null,
            'maximum_total' => null,
        ]);
        // The private artwork fixture is account-bound. A verified customer
        // link is required for production's artwork-approval pipeline; bearer
        // access remains scoped to this invoice and never logs that user in.
        $customer = User::factory()->create([
            'role' => 'customer', 'is_active' => true, 'email' => 'qa-invoice@example.test',
            'email_verified_at' => now(),
        ]);
        $invoice = DirectInvoice::query()->create([
            'number' => 'NPS-PI-UIFIXTURE',
            'user_id' => $customer->id,
            'customer_name' => 'Synthetic Invoice Customer',
            'customer_email' => 'qa-invoice@example.test',
            'company' => 'Synthetic Team',
            'country' => 'GB',
            'billing_address' => "Billing address\nTest town",
            'shipping_address' => "Delivery address\nTest town",
            'currency' => 'GBP',
            'issue_date' => now(),
            'due_date' => now()->addWeek(),
            'subtotal_minor' => 64000,
            'shipping_minor' => 5000,
            'tax_minor' => 0,
            'total_minor' => 69000,
            'required_minor' => 34500,
            'deposit_percent' => 50,
            'status' => 'draft',
            'terms' => 'Production begins after verified payment and artwork approval.',
        ]);
        $invoice->items()->create([
            'source_type' => 'custom',
            'item_type' => 'sample',
            'sku' => 'NPS-UI-001',
            'name' => 'Synthetic sample jersey',
            'category' => 'Teamwear',
            'quantity' => 1,
            'unit_price_minor' => 64000,
            'line_total_minor' => 64000,
            'position' => 1,
            'specifications' => [
                ['label' => 'Size', 'value' => '2XL'],
                ['label' => 'Notes', 'value' => '<script>fixture-only</script>'],
            ],
            'product_snapshot' => ['image_url' => 'https://external-fixture.invalid/private-tracker.png'],
            'attachment' => ['path' => 'PRIVATE-ARTWORK-FILE'],
        ]);

        if ($withPdf) {
            $path = 'direct-invoices/'.$invoice->id.'/fixture.pdf';
            $contents = '%PDF-1.4 synthetic presentation fixture';
            Storage::disk('local')->put($path, $contents);
            $invoice->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $contents)]);
        }
        app(DirectInvoiceTokenService::class)->renew($invoice);
        $invoice->forceFill(['status' => 'awaiting_payment', 'issued_at' => now()])->save();

        return [$invoice, $invoice->token_cipher];
    }
}
