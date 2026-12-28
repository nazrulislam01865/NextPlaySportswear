@props(['name', 'description', 'viewUrl', 'thumbnail' => false])
<div class="np-os-file-row np-os-review-file">
    @if($thumbnail)
        <img class="np-os-file-thumb" src="{{ $viewUrl }}" alt="" loading="lazy">
    @else
        <span class="np-os-file-icon"><x-admin.dashboard-icon name="image" :size="19" /></span>
    @endif
    <div class="np-os-file-copy"><strong>{{ $name }}</strong><p>{{ $description }}</p></div>
    <div class="np-os-actions">
        <a class="np-os-file-view" href="{{ $viewUrl }}" target="_blank" rel="noopener noreferrer" aria-label="View {{ $name }}"><x-admin.dashboard-icon name="eye" :size="16" /> View</a>
        <a class="btn btn-white" href="{{ $viewUrl }}?download=1" aria-label="Download {{ $name }}"><x-admin.dashboard-icon name="download" :size="16" /> Download</a>
    </div>
</div>
