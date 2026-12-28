<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\DirectInvoice;
use App\Models\DirectInvoicePayment;
use App\Models\User;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\StripeIdentity;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DirectInvoicePaymentController extends Controller
{
    public function __construct(
        private readonly DirectInvoiceTokenService $tokens,
        private readonly DirectInvoicePaymentService $payments,
    ) {}

    public function lookup(Request $request): View
    {
        return view('storefront.direct-invoices.lookup', [
            'customer' => $this->verifiedCustomer($request),
            'seo' => $this->seo('Find your invoice'),
        ]);
    }

    public function find(Request $request): RedirectResponse
    {
        try {
            $input = $request->validate([
                'number' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9-]+$/D'],
                'email' => ['required', 'email', 'max:255'],
            ], [], ['number'=>'invoice number', 'email'=>'email address']);
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('direct-invoices.lookup'));
        }
        $customer = $this->verifiedCustomer($request);
        if ($customer && strcasecmp($customer->email, trim($input['email'])) === 0) {
            $invoice = DirectInvoice::where('number', $input['number'])
                ->where('user_id', $customer->id)->whereNotNull('issued_at')
                ->whereNull('cancelled_at')->first();
            if ($invoice && strcasecmp($invoice->customer_email, trim($input['email'])) === 0) {
                return redirect()->route('direct-invoices.show', ['number' => $invoice->number]);
            }
        }

        // Identical response for unknown number/email, unmatched account and guest.
        // No enumerable public lookup or unauthenticated email dispatch.
        return redirect()->route('direct-invoices.lookup')->with('status',
            'For your privacy, use the secure link in your invoice email or sign in to your verified customer account.');
    }

    public function token(Request $request, string $token): RedirectResponse
    {
        $invoice = $this->tokens->resolve($token);
        if ($invoice && $this->pendingAccountSetup($invoice)) {
            // The valid bearer proves access to the email link, not ownership
            // of the customer account. Do not grant invoice access or sign in.
            return redirect()->route('direct-invoices.lookup')->with('status',
                'Your invoice link is valid. For your security, complete the one-time password setup or verify your email using the links in your invoice email. Then reopen View invoice & pay. If the setup link has expired, use Forgot password on the sign-in page to request a new one. No payment has started.');
        }
        if (! $invoice || ! $this->linkedAccountAvailable($invoice)) {
            return redirect()->route('direct-invoices.lookup')->with('status',
                'This secure invoice link cannot be used. Please contact NextPlay Sales for assistance.');
        }

        // Exchange the bearer link for a narrowly scoped session grant. Neither
        // the token nor its raw hash is put into subsequent URLs, views or Stripe metadata.
        $request->session()->regenerate();
        $request->session()->put('direct_invoice_access', [
            'id' => $invoice->id,
            'proof' => $this->sessionProof($invoice),
        ]);

        return redirect()->route('direct-invoices.show', ['number' => $invoice->number]);
    }

    public function show(Request $request, string $number): View
    {
        $invoice = $this->authorizedInvoice($request, $number);
        $invoice->load(['items', 'order']);
        $order = $invoice->order;
        $customer = $this->verifiedCustomer($request);
        $orderUrl = $order && ! $order->trashed() && $customer && (int) $order->user_id === (int) $customer->id
            ? route('account.orders.show', $order) : null;

        // The Stripe return is exchanged for an invoice-scoped, one-use result
        // grant. No provider session identifier or success flag is put in the
        // resulting address. Reload the persisted receipt after authorization.
        $result = $request->session()->get('direct_invoice_result');
        if (is_array($result) && (int) ($result['invoice_id'] ?? 0) === (int) $invoice->id) {
            $request->session()->forget('direct_invoice_result');
            $paymentId = $result['payment_id'] ?? null;
            if (is_int($paymentId) && (int) ($result['expires_at'] ?? 0) > now()->timestamp) {
                $payment = $invoice->payments()->find($paymentId);
                if ($payment) {
                    return $this->resultView($invoice, $payment, $orderUrl);
                }
            }
        }

        $reason = $this->payments->unavailableReason($invoice);
        $canPay = $reason === null;
        $amount = $this->payments->payableMinor($invoice);

        return view('storefront.direct-invoices.review', [
            'invoice' => $invoice,
            'canPay' => $canPay,
            'financeHold' => $this->payments->requiresReview($invoice),
            'payMinor' => $amount,
            'paymentMessage' => $amount === 0 ? null : $reason,
            'payUrl' => route('direct-invoices.checkout', ['number' => $invoice->number]),
            'lookupUrl' => route('direct-invoices.lookup'),
            'downloadUrl' => route('direct-invoices.download', ['number' => $invoice->number]),
            'orderUrl' => $orderUrl,
            'payments' => $invoice->payments()->latest('id')->get(),
            'seo' => $this->seo('Review your invoice'),
        ]);
    }

    public function checkout(Request $request, string $number): RedirectResponse
    {
        $invoice = $this->authorizedInvoice($request, $number);
        // No amount/currency/source/order IDs accepted from the browser.
        try {
            $expected = $request->validate([
                'agree' => ['required', 'accepted'],
                'expected_amount_minor' => ['required', 'integer', 'min:1', 'max:99999999'],
                'expected_paid_minor' => ['required', 'integer', 'min:0', 'max:199999998'],
                'expected_currency' => ['required', 'string', 'in:USD,GBP,AUD,EUR'],
            ], ['agree.required'=>'Please confirm you have reviewed the invoice and agree to the payment terms.', 'agree.accepted'=>'Please confirm you have reviewed the invoice and agree to the payment terms.']);
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('direct-invoices.show', ['number'=>$invoice->number]));
        }
        try {
            $url = $this->payments->checkout($invoice, (int) $expected['expected_amount_minor'], $expected['expected_currency'], (int) $expected['expected_paid_minor']);
            if (! StripeIdentity::validCheckoutUrl($url)) {
                throw new PaymentGatewayException('Invalid hosted checkout destination.');
            }

            return redirect()->away($url);
        } catch (PaymentGatewayException $exception) {
            return redirect()->route('direct-invoices.show', ['number' => $invoice->number])->withErrors([
                'payment' => $exception->getMessage(),
            ]);
        }
    }

    public function returned(Request $request): RedirectResponse|View
    {
        $sessionId = $request->query('session_id');
        if (StripeIdentity::validSessionId($sessionId)) {
            $payment = DirectInvoicePayment::query()->where('provider_session_id', $sessionId)->first();
            if ($payment && $this->canView($request, $payment->invoice)) {
                if (in_array($payment->status, ['pending', 'processing'], true)) {
                    try {
                        $this->payments->reconcile($payment);
                    } catch (PaymentGatewayException) {
                        // An unavailable provider cannot be treated as a declined or successful capture.
                    }
                }
                // Redirect to the clean authorized invoice URL. The next
                // page reads the current persisted receipt, never query flags.
                $request->session()->put('direct_invoice_result', [
                    'invoice_id' => (int) $payment->direct_invoice_id,
                    'payment_id' => (int) $payment->id,
                    'expires_at' => now()->addMinutes(2)->timestamp,
                ]);

                return redirect()->route('direct-invoices.show', ['number' => $payment->invoice->number]);
            }
        }

        return view('storefront.direct-invoices.status', [
            'message' => 'Your payment return was received. Payment status is updated only after secure provider verification. Open the link in your invoice email or sign in to view your invoice.',
            'invoice' => null,
            'payment' => null,
            'resultState' => 'unknown',
            'confirmed' => false,
            'reviewUrl' => null,
            'lookupUrl' => route('direct-invoices.lookup'),
            'orderUrl' => null,
            'seo' => $this->seo('Verifying payment'),
        ]);
    }

    private function resultView(DirectInvoice $invoice, DirectInvoicePayment $payment, ?string $orderUrl): View
    {
        $held = $payment->review_required || $payment->status === 'review'
            || $invoice->refundMinor() > 0
            || $invoice->order?->invoiceFinanceHold()
            || app(\App\Services\DirectInvoices\DirectInvoiceFinancialRisk::class)->invoiceHasRisk($invoice->id);
        $state = match (true) {
            $held => 'review',
            $payment->status === 'paid' && $payment->paid_at !== null => 'confirmed',
            in_array($payment->status, ['failed', 'expired'], true) => 'failed',
            default => 'processing',
        };
        $message = match ($state) {
            'confirmed' => 'Payment confirmed securely.',
            'review' => 'Your transaction needs financial review. Please contact NextPlay Sales before making another payment.',
            'failed' => 'The payment was unsuccessful or the session expired. Review your invoice before retrying.',
            default => 'Your payment confirmation is still being verified securely.',
        };

        return view('storefront.direct-invoices.status', [
            'invoice' => $invoice,
            'payment' => $payment,
            'resultState' => $state,
            'confirmed' => $state === 'confirmed',
            'message' => $message,
            'reviewUrl' => route('direct-invoices.show', ['number' => $invoice->number]),
            'lookupUrl' => route('direct-invoices.lookup'),
            'orderUrl' => $state === 'confirmed' ? $orderUrl : null,
            'seo' => $this->seo('Payment status'),
        ]);
    }

    public function download(Request $request, string $number): StreamedResponse
    {
        $invoice = $this->authorizedInvoice($request, $number);
        $path = $invoice->pdf_path;
        abort_unless(is_string($path) && str_starts_with($path, 'direct-invoices/'.$invoice->id.'/')
            && Storage::disk('local')->exists($path), 404);
        $file = Storage::disk('local')->path($path);
        abort_unless(is_file($file) && hash_equals((string) $invoice->pdf_sha256, hash_file('sha256', $file)), 404);

        return Storage::disk('local')->download($path, $invoice->number.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function artwork(Request $request, string $number, int $itemId): StreamedResponse
    {
        $invoice = $this->authorizedInvoice($request, $number);
        $item = $invoice->items()->whereKey($itemId)->firstOrFail();

        try {
            $file = app(\App\Services\Invoices\DirectInvoiceEmailAttachments::class)->privateArtwork($invoice, $item);
        } catch (\RuntimeException) {
            abort(404);
        }

        // Never interpret uploaded artwork as page content. The same exact
        // invoice authorization also protects historical, already-paid PDFs.
        $filename = preg_replace('/[^A-Za-z0-9 ._-]/', '_', basename($file['name'])) ?: 'artwork';

        return Storage::disk('local')->download($file['path'], $filename, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizedInvoice(Request $request, string $number): DirectInvoice
    {
        $invoice = DirectInvoice::where('number', $number)->first();
        abort_unless($invoice && $this->canView($request, $invoice), 404);

        return $invoice;
    }

    private function canView(Request $request, DirectInvoice $invoice): bool
    {
        if (! $invoice->issued_at || $invoice->cancelled_at || $invoice->status === 'cancelled'
            || ! $this->linkedAccountAvailable($invoice)) {
            return false;
        }
        $customer = $this->verifiedCustomer($request);
        if ($customer && (int) $invoice->user_id === (int) $customer->id) {
            return true;
        }
        $grant = $request->session()->get('direct_invoice_access');

        return is_array($grant) && (int) ($grant['id'] ?? 0) === (int) $invoice->id
            && $invoice->token_expires_at?->isFuture()
            && is_string($invoice->token_hash) && $invoice->token_hash !== ''
            && is_string($grant['proof'] ?? null)
            && hash_equals($this->sessionProof($invoice), $grant['proof']);
    }

    private function pendingAccountSetup(DirectInvoice $invoice): bool
    {
        if ($invoice->user_id === null) {
            return false;
        }
        $customer = $invoice->user()->first();

        return $customer && $customer->isCustomer() && $customer->invoice_account_setup_pending
            && $customer->email_verified_at === null
            && strcasecmp($invoice->customer_email, $customer->email) === 0;
    }

    private function linkedAccountAvailable(DirectInvoice $invoice): bool
    {
        if ($invoice->user_id === null) {
            return true;
        }
        $customer = $invoice->user()->first();

        return $customer && $customer->isCustomer() && $customer->email_verified_at !== null;
    }

    private function verifiedCustomer(Request $request): ?User
    {
        $customer = $request->user('web');

        return $customer instanceof User && $customer->isCustomer() && $customer->email_verified_at !== null
            ? $customer : null;
    }

    private function sessionProof(DirectInvoice $invoice): string
    {
        return hash_hmac('sha256', (string) $invoice->id.':'.$invoice->token_hash, (string) config('app.key'));
    }

    private function seo(string $title): array
    {
        return ['title' => $title.' | NextPlay Sportswear', 'robots' => 'noindex, nofollow'];
    }
}
