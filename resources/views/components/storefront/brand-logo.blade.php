@props([
    'variant' => 'header',
    'alt' => null,
    'fallbackName' => null,
])

@php
    $logoUrl = $variant === 'footer'
        ? \App\Support\StorefrontBranding::footerLogoUrl()
        : \App\Support\StorefrontBranding::logoUrl();
    $hasCustomLogo = $variant === 'footer'
        ? \App\Support\StorefrontBranding::hasFooterImageLogo()
        : \App\Support\StorefrontBranding::hasCustomLogo();
    $logoAlt = $alt ?: config('storefront.name', 'NextPlay Sportswear');
    $variant = in_array($variant, ['header', 'navigation', 'footer', 'document', 'error'], true) ? $variant : 'header';

    $imageStyle = match ($variant) {
        'footer' => 'display:block;max-width:190px;width:auto;max-height:48px;height:auto;object-fit:contain;object-position:left center;background:transparent;',
        'document' => 'display:block;max-width:210px;width:auto;height:58px;object-fit:contain;object-position:left center;background:transparent;',
        'error' => 'display:block;max-width:210px;width:auto;height:48px;object-fit:contain;object-position:left center;background:transparent;',
        default => 'display:block;max-width:220px;width:auto;height:46px;object-fit:contain;object-position:left center;background:transparent;',
    };
@endphp

@if($variant === 'navigation')
    {{-- The shared storefront wordmark, overridden by the merchant's configured logo. --}}
    @php
        $navigationFallback = asset('images/checkout-wordmark.png');
    @endphp
    <img src="{{ $hasCustomLogo ? $logoUrl : $navigationFallback }}" data-brand-fallback-src="{{ $navigationFallback }}" alt="{{ $logoAlt }}" {{ $attributes }}>
@elseif($hasCustomLogo)
    @if(request()->routeIs('checkout.*', 'order.confirmation'))
        <img src="{{ $logoUrl }}" alt="{{ $logoAlt }}" style="{{ $imageStyle }}" onerror="this.style.display='none';this.hidden=true;this.nextElementSibling.hidden=false;this.nextElementSibling.style.display='block'" {{ $attributes }}>
        <img src="{{ asset('images/checkout-wordmark.png') }}" alt="{{ $logoAlt }}" style="width:clamp(160px,15.4vw,205px);max-width:100%;height:auto;object-fit:contain;object-position:left center;" hidden>
    @else
        <img src="{{ $logoUrl }}" alt="{{ $logoAlt }}" style="{{ $imageStyle }}" {{ $attributes }}>
    @endif
@elseif(request()->routeIs('checkout.*', 'order.confirmation'))
    <img src="{{ asset('images/checkout-wordmark.png') }}" alt="{{ $logoAlt }}" style="display:block;width:clamp(160px,15.4vw,205px);max-width:100%;height:auto;object-fit:contain;object-position:left center;">
@elseif($variant === 'footer')
    <span class="relative grid h-8 w-8 place-items-center rounded-lg border-[3px] border-brand-red text-brand-red" aria-hidden="true">✓</span>
    @php
        $words = preg_split('/\s+/u', trim($fallbackName ?: config('storefront.name', 'NextPlay Sportswear')));
        $accent = array_pop($words);
    @endphp
    <span class="min-w-0 break-words">{{ implode(' ', $words) }} <span class="text-brand-red">{{ $accent }}</span></span>
@elseif($variant === 'document')
    <span class="font-display text-3xl font-bold uppercase">NextPlay Sportswear</span>
@elseif($variant === 'error')
    <span class="mark" aria-hidden="true">✓</span><span>NextPlay <b>Sportswear</b></span>
@else
    <span class="np-brand-mark" aria-hidden="true">
        <svg viewBox="0 0 64 64" width="64" height="64" fill="none">
            <path d="M18 20h28c3.2 0 5.8 2.6 5.8 5.8v24.4c0 3.2-2.6 5.8-5.8 5.8H18c-3.2 0-5.8-2.6-5.8-5.8V25.8C12.2 22.6 14.8 20 18 20Z" stroke="currentColor" stroke-width="4.8" />
            <path d="M22.5 20v-4.2C22.5 9.9 26.5 6 32 6s9.5 3.9 9.5 9.8V20" stroke="currentColor" stroke-width="4.8" stroke-linecap="round" />
            <path d="m22.5 36 7.1 7.5 13.9-17" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </span>
    <span class="np-brand-text"><span>NEXTPLAY</span> <strong>SPORTSWEAR</strong></span>
@endif
