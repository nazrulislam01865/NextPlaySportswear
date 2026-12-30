@props(['item'])
<a class="np-discovery__row" href="{{ $item['url'] }}">
    @if (filled($item['presentation_image'] ?? $item['image'] ?? null))
        <img src="{{ $item['presentation_image'] ?? $item['image'] }}" width="70" height="70" loading="lazy" decoding="async" alt="">
    @endif
    <span>{{ $item['display_title'] ?? $item['title'] }}
        @if (array_key_exists('product_count', $item))
            <small>{{ number_format((int) $item['product_count']) }} {{ (int) $item['product_count'] === 1 ? 'product' : 'products' }}</small>
        @endif
    </span>
</a>
