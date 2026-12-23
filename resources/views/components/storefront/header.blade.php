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

    $headerMenu = collect($storefrontMenus['header_navigation'] ?? $storefrontMenus['header'] ?? []);
    // The shipping action is an ordinary admin-managed header item with a
    // presentation class. Keep it outside the regular links, on both devices.
    $shippingMenuItem = $headerMenu->first(fn ($item) => in_array('np-shipping-action', preg_split('/\s+/', trim((string) $item->css_class)) ?: [], true));
    $headerMenu = $headerMenu->reject(fn ($item) => $item === $shippingMenuItem)->values();
    $headerMenuCount = max(1, $headerMenu->count());
    $shippingActive = $shippingMenuItem && (($shippingMenuItem->route_name === 'shipping' && request()->routeIs('shipping')) || request()->url() === $shippingMenuItem->resolvedUrl());
    $cartActive = request()->routeIs('cart.*');
    $wishlistActive = request()->routeIs('wishlist.*');
    $contactActive = request()->routeIs('contact') || request()->routeIs('contact.store');
    $trackActive = request()->routeIs('orders.track') || request()->routeIs('orders.track.lookup');

    $storefrontReturnUrl = request()->routeIs('login', 'register') ? null : request()->fullUrl();
    $customerAuthenticated = auth('web')->check();
    $customer = auth('web')->user();
    $accountHref = $customerAuthenticated
        ? route('account.dashboard')
        : route('login', array_filter(['redirect' => $storefrontReturnUrl]));
    $accountLabel = $customerAuthenticated ? 'My Account' : 'Sign in';
    $accountGreeting = $customerAuthenticated
        ? 'Hello, '.str((string) ($customer?->name ?: 'customer'))->before(' ')->limit(18, '')->toString()
        : 'Hello, sign in';
    $accountActive = request()->routeIs('account.*');

    $whatsappDigits = preg_replace('/\D+/', '', (string) config('storefront.whatsapp'));
    $whatsappUrl = config('storefront.whatsapp_url') ?: ($whatsappDigits ? 'https://wa.me/'.$whatsappDigits : '#');
    $socialLinks = collect(config('storefront.social', []))->filter(fn ($url) => filled($url) && $url !== '#');
@endphp

<header
    x-data="{ accountOpen: false }"
    class="storefront-site-header np-site-header np-header-chrome"
    data-np-header-chrome
    aria-label="Site header"
>
    <x-storefront.topbar />
    @include('components.storefront.menu.main-row')
    @include('components.storefront.menu.desktop-nav')
    @include('storefront.partials.navigation-drawer')
</header>
