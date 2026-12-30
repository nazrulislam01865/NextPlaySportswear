@props(['categories' => [], 'section' => []])
@php
    $entries = collect($categories)->filter(static fn ($item) => is_array($item) && filled($item['title'] ?? null) && filled($item['url'] ?? null))->take(\App\Support\HomepageSectionRegistry::DISCOVERY_LIMITS['categories'])->values();
    $savedUrl = $section['primary_url'] ?? null;
    $link = \App\Support\PublicUrl::isAllowed($savedUrl) && $savedUrl !== '/products' ? $savedUrl : route('products.index');
    $count = $entries->count();
    // Lazy responsive images can use their rendered width. Supply accurate fallbacks
    // for browsers without auto-sizes: single/odd bottom banner, 2:1 edits, or the editorial mosaic.
    $imageSizes = static function (int $position) use ($count): string {
        $mobile = $position === $count && $count % 2 === 1 ? '96vw' : '48vw';
        $desktop = match (true) {
            $count === 1, in_array($count, [6, 8], true) && $position === $count => '90vw',
            $count <= 3 => $position === 1 ? '62vw' : '31vw',
            $position === 1, $position >= 6, $count === 4 && $position === 4 => '46vw',
            default => '23vw',
        };
        return "auto, (max-width: 700px) {$mobile}, {$desktop}";
    };
@endphp
<section id="categories" class="np-discovery site-container" aria-labelledby="np-discovery-categories-title" data-discovery-section>
    <div class="np-discovery__head">
        <x-storefront.home.section-heading align="left" title-id="np-discovery-categories-title"
            :title="$section['title'] ?? 'Shop by category.'"
            :description="$section['description'] ?? 'From team uniforms to the finishing touches.'" />
        <a class="np-discovery__link" href="{{ $link }}">{{ $section['primary_label'] ?? 'All Products' }}</a>
    </div>

    @if ($entries->isNotEmpty())
        <div class="np-discovery__categories np-discovery__categories--{{ $entries->count() }}">
            @foreach ($entries as $item)
                <a class="np-discovery__category" href="{{ $item['url'] }}"
                    @if(filled($item['preview_url'] ?? null)) data-discovery-target="np-category-{{ $loop->index }}"
                        data-discovery-title="{{ $item['display_title'] ?? $item['title'] }}" data-discovery-preview="{{ $item['preview_url'] }}" @endif>
                    <span class="np-discovery__category-media" data-card-image-loader>
                        <x-storefront.home.studio.discovery-image :src="$item['presentation_image'] ?? $item['image'] ?? asset('images/category-placeholder.svg')"
                            :alt="$item['alt'] ?? ''" width="660" height="500"
                            :sizes="$imageSizes($loop->iteration)" />
                    </span>
                    <span class="np-discovery__category-copy">
                        <span class="np-discovery__category-title">{{ $item['display_title'] ?? $item['title'] }}</span>
                        @if (array_key_exists('product_count', $item))
                            <span class="np-discovery__count">{{ number_format((int) $item['product_count']) }} {{ (int) $item['product_count'] === 1 ? 'product' : 'products' }}</span>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>
        @foreach ($entries as $item)
            @continue(blank($item['preview_url'] ?? null))
            <template id="np-category-{{ $loop->index }}">
                @if (filled($item['description'] ?? null))
                    <p class="np-discovery__description">{{ trim(strip_tags($item['description'])) }}</p>
                @endif
                <div class="np-discovery__list" data-discovery-products></div>
                <a class="np-discovery__browse" href="{{ $item['url'] }}">{{ $item['link_label'] ?? 'Browse full collection' }}</a>
            </template>
        @endforeach
        <x-storefront.home.studio.discovery-dialog identifier="categories" />
    @else
        <p class="np-discovery__empty">No categories are available to browse yet.</p>
    @endif
</section>
