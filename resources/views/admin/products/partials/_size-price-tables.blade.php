<div class="mt-6 border-t border-slate-200 pt-5">
    <h3 x-show="sizePriceTables.length" x-cloak class="font-black text-brand-ink">Size &amp; category price tables</h3>
    <input type="hidden" name="size_price_tables_json" x-ref="sizePricePayload" :value="sizePricePayload()">
    @foreach($errors->getMessages() as $field => $messages)
        @if(str_starts_with($field, 'size_price_tables'))
            @foreach($messages as $message)
                <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
            @endforeach
        @endif
    @endforeach
    <div x-show="sizePriceTables.length" x-cloak class="mt-4">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Additional price tables">
            <template x-for="table in sizePriceTables" :key="table.client_key">
                <button type="button" class="np-secondary-button" :class="activeSizePriceEditor === table.client_key ? 'border-brand-red text-brand-red' : ''" :aria-pressed="activeSizePriceEditor === table.client_key" @click="activeSizePriceEditor = table.client_key" x-text="sizePriceLabel(table)"></button>
            </template>
        </div>
        <template x-for="(table, tableIndex) in sizePriceTables" :key="table.client_key">
            <div x-show="activeSizePriceEditor === table.client_key" class="mt-4 rounded-xl border border-slate-200 p-4">
                <div class="np-price-import-toolbar flex flex-wrap items-end justify-between gap-3">
                    <label class="admin-label np-price-import-scope min-w-0 flex-1">Pricing applies to
                        <select class="admin-input" x-model="table.key" :aria-label="`Pricing applies to table ${tableIndex + 1}`">
                            <option value="">Select size or category</option>
                            <template x-if="table.key && !availableSizePriceOptions().some(option => option.key === table.key)">
                                <option :value="table.key" x-text="`${sizePriceLabel(table)} (not assigned)`"></option>
                            </template>
                            <template x-for="option in availableSizePriceOptions()" :key="option.key">
                                <option :value="option.key" :disabled="mainPriceScopeKey === option.key || sizePriceTables.some(other => other !== table && other.key === option.key)" x-text="option.label"></option>
                            </template>
                        </select>
                    </label>
                    <div class="np-price-import-actions flex flex-wrap items-end gap-3">
                        <input type="file" class="hidden" hidden accept=".xlsx,.csv" @change="importSizePriceTable($event, table)">
                        <button type="button" class="np-secondary-button np-price-tier-action" :disabled="priceImportBusy" @click="$el.previousElementSibling.click()" x-text="isImportingFabricTable(table) ? 'Importing…' : 'Import Excel'">Import Excel</button>
                        <button type="button" class="np-secondary-button np-price-tier-action text-red-700" @click="removeSizePriceTable(tableIndex)">Remove table</button>
                    </div>
                </div>
                <p x-show="table.key && !availableSizePriceOptions().some(option => option.key === table.key)" x-cloak class="mt-2 text-sm text-red-700">The saved price scope is no longer assigned. Choose an available size or category, or remove this table.</p>
                <p class="mt-2 text-xs text-emerald-700" x-show="table.import_status" x-text="table.import_status"></p>
                <p class="mt-2 text-xs text-red-700" x-show="table.import_error" x-text="table.import_error"></p>
                @include('admin.products.partials._additional-price-table-editor')
            </div>
        </template>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
        <button type="button" class="np-secondary-button np-price-tier-action" @click="addSizePriceTable()" :disabled="sizePriceTables.length >= 50 || !hasUnusedSizePriceOption()">＋ Add price table</button>
    </div>
</div>
