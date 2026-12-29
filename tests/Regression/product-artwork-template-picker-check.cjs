const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const form = fs.readFileSync('resources/views/admin/products/_form.blade.php','utf8');
const selection = fs.readFileSync('resources/views/admin/products/partials/_artwork-template-selection.blade.php','utf8');
const context = {window:{confirm:()=>true,adminProductForm: initial => ({
    categoryId: initial.categoryId || '',
    selectedCategoryName(){return String(this.categoryId)},
    artworkUploadEnabled: initial.artworkUploadEnabled,
    artworkUploadTitle: initial.artworkUploadTitle,
    rosterEnabled: false,
    handleProgressChange(){},
    $nextTick(fn){fn()}, $refs:{adminConfirmationDialog:{open:false,showModal(){this.open=true},close(){this.open=false}}},
    isStepComplete(step){return step === 'artwork' && this.artworkUploadEnabled;},
})},document:{documentElement:{classList:{add(){},remove(){}}}}};
const start = form.indexOf('window.adminProductFormFabric =');
// Mirror the product form's shipped script order before evaluating the inline fabric extension.
vm.runInNewContext(fs.readFileSync('public/js/admin-product-markets.js', 'utf8'), context);
vm.runInNewContext(form.slice(start,form.indexOf('</script>',start)),context);
const fixtures = [
    {id:1,category_id:7,category_label:'Jerseys',name:'Individual',fields:['Player name'],available:true,artwork_available:false,artwork_status:'Needs fields',artwork_fields:[]},
    {id:2,category_id:7,category_label:'Jerseys',name:'Shared',fields:[],available:false,artwork_available:true,artwork_status:'Active',artwork_fields:[{key:'team',label:'Team name',type_label:'Text',enabled:true,required:true}]},
    {id:3,category_id:8,category_label:'Accessories',name:'Both',fields:['Initials'],available:true,artwork_available:true,artwork_status:'Active',artwork_fields:[{key:'logo',label:'Club logo',type_label:'Image upload',enabled:true}]},
    {id:4,category_id:7,category_label:'Jerseys',name:'Draft',fields:['Name'],available:false,artwork_available:false,artwork_status:'Draft',artwork_fields:[{key:'note',label:'Notes',type_label:'Text',enabled:true}]},
];
const b = context.window.adminProductFormFabric({categoryId:7,personalizationTemplateIds:[1],personalizationTemplates:fixtures,artworkUploadEnabled:false,artworkUploadTitle:'Legacy custom title'});
assert.equal(b.hasUsableArtworkTemplate(),false);
b.openPersonalizationPicker('artwork');
assert.equal(b.personalizationPickerCategoryId,'7');
assert.equal(b.filteredPersonalizationTemplates().length,3);
assert.equal(b.pickerTemplates()[1].available,true);
assert.equal(b.pickerTemplates()[0].available,false);
b.personalizationPickerSearch='Team name';
assert.equal(b.filteredPersonalizationTemplates().length,1);
assert.equal(b.filteredPersonalizationTemplates()[0].id,2);
b.selectPickerTemplate(fixtures[3]);
assert.deepEqual(Array.from(b.artworkTemplateIds),[]);
b.selectPickerTemplate(b.pickerTemplates()[1]);
assert.deepEqual(Array.from(b.artworkTemplateIds),['2']);
assert.equal(b.hasUsableArtworkTemplate(),true);
assert.equal(b.isStepComplete('artwork'),true);
assert.equal(b.personalizationPickerOpen,true);
assert.equal(b.selectedArtworkTemplates()[0].artwork_fields[0].label,'Team name');
assert.deepEqual(Array.from(b.personalizationTemplateIds),['1']);
assert.equal(b.artworkUploadTitle,'Legacy custom title');
assert.equal(b.artworkUploadEnabled,false);
b.openPersonalizationPicker('artwork');b.personalizationPickerCategoryId='';
b.selectPickerTemplate(b.pickerTemplates()[2]);
b.resolveConfirmation(true);
assert.deepEqual(Array.from(b.artworkTemplateIds),['2','3']);
assert.equal(b.pickerSelectionCount(),2);
assert.equal(b.selectedArtworkTemplates()[1].artwork_fields[0].label,'Club logo');
b.openPersonalizationPicker();b.personalizationPickerCategoryId='';
b.selectPickerTemplate(fixtures[2]);
b.resolveConfirmation(true);
assert.deepEqual(Array.from(b.personalizationTemplateIds),['1','3']);
assert.deepEqual(Array.from(b.artworkTemplateIds),['2','3']);
b.removeArtworkTemplate(2);
assert.equal(b.hasUsableArtworkTemplate(),true);
b.removeArtworkTemplate(3);
assert.equal(b.hasUsableArtworkTemplate(),false);
assert.equal(b.isStepComplete('artwork'),false);
assert.equal(b.artworkUploadTitle,'Legacy custom title');
const restored = context.window.adminProductFormFabric({artworkTemplateId:2,personalizationTemplates:fixtures});
assert.equal(restored.hasUsableArtworkTemplate(),true);
const unavailable = context.window.adminProductFormFabric({artworkTemplateId:4,personalizationTemplates:fixtures,artworkUploadEnabled:true});
assert.equal(unavailable.hasUsableArtworkTemplate(),false);
assert.equal(unavailable.isStepComplete('artwork'),true);
// Selecting a combined template from Item Personalization assigns its artwork group once.
const make = (overrides = {}) => context.window.adminProductFormFabric({categoryId:7,personalizationTemplates:fixtures,...overrides});
const linked = make();
linked.addPersonalizationTemplate(fixtures[2]);
assert.equal(linked.$refs.adminConfirmationDialog.open,true);
assert.deepEqual(Array.from(linked.personalizationTemplateIds),[]);
assert.deepEqual(Array.from(linked.artworkTemplateIds),[]);
linked.resolveConfirmation(false);
assert.deepEqual(Array.from(linked.personalizationTemplateIds),[]);
assert.deepEqual(Array.from(linked.artworkTemplateIds),[]);
linked.addPersonalizationTemplate(fixtures[2]); linked.resolveConfirmation(true);
assert.deepEqual(Array.from(linked.personalizationTemplateIds),['3']);
assert.deepEqual(Array.from(linked.artworkTemplateIds),['3']);
assert.equal(linked.pendingTemplateCategoryMismatches().length,0);
assert.equal(linked.selectedArtworkTemplates()[0].artwork_fields[0].label,'Club logo');
linked.addPersonalizationTemplate(fixtures[2]);
assert.deepEqual(Array.from(linked.artworkTemplateIds),['3']);
linked.addPersonalizationTemplate(fixtures[0]); // No usable artwork group.
linked.addPersonalizationTemplate(fixtures[3]); // Draft.
linked.addPersonalizationTemplate({id:999,available:true,artwork_available:true}); // Missing master record.
assert.deepEqual(Array.from(linked.personalizationTemplateIds),['3','1']);
assert.deepEqual(Array.from(linked.artworkTemplateIds),['3']);
// Independent manual removal is retained; adding the artwork group alone never adds item fields.
linked.removePersonalizationTemplate(3);
assert.deepEqual(Array.from(linked.artworkTemplateIds),['3']);
linked.removeArtworkTemplate(3);
assert.deepEqual(Array.from(linked.personalizationTemplateIds),['1']);
const full = make({artworkTemplateIds:Array.from({length:10},(_,i)=>100+i)});
assert.equal(full.artworkAssignmentBlocked(fixtures[2]),true);
full.addPersonalizationTemplate(fixtures[2]);
assert.equal(full.$refs.adminConfirmationDialog.open,false);
assert.deepEqual(Array.from(full.personalizationTemplateIds),[]);
assert.equal(full.artworkTemplateIds.length,10);
full.addPersonalizationTemplate(fixtures[0]);
assert.deepEqual(Array.from(full.personalizationTemplateIds),['1']);
full.removeArtworkTemplate(100);
full.addPersonalizationTemplate(fixtures[2]); full.resolveConfirmation(true);
assert.equal(full.artworkTemplateIds.length,10);
assert.equal(full.artworkTemplateIds.at(-1),'3');
const alreadyFull = make({artworkTemplateIds:[3,...Array.from({length:9},(_,i)=>100+i)]});
assert.equal(alreadyFull.artworkAssignmentBlocked(fixtures[2]),false);
alreadyFull.addPersonalizationTemplate(fixtures[2]); alreadyFull.resolveConfirmation(true);
assert.deepEqual(Array.from(alreadyFull.personalizationTemplateIds),['3']);
assert.equal(alreadyFull.artworkTemplateIds.length,10);
const existing = make({personalizationTemplateIds:[3],artworkTemplateIds:[2]});
assert.deepEqual(Array.from(existing.artworkTemplateIds),['2']); // Existing products are not silently modified.
assert.match(form,/role="status" x-show="personalizationPickerScope === 'individual'.*artworkAssignmentBlocked/);
assert.match(selection,/@error\('artwork_template_ids'\)/);
assert.match(form,/name="artwork_template_ids\[\]" :value="id"/);
assert.match(form,/x-show="!hasUsableArtworkTemplate\(\)" x-cloak data-legacy-artwork-settings/);
assert.match(selection,/openPersonalizationPicker\('artwork'\)/);
assert.match(selection,/<x-admin.artwork-field-preview \/>/);
assert.match(selection,/get fields\(\).*artwork_fields/);
const builder=fs.readFileSync('resources/views/components/storefront/product/builder.blade.php','utf8');
const individual=fs.readFileSync('resources/views/components/storefront/product/customizer/personalization-field.blade.php','utf8');
const artwork=fs.readFileSync('resources/views/components/storefront/product/customizer/artwork-field.blade.php','utf8');
for (const source of [builder,individual,artwork]) assert.ok(source.includes(`@if($field['required'] ?? false)<span class="np-field-required" aria-label="Required">*</span>`));
assert.equal((builder.match(/class="np-field-required"/g)||[]).length,3);
assert.match(fs.readFileSync('public/assets/item-personalization-20261027.css','utf8'),/\.np-field-required\s*\{color:var\(--np-color-error\)/);
console.log('Shared picker: automatic artwork assignment, mismatch acceptance/cancellation, duplicate prevention, limits, unavailable templates, independent removal, saved state, legacy settings, configured fields and required markers passed.');
