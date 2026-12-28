@php
    $resultState = $resultState ?? 'unknown';
    $hasInvoice = isset($invoice, $payment);
    $confirmed = $hasInvoice && ($confirmed ?? false) && $resultState === 'confirmed';
    $heading = match ($resultState) {
        'confirmed' => $confirmed ? 'Payment successful' : 'Payment status',
        'failed' => 'Payment unsuccessful',
        'review' => 'Payment under review',
        'processing' => 'Payment processing',
        default => 'Payment status',
    };
    $resultIcon = $confirmed ? 'check' : ($resultState === 'failed' ? 'alert' : 'clock');
@endphp
<x-layouts.storefront :seo="$seo">
    <section class="nps-type-body np-direct-invoice np-direct-invoice--status">
        <div class="np-direct-invoice__container">
            @include('storefront.direct-invoices.partials.steps', ['currentStep' => $hasInvoice ? 3 : 2])
            <div class="np-direct-invoice__result-wrap">
                <article class="np-direct-invoice__lookup-card np-direct-invoice__result" data-direct-invoice-result>
                    <header class="np-direct-invoice__page-heading np-direct-invoice__result-heading">
                        <div @class(['np-direct-invoice__result-icon', 'is-success' => $confirmed])>
                            @include('storefront.direct-invoices.partials.icon', ['icon' => $resultIcon])
                        </div>
                        <h1 class="nps-type-h1">{{ $heading }}</h1>
                        <p role="status">
                            @if($confirmed)
                                Thank you, {{ \Illuminate\Support\Str::before($invoice->customer_name, ' ') }}. Your payment has been verified.
                            @else
                                {{ $message }}
                            @endif
                        </p>
                    </header>
                    @include('storefront.direct-invoices.partials.messages')
                    @if($hasInvoice)
                        <dl class="np-direct-invoice__totals np-direct-invoice__result-facts">
                            <div><dt>Invoice number</dt><dd>{{ $invoice->number }}</dd></div>
                            <div><dt>Payment reference</dt><dd>NPS-PAY-{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</dd></div>
                            <div class="np-direct-invoice__result-total"><dt>{{ $confirmed ? 'Amount paid' : 'Attempted amount' }}</dt><dd>{{ $invoice->money($payment->amount_minor) }}</dd></div>
                            <div><dt>Outstanding balance</dt><dd>{{ $invoice->money($invoice->balanceMinor()) }}</dd></div>
                            <div><dt>Linked order</dt><dd>
                                @if($orderUrl && $invoice->order)
                                    <a href="{{ $orderUrl }}">{{ $invoice->order->order_number }}</a>
                                @elseif($invoice->order)
                                    {{ $invoice->order->order_number }}
                                @else
                                    Not created
                                @endif
                            </dd></div>
                        </dl>
                        @if($confirmed && $invoice->order)
                            <p class="np-direct-invoice__notice is-success">@include('storefront.direct-invoices.partials.icon', ['icon' => 'check']) <span>Your order is confirmed. {{ $invoice->balanceMinor() ? 'The remaining balance can be paid using the same invoice.' : 'The invoice is now fully paid.' }}</span></p>
                        @elseif($resultState === 'processing' || $resultState === 'review')
                            <p class="np-direct-invoice__notice is-warning">@include('storefront.direct-invoices.partials.icon', ['icon' => 'clock']) <span>Please do not make a duplicate payment while verification or finance review is pending.</span></p>
                        @endif
                    @endif
                    <div class="np-direct-invoice__status-actions">
                        @if($reviewUrl)
                            <a class="btn btn-primary nps-template-cta np-direct-invoice__action" href="{{ $reviewUrl }}">{{ $confirmed ? 'View invoice & payment status' : ($resultState === 'failed' ? 'Retry payment' : 'Return to invoice') }}</a>
                        @else
                            <a class="btn btn-primary nps-template-cta np-direct-invoice__action" href="{{ $lookupUrl }}">Make a payment</a>
                        @endif
                        @if($confirmed)
                            <button type="button" class="btn btn-outline nps-template-cta np-direct-invoice__action" data-direct-invoice-print>@include('storefront.direct-invoices.partials.icon', ['icon' => 'print']) Print confirmation</button>
                        @endif
                    </div>
                    @unless($hasInvoice)
                        <p class="np-direct-invoice__help">Need help? <a href="{{ route('contact') }}">Contact NextPlay.</a></p>
                    @endunless
                </article>
            </div>
        </div>
    </section>
</x-layouts.storefront>
