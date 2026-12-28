import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const source = fs.readFileSync(new URL('../../resources/js/nav-mobile.js', import.meta.url), 'utf8');

function drawerFixture() {
    const rootClasses = new Set();
    const pendingClose = [];
    const emitter = props => {
        const listeners = new Map();
        return {
            addEventListener(type, handler) {
                const list = listeners.get(type) || [];
                list.push(handler); listeners.set(type, list);
            },
            emit(type, event = {}) {
                for (const handler of listeners.get(type) || []) handler(event);
            },
            closest: () => null,
            ...props,
        };
    };
    const toggle = emitter({ isConnected: true, setAttribute(name, value) { this[name] = value; }, focus() { this.focused = true; } });
    const body = { scrollTop: 0 };
    const closer = emitter({ focus() {} });
    const panel = { dataset: { drawerPanel: 'root' }, hidden: false };
    const dialog = emitter({
        open: false, dataset: {},
        querySelector(selector) { return selector === '.nph-drawer__body' ? body : selector === '[data-np-drawer-close]' ? closer : null; },
        querySelectorAll(selector) { return selector === '[data-drawer-panel]' ? [panel] : []; },
        showModal() { this.open = true; },
        close() { this.open = false; pendingClose.push(() => this.emit('close')); },
        getBoundingClientRect() { return { left: 0, right: 330, top: 0, bottom: 700 }; },
    });
    const document = emitter({
        readyState: 'complete',
        querySelector(selector) { return selector === 'dialog[data-np-drawer]' ? dialog : toggle; },
        dispatchEvent(event) { this.emit(event.type, event); },
        documentElement: { classList: { add(k) { rootClasses.add(k); }, remove(k) { rootClasses.delete(k); } } },
    });
    const media = emitter({ matches: true });
    const window = emitter({ matchMedia: () => media });
    vm.runInNewContext(source, { document, window, CustomEvent: class { constructor(type, options) { this.type = type; this.detail = options.detail; } } });
    const scrim = () => ({
        target: dialog, clientX: 386, clientY: 320,
        preventDefault() { this.prevented = true; }, stopPropagation() { this.stopped = true; },
    });
    return {
        dialog, toggle, closer, body, scrim,
        open() { toggle.emit('click'); },
        locked: () => rootClasses.has('nph-drawer-open'),
        flushClose() { pendingClose.splice(0).forEach(fn => fn()); },
    };
}

test('scrim dismissal consumes the click before closing; pointerup alone never exposes the background', () => {
    const f = drawerFixture();
    f.open();
    f.dialog.emit('pointerdown', f.scrim());
    f.dialog.emit('pointerup', f.scrim());
    assert.equal(f.dialog.open, true);
    assert.equal(f.locked(), true);
    const click = f.scrim();
    f.dialog.emit('click', click);
    assert.equal(click.prevented, true);
    assert.equal(click.stopped, true);
    assert.equal(f.dialog.open, false);
    assert.equal(f.locked(), false);
    assert.equal(f.toggle['aria-expanded'], 'false');
    assert.equal(f.toggle.focused, true);
});

test('swipe from inside and cancelled scrim gesture do not dismiss the drawer', () => {
    const f = drawerFixture(); f.open();
    f.dialog.emit('pointerdown', { ...f.scrim(), clientX: 100 });
    f.dialog.emit('pointerup', f.scrim());
    f.dialog.emit('click', f.scrim());
    assert.equal(f.dialog.open, true);
    f.dialog.emit('pointerdown', f.scrim());
    f.dialog.emit('pointercancel');
    f.dialog.emit('pointerup', f.scrim());
    f.dialog.emit('click', f.scrim());
    assert.equal(f.dialog.open, true);
    assert.equal(f.locked(), true);
});

test('rapid reopen is not unlocked by an older close event, and Escape cleans up immediately', () => {
    const f = drawerFixture(); f.open();
    f.closer.emit('click'); f.open(); f.flushClose();
    assert.equal(f.dialog.open, true);
    assert.equal(f.locked(), true);
    assert.equal(f.toggle['aria-expanded'], 'true');
    const cancel = { preventDefault() { this.prevented = true; } };
    f.dialog.emit('cancel', cancel);
    assert.equal(cancel.prevented, true);
    assert.equal(f.dialog.open, false);
    assert.equal(f.locked(), false);
    assert.equal(f.toggle['aria-expanded'], 'false');
});
