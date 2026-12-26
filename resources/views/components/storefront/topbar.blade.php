@php
    $topbarService = app(\App\Services\Storefront\HeaderTopbarService::class);
    $topbar = $topbarService->settings();
    $currency = strtoupper(trim((string) config('payments.gateways.stripe.currency', '')));
    $currency = preg_match('/^[A-Z]{3}$/D', $currency) ? $currency : '';
    // Storefront carts and orders are denominated in USD. A different gateway
    // currency does not create a second storefront or authorize a conversion.
    $usAvailable = $currency === 'USD';
    // Only administrator-validated CSS values can enter the inline theme overrides.
    $barBg = preg_match('/^#[0-9a-fA-F]{6}$/D', (string) $topbar['background_color']) ? $topbar['background_color'] : null;
    $barText = preg_match('/^#[0-9a-fA-F]{6}$/D', (string) $topbar['text_color']) ? $topbar['text_color'] : null;
    $linksGap = is_numeric($topbar['links_gap_px']) && (int) $topbar['links_gap_px'] >= 4 && (int) $topbar['links_gap_px'] <= 40
        ? (int) $topbar['links_gap_px'] : null;
@endphp
@if($topbar['bar_enabled'])
    @php
        // Read the same cached, visibility-filtered tree as the desktop and mobile bars.
        $shipping = app(\App\Services\Catalog\NavigationService::class)->items('header-primary')->first(
            fn ($item) => in_array('np-shipping-action', preg_split('/\s+/', trim((string) $item->css_class)) ?: [], true)
        );
        $shippingLabel = $shipping && strtoupper((string) $shipping->label) !== 'USA SHIPPING' ? $shipping->label : 'Shipping';
    @endphp
    <div class="np-utility-bar np-nav-utility" aria-label="Store utility links"
         @if($barBg || $barText || $linksGap !== null) style="@if($barBg)background: {{ $barBg }};@endif @if($barText)color: {{ $barText }};@endif @if($linksGap !== null)--np-utility-gap: {{ $linksGap }}px;@endif" @endif>
        <div class="np-nav-utility__shell">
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
                @if($shipping && $shipping->resolvedUrl() !== '#')
                    <a class="np-nav-utility__quick" href="{{ $shipping->resolvedUrl() }}" @if($shipping->target === '_blank') target="_blank" rel="noopener noreferrer" @endif data-header-analytics="header_cta_click" data-header-analytics-label="shipping">{{ $shippingLabel }}</a>
                @endif
                <a class="np-nav-utility__quick" href="{{ route('faq') }}" data-header-analytics="header_cta_click" data-header-analytics-label="help">Help &amp; Support</a>
                <details id="np-store-region" class="np-nav-utility__region" x-data="{}"
                         @toggle="if ($el.open) $dispatch('np:header-surface', { surface: 'region' })"
                         @np:header-surface.document="if ($event.detail?.surface !== 'region') $el.open = false"
                         @click.outside="$el.open = false"
                         @keydown.escape.window="if ($el.open) { $el.open = false; $refs.regionSummary.focus() }"
                         @focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) $el.open = false">
                    <summary x-ref="regionSummary" aria-label="Shopping region">
                        @if($usAvailable)
                            <span aria-hidden="true">🇺🇸</span><span>US · USD</span>
                        @else
                            <span>Shopping region</span>
                        @endif
                        <svg class="np-nav-utility__chevron" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                    </summary>
                    <div class="np-nav-utility__panel">
                        <strong class="np-nav-utility__region-title">Shopping region</strong>
                        <ul class="np-nav-utility__markets" aria-label="Regional storefronts">
                            <li class="np-nav-utility__market" aria-disabled="true">
                                <span aria-hidden="true">🇬🇧</span><span>United Kingdom · GBP <small>Unavailable</small></span>
                            </li>
                            <li class="np-nav-utility__market" @if($usAvailable) aria-current="true" @else aria-disabled="true" @endif>
                                <span aria-hidden="true">🇺🇸</span><span>United States · USD <small>{{ $usAvailable ? 'Current region' : 'Unavailable' }}</small></span>
                            </li>
                        </ul>
                        <p>Language and shopping region preview.</p>
                    </div>
                </details>
            </nav>
        </div>
    </div>
@endif
