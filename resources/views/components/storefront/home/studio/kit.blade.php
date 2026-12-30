@props(['categories' => [], 'section' => []])
@php
    $items = collect($categories)->filter(fn ($item) => filled(data_get($item, 'url')) && filled(data_get($item, 'title')))->take(5);
@endphp
@if($items->isNotEmpty())
<section class="hm-kit hm-space site-container hm-wrap" id="kit" aria-labelledby="home-kit-title" data-discovery-section>
    <span id="gear" aria-hidden="true"></span>
    <div class="hm-heading">
            <x-storefront.home.section-heading align="left" title-id="home-kit-title" :title="$section['title']" :description="$section['description']" />
    </div>
    <div class="hm-kit-grid">
        @foreach($items as $item)
            @php
                $title = $item['display_title'] ?? $item['title'];
                $image = $item['presentation_image'] ?? $item['image'] ?? asset('images/category-placeholder.svg');
            @endphp
            <a class="hm-kit-card" href="{{ $item['url'] }}"
                @if(filled($item['preview_url'] ?? null)) data-discovery-target="hm-kit-preview-{{ $loop->index }}" data-discovery-title="{{ $title }}" data-discovery-preview="{{ $item['preview_url'] }}" @endif>
                <span class="hm-kit-media" data-card-image-loader>
                    <x-storefront.home.studio.discovery-image :src="$image" :alt="$item['alt'] ?? ''" sizes="(max-width:700px) 48vw, (max-width:1440px) 19vw, 260px" width="480" height="400" />
                </span>
                <h3>{{ $title }}</h3>
            </a>
            @if(filled($item['preview_url'] ?? null))
                <x-storefront.home.studio.merch-category-template :id="'hm-kit-preview-'.$loop->index" :item="$item" />
            @endif
        @endforeach
    </div>
    <x-storefront.home.studio.discovery-dialog identifier="kit" />
</section>
@endif
