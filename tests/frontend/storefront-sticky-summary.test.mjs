import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const script = fs.readFileSync(new URL('../../public/js/nextplay-sticky-summary.js', import.meta.url), 'utf8');

test('cart, checkout and quote summaries never jump from normal flow into sticky mode when the upper header hides', () => {
    let shown = 150;
    const handlers = {};
    const emitted = {};
    const disabled = new Map();
    const panels = [200, 790, 1000].map(height => ({
        getBoundingClientRect: () => ({height}),
        classList: {toggle: (name, value) => { assert.equal(name, 'np-summary-no-sticky'); disabled.set(height, value); }},
    }));
    const window = {innerHeight: 900, innerWidth: 1440, addEventListener: (name, fn) => { handlers[name] = fn; }};
    const document = {
        readyState: 'complete',
        querySelectorAll: () => panels,
        querySelector: () => ({getBoundingClientRect: () => ({height: 150})}),
        documentElement: {style: {
            getPropertyValue: () => shown,
            setProperty: (name, value) => { emitted[name] = value; },
        }},
    };
    vm.runInNewContext(script, {document,window,requestAnimationFrame: fn => { fn(); return 0; }});
    const status = () => [...disabled.values()];
    assert.deepEqual(status(), [false, true, true]);
    for (shown of [45, 150, 45]) {
        handlers['np:header-offset']();
        assert.deepEqual(status(), [false, true, true]);
        assert.equal(emitted['--np-summary-sticky-top'], shown + 14 + 'px');
    }
    window.innerWidth = 390;
    handlers.resize();
    assert.deepEqual(status(), [true, true, true]);
});
