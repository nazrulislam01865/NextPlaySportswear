import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import postcss from 'postcss';

const css = readFileSync(new URL('../../resources/css/nav-desktop.css', import.meta.url), 'utf8');
const ast = postcss.parse(css);
test('menu entrance animates only inner content and respects motion and focus', () => {
    const selector = '.nph-menu[open] > .nph-menu__panel > .nph-menu__inner';
    const animations = [];
    ast.walkDecls('animation', decl => { if (decl.value.includes('nph-menu-reveal')) animations.push(decl); });
    assert.equal(animations.length, 1);
    assert.equal(animations[0].parent.selector, selector);
    assert.equal(animations[0].parent.parent.params, '(prefers-reduced-motion: no-preference)');
    assert.match(animations[0].value, /180ms ease-out/);
    assert.match(css, /\.nph-menu\[open\]:focus-within\s*>\s*\.nph-menu__panel\s*>\s*\.nph-menu__inner\s*\{\s*animation:\s*none;/);
    assert.match(css, /\.nph-menu:not\(\[open\]\)\s*>\s*\.nph-menu__panel\s*\{\s*display:\s*none;/);
});
test('menu category photos opt into shared loader and keep category-specific failure behavior', () => {
    const blade = readFileSync(new URL('../../resources/views/components/storefront/menu/category-media.blade.php', import.meta.url), 'utf8');
    const storefront = readFileSync(new URL('../../resources/js/storefront.js', import.meta.url), 'utf8');
    const navigation = readFileSync(new URL('../../resources/js/nav-desktop.js', import.meta.url), 'utf8');
    assert.match(blade, /@if\(filled\(\$item->image_url \?\? null\)\) data-card-image-loader @endif/);
    assert.match(blade, /data-nph-category-photo data-card-image/);
    assert.match(storefront, /if \(image.hasAttribute\('data-nph-category-photo'\)\) return;/);
    assert.match(navigation, /media\?\.classList\.remove\('is-loading'\)/);
    assert.match(css, /\.nph-menu__media\.nph-category-media\.is-loading\s*\{[^}]*min-height:\s*4\.5rem;[^}]*overflow:\s*hidden;/s);
});
test('desktop category photos align to the category text even inside a wider media box', () => {
    const imageSelector = '.nph-menu__media.nph-category-media > img';
    const mediaSelector = '.nph-menu__media.nph-category-media';
    const props = selector => {
        const declarations = {};
        ast.walkRules(rule => { if (rule.selector === selector) rule.walkDecls(d=>declarations[d.prop]=d.value); });
        return declarations;
    };
    assert.equal(props(imageSelector)['object-position'], 'left center');
    assert.equal(props(imageSelector)['margin-inline'], '0 auto');
    assert.equal(props(mediaSelector)['margin-inline'], '0 auto');
    assert.equal(props(imageSelector)['max-height'], '6.5rem');
    assert.equal(props(imageSelector)['max-width'], '100%');
});
