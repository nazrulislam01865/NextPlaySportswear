@props(['photo', 'custom' => null, 'mobile' => null, 'alt' => '', 'main' => false])
@php
    $prefix = asset('images/storefront/home/studio/'.$photo);
    $fullWidth = in_array($photo, ['a3897a5ba5a1', 'a78578737f73'], true) ? 2048 : 2560;
@endphp
<picture class="hm-campaign-picture" data-card-image-loader>
@if($mobile)
    <source media="(max-width: 700px)" srcset="{{ $mobile }}">
@endif
<img data-card-image class="hm-campaign-photo" src="{{ $custom ?: $prefix.'-960.webp' }}"
    @if(!$custom)
        srcset="{{ $prefix }}-960.webp 960w, {{ $prefix }}-1440.webp 1440w, {{ $prefix }}.webp {{ $fullWidth }}w"
        sizes="{{ $main ? '(max-width:1440px) 96vw, 1360px' : '(max-width:700px) 96vw, (max-width:1440px) 32vw, 445px' }}"
    @endif
    alt="{{ $alt }}" width="{{ $main ? 1360 : 445 }}" height="{{ $main ? 330 : 190 }}" loading="lazy" decoding="async">
</picture>
