@props([
    'title' => 'My Account',
    'subtitle' => '',
    'account' => [],
    'navigation' => [],
    'fullWidth' => false,
    'contentOnly' => false,
    'ancestors' => [],
])

{{-- Shared presentation for every authenticated My Account screen. --}}
<section class="np-account-typography np-account-prototype-hero" aria-labelledby="account-page-title">
    <div class="np-account-prototype-container">
        <h1 id="account-page-title">{{ $title }}</h1>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
    </div>
</section>

<section data-account-controls class="np-account-typography np-account-prototype-page {{ $contentOnly ? 'np-account-prototype-page--artwork' : '' }}">
    <div class="np-account-prototype-container">
        <nav class="np-account-trail" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a>
            <span aria-hidden="true">/</span>
            @unless(request()->routeIs('account.dashboard'))
                <a href="{{ route('account.dashboard') }}">My Account</a>
                <span aria-hidden="true">/</span>
            @endunless
            @foreach($ancestors as $label => $href)
                <a href="{{ $href }}">{{ $label }}</a>
                <span aria-hidden="true">/</span>
            @endforeach
            <span aria-current="page">{{ $title }}</span>
        </nav>
        @if (session('status'))
            <div class="np-account-prototype-alert" role="status">{{ session('status') }}</div>
        @endif
        @if (session('password_status'))
            <div class="np-account-prototype-alert" role="status">{{ session('password_status') }}</div>
        @endif
        @if ($errors->any())
            <div class="np-account-prototype-alert np-account-prototype-alert--error" role="alert">
                <strong>Please review the information below.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($fullWidth)
            <div class="np-account-square-cards">{{ $slot }}</div>
        @else
            <div class="np-account-prototype-layout">
                <x-storefront.account.sidebar :account="$account" :navigation="$navigation" />
                <div class="np-account-prototype-content np-account-square-cards" id="account-content">{{ $slot }}</div>
            </div>
        @endif
    </div>
</section>
