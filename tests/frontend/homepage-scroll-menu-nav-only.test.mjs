import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const root = new URL('../../', import.meta.url);
const src = fs.readFileSync(new URL('resources/js/nav-sticky.js', root), 'utf8')
    .replace('export function setupSmartStorefrontHeader()', 'function setupSmartStorefrontHeader()');
const css = fs.readFileSync(new URL('resources/css/storefront.css', root), 'utf8');

function desktopHeader() {
    const names = new Set(), events = {}, docEvents = {}, frames = new Map();
    let timer = 0, menuOpen = false;
    const reserve = {hidden:true, style:{blockSize:''}, setAttribute(){}};
    const navRow = {offsetTop:104};
    const media = {matches:true, addEventListener(){}};
    const win = {scrollY:0, matchMedia: () => media};
    const header = {
        dataset:{}, after(){}, children:[], style:{setProperty(){}, removeProperty(){}},
        getBoundingClientRect: () => ({height:140}),
        classList:{contains:k => names.has(k), toggle:(k, v) => v ? names.add(k) : names.delete(k)},
        contains: () => false,
        querySelector: s => s === '[data-nph-nav]' ? navRow : menuOpen ? {} : null,
        addEventListener(){},
    };
    const doc = {createElement: () => reserve, querySelector: () => header,
        documentElement:{clientWidth:1440, style:{setProperty(){}}}, addEventListener(k, fn) { docEvents[k] = fn; }};
    vm.runInNewContext(src + '\nsetupSmartStorefrontHeader();', {
        window: win, document: doc, addEventListener(k, fn) { (events[k] ||= []).push(fn); },
        requestAnimationFrame(fn) { frames.set(++timer, fn); return timer; },
    });
    const flush = () => { const f = [...frames.values()]; frames.clear(); f.forEach(fn => fn()); };
    return {
        scroll(y) { win.scrollY = y; events.scroll.forEach(fn => fn()); flush(); },
        navOnly: () => names.has('is-nav-only'),
        announce(surface) { if (surface === 'menu') menuOpen = true; docEvents['np:header-surface']({detail:{surface}}); },
        closeMenu() { menuOpen = false; },
        openOther() { menuOpen = true; },
    };
}

test('opening a desktop mega menu keeps the nav-only header (NPQA-0007)', () => {
    const h = desktopHeader();
    h.scroll(600); h.scroll(1500);
    assert.equal(h.navOnly(), true);
    h.announce('menu');
    assert.equal(h.navOnly(), true);
});

test('small desktop scroll reversals leave the header and dependent Price Summary settled', () => {
    const h = desktopHeader();
    h.scroll(1200);
    assert.equal(h.navOnly(), true);
    for (const y of [1192, 1164, 1184, 1200, 1153, 1183, 1200]) {
        h.scroll(y);
        assert.equal(h.navOnly(), true);
    }
    // Slow, intentional scrolling still counts, even in single-pixel deltas.
    for (let y = 1199; y >= 1120; y--) h.scroll(y);
    assert.equal(h.navOnly(), false);
    for (const y of [1140, 1156, 1136, 1120, 1167]) {
        h.scroll(y);
        assert.equal(h.navOnly(), false);
    }
    for (let y = 1168; y <= 1200; y++) h.scroll(y);
    assert.equal(h.navOnly(), true);
    h.scroll(0);
    assert.equal(h.navOnly(), false);
});

test('menu open keeps nav-only header stable while scrolling further down', () => {
    const h = desktopHeader();
    h.scroll(600); h.scroll(1500);
    h.announce('menu');
    h.scroll(1700);
    assert.equal(h.navOnly(), true);
});

test('surfaces living in the hidden rows still reveal the full header', () => {
    for (const surface of ['actions', 'region', 'drawer', 'header-search']) {
        const h = desktopHeader();
        h.scroll(600); h.scroll(1500);
        assert.equal(h.navOnly(), true);
        h.openOther(); h.announce(surface);
        assert.equal(h.navOnly(), false, surface);
    }
});

test('page-level scrolling is native while slider tracks keep their own smooth scrolling', () => {
    assert.match(css, /@layer base \{\s*html \{\s*scroll-behavior: auto;/);
    assert.doesNotMatch(css, /html \{\s*scroll-behavior: smooth/);
    assert.match(css, /\.home-product-slider-viewport \{[^}]*scroll-behavior: smooth;/s);
});
