<?php

namespace Tests\Feature\Admin;

use App\Contracts\EmailService;
use App\Jobs\SendDirectInvoiceEmail;
use App\Models\DirectInvoice;
use App\Models\DirectInvoiceEmail;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Services\Invoices\DirectInvoiceService;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DirectInvoiceArtworkEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key'=>'base64:'.base64_encode(str_repeat('z',32)),
            'direct-invoices.enabled'=>true,'storefront.checkout_enabled'=>true,
            'transactional_email.enabled'=>true,'transactional_email.mailer'=>'array','transactional_email.delivery.mode'=>'queue',
            'payments.gateways.stripe.enabled'=>true,'payments.gateways.stripe.secret_key'=>'sk_test_synthetic_artwork_email',
            'payments.gateways.stripe.webhook_secret'=>'whsec_synthetic_artwork_email','payments.gateways.stripe.currency'=>'GBP',
        ]);
        PaymentMethod::query()->updateOrCreate(['code'=>'direct-invoice-artwork-qa'],[
            'name'=>'Synthetic Stripe','provider'=>'stripe','is_online'=>true,'requires_provider_redirect'=>true,
            'requires_manual_review'=>false,'is_active'=>true,
        ]);
        Queue::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    /** @return array{0:DirectInvoice,1:array<string,string>} */
    private function draft(bool $verified = true): array
    {
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        if ($verified) User::factory()->create(['name'=>'Fixture buyer','email'=>'artwork-buyer@example.test',
            'role'=>'customer','is_active'=>true,'email_verified_at'=>now()]);
        $first=UploadedFile::fake()->image('front.png',40,40);
        $second=UploadedFile::fake()->createWithContent('approved-specification.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $expected=['artwork-1-front.png'=>file_get_contents($first->getRealPath()),'artwork-2-approved-specification.pdf'=>file_get_contents($second->getRealPath())];
        $this->actingAs($admin,'admin')->post(route('admin.direct-invoices.store'),[
            'customer_name'=>'Fixture buyer','customer_email'=>'artwork-buyer@example.test','country'=>'GB',
            'currency'=>'GBP','issue_date'=>now()->toDateString(),'due_date'=>now()->addWeek()->toDateString(),
            'deposit_percent'=>50,'items'=>[
                ['source_type'=>'custom','item_type'=>'sample','name'=>'Front sample','quantity'=>1,'unit_price'=>'40.00','artwork'=>$first],
                ['source_type'=>'custom','item_type'=>'regular','name'=>'Specification order','quantity'=>2,'unit_price'=>'50.00','artwork'=>$second],
            ],
        ])->assertSessionHasNoErrors();
        $invoice=DirectInvoice::query()->sole();
        foreach ($invoice->items()->get() as $item) {
            $this->assertSame(hash_file('sha256',Storage::disk('local')->path($item->attachment['path'])),$item->attachment['sha256']);
        }
        return [$invoice,$expected];
    }

    private function issue(DirectInvoice $invoice): DirectInvoiceEmail
    {
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.direct-invoices.show',$invoice));
        return $invoice->emails()->latest('id')->firstOrFail();
    }

    private function handle(DirectInvoiceEmail $email): void
    {
        (new SendDirectInvoiceEmail($email->id))->handle(app(EmailService::class),app(DirectInvoiceTokenService::class),
            app(DirectInvoiceService::class),app(DirectInvoicePaymentService::class));
    }

    public function test_initial_and_resend_attach_invoice_pdf_and_all_artwork_with_exact_mime_and_bytes(): void
    {
        [$invoice,$expected]=$this->draft();
        $email=$this->issue($invoice);
        $transport=Mail::mailer('array')->getSymfonyTransport();
        $this->handle($email);
        $this->assertSame('sent',$email->fresh()->status);
        $email->update(['created_at'=>now()->subMinutes(5)]);
        $this->post(route('admin.direct-invoices.resend',$invoice),['recipient_email'=>'forged@example.test'])->assertSessionHasNoErrors();
        $this->handle($invoice->emails()->latest('id')->firstOrFail());
        $this->assertCount(2,$transport->messages());
        foreach ($transport->messages() as $sent) {
            $message=$sent->getOriginalMessage();
            $this->assertSame(['artwork-buyer@example.test'],array_map(fn($address)=>$address->getAddress(),$message->getTo()));
            $parts=$message->getAttachments();
            $this->assertCount(3,$parts);
            $this->assertSame($invoice->number.'.pdf',$parts[0]->getFilename());
            $this->assertStringStartsWith('%PDF-1.4',$parts[0]->getBody());
            $this->assertSame('image/png',$parts[1]->getContentType());
            $this->assertSame('application/pdf',$parts[2]->getContentType());
            foreach (array_slice($parts,1) as $part) {
                $this->assertSame($expected[$part->getFilename()],$part->getBody());
            }
            $this->assertStringNotContainsString('customer-artwork/direct-invoices',$message->getHtmlBody());
            $this->assertStringNotContainsString('customer-artwork/direct-invoices',$message->getTextBody());
        }
    }

    public function test_overflow_has_mandatory_pdf_and_explicit_private_download_notice(): void
    {
        [$invoice,$expected]=$this->draft();
        config(['transactional_email.invoice_attachments.max_files'=>2]);
        $email=$this->issue($invoice);
        $this->handle($email);
        $this->assertSame('sent',$email->fresh()->status);
        $message=Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertCount(2,$message->getAttachments());
        $this->assertSame('artwork-1-front.png',$message->getAttachments()[1]->getFilename());
        foreach ([$message->getHtmlBody(),$message->getTextBody()] as $body) {
            $this->assertStringContainsString('artwork-2-approved-specification.pdf',$body);
            $this->assertStringContainsString('not attached to this email',$body);
            $this->assertStringContainsString('download these files privately from the invoice page',$body);
            $this->assertStringNotContainsString('customer-artwork/direct-invoices',$body);
        }
        // Provider's raw-byte cap can also be lower than one of the files.
        $email->update(['created_at'=>now()->subMinutes(5)]);
        config(['transactional_email.invoice_attachments.max_files'=>30,
            'transactional_email.invoice_attachments.max_bytes'=>strlen(app(DirectInvoiceService::class)->document($invoice->fresh()))+1]);
        $this->post(route('admin.direct-invoices.resend',$invoice))->assertSessionHasNoErrors();
        $this->handle($invoice->emails()->latest('id')->firstOrFail());
        $message=Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertCount(1,$message->getAttachments());
        $this->assertStringContainsString('artwork-1-front.png',$message->getTextBody());
        $this->assertStringContainsString('artwork-2-approved-specification.pdf',$message->getTextBody());
    }

    public function test_missing_artwork_before_issue_is_rejected_and_after_issue_cannot_silently_send(): void
    {
        [$invoice]=$this->draft();
        $item=$invoice->items()->first();
        $path=$item->attachment['path'];
        $disk=Storage::disk('local');
        $bytes=$disk->get($path);
        $disk->delete($path);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])
            ->assertSessionHasErrors('invoice');
        $this->assertSame('draft',$invoice->fresh()->status);
        $this->assertDatabaseCount('direct_invoice_emails',0);
        $disk->put($path,$bytes);
        $email=$this->issue($invoice);
        $disk->delete($path);
        $this->handle($email);
        $this->assertSame('failed',$email->fresh()->status);
        $this->assertCount(0,Mail::mailer('array')->getSymfonyTransport()->messages());
        $email->update(['created_at'=>now()->subMinutes(5)]);
        $this->post(route('admin.direct-invoices.resend',$invoice))->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('direct_invoice_emails',1);
    }

    public function test_tampered_same_size_artwork_and_forged_recipient_fail_closed(): void
    {
        [$invoice]=$this->draft();
        $item=$invoice->items()->first();
        $path=$item->attachment['path'];
        $disk=Storage::disk('local');
        $bytes=$disk->get($path);
        $changed=substr($bytes,0,-1).chr((ord(substr($bytes,-1))+1)%256);
        $disk->put($path,$changed);
        $this->post(route('admin.direct-invoices.issue',$invoice),['revision'=>$invoice->revision,'confirmed'=>1])
            ->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('direct_invoice_emails',0);
        $disk->put($path,$bytes);
        $email=$this->issue($invoice);
        $email->update(['recipient_email'=>'forged@example.test']);
        $this->handle($email);
        $this->assertSame('failed',$email->fresh()->status);
        $this->assertCount(0,Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_e2a_adapter_serializes_actual_artwork_payloads_and_pdf(): void
    {
        [$invoice,$expected]=$this->draft();
        $email=$this->issue($invoice);
        config(['transactional_email.mailer'=>'e2a','mail.from.address'=>'sender@example.test','mail.mailers.e2a'=>[
            'transport'=>'e2a','api_key'=>'synthetic-not-real','sender'=>'sender@example.test','api_url'=>'https://example.test/v1','timeout'=>5,
        ]]);
        Http::fake(['https://example.test/*'=>Http::response(['status'=>'accepted','message_id'=>'synthetic'],202)]);
        $this->handle($email);
        $this->assertSame('sent',$email->fresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($invoice,$expected): bool {
            $parts=$request['attachments'];
            return $request['to']===['artwork-buyer@example.test'] && count($parts)===3
                && $parts[0]['filename']===$invoice->number.'.pdf'
                && str_starts_with(base64_decode($parts[0]['data'],true),'%PDF-1.4')
                && $parts[1]['content_type']==='image/png' && $parts[2]['content_type']==='application/pdf'
                && base64_decode($parts[1]['data'],true)===$expected[$parts[1]['filename']]
                && base64_decode($parts[2]['data'],true)===$expected[$parts[2]['filename']];
        });
    }
}
