<?php

namespace App\Http\Controllers\Admin;

use App\Data\EmailMessage;
use App\Http\Controllers\Controller;
use App\Models\DirectInvoiceEmail;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Services\Invoices\DirectInvoiceCustomerProvisioner;
use Illuminate\View\View;

final class DirectInvoiceEmailController extends Controller
{
    public function index(): View
    {
        abort_unless(auth('admin')->user()?->canAdmin('direct_invoices.view'),403);
        return view('admin.direct-invoice-emails.index',[
            'emails'=>DirectInvoiceEmail::query()->with('invoice:id,number')->latest('id')->paginate($this->adminPerPage(25)),
            'canManage'=>(bool)auth('admin')->user()?->canAdmin('direct_invoices.manage'),
        ]);
    }

    public function show(DirectInvoiceEmail $email, DirectInvoiceCustomerProvisioner $customers, DirectInvoicePaymentService $payments): View
    {
        abort_unless(auth('admin')->user()?->canAdmin('direct_invoices.view'),403);
        $email->load('invoice.items');
        $canManage=(bool)auth('admin')->user()?->canAdmin('direct_invoices.manage');
        $previewHtml = null;

        if ($invoice = $email->invoice) {
            // Render exactly the sent-mail layout, but only from current stored
            // metadata. Do NOT generate payment, password, or verification
            // tokens, read artwork bytes, or represent an historical archive.
            $canPay = $payments->canPay($invoice);
            $money = fn(int $minor) => $invoice->money($minor).' '.$invoice->currency;
            $awaitsSetup = $customers->awaitsPasswordSetup($invoice);
            $awaitsVerification = $customers->awaitsVerification($invoice);
            $secondaryActions = [];
            if ($awaitsSetup) {
                $secondaryActions[] = ['role'=>'setup','label'=>'Set password and verify email','url'=>'#preview-setup'];
            }
            if ($awaitsVerification) {
                $secondaryActions[] = ['role'=>'verification','label'=>'Verify email address','url'=>'#preview-verify'];
            }
            if ($awaitsSetup) {
                $secondaryActions[] = ['role'=>'recovery','label'=>'Request a password setup link','url'=>'#preview-recovery'];
            }
            $attachments = [
                ['type'=>'data','name'=>$invoice->number.'.pdf','mime'=>'application/pdf'],
            ];
            foreach ($invoice->items as $item) {
                $attachment = $item->attachment;
                if (is_array($attachment) && filled($attachment['original_name'] ?? null)) {
                    $name = basename(str_replace('\\','/', (string) $attachment['original_name']));
                    $attachments[] = ['type'=>'data','name'=>'artwork-'.($item->position + 1).'-'.$name,'size'=>$attachment['size'] ?? null];
                }
            }

            $message = new EmailMessage(
                key:'invoice.customer-proforma',
                recipients:[['email'=>$email->recipient_email,'name'=>$email->recipient_name]],
                subject:$email->subject,
                heading:'Your NextPlay proforma invoice',
                introLines:[
                    'Your proforma invoice is ready. Please review the details and payment status online.',
                    'Your order is created only after the required payment is verified.',
                    ...($awaitsSetup || $awaitsVerification ? ['You can complete your optional customer account setup using the private account action below.'] : []),
                ],
                details:[
                    'Invoice number'=>$invoice->number,
                    'Issue date'=>$invoice->issue_date?->format('j M Y') ?? 'Not specified',
                    'Due date'=>$invoice->due_date?->format('j M Y') ?? 'Not specified',
                    'Invoice total'=>$money($invoice->total_minor),
                    'Payment received'=>$money($invoice->paidMinor()),
                    'Outstanding'=>$money($invoice->balanceMinor()),
                    'Amount payable'=>$canPay ? $money($payments->payableMinor($invoice)) : 'Review payment status',
                ],
                actionText:$canPay ? 'View invoice & pay' : 'View invoice',
                actionUrl:'#preview-invoice',
                outroLines:[
                    'The attached PDF contains your agreed invoice details. The secure page shows the current payment status and available payment options.',
                    'Your private link grants access to this invoice and should not be forwarded. If it expires, please contact NextPlay for a new link.',
                ],
                attachments:$attachments,
                secondaryActions:$secondaryActions,
            );

            $previewHtml = view('emails.customer.direct-invoice',['emailMessage'=>$message])->render();
        }

        return view('admin.direct-invoice-emails.show',['email'=>$email,'canManage'=>$canManage,'previewHtml'=>$previewHtml]);
    }
}
