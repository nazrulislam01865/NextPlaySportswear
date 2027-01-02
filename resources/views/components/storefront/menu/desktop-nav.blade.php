{{-- Shared on every storefront route. Only the presentation is projected; URLs, visibility
     and categories still come from the configured storefront menu. --}}
@php
    $chrome ??= \App\Services\Storefront\HeaderChromeFields::defaults();
    $navigation = collect($headerMenu ?? $storefrontMenus['header_navigation'] ?? []);
    $browseItem = $navigation->first(fn ($item) => $item->route_name === 'products.index' && $item->childrenRecursive->isEmpty());
    $hasPanels = $navigation->contains(fn ($item) => $item->childrenRecursive->isNotEmpty());
    $desktopItems = $navigation->reject(fn ($item) =>
        ($hasPanels && $item === $browseItem)
        || in_array('np-shipping-action', preg_split('/\s+/', trim($item->css_class)) ?: [], true)
    );
@endphp
@if($chrome['nav_enabled'])
<nav class="nph-nav" aria-label="Main navigation" data-nph-nav>
    <div class="site-container nph-nav__shell">
        <ul class="nph-nav__items">
            @foreach($desktopItems as $menuItem)
                <li><x-storefront.menu.desktop-item :item="$menuItem" :index="$loop->index" :browse-item="$browseItem" :chrome="$chrome" /></li>
            @endforeach
        </ul>
    </div>
</nav>
@endif
