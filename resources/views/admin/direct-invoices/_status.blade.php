@props(['status'])
@php
    $tone = match ((string) $status) {
        'paid', 'succeeded', 'sent' => 'paid',
        'partial', 'awaiting_payment', 'queued' => 'awaiting',
        'processing', 'sending', 'pending', 'review' => 'processing',
        'cancelled', 'failed', 'expired' => 'failed',
        default => 'neutral',
    };
@endphp
<span class="np-di-pill np-di-pill--{{ $tone }}">{{ \Illuminate\Support\Str::headline((string) $status) }}</span>
