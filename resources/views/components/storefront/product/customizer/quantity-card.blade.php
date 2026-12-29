@props(['label', 'quantityKey' => null, 'accessibleLabel' => null, 'widthGroup' => null])

<div @class(['np-quantity-card', 'np-quantity-card--named' => mb_strlen($label) > 8])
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
    <div class="np-quantity-card__field">
        <input
            class="np-quantity-card__input"
            type="number" inputmode="numeric" min="0" step="1" value="0"
            :max="maximumQuantity()"
            :disabled="maximumQuantity() < minimumQuantity()"
            aria-label="{{ $accessibleLabel ?? $label }}"
            :value="quantityValue(@js($quantityKey))"
            @pointerdown="rememberQuantityPointer($event)"
            @pointerup="$el.dataset.quantitySpinPointer = ''"
            @pointercancel="$el.dataset.quantitySpinPointer = ''"
            @blur="$el.dataset.quantitySpinPointer = ''; delete $el.dataset.quantityBeforeInput"
            @beforeinput="$el.dataset.quantityBeforeInput = $el.value"
            @input="nativeQuantityInput(@js($quantityKey), $event)"
            @keydown="$el.dataset.quantitySpinPointer = ''"
            @change="$el.value = commitQuantity(@js($quantityKey), $el.value)"
            @keydown.up.prevent="stepQuantity(@js($quantityKey), 1, $el.value); $el.value = quantityValue(@js($quantityKey))"
            @keydown.down.prevent="stepQuantity(@js($quantityKey), -1, $el.value); $el.value = quantityValue(@js($quantityKey))"
        >
        <span class="np-quantity-card__steps">
            <button type="button" class="np-quantity-card__step"
                aria-label="Increase {{ $accessibleLabel ?? $label }}"
                :disabled="maximumQuantity() < minimumQuantity() || totalQuantity() >= maximumQuantity()"
                @click="stepQuantity(@js($quantityKey), 1)"><span aria-hidden="true">▴</span></button>
            <button type="button" class="np-quantity-card__step"
                aria-label="Decrease {{ $accessibleLabel ?? $label }}"
                :disabled="maximumQuantity() < minimumQuantity() || quantityValue(@js($quantityKey)) <= 0"
                @click="stepQuantity(@js($quantityKey), -1)"><span aria-hidden="true">▾</span></button>
        </span>
    </div>
    {{ $slot }}
</div>
