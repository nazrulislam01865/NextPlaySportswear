@props(['order'])
@php
    $item = $order->items->first();
    $proof = $order->artworkProofs->first();
    $canPay = $order->canPay();
    $details = route('account.orders.show', $order);
    $shipped = in_array($order->status, ['shipped', 'partially_shipped'], true);
    $currency = strtoupper($order->currency ?: config('commerce.currency', 'USD'));
    $symbol = ['USD' => '$', 'GBP' => '£', 'EUR' => '€', 'CAD' => 'CA$', 'AUD' => 'A$'][$currency] ?? '';
@endphp
<article class="acct-order-row">
    <div class="acct-order-identity">
        <img src="{{ \App\Support\PublicMedia::url(null, $item?->image_url, '/images/product-placeholder.svg') }}" alt="" width="64" height="64" loading="lazy">
        <div>
            <a class="acct-order-number" href="{{ $details }}">{{ $order->order_number }}</a>
            <p>{{ $item?->product_name ?? 'Order' }}{{ $order->items->count() > 1 ? ' + '.($order->items->count() - 1).' more' : '' }}</p>
            <small>{{ \App\Support\ViewerTime::render($order->placed_at ?? $order->created_at, 'j M Y') }} · {{ $order->total_quantity }} pcs</small>
        </div>
    </div>
    <div class="acct-order-badges">
        @if($proof)
            <span class="acct-order-pill is-orange">Artwork review</span>
        @else
            <x-storefront.account.orders.history-status-pill :status="$order->status" />
        @endif
        <x-storefront.account.orders.history-status-pill :status="$order->payment_status" type="payment" :cancelled="$order->status === 'cancelled'" />
    </div>
    <div class="acct-order-total">
        <strong>{{ $order->awaitingQuotePrice() ? 'Pending invoice' : $symbol.number_format((float) $order->grand_total, 2) }}</strong>
        @unless($order->awaitingQuotePrice())<small>{{ $currency }}</small>@endunless
    </div>
    <div class="acct-order-actions">
        @if($proof)<a class="acct-button acct-button--primary" href="{{ route('account.artwork.show', $proof) }}">Review Artwork</a>@endif
        @if($canPay)<a class="acct-button {{ $proof ? '' : 'acct-button--primary' }}" href="{{ route('account.orders.pay', $order) }}">Pay Now</a>
        @elseif($shipped)<a class="acct-button" href="{{ route('account.orders.shipments', $order) }}">Track Order</a>@endif
        <a class="acct-button" href="{{ $details }}" aria-label="View details for order {{ $order->order_number }}">{{ $proof || $canPay || $shipped ? 'Details' : 'View Order' }}</a>
    </div>
</article>
