import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const window={};vm.runInNewContext(fs.readFileSync(new URL('../../public/js/admin-product-markets.js',import.meta.url),'utf8'),{window});
const fixture=()=>{
 const e=window.nextPlayProductMarkets({native:'GBP',enabled:['GBP','USD','CAD'],default:'GBP',markets:{USD:{},GBP:{},EUR:{},AUD:{},CAD:{}}});
 const v={code:'mesh',label:'Mesh',fabric_price_table:{has_custom_pricing:true,headers:['Product price'],rows:[{minimum_quantity:2,maximum_quantity:10,cells:['25.00']}],highlight_column:1}};
 Object.assign(e,{priceHeaders:['Product price'],priceRows:[{minimum_quantity:2,maximum_quantity:10,cells:['12.00']}],priceHighlightColumn:1,
     mainPriceScopeKey:'',allSizePriceOptions:[],sizePriceTables:[],fabricPriceKey:()=> 'code:mesh', fabricPricingValues:()=>[v],
     fabricPriceTableTemplate(){return this.fabricPriceTables['code:mesh']||{has_custom_pricing:false};}});
 e.initializeMarketEditor();return [e,v];
};
test('editing a new general or fabric book neither clones nor modifies another region’s prices',()=>{
 const [e,v]=fixture();e.switchMarket('USD');assert.equal(e.priceRows[0].cells[0],'');assert.equal(v.fabric_price_table.has_custom_pricing,true);
 assert.equal(v.fabric_price_table.rows[0].cells[0],'');v.fabric_price_table.has_custom_pricing=false;
 e.priceRows[0].cells=['10.00'];e.marketAmounts.sample='3.00';e.switchMarket('CAD');assert.equal(e.priceRows[0].cells[0],'');
 e.switchMarket('USD');assert.equal(e.priceRows[0].cells[0],'10.00');assert.equal(e.marketAmounts.sample,'3.00');
 v.fabric_price_table={has_custom_pricing:true,headers:['Product price'],rows:[{minimum_quantity:5,maximum_quantity:null,cells:['19.00']}],highlight_column:1};
 const books=e.marketBooksForSave();assert.equal(books.USD.fabrics[0].rows[0][1],'19.00');assert.equal(books.USD.general.rows[0][1],'19.00');assert.ok(!('GBP' in books));
 e.switchMarket('GBP');assert.equal(e.priceRows[0].cells[0],'12.00');assert.equal(v.fabric_price_table.rows[0].cells[0],'25.00');
});
test('disabling a market omits its book from writes and retains its working copy on re-enable',()=>{
 const [e,v]=fixture();e.switchMarket('USD');v.fabric_price_table.has_custom_pricing=false;e.priceRows[0].cells=['8.00'];e.marketDefault='USD';
 e.marketChangeEnabled('USD',false);assert.equal(e.marketActive,'GBP');assert.equal(e.marketDefault,'GBP');assert.ok(!('USD' in e.marketBooksForSave()));
 e.marketChangeEnabled('USD',true);e.switchMarket('USD');assert.equal(e.priceRows[0].cells[0],'8.00');
});
test('new master-defined market copies only the native table structure, not costs, notes or discounts',()=>{
 const [editor,fabric]=fixture();
 editor.priceHeaders=['Product price (GBP)','Normal shipping (£)'];
 editor.priceRows=[{minimum_quantity:12,maximum_quantity:49,cells:['8.15','0.88']},{minimum_quantity:50,maximum_quantity:'',cells:['6.75','0.65']}];
 editor.marketNote='Price includes £2 fee'; editor.marketDiscount='5.00';editor.marketAmounts.sample='18.00';
 editor.switchMarket('CAD');
 assert.deepEqual(Array.from(editor.priceHeaders),['Product price','Normal shipping']);
 assert.deepEqual(editor.priceRows.map(r=>[r.minimum_quantity,r.maximum_quantity,...r.cells]).map(r=>JSON.stringify(r)).join('|'),'[12,49,"",""]|[50,"","",""]');
 assert.equal(editor.marketNote,'');assert.equal(editor.marketDiscount,'');
 assert.equal(editor.marketAmounts.sample,undefined);
 assert.equal(fabric.fabric_price_table.rows[0].cells[0],'');
 editor.switchMarket('GBP');assert.equal(editor.priceRows[0].cells[0],'8.15');
});

test('inline charges are independent from pricing tabs and retained across currency disable/re-enable',()=>{
 const e=window.nextPlayProductMarkets({native:'GBP',enabled:['GBP','USD'],markets:{GBP:{symbol:'£'},USD:{symbol:'$'},EUR:{symbol:'€'}},books:{USD:{adjustments:{'option:fabric:mesh':'1.25','size:adult:xl':'2.00'}}}});
 Object.assign(e,{sizeCode:(group,size)=>size.toLowerCase(),sizeGroups:[{code:'adult',sizes:['XL'],has_size_extra_charges:false}]});
 assert.equal(e.marketChargeSymbol('GBP'),'£');assert.equal(e.marketChargeSymbol('USD'),'$');
 assert.equal(Array.from(e.marketEnabledCharges()).join(','),'USD');
 e.initializeMarketSizeChargeVisibility();assert.equal(e.sizeGroups[0].has_size_extra_charges,true);
 e.rememberMarketInlineCharge('USD','option:fabric:mesh','fabric-row');
 assert.equal(e.marketInlineChargeValue('USD','option:fabric:mesh','fabric-row'),'1.25');
 e.updateMarketInlineCharge('USD','option:fabric:mesh','fabric-row','0.00');
 e.marketEnabled=['GBP'];assert.equal(e.marketEnabledCharges().length,0);
 e.marketEnabled=['GBP','USD','EUR'];
 assert.equal(e.marketInlineChargeValue('USD','option:fabric:mesh','fabric-row'),'0.00');
 assert.equal(e.marketInlineChargeValue('EUR','option:fabric:mesh','fabric-row'),'');
 const rule={minimum_quantity:10,maximum_quantity:20};
 e.rememberMarketInlineCharge('USD',e.marketProductionChargeKey('urgent',rule),'rule-A',{USD:'5.30'});
 rule.maximum_quantity=25;
 assert.equal(e.marketInlineChargeValue('USD',e.marketProductionChargeKey('urgent',rule),'rule-A'),'5.30');
 e.rememberMarketInlineCharge('USD','option:collar:new','new-row',{USD:''});
 assert.equal(e.marketInlineChargeValue('USD','option:collar:new','new-row'),'');
 assert.equal(e.marketInlineChargeValue('USD','size:adult:xl'),'2.00');
});


test('production rows restore exact persisted speed identity even after editing range or disabling currency',()=>{
 const e=window.nextPlayProductMarkets({native:'GBP',enabled:['GBP','USD'],markets:{GBP:{},USD:{}},books:{USD:{adjustments:{'production:pm-12-q10-plus:10:open':'2.75','production:legacy-rush:2:9':'3.25'}}}});
 const current={minimum_quantity:10,maximum_quantity:'',market_charge_key:'production:pm-12-q10-plus:10:open'};
 const legacy={minimum_quantity:2,maximum_quantity:9,market_charge_key:'production:legacy-rush:2:9'};
 e.rememberMarketInlineCharge('USD',e.marketProductionChargeKey(12,current),'band-one');
 e.rememberMarketInlineCharge('USD',e.marketProductionChargeKey(12,legacy),'band-two');
 assert.equal(e.marketInlineChargeValue('USD',e.marketProductionChargeKey(12,current),'band-one'),'2.75');
 assert.equal(e.marketInlineChargeValue('USD',e.marketProductionChargeKey(12,legacy),'band-two'),'3.25');
 current.minimum_quantity=11; current.maximum_quantity=20;
 e.marketEnabled=['GBP']; e.marketEnabled=['GBP','USD'];
 e.rememberMarketInlineCharge('USD',e.marketProductionChargeKey(12,current),'band-one');
 assert.equal(e.marketInlineChargeValue('USD',e.marketProductionChargeKey(12,current),'band-one'),'2.75');
 assert.equal(e.marketProductionChargeKey(12,{minimum_quantity:10,maximum_quantity:''}),'production:pm-12-q10-plus:10:open');
});

test('optional absent charge is omitted on unrelated save, while authored and explicitly cleared amounts post',()=>{
 const e=window.nextPlayProductMarkets({native:'GBP',enabled:['GBP','USD'],markets:{GBP:{},USD:{}},books:{USD:{adjustments:{'option:fabric:mesh':'0.00','option:neck:v':'2.50','size:feature-size-shirt-size:m':0,'option:shirt_size:m':'7.50'}}}});
 const quantity={code:'shirt_size',jersey_customization_type:'shirt_size',size_usage:'quantity'};
 const key=e.marketOptionChargeKey(quantity,{code:'m'});
 e.rememberMarketInlineCharge('USD',key,'linked-size');
 assert.equal(e.marketInlineChargeValue('USD',key,'linked-size'),0);
 assert.equal(e.marketInlineChargeShouldPost('USD','linked-size'),true);
 e.rememberMarketInlineCharge('USD','option:collar:new','unpriced');
 assert.equal(e.marketInlineChargeValue('USD','option:collar:new','unpriced'),'');
 assert.equal(e.marketInlineChargeShouldPost('USD','unpriced'),false);
 e.updateMarketInlineCharge('USD','option:collar:new','unpriced','0.00');
 assert.equal(e.marketInlineChargeShouldPost('USD','unpriced'),true);
 e.rememberMarketInlineCharge('USD','option:neck:v','priced');
 e.updateMarketInlineCharge('USD','option:neck:v','priced','');
 assert.equal(e.marketInlineChargeValue('USD','option:neck:v','priced'),'');
 assert.equal(e.marketInlineChargeShouldPost('USD','priced'),true);
 e.rememberMarketInlineCharge('USD','option:fabric:mesh','old-zero');
 assert.equal(e.marketInlineChargeShouldPost('USD','old-zero'),true);
 e.rememberMarketInlineCharge('USD','option:collar:other','old-clear',{USD:null});
 assert.equal(e.marketInlineChargeShouldPost('USD','old-clear'),true);
});
