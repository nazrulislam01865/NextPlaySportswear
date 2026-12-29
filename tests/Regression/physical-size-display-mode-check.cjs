const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const blade = fs.readFileSync('resources/views/admin/products/_form.blade.php', 'utf8');
const runtime = {window: {adminProductForm: initial => ({
    sizeGroups: initial.sizeGroups || [], optionGroups: initial.optionGroups || [],
    confirmNewFeature() { this.optionGroups.push({jersey_customization_type: this.newFeatureType}); },
    handleProgressChange() {},
    isSizeGroupSelected() { return false; },
    selectSizeGroup(master) { this.sizeGroups.push(master); },
    init() { this.optionGroups.forEach(group => group.display_mode = 'customer'); }
})}};
// Mirror the product form's shipped script order before evaluating the inline fabric extension.
vm.runInNewContext(fs.readFileSync('public/js/admin-product-markets.js', 'utf8'), runtime);
vm.runInNewContext(blade.split('<script>')[1].split('</script>')[0], runtime);
const type = 'beanie_size_option';
const feature = {jersey_customization_type: type, size_usage:'feature', values:[{label:'22*21.5CM',code:'small'}]};
const form = runtime.window.adminProductFormFabric({optionGroups:[feature],physicalFeatureTypes:[type],quantityPriceScopeKeys:{[type]:['gender:1']},sizePriceOptions:[{key:'gender:1'}]});
assert.equal(form.isPhysicalFeature(feature),true);
assert.equal(form.isPhysicalFeature({jersey_customization_type:'beanie_imprint_method_option'}),false);
assert.equal(form.quantityFeatures().length,0);
assert.equal(form.availableSizePriceOptions().length,0);
feature.size_usage = 'quantity';
assert.equal(form.quantityFeatures().length,1);
assert.equal(form.availableSizePriceOptions()[0].key,'gender:1');
form.init();
assert.equal(form.quantityFeatures().length,1,'base init must not reset selected size usage');
feature.size_usage = 'feature';
assert.equal(form.quantityFeatures().length,0);
assert.equal(form.availableSizePriceOptions().length,0);
assert.equal(feature.values[0].code,'small');
const direct = runtime.window.adminProductFormFabric({physicalFeatureTypes:[type],sizeGroups:[{code:'physical-beanie-size-option'}]});
direct.newFeatureType=type;
direct.confirmNewFeature();
assert.equal(direct.optionGroups.length,0);
assert.match(direct.newFeatureNameError,/already assigned/);
direct.newFeatureType='beanie_imprint_method_option';
direct.confirmNewFeature();
assert.equal(direct.optionGroups.length,1);
assert.doesNotMatch(blade,/->reject\(fn \(\$type\) => \\App\\Support\\ProductSizing::physicalType/);
assert.match(blade,/group\.size_usage === 'quantity' \? 'quantity' : 'customer'/);
assert.match(blade,/Linked from Customizable Features/);
assert.match(blade,/ProductSizing::FEATURE_SIZE_PREFIX/);
console.log('Physical size modes: restored feature picker, reversible UI selection, existing assets, price scope and duplicate source guard passed.');
