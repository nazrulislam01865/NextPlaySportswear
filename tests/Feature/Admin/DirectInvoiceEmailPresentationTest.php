<?php

namespace Tests\Feature\Admin;

use App\Data\EmailMessage;
use App\Mail\TransactionalEmail;
use App\Models\DirectInvoice;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class DirectInvoiceEmailPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        $dom->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR|LIBXML_NOWARNING);
        return new \DOMXPath($dom);
    }

    private function message(bool $pending): EmailMessage
    {
        return new EmailMessage(
            key:'invoice.customer-proforma',
            recipients:[['email'=>'buyer@example.test','name'=>'Synthetic Buyer']],
            subject:'Synthetic proforma invoice',
            heading:'Your NextPlay proforma invoice',
            introLines:['Your proforma invoice is ready.'],
            details:['Invoice number'=>'NPS-PI-20261228','Due date'=>'4 Jan 2027','Amount payable'=>'£345.00 GBP'],
            actionText:'View invoice & pay',
            actionUrl:'https://invoice.example.test/private-invoice-fixture',
            outroLines:['Do not forward your private invoice link.'],
            attachments:[['type'=>'data','name'=>'NPS-PI-20261228.pdf','mime'=>'application/pdf','data'=>'%PDF-1.4 synthetic']],
            secondaryActions:$pending ? [
                ['role'=>'setup','label'=>'Set password and verify email','url'=>'https://invoice.example.test/private-setup-fixture'],
                ['role'=>'verification','label'=>'Verify email address','url'=>'https://invoice.example.test/verification-fixture'],
            ] : [],
        );
    }

    public function test_mail_uses_shared_layout_and_equally_prominent_primary_and_optional_setup_buttons(): void
    {
        Http::preventStrayRequests();
        $mail = new TransactionalEmail($this->message(true));
        $html = $mail->render();
        $xpath=$this->xpath($html);
        $this->assertEquals(1,$xpath->evaluate('count(//*[contains(concat(" ",normalize-space(@class)," ")," np-mail-card ")])'));
        $this->assertEquals(1,$xpath->evaluate('count(//h1[contains(@class,"np-mail-heading")])'));
        $this->assertEquals(1,$xpath->evaluate('count(//td[contains(@class,"np-mail-detail-label") and normalize-space(.)="Due date"])'));
        $primary=$xpath->query('//a[@href="https://invoice.example.test/private-invoice-fixture"]')->item(0);
        $setup=$xpath->query('//a[@href="https://invoice.example.test/private-setup-fixture"]')->item(0);
        $this->assertNotNull($primary);$this->assertNotNull($setup);
        $this->assertSame('View invoice & pay',trim($primary->textContent));
        $this->assertSame($primary->getAttribute('style'),$setup->getAttribute('style'));
        $this->assertStringContainsString('white-space:normal',$primary->getAttribute('style'));
        $this->assertStringContainsString('rel="noreferrer noopener"',$html);
        $this->assertStringNotContainsString('np-invoice-title',$html);
        $this->assertLessThan(strpos($html,'private-setup-fixture'),strpos($html,'private-invoice-fixture'));
        $this->assertStringContainsString('NPS-PI-20261228.pdf',$html);
        $this->assertCount(1,$mail->attachments());
        $content=$mail->content();
        $text=view($content->text,$content->with)->render();
        $this->assertStringContainsString('Due date: 4 Jan 2027',$text);
        $this->assertStringContainsString('NPS-PI-20261228.pdf',$text);
        $this->assertLessThan(strpos($text,'private-setup-fixture'),strpos($text,'private-invoice-fixture'));
        $nonPending=new TransactionalEmail($this->message(false));
        $this->assertStringNotContainsString('private-setup-fixture',$nonPending->render());
        $this->assertStringNotContainsString('Verify email address',$nonPending->render());
        // Prove the opt-in wrapping variant has not changed the default
        // button geometry in existing transactional emails.
        $default=\Illuminate\Support\Facades\Blade::render('<x-emails.action-button url="https://example.test/order" label="View Order" />');
        $this->assertStringContainsString('min-width:176px;',$default);
        $this->assertStringContainsString('white-space:nowrap;',$default);
        $this->assertStringNotContainsString('box-sizing:border-box;',$default);
    }

    public function test_admin_preview_renders_the_same_template_without_generating_or_exposing_private_links(): void
    {
        config([
            'app.key'=>'base64:'.base64_encode(str_repeat('R',32)),
            'direct-invoices.enabled'=>true,
            'storefront.checkout_enabled'=>true,
            'payments.gateways.stripe.enabled'=>true,
            'payments.gateways.stripe.secret_key'=>'sk_test_email_preview_only',
            'payments.gateways.stripe.publishable_key'=>'pk_test_email_preview_only',
            'payments.gateways.stripe.webhook_secret'=>'whsec_email_preview_only',
            'payments.gateways.stripe.currency'=>'GBP',
        ]);
        Mail::fake(); Queue::fake(); Http::preventStrayRequests();
        PaymentMethod::query()->where('provider','stripe')->update(['is_active'=>true,'is_online'=>true,'requires_provider_redirect'=>true,'requires_manual_review'=>false,'minimum_total'=>null,'maximum_total'=>null]);
        $user=User::factory()->create(['role'=>'customer','is_active'=>true,'email'=>'buyer@example.test','email_verified_at'=>null,'invoice_account_setup_pending'=>true]);
        $invoice=DirectInvoice::query()->create(['number'=>'NPS-PI-PREVIEWREDACT','user_id'=>$user->id,'customer_name'=>'Synthetic Buyer','customer_email'=>$user->email,'country'=>'GB','currency'=>'GBP','issue_date'=>now(),'due_date'=>now()->addDays(7),'status'=>'draft','subtotal_minor'=>69000,'total_minor'=>69000,'required_minor'=>34500,'deposit_percent'=>50]);
        $invoice->items()->create(['source_type'=>'custom','item_type'=>'sample','name'=>'Synthetic sample','quantity'=>1,'unit_price_minor'=>69000,'line_total_minor'=>69000,'position'=>0,'specifications'=>[],'attachment'=>['path'=>'customer-artwork/direct-invoices/'.$invoice->id.'/PRIVATEPATH.png','original_name'=>'sample-artwork.png','size'=>1234,'mime_type'=>'image/png']]);
        app(DirectInvoiceTokenService::class)->renew($invoice);
        $invoice->forceFill(['status'=>'awaiting_payment','issued_at'=>now()])->save();
        $token=$invoice->token_cipher;
        $email=$invoice->emails()->create(['recipient_name'=>'Synthetic Buyer','recipient_email'=>$user->email,'subject'=>'Invoice QA','status'=>'sent','sent_at'=>now()]);
        $before=DB::table('password_reset_tokens')->count();

        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $response=$this->get(route('admin.direct-invoice-emails.show',$email))->assertOk()
            ->assertSee('Safe preview using the actual customer email template')
            ->assertSee('sandbox=""',false)->assertDontSee($token,false)->assertDontSee('PRIVATEPATH.png',false);
        $html=$response->viewData('previewHtml');
        $this->assertStringContainsString('np-mail-card',$html);
        $this->assertStringContainsString('href="#preview-invoice"',$html);
        $this->assertStringContainsString('href="#preview-setup"',$html);
        $this->assertStringContainsString('artwork-1-sample-artwork.png',$html);
        $this->assertStringNotContainsString($token,$html);
        $this->assertStringNotContainsString('PRIVATEPATH.png',$html);
        $this->assertSame($before,DB::table('password_reset_tokens')->count());
        $this->assertSame($token,$invoice->fresh()->token_cipher);
        $this->assertSame('sent',$email->fresh()->status);
        Mail::assertNothingSent();
    }
}
