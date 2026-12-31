import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const css = fs.readFileSync(new URL('../../resources/css/storefront.css', import.meta.url), 'utf8');

const block = (re) => {
    const match = css.match(re);
    assert.ok(match, `missing ${re}`);
    return match[0];
};

test('image-loader shimmer animates transform, not layout properties', () => {
    const keyframes = block(/@keyframes np-category-card-shimmer\s*\{[^}]*\{[^}]*\}[^}]*\{[^}]*\}\s*\}/);
    assert.match(keyframes, /transform:\s*translateX\(0\)/);
    assert.match(keyframes, /translateX\(333\.3333%\)/);
    assert.doesNotMatch(keyframes, /\b(left|right|top|width)\s*:/);
});

test('every shimmer user is a 60% bar parked at left:-75% so the 333.3333% sweep equals the old path', () => {
    // 60% bar sweeping from -75% to 125% of the box = 200% of box = 333.3333% of the bar.
    assert.equal((200 / 0.6).toFixed(4), '333.3333');
    const users = [...css.matchAll(/([^{}]+)\{([^{}]*animation:\s*np-category-card-shimmer[^{}]*)\}/g)];
    assert.ok(users.length >= 3, 'expected the product, category and card-image shimmer rules');
    for (const [, selector, body] of users) {
        // Animation-bearing rule may rely on a sibling rule for geometry; look it up.
        const base = selector.trim().replace(/\.is-loading(?=::after)/, '');
        const geometry = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)]
            .filter(([, s]) => s.trim() === base || s.trim() === selector.trim())
            .map(([, , b]) => b).join(';') + body;
        assert.match(geometry, /left:\s*-75%/, selector);
        assert.match(geometry, /width:\s*60%/, selector);
    }
});

test('reduced-motion still disables the shimmer', () => {
    assert.match(css, /prefers-reduced-motion: reduce\)\s*\{\s*\.storefront-clean-ui \[data-card-image-loader\]\.is-loading::after/);
});
