import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import postcss from 'postcss';

const read = (path) => fs.readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const controller = read('resources/js/nav-header.js');
const actions = ['account', 'wishlist', 'cart'];

test('each action owns its popup, without a menu-row positioning offset', () => {
    const row = read('resources/views/components/storefront/menu/main-row.blade.php');
    const wraps = row.split('<div class="np-head-action-wrap').slice(1);
    assert.equal(wraps.length, actions.length);
    for (const id of actions) {
        const wrap = wraps.find(content => content.includes('data-header-action="' + id + '"'));
        assert.ok(wrap, id + ' has its own wrapper');
        const panel = id === 'account' ? wrap : read('resources/views/components/storefront/menu/' + id + '-preview.blade.php');
        if (id !== 'account') assert.ok(wrap.includes("menu." + id + "-preview'"));
        assert.ok(wrap.includes('aria-controls="nav-' + id + '-popover"'));
        assert.ok(panel.includes('id="nav-' + id + '-popover"'));
        assert.ok(panel.includes('data-header-panel="' + id + '"'));
    }
    const css = postcss.parse(read('resources/css/nav-header.css'));
    const values = (selector, prop) => {
        const result = [];
        css.walkRules(rule => {
            if (rule.selectors.includes(selector)) rule.walkDecls(prop, decl => result.push(decl.value));
        });
        return result;
    };
    const wrapPositions = values('.np-header-chrome .np-head-action-wrap', 'position');
    assert.ok(wrapPositions.includes('relative') && !wrapPositions.includes('static'));
    const tops = values('.np-header-chrome .np-head-panel', 'top');
    assert.ok(tops.length > 0);
    for (const top of tops) {
        const gap = top.match(/^calc\(100%\s*\+\s*(\d+(?:\.\d+)?)px\)$/)?.[1];
        assert.ok(top === '100%' || (gap !== undefined && Number(gap) <= 12), 'popup should start below the trigger, not the menu: ' + top);
    }
});

function element(extra = {}) {
    const events = new Map();
    return {
        addEventListener(name, fn) { if (!events.has(name)) events.set(name, []); events.get(name).push(fn); },
        dispatchEvent(event) { for (const fn of events.get(event.type) || []) fn(event); },
        contains(node) { return node === this; },
        ...extra,
    };
}
function fixture(searchInput = null) {
    const observed = new Set();
    let notifySize;
    const frames = [], panels = new Map(), controls = [];
    const doc = element({documentElement: {clientWidth: 1200}});
    const media = element({matches: false});
    const win = element({innerHeight: 720, matchMedia: () => media});
    for (const [i, id] of actions.entries()) {
        const attributes = {'aria-controls': 'nav-' + id + '-popover', 'aria-expanded': 'false'};
        const props = new Map();
        panels.set(attributes['aria-controls'], element({
            hidden: true, width: 280, top: 79,
            style: {setProperty: (k, v) => props.set(k, v)}, props,
            getBoundingClientRect() { return {width: this.width, top: this.top}; },
        }));
        controls.push(element({
            id, right: 1040 + 60 * i,
            getBoundingClientRect() { return {right: this.right}; },
            getAttribute: k => attributes[k], setAttribute: (k, v) => { attributes[k] = v; },
            click() { this.dispatchEvent({type:'click', button:0, preventDefault() {}}); },
            focus() { doc.activeElement = this; },
        }));
    }
    const row = element({dataset: {}, querySelectorAll: () => controls, querySelector: () => searchInput ? element({querySelector: () => searchInput}) : null});
    doc.querySelectorAll = () => [row];
    doc.getElementById = id => panels.get(id);
    vm.runInNewContext(controller, {document: doc, window: win,
        ResizeObserver: class {
            constructor(fn) { notifySize = fn; }
            observe(el) { observed.add(el); }
            unobserve(el) { observed.delete(el); }
        },
        requestAnimationFrame(fn) { frames.push(fn); return frames.length; },
        CustomEvent: class {constructor(type, opts) {this.type = type; this.detail = opts.detail;}},
    });
    const panelFor = action => panels.get(action.getAttribute('aria-controls'));
    const leftOf = action => action.right - panelFor(action).width + parseFloat(panelFor(action).props.get('--np-head-panel-shift'));
    return {doc, win, media, controls, panelFor, leftOf, observed, notifySize, flush: () => frames.splice(0).forEach(fn => fn())};
}

test('switching icons moves the open preview to its own trigger and Escape restores that icon', () => {
    const h = fixture();
    for (const action of h.controls) {
        action.click();
        for (const other of h.controls) {
            assert.equal(h.panelFor(other).hidden, other !== action);
            assert.equal(other.getAttribute('aria-expanded'), String(other === action));
        }
        assert.equal(h.leftOf(action) + h.panelFor(action).width, action.right);
    }
    h.doc.dispatchEvent({type:'keydown', key:'Escape', preventDefault() {}});
    assert.equal(h.doc.activeElement, h.controls[2]);
    assert.ok(h.controls.every(action => h.panelFor(action).hidden));
});

test('a narrow or resized viewport clamps to both edges and recomputes available height on scroll', () => {
    const h = fixture();
    h.doc.documentElement.clientWidth = 320;
    const action = h.controls[0], panel = h.panelFor(action);
    action.right = 246;
    action.click();
    assert.equal(h.leftOf(action), 12);
    action.right = 319;
    h.win.dispatchEvent({type:'resize'}); h.flush();
    assert.equal(h.leftOf(action) + panel.width, 308);
    h.win.innerHeight = 300; panel.top = 93;
    h.win.dispatchEvent({type:'scroll'}); h.flush();
    assert.equal(panel.props.get('--np-head-panel-room'), '195px');
    action.right = 292; h.win.dispatchEvent({type:'resize'}); h.flush();
    assert.equal(h.leftOf(action) + panel.width, action.right);
});

test('header popovers shrink to their content and remain bounded on small screens', () => {
    const css = postcss.parse(read('resources/css/nav-header.css'));
    const declarations = {};
    css.walkRules(rule => {
        if (rule.selectors.includes('.np-header-chrome .np-head-panel')) {
            rule.walkDecls(decl => { declarations[decl.prop] = decl.value; });
        }
    });
    assert.equal(declarations.width, 'max-content');
    assert.match(declarations['max-width'], /100vw\s*-\s*24px/);
});

test('growing or shrinking an open preview recomputes its anchor without a window resize', () => {
    const h = fixture();
    h.doc.documentElement.clientWidth = 320;
    const action = h.controls[1], panel = h.panelFor(action);
    action.right = 230;
    panel.width = 148;
    action.click();
    assert.ok(h.observed.has(panel));
    assert.equal(h.leftOf(action), 82);
    panel.width = 296; // populated asynchronously
    h.notifySize(); h.flush();
    assert.equal(h.leftOf(action), 12);
    panel.width = 148; // empty again
    h.notifySize(); h.flush();
    assert.equal(h.leftOf(action), 82);
    action.click();
    assert.ok(!h.observed.has(panel));
    assert.ok(!h.observed.has(action));
});

test('admin-authored desktop and compact search captions survive responsive changes', () => {
    const input = {placeholder: 'Find custom uniforms', dataset: {mobilePlaceholder: 'Find a kit'}};
    const {media} = fixture(input);
    assert.equal(input.placeholder, 'Find custom uniforms');
    media.matches = true;
    media.dispatchEvent({type:'change'});
    assert.equal(input.placeholder, 'Find a kit');
    media.matches = false;
    media.dispatchEvent({type:'change'});
    assert.equal(input.placeholder, 'Find custom uniforms');
});
