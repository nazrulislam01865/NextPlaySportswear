import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = file => readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const form = read('resources/views/admin/direct-invoices/form.blade.php');
const select = read('resources/views/components/admin/searchable-select.blade.php');
const shared = read('public/js/nextplay-admin-searchable-select.js');
const editor = read('public/js/admin-direct-invoices.js');

test('all invoice pickers opt into one shared remote searchable dropdown', () => {
    const fields = ['customers', 'catalog', 'countries', 'currencies'];
    for (const field of fields) {
        assert.equal(form.split(`:remote-url="route('admin.direct-invoices.${field}')"`).length - 1, 1);
    }
    assert.doesNotMatch(form, /invoice-customer-search|invoice-product-search|invoice-customer-results|invoice-product-results/);
    assert.doesNotMatch(form, /CountryCatalog::all|@foreach\(\$currencies/);
    assert.match(form, /<option value="">Enter customer manually<\/option>/);
    assert.match(form, /name="due_date"[^>]+required/);
    assert.match(form, /x-bind:data-np-select-value="row\.product_id"/);
    assert.match(form, /x-bind:data-np-select-value="country"/);
    assert.match(form, /x-bind:data-np-select-value="currency"/);
});

test('remote behavior remains opt-in and avoids eager or per-keystroke requests', () => {
    assert.match(select, /'remoteUrl' => null/);
    assert.match(select, /'remoteMin' => 2/);
    assert.match(select, /'remoteDelay' => 350/);
    assert.match(shared, /if \(term\.length < remoteMin\)/);
    assert.match(shared, /if \(term === lastTerm\) return/);
    assert.match(shared, /clearTimeout\(remoteTimer\)/);
    assert.match(shared, /remoteController\?\.abort\(\)/);
    assert.match(shared, /controller\.signal\.aborted \|\| remoteController !== controller/);
    assert.match(shared, /payload\.results\.slice\(0,20\)/);
    assert.match(shared, /candidate\.origin === location\.origin/);
    assert.match(shared, /new CustomEvent\('np-admin-select-picked'/);
    assert.match(shared, /form\?\.removeEventListener\('reset', onReset\)/);
    assert.match(shared, /instance\.dispose\?\.\(\)/);
    assert.doesNotMatch(editor, /function lookup\(|async.*fetch\(/);
});


test('indexed validation errors stay with their original row and specification after edits', () => {
    const window = {};
    vm.runInNewContext(editor, { window, Intl });
    const data = window.directInvoiceEditor({
        items: [
            { source_type: 'custom', validation_index: 0, specifications: [
                { label: 'First', value: '', validation_index: 0 },
                { label: 'Second', value: '', validation_index: 1 },
            ] },
            { source_type: 'custom', validation_index: 1 },
        ],
    }, { errors: {
        'items.0.quantity': ['First quantity invalid'],
        'items.1.quantity': ['Second quantity invalid'],
        'items.0.specifications.0.value': ['First spec invalid'],
        'items.0.specifications.1.value': ['Second spec invalid'],
    }});
    data.init();
    assert.equal(data.fieldError('items.0.quantity'), 'First quantity invalid');
    assert.equal(data.fieldError('items.0.specifications.0.value'), 'First spec invalid');
    data.removeSpec(data.rows[0], 0);
    assert.equal(data.fieldError('items.0.specifications.0.value'), 'Second spec invalid');
    data.addSpec(data.rows[0]);
    assert.equal(data.fieldError('items.0.specifications.1.value'), '');
    data.removeRow(0);
    assert.equal(data.fieldError('items.0.quantity'), 'Second quantity invalid');
    data.addRow('custom');
    assert.equal(data.fieldError('items.1.quantity'), '');
});
