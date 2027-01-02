@php($acctLinks = $chrome)
<div class="np-head-row" data-header-main-row>
    <div class="site-container np-head-shell">
        <button type="button" class="np-mobile-menu-toggle np-head-drawer-trigger" data-np-drawer-toggle aria-label="Open navigation" aria-expanded="false" aria-controls="storefront-mobile-menu"><x-storefront.menu.action-icon name="menu" /></button>
        @if($chrome['header_logo_enabled'])
        <a href="{{ route('home') }}" class="np-head-brand" aria-label="{{ config('storefront.name') }} home" data-header-analytics="header_navigation_click" data-header-analytics-label="logo_home">
            <x-storefront.brand-logo variant="navigation" />
        </a>
        @endif
        @if($chrome['header_search_enabled'])
        {{-- One real search form moves below the controls on narrow screens. --}}
        <div class="np-head-search-wrap" data-storefront-search-suggest data-suggest-url="{{ route('products.suggestions') }}">
            <form class="np-head-search np-catalog-search-shell" action="{{ route('products.index') }}" method="GET" role="search" aria-label="Product search" data-header-search data-header-analytics="header_search_submit" data-header-analytics-label="product_search">
                <x-storefront.menu.action-icon name="search" />
                <label for="site-product-search" class="sr-only">Search products and categories</label>
                <input class="np-catalog-search-input" id="site-product-search" type="search" name="q" value="{{ request('q') }}" aria-controls="site-product-suggestions" autocomplete="off" data-mobile-placeholder="{{ $chrome['header_mobile_search_placeholder'] }}" placeholder="{{ $chrome['header_search_placeholder'] }}">
                <button class="np-catalog-search-submit" type="submit">{{ $chrome['header_search_label'] }}</button>
            </form>
            <div id="site-product-suggestions" class="np-head-suggestions hidden" data-storefront-search-suggestions role="listbox" aria-label="Product suggestions"></div>
        </div>
        @endif
        <div class="np-head-actions">
            @if($chrome['account_action_enabled'])
            <div class="np-head-action-wrap">
                <a class="np-head-action" href="{{ $accountHref }}" aria-label="{{ $chrome['account_title'] }}" aria-expanded="false" aria-controls="nav-account-popover" data-header-action="account" data-header-analytics="header_cta_click" data-header-analytics-label="{{ $customerAuthenticated ? 'customer_account_menu' : 'login_menu' }}">
                    <x-storefront.menu.action-icon name="user" /><span class="np-head-account-label">{{ $chrome['account_title'] }}</span>
                </a>
                <div class="np-head-panel" id="nav-account-popover" data-header-panel="account" aria-label="Account options" hidden>
                    <h2>{{ $chrome['account_title'] }}</h2>
                    @if($customerAuthenticated)
                        <a href="{{ route('account.dashboard') }}" class="np-head-panel-link">{{ $chrome['account_title'] }}</a>
                    @else
                        <div class="np-head-signin"><a href="{{ $accountHref }}">{{ $chrome['account_signin_label'] }}</a> / <a href="{{ route('register') }}">{{ $chrome['account_register_label'] }}</a></div>
                    @endif
                    @if($acctLinks['acct_orders_enabled'])<a class="np-head-panel-link" href="{{ route('account.orders.index') }}">{{ $acctLinks['acct_orders_label'] }}</a>@endif
                    @if($acctLinks['acct_track_enabled'])<a class="np-head-panel-link" href="{{ route('orders.track') }}">{{ $acctLinks['acct_track_label'] }}</a>@endif
                    @if($acctLinks['acct_quotes_enabled'])<a class="np-head-panel-link" href="{{ route('account.bulk-quotes.index') }}">{{ $acctLinks['acct_quotes_label'] }}</a>@endif
                    @if($customerAuthenticated)
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="np-head-panel-link" type="submit">{{ $chrome['account_signout_label'] }}</button></form>
                    @endif
                </div>
            </div>
            @endif
            {{-- The product-card wishlist also reads account/market endpoints from this action.
                 Keep its data source available when its presentation is hidden. --}}
            <div class="np-head-action-wrap np-head-wishlist storefront-wishlist-hover" @if(! $chrome['wishlist_action_enabled']) hidden style="display:none" @endif>
                <a class="np-head-action" href="{{ route('wishlist.index') }}" data-wishlist-action-label="{{ $chrome['wishlist_title'] }}" aria-label="{{ $chrome['wishlist_title'] }}, {{ $wishlistItemCount }} item{{ $wishlistItemCount === 1 ? '' : 's' }}" aria-expanded="false" aria-controls="nav-wishlist-popover" data-header-action="wishlist" data-wishlist-header-link data-wishlist-authenticated="{{ $wishlistAuthenticated ? '1' : '0' }}" data-wishlist-initial-count="{{ $wishlistItemCount }}" data-wishlist-storage-key="{{ \App\Services\Wishlist\WishlistHeaderService::guestStorageKey() }}" data-wishlist-currency="{{ \App\Support\MarketContext::current() }}" data-wishlist-symbol="{{ \App\Support\MarketContext::symbol() }}" data-wishlist-guest-products="{{ route('wishlist.guest-products') }}" data-wishlist-status-endpoint="{{ route('wishlist.status') }}" data-wishlist-preview-endpoint="{{ route('wishlist.preview') }}" data-header-analytics="header_cta_click" data-header-analytics-label="wishlist">
                    <x-storefront.menu.action-icon name="heart" /><span class="np-head-count" data-wishlist-count aria-hidden="true">{{ $wishlistItemCount > 99 ? '99+' : $wishlistItemCount }}</span>
                </a>
                @if($chrome['wishlist_action_enabled']) @include('components.storefront.menu.wishlist-preview') @endif
            </div>
            @if($chrome['cart_action_enabled'])
            <div class="np-head-action-wrap">
                <a class="np-head-action" href="{{ route('cart.index') }}" aria-label="{{ $chrome['cart_accessible_label'] }}, {{ $cartItemCount }} item{{ $cartItemCount === 1 ? '' : 's' }}" aria-expanded="false" aria-controls="nav-cart-popover" data-header-action="cart" data-header-analytics="header_cta_click" data-header-analytics-label="cart">
                    <x-storefront.menu.action-icon name="cart" /><span class="np-head-count storefront-cart-count-badge" aria-hidden="true">{{ $cartItemCount > 99 ? '99+' : $cartItemCount }}</span>
                </a>
                @include('components.storefront.menu.cart-preview')
            </div>
            @endif
        </div>
    </div>
</div>
