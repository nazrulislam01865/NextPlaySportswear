import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

const css = (name) => readFile(new URL('../../resources/css/' + name + '.css', import.meta.url), 'utf8');

test('redesigned storefront navigation owns geometry, not a second type scale', async () => {
  for (const name of ['nav-desktop', 'nav-mobile', 'nav-topbar', 'nav-header']) {
    const source = (await css(name)).replace(/\/\*[\s\S]*?\*\//g, '');
    for (const [, property, value] of source.matchAll(/\b(font(?:-family|-size|-weight)?)\s*:\s*([^;{}]+)/g)) {
      const v = value.trim();
      assert.ok(v === 'inherit' || v.includes('var(--'), name + ': ' + property + ': ' + value);
      if (property === 'font') {
        assert.ok(!/^\d/.test(v) && !/\s[\d.]+(?:px|rem|em)\//.test(v), name + ': ' + v);
      }
    }
  }
});

test('joined header search and mobile drawer consume shared control geometry', async () => {
  const header = await css('nav-header');
  assert.match(header, /--np-head-search-height:\s*calc\(var\(--np-button-unit\)/);
  assert.match(header, /\.np-head-empty \.btn\s*\{[^}]*min-height:\s*var\(--np-button-height-compact\)/);
  const drawer = await css('nav-mobile');
  assert.match(drawer, /\.nph-drawer__row\s*\{[^}]*min-height:\s*var\(--np-button-height\)/);
  assert.match(drawer, /\.nph-drawer__close\s*\{[^}]*min-height:\s*var\(--np-button-height-compact\)/);
});

test('visible topbar labels share one central type role across responsive variants', async () => {
  const {parse} = await import('postcss');
  const rules = parse(await css('nav-topbar'));
  const shellSizes = [], childSizes = [];
  rules.walkRules(rule => {
    if (rule.selectors.includes('.np-nav-utility__shell')) {
      rule.walkDecls('font-size', d => shellSizes.push(d.value));
    }
    if (rule.selectors.some(selector => [
      '.np-nav-utility__title', '.np-nav-utility__links', '.np-nav-utility__quick', '.np-nav-utility__region > summary'
    ].includes(selector))) {
      rule.walkDecls(/^(font|font-size)$/, d => childSizes.push(d.value));
    }
  });
  assert.ok(shellSizes.length && shellSizes.every(size => size === 'var(--nps-menu)'),
    'all active utility shell breakpoints must consume the menu role');
  assert.ok(childSizes.every(size => size === 'inherit' || size === 'var(--nps-menu)'),
    'announcement, quick links and region summary must not shrink independently');
});

test('the desktop item list centers its links without dropping long category lists', async () => {
  const {parse} = await import('postcss');
  const alignments = [], wraps = [];
  parse(await css('nav-desktop')).walkRules(rule => {
    if (!rule.selectors.includes('.nph-nav__items')) return;
    rule.walkDecls('justify-content', d => alignments.push(d.value));
    rule.walkDecls('flex-wrap', d => wraps.push(d.value));
  });
  assert.ok(alignments.length && alignments.every(value => value === 'center'));
  assert.ok(wraps.length && wraps.every(value => value === 'wrap'));
});
