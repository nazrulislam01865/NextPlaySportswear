@props(['chrome' => null])
@php
    $topbarService = app(\App\Services\Storefront\HeaderTopbarService::class);
    $topbar = $chrome ?? $topbarService->settings();
    // Only administrator-validated CSS values can enter the inline theme overrides.
    $barBg = preg_match('/^#[0-9a-fA-F]{6}$/D', (string) $topbar['background_color']) ? $topbar['background_color'] : null;
    $barText = preg_match('/^#[0-9a-fA-F]{6}$/D', (string) $topbar['text_color']) ? $topbar['text_color'] : null;
    $linksGap = is_numeric($topbar['links_gap_px']) && (int) $topbar['links_gap_px'] >= 4 && (int) $topbar['links_gap_px'] <= 40
        ? (int) $topbar['links_gap_px'] : null;
@endphp
@if($topbar['bar_enabled'])
    @php
        $marketOptions = \App\Support\MarketContext::markets();
        $marketCurrency = \App\Support\MarketContext::current();
        $currentMarket = $marketOptions[$marketCurrency];
        // Read the same cached, visibility-filtered tree as the desktop and mobile bars.
        $shipping = app(\App\Services\Catalog\NavigationService::class)->items('header-primary')->first(
            fn ($item) => in_array('np-shipping-action', preg_split('/\s+/', trim((string) $item->css_class)) ?: [], true)
        );
        $shippingLabel = $topbar['utility_shipping_label'] ?: ($shipping && strtoupper((string) $shipping->label) !== 'USA SHIPPING' ? $shipping->label : 'Shipping');
    @endphp
    <div class="np-utility-bar np-nav-utility" aria-label="Store utility links"
         @if($barBg || $barText || $linksGap !== null) style="@if($barBg)background: {{ $barBg }};@endif @if($barText)color: {{ $barText }};@endif @if($linksGap !== null)--np-utility-gap: {{ $linksGap }}px;@endif" @endif>
        <div class="site-container np-nav-utility__shell">
            @if($topbar['announcement_enabled'] && filled($topbar['announcement_text']))
                @if($topbar['announcement_marquee_enabled'])
                    {{-- Seamless loop: two identical groups, track moves by -50%. JS only tunes repeat count and duration. --}}
                    <div class="np-nav-utility__title np-nav-utility__marquee" data-np-marquee data-np-marquee-speed="{{ $topbarService->marqueeSpeed($topbar) }}" role="group" aria-label="Announcement" tabindex="0">
                        <div class="np-nav-utility__marquee-track">
                            <span class="np-nav-utility__marquee-group"><span class="np-nav-utility__marquee-item">{{ $topbar['announcement_text'] }}</span></span>
                            <span class="np-nav-utility__marquee-group" aria-hidden="true"><span class="np-nav-utility__marquee-item">{{ $topbar['announcement_text'] }}</span></span>
                        </div>
                    </div>
                @else
                    <span class="np-nav-utility__title">{{ $topbar['announcement_text'] }}</span>
                @endif
            @endif
            <nav class="np-nav-utility__links" aria-label="Header utility navigation">
                @if($topbar['track_order_enabled'])
                    <a class="np-nav-utility__quick" href="{{ route('orders.track') }}" data-header-analytics="header_cta_click" data-header-analytics-label="track_order">{{ $topbar['track_order_label'] }}</a>
                @endif
                @if($topbar['utility_shipping_enabled'] && $shipping && $shipping->resolvedUrl() !== '#')
                    <a class="np-nav-utility__quick" href="{{ $shipping->resolvedUrl() }}" @if($shipping->target === '_blank') target="_blank" rel="noopener noreferrer" @endif data-header-analytics="header_cta_click" data-header-analytics-label="shipping">{{ $shippingLabel }}</a>
                @endif
                @if($topbar['utility_help_enabled'])
                <a class="np-nav-utility__quick" href="{{ route('faq') }}" data-header-analytics="header_cta_click" data-header-analytics-label="help">{{ $topbar['utility_help_label'] }}</a>
                @endif
                @if($topbar['region_enabled'])
                <details id="np-store-region" class="np-nav-utility__region" x-data="{}"
                         @toggle="if ($el.open) $dispatch('np:header-surface', { surface: 'region' })"
                         @np:header-surface.document="if ($event.detail?.surface !== 'region') $el.open = false"
                         @click.outside="$el.open = false"
                         @keydown.escape.window="if ($el.open) { $el.open = false; $refs.regionSummary.focus() }"
                         @focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) $el.open = false">
                    <summary x-ref="regionSummary" aria-label="{{ $topbar['region_title'] }}: {{ $currentMarket['label'] }}, {{ $marketCurrency }}">
                        <span aria-hidden="true">@if(!empty($currentMarket['flag_image']))<img src="{{ $currentMarket['flag_image'] }}" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px">@else{{ $currentMarket['flag'] }}@endif</span><span>{{ $currentMarket['region'] }} · {{ $marketCurrency }}</span>
                        <svg class="np-nav-utility__chevron" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                    </summary>
                    <div class="np-nav-utility__panel">
                        <strong class="np-nav-utility__region-title">{{ $topbar['region_title'] }}</strong>
                        @include('storefront.partials.shopping-region-options', ['regionSettings' => $topbar])
                    </div>
                </details>
                @endif
            </nav>
        </div>
    </div>
@endif
