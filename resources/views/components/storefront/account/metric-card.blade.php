{{-- One shared My Account metric/counter card. Geometry and hierarchy follow
     the Bulk Quotes counter cards; tone only changes semantic colour. Values
     are always supplied by the controller/service; nothing is counted here. --}}
@props([
    'icon',
    'value',
    'label',
    'caption' => null,
    'tone' => 'blue',
    'href' => null,
])

@php
    $tone = in_array($tone, ['blue', 'orange', 'green', 'red', 'purple', 'slate'], true) ? $tone : 'blue';
    $classes = 'np-account-metric-card np-account-metric-card--'.$tone.($href ? ' is-link' : '');
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
@else
    <div {{ $attributes->merge(['class' => $classes]) }}>
@endif
        <span class="np-account-metric-card__icon"><x-storefront.account.icon :name="$icon" :size="24" /></span>
        <span class="np-account-metric-card__copy">
            <strong class="np-account-metric-card__value">{{ $value }}</strong>
            <span class="np-account-metric-card__label">{{ $label }}</span>
            @if(filled($caption))<small class="np-account-metric-card__caption">{{ $caption }}</small>@endif
        </span>
@if($href)
    </a>
@else
    </div>
@endif
