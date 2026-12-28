@props([
    'title' => 'My Account',
    'subtitle' => '',
    'account' => [],
    'navigation' => [],
    'fullWidth' => false,
    'contentOnly' => false,
    'ancestors' => [],
])

<section data-account-controls class="acct-frame acct-wrap" aria-labelledby="account-page-title">
    <x-storefront.account.sidebar :account="$account" :navigation="$navigation" />
    <div class="acct-content" id="account-content">
        @if(count($ancestors))
            <nav class="acct-trail" aria-label="Breadcrumb">
                @foreach($ancestors as $label => $href)
                    <a href="{{ $href }}">{{ $label }}</a><span aria-hidden="true">/</span>
                @endforeach
                <span aria-current="page">{{ $title }}</span>
            </nav>
        @else
            <nav class="sr-only" aria-label="Breadcrumb">
                <span>My Account</span><span aria-current="page">{{ $title }}</span>
            </nav>
        @endif
        <header class="acct-page-head">
            <div class="acct-page-intro">
                @isset($titleActions)
                    <div class="acct-heading-row"><h1 id="account-page-title">{{ $title }}</h1>{{ $titleActions }}</div>
                @else
                    <h1 id="account-page-title">{{ $title }}</h1>
                @endisset
                @if(filled($subtitle))<p>{{ $subtitle }}</p>@endif
                @isset($badges)<div class="acct-page-badges">{{ $badges }}</div>@endisset
            </div>
            @isset($actions)<div class="acct-page-actions">{{ $actions }}</div>@endisset
        </header>
        @if (session('status'))
            <div class="acct-alert" role="status">{{ session('status') }}</div>
        @endif
        @if (session('password_status'))
            <div class="acct-alert" role="status">{{ session('password_status') }}</div>
        @endif
        @if ($errors->any())
            <div class="acct-alert acct-alert--error" role="alert">
                <strong>Please review the information below.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if(request()->routeIs('account.artwork.*', 'account.returns.*', 'account.refunds.*', 'account.credit-notes.*', 'account.downloads.*', 'account.bulk-quotes.show', 'account.bulk-quotes.changes', 'account.orders.pay', 'account.orders.reorder', 'account.orders.cancel', 'account.orders.change', 'account.orders.shipments', 'account.orders.shipments.*', 'account.orders.invoice', 'account.orders.returns.*', 'account.orders.exchanges.*'))
            {{-- Existing forms and auxiliary screens retain their established field/control sizing. --}}
            <div class="np-account-typography"><div class="np-account-prototype-content np-account-square-cards">{{ $slot }}</div></div>
        @else
            {{ $slot }}
        @endif
    </div>
</section>
