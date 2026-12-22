@props(['group', 'value', 'multiple' => false])

@php
    $groupId = $group['id'];
    $valueId = $value['id'];
@endphp

<button
    type="button"
    class="np-proto-option-card"
    @if($multiple)
        @click="toggle(@js($group), @js($valueId))"
        :class="(multiSelections[@js($groupId)] || []).includes(@js($valueId)) ? 'is-selected' : ''"
        :aria-checked="(multiSelections[@js($groupId)] || []).includes(@js($valueId)) ? 'true' : 'false'"
        role="checkbox"
    @else
        @click="choose(@js($group), @js($valueId))"
        :class="selections[@js($groupId)] === @js($valueId) ? 'is-selected' : ''"
        :aria-checked="selections[@js($groupId)] === @js($valueId) ? 'true' : 'false'"
        role="radio"
    @endif
>
    <x-storefront.product.option-preview :value="$value" class="np-proto-option-media" swatch-class="np-proto-option-swatch" />

    <span class="np-proto-option-copy">
        <strong>{{ $value['label'] }}</strong>
        @if(filled($value['description'] ?? null))
            <small>{{ $value['description'] }}</small>
        @endif
        <small class="np-proto-option-charge" :class="chargeLabel(@js($value)) === 'Included' ? 'is-included' : ''" x-text="chargeLabel(@js($value))"></small>
    </span>

    <span class="np-proto-selected-check" aria-hidden="true">✓</span>
</button>
