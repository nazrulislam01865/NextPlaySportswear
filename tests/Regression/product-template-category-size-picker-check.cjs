const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const form = fs.readFileSync('resources/views/admin/products/_form.blade.php', 'utf8');
const baseSource = fs.readFileSync('resources/js/admin.js', 'utf8');
const filterStart = baseSource.indexOf('    filteredSizeOptionGroups() {');
const filterEnd = baseSource.indexOf('    isSizeGroupSelected(', filterStart);
const actualFilter = vm.runInNewContext('({' + baseSource.slice(filterStart, filterEnd) + '})').filteredSizeOptionGroups;
const prompts = [], alerts = [], scrolls = [];
let accepted = false;
const runtime = {
  window: {confirm(message) { prompts.push(message); return accepted; }, alert(message) { alerts.push(message); }, adminProductForm: initial => ({
    categoryId: initial.categoryId || '', categoryName: 'Custom Athletic Socks',
    sizeGroups: initial.sizeGroups || [], sizeOptionGroups: initial.sizeOptionGroups || [],
    customizationTypeGroups: initial.customizationTypeGroups || [],
    filteredSizeOptionGroups: actualFilter,
    selectedCategoryName() { return this.categoryName; }, closeCategoryDropdown() {}, handleProgressChange() {},
    goToStep(step) { scrolls.push(step); }, $nextTick(fn) { fn(); },
    syncProductImageInput() { this.synced = true; }, $refs: {marketBooksPayload:{value:''},marketActivePayload:{value:'USD'},sizePricePayload: {value: ''}, adminConfirmationDialog: {open:false,showModal(){this.open=true},close(){this.open=false}}, adminConfirmationCancel:{focus(){}}},
  })},
  document: {documentElement: {classList: {add(){},remove(){}}}, getElementById(id) { return {scrollIntoView(){scrolls.push(id);}}; }},
};
// Mirror the product form's shipped script order before evaluating the inline fabric extension.
vm.runInNewContext(fs.readFileSync('public/js/admin-product-markets.js', 'utf8'), runtime);
vm.runInNewContext(form.split('<script>')[1].split('</script>')[0], runtime);
const opts = [{key:'gender:1', label:'Unisex'}, {key:'gender:2', label:'Youth'}, {key:'gender:3', label:'Women'}];
const masters = [
  {id:1,name:'Unisex Socks',customization_group:'socks',customization_group_label:'Socks Customization',sizes:['S','M'],price_scope_keys:['gender:1']},
  {id:2,name:'Youth Socks',customization_group:'socks',customization_group_label:'Socks Customization',sizes:['YS'],price_scope_keys:['gender:2']},
  {id:3,name:'Unisex Jersey',customization_group:'jersey',customization_group_label:'Jersey Customization',sizes:['M'],price_scope_keys:['gender:1']},
  {id:4,name:'Women Jersey',customization_group:'jersey',customization_group_label:'Jersey Customization',sizes:['WS'],price_scope_keys:['gender:3']},
];
const templates = [
  {id:10,category_id:1,category_label:'Custom Athletic Socks',name:'Socks',available:true,artwork_available:true},
  {id:20,category_id:2,category_label:'Basketball Jerseys',name:'Jersey',available:true,artwork_available:true},
];
const table = key => ({key, headers:['Product price'], rows:[{minimum_quantity:1, maximum_quantity:4, cells:['5.00']}],highlight_column:1});
const make = (overrides={}) => runtime.window.adminProductFormFabric({
    categoryId:1, personalizationTemplates:templates, sizePriceOptions:opts, sizeOptionGroups:masters,
    customizationTypeGroups:[{key:'uniform',label:'Uniform Customization',size_options_enabled:true},{key:'socks',label:'Socks Customization',size_options_enabled:true},{key:'jersey',label:'Jersey Customization',size_options_enabled:true},{key:'bag',label:'Bag',size_options_enabled:false}],
    sizeGroups:masters.map(g => ({size_option_group_id:g.id,name:g.name})), mainPriceScopeKey:'gender:2',sizePriceTables:[table('gender:1'),table('gender:3')], ...overrides
});
const e=make();
const ids=()=>Array.from(e.filteredSizeOptionGroups(),g=>g.id);
e.openSizeGroupPicker();assert.equal(e.sizeGroupPickerContext,'');assert.deepEqual(ids(),[1,2,3,4]);
e.openSizeGroupPicker('uniform');assert.equal(e.sizeGroupPickerContext,'');assert.deepEqual(ids(),[1,2,3,4]);
e.openSizeGroupPicker('socks');assert.deepEqual(ids(),[1,2]);e.sizeGroupPickerSearch='youth';assert.deepEqual(ids(),[2]);
assert.ok(!Array.from(e.sizePickerContexts(),g=>g.key).includes('bag'));
// A duplicate scope remains available via a second chart; remove safely with no confirmation.
const count = prompts.length;e.removeProductSizeGroup(0);assert.equal(prompts.length,count);assert.equal(e.sizePriceTables.length,2);
// Cancellation preserves the chart, table and prices.
e.removeProductSizeGroup(0);assert.match(prompts.at(-1),/Youth/);assert.equal(e.mainPriceScopeKey,'gender:2');assert.equal(e.sizeGroups.length,3);
accepted=true;e.removeProductSizeGroup(0);assert.equal(e.mainPriceScopeKey,'');assert.equal(e.sizeGroups.length,2);assert.equal(e.sizePriceTables.length,2);
// Remove only the additional table whose last scope disappears.
accepted=false;e.removeProductSizeGroup(0);assert.match(prompts.at(-1),/Unisex/);assert.equal(e.sizeGroups.length,2);assert.equal(e.sizePriceTables.length,2);
accepted=true;e.removeProductSizeGroup(0);assert.equal(e.sizeGroups.length,1);assert.deepEqual(Array.from(e.sizePriceTables,t=>t.key),['gender:3']);assert.equal(e.sizePriceTables[0].rows[0].cells[0],'5.00');
// Both template scopes open the themed dialog on mismatch; no selection until confirmed.
accepted=false;const previous=prompts.length;e.openPersonalizationPicker('individual');e.selectPickerTemplate(templates[0]);assert.equal(prompts.length,previous);assert.deepEqual(Array.from(e.personalizationTemplateIds),['10']);
e.selectPickerTemplate(templates[1]);assert.equal(e.$refs.adminConfirmationDialog.open,true);assert.equal(e.confirmation.details[0].value,'Custom Athletic Socks');assert.equal(e.confirmation.details[2].value,'Basketball Jerseys');assert.deepEqual(Array.from(e.personalizationTemplateIds),['10']);
e.resolveConfirmation(false);assert.equal(e.$refs.adminConfirmationDialog.open,false);assert.equal(e.personalizationPickerOpen,true);assert.deepEqual(Array.from(e.personalizationTemplateIds),['10']);
e.selectPickerTemplate(templates[1]);e.resolveConfirmation(true);assert.deepEqual(Array.from(e.personalizationTemplateIds),['10','20']);assert.equal(prompts.length,previous);
e.openPersonalizationPicker('artwork');assert.deepEqual(Array.from(e.artworkTemplateIds),['10','20']);e.selectPickerTemplate(templates[1]);assert.equal(e.$refs.adminConfirmationDialog.open,false);assert.deepEqual(Array.from(e.artworkTemplateIds),['10','20']);assert.equal(e.pendingTemplateCategoryMismatches().length,0);
// Changing category after assigning templates invalidates old approvals and checks again on save.
e.selectCategory(2,'Basketball Jerseys');let prevented=false, submits=0;const submitter={};const event={preventDefault(){prevented=true;},submitter,currentTarget:{requestSubmit(button){assert.equal(button,submitter);submits++;prevented=false;e.submitProductForm(event);}}};
e.submitProductForm(event);assert.equal(prevented,true);assert.equal(e.confirmation.confirmLabel,'Proceed & save');e.resolveConfirmation(false);assert.equal(scrolls.at(-1),'item-personalization');assert.equal(e.synced,undefined);assert.equal(submits,0);
prevented=false;e.submitProductForm(event);assert.equal(prevented,true);e.resolveConfirmation(true);assert.equal(submits,1);assert.equal(prevented,false);assert.equal(e.synced,true);assert.equal(JSON.parse(e.$refs.sizePricePayload.value)[0].key,'gender:3');
assert.equal(prompts.length,previous);assert.match(form,/<x-admin.confirmation-dialog \/>/);
const modal=fs.readFileSync('resources/views/components/admin/confirmation-dialog.blade.php','utf8');assert.match(modal,/<dialog/);assert.match(modal,/@cancel.prevent="resolveConfirmation\(false\)"/);assert.match(modal,/np-primary-button/);
// Existing invalid scopes cannot silently save as an unscoped price table.
const orphan=make({sizeGroups:[],mainPriceScopeKey:'gender:1',sizePriceTables:[table('gender:2')]});prevented=false;orphan.submitProductForm(event);assert.equal(prevented,true);assert.equal(scrolls.at(-1),'pricing');assert.equal(orphan.mainPriceScopeKey,'gender:1');assert.equal(orphan.sizePriceTables.length,1);assert.ok(alerts.length);
assert.match(form,/@submit="submitProductForm\(\$event\)"/);
assert.match(form,/Show all size options/);
assert.match(fs.readFileSync('resources/views/components/admin/product-size-group-card.blade.php','utf8'),/removeProductSizeGroup\(index\)/);
assert.match(form,/size_groups_present/);
console.log('Product category confirmation, cancellation, category change, size picker fallback, shared scopes, safe removal, stale scope save guard and pricing retention passed.');
