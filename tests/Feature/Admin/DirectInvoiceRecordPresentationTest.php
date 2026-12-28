<?php

namespace Tests\Feature\Admin;

use App\Models\DirectInvoice;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectInvoiceRecordPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function draft(): DirectInvoice
    {
        return DirectInvoice::query()->create([
            'number'=>'NPS-PI-RECORDQA','customer_name'=>'QA Buyer','customer_email'=>'buyer@example.test',
            'country'=>'GB','currency'=>'GBP','issue_date'=>now(),'status'=>'draft',
            'subtotal_minor'=>10000,'total_minor'=>10000,'required_minor'=>10000,
        ]);
    }

    public function test_unready_draft_explains_block_and_disables_visible_issue_action(): void
    {
        $invoice=$this->draft();
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]), 'admin');
        $response=$this->get(route('admin.direct-invoices.show',$invoice))->assertOk()
            ->assertSee('Issue &amp; send email',false)
            ->assertSee('Set a valid due date on or after the issue date',false)
            ->assertSee('aria-describedby="invoice-issuance-blocker"',false);
        $this->assertMatchesRegularExpression('/<button[^>]*type="button"[^>]*disabled[^>]*aria-describedby="invoice-issuance-blocker"/',$response->getContent());
        $response->assertDontSee('action="'.route('admin.direct-invoices.issue',$invoice).'"',false);
        $this->assertSame('draft',$invoice->fresh()->status);
        $this->assertDatabaseCount('direct_invoice_emails',0);
    }

    public function test_issued_detail_links_real_email_and_secure_invoice_and_keeps_cancel_confirmation(): void
    {
        config(['app.key'=>'base64:'.base64_encode(str_repeat('r',32))]);
        $invoice=$this->draft();
        app(DirectInvoiceTokenService::class)->renew($invoice);
        $invoice->forceFill(['status'=>'awaiting_payment','issued_at'=>now(),'due_date'=>now()->addWeek()])->save();
        $email=$invoice->emails()->create([
            'recipient_name'=>$invoice->customer_name,'recipient_email'=>$invoice->customer_email,
            'subject'=>'Invoice QA','status'=>'sent','sent_at'=>now(),
        ]);
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $this->get(route('admin.direct-invoices.show',$invoice))->assertOk()
            ->assertSee('View sent email')
            ->assertSee(route('admin.direct-invoice-emails.show',$email))
            ->assertDontSee('Open customer invoice')->assertSee('Copy payment link')
            ->assertSee('class="btn np-danger-link"',false)
            ->assertSee('Confirm cancellation');
        $this->get(route('admin.direct-invoice-emails.show',$email))->assertOk()->assertDontSee('Open customer invoice');
        $this->assertSame('awaiting_payment',$invoice->fresh()->status);
        $this->assertSame('sent',$email->fresh()->status);
    }
}
