@props(['item'])
{{-- The text beside this decorative thumbnail supplies its accessible name.
     Use only the material linked to this category; no unrelated stock imagery. --}}
<span {{ $attributes->class(['nph-category-media']) }} aria-hidden="true" @if(filled($item->image_url ?? null)) data-card-image-loader @endif>
    @if(filled($item->image_url ?? null))
        <img src="{{ $item->image_url }}" alt="" loading="lazy" decoding="async" width="290" height="126" data-nph-category-photo data-card-image>
    @endif
    <span class="nph-category-media__fallback" data-nph-category-fallback @if(filled($item->image_url ?? null)) hidden @endif>
        @if(filled($item->icon_url ?? null))
            <x-storefront.category-icon :label="$item->label" :icon-url="$item->icon_url" />
        @endif
    </span>
</span>
