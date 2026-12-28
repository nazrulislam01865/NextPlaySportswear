@props(['item','order','approval' => false])
@php
    $artworkFiles = collect($item->artworkFiles());
@endphp
@if($artworkFiles->isNotEmpty())
<div class="np-os-file-stack">
    @foreach($artworkFiles as $artwork)
        @php
            $extension = strtolower(pathinfo((string) data_get($artwork,'original_name',''),PATHINFO_EXTENSION));
            $viewUrl = route('admin.orders.artwork.show',[$order,$item,$loop->index]);
            $size = (int) data_get($artwork,'size',0);
            $isImage = \App\Support\OrderArtworkPreview::isCandidate($artwork);
        @endphp
        @if($approval)
            @php
                $fileRole = ($artwork['purpose'] ?? 'artwork') === 'reference'
                    ? 'Reference image' : ($order->direct_invoice_id ? 'Sales artwork' : 'Customer artwork');
                $sourceLabel = $artwork['artwork_field_label'] ?? (!empty($artwork['gallery_design_id']) ? 'Existing design' : null);
                $description = collect([$fileRole, $sourceLabel, $size > 0 ? number_format($size / 1024, 1).' KB' : null])->filter()->join(' · ');
            @endphp
            <x-admin.orders.artwork-file-row :name="$artwork['original_name'] ?? 'Artwork file'"
                :description="$description" :view-url="$viewUrl" :thumbnail="$isImage" />
        @else
        <div class="np-os-file-row">
            @if($isImage)<img class="np-os-file-thumb" src="{{ $viewUrl }}" alt="" loading="lazy">
            @else<span class="np-os-file-icon"><x-admin.dashboard-icon name="file" :size="18" /></span>@endif
            <div class="np-os-file-copy"><strong>{{ $artwork['original_name']??'Artwork file' }}</strong><p>{{ ($artwork['purpose']??'artwork')==='reference'?'Reference image':($artwork['artwork_field_label']??(!empty($artwork['gallery_design_id'])?'Existing design':'Artwork')) }} · {{ strtoupper($extension) ?: 'File' }} · {{ $size>0 ? number_format($size/1024,1).' KB':'Size unavailable' }}</p></div>
            <div class="np-os-actions">
                <a class="np-os-file-view" href="{{ $viewUrl }}" target="_blank" rel="noopener"><x-storefront.account.icon name="expand" :size="16" /> View</a>
                <a class="btn btn-white" href="{{ $viewUrl }}?download=1"><x-admin.dashboard-icon name="download" :size="16" /> Download</a>
            </div>
        </div>
        @endif
    @endforeach
</div>
@else
    <p class="np-os-muted">No artwork file was uploaded with this order item.</p>
@endif
