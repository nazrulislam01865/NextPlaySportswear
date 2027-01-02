@props(['section', 'fallback'])
<picture class="nph-panel-photo" data-card-image-loader>
    @if(filled($section['mobile_image'] ?? null))
        <source media="(max-width: 700px)" srcset="{{ $section['mobile_image'] }}">
    @endif
    <img data-card-image src="{{ ($section['image'] ?? null) ?: asset($fallback) }}" alt="{{ $section['image_alt'] ?? '' }}" width="680" height="400" loading="lazy" decoding="async">
</picture>
