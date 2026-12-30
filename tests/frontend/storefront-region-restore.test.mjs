import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const window = {};
vm.runInNewContext(fs.readFileSync(new URL('../../public/js/storefront-region-restore.js', import.meta.url), 'utf8'), { window });
const { snapshot, applyState } = window.npRegionRestore;

test('snapshot keeps selections and chosen files', () => {
    const form = { querySelectorAll: () => [{ name: 'artwork_files[]', files: [{ name: 'logo.png' }] }, { name: 'empty', files: [] }] };
    const saved = snapshot({ selections: { fabric: 'mesh' }, quantities: { 'adult:M': 4 } }, form);

    assert.equal(saved.state.selections.fabric, 'mesh');
    assert.equal(saved.state.quantities['adult:M'], 4);
    assert.equal(saved.files.length, 1);
    assert.equal(saved.files[0].name, 'artwork_files[]');
});

test('restore replays selections through the builder rules', () => {
    let replayed;
    const component = { restoreInitialState: (initial) => { replayed = initial; }, syncRosterRows() {}, sync() {} };
    applyState(component, { selections: { fabric: 'mesh' }, orderQuantity: 6, artworkMode: 'help' });

    assert.equal(replayed.selections.fabric, 'mesh');
    assert.equal(replayed.order_quantity, 6);
    assert.equal(component.artworkMode, 'help');
});
