const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const fixture = JSON.parse(read('tests/Fixtures/standard-price-table-birdseye.json'));
const {table, fabric} = fixture;
const tiers = table.rows.map(row => {
    const [min, max] = row[0].split('-').map(Number);
    return {label: row[0], min, max, unit: Number(row[1])};
});
const config = {
    minimum_quantity: 1, maximum_quantity: 1000, material_group_id: 'fabric',
    base_price: 4.17, price_table: {...table, price_tiers: tiers}, price_tiers: tiers,
    option_groups: [{id: 'fabric', label: 'Fabric', type: 'select', values: [fabric]}],
    sale_campaigns: [], shipping_methods: [],
};
const source = read('resources/js/storefront.js');
const base = source.slice(source.indexOf('window.productBuilder ='), source.indexOf('const setupHeroCarousels ='));
const blade = read('resources/views/components/storefront/product/builder.blade.php').split('<script>')[1].split('</script>')[0];
const context = {window: {}, createProductSocialActions: () => ({}), productRosterSettings: cfg => cfg.roster || {}};
vm.runInNewContext(base, context, {timeout: 1000});
vm.runInNewContext(blade, context, {timeout: 1000});
const plain = value => JSON.parse(JSON.stringify(value));

function verify(name, create) {
    const builder = create(config);
    builder.selections.fabric = fabric.id;
    assert.equal(builder.derivedFabricPriceTableFromDefault(fabric), null, `${name}: standard table must not be filtered`);
    assert.deepEqual(plain(builder.activePriceTable().headers), table.headers, `${name}: preserve all six columns`);
    assert.deepEqual(plain(builder.activePriceTable().rows), table.rows, `${name}: preserve all ten rows`);
    assert.equal(builder.priceTableRowIndexForQuantity(builder.activePriceTable(), 1), 0);
    for (const [index, row] of table.rows.entries()) {
        const [min, max] = row[0].split('-').map(Number);
        for (const quantity of [min, max]) {
            builder.orderQuantity = quantity;
            assert.equal(builder.priceTableRowIndexForQuantity(builder.activePriceTable(), quantity), index, `${name}: quantity ${quantity}`);
            assert.equal(builder.tierPrice(), Number(row[1]), `${name}: unit price ${quantity}`);
            assert.equal(builder.shippingTableRate({label: 'Normal shipment'}), Number(row[2]), `${name}: normal ${quantity}`);
            assert.equal(builder.shippingTableRate({label: 'Urgent shipment'}), Number(row[3]), `${name}: urgent ${quantity}`);
        }
    }
    builder.orderQuantity = 0;
    assert.equal(builder.tierPrice(), 4.17, `${name}: use first tier before quantities are selected`);
    const updated = JSON.parse(JSON.stringify(config));
    updated.price_table.headers.push('Setup Fee');
    updated.price_table.rows.forEach(row => row.push('1'));
    updated.price_table.rows[0][1] = '4.99';
    updated.price_table.price_tiers[0].unit = 4.99;
    updated.price_tiers[0].unit = 4.99;
    const newBuilder = create(updated);
    newBuilder.selections.fabric = fabric.id;
    newBuilder.orderQuantity = 1;
    assert.deepEqual(plain(newBuilder.activePriceTable().rows), updated.price_table.rows, `${name}: saved update must preserve new prices and columns`);
    assert.equal(newBuilder.tierPrice(), 4.99);

    const legacy = {...config, price_table: {headers: ['Quantity', 'Fabric name', 'Product price', 'Duty'], highlight_column: 2, rows: [
        ['1-4', '160 GSM Birdseye Mesh', '4.17', '1'],
        ['1-4', '160 GSM Birdseye Mesh Premium', '9.00', '1'],
        ['5-11', '160g birdseye mesh', '3.76', '1'],
        ['5-11', '130g birdseye mesh', '3.00', '1'],
    ]}};
    const legacyBuilder = create(legacy);
    legacyBuilder.selections.fabric = fabric.id;
    assert.deepEqual(plain(legacyBuilder.activePriceTable().headers), ['Quantity', 'Product price', 'Duty']);
    assert.deepEqual(plain(legacyBuilder.activePriceTable().rows), [['1-4', '4.17', '1'], ['5-11', '3.76', '1']]);
    assert.equal(legacyBuilder.derivedFabricPriceTableFromDefault({label: 'Birdseye Mesh'}), null);

    const customTable = {headers: ['Quantity', 'Product price'], rows: [['1-4', '9.99'], ['5-11', '8.99']], highlight_column: 1, price_tiers: [{min: 1, max: 4, unit: 9.99}, {min: 5, max: 11, unit: 8.99}]};
    const variant = {...config, option_groups: [{...config.option_groups[0], values: [fabric, {id: 'custom', label: 'Custom fabric', fabric_price_table: customTable}]}]};
    const variantBuilder = create(variant);
    variantBuilder.selections.fabric = 'custom';
    assert.deepEqual(plain(variantBuilder.activePriceTable().rows), customTable.rows, `${name}: explicit fabric table overrides standard`);
    variantBuilder.selections.fabric = fabric.id;
    assert.deepEqual(plain(variantBuilder.activePriceTable().rows), table.rows, `${name}: switching back restores all standard tiers`);
    console.log(`${name}: all 10 tiers, 6 columns, quantity boundaries, saved updates, shipping and fabric switching passed.`);
}
verify('Storefront JS source', context.window.productBuilder);
verify('Blade customizer + real JS source', context.window.productBuilderFabricPricing);

// Verify the shipped Vite bundle's pricing methods too; the provided archive
// has precompiled assets, so an outdated bundle must not resurrect the bug.
const manifest = JSON.parse(read('public/build/manifest.json'));
const bundle = read('public/build/' + manifest['resources/js/storefront.js'].file);
const start = bundle.indexOf('hasFabricPriceTableData(');
const end = bundle.indexOf('applyPricedValue(', start);
assert.ok(start >= 0 && end > start, 'Expected pricing methods in shipped bundle');
const parameter = bundle.match(/window\.productBuilder\s*=\s*\(\s*([a-zA-Z_$][\w$]*)\s*=/)?.[1];
assert.ok(parameter, 'Expected storefront builder configuration parameter');
const compiledFactory = vm.runInNewContext(`(${parameter}) => ({config:${parameter},selections:{},multiSelections:{},orderQuantity:0,totalQuantity(){return this.orderQuantity},effectiveProductionQuantity(){return Math.max(1,this.orderQuantity)},optionValue(group,id){return group.values.find(value=>value.id===id)},${bundle.slice(start, end)}})`);
verify('Shipped compiled storefront pricing', compiledFactory);
