import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const js = fs.readFileSync(new URL('../../resources/js/storefront.js', import.meta.url), 'utf8');
const start = js.indexOf('const productRosterSettings =');
const end = js.indexOf('\n});', js.indexOf('window.productBuilder =', start)) + 4;
const sandbox = vm.createContext({window: {}, createProductSocialActions: () => ({initProductSocial() {}})});
vm.runInContext(js.slice(start, end), sandbox);
const sizes = [{id: 'adult', sizes: [{code: 'm', label: 'M'}, {code: 'l', label: 'L'}]}];

function make(opts) {
    const b = sandbox.window.productBuilder(opts);
    b.notifyCustomization = () => {};
    b.init();
    return b;
}

test('fresh plain, one-size and mixed-size products stay at zero until the first increment', () => {
    for (const min of [1, 5, 10, 12, 25]) {
        for (const [groups, key] of [[[], null], [[{id: 'one', sizes: [{code: 'os', label: 'Measurements'}]}], 'one:os'], [sizes, 'adult:l']]) {
            const b = make({minimum_quantity: min, maximum_quantity: 30, size_groups: groups});
            assert.equal(b.totalQuantity(), 0);
            assert.ok(b.validationIssue(), 'Untouched zero is not purchasable');
            b.stepQuantity(key, -1); assert.equal(b.totalQuantity(), 0);
            b.stepQuantity(key, 1); assert.equal(b.totalQuantity(), min);
            b.stepQuantity(key, 1); assert.equal(b.totalQuantity(), min + 1);
            b.stepQuantity(key, -1); assert.equal(b.totalQuantity(), min);
            b.stepQuantity(key, -1); assert.equal(b.totalQuantity(), 0);
            b.stepQuantity(key, 1); assert.equal(b.totalQuantity(), min);
            if (key === 'adult:l') assert.equal(b.quantities['adult:m'], 0);
        }
    }
});

test('after the first size, the minimum is an order minimum, not a per-size minimum', () => {
    const b = make({minimum_quantity: 25, maximum_quantity: 80, size_groups: sizes});
    b.stepQuantity('adult:l', 1);
    b.stepQuantity('adult:m', 1);
    assert.equal(b.quantities['adult:l'], 25);
    assert.equal(b.quantities['adult:m'], 1);
    b.changeQuantity('adult:l', 15);
    assert.match(b.validationIssue().message, /25/);
    b.changeQuantity('adult:m', 10);
    assert.equal(b.totalQuantity(), 25);
    assert.equal(b.validationIssue(), null);
    assert.deepEqual(JSON.parse(b.configurationJson).quantities, {'adult:m': 10, 'adult:l': 15});
});

test('saved cart allocations remain unchanged and unavailable stock never manufactures an order', () => {
    const edit = make({minimum_quantity: 25, maximum_quantity: 80, size_groups: sizes, initial_state: {quantities: {'adult:m': 9, 'adult:l': 19}}});
    assert.equal(edit.totalQuantity(), 28);
    edit.init(); assert.equal(edit.quantities['adult:l'], 19);
    const plainEdit = make({minimum_quantity: 12, maximum_quantity: 30, initial_state: {order_quantity: 18}});
    assert.equal(plainEdit.totalQuantity(), 18);
    plainEdit.setOrderQuantity(0); assert.equal(plainEdit.totalQuantity(), 0);
    plainEdit.setOrderQuantity(99); assert.equal(plainEdit.totalQuantity(), 30);
    for (const max of [0, 4]) {
        const b = make({minimum_quantity: 5, maximum_quantity: max, size_groups: sizes});
        b.stepQuantity('adult:l', 1);
        assert.equal(b.totalQuantity(), 0);
        assert.match(b.validationIssue().message, /stock/i);
    }
});


test('native desktop number spinners use the same MOQ steps without corrupting manually typed numbers', () => {
    const b=make({minimum_quantity:12, maximum_quantity:30, size_groups:sizes});
    const key='adult:l';
    const field={value:'1', dataset:{quantityBeforeInput:'0'}};
    const event={currentTarget:field};
    b.nativeQuantityInput(key, event);
    assert.equal(b.quantityValue(key),12); assert.equal(Number(field.value),12);
    field.dataset.quantityBeforeInput='12'; field.value='13';
    b.nativeQuantityInput(key,event);
    assert.equal(b.quantityValue(key),13);
    field.dataset.quantityBeforeInput='13'; field.value='12';
    b.nativeQuantityInput(key,event);
    field.dataset.quantityBeforeInput='12';field.value='11';
    b.nativeQuantityInput(key,event);
    assert.equal(b.quantityValue(key),0);
    field.value='4';field.dataset.quantityBeforeInput='0';
    b.nativeQuantityInput(key, {...event,inputType:'insertText'});
    assert.equal(b.quantityValue(key),0);assert.equal(field.value,'4');
    b.commitQuantity(key,field.value);
    assert.equal(b.quantityValue(key),4);
    // Pointer fallback for an engine emitting InputEvent for a step.
    field.value='5';field.dataset.quantityBeforeInput='4';field.dataset.quantitySpinPointer='1';
    b.nativeQuantityInput(key,{...event,inputType:'insertText'});
    assert.equal(b.quantityValue(key),5);
});
