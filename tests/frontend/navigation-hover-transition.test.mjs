import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import postcss from 'postcss';

const css = readFileSync(new URL('../../resources/css/nav-desktop.css', import.meta.url), 'utf8');
const ast = postcss.parse(css);

const MOTION = '(prefers-reduced-motion: no-preference)';
const LINKS = ['.nph-menu__title', '.nph-menu__group-label', '.nph-menu__links a', '.nph-menu__foot a', '.nph-menu__more', '.nph-menu__sport-heading a'];
const sel = rule => rule.selectors.map(s => s.trim());
const transitionDecls = () => {
    const out = [];
    ast.walkDecls('transition', decl => out.push(decl));
    return out;
};
const motionTransitions = () => transitionDecls().filter(d => d.parent.parent.type === 'atrule' && d.parent.parent.params.startsWith(MOTION));
const linkRule = () => motionTransitions().map(d => d.parent).find(r => sel(r).includes('.nph-menu__title'));
const triggerRule = () => motionTransitions().map(d => d.parent).find(r => sel(r).join() === '.nph-nav__trigger');
const props = decl => decl.value.split(/,(?![^(]*\))/).map(p => p.trim().split(/\s+/)[0]);

test('new transitions live only in the no-preference media; underline ones also need forced-colors: none', () => {
    assert.equal(motionTransitions().length, 2);
    assert.equal(triggerRule().parent.params, MOTION);
    assert.equal(linkRule().parent.params, `${MOTION} and (forced-colors: none)`);
});

test('only colour properties are transitioned, using the shared button tokens', () => {
    const allowed = new Set(['color', 'border-bottom-color', 'text-decoration-color']);
    for (const decl of motionTransitions()) {
        for (const p of props(decl)) assert.ok(allowed.has(p), `unexpected property ${p}`);
        assert.match(decl.value, /var\(--np-button-transition-duration, \.18s\)/);
        assert.match(decl.value, /var\(--np-button-transition-easing, ease\)/);
    }
    assert.deepEqual(props(triggerRule().nodes.find(n => n.prop === 'transition')), ['color', 'border-bottom-color']);
    assert.deepEqual(props(linkRule().nodes.find(n => n.prop === 'transition')), ['color', 'text-decoration-color']);
});

test('new block has no transition: all and no layout properties', () => {
    for (const decl of motionTransitions()) {
        assert.doesNotMatch(decl.value, /\ball\b|width|height|margin|padding|transform|display|opacity/);
        decl.parent.walkDecls(d => assert.match(d.prop, /^(transition|text-decoration-line|text-decoration-color)$/));
    }
});

test('existing hover rules keep colour, underline and trigger border colour', () => {
    assert.match(css, /\.nph-nav__trigger:is\(:hover, \[aria-current=page\]\), \.nph-menu\[open\] > summary\s*\{\s*color: var\(--nps-link\);\s*border-bottom-color: var\(--nps-orange\);/);
    assert.match(css, /\.nph-menu__links a:hover, \.nph-menu__foot a:hover, \.nph-menu__more:hover\s*\{\s*color: var\(--nps-link\); text-decoration: underline;/);
    assert.match(css, /\.nph-menu__title:hover \{ text-decoration: underline; \}/);
    assert.match(css, /\.nph-menu__group-label:hover \{ text-decoration: underline; color: var\(--nps-link\); \}/);
    assert.match(css, /\.nph-menu__sport-heading a:hover \{ color: var\(--nps-link\); text-decoration: underline; \}/);
});

test('resting state of each listed link selector is a transparent underline, non-link spans untouched', () => {
    const rule = linkRule();
    assert.deepEqual(sel(rule).sort(), [...LINKS].sort());
    const get = p => rule.nodes.find(n => n.prop === p)?.value;
    assert.equal(get('text-decoration-line'), 'underline');
    assert.equal(get('text-decoration-color'), 'transparent');
    assert.equal(get('text-decoration-thickness'), undefined);
    assert.equal(get('text-underline-offset'), undefined);
    assert.ok(!sel(rule).some(s => s.includes('span')));
});

test('nothing outside the no-preference media adds a transition to these selectors', () => {
    const targets = new Set([...LINKS, '.nph-nav__trigger']);
    ast.walkRules(rule => {
        const inMotion = rule.parent.type === 'atrule' && rule.parent.params.startsWith(MOTION);
        if (inMotion || !sel(rule).some(s => targets.has(s))) return;
        rule.walkDecls(/^transition/, d => assert.fail(`${rule.selector} sets ${d.prop} outside the motion media`));
    });
});
