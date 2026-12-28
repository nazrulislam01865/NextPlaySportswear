@props([
    'id',
    'name' => null,
    'label' => 'Choose an option',
    'searchPlaceholder' => 'Search options...',
    'searchable' => false,
    'remoteUrl' => null,
    'remoteMin' => 2,
    'remoteDelay' => 350,
    'remoteAllowEmpty' => false,
])

{{-- Progressive enhancement: the original select remains the submitted field and
     works normally if JavaScript is unavailable. Use data-depth on option tags
     for hierarchical choices (for example, product categories). --}}
<div class="np-admin-select" data-np-admin-select
     data-np-select-label="{{ $label }}"
     data-np-select-search-placeholder="{{ $searchPlaceholder }}"
     data-np-select-searchable="{{ ($searchable || $remoteUrl) ? 'true' : 'false' }}"
     @if($remoteUrl)
        data-np-select-remote-url="{{ $remoteUrl }}"
        data-np-select-remote-min="{{ $remoteMin }}"
        data-np-select-remote-delay="{{ $remoteDelay }}"
        data-np-select-remote-allow-empty="{{ $remoteAllowEmpty ? 'true' : 'false' }}"
     @endif>
    <select id="{{ $id }}" @if($name !== null) name="{{ $name }}" @endif
            {{ $attributes->merge(['aria-label' => $label, 'class' => 'admin-input product-control product-select-control np-admin-select-native']) }}>
        {{ $slot }}
    </select>
</div>

@once
    @push('admin-page-styles')
        <link rel="stylesheet" href="{{ asset('css/nextplay-admin-searchable-select.css') }}?v=583e33c7c5">
    @endpush
    @push('admin-page-scripts')
        <script defer src="{{ asset('js/nextplay-admin-searchable-select.js') }}?v=20261228e"></script>
    @endpush
@endonce
