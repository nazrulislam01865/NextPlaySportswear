@php
    $headerCart = $headerCart ?? [
        'items' => [],
        'total_items' => 0,
        'remaining_items' => 0,
        'quantity' => 0,
        'subtotal' => 0,
        'total' => 0,
        'is_empty' => true,
        'checkout_ready' => false,
    ];
    $cartItemCount = (int) ($cartItemCount ?? ($headerCart['total_items'] ?? 0));
    $headerWishlist = $headerWishlist ?? [
        'items' => [],
        'total_items' => 0,
        'remaining_items' => 0,
        'is_empty' => true,
    ];
    $wishlistItemCount = max(0, (int) ($wishlistItemCount ?? ($headerWishlist['total_items'] ?? 0)));
    $wishlistAuthenticated = (bool) ($wishlistAuthenticated ?? false);

    $chrome = app(\App\Services\Storefront\HeaderTopbarService::class)->settings();
    $headerMenu = collect($storefrontMenus['header_navigation'] ?? $storefrontMenus['header'] ?? []);
    // The shipping action is an ordinary admin-managed header item with a
    // presentation class. Keep it outside the regular links, on both devices.
    $shippingMenuItem = $headerMenu->first(fn ($item) => in_array('np-shipping-action', preg_split('/\s+/', trim((string) $item->css_class)) ?: [], true));
    $headerMenu = $headerMenu->reject(fn ($item) => $item === $shippingMenuItem)->values();
    $headerMenu = $chrome['nav_enabled'] ? $headerMenu
        ->reject(fn ($item) => (! $chrome['nav_sports_enabled'] && $item->isSportIndex())
            || (! $chrome['nav_sale_enabled'] && $item->isHeaderDestination('sale.index')))
        ->map(fn ($item) => $item->withHeaderCaption($chrome))->values() : collect();
    $shippingActive = $shippingMenuItem && (($shippingMenuItem->route_name === 'shipping' && request()->routeIs('shipping')) || request()->url() === $shippingMenuItem->resolvedUrl());
    $storefrontReturnUrl = request()->routeIs('login', 'register') ? null : request()->fullUrl();
    $customerAuthenticated = auth('web')->check();
    $accountHref = $customerAuthenticated
        ? route('account.dashboard')
        : route('login', array_filter(['redirect' => $storefrontReturnUrl]));
@endphp

<header
    x-data="{ accountOpen: false }"
    class="storefront-site-header np-site-header np-header-chrome"
    data-np-header-chrome
    aria-label="Site header"
>
    <x-storefront.topbar :chrome="$chrome" />
    @include('components.storefront.menu.main-row')
    @include('components.storefront.menu.desktop-nav')
    @include('storefront.partials.navigation-drawer')
</header>
