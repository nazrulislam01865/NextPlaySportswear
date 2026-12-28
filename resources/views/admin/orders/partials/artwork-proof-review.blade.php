@php
    $decisionAt = match ($proof->status) {
        'approved' => $proof->approved_at,
        'needs_revision' => $proof->revision_requested_at,
        'rejected' => $proof->rejected_at,
        default => null,
    };
    $productName = $item->product_name ?: $proof->design_name ?: 'Order item';
    $fileCaption = 'Designer proof'.($proof->file_size > 0 ? ' · '.number_format($proof->file_size / 1024, 1).' KB' : '');
@endphp
<article class="np-os-proof-card" data-artwork-proof-id="{{ $proof->id }}" data-artwork-current="{{ $isCurrent ? 'true' : 'false' }}">
    <div class="np-os-row np-os-proof-heading">
        <div>
            <h4>V{{ $proof->version }} · {{ $productName }}</h4>
            @if(filled($proof->design_name) && $proof->design_name !== $productName)<p class="np-os-muted">{{ $proof->design_name }}</p>@endif
            <p class="np-os-muted">Published {{ \App\Support\ViewerTime::render($proof->created_at, 'd M Y, H:i') }}{{ $isCurrent ? '' : ' · Previous version' }}</p>
            @if($decisionAt)<p class="np-os-muted">{{ match($proof->status) {'approved' => 'Approved', 'needs_revision' => 'Revision requested', default => 'Rejected'} }} {{ \App\Support\ViewerTime::render($decisionAt, 'd M Y, H:i') }}</p>@endif
        </div>
        <x-admin.orders.artwork-status :status="$proof->status" :historical="!$isCurrent" />
    </div>
    <x-admin.orders.artwork-file-row :name="$proof->original_name ?: 'Artwork file'" :description="$fileCaption"
        :view-url="route('admin.orders.artwork-proofs.file', [$order, $proof])" />
</article>
