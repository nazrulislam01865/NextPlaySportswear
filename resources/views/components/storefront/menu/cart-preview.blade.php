<div id="nav-cart-popover" class="np-head-panel" aria-label="Shopping cart preview" data-header-panel="cart" hidden>
    <h2><a href="{{ route('cart.index') }}">{{ $chrome['cart_title'] }}</a></h2>
    @if (! empty($headerCart['items']))
        <div class="max-h-[340px] overflow-y-auto p-3">
            @foreach ($headerCart['items'] as $item)
                @php
                    $previewProduct = (array) ($item['product'] ?? []);
                    $previewTitle = $previewProduct['short_title'] ?? $previewProduct['title'] ?? 'Configured product';
                    $previewImage = $previewProduct['image'] ?? null;
                    $previewUrl = $previewProduct['url'] ?? route('cart.index');
                @endphp
                <a href="{{ $previewUrl }}" class="storefront-mini-cart-item flex gap-3 rounded-2xl p-2 transition hover:bg-slate-50">
                    <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-white">
                        @if ($previewImage)
                            <img src="{{ $previewImage }}" alt="{{ $previewProduct['alt'] ?? $previewTitle }}" class="h-full w-full object-contain p-1" loading="lazy" decoding="async" width="64" height="64">
                        @else
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-slate-300" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m3 16 5-5 4 4 2-2 7 7"></path></svg>
                        @endif
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-black leading-5 text-brand-ink">{{ $previewTitle }}</span>
                        <span class="mt-1 block text-xs font-bold text-slate-500">{{ $chrome['cart_qty_label'] }} {{ (int) ($item['quantity'] ?? 0) }} · {{ \App\Support\MarketContext::format((float) ($item['display_unit_price'] ?? $item['unit_price'] ?? 0)) }} {{ $chrome['cart_each_label'] }}</span>
                        @if(array_key_exists('display_shipping', $item))<span class="block text-xs text-slate-500">{{ $chrome['cart_shipping_label'] }} {{ \App\Support\MarketContext::format((float) $item['display_shipping']) }}</span>@endif
                        @if (filled($previewProduct['offer_label'] ?? null))
                            <span class="text-xs font-bold text-green-700">{{ $chrome['cart_sale_label'] }}</span>
                        @endif
                        <span class="mt-1 block text-sm font-black text-brand-red">{{ \App\Support\MarketContext::format((float) ($item['line_total'] ?? 0)) }}</span>
                    </span>
                </a>
            @endforeach

            @if (($headerCart['remaining_items'] ?? 0) > 0)
                <p class="px-2 pb-1 pt-2 text-xs font-black text-slate-500">+ {{ $headerCart['remaining_items'] }} more cart item{{ (int) $headerCart['remaining_items'] === 1 ? '' : 's' }}</p>
            @endif
        </div>

        <div class="border-t border-slate-100 p-4">
            <div class="mb-3 flex items-center justify-between gap-4">
                <span class="text-sm font-bold text-slate-500">{{ request()->routeIs('checkout.*') ? $chrome['cart_checkout_total_label'] : $chrome['cart_subtotal_label'] }}</span>
                <span class="text-lg font-black text-brand-ink">{{ \App\Support\MarketContext::format((float) ($headerCart['total'] ?? 0)) }}</span>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('cart.index') }}" class="btn btn-outline btn-sm w-full">{{ $chrome['cart_view_label'] }}</a>
                @if(config('storefront.checkout_enabled', false))
                    <a href="{{ route('checkout.index') }}" class="btn btn-primary btn-sm w-full {{ ($headerCart['checkout_ready'] ?? false) ? '' : 'pointer-events-none opacity-50' }}">{{ $chrome['cart_checkout_label'] }}</a>
                @else
                    <button type="button" class="btn btn-primary btn-sm w-full opacity-50 cursor-not-allowed" disabled title="Checkout temporarily unavailable">{{ $chrome['cart_checkout_label'] }}</button>
                @endif
            </div>
        </div>
    @else
        <div class="np-head-empty"><p>{{ $chrome['cart_empty_text'] }}</p><a href="{{ route('products.index') }}" class="btn btn-primary btn-sm">{{ $chrome['cart_start_label'] }}</a></div>
    @endif
</div>
