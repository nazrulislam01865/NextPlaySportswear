@props([
    'variant' => 'rewards',
    'actionHref' => null,
    'currency' => null,
    'friendReward' => null,
    'referrerReward' => null,
    'minimumOrder' => null,
])

@php
    $currency ??= \App\Support\MarketContext::current();
    $isReferralPage = $variant === 'referral';
    $give = number_format((float) $friendReward, ((float) $friendReward == floor((float) $friendReward)) ? 0 : 2);
    $get = number_format((float) $referrerReward, ((float) $referrerReward == floor((float) $referrerReward)) ? 0 : 2);
    $minimum = number_format((float) $minimumOrder, ((float) $minimumOrder == floor((float) $minimumOrder)) ? 0 : 2);
    $firstLine = $isReferralPage
        ? "Your friend gets {$currency} {$give} off their first eligible order of {$currency} {$minimum} or more."
        : "Your friend gets {$currency} {$give} off their first eligible {$currency} {$minimum} order.";
    $secondLine = $isReferralPage
        ? "You get {$currency} {$get} off a future eligible order after theirs is complete."
        : "You get {$currency} {$get} when their order is complete.";
@endphp

@if($friendReward !== null && $referrerReward !== null && $minimumOrder !== null)
<section class="np-rewards-referral-banner">
    <div class="np-rewards-referral-banner__lead">
        <div class="np-rewards-referral-banner__icon" aria-hidden="true">
            <x-storefront.account.rewards.icon name="account" :size="54" />
            <span>+</span>
        </div>
        <div>
            @if ($isReferralPage)
                <h2>Give {{ $currency }} {{ $give }}. Get {{ $currency }} {{ $get }}.</h2>
            @else
                <h2>GIVE {{ $currency }} {{ $give }}. GET {{ $currency }} {{ $get }}.</h2>
            @endif
            <p>{{ $firstLine }}</p>
            <p>{{ $secondLine }}</p>
        </div>
    </div>

    @if ($actionHref)
        <a href="{{ $actionHref }}" class="btn btn-secondary np-rewards-referral-banner__action">
            <span>REFER A FRIEND</span>
            <x-storefront.account.rewards.icon name="arrow-right" :size="20" />
        </a>
    @endif
</section>
@endif
