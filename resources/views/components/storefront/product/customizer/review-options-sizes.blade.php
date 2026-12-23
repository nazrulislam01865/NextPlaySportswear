{{-- Read only from the live builder: editing a selection, or restoring a cart item,
     must produce the same review as configuring the item from scratch. --}}
<div class="np-review-product">
    <div class="np-review-product-thumb">
        <img src="{{ $product['image'] }}" alt="{{ $product['alt'] ?? $product['title'] }}" loading="lazy" decoding="async">
    </div>
    <div class="np-review-product-copy">
        <h3>{{ $product['title'] }}</h3>
        @if(filled($product['sku'] ?? null))<small>SKU: {{ $product['sku'] }}</small>@endif
    </div>
</div>

<section class="np-review-group" aria-label="Product Options"
    x-data="{
        chosenReviewOptions(groups, singles, multiples, fields) {
            return (groups || []).flatMap(group => {
                if (group.display_mode === 'hidden' || group.show_in_summary === false) return [];
                const ids = group.type === 'checkbox' ? (multiples[group.id] || []) :
                    ['image', 'swatch', 'buttons', 'select'].includes(group.type) ? [singles[group.id]] : null;
                if (ids === null) {
                    const text = String(fields[group.id] ?? '').trim();
                    return text ? [{key: JSON.stringify([group.id]), label: group.label, text}] : [];
                }
                return ids.flatMap(id => {
                    const value = (group.values || []).find(v => id != null && id !== '' && String(v.id) === String(id));
                    if (!value) return [];
                    const image = [...(value.images || []), value.image]
                        .map(item => typeof item === 'string' ? item : item?.url)
                        .find(url => url && !url.includes('product-placeholder.svg'));
                    return [{key: JSON.stringify([group.id, value.id]), label: group.label, text: value.label, image,
                        color: /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(value.color || '') ? value.color : null}];
                });
            });
        }
    }">
    <div class="np-review-group-head">
        <h4>Product Options</h4>
        <button type="button" class="np-review-edit" aria-label="Edit product options" @click="openCustomizerStep({{ $priceStep }})">Edit</button>
    </div>
    <div class="np-review-options-grid">
        <template x-for="choice in chosenReviewOptions(config.option_groups, selections, multiSelections, inputs)" :key="choice.key">
            <div class="np-review-option">
                <template x-if="choice.image">
                    <button type="button" class="np-review-option-visual" data-option-preview
                        :aria-label="'View ' + choice.label + ': ' + choice.text"
                        @click="$dispatch('open-product-image', {url: choice.image, alt: choice.text})">
                        <img :src="choice.image" alt="" width="48" height="48" loading="lazy" decoding="async" data-option-preview-image>
                    </button>
                </template>
                <template x-if="!choice.image && choice.color">
                    <span class="np-review-option-visual" :style="{backgroundColor: choice.color}" aria-hidden="true"></span>
                </template>
                <div class="np-review-option-copy"><span x-text="choice.label"></span><strong x-text="choice.text"></strong></div>
            </div>
        </template>
        @if(!empty($product['size_price_tables']))
            <div class="np-review-option" x-show="selectedSizePriceTable()?.label" x-cloak>
                <div class="np-review-option-copy"><span>Pricing</span><strong x-text="selectedSizePriceTable()?.label"></strong></div>
            </div>
        @endif
    </div>
    <p class="np-review-empty" x-show="!chosenReviewOptions(config.option_groups, selections, multiSelections, inputs).length && !selectedSizePriceTable()?.label" x-cloak>No product options selected.</p>
</section>

<section class="np-review-group" aria-label="Sizes and quantities">
    <div class="np-review-group-head">
        <h4>{{ $widthGroup ? 'Width & Quantity' : 'Sizes & Quantities' }}</h4>
        <button type="button" class="np-review-edit" aria-label="Edit sizes and quantities" @click="openCustomizerStep({{ $sizeStep }})">Edit</button>
    </div>
    <div class="np-review-size-row">
        @php
            $reviewSizeLabels = collect($sizeGroups)->flatMap(fn ($group) => collect($group['sizes'] ?? [])->map(
                fn ($size) => trim((string) ($size['label'] ?? $size['code']))
            ))->countBy();
        @endphp
        @foreach($sizeGroups as $group)
            @foreach(($group['sizes'] ?? []) as $size)
                @php
                    $reviewQtyKey = $group['id'].':'.$size['code'];
                    $reviewSizeLabel = trim((string) ($size['label'] ?? $size['code']));
                    $reviewChipLabel = $reviewSizeLabels->get($reviewSizeLabel, 0) > 1
                        ? trim(($group['label'] ?? $group['id']).' · '.$reviewSizeLabel)
                        : $reviewSizeLabel;
                @endphp
                <div class="np-review-size-chip" x-show="Number(quantities[@js($reviewQtyKey)] || 0) > 0" x-cloak>
                    <b>{{ $reviewChipLabel }}</b><span x-text="quantities[@js($reviewQtyKey)] + (Number(quantities[@js($reviewQtyKey)]) === 1 ? ' pc' : ' pcs')"></span>
                </div>
            @endforeach
        @endforeach
        @if($widthGroup)
            <div class="np-review-size-chip" x-show="totalQuantity() > 0 && optionValue(@js($widthGroup), selections[@js($widthGroup['id'])])" x-cloak>
                <b x-text="optionValue(@js($widthGroup), selections[@js($widthGroup['id'])])?.label"></b>
                <span x-text="totalQuantity() + (totalQuantity() === 1 ? ' pc' : ' pcs')"></span>
            </div>
        @endif
        <div class="np-review-size-total">Total: <b x-text="totalQuantity() + (totalQuantity() === 1 ? ' pc' : ' pcs')"></b></div>
    </div>
    @if(!empty($sample['available']))
        <div class="np-review-sample" x-show="sampleRequested" x-cloak><span>Sample request: </span><strong x-text="sampleSummary()"></strong></div>
    @endif
</section>
