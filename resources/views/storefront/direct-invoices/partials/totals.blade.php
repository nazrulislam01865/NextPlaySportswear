@php($summary = $summary ?? false)
<dl class="np-direct-invoice__totals">
    <div><dt>Subtotal</dt><dd>{{ $invoice->money($invoice->subtotal_minor) }}</dd></div>
    <div><dt>Shipping</dt><dd>{{ $invoice->money($invoice->shipping_minor) }}</dd></div>
    @if($invoice->remote_fee_minor > 0)
        <div><dt>Additional delivery fee</dt><dd>{{ $invoice->money($invoice->remote_fee_minor) }}</dd></div>
    @endif
    @if($summary || $invoice->discount_minor > 0)
        <div><dt>Discount</dt><dd>−{{ $invoice->money($invoice->discount_minor) }}</dd></div>
    @endif
    <div><dt>Tax ({{ rtrim(rtrim(number_format((int) $invoice->tax_basis_points / 100, 2, '.', ''), '0'), '.') }}%)</dt><dd>{{ $invoice->money($invoice->tax_minor) }}</dd></div>
    <div class="np-direct-invoice__total"><dt>Invoice total</dt><dd>{{ $invoice->money($invoice->total_minor) }}</dd></div>
    @if($summary || $paid > 0)
        <div><dt>{{ $summary ? 'Payment received' : 'Paid' }}</dt><dd>{{ $invoice->money($paid) }}</dd></div>
    @endif
    @if($refund > 0)
        <div><dt>Refunded</dt><dd>{{ $invoice->money($refund) }}</dd></div>
    @endif
    @unless($summary)
        <div><dt>{{ $refund > 0 ? 'Remaining original invoice balance' : 'Balance' }}</dt><dd>{{ $invoice->money($balance) }}</dd></div>
    @endunless
</dl>
