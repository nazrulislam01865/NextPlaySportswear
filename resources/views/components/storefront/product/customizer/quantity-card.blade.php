@props(['label', 'quantityKey' => null, 'accessibleLabel' => null, 'widthGroup' => null])

<label class="np-quantity-card" @if(mb_strlen($label) > 12) style="flex-basis: min(220px, 100%);" @endif
    @if($quantityKey !== null)
        :class="Number(quantities[@js($quantityKey)] || 0) > 0 ? 'is-selected' : ''"
    @else
        :class="Number(orderQuantity || 0) > 0 ? 'is-selected' : ''"
    @endif
>
    @if($widthGroup)
        <span class="np-quantity-card__label" x-text="optionValue(@js($widthGroup), selections[@js($widthGroup['id'])])?.label || @js($label)">{{ $label }}</span>
    @else
        <span class="np-quantity-card__label">{{ $label }}</span>
    @endif
    <input
        class="np-quantity-card__input"
        type="number"
        inputmode="numeric"
        min="0"
        step="1"
        :max="config.maximum_quantity || 999"
        aria-label="{{ $accessibleLabel ?? $label }}"
        @if($quantityKey !== null)
            :value="quantities[@js($quantityKey)] || 0"
            @change="changeQuantity(@js($quantityKey), $event.target.value); $event.target.value = quantities[@js($quantityKey)] || 0"
        @else
            :value="orderQuantity || 0"
            @change="setOrderQuantity($event.target.value); $event.target.value = orderQuantity || 0"
        @endif
    >
    {{ $slot }}
</label>
