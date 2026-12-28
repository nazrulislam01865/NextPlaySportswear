<div><dt>Subtotal</dt><dd>{{ $invoice->money((int)$invoice->subtotal_minor) }}</dd></div>
<div><dt>Shipping</dt><dd>{{ $invoice->money((int)$invoice->shipping_minor) }}</dd></div>
@if($invoice->remote_fee_minor)<div><dt>Additional delivery fee</dt><dd>{{ $invoice->money((int)$invoice->remote_fee_minor) }}</dd></div>@endif
@if(!($document ?? false) || $invoice->discount_minor)<div><dt>Discount</dt><dd>−{{ $invoice->money((int)$invoice->discount_minor) }}</dd></div>@endif
<div><dt>Tax ({{ rtrim(rtrim(number_format((int)$invoice->tax_basis_points / 100, 2, '.', ''), '0'), '.') ?: '0' }}%)</dt><dd>{{ $invoice->money((int)$invoice->tax_minor) }}</dd></div>
<div class="np-di-total"><dt>Invoice total</dt><dd>{{ $invoice->money((int)$invoice->total_minor) }}</dd></div>
@if($invoice->status !== 'draft' || ($document ?? false))
    @if(!($document ?? false) || $invoice->paidMinor())<div><dt>{{ ($document ?? false) ? 'Paid' : 'Payment received' }}</dt><dd>{{ $invoice->money($invoice->paidMinor()) }}</dd></div>@endif
    @if($invoice->refundMinor() > 0)<div><dt>Refunded</dt><dd>{{ $invoice->money($invoice->refundMinor()) }}</dd></div>@endif
    @if($document ?? false)<div><dt>Balance</dt><dd>{{ $invoice->money($invoice->balanceMinor()) }}</dd></div>@endif
@endif
