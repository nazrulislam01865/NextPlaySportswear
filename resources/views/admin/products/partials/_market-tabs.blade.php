<nav class="np-market-tabs" aria-label="Price table currency">
    <template x-for="code in Object.keys(marketOptions).filter(c => marketEnabled.includes(c))" :key="code">
        <button type="button" class="np-market-tab" :aria-pressed="marketActive === code ? 'true' : 'false'"
            :disabled="priceImportBusy || priceImportMappingOpen" @click="switchMarket(code)">
            <span aria-hidden="true"><template x-if="marketOptions[code].flag_image"><img :src="marketOptions[code].flag_image" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px"></template><template x-if="!marketOptions[code].flag_image"><span x-text="marketOptions[code].flag"></span></template></span>
            <strong x-text="code"></strong>
            <small x-text="marketReady[code] || (code === marketNative && !Object.keys(marketReady).length && hasValidPricing()) ? 'Saved' : 'Draft'"></small>
        </button>
    </template>
</nav>
