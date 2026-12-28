import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const src = fs.readFileSync(new URL('../../resources/js/nav-sticky.js', import.meta.url), 'utf8')
    .replace('export function setupSmartStorefrontHeader()', 'function setupSmartStorefrontHeader()');

function headerAt(desktop) {
    const names = new Set(), events = {}, frames = new Map();
    let timer = 0, menuOpen = false, tapFocus = false, mediaChange;
    const properties = new Map(), headerEvents = {}, docEvents = {};
    const reserve = {hidden:true, style:{blockSize:''}, setAttribute(){}};
    const media = { matches:desktop, addEventListener: (_, fn) => { mediaChange = fn; } };
    const win = {scrollY:0, matchMedia: () => media};
    const header = { dataset:{}, after(el){assert.equal(el,reserve);}, style:{setProperty:(k,v)=>properties.set(k,v), removeProperty:k=>properties.delete(k)}, getBoundingClientRect: () => ({height:names.has('is-compact') ? 60 : 140}), classList: {
        contains: k => names.has(k), toggle: (k, value) => value ? names.add(k) : names.delete(k),
    }, contains: () => tapFocus, querySelector: selector => selector === '[data-nph-nav]' ? null : menuOpen ? {} : null, addEventListener(k, fn) { headerEvents[k] = fn; } };
    const doc = { createElement: () => reserve, querySelector: () => header, documentElement: {clientWidth: desktop ? 1440 : 390, style: {setProperty() {}}}, addEventListener(k,fn) { docEvents[k] = fn; } };
    vm.runInNewContext(src+'\nsetupSmartStorefrontHeader();', {
        window: win, document: doc, addEventListener(k, fn) { (events[k] ||= []).push(fn); },
        requestAnimationFrame(fn) { frames.set(++timer, fn); return timer; }, cancelAnimationFrame(id) { frames.delete(id); },
    });
    const flush = () => { while (frames.size) { const pending = [...frames.values()]; frames.clear(); pending.forEach(f => f()); } };
    return { scroll(y) { win.scrollY=y; events.scroll.forEach(fn=>fn()); flush(); },
        resize(width) { doc.documentElement.clientWidth=width; events.resize.forEach(fn=>fn()); flush(); },
        compact: () => names.has('is-compact'), open() {menuOpen = true;}, close() {menuOpen = false;},
        reserve: () => reserve.hidden ? undefined : reserve.style.blockSize,
        tapFocus() {tapFocus = true;},
        surface() {docEvents['np:header-surface']?.({detail:{surface:'drawer'}});},
        drawerFocus() {headerEvents.focusin?.({target:{matches:()=>true,closest:()=>({})}});},
        keyboardFocus() {headerEvents.focusin?.({target:{matches:()=>true,closest:()=>null}});},
        desktop() {media.matches=true; mediaChange?.(); flush();} };
}
test('desktop menu stays visible when scrolling down, with or without an open panel', () => {
    const h=headerAt(true); h.scroll(400); assert.equal(h.compact(),false);
    h.open(); h.scroll(900); assert.equal(h.compact(),false);
});
test('mobile compact behavior remains, but resizing to desktop restores the full menu', () => {
    const h=headerAt(false); h.scroll(400); assert.equal(h.compact(),true);
    h.scroll(150); assert.equal(h.compact(),false); h.scroll(800); assert.equal(h.compact(),true);
    h.desktop(); assert.equal(h.compact(),false);
});

test('mobile height-only resize leaves a scrolling header compact, width change remeasures it', () => {
    const h = headerAt(false);
    h.scroll(450);
    h.resize(390);
    assert.equal(h.compact(), true);
    h.resize(740);
    assert.equal(h.compact(), false);
});

test('compact header keeps its expanded in-flow space and ignores small direction reversals', () => {
    const h=headerAt(false);
    h.scroll(400); assert.equal(h.compact(),true); assert.equal(h.reserve(),'80px');
    for (const y of [395, 402, 394, 398, 407, 401, 395, 410]) {
        h.scroll(y); assert.equal(h.compact(),true); assert.equal(h.reserve(),'80px');
    }
    h.scroll(384); assert.equal(h.compact(),false); assert.equal(h.reserve(),undefined);
    for (const y of [391, 382, 386, 397, 386, 390]) { h.scroll(y); assert.equal(h.compact(),false); }
    h.scroll(420); assert.equal(h.compact(),true);
    h.scroll(76); assert.equal(h.compact(),false); assert.equal(h.reserve(),undefined);
});
test('drawer focus and open surface preserve compact state; tap focus after closing does not block scroll', () => {
    const h=headerAt(false);
    h.scroll(450); assert.equal(h.compact(),true);
    h.tapFocus(); h.surface(); h.open(); h.drawerFocus();
    h.scroll(390); assert.equal(h.compact(),true); assert.equal(h.reserve(),'80px');
    h.close(); h.drawerFocus(); h.scroll(340); assert.equal(h.compact(),false);
    h.scroll(480); assert.equal(h.compact(),true);
    h.keyboardFocus(); assert.equal(h.compact(),false);
});
