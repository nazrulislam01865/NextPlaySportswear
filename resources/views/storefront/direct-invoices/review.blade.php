@php
    $paid = $invoice->paidMinor();
    $balance = $invoice->balanceMinor();
    $refund = $invoice->refundMinor();
    $requiresReview = ($financeHold ?? false) || collect($payments ?? [])->contains(fn ($payment) => $payment->review_required || $payment->status === 'review');
    $confirmed = $invoice->status === 'paid' && $balance === 0 && $refund === 0 && !$requiresReview;
    $displayStatus = $refund > 0 ? 'Refund recorded' : ($requiresReview ? 'Under review' : $invoice->statusLabel());
    $currentStep = $confirmed ? 3 : ($invoice->status === 'processing' ? 2 : 1);
@endphp
<x-layouts.storefront :seo="$seo">
    <section class="nps-type-body np-direct-invoice np-direct-invoice--review">
        <div class="np-direct-invoice__container">
            @include('storefront.direct-invoices.partials.steps', ['currentStep' => $currentStep])
            <header class="np-direct-invoice__page-heading np-direct-invoice__review-heading">
                <div>
                    <nav class="np-direct-invoice__breadcrumb" aria-label="Breadcrumb">
                        <a href="{{ $lookupUrl }}">Payments</a><span aria-hidden="true">/</span><span aria-current="page">{{ $invoice->number }}</span>
                    </nav>
                    <h1 class="nps-type-h1">Review your invoice</h1>
                    <p>Check your order details before making a payment.</p>
                </div>
                <div class="np-direct-invoice__heading-actions">
                    @if(!empty($downloadUrl) && $invoice->pdf_path && $invoice->pdf_sha256)
                        <a href="{{ $downloadUrl }}" class="btn btn-outline nps-template-cta">Download PDF</a>
                    @endif
                    <button type="button" class="btn btn-outline nps-template-cta np-direct-invoice__print" data-direct-invoice-print>@include('storefront.direct-invoices.partials.icon', ['icon' => 'print']) Print invoice</button>
                </div>
            </header>
            @include('storefront.direct-invoices.partials.messages', ['inlineFields' => $canPay && $payMinor > 0 ? ['agree'] : []])
            <div class="np-direct-invoice__review-grid">
                @include('storefront.direct-invoices.partials.document', ['invoice' => $invoice])
                <aside class="np-direct-invoice__aside" aria-labelledby="direct-invoice-summary">
                    <div class="np-direct-invoice__summary">
                    <div class="np-direct-invoice__summary-header">
                        <h2 id="direct-invoice-summary" class="nps-type-h4">Payment summary</h2>
                        <span @class(['np-direct-invoice__badge', 'is-warning' => in_array($invoice->status, ['awaiting_payment','partial','processing'],true), 'is-success' => $confirmed])>{{ $displayStatus }}</span>
                    </div>
                    <div class="np-direct-invoice__summary-body">
                    <dl class="np-direct-invoice__summary-facts">
                        <div><dt>Order type</dt><dd>{{ $invoice->orderType() }}</dd></div>
                        <div><dt>Total quantity</dt><dd>{{ number_format($invoice->items->sum('quantity')) }} pcs</dd></div>
                    </dl>
                    @include('storefront.direct-invoices.partials.totals', ['summary' => true])
                    <div class="np-direct-invoice__amount">
                        <span>{{ $refund > 0 || $requiresReview || $invoice->status === 'cancelled' ? 'Payment on hold' : ($paid < $invoice->required_minor ? 'Required payment now' : 'Outstanding balance') }}</span>
                        <strong class="nps-type-h2">{{ $invoice->money($payMinor) }}</strong>
                        <small>Invoice balance: {{ $invoice->money($balance) }}</small>
                    </div>
                    @if($refund > 0)
                        <p class="np-direct-invoice__notice" role="status">A refund has been recorded. Contact NextPlay if you have questions; refunded amounts are not automatically collected again.</p>
                    @elseif($requiresReview)
                        <p class="np-direct-invoice__notice" role="status">A payment requires finance review. Do not try to pay again until NextPlay confirms the next step.</p>
                    @elseif($confirmed)
                        <p class="np-direct-invoice__notice is-success" role="status">@include('storefront.direct-invoices.partials.icon', ['icon' => 'check']) Your invoice is fully paid.</p>
                    @elseif($canPay && $payMinor > 0)
                        @if($invoice->status === 'processing')
                            <p class="np-direct-invoice__notice" role="status">A secure payment session is in progress. If you have already submitted a payment, allow verification to complete before retrying.</p>
                        @endif
                        <form method="POST" action="{{ $payUrl }}" class="nps-form np-direct-invoice__form" data-direct-invoice-payment>
                            @csrf
                            {{-- These values bind the reviewed snapshot only. Checkout recalculates
                                 the actual payable amount/currency under the invoice lock. --}}
                            <input type="hidden" name="expected_amount_minor" value="{{ $payMinor }}">
                            <input type="hidden" name="expected_paid_minor" value="{{ $invoice->paidMinor() }}">
                            <input type="hidden" name="expected_currency" value="{{ $invoice->currency }}">
                            <div class="np-direct-invoice__field">
                            <label class="np-direct-invoice__agreement" for="direct-invoice-agree">
                                <input id="direct-invoice-agree" type="checkbox" name="agree" value="1" required data-direct-invoice-agreement aria-invalid="{{ $errors->has('agree') ? 'true' : 'false' }}" @error('agree') aria-describedby="direct-invoice-agree-error" autofocus @enderror>
                                <span>I have reviewed the invoice and agree to the payment terms.</span>
                            </label>
                            @error('agree')<p id="direct-invoice-agree-error" class="nps-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" disabled class="btn btn-secondary nps-template-cta np-direct-invoice__action" data-direct-invoice-submit>@include('storefront.direct-invoices.partials.icon', ['icon' => 'lock']) {{ $invoice->status === 'processing' ? 'Continue secure payment' : 'Pay' }} {{ $invoice->money($payMinor) }}</button>
                        </form>
                        <noscript><p class="np-direct-invoice__notice">Enable JavaScript to confirm that you have reviewed this invoice and continue to secure payment.</p></noscript>
                    @elseif($paymentMessage)
                        <p class="np-direct-invoice__notice" role="status">{{ $paymentMessage }}</p>
                    @elseif(!$confirmed)
                        <p class="np-direct-invoice__notice" role="status">Payment is currently unavailable for this invoice. Please contact NextPlay if you need help.</p>
                    @endif
                    @if($orderUrl)
                        <a href="{{ $orderUrl }}" class="btn btn-outline nps-template-cta np-direct-invoice__action">View linked order</a>
                    @endif
                    <div class="np-direct-invoice__stripe">
                        @include('storefront.direct-invoices.partials.icon', ['icon' => 'lock']) Powered by Stripe
                    </div>
                    </div>
                    </div>
                    <p class="np-direct-invoice__help">Need help? <a href="{{ route('contact') }}">Contact your NextPlay sales representative.</a></p>
                </aside>
            </div>
        </div>
    </section>
</x-layouts.storefront>
