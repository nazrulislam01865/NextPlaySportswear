@props(['section', 'tabs' => [], 'active' => null, 'products' => [], 'page' => 1, 'nextPage' => null])

@if($active && isset($tabs[$active]))
<section id="products" class="hm-gallery hm-space" aria-labelledby="home-gear-title"
    data-home-gear data-gear-endpoint="{{ route('home.gear') }}" data-gear-home="{{ route('home') }}"
    data-active="{{ $active }}" data-page="{{ $page }}">
    <div class="site-container hm-wrap">
        <span id="jersey" aria-hidden="true"></span>
        <div class="hm-heading">
            <x-storefront.home.section-heading align="left" title-id="home-gear-title" :title="$section['title']" :description="$section['description']" />
            @if(filled($section['primary_label']) && \App\Support\PublicUrl::isAllowed($section['primary_url']))
                <a class="hm-text-link" href="{{ $section['primary_url'] }}">{{ $section['primary_label'] }}</a>
            @endif
        </div>
        <nav class="hm-tabs" aria-label="Product collections" data-gear-tabs>
            @foreach($tabs as $key => $label)
                <a id="home-gear-tab-{{ $key }}" class="hm-tab" data-gear-tab="{{ $key }}"
                    href="{{ route('home', ['gear' => $key]) }}#products"
                    @if($key === $active) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div data-gear-panel id="home-gear-panel" aria-labelledby="home-gear-tab-{{ $active }}">
            <div class="hm-grid" data-gear-grid>
                <x-storefront.home.studio.gear-cards :products="$products" />
            </div>
            <p class="hm-empty" data-gear-empty @if(count($products)) hidden @endif>No products are available in this collection yet.</p>
            <div class="hm-more-row" data-gear-more-row @if(!$nextPage) hidden @endif>
                <a class="nps-type-btn np-home-action hm-control hm-more" data-gear-more
                    href="{{ route('home', ['gear' => $active, 'gear_page' => $nextPage ?: 1]) }}#products"
                    data-page="{{ $nextPage }}">{{ $section['settings']['more_label'] }}</a>
            </div>
        </div>
        <div class="hm-status" role="status" aria-live="polite" data-gear-status></div>
    </div>
</section>
@endif
