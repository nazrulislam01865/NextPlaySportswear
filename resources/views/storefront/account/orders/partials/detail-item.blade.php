@php
    $customization = (array) $item->customization;
    $fulfillment = (array) ($customization['fulfillment'] ?? []);
    $options = $item->selectedOptions();
    $titles = collect($options)->flatMap(fn ($option) => collect($option['selected_values'] ?? [])->pluck('label')->push($option['input_value'] ?? null))->filter(fn($value) => is_scalar($value) && filled($value))->values()->all();
    $description = implode(' · ', $titles) ?: ($customization['design_option'] ?? $item->sku);
@endphp
<details class="np-od-item">
    <summary>
        <img alt="" src="{{ \App\Support\PublicMedia::url(null, $item->image_url, '/images/product-placeholder.svg') }}" loading="lazy">
        <span><strong>{{ $item->product_name }}</strong>
            @if(is_scalar($description) && filled($description))<small>{{ $description }}</small>@endif
            <small>Quantity: {{ $item->quantity }}</small>
        </span>
        <span class="np-od-item-arrow" aria-hidden="true">⌄</span>
    </summary>
    <div class="np-od-info">
        <p><b>Item total:</b> {{ $money($item->line_total) }} @if($item->sku)· {{ $item->sku }}@endif</p>
        @if(!empty($customization['design_option']))<p><b>Design:</b> {{ $customization['design_option'] }}</p>@endif
        @if(!empty($customization['size_summary']))<p><b>Sizes:</b> {{ $customization['size_summary'] }}</p>@endif
        @if(is_array($fulfillment['production'] ?? null))<p><b>Production charge:</b> {{ data_get($fulfillment, 'production.display_amount', 'Included') }}</p>@endif
        @if(is_array($fulfillment['shipping'] ?? null))<p><b>Shipping:</b> {{ data_get($fulfillment, 'shipping.label', 'Selected shipping') }} · {{ data_get($fulfillment, 'shipping.display_amount', 'Included') }}</p>@endif
        @if(($fulfillment['estimated_minimum_days'] ?? 0) > 0 || ($fulfillment['estimated_maximum_days'] ?? 0) > 0)<p><b>Estimated production + delivery:</b> {{ $fulfillment['estimated_minimum_days'] ?? 0 }}–{{ $fulfillment['estimated_maximum_days'] ?? $fulfillment['estimated_minimum_days'] ?? 0 }} business days</p>@endif
        @if(!empty($customization['notes']))<p><b>Notes:</b> {{ $customization['notes'] }}</p>@endif
        <x-shared.order-product-options :options="$options" :sample="(array) ($customization['sample'] ?? [])" />
        @if($sizes = $item->selectedSizes())<h3>Selected Sizes</h3>@foreach($sizes as $size)<p>{{ $size['group_label'] ?? '' }} · {{ $size['size_label'] ?? '' }} × {{ $size['quantity'] ?? 0 }}</p>@endforeach @endif
        <x-shared.order-personalisation :rows="$item->rosterRows()" :fields="$item->rosterFields()" :files="(array) ($customization['personalization_files'] ?? [])" :enabled="(bool) data_get($customization,'configuration.roster_enabled',false)" :order="$order" :item="$item" />
        {{-- Original invoice uploads are surfaced in the visible Artwork section. --}}
        @unless($order->direct_invoice_id && ($uploadedArtworkItems ?? collect())->contains('id', $item->id))
            <x-shared.order-artwork-details :customization="$customization" :files="$item->artworkFiles()" :order="$order" :item="$item" />
        @endunless
    </div>
</details>
