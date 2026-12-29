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

const build = (fields={})=>sandbox.window.productBuilderFabricPricing({currency:'USD',currency_symbol:'$',option_groups:[],size_groups:[],shipping_methods:[],production_speeds:[],base_price:6,existing_design_enabled:false,...fields});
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

test('tier shipping and configured extras are per piece and remain separate charges',()=>{
  const tiers=[{min:1,max:null,unit:6}];
  const b=build({price_tiers:tiers,price_table:{headers:['Qty','Product Price','Standard Shipping'],rows:[['1+','$6.00','$8.00']],highlight_column:1,price_tiers:tiers},shipping_methods:[{id:'standard',label:'Standard shipping',charge_type:'price_table',extra_charge_per_piece:1.25}]});
  b.orderQuantity=4; assert.equal(cents(b.shippingEstimatedAmount()),3200); assert.equal(cents(b.shippingExtraChargeAmount()),500);
  assert.equal(cents(b.productPriceAmount()),2400); assert.equal(cents(b.estimatedOrderTotal()),6100);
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

test('two decimals apply to actual table amounts, not quantities, descriptions or percentages', () => {
    const table = {highlight_column: 1, headers: ['Quantity', 'Product price', 'Normal shipping', 'Urgent shipping', 'Remote area charge', 'Delivery days', 'Discount (%)', 'Fabric', 'Duty', 'VAT (%)'], rows: []};
    const b = build({price_table: table});
    const cells = ['5000', '1', '0.6', '2', '0', '5', '15%', '160 g mesh', '3.4', '20'];
    const expected = ['5000', '1.00', '0.60', '2.00', '0.00', '5', '15%', '160 g mesh', '3.40', '20'];
    assert.deepEqual(cells.map((v, i) => b.priceTableCellOffer(v, i, 0, table).label), expected);
    for (const [raw, col, label] of [['50–99', 0, '50–99'], ['Quote only', 2, 'Quote only'], ['$1,250.5 / pc', 1, '$1,250.50 / pc'], ['£0', 1, '£0.00'], ['—', 3, '—']]) {
        // A currency-prefixed cell is displayed in its selected market, not mixed with another denomination.
        const marketBuilder = raw.startsWith('£') ? build({currency:'GBP',currency_symbol:'£',price_table:table}) : b;
        assert.equal(marketBuilder.priceTableCellOffer(raw, col, 0, table).label, label);
    }
    assert.equal(b.priceTableCellOffer('£0', 1, 0, table).label, '$0.00');
    const discount = build({price_table: table, sale_campaigns: [{discount_type: 'percentage', discount_value: 20}]});
    assert.deepEqual({...discount.priceTableCellOffer('$10 / pc', 1, 0, table)}, {label: '$8.00 / pc', originalLabel: '$10.00 / pc', discounted: true});
    assert.deepEqual({...discount.priceTableCellOffer('$10', 2, 0, table)}, {label: '$10.00', originalLabel: '', discounted: false});
});

const reviewView = fs.readFileSync(new URL('../../resources/views/components/storefront/product/customizer/review-price-summary.blade.php', import.meta.url), 'utf8');
// Run the actual Alpine presentation binding from the shopper's review card,
// rather than restating the quote arithmetic in this test.
function reviewBinding(builder, marker, attribute = 'x-text') {
    const tag = reviewView.match(new RegExp('<[^<>]*' + marker + '[^<]*?\\s' + attribute + '="([^"]*)"'))?.[1];
    assert.ok(tag, 'Missing review binding ' + marker + ' ' + attribute);
    return vm.runInNewContext('with (builder) { ' + tag + ' }', {builder});
}

test('product subtotal shows quantity × actual merchandise tier, not an all-in or shipping unit', () => {
    const tiers = [{min:1, max:49, unit:3}, {min:50, max:null, unit:.96}];
    const b = build({currency:'USD', price_tiers:tiers, price_table:{headers:['Quantity','Product price'], highlight_column:1, price_tiers:tiers, rows:[['1–49','3'],['50+','0.96']]}, shipping_methods:[{id:'delivery',charge_type:'fixed_order',price_delta:.61}]});
    b.orderQuantity = 50;
    assert.equal(reviewBinding(b, 'data-review-product-factors', 'x-show'), true);
    assert.equal(reviewBinding(b, 'data-review-product-factors'), '50 pcs × $0.96');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$48.00');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), '$0.61');
    assert.equal(reviewBinding(b, 'data-review-amount="total"'), '$48.61');
    b.orderQuantity = 1;
    assert.equal(reviewBinding(b, 'data-review-product-factors'), '1 pc × $3.00');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$3.00');
    b.orderQuantity = 0;
    assert.equal(reviewBinding(b, 'data-review-product-factors', 'x-show'), false);
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$0.00');
});

test('subtotal uses the shared muted secondary calculation with only the amount in the right column', () => {
    // Keep the shopper's requested layout when the number of pieces changes;
    // on narrow screens the flex row's min-width:0 left label can wrap.
    assert.match(reviewView, /<span>Product subtotal\s*<small data-review-product-factors[^>]*>[\s\S]*?<\/small>[\s\S]*?<\/span>\s*<strong data-review-amount="product"/);
    const b = build({currency:'USD',base_price:4.57});
    b.orderQuantity = 3;
    assert.equal(reviewBinding(b, 'data-review-product-factors'), '3 pcs × $4.57');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$13.71');
});

test('unavailable or mixed scope never displays a fabricated per-piece subtotal', () => {
    const b = build({main_price_scoped:true, size_groups:[{id:'adult', sizes:[{code:'s'}, {code:'l'}, {code:'x'}]}],
        size_price_tables:[{key:'s', scope_type:'size', match_token:'s'}, {key:'l',scope_type:'size',match_token:'l'}]});
    for (const quantities of [{'adult:s':5, 'adult:l':5}, {'adult:x':10}]) {
        b.quantities = quantities;
        assert.equal(reviewBinding(b, 'data-review-product-factors', 'x-show'), false);
        assert.equal(reviewBinding(b, 'data-review-amount="product"'), '—');
        assert.equal(reviewBinding(b, 'data-review-amount="unit"'), '—');
    }
});


test('merchant half-cent amounts agree with server monetary rounding and the rendered subtotal', () => {
    // PriceTableUnitPrice::priceInRow rounds in PHP to two places before multiplication.
    // 10.075 is also a binary-floating half-cent edge case in JS.
    const tiers = [{min:1, max:null, unit:10.075}];
    const table = {headers:['Quantity','Product price','Duty'], highlight_column:1, price_tiers:tiers, rows:[['1+','10.075','3.4']]};
    const b = build({currency:'USD', price_table:table, price_tiers:tiers});
    b.orderQuantity = 2;
    assert.equal(b.parseUnitPriceCell('10.075'), 10.08);
    assert.equal(b.priceTableCellOffer('10.075', 1, 0, table).label, '10.08');
    assert.equal(b.priceTableCellOffer('3.4', 2, 0, table).label, '3.40');
    assert.equal(b.tierPrice(), 10.08);
    assert.equal(reviewBinding(b, 'data-review-amount="unit"'), '$10.08');
    assert.equal(reviewBinding(b, 'data-review-product-factors'), '2 pcs × $10.08');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$20.16');
    for (const invalid of ['Quote only', '15%', '-1.00', '$-1.00', '']) {
        assert.equal(b.parseUnitPriceCell(invalid), null);
    }
});


test('shipping matches the selected product quantity tier and method, with count and rate on a secondary line', () => {
    const tiers = [{min:1,max:49,unit:0.99}, {min:50,max:null,unit:0.96}];
    const table = {headers:['Quantity','Product price','Normal shipping','Urgent shipping','Remote area surcharge'], highlight_column:1,
        price_tiers:tiers, rows:[['1-49','0.99','0.85','1.60','0.54'],['50+','0.96','0.61','1.49','0.27']]};
    const b = build({currency:'USD', price_table:table, price_tiers:tiers,
        size_groups:[{id:'sizes',sizes:[{code:'s'},{code:'m'}]}],
        shipping_methods:[{id:'normal',label:'Normal shipping',charge_type:'price_table'}, {id:'urgent',label:'Urgent shipping',charge_type:'price_table',extra_charge_per_piece:0.25}]});
    b.quantities={'sizes:s':25, 'sizes:m':25};
    b.shippingMethod='normal';
    assert.equal(reviewBinding(b, 'data-review-shipping-factors', 'x-show'), true);
    assert.equal(reviewBinding(b, 'data-review-shipping-factors'), '50 pcs × $0.61');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), '$30.50');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$48.00');
    assert.equal(reviewBinding(b, 'data-review-amount="total"'), '$78.50');
    b.shippingMethod='urgent';
    assert.equal(reviewBinding(b, 'data-review-shipping-factors'), '50 pcs × $1.49');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), '$74.50');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping-extra"'), '$12.50');
    assert.equal(reviewBinding(b, 'data-review-amount="total"'), '$135.00');
    b.quantities['sizes:m']=24;
    assert.equal(reviewBinding(b, 'data-review-shipping-factors'), '49 pcs × $1.60');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), '$78.40');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping-extra"'), '$12.25');
    assert.equal(reviewBinding(b, 'data-review-amount="product"'), '$48.51');
    assert.equal(reviewBinding(b, 'data-review-amount="total"'), '$139.16');
    // The actual summary label uses the same small secondary calculation as option charges.
    assert.match(reviewView, /<span>Shipping\s*<small data-review-shipping-factors[^>]*>[\s\S]*?<\/small>[\s\S]*?<\/span>\s*<strong data-review-amount="shipping"/);
});

test('known zero, unknown quote, and zero quantity never imply a fabricated shipping amount', () => {
    const tiers=[{min:1,max:null,unit:6}];
    const table={headers:['Quantity','Product price','Normal shipping'],highlight_column:1,price_tiers:tiers,rows:[['1+','6','Free']]};
    const b=build({price_table:table,price_tiers:tiers,shipping_methods:[{id:'normal',label:'Normal shipping',charge_type:'price_table'},{id:'urgent',label:'Urgent shipping',charge_type:'price_table'},{id:'quote',label:'Quote only',is_quote_based:true,charge_type:'price_table'}]});
    b.orderQuantity=4;b.shippingMethod='normal';
    assert.equal(reviewBinding(b, 'data-review-shipping-factors'), '4 pcs × $0.00');
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), '$0.00');
    for (const method of ['urgent', 'quote']) {
        b.shippingMethod=method;
        assert.equal(reviewBinding(b, 'data-review-shipping-factors', 'x-show'), false);
        assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), 'At checkout');
    }
    b.orderQuantity=0;b.shippingMethod='normal';
    assert.equal(reviewBinding(b, 'data-review-shipping-factors', 'x-show'), false);
    assert.equal(cents(b.shippingEstimatedAmount()), 0);
    assert.equal(reviewBinding(b, 'data-review-amount="shipping"'), 'At checkout');
});


test('fixed-order and included free shipping remain amounts, not per-piece estimates', () => {
    for (const method of [{id:'fixed',charge_type:'fixed_order',price_delta:0}, {id:'included',charge_type:'included',price_delta:0},
        {id:'fixed-paid',charge_type:'fixed_order',price_delta:8}]) {
        const b=build({shipping_methods:[method]});
        b.orderQuantity=4;b.shippingMethod=method.id;
        assert.equal(reviewBinding(b,'data-review-shipping-factors','x-show'), false);
        assert.equal(reviewBinding(b,'data-review-amount="shipping"'), method.price_delta ? '$8.00' : '$0.00');
    }
});

test('native GBP uses unchanged authored rates and pounds in the real review card', () => {
    const tiers=[{min:1,max:null,unit:6}];
    const table={headers:['Quantity','Product price','Normal shipping'],highlight_column:1,price_tiers:tiers,rows:[['1+','$6.00','$0.45']]};
    const b=build({currency:'GBP',currency_symbol:'£',price_table:table,price_tiers:tiers,shipping_methods:[{id:'normal',label:'Normal shipping',charge_type:'price_table'}]});
    b.orderQuantity=4;b.shippingMethod='normal';
    assert.equal(b.priceTableCellOffer('$6.00',1,0,table).label,'£6.00');
    assert.equal(reviewBinding(b,'data-review-amount="product"'),'£24.00');
    assert.equal(reviewBinding(b,'data-review-shipping-factors'),'4 pcs × £0.45');
    assert.equal(reviewBinding(b,'data-review-amount="total"'),'£25.80');
});

test('independent GBP and USD local extras with opposite zero values match actual cart fixture totals', () => {
    for (const [currency,symbol,unit,fabric,print,size,production,shippingRate,shippingExtra,sample,productTotal,grand] of [
        ['GBP','£',10,0,4,1.50,0,1,.50,.50,49,55],
        ['USD','$',20,3,0,2.50,.75,2,.40,1.20,100.70,113.30],
    ]) {
        const tiers=[{min:1,max:null,unit}];
        const b=build({currency,currency_symbol:symbol, base_price:unit,price_tiers:tiers,
            price_table:{headers:['Quantity','Product price','Regular shipping'],rows:[['1+',String(unit),String(shippingRate)]],highlight_column:1,price_tiers:tiers},
            option_groups:[
                {id:'fabric',label:'Fabric',type:'buttons',values:[{id:'mesh',label:'Mesh',price_delta:fabric,charge_type:'per_unit'}]},
                {id:'print',label:'Print',type:'checkbox',values:[{id:'logo',label:'Logo',price_delta:print,charge_type:'fixed_order'}]},
            ],
            size_groups:[{id:'adult',label:'Adult',sizes:[{code:'s',label:'S',price_delta:0},{code:'m',label:'M',price_delta:size}]}],
            sample:{available:true,charge:sample},
            production_speeds:[{id:'std',minimum_quantity:1,price_delta:production}],
            shipping_methods:[{id:'regular',label:'Regular shipping',charge_type:'price_table',extra_charge_per_piece:shippingExtra}],
        });
        b.quantities={'adult:s':1,'adult:m':3}; b.selections={fabric:'mesh'}; b.multiSelections={print:['logo']}; b.sampleRequested=true;
        assert.equal(cents(b.productPriceAmount()),cents(productTotal));
        assert.equal(cents(b.productionExtraChargeAmount()),cents(production*4));
        assert.equal(cents(b.shippingCombinedAmount()),cents((shippingRate+shippingExtra)*4));
        assert.equal(cents(b.estimatedOrderTotal()),cents(grand));
        assert.equal(b.money(grand),symbol+grand.toFixed(2));
    }
});
