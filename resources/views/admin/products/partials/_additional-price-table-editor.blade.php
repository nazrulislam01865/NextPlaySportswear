{{-- Uses the same tier/column operations and centralized field styles as fabric pricing. --}}
<div class="np-table-wrap mt-4">
    <table class="np-simple-table">
        <thead><tr>
            <th>Qty From</th><th>Qty To</th>
            <template x-for="(header, columnIndex) in table.headers" :key="columnIndex">
                <th><div class="flex items-center gap-1"><input class="np-table-input font-black" x-model="table.headers[columnIndex]" :aria-label="`Price heading ${columnIndex + 1}`"><button type="button" class="np-icon-button" x-show="table.headers.length > 1" @click="removeFabricPriceHeader(table, columnIndex)" aria-label="Remove column">×</button></div></th>
            </template>
            <th>Actions</th>
        </tr></thead>
        <tbody>
            <template x-for="(row, rowIndex) in table.rows" :key="rowIndex">
                <tr>
                    <td><input class="np-table-input" type="number" min="1" x-model.number="row.minimum_quantity" @input="recalculateFabricPriceMaximums(table)" :aria-label="`Quantity from ${rowIndex + 1}`"></td>
                    <td><input class="np-table-input" type="number" min="1" x-model.number="row.maximum_quantity" @input="markFabricPriceMaximumManual(row)" placeholder="Open ended" :aria-label="`Quantity to ${rowIndex + 1}`"></td>
                    <template x-for="(cell, cellIndex) in row.cells" :key="cellIndex">
                        <td><input class="np-table-input" x-model="row.cells[cellIndex]" :aria-label="`${table.headers[cellIndex]} row ${rowIndex + 1}`" placeholder="0.00"></td>
                    </template>
                    <td><button type="button" class="np-icon-button" @click="removeFabricPriceRow(table, rowIndex)" :disabled="table.rows.length <= 1" aria-label="Remove price tier">⌫</button></td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
<div class="np-price-tier-actions mt-4 flex flex-wrap items-end gap-3">
    <button type="button" class="np-secondary-button np-price-tier-action" @click="addFabricPriceRow(table)" :disabled="table.rows.length >= 200">＋ Add tier</button>
    <button type="button" class="np-secondary-button np-price-tier-action" @click="addFabricPriceHeader(table)" :disabled="table.headers.length >= 19">＋ Add price column</button>
    <label class="admin-label max-w-[190px]">Highlight column
        <input class="admin-input" type="number" min="1" :max="table.headers.length" x-model.number="table.highlight_column">
    </label>
</div>
<label class="admin-label mt-4">Price table note
    <textarea class="admin-textarea np-textarea-sm" x-model="table.note" placeholder="Optional note shown under the price table."></textarea>
</label>
