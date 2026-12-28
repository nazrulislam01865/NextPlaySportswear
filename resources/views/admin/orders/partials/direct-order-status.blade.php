@php
    $tone = match($status) {
        'paid', 'completed', 'delivered' => 'paid',
        'partially_paid', 'pending', 'processing', 'payment_review', 'on_hold' => 'pending',
        'failed', 'cancelled', 'refunded', 'partially_refunded' => 'attention',
        default => 'neutral',
    };
@endphp
<span class="np-do-pill np-do-pill--{{ $tone }}">{{ $label }}</span>
