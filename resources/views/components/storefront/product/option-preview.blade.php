@props(['value', 'swatchClass' => '', 'preferColor' => false])

@php
    $color = trim((string) ($value['color'] ?? ''));
    $preview = collect($value['images'] ?? [])
        ->push($value['image'] ?? null)
        ->map(fn ($image) => is_array($image) ? ($image['url'] ?? '') : $image)
        ->filter(fn ($url) => is_string($url) && trim($url) !== '' && !str_contains($url, 'product-placeholder.svg'))
        ->first();
    $showImage = filled($preview) && !($preferColor && $color !== '');
@endphp

@if($showImage || $color !== '')
    <span {{ $attributes }} data-option-preview aria-hidden="true">
        @if($showImage)
            <img src="{{ $preview }}" alt="" loading="lazy" decoding="async" data-option-preview-image>
        @endif
        @if($color !== '')
            <span data-option-swatch class="{{ $swatchClass }}" style="background-color: {{ $color }}" @if($showImage) hidden @endif></span>
        @endif
    </span>
@endif
