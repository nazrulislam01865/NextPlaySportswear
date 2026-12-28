@props(['status', 'historical' => false])
@php
    [$label, $tone] = match ($status) {
        'pending_review' => $historical ? ['Superseded', 'neutral'] : ['Awaiting approval', 'warning'],
        'approved' => ['Approved', 'success'],
        'published_approved' => ['Published proofs approved', 'success'],
        'incomplete' => ['Not all artwork sent', 'warning'],
        'needs_revision' => ['Revision requested', 'warning'],
        'rejected' => ['Rejected', 'error'],
        'not_sent' => ['Not sent for review', 'warning'],
        'not_uploaded' => ['Not uploaded', 'neutral'],
        default => ['No current decision', 'neutral'],
    };
@endphp
<span class="np-os-tag np-os-proof-status np-os-proof-status--{{ $tone }}">{{ $label }}</span>
