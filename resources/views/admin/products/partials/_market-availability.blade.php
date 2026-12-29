<section class="np-card" aria-labelledby="product-market-availability">
    <header class="np-card__header"><div><h2 id="product-market-availability">Market availability</h2>
        <p>Select the currencies this product can be sold in.</p></div>
        <strong class="np-market-count" x-text="marketEnabled.length + (marketEnabled.length === 1 ? ' currency enabled' : ' currencies enabled')"></strong>
    </header>
    <div class="np-market-choices">
        @foreach($marketEditor['markets'] as $code => $market)
            <label class="np-market-choice" :class="marketEnabled.includes('{{ $code }}') && 'is-enabled'">
                <input type="checkbox" name="market_enabled[]" value="{{ $code }}" @checked(in_array($code,$marketEditor['enabled'],true))
                    :checked="marketEnabled.includes('{{ $code }}')" :disabled="priceImportBusy || priceImportMappingOpen"
                    @change="marketChangeEnabled('{{ $code }}', $event.target.checked); $event.target.checked=marketEnabled.includes('{{ $code }}')">
                <span aria-hidden="true">@if(!empty($market['flag_image']))<img src="{{ $market['flag_image'] }}" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px">@else{{ $market['flag'] }}@endif</span><span><strong>{{ $market['label'] }}</strong><small>{{ $code }} ({{ $market['symbol'] }})</small></span>
            </label>
        @endforeach
    </div>
    <label class="admin-label np-market-default">Default currency
        <span class="np-market-picker"><select class="admin-input" name="market_default_currency" x-model="marketDefault">
            <template x-for="code in marketEnabled" :key="code"><option :value="code" :selected="marketDefault===code" x-text="(marketOptions[code].flag ? marketOptions[code].flag + ' ' : '') + code"></option></template>
        </select></span>
    </label>
    @if($marketEditor['inactiveSaved'])
        <p class="mt-3 text-sm text-slate-600">Unavailable in master data: {{ implode(', ', $marketEditor['inactiveSaved']) }}. Saved prices are retained.</p>
    @endif
    <p class="mt-3 text-sm text-slate-600">Disabling a market hides its prices from shoppers and keeps its saved tables. Shoppers never see a converted price.</p>
    <p class="mt-2 text-sm text-red-700" role="status" x-text="marketWarning"></p>
    @foreach($errors->getMessages() as $key => $messages)
        @if(str_starts_with($key,'market'))<p class="mt-1 text-sm text-red-700" role="alert">{{ implode(' ', $messages) }}</p>@endif
    @endforeach
</section>
