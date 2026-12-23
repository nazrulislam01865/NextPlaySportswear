@php
    $user = auth('web')->user();
    $summary = $user ? app(\App\Services\Storefront\CustomerAccountService::class)->identity($user) : [];
    $currency = config('payments.gateways.'.config('payments.default').'.currency');
@endphp
<header class="acct-topbar">
    <div class="acct-wrap acct-topbar-inner">
        <a class="acct-wordmark" href="{{ route('home') }}" aria-label="{{ config('storefront.name') }} home">
            @if(\App\Support\StorefrontBranding::hasCustomLogo())
                <img src="{{ \App\Support\StorefrontBranding::logoUrl() }}" alt="{{ config('storefront.name') }}">
            @else
                <img src="{{ asset('images/checkout-wordmark.png') }}" alt="{{ config('storefront.name') }}">
            @endif
        </a>
        <nav class="acct-topnav" aria-label="Customer utilities">
            @if(filled($currency))<span class="acct-currency" aria-label="Payment provider currency: {{ $currency }}">{{ $currency }}</span>@endif
            <a href="{{ route('account.support.index') }}"><x-storefront.account.icon name="support" :size="16" /> <span>Help</span></a>
            <a href="{{ route('account.dashboard') }}"><span class="acct-avatar">{{ $summary['initials'] ?? '' }}</span><span>My Account</span></a>
        </nav>
    </div>
</header>
