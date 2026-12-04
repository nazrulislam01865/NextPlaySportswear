const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const template = fs.readFileSync('resources/views/components/storefront/product/builder.blade.php', 'utf8');
const script = template.split('<script>')[1].split('</script>')[0];
const runtime = {window: {dispatchEvent() {}, productBuilder: config => ({
    totalQuantity: () => 10, quantities: {}, configurationJson: '{}', sync() { this.configurationJson = '{}'; },
    priceTableRowIndexForQuantity: () => 0, validationIssue: () => null, selectionSummary: () => '',
})}, CustomEvent: function() {}};
vm.runInNewContext(script, runtime, {timeout: 500});
const table = (key, group, size, price, shipping) => ({key, group_id: group, size_code: size, label: key,
    headers: ['Quantity', 'Product Price', 'Normal Shipping'], rows: [['1+', String(price), String(shipping)]],
    highlight_column: 1, price_tiers: [{min: 1, max: null, unit: price}]});
const base = table('', 0, null, 10, 3);
const men = table('group:1', 1, null, 8, 2);
const small = table('size:1:s', 1, 's', 6, 1);
const women = table('group:2', 2, null, 9, 4);
const config = {price_table: base, price_tiers: base.price_tiers, size_price_tables: [men, small, women]};
let builder = runtime.window.productBuilderFabricPricing(config);
assert.equal(builder.tierPrice(), 10);
assert.deepEqual(Array.from(builder.sizePriceTabs(), t => t.key), ['group:1', 'size:1:s', 'group:2']);
assert.equal(builder.visibleSizePriceKey(), '');
builder.selectSizePriceTab('group:2');
assert.equal(builder.tierPrice(), 9);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, 'group:2');
builder.selectSizePriceTab('group:999');
assert.equal(builder.tierPrice(), 9);
builder.clearSizePriceTab();
assert.equal(builder.tierPrice(), 10);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, undefined);
config.size_groups = [{id: 'men', master_group_id: 1, sizes: [{code: 's'}, {code: 'm'}]}, {id: 'women', master_group_id: 2, sizes: [{code: 'm'}]}];
builder = runtime.window.productBuilderFabricPricing(config);
assert.equal(builder.sizePriceSelection().missing_size, true);
builder.selectSizePriceTab('group:1');
assert.equal(builder.visiblePriceTable().key, 'group:1');
assert.equal(builder.tierPrice(), 10);
assert.match(builder.validationIssue().message, /Select your sizes/);
builder.clearSizePriceTab();
assert.equal(builder.visiblePriceTable().key, '');
builder.quantities = {'men:s': 10};
builder.sync();
assert.equal(builder.tierPrice(), 6);
builder.selectSizePriceTab('group:2');
assert.equal(builder.visiblePriceTable().key, 'group:2');
assert.equal(builder.tierPrice(), 6);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, 'size:1:s');
builder.quantities = {'men:m': 10}; builder.sync();
assert.equal(builder.visiblePriceTable().key, 'group:1');
assert.equal(builder.tierPrice(), 8);
builder.quantities = {'men:m': 5, 'women:m': 5}; builder.sync();
assert.equal(builder.sizePriceSelection().mixed, true);
assert.match(builder.validationIssue().message, /separate cart items/);
builder = runtime.window.productBuilderFabricPricing({...config, size_price_tables: []});
assert.equal(builder.sizePriceTabs().length, 0);
assert.equal(builder.visiblePriceTable().key, '');
assert.equal(builder.tierPrice(), 10);
assert.equal(builder.sizePriceSelection().missing_size, false);
builder = runtime.window.productBuilderFabricPricing({...config, size_price_tables: [small]});
assert.deepEqual(Array.from(builder.sizePriceTabs(), t => t.key), ['size:1:s']);
builder.quantities = {'men:m': 10}; builder.sync();
builder.selectSizePriceTab('size:1:s');
assert.equal(builder.visiblePriceTable().key, 'size:1:s');
assert.equal(builder.tierPrice(), 10);
builder.clearSizePriceTab();
assert.equal(builder.visiblePriceTable().key, '');
builder.quantities = {'men:s': 10}; builder.sync();
assert.equal(builder.tierPrice(), 6);
builder = runtime.window.productBuilderFabricPricing({...config, size_price_tables: [men], size_groups: [{id: 'kids', master_group_id: 3, sizes: [{code: 's'}]}], initial_state: {size_price_key: 'group:1'}});
builder.quantities = {'kids:s': 10}; builder.sync();
assert.equal(builder.sizePriceTabs().length, 1); // saved table remains visible even if unavailable for these sizes
assert.equal(builder.tierPrice(), 10);
builder.selectSizePriceTab('group:1');
assert.equal(builder.visiblePriceTable().key, 'group:1');
assert.equal(builder.tierPrice(), 10); // preview cannot override actual size pricing
builder.sync();
assert.equal(builder.visiblePriceTable().key, 'group:1');
builder.selectGeneralPriceTab();
assert.equal(builder.visiblePriceTable().key, '');
assert.equal(JSON.parse(builder.configurationJson).size_price_key, undefined);
const pricePartial = fs.readFileSync('resources/views/components/storefront/product/customizer/price-table.blade.php', 'utf8');
assert.match(pricePartial, /x-if="sizePriceTabs\(\)\.length"/);
assert.doesNotMatch(pricePartial, /Default|Pricing options/);
assert.match(pricePartial, /General price/);
assert.match(pricePartial, /x-if="!mainPriceScoped"/);
console.log('Size pricing browser logic: unlabelled fallback, named tabs, manual selection, automatic matching, preview isolation, invalid scope and mixed price protection passed.');

const scopedConfig = {...config, main_price_scoped: true, size_price_tables: [men, women], size_groups: [...config.size_groups, {id: 'kids', master_group_id: 3, sizes: [{code: 's'}]}]};
builder = runtime.window.productBuilderFabricPricing(scopedConfig);
assert.equal(builder.visiblePriceTable().key, 'group:1');
assert.equal(builder.activePriceTable(), null);
assert.equal(builder.tierPrice(), 0);
builder.quantities = {'men:m': 10}; builder.sync();
assert.equal(builder.tierPrice(), 8);
builder.quantities = {'women:m': 10}; builder.sync();
assert.equal(builder.tierPrice(), 9);
builder.quantities = {'kids:s': 10}; builder.sync();
assert.equal(builder.activePriceTable(), null);
assert.equal(builder.visiblePriceTable(), null);
assert.equal(builder.tierPrice(), 0);
assert.match(builder.validationIssue().message, /No price table/);
builder.selectSizePriceTab('group:1');
assert.equal(builder.visiblePriceTable().key, 'group:1');
assert.equal(builder.tierPrice(), 0);
assert.match(builder.validationIssue().message, /No price table/);
builder = runtime.window.productBuilderFabricPricing({...scopedConfig, size_groups: []});
assert.match(builder.validationIssue().message, /No price table/);
builder.selectSizePriceTab('group:2');
assert.equal(builder.tierPrice(), 9);
builder.clearSizePriceTab();
assert.equal(builder.tierPrice(), 9);
builder = runtime.window.productBuilderFabricPricing({...scopedConfig, size_groups: [], size_price_tables: [men]});
builder.sync();
assert.equal(builder.tierPrice(), 8);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, 'group:1');
console.log('Primary scope browser logic: assigned primary, alternate group, unavailable sizes, preview isolation and category selection passed.');

const genericMen = {...men, key: 'gender:1', scope_type: 'gender', match_token: 'men'};
const genericWomen = {...women, key: 'gender:2', scope_type: 'gender', match_token: 'women'};
const genericXL = {...small, key: 'catalog-size:4', scope_type: 'size', match_token: 'xl'};
const genericToddler = {...women, key: 'catalog-size:6', scope_type: 'size', match_token: 'toddler'};
const genericConfig = {...config, main_price_scoped: true, size_price_tables: [genericMen, genericWomen, genericXL, genericToddler], size_groups: [
    {id: 'chart-a', label: 'BKB-01 ROUND NECK-MAN', audience: 'male', sizes: [{code: 'm'}, {code: 'xl'}]},
    {id: 'chart-b', label: 'BKB-01 ROUND NECK-WOMAN', audience: 'female', sizes: [{code: 'm'}]},
    {id: 'chart-c', label: 'Toddler', audience: 'kids', sizes: [{code: '2t'}]},
    {id: 'chart-d', label: 'Youth', audience: 'youth', sizes: [{code: 'ys'}]}
]};
builder = runtime.window.productBuilderFabricPricing(genericConfig);
assert.deepEqual(Array.from(builder.sizePriceTabs(), table => table.key), ['gender:1', 'gender:2', 'catalog-size:4', 'catalog-size:6']);
builder.quantities = {'chart-a:m': 12}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'gender:1');
builder.selectSizePriceTab('gender:2');
assert.equal(builder.sizePriceSelection().key, 'gender:1');
builder.quantities = {'chart-a:xl': 12}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'catalog-size:4');
builder.quantities = {'chart-b:m': 12}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'gender:2');
builder.quantities = {'chart-c:2t': 12}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'catalog-size:6');
builder.quantities = {'chart-d:ys': 12}; builder.sync();
assert.equal(builder.sizePriceSelection().unavailable, true);
builder = runtime.window.productBuilderFabricPricing({...genericConfig, size_groups: []});
builder.selectSizePriceTab('catalog-size:6');
assert.equal(builder.sizePriceSelection().key, 'catalog-size:6');
console.log('Generic pricing master storefront matching passed.');

// Reproduce the reported general + Unisex table and two fabric options without fabric pricing.
const unisex = {...table('gender:9', 0, null, 4.55, 2), scope_type: 'gender', match_token: 'unisex', label: 'Unisex'};
const general = table('', 0, null, 4.57, 3);
const independent = {price_table: general, price_tiers: general.price_tiers, size_price_tables: [unisex], pricing_gender: 'unisex', material_group_id: 'fabric',
    option_groups: [{id: 'fabric', type: 'select', values: [{id: 'mesh'}, {id: 'poly'}]}],
    size_groups: [{id: 'chart', label: 'Custom chart', audience: 'custom', sizes: [{code: 'm'}]}]};
builder = runtime.window.productBuilderFabricPricing(independent);
builder.selections = {fabric: 'mesh'};
assert.equal(builder.sizePriceTabs().length, 1);
assert.equal(builder.visiblePriceTable().rows[0][1], '4.57');
builder.selectSizePriceTab('gender:9');
assert.equal(builder.visiblePriceTable().rows[0][1], '4.55');
builder.selections.fabric = 'poly'; builder.sync();
assert.equal(builder.visiblePriceTable().rows[0][1], '4.55');
builder.quantities = {'chart:m': 10}; builder.sync();
assert.equal(builder.tierPrice(), 4.55);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, 'gender:9');
builder.selectGeneralPriceTab();
assert.equal(builder.visiblePriceTable().rows[0][1], '4.57');
assert.equal(builder.tierPrice(), 4.55); // viewing general cannot bypass the scoped table
builder = runtime.window.productBuilderFabricPricing({...independent, size_groups: [], pricing_gender: ''});
builder.selectSizePriceTab('gender:9');
assert.equal(builder.tierPrice(), 4.55);
builder.selectGeneralPriceTab();
assert.equal(builder.tierPrice(), 4.57);
// A real fabric table remains the fallback, not an override of a category price.
const fabricTable = table('mesh-price', 0, null, 12, 5);
builder = runtime.window.productBuilderFabricPricing({...independent, size_groups: [], option_groups: [{id: 'fabric', type: 'select', values: [{id: 'mesh', fabric_price_table: fabricTable}, {id: 'poly'}]}]});
builder.selections = {fabric: 'mesh'};
assert.equal(builder.tierPrice(), 12);
builder.selectSizePriceTab('gender:9');
assert.equal(builder.tierPrice(), 4.55);
builder.selectGeneralPriceTab();
assert.equal(builder.tierPrice(), 12);
console.log('Reported general + Unisex pricing, fabric independence, preview persistence and genuine fabric fallback passed.');

// Exact chart headings from the reported storefront, with no usable audience.
const reportedUnisex = {...unisex, rows: [['1-4', '4.55', '35.56'], ['5-11', '4.55', '9.18']], price_tiers: [{min: 1, max: 4, unit: 4.55}, {min: 5, max: 11, unit: 4.55}]};
const reportedGeneral = {...general, rows: [['1-4', '4.57', '35.56'], ['5-11', '4.23', '9.18']], price_tiers: [{min: 1, max: 4, unit: 4.57}, {min: 5, max: 11, unit: 4.23}]};
const reported = {...independent, pricing_gender: '', price_table: reportedGeneral, price_tiers: reportedGeneral.price_tiers, size_price_tables: [reportedUnisex], size_groups: [
    {id: 'unisex-size-chart', label: 'Unisex Size Chart', audience: null, sizes: [{code: 'xs', label: 'XS'}, {code: 's', label: 'S'}]},
    {id: 'youth-size-chart', label: 'Youth Size Chart', audience: 'custom', sizes: [{code: '2t', label: '2T'}]}
]};
builder = runtime.window.productBuilderFabricPricing(reported);
builder.totalQuantity = () => Object.values(builder.quantities).reduce((sum, n) => sum + n, 0);
builder.priceTableRowIndexForQuantity = (t, q) => q <= 4 ? 0 : 1;
builder.selectGeneralPriceTab();
builder.quantities = {'unisex-size-chart:xs': 5}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'gender:9');
assert.equal(builder.visibleSizePriceKey(), 'gender:9');
assert.equal(builder.tierPrice(), 4.55);
assert.equal(Number((builder.totalQuantity() * builder.tierPrice()).toFixed(2)), 22.75);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, 'gender:9');
builder.selectGeneralPriceTab();
assert.equal(builder.tierPrice(), 4.55);
builder.quantities = {'youth-size-chart:2t': 5}; builder.sync();
assert.equal(builder.tierPrice(), 4.23);
assert.equal(JSON.parse(builder.configurationJson).size_price_key, undefined);
builder = runtime.window.productBuilderFabricPricing({...reported, pricing_gender: 'unisex'});
builder.quantities = {'youth-size-chart:2t': 5}; builder.sync();
assert.equal(builder.sizePriceSelection().key, '');
builder.quantities = {'unisex-size-chart:xs': 3, 'youth-size-chart:2t': 2}; builder.sync();
assert.equal(builder.sizePriceSelection().mixed, true);
builder = runtime.window.productBuilderFabricPricing({...reported, size_price_tables: [reportedUnisex, {...genericXL, key: 'catalog-size:88', match_token: 'xs'}]});
builder.quantities = {'unisex-size-chart:xs': 5}; builder.sync();
assert.equal(builder.sizePriceSelection().key, 'catalog-size:88');
assert.equal(builder.sizePriceMatchScore(reportedUnisex, {label:'Not Unisex Size Chart', id:'other'}, {code:'s'}), 0);
console.log('Reported Unisex Size Chart: automatic tab, $22.75 total, fallback, mixed and exact-size precedence passed.');

// Use the real storefront builder, including the same quantity handler and
// productPriceAmount() used by the order summary (not a mock tier calculation).
const storefront = fs.readFileSync('resources/js/storefront.js', 'utf8');
const realRuntime = {window: {dispatchEvent() {}}, CustomEvent: function() {}, createProductSocialActions: () => ({}), productRosterSettings: cfg => cfg.roster || {}};
vm.runInNewContext(storefront.slice(storefront.indexOf('window.productBuilder ='), storefront.indexOf('const setupHeroCarousels =')), realRuntime, {timeout: 1000});
vm.runInNewContext(script, realRuntime, {timeout: 1000});
const liveBuilder = realRuntime.window.productBuilderFabricPricing({...reported, minimum_quantity: 1, maximum_quantity: 1000});
liveBuilder.selectGeneralPriceTab();
liveBuilder.changeQuantity('unisex-size-chart:xs', 5);
assert.equal(liveBuilder.totalQuantity(), 5);
assert.equal(liveBuilder.visibleSizePriceKey(), 'gender:9');
assert.equal(liveBuilder.productPriceAmount(), 22.75);
assert.equal(liveBuilder.shippingTableRate({label: 'Normal shipping'}), 9.18);
assert.equal(JSON.parse(liveBuilder.configurationJson).size_price_key, 'gender:9');
liveBuilder.selectGeneralPriceTab();
assert.equal(liveBuilder.productPriceAmount(), 22.75);
liveBuilder.changeQuantity('unisex-size-chart:xs', 0);
liveBuilder.changeQuantity('youth-size-chart:2t', 5);
assert.equal(Number(liveBuilder.productPriceAmount().toFixed(2)), 21.15);
assert.equal(liveBuilder.visibleSizePriceKey(), '');
assert.equal(JSON.parse(liveBuilder.configurationJson).size_price_key, undefined);
console.log('Real storefront quantity handler and order-summary subtotal reproduce $22.75 Unisex and $21.15 General correctly.');
