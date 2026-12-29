const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const form = fs.readFileSync('resources/views/admin/products/_form.blade.php', 'utf8');
const script = form.split('<script>')[1].split('</script>')[0];
const partial = fs.readFileSync('resources/views/admin/products/partials/_size-price-tables.blade.php', 'utf8');
const fabric = {fabric_key: 'master:1', headers: ['Product price'], rows: [{minimum_quantity: 1, maximum_quantity: 4, cells: ['7.00']}]};
const category = {key: 'gender:9', headers: ['Product price'], rows: [{minimum_quantity: 1, maximum_quantity: 4, cells: ['4.55']}]};
const runtime = {window: {adminProductForm: () => ({optionGroups: [{values: [{fabric_price_table: fabric}]}], priceHeaders: ['Product price'], priceRows: [{minimum_quantity: 1, maximum_quantity: 4, cells: ['4.57']}], priceHighlightColumn: 1})}};
// Mirror the product form's shipped script order before evaluating the inline fabric extension.
vm.runInNewContext(fs.readFileSync('public/js/admin-product-markets.js', 'utf8'), runtime);
vm.runInNewContext(script, runtime, {timeout: 1000});
const editor = runtime.window.adminProductFormFabric({sizePriceTables: [category]});
const target = editor.sizePriceTables[0];
editor.rememberPriceImportTarget(target, 'Unisex');
assert.equal(editor.resolveFabricPriceTableByPosition(null, null), null);
assert.equal(editor.resolvePriceImportTargetTable(), target);
editor.priceImportHeaderRowIndex = 0;
editor.priceImportMatrix = [['Min', 'Max', 'Product price'], ['1', '4', '4.99']];
editor.priceImportQuantityMode = 'columns';
editor.priceImportMinColumn = '0'; editor.priceImportMaxColumn = '1';
editor.priceImportIncludedColumns = ['2']; editor.priceImportPrimaryPriceColumn = '2';
editor.priceImportHeaders = ['Min', 'Max', 'Product price']; editor.priceImportFileName = 'unisex.csv';
editor.spreadsheetInteger = (value) => Number(value);
editor.applyPriceImportMapping();
assert.equal(target.rows[0].cells[0], '4.99');
assert.equal(fabric.rows[0].cells[0], '7.00');
assert.equal(editor.priceRows[0].cells[0], '4.57');
assert.equal(JSON.parse(editor.sizePricePayload())[0].rows[0].cells[0], '4.99');
editor.rememberPriceImportTarget(fabric, 'Fabric', 'master:1', 0, 0);
assert.equal(editor.resolvePriceImportTargetTable(), fabric);
editor.rememberPriceImportTarget(null, '');
assert.equal(editor.resolvePriceImportTargetTable(), null);
assert.ok(partial.indexOf('@click="addSizePriceTable()"') > partial.indexOf('_additional-price-table-editor'));
assert.match(partial, /class="np-secondary-button np-price-tier-action"[^>]+previousElementSibling\.click\(\)/);
assert.match(partial, /class="np-secondary-button np-price-tier-action text-red-700"/);
console.log('Admin pricing import isolation, saved JSON, standard buttons and bottom placement passed.');

// The shared admin stylesheet forces file inputs to display:block !important.
// The pricing-only override must hide both button-triggered native inputs.
const pricingCss = fs.readFileSync('public/css/nextplay-catalog-focused-fixes-20261113.css', 'utf8');
assert.match(form, /x-ref="priceTableImportInput" class="hidden" hidden type="file"[^>]+importPriceTable\(\$event\)/);
assert.match(partial, /type="file" class="hidden" hidden[^>]+importSizePriceTable\(\$event, table\)/);
assert.match(pricingCss, /#pricing \.np-price-import-actions > input\[type="file"\]\[hidden\]\s*\{\s*display: none !important;/);
assert.match(form, /np-card__header np-price-import-header/);
assert.match(partial, /np-price-import-toolbar/);
console.log('Pricing import visibility and responsive toolbar scope passed.');
