<?php

namespace App\Jobs;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Models\DirectInvoiceEmail;
use App\Services\Invoices\DirectInvoiceService;
use App\Services\Invoices\DirectInvoiceCustomerProvisioner;
use App\Services\Invoices\DirectInvoiceEmailAttachments;
use App\Services\Email\TransactionalEmailManager;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendDirectInvoiceEmail implements ShouldQueue
{
    use Queueable;

    // A transport may accept a message but time out. Do not blindly send it again.
    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public int $emailId) {}

    public function handle(EmailService $mailer, DirectInvoiceTokenService $tokens, DirectInvoiceService $invoices, DirectInvoicePaymentService $payments): void
    {
        $delivery = DB::transaction(function () {
            $email = DirectInvoiceEmail::query()->lockForUpdate()->find($this->emailId);
            if (! $email || $email->status !== 'queued') return null;
            $email->update(['status' => 'sending']);
            return $email;
        });
        if (! $delivery) return;

        try {
            $invoice = $delivery->invoice;
            $url = $invoice ? $tokens->url($invoice) : null;
            if (! config('direct-invoices.enabled', false) || ! $mailer->enabled() || ! $url || ! $invoice->issued_at
                || strcasecmp($delivery->recipient_email, $invoice->customer_email) !== 0) {
                $delivery->update(['status' => 'failed']);
                return;
            }
            // Do not send private artwork to a stale or mismatched linked-account
            // recovery address. Historical invoices without a linked account
            // retain the issued recipient snapshot.
            if ($invoice->user_id && (!$invoice->user?->isCustomer()
                || strcasecmp($invoice->user->email,$invoice->customer_email)!==0)) {
                $delivery->update(['status'=>'failed']);
                return;
            }
            $pdf = $invoices->document($invoice);
            $plan = app(DirectInvoiceEmailAttachments::class)->plan($invoice,$pdf);
            $balance = $invoice->balanceMinor();
            $canPay = $payments->canPay($invoice);
            $payable = $canPay ? $invoice->money($payments->payableMinor($invoice)).' '.$invoice->currency : null;
            $money = fn (int $minor) => $invoice->money($minor).' '.$invoice->currency;
            $provisioner = app(DirectInvoiceCustomerProvisioner::class);
            $verificationUrl = $provisioner->awaitsVerification($invoice)
                ? app(TransactionalEmailManager::class)->verificationUrl($invoice->user)
                : null;
            $awaitsSetup = $provisioner->awaitsPasswordSetup($invoice);
            $setupUrl = $awaitsSetup ? $provisioner->passwordSetupLink($invoice) : null;
            // Invoice is the primary customer action; account setup is a
            // separate one-time, expiring link and not a payment authorization.
            $secondaryActions = [];
            if ($setupUrl) $secondaryActions[] = ['label'=>'Set password — one-time link','url'=>$setupUrl,'role'=>'setup'];
            if ($verificationUrl) $secondaryActions[] = ['label'=>'Verify email address','url'=>$verificationUrl];
            if ($awaitsSetup && !$setupUrl) $secondaryActions[] = ['label'=>'Request a password setup link','url'=>route('password.request')];
            $pendingPayment = $awaitsSetup && $invoices->mayResend($invoice);
            $artworkNotes = [];
            if ($plan['attachedArtwork'] > 0) {
                $artworkNotes[] = $plan['attachedArtwork'].' artwork file(s) accompany the invoice PDF as email attachments.';
            }
            if ($plan['overflow'] !== []) {
                $artworkNotes[] = 'The following artwork exceeds this email’s attachment limits. These files are not attached to this email:';
                foreach ($plan['overflow'] as $file) {
                    $artworkNotes[] = $file['name'].' ('.number_format($file['size']/1024/1024,2).' MB)';
                }
                $artworkNotes[] = 'Open the secure invoice, sign in and complete any required account verification, then download these files privately from the invoice page.';
            }
            $mailer->sendNow(new EmailMessage(
                key: 'invoice.customer-proforma', recipients: [['email' => $invoice->customer_email, 'name' => $invoice->customer_name]],
                subject: $delivery->subject, heading: 'Your NextPlay proforma invoice',
                introLines: [
                    'Your proforma invoice is ready. Please review the details and payment status online.',
                    'Your order is created only after the required payment is verified.',
                    ...($setupUrl ? [
                        'Your NextPlay customer account is ready for setup. Before paying, use the private one-time password setup link below to set a password and verify your email.',
                        'Then use View invoice & pay to review your invoice. The password setup link expires; request a fresh link if needed.',
                    ] : ($verificationUrl ? [
                        'Your NextPlay customer account is awaiting email verification. Verify your email before paying, then reopen the secure invoice link.', 
                        ...($awaitsSetup ? ['If your password setup link has expired, request a new one using the link below.'] : []),
                    ] : [])),
                ],
                details: [
                    'Invoice number' => $invoice->number,
                    'Issue date' => $invoice->issue_date->format('j M Y'),
                    'Due date' => $invoice->due_date?->format('j M Y') ?? 'Not specified',
                    ...(filled($invoice->postal_code) ? ['Delivery postcode' => $invoice->postal_code] : []),
                    'Invoice total' => $money($invoice->total_minor),
                    'Payment received' => $money($invoice->paidMinor()),
                    'Outstanding' => $money($balance),
                    'Amount payable' => $verificationUrl ? 'Verify email to continue' : ($payable ?? 'Review payment status'),
                ],
                actionText: ($canPay || $pendingPayment) ? 'View invoice & pay' : 'View invoice',
                actionUrl: $url,
                outroLines: [
                    'The attached PDF contains your agreed invoice details. The secure page shows the current payment status and available payment options.',
                    ...$artworkNotes,
                    'Your private link grants access to this invoice and should not be forwarded. If it expires, please contact NextPlay for a new link.',
                ],
                replyTo: config('transactional_email.recipients.sales') ?: config('transactional_email.brand.support_email'),
                replyToName: config('transactional_email.brand.name', 'NextPlay Sportswear'),
                metadata: ['direct_invoice_email_id' => $delivery->id, 'direct_invoice_id' => $invoice->id],
                attachments: $plan['attachments'],
                secondaryActions: $secondaryActions,
            ));
            $delivery->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $error) {
            // Intentionally do not log the message, exception text, or URLs.
            Log::warning('Direct invoice email job failed.',['outbox_id'=>$delivery->id,'error_type'=>$error::class,'source_line'=>$error->getLine()]);
            // Keep the issued invoice intact. Sales can retry explicitly; no raw
            // token, customer document or provider error is stored in the outbox.
            $delivery->update(['status' => 'failed']);
        }
    }

    public function failed(?Throwable $error): void
    {
        DirectInvoiceEmail::query()->whereKey($this->emailId)->whereIn('status', ['sending','queued'])->update(['status' => 'failed']);
    }
}
