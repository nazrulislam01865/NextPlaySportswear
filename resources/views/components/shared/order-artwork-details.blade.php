@props(['customization' => [], 'files' => [], 'order' => null, 'item' => null])
@php($help = (array) data_get($customization, 'configuration.artwork_help', []))
@php($fields = (array) data_get($customization, 'configuration.shared_artwork.fields', []))
@if($files || $fields || !empty($customization['artwork_status']) || !empty($help['mode']))
    <section class="mt-4 min-w-0 rounded-xl border border-slate-200 p-3 text-sm text-slate-600">
        <h5 class="font-black text-brand-ink">{{ \App\Support\ArtworkFieldSettings::SECTION_TITLE }}</h5>
        @if(!empty($customization['artwork_status']))<p class="mt-2">{{ $customization['artwork_status'] }}</p>@endif
        @if(($help['mode'] ?? null) === 'existing')<p class="mt-2 font-bold">Use Existing Design</p>@endif
        @if(($help['mode'] ?? null) === 'help')
            <p class="mt-2 font-bold">Artwork design assistance requested</p>
            @if(filled($help['notes'] ?? null))<p class="whitespace-pre-wrap break-words">{{ $help['notes'] }}</p>@endif
            @if(filled(data_get($help, 'pantone.code')))<p>Pantone: {{ data_get($help, 'pantone.code') }} — {{ data_get($help, 'pantone.name') }}</p>@endif
            @if(filled(data_get($help, 'style.name')))<p>Style: {{ data_get($help, 'style.name') }}</p>@endif
        @endif
        <x-shared.artwork-field-values :fields="$fields" />
        @if($files)
            <ul class="mt-3 grid gap-2">
                @foreach($files as $index => $file)
                    @php($fileLabel = $file['artwork_field_label'] ?? (!empty($file['gallery_design_id']) ? 'Existing design' : (($file['purpose'] ?? '') === 'reference' ? 'Reference image' : 'Artwork')))
                    @php($fileName = $file['original_name'] ?? 'Artwork file')
                    @if($order && $item)
                        @php($canPreview = \App\Support\OrderArtworkPreview::isCandidate($file))
                        <li class="np-order-artwork-file" data-order-artwork-file @if($canPreview) x-data="{ previewFailed: false }" x-init="$nextTick(() => { const img = $el.querySelector('img'); if (img && img.complete && img.naturalWidth === 0) previewFailed = true; })" @endif>
                            @if($canPreview)
                                <a class="np-order-artwork-file__preview" x-show="! previewFailed" href="{{ route('account.orders.configuration-file.preview', [$order, $item, $index]) }}" target="_blank" rel="noopener" aria-label="Open preview of {{ $fileName }} in a new tab">
                                    <img src="{{ route('account.orders.configuration-file.preview', [$order, $item, $index]) }}" alt="{{ $fileLabel }} preview: {{ $fileName }}" loading="lazy" decoding="async" x-on:error="previewFailed = true">
                                </a>
                            @endif
                            <span class="np-order-artwork-file__type" @if($canPreview) x-cloak x-show="previewFailed" @endif aria-hidden="true">{{ \App\Support\OrderArtworkPreview::typeLabel($file) }}</span>
                            <span class="np-order-artwork-file__copy">
                                <span class="font-bold">{{ $fileLabel }}:</span>
                                <span class="np-order-artwork-file__name">{{ $fileName }}</span>
                                @if($canPreview)
                                    <small x-cloak x-show="previewFailed">Preview unavailable. Download the file to view it.</small>
                                @else
                                    <small>Preview not available for this file type. Download the file to view it.</small>
                                @endif
                            </span>
                            <a class="np-order-artwork-file__download" href="{{ route('account.orders.configuration-file', [$order, $item, 'artwork', $index]) }}" download aria-label="Download {{ $fileName }}">
                                <x-storefront.account.icon name="downloads" :size="16" />
                                <span>Download</span>
                            </a>
                        </li>
                    @else
                        <li class="min-w-0 break-words rounded-lg border border-slate-200 p-2">
                            <span class="font-bold">{{ $fileLabel }}:</span>
                            {{ $fileName }}
                        </li>
                    @endif
                @endforeach
            </ul>
        @endif
    </section>
@endif
