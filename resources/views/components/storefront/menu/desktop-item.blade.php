@props(['item', 'index' => 0, 'align' => 'left', 'browseItem' => null])
@php
    $children = $item->childrenRecursive;
    $url = $item->resolvedUrl();
    $isActive = $url !== '#' && url()->current() === $url;
    $panelId = 'nph-panel-'.(int) $index.'-'.str($item->label)->slug();
    $analytics = str($item->label)->slug('_');
    $isSportIndex = str($item->label)->lower()->squish()->toString() === 'shop by sport' || str_ends_with($url, '#sports');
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
                <div class="nph-menu__grid" style="--nph-columns: {{ min(4, max(1, $children->count())) }}">
                    @foreach($children as $group)
                        @php($groupUrl = $group->resolvedUrl())
                        <section class="nph-menu__group" aria-label="{{ $group->label }}">
                            <div class="nph-menu__group-top">
                                @if(filled($group->image_url ?? null) || filled($group->icon_url ?? null))
                                    <x-storefront.menu.category-media :item="$group" class="nph-menu__media" />
                                @endif
                                <strong>
                                    @if($groupUrl !== '#')
                                        <a class="nph-menu__group-label" href="{{ $groupUrl }}" target="{{ $group->target }}" @if($group->target === '_blank') rel="noopener noreferrer" @endif
                                            data-header-analytics="header_navigation_click" data-header-analytics-label="category_{{ str($group->label)->slug('_') }}">{{ $group->label }}</a>
                                    @else
                                        {{ $group->label }}
                                    @endif
                                </strong>
                            </div>
                            @if($group->childrenRecursive->isNotEmpty())
                                @include('components.storefront.menu.desktop-links', ['children' => $group->childrenRecursive])
                            @endif
                            @if($groupUrl !== '#')
                                <a class="nph-menu__more" href="{{ $groupUrl }}" target="{{ $group->target }}" @if($group->target === '_blank') rel="noopener noreferrer" @endif
                                    data-header-analytics="header_navigation_click" data-header-analytics-label="view_all_{{ str($group->label)->slug('_') }}">View All {{ $group->label }}</a>
                            @endif
                        </section>
                    @endforeach
                </div>
                <div class="nph-menu__foot">
                    <a href="{{ $browseItem?->resolvedUrl() ?? route('products.index') }}" @if($browseItem?->target === '_blank') target="_blank" rel="noopener noreferrer" @endif
                        data-header-analytics="header_navigation_click" data-header-analytics-label="browse_all_products">Browse All Products</a>
                </div>
            </div>
        </div>
    </details>
@endif
