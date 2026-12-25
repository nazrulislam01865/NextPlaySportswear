@props(['item', 'index' => 0, 'align' => 'left', 'browseItem' => null])
@php
    $children = $item->childrenRecursive;
    $url = $item->resolvedUrl();
    $isActive = $url !== '#' && url()->current() === $url;
    $panelId = 'nph-panel-'.(int) $index.'-'.str($item->label)->slug();
    $analytics = str($item->label)->slug('_');
    $isSportIndex = $item->isSportIndex();
@endphp
@if($children->isEmpty())
    @if($url !== '#')
        <a href="{{ $url }}" target="{{ $item->target }}" @if($item->target === '_blank') rel="noopener noreferrer" @endif
            @class(['nph-nav__trigger', 'nph-nav__sale' => $item->route_name === 'sale.index', $item->css_class])
            @if($isActive) aria-current="page" @endif
            data-header-analytics="header_navigation_click" data-header-analytics-label="{{ $analytics }}">{{ $item->label }}</a>
    @else
        <span class="nph-nav__trigger">{{ $item->label }}</span>
    @endif
@else
    <details class="nph-menu" data-nph-menu name="nph-desktop-navigation">
        <summary class="nph-nav__trigger {{ $item->css_class }}" aria-controls="{{ $panelId }}"
            data-header-analytics="header_navigation_click" data-header-analytics-label="{{ $analytics }}">
            <span>{{ $item->label }}</span>
            <svg class="nph-nav__caret" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div id="{{ $panelId }}" class="nph-menu__panel" role="region" aria-label="{{ $item->label }} submenu">
            <div class="nph-menu__inner">
                <div class="nph-menu__head">
                    @if($isSportIndex && $url !== '#')
                        <a class="nph-menu__title" href="{{ $url }}" target="{{ $item->target }}" @if($item->target === '_blank') rel="noopener noreferrer" @endif
                            data-header-analytics="header_navigation_click" data-header-analytics-label="{{ $analytics }}_view_all"><strong>{{ $item->label }}</strong></a>
                    @else
                        <strong>{{ $item->label }}</strong>
                    @endif
                    @if($isSportIndex)
                        <a class="nph-menu__more" href="{{ $browseItem?->resolvedUrl() ?? route('products.index') }}"
                            @if($browseItem?->target === '_blank') target="_blank" rel="noopener noreferrer" @endif data-header-analytics="header_navigation_click" data-header-analytics-label="all_products">All Products</a>
                    @elseif($url !== '#')
                        <a class="nph-menu__more" href="{{ $url }}" target="{{ $item->target }}" @if($item->target === '_blank') rel="noopener noreferrer" @endif
                            data-header-analytics="header_navigation_click" data-header-analytics-label="{{ $analytics }}_view_all">View All {{ $item->label }}</a>
                    @endif
                </div>
                @if($isSportIndex)
                    <div class="nph-menu__sport-sections">
                        @foreach($item->sportSections() as $section)
                            @if($heading = $section['heading'])
                                <section class="nph-menu__sport-section" aria-label="{{ $heading->label }}">
                                    <h2 class="nph-menu__sport-heading">
                                        @if(filled($heading->image_url) || filled($heading->icon_url))
                                            <x-storefront.menu.category-media :item="$heading" class="nph-menu__sport-heading-media" />
                                        @endif
                                        @if(($headingUrl = $heading->resolvedUrl()) !== '#')
                                            <a href="{{ $headingUrl }}" target="{{ $heading->target }}" @if($heading->target === '_blank') rel="noopener noreferrer" @endif
                                                data-header-analytics="header_navigation_click" data-header-analytics-label="category_{{ str($heading->label)->slug('_') }}">{{ $heading->label }}</a>
                                        @else
                                            {{ $heading->label }}
                                        @endif
                                    </h2>
                                    @include('components.storefront.menu.desktop-group-grid', ['children' => $section['groups'], 'sportCards' => true])
                                </section>
                            @else
                                @include('components.storefront.menu.desktop-group-grid', ['children' => $section['groups'], 'sportCards' => true])
                            @endif
                        @endforeach
                    </div>
                @else
                    @include('components.storefront.menu.desktop-group-grid', ['children' => $children, 'sportCards' => false])
                @endif
                <div class="nph-menu__foot">
                    <a href="{{ $browseItem?->resolvedUrl() ?? route('products.index') }}" @if($browseItem?->target === '_blank') target="_blank" rel="noopener noreferrer" @endif
                        data-header-analytics="header_navigation_click" data-header-analytics-label="browse_all_products">Browse All Products</a>
                </div>
            </div>
        </div>
    </details>
@endif
