@props(['item', 'compact' => false, 'order' => null])
<div class="grid min-w-0 grid-cols-[64px_minmax(0,1fr)] gap-3 rounded-2xl border border-slate-200 bg-white p-3 sm:grid-cols-[80px_minmax(0,1fr)] sm:gap-4 sm:p-4">
    <img src="{{ \App\Support\PublicMedia::url(null, $item->image_url, '/images/product-placeholder.svg') }}" alt="{{ $item->product_name }}" class="h-16 w-16 rounded-xl bg-white object-contain sm:h-20 sm:w-20" loading="lazy">
    <div class="min-w-0 flex-1">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
            <div>
                <h4 class="font-black text-brand-ink">{{ $item->product_name }}</h4>
                <p class="mt-1 text-xs font-bold text-slate-500">{{ $item->sku ?: 'Custom product' }} · Quantity {{ $item->quantity }}</p>
            </div>
            <strong class="text-sm font-black text-brand-ink">{{ \App\Support\MarketContext::format((float)$item->line_total, $order?->currency ?? $item->order?->currency ?? 'USD') }}</strong>
        </div>
        @unless($compact)
            @php($customization = (array) $item->customization)
            @php($fulfillment = (array) ($customization['fulfillment'] ?? []))
            <div class="mt-3 grid gap-1 text-xs leading-5 text-slate-600">
                @if(!empty($customization['design_option']))<p><b>Design:</b> {{ $customization['design_option'] }}</p>@endif
                @if(!empty($customization['size_summary']))<p><b>Sizes:</b> {{ $customization['size_summary'] }}</p>@endif
                @if(is_array($fulfillment['production'] ?? null))<p><b>Production charge:</b> {{ data_get($fulfillment, 'production.display_amount', 'Included') }}</p>@endif
                @if(is_array($fulfillment['shipping'] ?? null))<p><b>Shipping:</b> {{ data_get($fulfillment, 'shipping.label', 'Selected shipping') }} · {{ data_get($fulfillment, 'shipping.display_amount', 'Included') }}</p>@endif
                @if(($fulfillment['estimated_minimum_days'] ?? 0) > 0 || ($fulfillment['estimated_maximum_days'] ?? 0) > 0)<p><b>Estimated production + delivery:</b> {{ $fulfillment['estimated_minimum_days'] ?? 0 }}–{{ $fulfillment['estimated_maximum_days'] ?? $fulfillment['estimated_minimum_days'] ?? 0 }} business days</p>@endif
                @if(!empty($customization['notes']))<p><b>Notes:</b> {{ $customization['notes'] }}</p>@endif
            </div>
            <x-shared.order-product-options :options="$item->selectedOptions()" :sample="(array) ($customization['sample'] ?? [])" />
            @php($selectedSizes = $item->selectedSizes())
            @if($selectedSizes)
                <div class="mt-3 text-sm text-slate-600"><h5 class="font-bold text-brand-ink">Selected Sizes</h5>
                    @foreach($selectedSizes as $size)<p>{{ $size['group_label'] ?? '' }} · {{ $size['size_label'] ?? '' }} × {{ $size['quantity'] ?? 0 }}</p>@endforeach
                </div>
            @endif
        @endunless
    </div>
    @unless($compact)
        <div class="col-span-2 min-w-0">
            <x-shared.order-personalisation :rows="$item->rosterRows()" :fields="$item->rosterFields()" :files="(array) ($customization['personalization_files'] ?? [])" :enabled="(bool) data_get($customization, 'configuration.roster_enabled', false)" :order="$order" :item="$item" />
            <x-shared.order-artwork-details :customization="$customization" :files="$item->artworkFiles()" :order="$order" :item="$item" />
        </div>
    @endunless
</div>
