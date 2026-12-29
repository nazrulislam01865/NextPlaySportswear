const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const blade = fs.readFileSync('resources/views/admin/products/_form.blade.php', 'utf8');
const runtime = {window: {adminProductForm: initial => ({
    sizeGroups: initial.sizeGroups || [], optionGroups: initial.optionGroups || [],
    clientKey: () => 'test-key', handleProgressChange() {},
    isSizeGroupSelected(id) { return this.sizeGroups.some(group => group.size_option_group_id === id); },
    selectSizeGroup(master) { this.sizeGroups.push({size_option_group_id: master.id}); }
})}};
// Mirror the product form's shipped script order before evaluating the inline fabric extension.
vm.runInNewContext(fs.readFileSync('public/js/admin-product-markets.js', 'utf8'), runtime);
vm.runInNewContext(blade.split('<script>')[1].split('</script>')[0], runtime);
const master = {id:'physical-beanie-size-option',slug:'physical-beanie-size-option',physical_type:'beanie_size_option',name:'Beanie Size Option',physical_options:[
    {id:1,label:'22*21.5CM',code:'22-21-5cm'}, {id:2,label:'22*21.5CM, Turn-up 6.5CM',code:'22-turn-up'}, {id:3,label:'27*28CM',code:'27-28cm'}
]};
const form = runtime.window.adminProductFormFabric({});
form.selectSizeGroup(master); assert.equal(form.sizeGroups.length,0);
form.togglePhysicalSize(master,1,true); form.togglePhysicalSize(master,2,true); form.togglePhysicalSize(master,1,false);
form.selectSizeGroup(master); assert.equal(form.sizeGroups.length,1);
assert.equal(form.sizeGroups[0].sizes[0],'22*21.5CM, Turn-up 6.5CM');
assert.equal(form.sizeGroups[0].size_codes['22*21.5CM, Turn-up 6.5CM'],'22-turn-up');
assert.equal(form.sizeGroups[0].physical_size_option_ids[0],2);
assert.equal(form.isSizeGroupSelected(master.id),true);
form.selectSizeGroup(master); assert.equal(form.sizeGroups.length,1);
form.selectSizeGroup({id:12}); assert.equal(form.sizeGroups[1].size_option_group_id,12);
const duplicate = runtime.window.adminProductFormFabric({optionGroups:[{jersey_customization_type:'beanie_size_option'}]});
duplicate.togglePhysicalSize(master,1,true); duplicate.selectSizeGroup(master); assert.equal(duplicate.sizeGroups.length,0);
const card=fs.readFileSync('resources/views/components/admin/product-size-group-card.blade.php','utf8');
assert.match(card,/physical_size_option_ids/); assert.match(card,/size_entries/);
console.log('Physical size picker: individual selection, comma-safe label/code, empty selection, duplicate guard, existing feature guard and general size picker passed.');
