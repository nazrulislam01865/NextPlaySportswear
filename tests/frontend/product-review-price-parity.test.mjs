import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Load the same price/configuration factories booted by the product page;
// no browser storage, network calls, database, or payment credentials required.
const base = fs.readFileSync(new URL('../../resources/js/storefront.js', import.meta.url), 'utf8');
const view = fs.readFileSync(new URL('../../resources/views/components/storefront/product/builder.blade.php', import.meta.url), 'utf8');
const factory = view.match(/<script>\s*(window\.productBuilderFabricPricing\s*=[\s\S]*?)<\/script>/)[1];
const baseStart = base.indexOf('const productRosterSettings =');
const baseEnd = base.indexOf('\n});', base.indexOf('window.productBuilder =', baseStart)) + 4;
const sandbox = vm.createContext({window:{}, URL, createProductSocialActions:()=>({})});
vm.runInContext(base.slice(baseStart, baseEnd) + '\n' + factory, sandbox);

const build = (fields={})=>sandbox.window.productBuilderFabricPricing({option_groups:[],size_groups:[],shipping_methods:[],production_speeds:[],base_price:6,existing_design_enabled:false,...fields});
const cents = n=> Math.round((n+Number.EPSILON)*100);

test('review reads the same exact tier cell and nonstacking offer as server cart',()=>{
  const tiers=[{min:1,max:9,unit:5.05},{min:10,max:null,unit:4.05}];
  const b=build({price_tiers:tiers,price_table:{headers:['Quantity','Product Price'],rows:[['1-9','$5.06'],['10+','$4.06']],highlight_column:1,price_tiers:tiers},sale_campaigns:[{discount_type:'percentage',discount_value:20}],compare_at_price:4.8});
  for(const [qty,unit,subtotal] of [[10,325,3250],[5,405,2025]]) {
    b.orderQuantity=qty; assert.equal(cents(b.tierPrice()),unit); assert.equal(cents(b.productPriceAmount()),subtotal);
    assert.equal(cents(b.estimatedOrderTotal()),subtotal);
  }
});

test('size extras, fixed sample, production and selected shipping reconcile without double-counting',()=>{
  const b=build({size_groups:[{id:'adult',sizes:[{code:'s',label:'S',price_delta:0},{code:'m',label:'M',price_delta:2.50}]}],sample:{available:true,charge:12.5},production_speeds:[{id:'std',minimum_quantity:1,price_delta:.5}],shipping_methods:[{id:'delivery',charge_type:'fixed_order',price_delta:8}]});
  b.quantities={'adult:s':1,'adult:m':3}; b.sampleRequested=true;
  assert.equal(b.totalQuantity(),4); assert.equal(cents(b.tierPrice()),600);
  assert.equal(cents(b.productPriceAmount()),4400); assert.equal(cents(b.productionExtraChargeAmount()),200);
  assert.equal(cents(b.shippingCombinedAmount()),800); assert.equal(cents(b.estimatedOrderTotal()),5400);
  b.sampleRequested=false; b.quantities['adult:m']=1;
  assert.equal(b.totalQuantity(),2); assert.equal(cents(b.productPriceAmount()),1450); assert.equal(cents(b.estimatedOrderTotal()),2350);
});

test('tier shipping is a fixed order charge, with only its configured extra per piece',()=>{
  const tiers=[{min:1,max:null,unit:6}];
  const b=build({price_tiers:tiers,price_table:{headers:['Qty','Product Price','Standard Shipping'],rows:[['1+','$6.00','$8.00']],highlight_column:1,price_tiers:tiers},shipping_methods:[{id:'standard',label:'Standard shipping',charge_type:'price_table',extra_charge_per_piece:1.25}]});
  b.orderQuantity=4; assert.equal(cents(b.shippingEstimatedAmount()),800); assert.equal(cents(b.shippingExtraChargeAmount()),500);
  assert.equal(cents(b.productPriceAmount()),2400); assert.equal(cents(b.estimatedOrderTotal()),3700);
});

test('half-cent campaign matches the cart server rounding rule before quantity multiplication',()=>{
  const b=build({base_price:2.01,sale_campaigns:[{discount_type:'percentage',discount_value:50}]});
  b.orderQuantity=10;
  // SaleCampaignService::pricingForCampaign rounds the discounted unit to cents (half up).
  assert.equal(cents(b.tierPrice()),101);
  assert.equal(cents(b.productPriceAmount()),1010);
});

test('each selected priced choice is presented individually at its actual per-unit/fixed basis',()=>{
  const choice=(id,label,price_delta,charge_type)=>({id,label,price_delta,charge_type});
  const b=build({
    size_groups:[{id:'adult',label:'Adult',sizes:[{code:'s',label:'S',price_delta:0},{code:'m',label:'M',price_delta:2.50}]}],
    option_groups:[
      {id:'collar',label:'Neck & Collar',type:'select',values:[choice('v','V-neck',1.25,'per_unit'),choice('crew','Crew',9,'per_unit')]},
      {id:'placements',label:'Placements',type:'checkbox',values:[choice('front','Front',2,'fixed_order'),choice('back','Back',.5,'per_unit'),choice('logo','Logo',9,'included')]},
      {id:'hidden',label:'Hidden',display_mode:'hidden',type:'select',values:[choice('z','Invisible',9,'per_unit')]},
    ],
    sample:{available:true,charge:12.50}, production_speeds:[{id:'std',minimum_quantity:1,price_delta:.5}],
    shipping_methods:[{id:'delivery',charge_type:'fixed_order',price_delta:8}],
  });
  b.quantities={'adult:s':1,'adult:m':3}; b.sampleRequested=true; b.selections={collar:'v',hidden:'z'}; b.multiSelections={placements:['front','back','logo']};
  const rows=b.reviewProductChargeLines();
  assert.equal(rows.length,5); assert.equal(new Set(rows.map(r=>r.key)).size,5);
  assert.deepEqual(Object.fromEntries(rows.map(r=>[r.label,cents(r.amount)])),{
    'Neck & Collar – V-neck':500,'Placements – Front':200,'Placements – Back':200,'Sample request':1250,'Adult – M':750
  });
  const sum=rows.reduce((a,r)=>a+cents(r.amount),0);
  assert.equal(cents(b.tierPrice()*b.totalQuantity())+sum,cents(b.productPriceAmount()));
  assert.equal(cents(b.estimatedOrderTotal()),6300);
  b.quantities['adult:m']=0;b.sampleRequested=false;b.multiSelections.placements=[];b.selections.collar='crew';
  assert.deepEqual(Object.fromEntries(b.reviewProductChargeLines().map(r=>[r.label,cents(r.amount)])),{'Neck & Collar – Crew':900});
  b.quantities['adult:s']=0; assert.equal(b.reviewProductChargeLines().length,0);
});
