@props(['label', 'quantityKey' => null, 'accessibleLabel' => null, 'widthGroup' => null])

<div class="np-quantity-card" @if(mb_strlen($label) > 12) style="flex-basis: min(220px, 100%);" @endif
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
    @if($quantityKey !== null)
        <button type="button" x-cloak x-show="choosingFirstSize"
            class="np-quantity-card__start"
            :aria-label="@js('Start with '.($accessibleLabel ?? $label).': ') + minimumQuantity() + ' pieces'"
            @click="const field = $el.parentElement.querySelector('input'); startSize(@js($quantityKey)); $nextTick(() => field.focus())"
            x-text="'Start: ' + minimumQuantity()"></button>
    @endif
    <input
        class="np-quantity-card__input"
        type="number"
        inputmode="numeric"
        step="1"
        :max="maximumQuantity()"
        :disabled="maximumQuantity() < minimumQuantity()"
        aria-label="{{ $accessibleLabel ?? $label }}"
        @if($quantityKey !== null)
            min="0" x-show="!choosingFirstSize"
            :value="quantities[@js($quantityKey)] || 0"
            @change="changeQuantity(@js($quantityKey), $event.target.value); $event.target.value = quantities[@js($quantityKey)] || 0"
        @else
            :min="minimumQuantity()"
            :value="orderQuantity || 0"
            @change="setOrderQuantity($event.target.value); $event.target.value = orderQuantity || 0"
        @endif
    >
    {{ $slot }}
</div>
