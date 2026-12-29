<div id="nav-wishlist-popover" class="np-head-panel" aria-label="Wishlist Preview" data-header-panel="wishlist" data-wishlist-preview hidden>
    <h2><a href="{{ route('wishlist.index') }}">Wishlist</a></h2>
    <span class="sr-only" data-wishlist-preview-count>{{ $wishlistItemCount }} items</span>
    <div data-wishlist-preview-list class="{{ empty($headerWishlist['items']) ? 'hidden' : '' }}">
        <div class="max-h-[340px] overflow-y-auto p-3" data-wishlist-preview-items>
            @foreach (($headerWishlist['items'] ?? []) as $item)
                <a href="{{ $item['url'] ?? route('wishlist.index') }}" class="storefront-mini-wishlist-item flex gap-3 rounded-2xl p-2 transition hover:bg-slate-50" data-wishlist-preview-item>
                    <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <img
                            src="{{ $item['image'] ?? asset('images/product-placeholder.svg') }}"
                            alt="{{ $item['alt'] ?? $item['title'] ?? 'Saved product' }}"
                            class="h-full w-full object-contain p-1"
                            loading="lazy"
                            decoding="async"
                            width="64"
                            height="64"
                            data-wishlist-preview-image
                        >
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-black leading-5 text-brand-ink" data-wishlist-preview-title>{{ $item['title'] ?? 'Saved product' }}</span>
                        <span class="mt-1 block text-xs font-bold text-slate-500">Saved for later</span>
                        <span class="mt-1 block text-sm font-black text-brand-red" data-wishlist-preview-price>{{ \App\Support\MarketContext::format((float) ($item['price'] ?? 0), $item['currency']) }}</span>
                        @if ((float) ($item['original_price'] ?? 0) > (float) ($item['price'] ?? 0))
                            <del class="text-xs text-slate-500">{{ \App\Support\MarketContext::format((float) $item['original_price'], $item['currency']) }}</del>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>

        <p class="{{ ($headerWishlist['remaining_items'] ?? 0) > 0 ? '' : 'hidden' }} px-5 pb-1 text-xs font-black text-slate-500" data-wishlist-preview-remaining>
            + {{ (int) ($headerWishlist['remaining_items'] ?? 0) }} more wishlist item{{ (int) ($headerWishlist['remaining_items'] ?? 0) === 1 ? '' : 's' }}
        </p>

        <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-100 p-4">
            <a href="{{ route('wishlist.index') }}" class="btn btn-outline btn-sm w-full">View Wishlist</a>
            <a href="{{ route('products.index') }}" class="btn btn-primary btn-sm w-full">Keep Shopping</a>
        </div>
    </div>
    <div class="np-head-empty {{ empty($headerWishlist['items']) ? '' : 'hidden' }}" data-wishlist-preview-empty>
        <p>Your wishlist is empty.</p>
        <a href="{{ route('products.index') }}" class="btn btn-primary btn-sm">Explore Products</a>
    </div>
    <template data-wishlist-preview-item-template>
        <a href="#" class="storefront-mini-wishlist-item flex gap-3 rounded-2xl p-2 transition hover:bg-slate-50" data-wishlist-preview-item>
            <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-white">
                <img src="{{ asset('images/product-placeholder.svg') }}" alt="Saved product" class="h-full w-full object-contain p-1" loading="lazy" decoding="async" width="64" height="64" data-wishlist-preview-image>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-black leading-5 text-brand-ink" data-wishlist-preview-title>Saved product</span>
                <span class="mt-1 block text-xs font-bold text-slate-500">Saved for later</span>
                <span class="mt-1 block text-sm font-black text-brand-red" data-wishlist-preview-price></span>
                <del class="hidden text-xs text-slate-500" data-wishlist-preview-original-price></del>
            </span>
        </a>
    </template>
</div>
