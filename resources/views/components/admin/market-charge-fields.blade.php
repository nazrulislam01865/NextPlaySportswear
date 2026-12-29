@props(['keyExpression','nameExpression','editorExpression'=>null,'oldExpression'=>'null','disabledExpression'=>'false','caption'=>'Charge'])
<template x-for="chargeCurrency in marketEnabledCharges()" :key="chargeCurrency">
    <label class="admin-label np-market-inline-charge" x-init="rememberMarketInlineCharge(chargeCurrency, {{ $keyExpression }}, {{ $editorExpression ?? $keyExpression }}, {{ $oldExpression }})">
        {{ $caption }} (<span x-text="chargeCurrency"></span>)
        <div class="np-extra-charge-control flex overflow-hidden rounded-lg border border-slate-300 bg-white focus-within:border-brand-blue">
            <span class="grid min-w-11 place-items-center border-r border-slate-200 bg-slate-50 px-2 text-slate-500" x-text="marketChargeSymbol(chargeCurrency)" aria-hidden="true"></span>
            <input
                data-np-compact-control
                type="number" min="0" max="999999999.99" step="0.01" inputmode="decimal"
                class="admin-input np-market-inline-input min-w-0 flex-1"
                :name="marketInlineChargeShouldPost(chargeCurrency, {{ $editorExpression ?? $keyExpression }}) ? ({{ $nameExpression }}) : null" :data-market-charge-currency="chargeCurrency" :data-market-charge-name="{{ $nameExpression }}"
                :value="marketInlineChargeValue(chargeCurrency, {{ $keyExpression }}, {{ $editorExpression ?? $keyExpression }})"
                @input="updateMarketInlineCharge(chargeCurrency, {{ $keyExpression }}, {{ $editorExpression ?? $keyExpression }}, $event.target.value)"
                :disabled="{{ $disabledExpression }}"
                :aria-label="'{{ $caption }} (' + chargeCurrency + ')'"
                placeholder="0.00"
            >
        </div>
    </label>
</template>
