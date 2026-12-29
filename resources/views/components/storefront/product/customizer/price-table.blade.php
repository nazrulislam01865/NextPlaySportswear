<div class="np-proto-price-table" x-data="{ table() { return visiblePriceTable() || {}; } }">
    <template x-if="sizePriceTabs().length">
        <div class="mb-3">
            <div class="touch-scroll-x flex gap-1 overflow-x-auto border-b border-slate-200" role="group" aria-label="Size and category price tables">
                <template x-if="!mainPriceScoped">
                    <button type="button" class="shrink-0 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-bold transition"
                        :class="visibleSizePriceKey() === '' ? 'border-brand-red text-brand-red' : 'border-transparent text-slate-600 hover:text-brand-ink'"
                        :aria-pressed="visibleSizePriceKey() === ''" @click="selectGeneralPriceTab()">General price</button>
                </template>
                <template x-for="tab in sizePriceTabs()" :key="tab.key">
                    <button type="button" class="shrink-0 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-bold transition"
                        :class="visibleSizePriceKey() === tab.key ? 'border-brand-red text-brand-red' : 'border-transparent text-slate-600 hover:text-brand-ink'"
                        :aria-pressed="visibleSizePriceKey() === tab.key"
                        @click="selectSizePriceTab(tab.key)" x-text="tab.label"></button>
                </template>
            </div>
            <div x-show="sizePricePreviewKey !== null && sizePricePreviewKey !== sizePriceSelection().key" class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <span x-text="(sizePriceSelection().missing_size || sizePriceSelection().unavailable || sizePriceSelection().mixed) ? 'Preview only. Select applicable sizes to apply pricing.' : `Preview only. Your order uses ${selectedSizePriceTable()?.label || 'the applicable price'}.`"></span>
                <button type="button" class="font-semibold text-brand-ink underline" @click="clearSizePriceTab()">Back to applicable price</button>
            </div>
            <p x-show="sizePriceSelection().mixed" class="mt-2 text-sm text-red-700" role="alert">Sizes with different prices must be added as separate cart items.</p>
        </div>
    </template>
    <p x-show="mainPriceScoped && sizePriceSelection().unavailable" x-cloak class="mb-3 text-sm text-red-700" role="alert">Select a size or category with an available price table.</p>
    <p x-show="mainPriceScoped && sizePriceSelection().missing_size" x-cloak class="mb-3 text-sm text-slate-500">Select your sizes to apply the displayed prices.</p>
    <div x-show="!mainPriceScoped || !!table().rows?.length" class="np-proto-data-table-wrap touch-scroll-x" tabindex="0" aria-label="Product quantity price table">
        <table class="np-proto-data-table">
            <thead>
                <tr>
                    <template x-for="(header, headerIndex) in (table().headers || [])" :key="`price-head-${headerIndex}`">
                        <th>
                            <span x-text="priceHeaderLabel(header, headerIndex, table())"></span>
                        </th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, rowIndex) in (table().rows || [])" :key="`price-row-${rowIndex}`">
                    <tr>
                        <template x-for="(cell, cellIndex) in row" :key="`price-cell-${rowIndex}-${cellIndex}`">
                            <td :class="cellIndex === Number(table().highlight_column ?? 1) ? 'is-price' : (cellIndex === 0 ? 'is-quantity' : '')"
                                x-data="{ offer() { return priceTableCellOffer(cell, cellIndex, rowIndex, table()); } }">
                                <span x-text="offer().label || '—'"></span>
                                <del x-show="offer().discounted" x-cloak class="ml-2 whitespace-nowrap text-sm font-normal text-slate-500" x-text="offer().originalLabel"></del>
                            </td>
                        </template>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div x-show="table().note" x-cloak class="np-proto-info-note np-proto-price-table-note">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
        <p x-text="table().note"></p>
    </div>

    <div class="np-proto-info-note">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
        <p x-text="sizePriceTabs().length ? (mainPriceScoped ? 'Pricing applies only to the selected size or category.' : 'Final pricing follows the applicable size/category price table and total quantity. Other selections use the existing price.') : (selectedFabricPriceTable() ? 'Final pricing follows the selected fabric price table and your total quantity across all selected sizes.' : 'Final pricing follows the applicable quantity tier.')"></p>
    </div>
</div>
