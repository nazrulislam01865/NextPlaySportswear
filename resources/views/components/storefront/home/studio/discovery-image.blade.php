@props(['src', 'sizes', 'width', 'height', 'alt' => ''])
@php
    // Only our supplied art has these responsive derivatives. Admin catalog media
    // may have a single managed URL; never guess URL variants for those uploads.
    $hasVariants = preg_match('~/images/storefront/home/studio/([a-f0-9]{12})\.webp$~', $src, $matched) === 1;
    $originalWidth = $hasVariants && $matched[1] === '2f556f815877' ? 1024 : 1500;
    $prefix = $hasVariants ? substr($src, 0, -5) : '';
@endphp
<img src="{{ $src }}" @if($hasVariants) srcset="{{ $prefix }}-480.webp 480w, {{ $prefix }}-800.webp 800w, {{ $src }} {{ $originalWidth }}w" sizes="{{ $sizes }}" @endif
     width="{{ $width }}" height="{{ $height }}" data-card-image alt="{{ $alt }}" loading="lazy" decoding="async">
