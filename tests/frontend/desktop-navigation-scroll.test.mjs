import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const src = fs.readFileSync(new URL('../../resources/js/nav-sticky.js', import.meta.url), 'utf8')
    .replace('export function setupSmartStorefrontHeader()', 'function setupSmartStorefrontHeader()');

function headerAt(desktop) {
    const names = new Set(), events = {}, frames = new Map();
    let timer = 0, menuOpen = false, mediaChange;
    const media = { matches:desktop, addEventListener: (_, fn) => { mediaChange = fn; } };
    const win = {scrollY:0, matchMedia: () => media};
    const header = { dataset:{}, getBoundingClientRect: () => ({height:100}), classList: {
        contains: k => names.has(k), toggle: (k, value) => value ? names.add(k) : names.delete(k),
    }, contains: () => false, querySelector: () => menuOpen ? {} : null, addEventListener() {} };
    const doc = { querySelector: () => header, documentElement: {clientWidth: desktop ? 1440 : 390, style: {setProperty() {}}}, addEventListener() {} };
    vm.runInNewContext(src+'\nsetupSmartStorefrontHeader();', {
        window: win, document: doc, addEventListener(k, fn) { (events[k] ||= []).push(fn); },
        requestAnimationFrame(fn) { frames.set(++timer, fn); return timer; }, cancelAnimationFrame(id) { frames.delete(id); },
    });
    const flush = () => { while (frames.size) { const pending = [...frames.values()]; frames.clear(); pending.forEach(f => f()); } };
    return { scroll(y) { win.scrollY=y; events.scroll.forEach(fn=>fn()); flush(); },
        resize(width) { doc.documentElement.clientWidth=width; events.resize.forEach(fn=>fn()); flush(); },
        compact: () => names.has('is-compact'), open() {menuOpen = true;},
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
