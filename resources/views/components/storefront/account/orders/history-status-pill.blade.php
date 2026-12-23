@props([
    'status',
    'type' => 'order',
    'cancelled' => false,
])

@php
    $label = $type === 'payment'
        ? (string) config('commerce.payment_statuses.'.$status, \Illuminate\Support\Str::headline((string) $status))
        : (string) config('commerce.order_statuses.'.$status, \Illuminate\Support\Str::headline((string) $status));

    // Pending is a payment state, not a successful payment. The prototype uses plain-language labels.
    if ($type === 'payment' && $status === 'pending') {
        $label = $cancelled ? 'Not paid' : 'Unpaid';
    }
    $tone = match($status) {
        'paid', 'completed', 'delivered' => 'green',
        'design_review', 'proof_approval', 'in_production', 'partially_shipped', 'shipped', 'processing' => 'blue',
        'pending_payment', 'payment_review', 'quote_invoice_requested', 'awaiting_artwork' => 'orange',
        'failed', 'payment_failed', 'cancelled' => 'red',
        'refunded', 'partially_refunded' => 'purple',
        default => 'slate',
    };
@endphp

<span class="np-order-history-status is-{{ $tone }}">{{ $label }}</span>
