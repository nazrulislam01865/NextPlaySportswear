import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs'; import vm from 'node:vm';
const js=fs.readFileSync(new URL('../../resources/js/storefront.js',import.meta.url),'utf8');
const start=js.indexOf('const productRosterSettings ='), end=js.indexOf('\n});',js.indexOf('window.productBuilder =',start))+4;
const sandbox=vm.createContext({window:{},createProductSocialActions:()=>({initProductSocial(){}})});
vm.runInContext(js.slice(start,end),sandbox);
const sizes=[{id:'adult',sizes:[{code:'m',label:'M'},{code:'l',label:'L'}]}];
const make=(opts)=>{const b=sandbox.window.productBuilder(opts); b.notifyCustomization=()=>{}; b.init(); return b;};
test('plain products start at their own minimum and grow by single pieces',()=>{
 for(const min of [1,5,10,25]){
  const b=make({minimum_quantity:min,maximum_quantity:30});
  assert.equal(b.totalQuantity(),min);b.setOrderQuantity(min+1);assert.equal(b.totalQuantity(),min+1);b.setOrderQuantity(0);assert.equal(b.totalQuantity(),min);b.setOrderQuantity(90);assert.equal(b.totalQuantity(),30);
 }
});
test('first chosen size starts at MOQ, not every size; reallocating is allowed',()=>{
 const b=make({minimum_quantity:25,maximum_quantity:80,size_groups:sizes});assert.equal(b.choosingFirstSize,true);assert.equal(b.totalQuantity(),0);
 b.startSize('adult:l');assert.equal(b.totalQuantity(),25);assert.equal(b.quantities['adult:l'],25);assert.equal(b.quantities['adult:m'],0);
 b.startSize('adult:m');assert.equal(b.totalQuantity(),25);b.changeQuantity('adult:l',15);assert.match(b.validationIssue().message,/25/);b.changeQuantity('adult:m',10);assert.equal(b.totalQuantity(),25);assert.equal(b.validationIssue(),null);
});
test('one possible size starts immediately; cart edit and insufficient stock never manufacture quantities',()=>{
 const b=make({minimum_quantity:5,size_groups:[{id:'one',sizes:[{code:'os'}]}]});assert.equal(b.quantities['one:os'],5);
 const edit=make({minimum_quantity:25,size_groups:sizes,initial_state:{quantities:{'adult:m':9,'adult:l':19}}});assert.equal(edit.totalQuantity(),28);edit.init();assert.equal(edit.quantities['adult:l'],19);
 const short=make({minimum_quantity:25,maximum_quantity:0});assert.equal(short.totalQuantity(),0);assert.match(short.validationIssue().message,/stock/);
});
