{{-- Shared on every storefront route. Only the presentation is projected; URLs, visibility
     and categories still come from the configured storefront menu. --}}
@php
    $navigation = collect($storefrontMenus['header_navigation'] ?? $headerMenu ?? []);
    $browseItem = $navigation->first(fn ($item) => $item->route_name === 'products.index' && $item->label === 'All Products');
    $hasPanels = $navigation->contains(fn ($item) => $item->childrenRecursive->isNotEmpty());
    $desktopItems = $navigation->reject(fn ($item) =>
        $item->route_name === 'quote.request'
        || ($hasPanels && $item === $browseItem)
        || in_array('np-shipping-action', preg_split('/\s+/', trim($item->css_class)) ?: [], true)
    );
@endphp
<nav class="nph-nav" aria-label="Main navigation" data-nph-nav>
    <div class="nph-nav__shell">
        <ul class="nph-nav__items">
            @foreach($desktopItems as $menuItem)
                <li><x-storefront.menu.desktop-item :item="$menuItem" :index="$loop->index" :browse-item="$browseItem" /></li>
            @endforeach
        </ul>
    </div>
</nav>
