{{-- Native modal gives the shared header one keyboard-safe drawer on every storefront page. --}}
@php
    $drawerMenu = collect($headerMenu)->values();
    $drawerQuote = $drawerMenu->first(fn ($item) => ($item->route_name ?? null) === 'quote.request' && $item->childrenRecursive->isEmpty());
    $drawerRows = $drawerMenu->reject(fn ($item) => $item === $drawerQuote)->values();
    $drawerRouteNames = $drawerRows->pluck('route_name')->filter();
    $drawerUtility = app(\App\Services\Storefront\HeaderTopbarService::class);
    $drawerSettings = $drawerUtility->settings();
    $drawerWhatsapp = $drawerUtility->whatsappUrl($drawerSettings);
    $drawerSocial = collect($drawerUtility->activeSocialLinks($drawerSettings))->filter(fn ($url) => \App\Support\PublicUrl::isAllowed($url) && $url !== '#');
@endphp
<dialog id="storefront-mobile-menu" class="nph-drawer" aria-label="Mobile navigation" data-np-drawer>
    <div class="nph-drawer__top">
        <a href="{{ route('home') }}" aria-label="{{ config('storefront.name') }} home" class="nph-drawer__logo">
            <x-storefront.brand-logo variant="navigation" />
        </a>
        <button type="button" data-np-drawer-close class="nph-drawer__close" aria-label="Close navigation" autofocus>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </div>
    <nav class="nph-drawer__body" aria-label="Mobile menu">
        <div data-drawer-panel="root" id="np-drawer-root">
            <form class="nph-drawer__search" action="{{ route('products.index') }}" method="get" role="search"
                  data-storefront-search-suggest data-suggest-url="{{ route('products.suggestions') }}"
                  data-header-search data-header-analytics="header_search_submit" data-header-analytics-label="mobile_product_search">
                <label for="drawer-product-search" class="sr-only">Search products and categories</label>
                <input id="drawer-product-search" type="search" name="q" value="{{ request('q') }}" placeholder="Search products or sports…" autocomplete="off">
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
                <div class="storefront-search-suggestions np-search-suggestions hidden" data-storefront-search-suggestions role="listbox" aria-label="Product suggestions"></div>
            </form>
            @include('storefront.partials.navigation-drawer-rows', ['nodes' => $drawerRows, 'path' => 'root', 'level' => 0])
            <x-storefront.menu.quote-action :item="$drawerQuote" class="nph-drawer__quote" data-header-analytics-label="mobile_bulk_quote" />
            <div class="nph-drawer__utilities">
                @unless($drawerRouteNames->contains('account.dashboard'))
                    <a href="{{ $accountHref }}" data-header-analytics="header_cta_click" data-header-analytics-label="mobile_account">My Account</a>
                @endunless
                @unless($drawerRouteNames->contains('wishlist.index'))
                    <a href="{{ route('wishlist.index') }}" data-header-analytics="header_cta_click" data-header-analytics-label="mobile_wishlist">Wishlist</a>
                @endunless
                @if($drawerSettings['track_order_enabled'] && !$drawerRouteNames->contains('orders.track'))
                    <a href="{{ route('orders.track') }}">{{ $drawerSettings['track_order_label'] }}</a>
                @endif
                @if($shippingMenuItem)
                    <a href="{{ $shippingMenuItem->resolvedUrl() }}" target="{{ $shippingMenuItem->target }}"
                        @if($shippingMenuItem->target === '_blank') rel="noopener noreferrer" @endif
                        @if($shippingActive) aria-current="page" @endif>{{ $shippingMenuItem->label }}</a>
                @endif
                @unless($drawerRouteNames->contains('faq'))<a href="{{ route('faq') }}">Help &amp; Support</a>@endunless
                @unless($drawerRouteNames->contains('cart.index'))<a href="{{ route('cart.index') }}">Cart</a>@endunless
                @unless($drawerRouteNames->contains('contact'))<a href="{{ route('contact') }}">Contact Us</a>@endunless
                @if($drawerSettings['whatsapp_enabled'] && \App\Support\PublicUrl::isAllowed($drawerWhatsapp) && $drawerWhatsapp !== '#')
                    <a href="{{ $drawerWhatsapp }}" target="_blank" rel="noopener noreferrer">{{ $drawerSettings['whatsapp_label'] }}</a>
                @endif
                @if($customerAuthenticated)
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
                @else
                    <a href="{{ route('register') }}">Create an account</a>
                @endif
                @foreach($drawerSocial as $network => $url)
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="Follow NextPlay Sportswear on {{ str($network)->headline() }}">{{ str($network)->headline() }}</a>
                @endforeach
            </div>
        </div>
        @include('storefront.partials.navigation-drawer-panels', ['nodes' => $drawerRows, 'path' => 'root', 'level' => 0])
    </nav>
</dialog>
