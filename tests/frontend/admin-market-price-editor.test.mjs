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
