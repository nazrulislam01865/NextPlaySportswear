@props(['order', 'installment' => null])
@php
    $currency = $order->currency ?: 'USD';
    $money = fn ($amount) => \App\Support\MarketContext::format((float) $amount, $currency);
@endphp
<aside class="acct-panel np-pay-summary" aria-labelledby="np-pay-summary-title">
    <h2 id="np-pay-summary-title">Order Summary</h2>
    @if($order->awaitingQuotePrice())
        <p class="np-pay-lead">This bulk quotation order is awaiting final invoice pricing from sales. No payment is due yet.</p>
        <dl class="np-pay-total"><dt>Order total</dt><dd>Pending invoice</dd></dl>
    @else
        <dl class="np-pay-lines">
            <div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div>
            <div><dt>Customization</dt><dd>{{ $money($order->displayCustomizationTotal()) }}</dd></div>
            <div><dt>Discount @if($order->coupon_code)<small>({{ $order->coupon_code }})</small>@endif</dt><dd>−{{ $money($order->discount_total) }}</dd></div>
            <div><dt>Shipping charges</dt><dd>{{ $money($order->displayShippingTotal()) }}</dd></div>
            <div><dt>Tax</dt><dd>{{ $money($order->tax_total) }}</dd></div>
        </dl>
        <dl class="np-pay-total"><dt>Order total</dt><dd>{{ $money($order->grand_total) }}</dd></dl>
        <dl class="np-pay-due">
            <dt>Amount due now <small>{{ $currency }}</small></dt>
            <dd>{{ $money($installment ? \App\Payments\Money::fromMinor((int) $installment->amount_minor, (string) $currency) : $order->outstandingAmount()) }}</dd>
        </dl>
    @endif
    <dl class="np-pay-status">
        <div><dt>Order status</dt><dd>{{ $order->statusLabel() }}</dd></div>
        <div><dt>Payment status</dt><dd>{{ $order->paymentStatusLabel() }}</dd></div>
    </dl>
</aside>
